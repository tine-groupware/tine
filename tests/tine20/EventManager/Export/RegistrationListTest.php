<?php

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.wulff@metaways.de>
 */

declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * participant list of an event with one column per question of its form (csv / xlsx)
 */
class EventManager_Export_RegistrationListTest extends TestCase
{
    protected ?EventManager_Model_Event $_event = null;
    protected string $_eventName = '';

    /**
     * @var array<string, string> key => id of the items / choices of the form of the event
     */
    protected array $_formIds = [];

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled('EventManager')) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
    }

    public function testCsvExport(): void
    {
        $this->_createEventWithRegistrations();

        $export = $this->_getExport('eventmanager_registrations_csv', [$this->_event->getId()]);
        $export->generate();
        $fh = fopen('php://memory', 'r+');
        $export->write($fh);
        rewind($fh);
        $rows = [];
        while (false !== ($row = fgetcsv($fh, null, ';', '"', '\\'))) {
            $rows[] = $row;
        }
        fclose($fh);

        $this->_assertRows($rows);
        // csv injection escaping of the reply
        self::assertSame('\'=1+1', $rows[2][array_search('Allergies', $rows[0], true)]);

        self::assertSame(
            Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)->_('Participants') . '_'
                . str_replace(' ', '_', $this->_eventName) . '.csv',
            $export->getDownloadFilename('EventManager', 'csv')
        );
    }

    public function testXlsxExport(): void
    {
        $this->_createEventWithRegistrations();

        $export = $this->_getExport('eventmanager_registrations_xlsx', [$this->_event->getId()]);
        $export->generate();
        $file = Tinebase_TempFile::getTempPath() . '.xlsx';
        try {
            $export->write($file);
            $spreadsheet = IOFactory::load($file);
            $sheet = $spreadsheet->getActiveSheet();
        } finally {
            @unlink($file);
        }

        $rows = $sheet->toArray('', false, false);
        $this->_assertRows($rows);

        // the evaluation of the answers on the second sheet, like in the answers export of Forms
        self::assertSame(2, $spreadsheet->getSheetCount());
        $formsTranslate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        $evaluation = $spreadsheet->getSheet(1);
        self::assertSame($formsTranslate->_('Evaluation'), $evaluation->getTitle());
        $this->_assertEvaluationRows($evaluation->toArray('', false, false));
        self::assertSame(DataType::TYPE_NUMERIC, $evaluation->getCell('C2')->getDataType(), 'counts are numbers');

        // a reply of the public form never becomes a formula
        $column = array_search('Allergies', $rows[0], true) + 1;
        $cell = $sheet->getCell([$column, 3]);
        self::assertSame(DataType::TYPE_STRING, $cell->getDataType());
        self::assertSame('=1+1', $cell->getValue());
        // phone numbers keep their leading zero
        $column = array_search('Emergency contact: Phone', $rows[0], true) + 1;
        self::assertSame(DataType::TYPE_STRING, $sheet->getCell([$column, 3])->getDataType());
        self::assertSame('0401234567', $sheet->getCell([$column, 3])->getValue());
        self::assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        // the layout of Tinebase_Export_SpreadsheetRowsTrait: header fixed, auto filter over all rows
        self::assertSame('A2', $sheet->getFreezePane());
        self::assertSame('A1:' . $sheet->getHighestColumn() . count($rows), $sheet->getAutoFilter()->getRange());
        // columns as wide as their longest value (header included), at least 8 and at most 60 characters, plus 2
        $width = fn(string $label) => $sheet->getColumnDimension(
            Coordinate::stringFromColumnIndex(array_search($label, $rows[0], true) + 1)
        )->getWidth();
        self::assertEquals(8 + 2, $width('Bus'));
        self::assertEquals(mb_strlen('Emergency contact: Phone') + 2, $width('Emergency contact: Phone'));
        // the long description of Albers
        self::assertEquals(60 + 2, $width(Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)
            ->_('Description')));

        self::assertStringEndsWith('.xlsx', $export->getDownloadFilename('EventManager', 'xlsx'));
    }

    /**
     * the evaluation of the answers as csv, like the evaluation (csv) of a form of Forms
     */
    public function testEvaluationCsvExport(): void
    {
        $this->_createEventWithRegistrations();

        $export = $this->_getExport('eventmanager_evaluation_csv', [$this->_event->getId()]);
        $export->generate();
        $fh = fopen('php://memory', 'r+');
        $export->write($fh);
        rewind($fh);
        $rows = [];
        while (false !== ($row = fgetcsv($fh, null, ';', '"', '\\'))) {
            $rows[] = $row;
        }
        fclose($fh);

        $this->_assertEvaluationRows($rows);
        self::assertSame(
            Tinebase_Translation::getTranslation(Forms_Config::APP_NAME)->_('Evaluation') . '_'
                . str_replace(' ', '_', $this->_eventName) . '.csv',
            $export->getDownloadFilename('EventManager', 'csv')
        );
    }

    /**
     * without a form there is nothing to evaluate: the csv export says so, the xlsx export has only the participants
     */
    public function testEvaluationOfEventWithoutForm(): void
    {
        $this->_eventName = 'phpunit export ' . Tinebase_Record_Abstract::generateUID(8);
        $this->_event = EventManager_Controller_Event::getInstance()->create($this->_getEvent($this->_eventName));

        $export = $this->_getExport('eventmanager_registrations_xlsx', [$this->_event->getId()]);
        $export->generate();
        $file = Tinebase_TempFile::getTempPath() . '.xlsx';
        try {
            $export->write($file);
            self::assertSame(1, IOFactory::load($file)->getSheetCount());
        } finally {
            @unlink($file);
        }

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->_getExport('eventmanager_evaluation_csv', [$this->_event->getId()])->generate();
    }

    public function testExportOfMoreThanOneEventFails(): void
    {
        $this->_createEventWithRegistrations();
        $otherEvent = EventManager_Controller_Event::getInstance()->create(
            $this->_getEvent('phpunit export ' . Tinebase_Record_Abstract::generateUID(8))
        );

        $export = $this->_getExport('eventmanager_registrations_csv', [
            $this->_event->getId(),
            $otherEvent->getId(),
        ]);

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $export->generate();
    }

    /**
     * the document templates are made for one event, too: the user gets a translated message
     */
    public function testDocumentExportOfMoreThanOneEventFails(): void
    {
        $this->_createEventWithRegistrations();
        $otherEvent = EventManager_Controller_Event::getInstance()->create(
            $this->_getEvent('phpunit export ' . Tinebase_Record_Abstract::generateUID(8))
        );

        // one event still works
        $this->_getExport('teilnehmerliste', [$this->_event->getId()])->generate();

        $export = $this->_getExport('teilnehmerliste', [
            $this->_event->getId(),
            $otherEvent->getId(),
        ]);

        try {
            $export->generate();
            self::fail('an export of two events should fail');
        } catch (Tinebase_Exception_SystemGeneric $e) {
            self::assertSame(Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)
                ->_('This export can only be created for exactly one event.'), $e->getMessage());
            self::assertFalse($e->logToSentry());
        }
    }

    /**
     * the participant list needs the export grant of the folder of the event - the read grant is not enough
     */
    public function testExportNeedsTheExportGrant(): void
    {
        $reader = $this->_createTestUser();
        $exporter = $this->_createTestUser();
        $container = $this->_getTestContainer(
            EventManager_Config::APP_NAME,
            EventManager_Model_Event::class,
            true,
            'PHPUnit events ' . Tinebase_Record_Abstract::generateUID(8)
        );
        $read = [Tinebase_Model_Grants::GRANT_READ => true];
        Tinebase_Container::getInstance()->setGrants($container, new Tinebase_Record_RecordSet(
            Tinebase_Model_Grants::class,
            [
                ['account_id' => Tinebase_Core::getUser()->getId(), 'account_type' => 'user',
                    Tinebase_Model_Grants::GRANT_ADD => true, Tinebase_Model_Grants::GRANT_EDIT => true,
                    Tinebase_Model_Grants::GRANT_ADMIN => true] + $read,
                ['account_id' => $reader->getId(), 'account_type' => 'user'] + $read,
                ['account_id' => $exporter->getId(), 'account_type' => 'user',
                    Tinebase_Model_Grants::GRANT_EXPORT => true] + $read,
            ]
        ), true);
        $event = $this->_getEvent('phpunit export ' . Tinebase_Record_Abstract::generateUID(8));
        $event->{EventManager_Model_Event::FLD_CONTAINER_ID} = $container->getId();
        $event = EventManager_Controller_Event::getInstance()->create($event);

        $originalUser = Tinebase_Core::getUser();
        try {
            Tinebase_Core::setUser($exporter);
            $this->_getExport('eventmanager_registrations_csv', [$event->getId()])->generate();

            Tinebase_Core::setUser($reader);
            $this->expectException(Tinebase_Exception_SystemGeneric::class);
            $this->_getExport('eventmanager_registrations_csv', [$event->getId()])->generate();
        } finally {
            Tinebase_Core::setUser($originalUser);
        }
    }

    public function testExportOfEventWithoutForm(): void
    {
        $this->_eventName = 'phpunit export ' . Tinebase_Record_Abstract::generateUID(8);
        $this->_event = EventManager_Controller_Event::getInstance()->create($this->_getEvent($this->_eventName));
        EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($this->_event->getId(), 'Albers', null)
        );

        $export = $this->_getExport('eventmanager_registrations_csv', [$this->_event->getId()]);
        $export->generate();
        $fh = fopen('php://memory', 'r+');
        $export->write($fh);
        rewind($fh);
        $rows = [];
        while (false !== ($row = fgetcsv($fh, null, ';', '"', '\\'))) {
            $rows[] = $row;
        }
        fclose($fh);

        self::assertCount(2, $rows, print_r($rows, true));
        self::assertSame(
            Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)->_('Description'),
            end($rows[0]),
            'no answer columns expected: ' . print_r($rows[0], true)
        );
    }

    /**
     * the evaluation of the 2 registrations (Forms_Controller_Evaluation::getRows()): the header, the number of
     * responses, per question its answers - e.g. "Food": "Vegetarian" chosen once of 2
     *
     * @param array<int, array<int, mixed>> $rows
     */
    protected function _assertEvaluationRows(array $rows): void
    {
        $formsTranslate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        self::assertSame($formsTranslate->plural('Question', 'Questions', 1), $rows[0][0], print_r($rows, true));
        self::assertSame($formsTranslate->_('Responses'), $rows[1][0]);
        self::assertEquals(2, $rows[1][2], 'responses');
        $vegetarian = array_values(array_filter($rows, fn($row) => 'Food' === $row[0] && 'Vegetarian' === $row[1]));
        self::assertCount(1, $vegetarian, print_r($rows, true));
        self::assertEquals(1, $vegetarian[0][2]);
        self::assertEquals(50, $vegetarian[0][3]);
    }

    /**
     * header: participant contact fields of the form, registration data, then the questions:
     *  Bus (consent, one checkbox), Insurance (consent yes / no), Food (single choice), Allergies (short text),
     *  Phone of the sections "Emergency contact" and "Doctor" (same label: with the section), Privacy policy (file to
     *  acknowledge) - the text and the sections get no column
     */
    protected function _assertRows(array $rows): void
    {
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $tbTranslate = Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME);
        $adbTranslate = Tinebase_Translation::getTranslation(Addressbook_Config::APP_NAME);
        $contactFields = Addressbook_Model_Contact::getConfiguration()->getFields();
        $label = fn(string $field) => $adbTranslate->_($contactFields[$field]['label']);
        // the answers of Forms: the generic words of Tinebase, a not ticked checkbox: EventManager
        $yes = $tbTranslate->_('Yes');
        $no = $tbTranslate->_('No');
        $notTicked = $translate->_('No');

        self::assertCount(3, $rows, print_r($rows, true));
        $header = $rows[0];
        self::assertSame(
            [$label('n_given'), $label('n_family'), $label('email')],
            array_slice($header, 0, 3),
            print_r($header, true)
        );
        self::assertSame(
            ['Bus', 'Insurance', 'Food', 'Allergies', 'Emergency contact: Phone', 'Doctor: Phone', 'Privacy policy'],
            array_slice($header, -7),
            print_r($header, true)
        );
        self::assertNotContains('Please note', $header);
        self::assertNotContains('Emergency contact', $header);
        self::assertContains($translate->_('Status'), $header);
        self::assertContains($translate->_('Registrant'), $header);

        // sorted by participant
        $data = array_map(fn($row) => array_combine($header, $row), array_slice($rows, 1));
        self::assertSame('Albers', $data[0][$label('n_family')]);
        self::assertSame('Zimmermann', $data[1][$label('n_family')]);

        // Albers: no bus (not ticked: not stored), no insurance, meat, no reply, not acknowledged
        self::assertSame($notTicked, $data[0]['Bus']);
        self::assertSame($no, $data[0]['Insurance']);
        self::assertSame('Meat', $data[0]['Food']);
        self::assertSame('', $data[0]['Allergies']);
        self::assertSame('', $data[0]['Emergency contact: Phone']);
        self::assertSame($notTicked, $data[0]['Privacy policy']);
        self::assertSame('', $data[0][$translate->_('Registrant')]);

        // Zimmermann: bus, insurance, vegetarian, the replies, acknowledged, registered by someone else
        self::assertSame($yes, $data[1]['Bus']);
        self::assertSame($yes, $data[1]['Insurance']);
        self::assertSame('Vegetarian', $data[1]['Food']);
        self::assertStringContainsString('1+1', $data[1]['Allergies']);
        self::assertSame('0401234567', $data[1]['Emergency contact: Phone']);
        self::assertSame('0409876543', $data[1]['Doctor: Phone']);
        self::assertSame($yes, $data[1]['Privacy policy']);
        self::assertStringContainsString('Registrant', $data[1][$translate->_('Registrant')]);
        self::assertSame('zimmermann.parent@example.org', $data[1][$translate->_('Registrant E-Mail')]);
        self::assertSame(
            $this->_keyFieldValue(EventManager_Config::REGISTRATION_STATUS, '1'),
            $data[1][$translate->_('Status')]
        );
    }

    protected function _getExport(string $definitionName, array $eventIds): Tinebase_Export_Abstract
    {
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
            ['field' => 'id', 'operator' => 'in', 'value' => $eventIds],
        ]);
        return Tinebase_Export::factory($filter, [
            'definitionId' => Tinebase_ImportExportDefinition::getInstance()->getByName($definitionName)->getId(),
        ], EventManager_Controller_Event::getInstance());
    }

    protected function _createEventWithRegistrations(): void
    {
        $this->_eventName = 'phpunit export ' . Tinebase_Record_Abstract::generateUID(8);
        $event = $this->_getEvent($this->_eventName);
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getForm();
        $this->_event = EventManager_Controller_Event::getInstance()->create($event);
        $eventId = $this->_event->getId();

        $registrationController = EventManager_Controller_Registration::getInstance();
        $registrationController->create($this->_getRegistration($eventId, 'Zimmermann', [
            $this->_answer('bus', [Forms_Model_Answer::FLD_VALUE_BOOL => true]),
            $this->_answer('insurance', [Forms_Model_Answer::FLD_VALUE_BOOL => true]),
            $this->_answer('food', [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_formIds['vegetarian']]]),
            $this->_answer('allergies', [Forms_Model_Answer::FLD_VALUE_TEXT => '=1+1']),
            $this->_answer('emergencyPhone', [Forms_Model_Answer::FLD_VALUE_TEXT => '0401234567']),
            $this->_answer('doctorPhone', [Forms_Model_Answer::FLD_VALUE_TEXT => '0409876543']),
            $this->_answer('privacy', [Forms_Model_Answer::FLD_VALUE_BOOL => true]),
        ], 'zimmermann.parent@example.org'));
        $registrationController->create($this->_getRegistration($eventId, 'Albers', [
            $this->_answer('insurance', [Forms_Model_Answer::FLD_VALUE_BOOL => false]),
            $this->_answer('food', [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_formIds['meat']]]),
        ], null, str_repeat('Arrives one day later, by train. ', 4)));
    }

    /**
     * the form of the event: a text, consents, a single choice, short texts (two with the same label in different
     * sections) and a file to acknowledge
     */
    protected function _getForm(): Forms_Model_Form
    {
        foreach (
            [
                'note', 'bus', 'insurance', 'food', 'meat', 'vegetarian', 'allergies', 'emergency', 'emergencyPhone',
                'doctor', 'doctorPhone', 'privacy',
            ] as $key
        ) {
            $this->_formIds[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $label = fn(string $text) => [['language' => 'en', 'text' => $text]];
        $item = fn(string $key, string $type, string $text, array $data = []) => [
            'id'                                => $this->_formIds[$key],
            Forms_Model_FormItem::FLD_TYPE      => $type,
            Forms_Model_FormItem::FLD_LABEL     => $label($text),
        ] + $data;

        $items = [
            $item('note', Forms_Model_FormItem::TYPE_TEXT, 'Please note'),
            $item('bus', Forms_Model_FormItem::TYPE_CONSENT, 'Bus', [
                Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => false],
            ]),
            $item('insurance', Forms_Model_FormItem::TYPE_CONSENT, 'Insurance', [
                Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => true],
            ]),
            $item('food', Forms_Model_FormItem::TYPE_SINGLE_CHOICE, 'Food', [
                Forms_Model_FormItem::FLD_CHOICES => [[
                    'id'                            => $this->_formIds['meat'],
                    Forms_Model_Choice::FLD_SORTING => 1,
                    Forms_Model_Choice::FLD_LABEL   => $label('Meat'),
                ], [
                    'id'                            => $this->_formIds['vegetarian'],
                    Forms_Model_Choice::FLD_SORTING => 2,
                    Forms_Model_Choice::FLD_LABEL   => $label('Vegetarian'),
                ]],
            ]),
            // a trailing colon is not part of the column header
            $item('allergies', Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Allergies:'),
            $item('emergency', Forms_Model_FormItem::TYPE_SECTION, 'Emergency contact'),
            $item('emergencyPhone', Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Phone'),
            $item('doctor', Forms_Model_FormItem::TYPE_SECTION, 'Doctor'),
            $item('doctorPhone', Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Phone'),
            $item('privacy', Forms_Model_FormItem::TYPE_FILE_ACK, 'Privacy policy', [
                Forms_Model_FormItem::FLD_CONFIG => [
                    Forms_ItemType_FileAck::CONFIG_NODE_ID => $this->_getTempFile(null, 'privacy.txt')->getId(),
                ],
            ]),
        ];
        foreach ($items as $index => &$data) {
            $data[Forms_Model_FormItem::FLD_SORTING] = $index + 1;
        }
        unset($data);

        return new Forms_Model_Form([
            Forms_Model_Form::FLD_NAME  => 'phpunit export form',
            Forms_Model_Form::FLD_ITEMS => $items,
        ]);
    }

    protected function _answer(string $key, array $value): array
    {
        return [Forms_Model_Answer::FLD_ITEM_ID => $this->_formIds[$key]] + $value;
    }

    protected function _getEvent(string $name): EventManager_Model_Event
    {
        $containerId = EventManager_Setup_Initialize::_getOrCreateSharedEventContainer(
            EventManager_Config::getInstance()->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME),
            EventManager_Model_Event::class,
            EventManager_Config::APP_NAME
        )->getId();

        return new EventManager_Model_Event([
            'container_id'      => $containerId,
            'name'              => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'en',
                EventManager_Model_EventLocalization::FLD_TEXT => $name,
            ]],
            'start'             => new Tinebase_DateTime('2026-07-01 09:00:00'),
            'end'               => new Tinebase_DateTime('2026-07-05 16:00:00'),
            'type'              => '1',
            'status'            => '1',
            'fee'               => 0,
            'total_places'      => 50,
            'registrations'     => [],
            'appointments'      => [],
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS => [
                'n_given'   => ['optional' => true, 'required' => true],
                'n_family'  => ['optional' => true, 'required' => true],
                'email'     => ['optional' => true, 'required' => false],
            ],
        ], true);
    }

    /**
     * @param array|null $answers the answers to the form of the event (null: no response)
     */
    protected function _getRegistration(
        string $eventId,
        string $familyName,
        ?array $answers,
        ?string $registrantEmail = null,
        string $description = ''
    ): EventManager_Model_Registration {
        $contactController = Addressbook_Controller_Contact::getInstance();
        $participant = $contactController->create(new Addressbook_Model_Contact([
            'n_given'   => 'Kim',
            'n_family'  => $familyName,
            'email'     => strtolower($familyName) . '@example.org',
        ]));
        $registrant = $registrantEmail ? $contactController->create(new Addressbook_Model_Contact([
            'n_given'   => 'Registrant',
            'n_family'  => $familyName,
            'email'     => $registrantEmail,
        ])) : $participant;

        return new EventManager_Model_Registration(array_merge(
            EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields(),
            [
                EventManager_Model_Registration::FLD_EVENT_ID           => $eventId,
                EventManager_Model_Registration::FLD_PARTICIPANT        => $participant,
                EventManager_Model_Registration::FLD_HAS_REGISTRANT     => null !== $registrantEmail,
                EventManager_Model_Registration::FLD_REGISTRANT         => $registrant,
                EventManager_Model_Registration::FLD_REGISTRATION_DATE  => new Tinebase_DateTime('2026-03-01'),
                EventManager_Model_Registration::FLD_DESCRIPTION        => $description,
                EventManager_Model_Registration::FLD_FORM_RESPONSE      => null === $answers ? null : [
                    // the language of the export: the answers with the texts at the time of answering
                    Forms_Model_FormResponse::FLD_LANGUAGE  => Forms_Controller::getAvailableLanguage(
                        Tinebase_Core::getLocale()->getLanguage()
                    ),
                    Forms_Model_FormResponse::FLD_ANSWERS   => $answers,
                ],
            ]
        ), true);
    }

    protected function _keyFieldValue(string $configName, string $id): string
    {
        return Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)->_(
            (string)EventManager_Config::getInstance()->get($configName)->records->getById($id)->value
        );
    }
}
