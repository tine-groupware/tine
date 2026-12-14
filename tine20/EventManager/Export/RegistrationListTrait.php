<?php

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

declare(strict_types=1);

use Tinebase_ModelConfiguration_Const as TMCC;

/**
 * participant list of one event: one row per registration, the participant contact fields of the registration form,
 * the registration data and one column per option the participants answer
 *
 * - checkbox options of a group (only one of them can be chosen): one column for the group, the chosen option
 * - checkbox options without group: one column each, yes / no
 * - text input options: one column each ("group: option" in a group), the reply
 * - file options: one column each ("group: option" in a group), the name of the uploaded file or yes / no for the
 *   acknowledgement
 * - text options (output only) get no column
 *
 * used by the csv and the xlsx export (the export definitions are of the model EventManager_Model_Event)
 *
 * @package     EventManager
 * @subpackage  Export
 */
trait EventManager_Export_RegistrationListTrait
{
    /** @var EventManager_Model_Event|null */
    protected $_exportEvent = null;

    /**
     * the rows are built here instead of iterating the events of the filter
     */
    protected function _exportRecords()
    {
        $this->_exportEvent = $this->_getExportEvent();
        $rows = $this->_getRegistrationListRows($this->_exportEvent);

        $this->_currentRowType = self::ROW_TYPE_GENERIC_HEADER;
        $this->_writeRegistrationListRow(array_shift($rows));

        $this->_currentRowType = self::ROW_TYPE_RECORD;
        foreach ($rows as $row) {
            $this->_writeRegistrationListRow($row);
        }

        $this->_onAfterExportRecords(['totalcount' => count($rows), 'results' => []]);
    }

    protected function _writeRegistrationListRow(array $row): void
    {
        $this->_startRow();
        foreach ($row as $value) {
            $this->_writeValue($value);
        }
        $this->_endRow();
    }

    /**
     * the event of the filter (grid selection or edit dialog), the acl is checked by the event controller
     */
    protected function _getExportEvent(): EventManager_Model_Event
    {
        $events = $this->_controller->search($this->_filter);
        if ($events->count() !== 1) {
            throw new Tinebase_Exception_SystemGeneric(
                $this->_translate->_('The participant list can only be exported for exactly one event.')
            );
        }
        // with the localized names (for the file name)
        return $this->_controller->get($events->getFirstRecord()->getId());
    }

    /**
     * @return array<int, array<int, string>> the header row first, then one row per registration
     */
    protected function _getRegistrationListRows(EventManager_Model_Event $event): array
    {
        $contactFields = $this->_getParticipantContactFields($event);
        $answerColumns = $this->_getAnswerColumns($event);
        $contactModelFields = Addressbook_Model_Contact::getConfiguration()->getFields();
        $adbTranslate = Tinebase_Translation::getTranslation(Addressbook_Config::APP_NAME, $this->_locale);

        $header = [];
        foreach ($contactFields as $field) {
            $header[] = isset($contactModelFields[$field][TMCC::LABEL])
                ? $adbTranslate->_($contactModelFields[$field][TMCC::LABEL])
                : $field;
        }
        $header[] = $this->_translate->_('Function');
        $header[] = $this->_translate->_('Status');
        $header[] = $this->_translate->_('Source');
        $header[] = $this->_translate->_('Registration date');
        $header[] = $this->_translate->_('Registrant');
        $header[] = $this->_translate->_('Registrant E-Mail');
        $header[] = $this->_translate->_('Description');
        foreach ($answerColumns as $column) {
            $header[] = $column['label'];
        }

        $rows = [$header];
        foreach ($this->_getRegistrations($event) as $registration) {
            $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
            $registrant = $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT}
                ? $registration->{EventManager_Model_Registration::FLD_REGISTRANT}
                : null;
            $registrant = $registrant instanceof Tinebase_Record_Interface ? $registrant : null;

            $row = [];
            foreach ($contactFields as $field) {
                $row[] = $participant instanceof Tinebase_Record_Interface
                    ? $this->_contactFieldToString($participant, $field, $contactModelFields[$field] ?? [])
                    : '';
            }
            $row[] = $this->_keyFieldToString(
                EventManager_Config::REGISTRATION_FUNCTION,
                $registration->{EventManager_Model_Registration::FLD_FUNCTION}
            );
            $row[] = $this->_keyFieldToString(
                EventManager_Config::REGISTRATION_STATUS,
                $registration->{EventManager_Model_Registration::FLD_STATUS}
            );
            $row[] = $this->_keyFieldToString(
                EventManager_Config::REGISTRATION_SOURCE,
                $registration->{EventManager_Model_Registration::FLD_SOURCE}
            );
            $row[] = $this->_dateToString($registration->{EventManager_Model_Registration::FLD_REGISTRATION_DATE});
            $row[] = $registrant ? (string)$registrant->getTitle() : '';
            $row[] = $registrant ? (string)$registrant->email : '';
            $row[] = (string)$registration->{EventManager_Model_Registration::FLD_DESCRIPTION};

            $bookedOptions = $this->_getBookedOptionsByOptionId($registration);
            foreach ($answerColumns as $column) {
                $row[] = $this->_answerToString($column, $bookedOptions);
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * the contact fields of the registration form of the participant (in the order of the form), at least the name
     */
    protected function _getParticipantContactFields(EventManager_Model_Event $event): array
    {
        $enabled = EventManager_Model_ContactFields::getEnabledFields(
            $event->{EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS}
        );
        return array_values(array_intersect(
            EventManager_Model_ContactFields::FIELDS,
            array_merge(EventManager_Model_ContactFields::DEFAULT_REQUIRED_FIELDS, $enabled)
        ));
    }

    /**
     * one column per option the participants answer, in the order of the options on the website
     *
     * @return array<int, array{label: string, type: string, options: array<string, string>}>
     *  options: option id => option name
     */
    protected function _getAnswerColumns(EventManager_Model_Event $event): array
    {
        $options = EventManager_Controller_Option::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Option::class, [
                [
                    'field' => EventManager_Model_Option::FLD_EVENT_ID,
                    'operator' => 'equals',
                    'value' => $event->getId()
                ],
            ])
        )->asArray();

        // like the website: by sorting, options with the same sorting keep their order
        $position = array_flip(array_map(fn(EventManager_Model_Option $option) => $option->getId(), $options));
        usort($options, function (EventManager_Model_Option $a, EventManager_Model_Option $b) use ($position) {
            return [(float)$a->{EventManager_Model_Option::FLD_SORTING}, $position[$a->getId()]]
                <=> [(float)$b->{EventManager_Model_Option::FLD_SORTING}, $position[$b->getId()]];
        });

        $columns = [];
        $groupColumns = [];
        foreach ($options as $option) {
            $name = $this->_optionLabel((string)$option->{EventManager_Model_Option::FLD_NAME_OPTION});
            $group = $this->_optionLabel((string)$option->{EventManager_Model_Option::FLD_GROUP});
            // e.g. "Emergency contact: Phone" - the name alone is ambiguous
            $label = '' === $group ? $name : $group . ': ' . $name;

            switch ($option->{EventManager_Model_Option::FLD_OPTION_CONFIG_CLASS}) {
                case EventManager_Model_CheckboxOption::class:
                    if ('' === $group) {
                        $columns[] = ['label' => $name, 'type' => 'checkbox', 'options' => [$option->getId() => $name]];
                    } elseif (isset($groupColumns[$group])) {
                        $columns[$groupColumns[$group]]['options'][$option->getId()] = $name;
                    } else {
                        $groupColumns[$group] = count($columns);
                        $columns[] = ['label' => $group, 'type' => 'group', 'options' => [$option->getId() => $name]];
                    }
                    break;
                case EventManager_Model_TextInputOption::class:
                    $columns[] = ['label' => $label, 'type' => 'text', 'options' => [$option->getId() => $name]];
                    break;
                case EventManager_Model_FileOption::class:
                    $columns[] = ['label' => $label, 'type' => 'file', 'options' => [$option->getId() => $name]];
                    break;
                default:
                    // text options are only shown, there is nothing to answer
                    break;
            }
        }

        return $columns;
    }

    protected function _optionLabel(string $label): string
    {
        return rtrim(trim($label), ': ');
    }

    protected function _getRegistrations(EventManager_Model_Event $event): array
    {
        $registrations = EventManager_Controller_Registration::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                [
                    'field' => EventManager_Model_Registration::FLD_EVENT_ID,
                    'operator' => 'equals',
                    'value' => $event->getId()
                ],
            ])
        );

        (new Tinebase_Record_Expander(EventManager_Model_Registration::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                EventManager_Model_Registration::FLD_PARTICIPANT => [],
                EventManager_Model_Registration::FLD_REGISTRANT  => [],
            ],
        ]))->expand($registrations);

        // like the registration grid of the event: by participant
        $registrations = $registrations->asArray();
        $collator = new Collator((string)$this->_locale);
        usort($registrations, function ($a, $b) use ($collator) {
            return $collator->compare($this->_participantSortName($a), $this->_participantSortName($b));
        });

        return $registrations;
    }

    protected function _participantSortName(EventManager_Model_Registration $registration): string
    {
        $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
        if (!$participant instanceof Tinebase_Record_Interface) {
            return '';
        }
        return trim($participant->n_family . ' ' . $participant->n_given);
    }

    /**
     * @return array<string, EventManager_Model_BookedOption> option id => booked option
     */
    protected function _getBookedOptionsByOptionId(EventManager_Model_Registration $registration): array
    {
        $result = [];
        foreach ($registration->{EventManager_Model_Registration::FLD_BOOKED_OPTIONS} ?? [] as $bookedOption) {
            $option = $bookedOption->{EventManager_Model_BookedOption::FLD_OPTION};
            $optionId = $option instanceof Tinebase_Record_Interface ? $option->getId() : $option;
            if (is_string($optionId) && '' !== $optionId) {
                $result[$optionId] = $bookedOption;
            }
        }
        return $result;
    }

    /**
     * @param array{label: string, type: string, options: array<string, string>} $column
     * @param array<string, EventManager_Model_BookedOption> $bookedOptions
     */
    protected function _answerToString(array $column, array $bookedOptions): string
    {
        $answers = [];
        $answered = false;
        foreach ($column['options'] as $optionId => $name) {
            if (!isset($bookedOptions[$optionId])) {
                continue;
            }
            $answered = true;
            $selection = $bookedOptions[$optionId]->{EventManager_Model_BookedOption::FLD_SELECTION_CONFIG};

            switch ($column['type']) {
                case 'group':
                    if ($selection instanceof EventManager_Model_Selections_Checkbox && $selection->booked) {
                        $answers[] = $name;
                    }
                    break;
                case 'checkbox':
                    $answers[] = $this->_booleanToString(
                        $selection instanceof EventManager_Model_Selections_Checkbox && $selection->booked
                    );
                    break;
                case 'text':
                    if ($selection instanceof EventManager_Model_Selections_TextInput) {
                        $answers[] = trim((string)$selection->response);
                    }
                    break;
                case 'file':
                    if (!$selection instanceof EventManager_Model_Selections_File) {
                        break;
                    }
                    if ($selection->{EventManager_Model_Selections_File::FLD_FILE_UPLOAD}) {
                        $answers[] = (string)$selection->{EventManager_Model_Selections_File::FLD_FILE_NAME}
                            ?: $this->_booleanToString(true);
                    } else {
                        $answers[] = $this->_booleanToString(
                            (bool)$selection->{EventManager_Model_Selections_File::FLD_FILE_ACKNOWLEDGMENT}
                        );
                    }
                    break;
            }
        }

        if (!$answered) {
            // only the submitted replies are stored: a checkbox / document without one is not booked / acknowledged
            return in_array($column['type'], ['checkbox', 'file'], true) ? $this->_booleanToString(false) : '';
        }
        return implode(', ', $answers);
    }

    protected function _booleanToString(bool $value): string
    {
        return $value ? $this->_translate->_('Yes') : $this->_translate->_('No');
    }

    protected function _contactFieldToString(Tinebase_Record_Interface $contact, string $field, array $config): string
    {
        $value = $contact->{$field};
        if (null === $value || '' === $value) {
            return '';
        }

        if ($value instanceof DateTime) {
            // birthday: midnight in the timezone of the user who entered it
            return Tinebase_Translation::dateToStringInTzAndLocaleFormat($value, null, $this->_locale, 'date');
        }
        if (str_ends_with($field, '_countryname')) {
            return Tinebase_Translation::getCountryNameByRegionCode($value, $this->_locale) ?: (string)$value;
        }
        if (($config[TMCC::TYPE] ?? null) === TMCC::TYPE_KEY_FIELD && isset($config[TMCC::NAME])) {
            return $this->_keyFieldToString(
                $config[TMCC::NAME],
                $value,
                $config[TMCC::CONFIG][TMCC::APPLICATION] ?? Addressbook_Config::APP_NAME
            );
        }

        return is_scalar($value) ? (string)$value : '';
    }

    protected function _keyFieldToString(
        string $configName,
        $value,
        string $appName = EventManager_Config::APP_NAME
    ): string {
        if ($value instanceof Tinebase_Config_KeyFieldRecord) {
            $value = $value->getId();
        }
        if (null === $value || '' === $value) {
            return '';
        }

        $keyField = Tinebase_Config::getAppConfig($appName)->get($configName);
        $record = $keyField instanceof Tinebase_Config_KeyField ? $keyField->records->getById($value) : null;
        if (!$record) {
            return (string)$value;
        }
        return Tinebase_Translation::getTranslation($appName, $this->_locale)->_((string)$record->value);
    }

    protected function _dateToString($date): string
    {
        if (!$date instanceof DateTime) {
            return '';
        }
        // a date without time: no conversion into the timezone of the user
        return Tinebase_Translation::dateToStringInTzAndLocaleFormat(
            $date,
            $date->getTimezone()->getName(),
            $this->_locale,
            'date'
        );
    }

    /**
     * e.g. Participants_Summer_camp_2026.csv
     */
    public function getDownloadFilename($_appName = null, $_format = null)
    {
        if (null === $this->_exportEvent) {
            return parent::getDownloadFilename($_appName, $_format);
        }

        $name = $this->_translate->_('Participants') . '_' . $this->_getEventName($this->_exportEvent);
        $name = trim(preg_replace('/[^\p{L}\p{N}.-]+/u', '_', $name), '_');
        // csv: the format is newCsv
        $format = strtolower(preg_replace('/^new/', '', (string)($_format ?: $this->getFormat())));
        return $name . '.' . $format;
    }

    /**
     * the name in the language of the export, else the first one
     */
    protected function _getEventName(EventManager_Model_Event $event): string
    {
        $name = $event->{EventManager_Model_Event::FLD_NAME};
        if (!$name instanceof Tinebase_Record_RecordSet || 0 === $name->count()) {
            return is_string($name) ? $name : '';
        }
        $language = $this->_locale instanceof Zend_Locale ? $this->_locale->getLanguage() : null;
        $localization = $name->find(EventManager_Model_EventLocalization::FLD_LANGUAGE, $language)
            ?: $name->getFirstRecord();
        return (string)$localization->{EventManager_Model_EventLocalization::FLD_TEXT};
    }
}
