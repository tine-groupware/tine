<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * migration of the options of the events (Option, OptionsRule) and of the booked options of the registrations
 * (BookedOption) to the app Forms: every event with options gets a form, every registration with booked options a
 * response.
 *
 * The old data is read with SQL only (the old models are removed later). Mapping:
 * - TextOption -> text (name -> label, text -> description)
 * - TextInputOption -> short_text / long_text (multiple lines) / number (only numbers), max characters -> max length
 * - CheckboxOption without group -> consent; with price or places -> multi_choice with one choice (price, places)
 * - CheckboxOptions of a group -> one single_choice (label: the group, the options are the choices; multi_choice if a
 *   registration booked more than one option of the group), the other options of the group follow it; a group without
 *   checkboxes starts with a section (the name of the group)
 * - FileOption -> file_upload (upload) / file_ack (acknowledgement, also files to download only - not required)
 * - required yes / no / if, rules (one / all conditions) -> required yes / no / if, visibility if, rule_match
 * - rules: yes / no -> chosen / not chosen (checkbox) or answered / not answered, is / is not -> equals /
 *   not_equals, greater or equal -> greater_or_equal, smaller than -> less; only rules that fit the question they
 *   refer to like Forms checks it on save (e.g. greater or equal / smaller than only for a number and with a number)
 *
 * Ids are kept: option id -> item id (grouped checkboxes: option id -> choice id), the files stay where they are
 * (file to acknowledge, uploaded files). Texts and answers are in the default language of Forms. The places of the
 * choices are booked from the answers and compared with the old counters. Unclear cases are not guessed but
 * reported (see migrate()), e.g. rules that can't be converted.
 *
 * Events that already have a form and registrations that already have a response are skipped, so the migration can
 * run again. Deregistered registrations get no response (like a deregistration with Forms).
 *
 * @package     EventManager
 * @subpackage  Setup
 */
class EventManager_Setup_OptionsMigration
{
    /**
     * copy of the booked options of the registrations (id, event_id, booked_options), see keepBookedOptions()
     */
    public const BOOKED_OPTIONS_LEGACY_TABLE = 'eventmanager_booked_options_legacy';

    protected const OPTION_TABLE = 'eventmanager_option';

    protected const CLASS_CHECKBOX = 'EventManager_Model_CheckboxOption';
    protected const CLASS_TEXT_INPUT = 'EventManager_Model_TextInputOption';
    protected const CLASS_TEXT = 'EventManager_Model_TextOption';
    protected const CLASS_FILE = 'EventManager_Model_FileOption';

    // keyfield ids of the old options
    protected const REQUIRED_YES = 1;
    protected const REQUIRED_IF = 3;
    protected const RULE_TYPE_ALL = 2;
    protected const CRITERIA_YES = 1;
    protected const CRITERIA_NO = 2;
    protected const CRITERIA_IS = 3;
    protected const CRITERIA_IS_NOT = 4;
    protected const CRITERIA_GREATER_OR_EQUAL = 5;
    protected const CRITERIA_SMALLER = 6;

    protected const STATUS_DEREGISTERED = '3';
    protected const MAX_INDENTATION = 5;

    protected Zend_Db_Adapter_Abstract $_db;
    protected string $_language;

    /**
     * @var array<string, mixed>
     */
    protected array $_report = [];

    /**
     * the event that is migrated: its name (report) and option id => item / choice of the form
     */
    protected string $_eventName = '';

    /**
     * @var array<string, array{item: string, choice: ?string, type: string}>
     */
    protected array $_map = [];

    /**
     * where the booked options of the registrations are: the column of the registrations and / or the legacy table
     *
     * @var array{column: bool, legacy: bool}
     */
    protected array $_bookedOptionsSources = ['column' => false, 'legacy' => false];

    /**
     * of the event that is migrated: its registrations with a response, the names of the uploaded files
     *
     * @var array<string, true>
     */
    protected array $_registrationsWithResponse = [];

    /**
     * @var array<string, string>
     */
    protected array $_fileNames = [];

    /**
     * of the event that is migrated: its "only numbers" text inputs that stay text inputs (option id => true), see
     * _getNumbersAsText()
     *
     * @var array<string, true>
     */
    protected array $_numbersAsText = [];

    public function __construct()
    {
        $this->_db = Tinebase_Core::getDb();
        $this->_language = Forms_Controller::getDefaultLanguage();
    }

    /**
     * copies the booked options of the registrations that aren't copied yet into BOOKED_OPTIONS_LEGACY_TABLE (created
     * if missing). The schema updates of the registrations drop the column: on an update from 2025.11 they run before
     * the migration (Tinebase 19.6, EventManager 19.7), so the copy is made before them (EventManager 20.5).
     *
     * creates a table (DDL): call it outside of a transaction
     *
     * @return int number of copied registrations
     */
    public static function keepBookedOptions(Setup_Backend_Abstract $backend): int
    {
        $registrationTable = EventManager_Model_Registration::TABLE_NAME;
        if (!$backend->columnExists('booked_options', $registrationTable)) {
            return 0;
        }
        if (!$backend->tableExists(self::BOOKED_OPTIONS_LEGACY_TABLE)) {
            $backend->createTable(new Setup_Backend_Schema_Table_Xml('<table>
                <name>' . self::BOOKED_OPTIONS_LEGACY_TABLE . '</name>
                <version>1</version>
                <declaration>
                    <field>
                        <name>id</name>
                        <type>text</type>
                        <length>40</length>
                        <notnull>true</notnull>
                    </field>
                    <field>
                        <name>event_id</name>
                        <type>text</type>
                        <length>40</length>
                    </field>
                    <field>
                        <name>booked_options</name>
                        <type>clob</type>
                    </field>
                    <index>
                        <name>id</name>
                        <primary>true</primary>
                        <field>
                            <name>id</name>
                        </field>
                    </index>
                </declaration>
            </table>'), EventManager_Config::APP_NAME, self::BOOKED_OPTIONS_LEGACY_TABLE);
        }

        $db = Tinebase_Core::getDb();
        $legacy = $db->quoteIdentifier(SQL_TABLE_PREFIX . self::BOOKED_OPTIONS_LEGACY_TABLE);
        return $db->query(
            'INSERT INTO ' . $legacy . ' (id, event_id, booked_options)'
            . ' SELECT r.id, r.event_id, r.booked_options FROM '
            . $db->quoteIdentifier(SQL_TABLE_PREFIX . $registrationTable) . ' r'
            . ' LEFT JOIN ' . $legacy . ' l ON l.id = r.id'
            . " WHERE l.id IS NULL AND r.booked_options IS NOT NULL AND r.booked_options NOT IN ('', '[]')"
        )->rowCount();
    }

    /**
     * migrates all events with options and their registrations, each event in its own transaction (call it outside of
     * a transaction, e.g. after the rollBack() of the update); events that fail are in the errors of the report
     *
     * @param bool $dryRun everything runs in a transaction that is rolled back: only the report
     * @return array{events: int, items: int, responses: int, answers: int, skipped: string[], unclear: string[],
     *  places: string[], errors: string[]} report
     */
    public function migrate(bool $dryRun = false): array
    {
        $this->_report = [
            'events'    => 0,
            'items'     => 0,
            'responses' => 0,
            'answers'   => 0,
            'skipped'   => [],
            'unclear'   => [],
            'places'    => [],
            'errors'    => [],
        ];
        $tables = $this->_db->listTables();
        if (!in_array(SQL_TABLE_PREFIX . self::OPTION_TABLE, $tables, true)) {
            return $this->_report;
        }
        $this->_bookedOptionsSources = [
            'column' => array_key_exists('booked_options', $this->_db->describeTable(
                SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME
            )),
            'legacy' => in_array(SQL_TABLE_PREFIX . self::BOOKED_OPTIONS_LEGACY_TABLE, $tables, true),
        ];

        $formController = Forms_Controller_Form::getInstance();
        $responseController = Forms_Controller_FormResponse::getInstance();
        $oldFormMode = $formController->migrationMode(true);
        $oldResponseMode = $responseController->migrationMode(true);
        // the forms and responses are created for their owners, the events and registrations are read as they are
        $restoreAcl = EventManager_Controller::setAclChecks(false);
        // the dry run: everything in one transaction that is rolled back. The migration: one transaction per event -
        // a failed event is rolled back alone and reported (errors), the next run migrates it (events with a form are
        // skipped)
        $transactionManager = Tinebase_TransactionManager::getInstance();
        if ($dryRun) {
            $transactionManager->startTransaction($this->_db);
        }
        try {
            foreach ($this->_getEventIds() as $eventId) {
                $this->_eventName = $eventId;
                $counters = array_intersect_key(
                    $this->_report,
                    array_flip(['events', 'items', 'responses', 'answers'])
                );
                $transactionId = $dryRun ? null : $transactionManager->startTransaction($this->_db);
                try {
                    $this->_migrateEvent($eventId);
                    if (null !== $transactionId) {
                        $transactionManager->commitTransaction($transactionId);
                    }
                } catch (Throwable $t) {
                    if (null !== $transactionId) {
                        $transactionManager->rollBack();
                        Tinebase_Exception::log($t);
                    } elseif (!$transactionManager->hasOpenTransactions()) {
                        // the dry run: the controller of the failed record rolled back all transactions, also the one
                        // of the dry run - the next events would be saved
                        $transactionManager->startTransaction($this->_db);
                    }
                    // nothing of the event is migrated
                    $this->_report = array_merge($this->_report, $counters);
                    $this->_report['errors'][] = $this->_eventName . ': ' . get_class($t) . ' ' . $t->getMessage();
                }
            }
        } finally {
            if ($dryRun) {
                $transactionManager->rollBack();
            }
            $formController->migrationMode($oldFormMode);
            $responseController->migrationMode($oldResponseMode);
            $restoreAcl();
        }

        return $this->_report;
    }

    /**
     * the events (not deleted) with options
     *
     * @return string[]
     */
    protected function _getEventIds(): array
    {
        $option = $this->_db->quoteIdentifier(SQL_TABLE_PREFIX . self::OPTION_TABLE);
        $event = $this->_db->quoteIdentifier(SQL_TABLE_PREFIX . EventManager_Model_Event::TABLE_NAME);
        return $this->_db->fetchCol(
            'SELECT DISTINCT o.event_id FROM ' . $option . ' o JOIN ' . $event . ' e ON e.id = o.event_id'
            . ' WHERE e.is_deleted = 0 ORDER BY o.event_id'
        );
    }

    protected function _migrateEvent(string $eventId): void
    {
        $this->_eventName = $this->_getEventName($eventId);
        $this->_map = [];

        if ($this->_getFormId($eventId)) {
            $this->_report['skipped'][] = $this->_eventName . ': has a form already';
            return;
        }

        $options = $this->_getOptions($eventId);
        $registrations = $this->_getRegistrations($eventId);
        $this->_numbersAsText = $this->_getNumbersAsText($options, $registrations);
        $items = $this->_buildItems($options, $this->_getMultiBookedGroups($options, $registrations));
        foreach ($options as $option) {
            if ((int)$option['is_option_template']) {
                $this->_unclear('options of the old option templates - migrated as a normal form of the event');
                break;
            }
        }

        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_OWNER_MODEL   => EventManager_Model_Event::class,
            Forms_Model_Form::FLD_OWNER_ID      => $eventId,
            Forms_Model_Form::FLD_NAME          => $this->_eventName,
            Forms_Model_Form::FLD_ITEMS         => $items,
        ], true));
        $this->_report['events']++;
        $this->_report['items'] += count($items);

        $form = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());
        // read once for all registrations of the event
        $this->_registrationsWithResponse = $this->_getRegistrationsWithResponse(array_column($registrations, 'id'));
        $this->_fileNames = $this->_getUploadedFileNames($registrations);
        foreach ($registrations as $registration) {
            $this->_migrateRegistration($form, $registration);
        }
        $this->_checkPlaces($form, $options);
    }

    /**
     * @param string[] $registrationIds
     * @return array<string, true> registration id => it has a response
     */
    protected function _getRegistrationsWithResponse(array $registrationIds): array
    {
        if (0 === count($registrationIds)) {
            return [];
        }
        return array_fill_keys($this->_db->fetchCol(
            'SELECT owner_id FROM '
            . $this->_db->quoteIdentifier(SQL_TABLE_PREFIX . Forms_Model_FormResponse::TABLE_NAME)
            . ' WHERE owner_model = ? AND ' . $this->_db->quoteInto('owner_id IN (?)', $registrationIds)
            . ' AND is_deleted = 0',
            [EventManager_Model_Registration::class]
        ), true);
    }

    /**
     * the names of the uploaded files of the registrations (file upload options)
     *
     * @return array<string, string> node id => name (existing files only)
     */
    protected function _getUploadedFileNames(array $registrations): array
    {
        $nodeIds = [];
        foreach ($registrations as $registration) {
            foreach ($registration['booked'] as $booked) {
                $nodeId = (string)($booked['config']['node_id'] ?? '');
                $type = $this->_map[$booked['option']]['type'] ?? null;
                if ('' !== $nodeId && Forms_Model_FormItem::TYPE_FILE_UPLOAD === $type) {
                    $nodeIds[$nodeId] = true;
                }
            }
        }
        $names = [];
        if ($nodeIds) {
            foreach (Tinebase_FileSystem::getInstance()->getMultipleTreeNodes(array_keys($nodeIds)) as $node) {
                if (!$node->is_deleted) {
                    $names[$node->getId()] = (string)$node->name;
                }
            }
        }
        return $names;
    }

    protected function _getEventName(string $eventId): string
    {
        $names = $this->_db->fetchPairs(
            'SELECT language, text FROM ' . $this->_db->quoteIdentifier(SQL_TABLE_PREFIX
                . 'eventmanager_event_localization') . ' WHERE record_id = ? AND type = ?',
            [$eventId, EventManager_Model_Event::FLD_NAME]
        );
        return (string)($names[$this->_language] ?? (reset($names) ?: $eventId));
    }

    protected function _getFormId(string $eventId): ?string
    {
        $id = $this->_db->fetchOne(
            'SELECT id FROM ' . $this->_db->quoteIdentifier(SQL_TABLE_PREFIX . Forms_Model_Form::TABLE_NAME)
            . ' WHERE owner_model = ? AND owner_id = ? AND is_deleted = 0',
            [EventManager_Model_Event::class, $eventId]
        );
        return $id ?: null;
    }

    /**
     * @return array<int, array<string, mixed>> options in their order, config and rules decoded
     */
    protected function _getOptions(string $eventId): array
    {
        $rows = $this->_db->fetchAll(
            'SELECT * FROM ' . $this->_db->quoteIdentifier(SQL_TABLE_PREFIX . self::OPTION_TABLE)
            . ' WHERE event_id = ?',
            [$eventId]
        );
        foreach ($rows as &$row) {
            // the old update scripts don't change the table any more: columns of older versions may be missing
            $row += [
                'name_option'         => '',
                'option_config_class' => null,
                'option_config'       => null,
                'group'               => '',
                'sorting'             => null,
                'level'               => 1,
                'option_required'     => 2,
                'option_rule'         => null,
                'rule_type'           => 1,
                'is_option_template'  => 0,
            ];
            $row['config'] = $this->_decode($row['option_config']);
            $row['rules'] = array_values(array_filter($this->_decode($row['option_rule']), 'is_array'));
            $row['group'] = trim((string)$row['group']);
            $row['sorting'] = null === $row['sorting'] ? PHP_FLOAT_MAX : (float)$row['sorting'];
        }
        unset($row);
        usort($rows, fn($a, $b) => [$a['sorting'], $a['id']] <=> [$b['sorting'], $b['id']]);
        return $rows;
    }

    /**
     * the booked options: from the column of the registrations, or from the copy in the legacy table (the column is
     * dropped before the migration on an update from 2025.11, see keepBookedOptions())
     *
     * @return array<int, array<string, mixed>> registrations (not deleted), booked options decoded
     */
    protected function _getRegistrations(string $eventId): array
    {
        ['column' => $column, 'legacy' => $legacy] = $this->_bookedOptionsSources;
        if (!$column && !$legacy) {
            $this->_unclear('the booked options of the registrations are missing (no column booked_options, no table '
                . self::BOOKED_OPTIONS_LEGACY_TABLE . ') - no responses');
            return [];
        }
        $rows = $this->_db->fetchAll(
            'SELECT r.id, r.status, ' . ($column ? 'r.booked_options' : 'NULL') . ' AS booked_options, '
            . ($legacy ? 'l.booked_options' : 'NULL') . ' AS legacy_booked_options FROM '
            . $this->_db->quoteIdentifier(SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME) . ' r'
            . ($legacy ? ' LEFT JOIN ' . $this->_db->quoteIdentifier(SQL_TABLE_PREFIX
                . self::BOOKED_OPTIONS_LEGACY_TABLE) . ' l ON l.id = r.id' : '')
            . ' WHERE r.event_id = ? AND r.is_deleted = 0',
            [$eventId]
        );
        foreach ($rows as &$row) {
            $row['booked'] = [];
            $bookedOptions = $this->_decode($row['booked_options']) ?: $this->_decode($row['legacy_booked_options']);
            foreach ($bookedOptions as $booked) {
                if (!is_array($booked)) {
                    continue;
                }
                $optionId = is_array($booked['option'] ?? null) ? ($booked['option']['id'] ?? null)
                    : ($booked['option'] ?? null);
                if (!$optionId) {
                    continue;
                }
                $config = $booked['selection_config'] ?? [];
                $row['booked'][] = [
                    'option' => (string)$optionId,
                    'config' => is_array($config) ? $config : $this->_decode($config),
                ];
            }
        }
        unset($row);
        return $rows;
    }

    /**
     * groups in which a registration booked more than one checkbox: they become multi_choice items
     *
     * @return array<string, true>
     */
    protected function _getMultiBookedGroups(array $options, array $registrations): array
    {
        $groupOfOption = [];
        foreach ($options as $option) {
            if ('' !== $option['group'] && self::CLASS_CHECKBOX === $option['option_config_class']) {
                $groupOfOption[$option['id']] = $option['group'];
            }
        }
        $multi = [];
        foreach ($registrations as $registration) {
            $count = [];
            foreach ($registration['booked'] as $booked) {
                $group = $groupOfOption[$booked['option']] ?? null;
                if (null !== $group && $this->_toBool($booked['config']['booked'] ?? false)) {
                    $count[$group] = ($count[$group] ?? 0) + 1;
                }
            }
            foreach ($count as $group => $n) {
                if ($n > 1 && !isset($multi[$group])) {
                    $multi[$group] = true;
                    $this->_unclear(sprintf(
                        'group "%s": a registration booked %d options - multiple choice',
                        $group,
                        $n
                    ));
                }
            }
        }
        return $multi;
    }

    /**
     * "only numbers" text inputs with an answer that is no number or would change as a number (e.g. the leading zero
     * of a phone number or a postal code - the old registration page kept the input as it was): they stay text
     * inputs, so that the answers stay as they were
     *
     * @return array<string, true> option id => true
     */
    protected function _getNumbersAsText(array $options, array $registrations): array
    {
        $numberOptions = [];
        foreach ($options as $option) {
            $onlyNumbers = $this->_toBool($option['config']['only_numbers'] ?? false);
            if (self::CLASS_TEXT_INPUT === $option['option_config_class'] && $onlyNumbers) {
                $numberOptions[$option['id']] = (string)$option['name_option'];
            }
        }
        $count = [];
        foreach ($registrations as $registration) {
            if (self::STATUS_DEREGISTERED === (string)$registration['status']) {
                continue;
            }
            foreach ($registration['booked'] as $booked) {
                $response = trim((string)($booked['config']['response'] ?? ''));
                if (!isset($numberOptions[$booked['option']]) || '' === $response) {
                    continue;
                }
                if (null === $this->_toNumber($response)) {
                    $count[$booked['option']] = ($count[$booked['option']] ?? 0) + 1;
                }
            }
        }
        foreach ($count as $optionId => $n) {
            $this->_unclear(sprintf(
                '"%s": only numbers, but %d %s (e.g. a leading zero) - text input',
                $numberOptions[$optionId],
                $n,
                1 === $n ? 'answer is no number or would change as a number'
                    : 'answers are no numbers or would change as numbers'
            ));
        }
        return array_fill_keys(array_keys($count), true);
    }

    /**
     * the items of the form in the order of the options (a group at the place of its first option)
     *
     * @param array<string, true> $multiBookedGroups
     * @return array<int, array<string, mixed>>
     */
    protected function _buildItems(array $options, array $multiBookedGroups): array
    {
        $groups = [];
        foreach ($options as $option) {
            if ('' !== $option['group']) {
                $groups[$option['group']][] = $option;
            }
        }

        $items = [];
        $rulesOfItems = [];
        $doneGroups = [];
        foreach ($options as $option) {
            $group = $option['group'];
            if ('' === $group) {
                [$item, $rules] = $this->_buildItem($option);
                $items[] = $item;
                $rulesOfItems[$item['id']] = $rules;
                continue;
            }
            if (isset($doneGroups[$group])) {
                continue;
            }
            $doneGroups[$group] = true;

            $checkboxes = array_values(array_filter(
                $groups[$group],
                fn($o) => self::CLASS_CHECKBOX === $o['option_config_class']
            ));
            if (0 === count($checkboxes)) {
                // a group without checkboxes: the name of the group as section, then the options (with checkboxes the
                // choice item has the name of the group)
                $items[] = [
                    'id'                                    => Tinebase_Record_Abstract::generateUID(),
                    Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_SECTION,
                    Forms_Model_FormItem::FLD_LABEL         => $this->_text($group),
                    Forms_Model_FormItem::FLD_INDENTATION   => $this->_indentation(
                        min(array_column($groups[$group], 'level'))
                    ),
                    Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_NO,
                ];
            }
            foreach ($groups[$group] as $groupOption) {
                if (self::CLASS_CHECKBOX !== $groupOption['option_config_class']) {
                    [$item, $rules] = $this->_buildItem($groupOption);
                    $items[] = $item;
                    $rulesOfItems[$item['id']] = $rules;
                } elseif ($groupOption['id'] === $checkboxes[0]['id']) {
                    [$item, $rules] = $this->_buildChoiceItem($group, $checkboxes, isset($multiBookedGroups[$group]));
                    $items[] = $item;
                    $rulesOfItems[$item['id']] = $rules;
                }
            }
        }

        // the rules reference other options: converted when all items are known
        $sorting = 0;
        foreach ($items as &$item) {
            $item[Forms_Model_FormItem::FLD_SORTING] = ++$sorting;
            $this->_setRules($item, $rulesOfItems[$item['id']] ?? null);
        }
        unset($item);
        return $items;
    }

    /**
     * the item of an option without group (or of a group that is not a checkbox)
     *
     * @return array{0: array<string, mixed>, 1: array{rules: array, ruleType: int, required: int}} item, old rules
     */
    protected function _buildItem(array $option): array
    {
        $config = $option['config'];
        $name = (string)$option['name_option'];
        $item = [
            'id'                                    => $option['id'],
            Forms_Model_FormItem::FLD_LABEL         => $this->_text($name),
            Forms_Model_FormItem::FLD_INDENTATION   => $this->_indentation($option['level']),
        ];

        switch ($option['option_config_class']) {
            case self::CLASS_TEXT:
                $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_TEXT;
                $item[Forms_Model_FormItem::FLD_DESCRIPTION] = $this->_text((string)($config['text_option'] ?? ''));
                break;
            case self::CLASS_TEXT_INPUT:
                $maxLength = (int)($config['max_characters'] ?? 0);
                $onlyNumbers = $this->_toBool($config['only_numbers'] ?? false);
                if ($onlyNumbers && !isset($this->_numbersAsText[$option['id']])) {
                    $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_NUMBER;
                } else {
                    $item[Forms_Model_FormItem::FLD_TYPE] = $this->_toBool($config['multiple_lines'] ?? false)
                        ? Forms_Model_FormItem::TYPE_LONG_TEXT
                        : Forms_Model_FormItem::TYPE_SHORT_TEXT;
                    // the old registration page had no maximum length for "only numbers"
                    if ($maxLength > 0 && !$onlyNumbers) {
                        $item[Forms_Model_FormItem::FLD_CONFIG] = [
                            Forms_ItemType_ShortText::CONFIG_MAX_LENGTH => $maxLength,
                        ];
                    }
                }
                break;
            case self::CLASS_CHECKBOX:
                $item[Forms_Model_FormItem::FLD_DESCRIPTION] = $this->_text((string)($config['description'] ?? ''));
                if ($this->_hasPriceOrPlaces($config)) {
                    // the price / places need a choice
                    $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_MULTI_CHOICE;
                    $item[Forms_Model_FormItem::FLD_CHOICES] = [
                        $this->_choice(Tinebase_Record_Abstract::generateUID(), $name, $config, 1),
                    ];
                    $this->_map[$option['id']] = [
                        'item'      => $option['id'],
                        'choice'    => $item[Forms_Model_FormItem::FLD_CHOICES][0]['id'],
                        'type'      => Forms_Model_FormItem::TYPE_MULTI_CHOICE,
                    ];
                } else {
                    // the checkbox to tick as before (not ticked = not booked), not yes / no (the default of a
                    // consent)
                    $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_CONSENT;
                    $item[Forms_Model_FormItem::FLD_CONFIG] = [Forms_ItemType_Consent::CONFIG_YES_NO => false];
                }
                break;
            case self::CLASS_FILE:
                if ($this->_toBool($config['file_upload'] ?? false)) {
                    $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_FILE_UPLOAD;
                } elseif (!empty($config['node_id'])) {
                    $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_FILE_ACK;
                    $item[Forms_Model_FormItem::FLD_CONFIG] = [
                        Forms_ItemType_FileAck::CONFIG_NODE_ID      => (string)$config['node_id'],
                        Forms_ItemType_FileAck::CONFIG_FILE_NAME    => (string)($config['file_name'] ?? ''),
                    ];
                    if (!$this->_toBool($config['file_acknowledgement'] ?? false)) {
                        $this->_unclear(sprintf(
                            '"%s": file to download only - file to acknowledge, not required',
                            $name
                        ));
                        $option['option_required'] = 2;
                    }
                } else {
                    $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_TEXT;
                    $this->_unclear(sprintf('"%s": file option without file and without upload - text', $name));
                }
                break;
            default:
                $item[Forms_Model_FormItem::FLD_TYPE] = Forms_Model_FormItem::TYPE_TEXT;
                $this->_unclear(sprintf('"%s": unknown option type %s - text', $name, $option['option_config_class']));
        }

        $this->_map[$option['id']] ??= ['item' => $option['id'], 'choice' => null, 'type' => $item['type']];
        return [$item, [
            'rules'     => $option['rules'],
            'ruleType'  => (int)$option['rule_type'],
            'required'  => (int)$option['option_required'],
        ]];
    }

    /**
     * the checkboxes of a group: one item with a choice per option (option id = choice id)
     *
     * @return array{0: array<string, mixed>, 1: ?array} item, old rules (null: the options have different rules)
     */
    protected function _buildChoiceItem(string $group, array $checkboxes, bool $multi): array
    {
        $itemId = Tinebase_Record_Abstract::generateUID();
        $type = $multi ? Forms_Model_FormItem::TYPE_MULTI_CHOICE : Forms_Model_FormItem::TYPE_SINGLE_CHOICE;
        $choices = [];
        $descriptions = [];
        foreach ($checkboxes as $i => $checkbox) {
            $name = (string)$checkbox['name_option'];
            $choices[] = $this->_choice($checkbox['id'], $name, $checkbox['config'], $i + 1);
            if ('' !== trim((string)($checkbox['config']['description'] ?? ''))) {
                $descriptions[] = $name . ': ' . trim((string)$checkbox['config']['description']);
            }
            $this->_map[$checkbox['id']] = ['item' => $itemId, 'choice' => $checkbox['id'], 'type' => $type];
        }

        // required: one of the group is required (like the old registration page)
        $required = array_map(fn($c) => (int)$c['option_required'], $checkboxes);
        $rules = null;
        $first = $checkboxes[0];
        $sameRules = true;
        foreach ($checkboxes as $checkbox) {
            if (
                json_encode($this->_ruleKeys($checkbox['rules'])) !== json_encode($this->_ruleKeys($first['rules']))
                || (int)$checkbox['rule_type'] !== (int)$first['rule_type']
            ) {
                $sameRules = false;
            }
        }
        if ($sameRules) {
            $rules = ['rules' => $first['rules'], 'ruleType' => (int)$first['rule_type'], 'required' => 0];
        } else {
            $this->_unclear(sprintf('group "%s": the options have different rules - always shown', $group));
        }
        if (in_array(self::REQUIRED_YES, $required, true)) {
            $requiredType = self::REQUIRED_YES;
        } elseif (in_array(self::REQUIRED_IF, $required, true) && $sameRules) {
            $requiredType = self::REQUIRED_IF;
        } else {
            $requiredType = 2;
        }
        $rules = ($rules ?? ['rules' => [], 'ruleType' => 1]) + [];
        $rules['required'] = $requiredType;

        return [[
            'id'                                    => $itemId,
            Forms_Model_FormItem::FLD_TYPE          => $type,
            Forms_Model_FormItem::FLD_LABEL         => $this->_text($group),
            Forms_Model_FormItem::FLD_DESCRIPTION   => $this->_text(implode("\n", $descriptions)),
            Forms_Model_FormItem::FLD_INDENTATION   => $this->_indentation(min(array_column($checkboxes, 'level'))),
            Forms_Model_FormItem::FLD_CHOICES       => $choices,
        ], $rules];
    }

    /**
     * required / visibility / rules of an item from the old rules
     */
    protected function _setRules(array &$item, ?array $old): void
    {
        $expectsAnswer = Forms_ItemType_Abstract::getInstance($item[Forms_Model_FormItem::FLD_TYPE])->expectsAnswer();
        $item[Forms_Model_FormItem::FLD_REQUIRED] = Forms_Model_FormItem::REQUIRED_NO;
        $item[Forms_Model_FormItem::FLD_VISIBILITY] = Forms_Model_FormItem::VISIBILITY_ALWAYS;
        if (null === $old) {
            return;
        }

        $label = Forms_Controller::getLocalizedText($item[Forms_Model_FormItem::FLD_LABEL], $this->_language);
        $rules = [];
        foreach ($old['rules'] as $oldRule) {
            $rule = $this->_convertRule($oldRule, $item['id'], $label);
            if (null !== $rule) {
                $rules[] = $rule;
            }
        }
        if (count($old['rules']) > 0 && count($rules) < count($old['rules'])) {
            $this->_unclear(sprintf(
                '"%s": %d of %d rules converted',
                $label,
                count($rules),
                count($old['rules'])
            ));
        }

        if (count($rules) > 0) {
            // the old options were shown only if their rules matched
            $item[Forms_Model_FormItem::FLD_RULES] = $rules;
            $item[Forms_Model_FormItem::FLD_VISIBILITY] = Forms_Model_FormItem::VISIBILITY_IF;
            $item[Forms_Model_FormItem::FLD_RULE_MATCH] = self::RULE_TYPE_ALL === $old['ruleType']
                ? Forms_Model_FormItem::RULE_MATCH_ALL
                : Forms_Model_FormItem::RULE_MATCH_ANY;
        }
        if ($expectsAnswer) {
            $item[Forms_Model_FormItem::FLD_REQUIRED] = match (true) {
                self::REQUIRED_YES === $old['required'] => Forms_Model_FormItem::REQUIRED_YES,
                // required if the rules match (an option without rules was never required by "if")
                self::REQUIRED_IF === $old['required'] && count($rules) > 0 => Forms_Model_FormItem::REQUIRED_IF,
                default => Forms_Model_FormItem::REQUIRED_NO,
            };
        }
    }

    /**
     * @return array<string, mixed>|null the rule of Forms, null: can't be converted (reported)
     */
    protected function _convertRule(array $oldRule, string $itemId, string $label): ?array
    {
        $ref = $oldRule['ref_option_field'] ?? null;
        $refId = (string)(is_array($ref) ? ($ref['id'] ?? '') : $ref);
        $criteria = (int)($oldRule['criteria'] ?? self::CRITERIA_YES);
        $value = isset($oldRule['value']) ? (string)$oldRule['value'] : null;
        $target = $this->_map[$refId] ?? null;

        if (null === $target) {
            $this->_unclear(sprintf('"%s": rule references an option that does not exist', $label));
            return null;
        }
        if ($target['item'] === $itemId) {
            $this->_unclear(sprintf('"%s": rule references an option of the same group', $label));
            return null;
        }

        $rule = [Forms_Model_Rule::FLD_ITEM_ID => $target['item']];
        switch ($target['type']) {
            case Forms_Model_FormItem::TYPE_CONSENT:
            case Forms_Model_FormItem::TYPE_FILE_ACK:
            case Forms_Model_FormItem::TYPE_SINGLE_CHOICE:
            case Forms_Model_FormItem::TYPE_MULTI_CHOICE:
                $operator = match ($criteria) {
                    self::CRITERIA_YES  => Forms_Model_Rule::OPERATOR_CHOSEN,
                    self::CRITERIA_NO   => Forms_Model_Rule::OPERATOR_NOT_CHOSEN,
                    default             => null,
                };
                if ($target['choice']) {
                    $rule[Forms_Model_Rule::FLD_CHOICE_ID] = $target['choice'];
                }
                break;
            case Forms_Model_FormItem::TYPE_FILE_UPLOAD:
                $operator = match ($criteria) {
                    self::CRITERIA_YES  => Forms_Model_Rule::OPERATOR_ANSWERED,
                    self::CRITERIA_NO   => Forms_Model_Rule::OPERATOR_NOT_ANSWERED,
                    default             => null,
                };
                break;
            case Forms_Model_FormItem::TYPE_SHORT_TEXT:
            case Forms_Model_FormItem::TYPE_LONG_TEXT:
            case Forms_Model_FormItem::TYPE_NUMBER:
                $operator = match ($criteria) {
                    self::CRITERIA_YES              => Forms_Model_Rule::OPERATOR_ANSWERED,
                    self::CRITERIA_NO               => Forms_Model_Rule::OPERATOR_NOT_ANSWERED,
                    self::CRITERIA_IS               => Forms_Model_Rule::OPERATOR_EQUALS,
                    self::CRITERIA_IS_NOT           => Forms_Model_Rule::OPERATOR_NOT_EQUALS,
                    self::CRITERIA_GREATER_OR_EQUAL => Forms_Model_Rule::OPERATOR_GREATER_OR_EQUAL,
                    self::CRITERIA_SMALLER          => Forms_Model_Rule::OPERATOR_LESS,
                    default                         => null,
                };
                $withValue = [Forms_Model_Rule::OPERATOR_EQUALS, Forms_Model_Rule::OPERATOR_NOT_EQUALS,
                    Forms_Model_Rule::OPERATOR_GREATER_OR_EQUAL, Forms_Model_Rule::OPERATOR_LESS];
                if (in_array($operator, $withValue, true)) {
                    $rule[Forms_Model_Rule::FLD_VALUE] = $value;
                }
                break;
            default:
                $operator = null;
        }

        // Forms refuses a condition that doesn't fit the question it refers to (Forms_Controller_Form::_ruleFits()),
        // e.g. "greater or equal" to a text input that is no number field (the old registration page compared it as a
        // number) - the form of the event would not be saved
        $operators = Forms_Model_Rule::getOperators(Forms_ItemType_Abstract::getInstance($target['type']));
        if (null === $operator || !in_array($operator, $operators, true)) {
            $this->_unclear(sprintf(
                '"%s": rule with criteria %d on a question of type %s',
                $label,
                $criteria,
                $target['type']
            ));
            return null;
        }
        $numeric = [Forms_Model_Rule::OPERATOR_GREATER_OR_EQUAL, Forms_Model_Rule::OPERATOR_LESS];
        if (in_array($operator, $numeric, true) && !is_numeric($value)) {
            $this->_unclear(sprintf(
                '"%s": rule with criteria %d and the value "%s" that is no number',
                $label,
                $criteria,
                $value
            ));
            return null;
        }
        if (self::CRITERIA_SMALLER === $criteria) {
            // the old registration page compared "smaller than" like "is"
            $this->_unclear(sprintf('"%s": rule "smaller than %s" - now really "less than"', $label, $value));
        }
        $rule[Forms_Model_Rule::FLD_OPERATOR] = $operator;
        return $rule;
    }

    /**
     * the response of a registration from its booked options
     */
    protected function _migrateRegistration(Forms_Model_Form $form, array $registration): void
    {
        if (self::STATUS_DEREGISTERED === (string)$registration['status']) {
            return;
        }
        if (0 === count($registration['booked'])) {
            return;
        }
        if (isset($this->_registrationsWithResponse[$registration['id']])) {
            $this->_report['skipped'][] = $this->_eventName . ': registration ' . $registration['id']
                . ' has a response already';
            return;
        }

        $answers = [];
        foreach ($registration['booked'] as $booked) {
            $target = $this->_map[$booked['option']] ?? null;
            if (null === $target) {
                $this->_unclear('registration ' . $registration['id'] . ': answer to an option that does not exist');
                continue;
            }
            $config = $booked['config'];
            $answer = $answers[$target['item']] ?? [Forms_Model_Answer::FLD_ITEM_ID => $target['item']];
            switch ($target['type']) {
                case Forms_Model_FormItem::TYPE_CONSENT:
                    if (!$this->_toBool($config['booked'] ?? false)) {
                        continue 2;
                    }
                    $answer[Forms_Model_Answer::FLD_VALUE_BOOL] = true;
                    break;
                case Forms_Model_FormItem::TYPE_SINGLE_CHOICE:
                case Forms_Model_FormItem::TYPE_MULTI_CHOICE:
                    if (!$this->_toBool($config['booked'] ?? false)) {
                        continue 2;
                    }
                    $answer[Forms_Model_Answer::FLD_VALUE_CHOICES] = array_values(array_unique(array_merge(
                        $answer[Forms_Model_Answer::FLD_VALUE_CHOICES] ?? [],
                        [$target['choice']]
                    )));
                    break;
                case Forms_Model_FormItem::TYPE_FILE_ACK:
                    if (!$this->_toBool($config['file_acknowledgement'] ?? ($config['booked'] ?? false))) {
                        continue 2;
                    }
                    $answer[Forms_Model_Answer::FLD_VALUE_BOOL] = true;
                    break;
                case Forms_Model_FormItem::TYPE_FILE_UPLOAD:
                    $nodeId = (string)($config['node_id'] ?? '');
                    if ('' === $nodeId) {
                        continue 2;
                    }
                    $fileName = $this->_fileNames[$nodeId] ?? null;
                    if (null === $fileName) {
                        $fileName = (string)($config['file_name'] ?? '');
                        $this->_unclear('registration ' . $registration['id'] . ': uploaded file "' . $fileName
                            . '" does not exist');
                    }
                    $answer[Forms_Model_Answer::FLD_VALUE_NODE_ID] = $nodeId;
                    $answer[Forms_Model_Answer::FLD_VALUE_LABEL] = $fileName ?: (string)($config['file_name'] ?? '');
                    break;
                case Forms_Model_FormItem::TYPE_NUMBER:
                    // only answers that are numbers (the others made it a text input, see _getNumbersAsText())
                    $number = $this->_toNumber((string)($config['response'] ?? ''));
                    if (null === $number) {
                        continue 2;
                    }
                    $answer[Forms_Model_Answer::FLD_VALUE_NUMBER] = $number;
                    break;
                case Forms_Model_FormItem::TYPE_SHORT_TEXT:
                case Forms_Model_FormItem::TYPE_LONG_TEXT:
                    $response = (string)($config['response'] ?? '');
                    if ('' === trim($response)) {
                        continue 2;
                    }
                    $answer[Forms_Model_Answer::FLD_VALUE_TEXT] = $response;
                    break;
                default:
                    continue 2;
            }
            $answers[$target['item']] = $answer;
        }
        if (0 === count($answers)) {
            return;
        }

        Forms_Controller_FormResponse::getInstance()->create(new Forms_Model_FormResponse([
            Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
            Forms_Model_FormResponse::FLD_OWNER_MODEL   => EventManager_Model_Registration::class,
            Forms_Model_FormResponse::FLD_OWNER_ID      => $registration['id'],
            Forms_Model_FormResponse::FLD_LANGUAGE      => $this->_language,
            Forms_Model_FormResponse::FLD_ANSWERS       => array_values($answers),
        ], true));
        $this->_report['responses']++;
        $this->_report['answers'] += count($answers);
    }

    /**
     * the places are counted from the answers - differences to the old counters are reported
     */
    protected function _checkPlaces(Forms_Model_Form $form, array $options): void
    {
        Forms_Controller_Choice::getInstance()->recountPlaces($form->getId());
        $choices = [];
        foreach (Forms_Controller_Form::getInstance()->getExpandedForm($form->getId())->items as $item) {
            foreach ($item->{Forms_Model_FormItem::FLD_CHOICES} ?? [] as $choice) {
                $choices[$choice->getId()] = $choice;
            }
        }
        foreach ($options as $option) {
            $target = $this->_map[$option['id']] ?? null;
            if (!$target || !$target['choice'] || !isset($choices[$target['choice']])) {
                continue;
            }
            $old = (int)($option['config']['booked_places'] ?? 0);
            $new = (int)$choices[$target['choice']]->{Forms_Model_Choice::FLD_BOOKED_PLACES};
            if ($old !== $new) {
                $this->_report['places'][] = sprintf(
                    '%s: "%s" %d booked places before, %d from the answers',
                    $this->_eventName,
                    $option['name_option'],
                    $old,
                    $new
                );
            }
        }
    }

    protected function _choice(string $id, string $name, array $config, int $sorting): array
    {
        $totalPlaces = (int)($config['total_places'] ?? 0);
        $price = $config['price'] ?? null;
        return [
            'id'                                => $id,
            Forms_Model_Choice::FLD_LABEL       => $this->_text($name),
            Forms_Model_Choice::FLD_SORTING     => $sorting,
            Forms_Model_Choice::FLD_PRICE       => is_numeric($price) && (float)$price > 0 ? (float)$price : null,
            Forms_Model_Choice::FLD_TOTAL_PLACES => $totalPlaces > 0 ? $totalPlaces : null,
        ];
    }

    protected function _hasPriceOrPlaces(array $config): bool
    {
        return (is_numeric($config['price'] ?? null) && (float)$config['price'] > 0)
            || (int)($config['total_places'] ?? 0) > 0;
    }

    /**
     * the rules without their own ids (to compare the rules of the options of a group)
     */
    protected function _ruleKeys(array $rules): array
    {
        return array_map(function ($rule) {
            $ref = $rule['ref_option_field'] ?? null;
            return [
                is_array($ref) ? ($ref['id'] ?? null) : $ref,
                (int)($rule['criteria'] ?? 0),
                (string)($rule['value'] ?? ''),
            ];
        }, $rules);
    }

    protected function _text(string $text): array
    {
        return '' === trim($text) ? [] : [[
            Tinebase_Record_PropertyLocalization::FLD_LANGUAGE  => $this->_language,
            Tinebase_Record_PropertyLocalization::FLD_TEXT      => $text,
        ]];
    }

    /**
     * the indentation of the question of an option: the level of the option, at most MAX_INDENTATION
     */
    protected function _indentation(mixed $level): int
    {
        return min(max((int)$level, 1), self::MAX_INDENTATION);
    }

    /**
     * the answer to an "only numbers" text input as a number (decimal comma or point), null if it is no number or
     * would change as one: a leading zero, more digits than a float keeps
     */
    protected function _toNumber(string $response): ?float
    {
        $number = str_replace(',', '.', trim($response));
        if (!preg_match('/^-?(0|[1-9]\d*)(\.\d+)?$/', $number) || strlen(preg_replace('/\D/', '', $number)) > 15) {
            return null;
        }
        return (float)$number;
    }

    protected function _toBool(mixed $value): bool
    {
        return true === $value || 1 === $value || in_array($value, ['1', 'true', 'on', 'yes'], true);
    }

    protected function _decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        $decoded = is_string($json) && '' !== $json ? json_decode($json, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    protected function _unclear(string $text): void
    {
        $this->_report['unclear'][] = $this->_eventName . ': ' . $text;
    }
}
