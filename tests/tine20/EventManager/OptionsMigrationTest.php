<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * migration of the old options of an event and the booked options of its registrations to Forms
 * (EventManager_Setup_OptionsMigration) - the old data is written with SQL like in an installation before the update;
 * the old table / column are created by the test if needed (the models don't exist any more)
 *
 * @package     EventManager
 * @subpackage  Test
 */
class EventManager_OptionsMigrationTest extends TestCase
{
    protected const CHECKBOX = 'EventManager_Model_CheckboxOption';
    protected const TEXT_INPUT = 'EventManager_Model_TextInputOption';
    protected const TEXT = 'EventManager_Model_TextOption';
    protected const FILE = 'EventManager_Model_FileOption';

    /**
     * @var array<string, string> key => option id
     */
    protected array $_options = [];

    protected ?EventManager_Model_Event $_event = null;

    /**
     * @var array<string, string> key => registration id
     */
    protected array $_registrations = [];

    protected ?string $_uploadNodeId = null;

    /**
     * the old table / column created by this test (an installation of this version has none of them, an updated one
     * has the *_legacy table)
     *
     * @var string[]
     */
    protected static array $_createdOldStructure = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        // DDL commits: before the transaction of the tests
        $db = Tinebase_Core::getDb();
        $option = SQL_TABLE_PREFIX . 'eventmanager_option';
        if (!in_array($option, $db->listTables(), true)) {
            // the collation of the other tables (joins)
            $collation = $db->fetchRow(
                'SHOW TABLE STATUS LIKE ?',
                [SQL_TABLE_PREFIX . EventManager_Model_Event::TABLE_NAME]
            );
            $db->query('CREATE TABLE ' . $db->quoteIdentifier($option) . ' (
                id VARCHAR(40) NOT NULL PRIMARY KEY, event_id VARCHAR(40), name_option VARCHAR(255),
                option_config_class VARCHAR(255), option_config LONGTEXT, `group` VARCHAR(255), sorting FLOAT,
                level VARCHAR(40), option_required VARCHAR(40), display VARCHAR(40), option_rule LONGTEXT,
                rule_type VARCHAR(40), is_option_template TINYINT(1) DEFAULT 0)'
                . (empty($collation['Collation']) ? '' : ' COLLATE ' . $collation['Collation']));
            static::$_createdOldStructure[] = 'table';
        }
        $registration = SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME;
        if (!array_key_exists('booked_options', $db->describeTable($registration))) {
            $db->query('ALTER TABLE ' . $db->quoteIdentifier($registration) . ' ADD COLUMN booked_options LONGTEXT');
            static::$_createdOldStructure[] = 'column';
        }
        $backend = Setup_Backend_Factory::factory();
        if (!$backend->tableExists(EventManager_Setup_OptionsMigration::BOOKED_OPTIONS_LEGACY_TABLE)) {
            // creates the table like the update (EventManager 20.5)
            EventManager_Setup_OptionsMigration::keepBookedOptions($backend);
            static::$_createdOldStructure[] = 'legacy';
        }
    }

    public static function tearDownAfterClass(): void
    {
        $db = Tinebase_Core::getDb();
        if (in_array('table', static::$_createdOldStructure, true)) {
            $db->query('DROP TABLE ' . $db->quoteIdentifier(SQL_TABLE_PREFIX . 'eventmanager_option'));
        }
        if (in_array('column', static::$_createdOldStructure, true)) {
            $db->query('ALTER TABLE ' . $db->quoteIdentifier(SQL_TABLE_PREFIX
                . EventManager_Model_Registration::TABLE_NAME) . ' DROP COLUMN booked_options');
        }
        if (in_array('legacy', static::$_createdOldStructure, true)) {
            $db->query('DROP TABLE ' . $db->quoteIdentifier(SQL_TABLE_PREFIX
                . EventManager_Setup_OptionsMigration::BOOKED_OPTIONS_LEGACY_TABLE));
            Tinebase_Application::getInstance()->removeApplicationTable(
                EventManager_Config::APP_NAME,
                EventManager_Setup_OptionsMigration::BOOKED_OPTIONS_LEGACY_TABLE
            );
        }
        static::$_createdOldStructure = [];
        parent::tearDownAfterClass();
    }

    public function testMigration(): void
    {
        $this->_createOldData();

        $report = (new EventManager_Setup_OptionsMigration())->migrate();

        self::assertSame(1, $report['events'], print_r($report, true));
        self::assertSame([], $report['errors'], print_r($report, true));
        self::assertSame(2, $report['responses'], 'the deregistered registration gets no response');
        self::assertSame([], $report['places'], print_r($report, true));
        $unclear = implode("\n", $report['unclear']);
        self::assertStringContainsString('smaller than 18', $unclear);
        self::assertStringContainsString('references an option that does not exist', $unclear);
        self::assertStringContainsString(
            '"Telefon im Notfall": only numbers, but 2 answers are no numbers or would change as numbers',
            $unclear
        );
        self::assertStringNotContainsString('"Alter": only numbers', $unclear);
        // rules that Forms refuses on save are not converted (the form of the event would not be saved)
        self::assertStringContainsString(
            '"Bettlänge": rule with criteria 5 on a question of type short_text',
            $unclear
        );
        self::assertStringContainsString(
            '"Notiz für Jugendliche": rule with criteria 5 and the value "dreizehn" that is no number',
            $unclear
        );

        $form = EventManager_Controller_Event::getInstance()->getForm($this->_event->getId());
        self::assertNotNull($form);
        $items = $form->{Forms_Model_Form::FLD_ITEMS};
        $item = fn(string $key) => $items->getById($this->_options[$key]);

        // types, ids kept
        self::assertSame(Forms_Model_FormItem::TYPE_TEXT, $item('info')->{Forms_Model_FormItem::FLD_TYPE});
        self::assertSame('Bitte lesen', Forms_Controller::getLocalizedText($item('info')->description));
        self::assertSame(Forms_Model_FormItem::TYPE_CONSENT, $item('terms')->{Forms_Model_FormItem::FLD_TYPE});
        self::assertSame(Forms_Model_FormItem::REQUIRED_YES, $item('terms')->{Forms_Model_FormItem::FLD_REQUIRED});
        // a checkbox to tick as before, not yes / no
        self::assertFalse(Forms_ItemType_Abstract::getInstance(Forms_Model_FormItem::TYPE_CONSENT)
            ->isYesNo($item('terms')));
        self::assertSame(Forms_Model_FormItem::TYPE_NUMBER, $item('age')->{Forms_Model_FormItem::FLD_TYPE});
        // the answers stay as they were (leading zero, not a number), no maximum length (the old registration page
        // had none for "only numbers")
        self::assertSame(Forms_Model_FormItem::TYPE_SHORT_TEXT, $item('phone')->{Forms_Model_FormItem::FLD_TYPE});
        self::assertEmpty($item('phone')->{Forms_Model_FormItem::FLD_CONFIG});
        self::assertSame(Forms_Model_FormItem::TYPE_FILE_UPLOAD, $item('passport')->{Forms_Model_FormItem::FLD_TYPE});

        // the checkboxes of the group: one single choice, option id = choice id, price and places kept
        $roomItem = $items->find(fn($i) => $i->choices && $i->choices->getById($this->_options['single']), null);
        self::assertNotNull($roomItem);
        self::assertSame(Forms_Model_FormItem::TYPE_SINGLE_CHOICE, $roomItem->{Forms_Model_FormItem::FLD_TYPE});
        self::assertSame('Zimmer', Forms_Controller::getLocalizedText($roomItem->label));
        self::assertSame(Forms_Model_FormItem::REQUIRED_YES, $roomItem->{Forms_Model_FormItem::FLD_REQUIRED});
        $single = $roomItem->choices->getById($this->_options['single']);
        self::assertEquals(50, $single->{Forms_Model_Choice::FLD_PRICE});
        self::assertEquals(10, $single->{Forms_Model_Choice::FLD_TOTAL_PLACES});
        self::assertEquals(1, $single->{Forms_Model_Choice::FLD_BOOKED_PLACES}, 'booked from the answers');
        self::assertNotNull($roomItem->choices->getById($this->_options['double']));

        // rules
        $car = $item('car');
        self::assertSame(Forms_Model_FormItem::VISIBILITY_IF, $car->{Forms_Model_FormItem::FLD_VISIBILITY});
        self::assertSame(Forms_Model_FormItem::REQUIRED_IF, $car->{Forms_Model_FormItem::FLD_REQUIRED});
        $rule = $car->rules->getFirstRecord();
        self::assertSame($roomItem->getId(), $rule->{Forms_Model_Rule::FLD_ITEM_ID});
        self::assertSame($this->_options['double'], $rule->{Forms_Model_Rule::FLD_CHOICE_ID});
        self::assertSame(Forms_Model_Rule::OPERATOR_CHOSEN, $rule->{Forms_Model_Rule::FLD_OPERATOR});

        $note = $item('note');
        $rule = $note->rules->getFirstRecord();
        self::assertSame(Forms_Model_Rule::OPERATOR_LESS, $rule->{Forms_Model_Rule::FLD_OPERATOR});
        self::assertSame('18', (string)$rule->{Forms_Model_Rule::FLD_VALUE});

        // a rule that can't be converted: shown always (not guessed)
        $orphan = $item('orphan');
        self::assertSame(Forms_Model_FormItem::VISIBILITY_ALWAYS, $orphan->{Forms_Model_FormItem::FLD_VISIBILITY});
        self::assertSame(Forms_Model_FormItem::REQUIRED_NO, $orphan->{Forms_Model_FormItem::FLD_REQUIRED});
        // "greater or equal" to a text input that is no number field, to a number with a text: shown always
        foreach (['bed', 'teen'] as $key) {
            self::assertSame(
                Forms_Model_FormItem::VISIBILITY_ALWAYS,
                $item($key)->{Forms_Model_FormItem::FLD_VISIBILITY}
            );
            self::assertCount(0, $item($key)->rules ?? []);
        }

        // answers
        $answers = $this->_getAnswers('anna');
        self::assertTrue((bool)$answers[$this->_options['terms']]->{Forms_Model_Answer::FLD_VALUE_BOOL});
        self::assertSame(
            [$this->_options['single']],
            $answers[$roomItem->getId()]->{Forms_Model_Answer::FLD_VALUE_CHOICES}
        );
        self::assertSame('HH-AB 123', $answers[$this->_options['car']]->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertEquals(42, $answers[$this->_options['age']]->{Forms_Model_Answer::FLD_VALUE_NUMBER});
        $upload = $answers[$this->_options['passport']];
        self::assertSame($this->_uploadNodeId, $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID}, 'the file stays');
        self::assertSame('ausweis.pdf', $upload->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame('Ausweis', $upload->{Forms_Model_Answer::FLD_ITEM_LABEL});

        self::assertSame([], $this->_getAnswers('deregistered'));
        self::assertSame('04012345678', $answers[$this->_options['phone']]->{Forms_Model_Answer::FLD_VALUE_TEXT});
        $ben = $this->_getAnswers('ben');
        self::assertEquals(16.5, $ben[$this->_options['age']]->{Forms_Model_Answer::FLD_VALUE_NUMBER});
        self::assertSame('+49 40 1234567', $ben[$this->_options['phone']]->{Forms_Model_Answer::FLD_VALUE_TEXT});

        // runs again without changes
        $report = (new EventManager_Setup_OptionsMigration())->migrate();
        self::assertSame(0, $report['events']);
        self::assertSame(0, $report['responses']);
        $eventName = Forms_Controller::getLocalizedText($this->_event->{EventManager_Model_Event::FLD_NAME});
        self::assertContains($eventName . ': has a form already', $report['skipped']);
    }

    /**
     * update from 2025.11: the schema updates drop the column booked_options before the migration runs - the
     * migration reads the copy that EventManager 20.5 made before them
     */
    public function testMigrationFromTheCopyOfTheBookedOptions(): void
    {
        $this->_createOldData();
        $db = Tinebase_Core::getDb();
        $legacy = SQL_TABLE_PREFIX . EventManager_Setup_OptionsMigration::BOOKED_OPTIONS_LEGACY_TABLE;
        $copiedIds = fn() => $db->fetchCol(
            'SELECT id FROM ' . $db->quoteIdentifier($legacy) . ' WHERE event_id = ?',
            [$this->_event->getId()]
        );

        EventManager_Setup_OptionsMigration::keepBookedOptions(Setup_Backend_Factory::factory());
        $expected = array_values($this->_registrations);
        sort($expected);
        $copied = $copiedIds();
        sort($copied);
        self::assertSame($expected, $copied, 'all registrations with booked options are copied');
        self::assertSame(
            0,
            EventManager_Setup_OptionsMigration::keepBookedOptions(Setup_Backend_Factory::factory()),
            'nothing is copied twice'
        );

        // the column is gone (dropped by the schema update)
        $db->update(
            SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME,
            ['booked_options' => null],
            $db->quoteInto('event_id = ?', $this->_event->getId())
        );

        $report = (new EventManager_Setup_OptionsMigration())->migrate();

        self::assertSame(1, $report['events'], print_r($report, true));
        self::assertSame(2, $report['responses'], 'the deregistered registration gets no response');
        $form = EventManager_Controller_Event::getInstance()->getForm($this->_event->getId());
        $roomItem = $form->{Forms_Model_Form::FLD_ITEMS}->find(
            fn($i) => $i->choices && $i->choices->getById($this->_options['single']),
            null
        );
        $answers = $this->_getAnswers('anna');
        self::assertSame(
            [$this->_options['single']],
            $answers[$roomItem->getId()]->{Forms_Model_Answer::FLD_VALUE_CHOICES}
        );
        self::assertSame('HH-AB 123', $answers[$this->_options['car']]->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertEquals(
            1,
            $roomItem->choices->getById($this->_options['single'])->{Forms_Model_Choice::FLD_BOOKED_PLACES}
        );
    }

    /**
     * each event in its own transaction: an event that fails is rolled back alone and reported, the others are
     * migrated - the next run migrates it
     */
    public function testFailedEventDoesNotStopTheOthers(): void
    {
        $this->_createOldData();
        $failing = $this->_event;
        $this->_createOldData();
        $migrated = $this->_event;

        // the rollback of the failed event must not roll back the transaction of the test
        $oldSkip = Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        try {
            $migration = new class ($failing->getId()) extends EventManager_Setup_OptionsMigration {
                public function __construct(protected string $_failingEventId)
                {
                    parent::__construct();
                }

                protected function _migrateEvent(string $eventId): void
                {
                    if ($eventId === $this->_failingEventId) {
                        throw new Tinebase_Exception_UnexpectedValue('broken event');
                    }
                    parent::_migrateEvent($eventId);
                }
            };
            $report = $migration->migrate();
        } finally {
            Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack($oldSkip);
        }

        self::assertCount(1, $report['errors'], print_r($report, true));
        self::assertStringContainsString('broken event', $report['errors'][0]);
        self::assertSame(1, $report['events'], 'the other event is migrated');
        self::assertSame(2, $report['responses']);
        $eventController = EventManager_Controller_Event::getInstance();
        self::assertNotNull($eventController->getForm($migrated->getId()));
        self::assertNull($eventController->getForm($failing->getId()));

        $report = (new EventManager_Setup_OptionsMigration())->migrate();
        self::assertSame([], $report['errors'], print_r($report, true));
        self::assertSame(1, $report['events'], 'the next run migrates the failed event');
        self::assertNotNull($eventController->getForm($failing->getId()));
        $migratedName = Forms_Controller::getLocalizedText($migrated->{EventManager_Model_Event::FLD_NAME});
        self::assertContains($migratedName . ': has a form already', $report['skipped']);
    }

    public function testDryRun(): void
    {
        $this->_createOldData();
        // the rollback of the dry run also rolls back the transaction of the test

        $report = (new EventManager_Setup_OptionsMigration())->migrate(true);

        self::assertSame(1, $report['events'], print_r($report, true));
        self::assertSame(2, $report['responses']);
        self::assertFalse((bool)Tinebase_Core::getDb()->fetchOne(
            'SELECT id FROM ' . SQL_TABLE_PREFIX . Forms_Model_Form::TABLE_NAME . ' WHERE owner_id = ?',
            [$this->_event->getId()]
        ), 'nothing is saved');
    }

    /**
     * the dry run stays a dry run after a failed event: the controller of a failed record rolls back all transactions
     * (Tinebase_Controller_Record_Abstract::_handleRecordCreateOrUpdateException()), also the one of the dry run - the
     * events after it must not be saved
     */
    public function testDryRunAfterAFailedEvent(): void
    {
        $this->_createOldData();
        $this->_createOldData();

        // the rollback rolls back the transaction of the test as well (with the old data): the events after the failed
        // one only note whether they would be saved in the transaction of the dry run
        $migration = new class extends EventManager_Setup_OptionsMigration {
            /** @var bool[] */
            public array $inTransaction = [];
            protected bool $_failed = false;

            protected function _migrateEvent(string $eventId): void
            {
                if (!$this->_failed) {
                    $this->_failed = true;
                    // what the controller of a failed record does
                    Tinebase_TransactionManager::getInstance()->rollBack();
                    throw new Tinebase_Exception_UnexpectedValue('broken event');
                }
                $this->inTransaction[] = Tinebase_TransactionManager::getInstance()->hasOpenTransactions();
            }
        };
        $report = $migration->migrate(true);

        self::assertCount(1, $report['errors'], print_r($report, true));
        self::assertSame(
            [true],
            $migration->inTransaction,
            'the next event is migrated in the transaction of the dry run'
        );
    }

    /**
     * an event with old options and three registrations with booked options (one deregistered)
     */
    protected function _createOldData(): void
    {
        $this->_event = EventManager_Controller_Event::getInstance()->create($this->_getEvent());
        $eventId = $this->_event->getId();
        $keys = [
            'info', 'terms', 'single', 'double', 'car', 'age', 'phone', 'passport', 'note', 'orphan', 'bed', 'teen',
        ];
        foreach ($keys as $key) {
            $this->_options[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $sorting = 0;
        $option = function (
            string $key,
            string $class,
            string $name,
            array $config,
            array $fields = []
        ) use (
            $eventId,
            &$sorting
        ) {
            Tinebase_Core::getDb()->insert(SQL_TABLE_PREFIX . 'eventmanager_option', $fields + [
                'id'                    => $this->_options[$key],
                'event_id'              => $eventId,
                'name_option'           => $name,
                'option_config_class'   => $class,
                'option_config'         => json_encode($config),
                'group'                 => '',
                'sorting'               => ++$sorting,
                'level'                 => 1,
                'option_required'       => 2,
                'display'               => 1,
                'option_rule'           => null,
                'rule_type'             => 1,
                'is_option_template'    => 0,
            ]);
        };
        $rule = fn(string $ref, int $criteria, string $value = '') => json_encode([[
            'ref_option_field' => $this->_options[$ref], 'criteria' => $criteria, 'value' => $value,
        ]]);

        $option('info', self::TEXT, 'Hinweise', ['text_option' => 'Bitte lesen']);
        $option('terms', self::CHECKBOX, 'AGB akzeptiert', ['price' => '', 'total_places' => '', 'description' => ''], [
            'option_required' => 1,
        ]);
        $option('single', self::CHECKBOX, 'Einzelzimmer', ['price' => 50, 'total_places' => 10, 'booked_places' => 1], [
            'group' => 'Zimmer', 'option_required' => 1,
        ]);
        $option('double', self::CHECKBOX, 'Doppelzimmer', ['price' => 40, 'total_places' => ''], [
            'group' => 'Zimmer', 'option_required' => 1,
        ]);
        $option('car', self::TEXT_INPUT, 'Kennzeichen', ['multiple_lines' => false, 'max_characters' => 20], [
            'option_required' => 3, 'option_rule' => $rule('double', 1),
        ]);
        $option('age', self::TEXT_INPUT, 'Alter', ['only_numbers' => true]);
        // answers that would change as a number: a text input as before
        $option('phone', self::TEXT_INPUT, 'Telefon im Notfall', ['only_numbers' => true, 'max_characters' => 5]);
        $option('passport', self::FILE, 'Ausweis', ['file_upload' => true, 'file_acknowledgement' => false]);
        $option('note', self::TEXT_INPUT, 'Notiz für Kinder', ['multiple_lines' => true], [
            'option_rule' => $rule('age', 6, '18'),
        ]);
        // "greater or equal" to a text input that is no number field / to a number with a text
        $option('bed', self::TEXT_INPUT, 'Bettlänge', [], ['option_rule' => $rule('car', 5, '190')]);
        $option('teen', self::TEXT_INPUT, 'Notiz für Jugendliche', [], [
            'option_rule' => $rule('age', 5, 'dreizehn'),
        ]);
        $option('orphan', self::TEXT_INPUT, 'Verwaist', [], [
            'option_required' => 3,
            'option_rule' => json_encode([['ref_option_field' => 'does-not-exist', 'criteria' => 1, 'value' => '']]),
        ]);

        // the uploaded file of the old registration
        $fs = Tinebase_FileSystem::getInstance();
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'passport');
        $tempFile = Tinebase_TempFile::getInstance()->createTempFile($path, 'ausweis.pdf');
        $target = $fs->getApplicationBasePath(Filemanager_Config::APP_NAME) . '/folders/'
            . EventManager_Controller::ensureEventSubFolder($eventId, ['/Anmeldungen', '/Anna']) . '/ausweis.pdf';
        $this->_uploadNodeId = $fs->copyTempfile($tempFile, $target)->getId();

        $checkbox = fn(string $key, bool $booked) => ['option' => $this->_options[$key],
            'selection_config_class' => 'EventManager_Model_Selections_Checkbox',
            'selection_config' => json_encode(['booked' => $booked])];
        $text = fn(string $key, string $response) => ['option' => $this->_options[$key],
            'selection_config_class' => 'EventManager_Model_Selections_TextInput',
            'selection_config' => json_encode(['response' => $response])];
        $this->_createOldRegistration('anna', [
            $checkbox('terms', true),
            $checkbox('single', true),
            $checkbox('double', false),
            $text('car', 'HH-AB 123'),
            $text('age', '42'),
            $text('phone', '04012345678'),
            ['option' => $this->_options['passport'], 'selection_config_class' => 'EventManager_Model_Selections_File',
                'selection_config' => json_encode(['node_id' => $this->_uploadNodeId, 'file_name' => 'ausweis.pdf'])],
        ]);
        $this->_createOldRegistration('ben', [
            $checkbox('terms', true),
            $text('age', '16,5'),
            $text('phone', '+49 40 1234567'),
        ]);
        $this->_createOldRegistration('deregistered', [$checkbox('single', true)], '3');
    }

    protected function _createOldRegistration(string $key, array $bookedOptions, ?string $status = null): void
    {
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given' => $key, 'n_family' => 'phpunit migration',
        ]), false);
        $defaults = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields();
        $registration = new EventManager_Model_Registration([
            'event_id'      => $this->_event->getId(),
            'participant'   => $contact,
            'registrant'    => $contact,
            'function'      => $defaults['function'],
            'source'        => $defaults['source'],
            'status'        => $defaults['status'],
        ], true);
        $registration = EventManager_Controller_Registration::getInstance()->create($registration);
        $this->_registrations[$key] = $registration->getId();

        $data = ['booked_options' => json_encode($bookedOptions)];
        if (null !== $status) {
            $data['status'] = $status;
        }
        Tinebase_Core::getDb()->update(
            SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME,
            $data,
            Tinebase_Core::getDb()->quoteInto('id = ?', $registration->getId())
        );
    }

    /**
     * @return array<string, Forms_Model_Answer> item id => answer
     */
    protected function _getAnswers(string $registrationKey): array
    {
        $response = Forms_Controller_FormResponse::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                ['field' => Forms_Model_FormResponse::FLD_OWNER_MODEL, 'operator' => 'equals',
                    'value' => EventManager_Model_Registration::class],
                ['field' => Forms_Model_FormResponse::FLD_OWNER_ID, 'operator' => 'equals',
                    'value' => $this->_registrations[$registrationKey]],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        )->getFirstRecord();
        if (!$response) {
            return [];
        }
        Tinebase_Record_Expander::expandRecord($response);
        $answers = [];
        foreach ($response->{Forms_Model_FormResponse::FLD_ANSWERS} as $answer) {
            $answers[$answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID)] = $answer;
        }
        return $answers;
    }

    protected function _getEvent(): EventManager_Model_Event
    {
        $containerId = EventManager_Setup_Initialize::_getOrCreateSharedEventContainer(
            EventManager_Config::getInstance()->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME),
            EventManager_Model_Event::class,
            EventManager_Config::APP_NAME
        )->getId();

        return new EventManager_Model_Event([
            'container_id'      => $containerId,
            'name'              => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE  => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT      => 'phpunit migration '
                    . Tinebase_Record_Abstract::generateUID(8),
            ]],
            'start'             => new Tinebase_DateTime('2027-05-28 17:00:00'),
            'end'               => new Tinebase_DateTime('2027-05-31 20:30:00'),
            'type'              => EventManager_Config::getInstance()->get(EventManager_Config::EVENT_TYPE)
                ->records->getById('1'),
            'status'            => EventManager_Config::getInstance()->get(EventManager_Config::EVENT_STATUS)
                ->records->getById('1'),
            'fee'               => 0,
            'total_places'      => 50,
            'booked_places'     => 0,
            'available_places'  => 50,
            'registrations'     => [],
            'appointments'      => [],
            'is_live'           => true,
        ], true);
    }
}
