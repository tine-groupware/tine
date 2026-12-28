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
 * participant list of an event with one column per answered option (csv / xlsx)
 */
class EventManager_Export_RegistrationListTest extends TestCase
{
    protected ?EventManager_Model_Event $_event = null;
    protected string $_eventName = '';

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
        // csv injection escaping of the text input reply
        self::assertSame('\'=1+1', $rows[2][array_search('Food: Allergies', $rows[0], true)]);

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
            $sheet = IOFactory::load($file)->getActiveSheet();
        } finally {
            @unlink($file);
        }

        $rows = $sheet->toArray('', false, false);
        $this->_assertRows($rows);

        // a reply of the public form never becomes a formula
        $column = array_search('Food: Allergies', $rows[0], true) + 1;
        $cell = $sheet->getCell([$column, 3]);
        self::assertSame(DataType::TYPE_STRING, $cell->getDataType());
        self::assertSame('=1+1', $cell->getValue());
        self::assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        // the layout of Tinebase_Export_SpreadsheetRowsTrait: header fixed, auto filter over all rows
        self::assertSame('A2', $sheet->getFreezePane());
        self::assertSame('A1:' . $sheet->getHighestColumn() . count($rows), $sheet->getAutoFilter()->getRange());
        // columns as wide as their longest value (header included), at least 8 and at most 60 characters, plus 2
        $width = fn(string $label) => $sheet->getColumnDimension(
            Coordinate::stringFromColumnIndex(array_search($label, $rows[0], true) + 1)
        )->getWidth();
        self::assertEquals(8 + 2, $width('Bus'));
        self::assertEquals(mb_strlen('Food: Allergies') + 2, $width('Food: Allergies'));
        // the long description of Albers
        self::assertEquals(60 + 2, $width(Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)
            ->_('Description')));

        self::assertStringEndsWith('.xlsx', $export->getDownloadFilename('EventManager', 'xlsx'));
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
     * header: participant contact fields of the form, registration data, then the options:
     *  Bus, Insurance (checkboxes), Food (group of checkboxes), Food: Allergies (text input in the group),
     *  Privacy policy (file acknowledgement)
     *  the text option (output only) gets no column
     */
    protected function _assertRows(array $rows): void
    {
        $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        $adbTranslate = Tinebase_Translation::getTranslation(Addressbook_Config::APP_NAME);
        $contactFields = Addressbook_Model_Contact::getConfiguration()->getFields();
        $label = fn(string $field) => $adbTranslate->_($contactFields[$field]['label']);
        $yes = $translate->_('Yes');
        $no = $translate->_('No');

        self::assertCount(3, $rows, print_r($rows, true));
        $header = $rows[0];
        self::assertSame(
            [$label('n_given'), $label('n_family'), $label('email')],
            array_slice($header, 0, 3),
            print_r($header, true)
        );
        self::assertSame(
            ['Bus', 'Insurance', 'Food', 'Food: Allergies', 'Privacy policy'],
            array_slice($header, -5)
        );
        self::assertNotContains('Please note', $header);
        self::assertContains($translate->_('Status'), $header);
        self::assertContains($translate->_('Registrant'), $header);

        // sorted by participant
        $data = array_map(fn($row) => array_combine($header, $row), array_slice($rows, 1));
        self::assertSame('Albers', $data[0][$label('n_family')]);
        self::assertSame('Zimmermann', $data[1][$label('n_family')]);

        // Albers: no bus, no insurance (not even stored), meat, no reply, no acknowledgement
        self::assertSame($no, $data[0]['Bus']);
        self::assertSame($no, $data[0]['Insurance']);
        self::assertSame('Meat', $data[0]['Food']);
        self::assertSame('', $data[0]['Food: Allergies']);
        self::assertSame($no, $data[0]['Privacy policy']);
        self::assertSame('', $data[0][$translate->_('Registrant')]);

        // Zimmermann: bus, vegetarian, a reply, acknowledged, registered by someone else
        self::assertSame($yes, $data[1]['Bus']);
        self::assertSame($yes, $data[1]['Insurance']);
        self::assertSame('Vegetarian', $data[1]['Food']);
        self::assertStringContainsString('1+1', $data[1]['Food: Allergies']);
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
        $this->_event = EventManager_Controller_Event::getInstance()->create($this->_getEvent($this->_eventName));
        $eventId = $this->_event->getId();

        $bus = $this->_createOption($eventId, 'Bus', 1, EventManager_Model_CheckboxOption::class);
        $insurance = $this->_createOption($eventId, 'Insurance', 2, EventManager_Model_CheckboxOption::class);
        $meat = $this->_createOption($eventId, 'Meat', 3, EventManager_Model_CheckboxOption::class, 'Food');
        $vegetarian = $this->_createOption($eventId, 'Vegetarian', 4, EventManager_Model_CheckboxOption::class, 'Food');
        // a text input in a group of checkboxes gets an own column, labeled with the group
        $allergies = $this->_createOption($eventId, 'Allergies:', 5, EventManager_Model_TextInputOption::class, 'Food');
        $this->_createOption($eventId, 'Please note', 0, EventManager_Model_TextOption::class);
        $privacy = $this->_createOption($eventId, 'Privacy policy', 6, EventManager_Model_FileOption::class);

        $registrationController = EventManager_Controller_Registration::getInstance();
        $registrationController->create($this->_getRegistration($eventId, 'Zimmermann', [
            $this->_getCheckboxBooking($bus, true),
            $this->_getCheckboxBooking($insurance, true),
            $this->_getCheckboxBooking($vegetarian, true),
            new EventManager_Model_BookedOption([
                EventManager_Model_BookedOption::FLD_OPTION => $allergies->getId(),
                EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS =>
                    EventManager_Model_Selections_TextInput::class,
                EventManager_Model_BookedOption::FLD_SELECTION_CONFIG => new EventManager_Model_Selections_TextInput([
                    EventManager_Model_Selections_TextInput::FLD_RESPONSE => '=1+1',
                ], true),
            ], true),
            new EventManager_Model_BookedOption([
                EventManager_Model_BookedOption::FLD_OPTION => $privacy->getId(),
                EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS =>
                    EventManager_Model_Selections_File::class,
                EventManager_Model_BookedOption::FLD_SELECTION_CONFIG => new EventManager_Model_Selections_File([
                    EventManager_Model_Selections_File::FLD_FILE_ACKNOWLEDGMENT => true,
                ], true),
            ], true),
        ], 'zimmermann.parent@example.org'));
        $registrationController->create($this->_getRegistration($eventId, 'Albers', [
            $this->_getCheckboxBooking($bus, false),
            $this->_getCheckboxBooking($meat, true),
        ], null, str_repeat('Arrives one day later, by train. ', 4)));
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
            'options'           => [],
            'registrations'     => [],
            'appointments'      => [],
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS => [
                'n_given'   => ['optional' => true, 'required' => true],
                'n_family'  => ['optional' => true, 'required' => true],
                'email'     => ['optional' => true, 'required' => false],
            ],
        ], true);
    }

    protected function _createOption(
        string $eventId,
        string $name,
        int $sorting,
        string $configClass,
        string $group = ''
    ): EventManager_Model_Option {
        switch ($configClass) {
            case EventManager_Model_CheckboxOption::class:
                $config = new EventManager_Model_CheckboxOption(['total_places' => 10, 'available_places' => 10], true);
                break;
            case EventManager_Model_FileOption::class:
                $tempFile = $this->_getTempFile();
                $config = new EventManager_Model_FileOption([
                    EventManager_Model_FileOption::FLD_NODE_ID   => $tempFile->getId(),
                    EventManager_Model_FileOption::FLD_FILE_NAME => $tempFile->name,
                    EventManager_Model_FileOption::FLD_FILE_TYPE => $tempFile->type,
                    EventManager_Model_FileOption::FLD_FILE_SIZE => $tempFile->size,
                    EventManager_Model_FileOption::FLD_FILE_ACKNOWLEDGMENT => true,
                ], true);
                break;
            case EventManager_Model_TextOption::class:
                $config = new EventManager_Model_TextOption(['text_option' => 'only shown'], true);
                break;
            default:
                $config = new $configClass([], true);
        }

        return EventManager_Controller_Option::getInstance()->create(new EventManager_Model_Option([
            EventManager_Model_Option::FLD_EVENT_ID             => $eventId,
            EventManager_Model_Option::FLD_NAME_OPTION          => $name,
            EventManager_Model_Option::FLD_OPTION_CONFIG_CLASS  => $configClass,
            EventManager_Model_Option::FLD_OPTION_CONFIG        => $config,
            EventManager_Model_Option::FLD_GROUP                => $group,
            EventManager_Model_Option::FLD_SORTING              => $sorting,
            EventManager_Model_Option::FLD_DISPLAY              => '1',
            EventManager_Model_Option::FLD_OPTION_REQUIRED      => '2',
            EventManager_Model_Option::FLD_LEVEL                => '1',
            EventManager_Model_Option::FLD_RULE_TYPE            => '1',
            EventManager_Model_Option::FLD_OPTION_RULE          => [],
        ], true));
    }

    protected function _getCheckboxBooking(
        EventManager_Model_Option $option,
        bool $booked
    ): EventManager_Model_BookedOption {
        return new EventManager_Model_BookedOption([
            EventManager_Model_BookedOption::FLD_OPTION => $option->getId(),
            EventManager_Model_BookedOption::FLD_SELECTION_CONFIG_CLASS =>
                EventManager_Model_Selections_Checkbox::class,
            EventManager_Model_BookedOption::FLD_SELECTION_CONFIG => new EventManager_Model_Selections_Checkbox([
                EventManager_Model_Selections_Checkbox::FLD_BOOKED => $booked,
            ], true),
        ], true);
    }

    protected function _getRegistration(
        string $eventId,
        string $familyName,
        array $bookedOptions,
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
                EventManager_Model_Registration::FLD_BOOKED_OPTIONS     => $bookedOptions,
                EventManager_Model_Registration::FLD_REGISTRATION_DATE  => new Tinebase_DateTime('2026-03-01'),
                EventManager_Model_Registration::FLD_DESCRIPTION        => $description,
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
