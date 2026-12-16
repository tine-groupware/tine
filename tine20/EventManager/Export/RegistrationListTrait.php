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
 * the registration data and one column per question of the form of the event (Forms), in the order of the form
 *
 * - the answers as text like in the answers of Forms (Forms_Controller_FormResponse::getAnswerList()): the chosen
 *   options, the reply, the name of the uploaded file, yes / no
 * - a consent or a file to acknowledge with a single checkbox: yes / no (not ticked is not stored)
 * - sections and texts (output only) get no column
 * - a question whose label another question has too gets the section in front, e.g. "Emergency contact: Phone"
 *
 * used by the csv and the xlsx export (the export definitions are of the model EventManager_Model_Event)
 *
 * @package     EventManager
 * @subpackage  Export
 */
trait EventManager_Export_RegistrationListTrait
{
    use Tinebase_Export_RowsTrait;

    /** @var EventManager_Model_Event|null */
    protected $_exportEvent = null;

    /**
     * the rows are built here instead of iterating the events of the filter
     */
    protected function _exportRecords()
    {
        $this->_exportEvent = $this->_getExportEvent();
        $rows = $this->_getRegistrationListRows($this->_exportEvent);
        $this->_writeRows($rows, true);

        // without the header
        $this->_onAfterExportRecords(['totalcount' => count($rows) - 1, 'results' => []]);
    }

    /**
     * the event of the filter (grid selection or edit dialog) - the export grant of its folder is checked by the event
     * controller
     */
    protected function _getExportEvent(): EventManager_Model_Event
    {
        // the export grant of the folder of the event (the default action)
        $event = $this->_getSingleRecordOfFilter(
            $this->_controller,
            $this->_translate->_('The participant list can only be exported for exactly one event.')
        );
        // with the localized names (for the file name)
        return $this->_controller->get($event->getId());
    }

    /**
     * @return array<int, array<int, string>> the header row first, then one row per registration
     */
    protected function _getRegistrationListRows(EventManager_Model_Event $event): array
    {
        $contactFields = $this->_getParticipantContactFields($event);
        $form = EventManager_Controller_Event::getInstance()->getForm($event->getId());
        $language = Forms_Controller::getAvailableLanguage(
            $this->_locale instanceof Zend_Locale ? $this->_locale->getLanguage() : null
        );
        $answerColumns = $this->_getAnswerColumns($form, $language);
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

            $answers = $this->_getAnswerTexts($registration, $form, $language);
            foreach ($answerColumns as $column) {
                $row[] = $this->_answerToString($column['item'], $answers);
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
     * one column per question of the form, in the order of the form - sections and texts have nothing to answer
     *
     * @param Forms_Model_Form|null $form the expanded form of the event (null: the event has no questions)
     * @return array<int, array{label: string, item: Forms_Model_FormItem}>
     */
    protected function _getAnswerColumns(?Forms_Model_Form $form, string $language): array
    {
        if (null === $form) {
            return [];
        }
        $items = $form->{Forms_Model_Form::FLD_ITEMS}->asArray();
        usort($items, fn($a, $b) => (int)$a->{Forms_Model_FormItem::FLD_SORTING}
            <=> (int)$b->{Forms_Model_FormItem::FLD_SORTING});

        $columns = [];
        $section = '';
        foreach ($items as $item) {
            $label = $this->_questionLabel(
                Forms_Controller::getLocalizedText($item->{Forms_Model_FormItem::FLD_LABEL}, $language)
            );
            if (Forms_Model_FormItem::TYPE_SECTION === $item->{Forms_Model_FormItem::FLD_TYPE}) {
                $section = $label;
            } elseif ($item->expectsAnswer()) {
                $columns[] = ['label' => $label, 'section' => $section, 'item' => $item];
            }
        }

        // e.g. "Emergency contact: Phone" - the label alone is ambiguous
        $labelCount = array_count_values(array_column($columns, 'label'));
        foreach (array_keys($columns) as $index) {
            ['label' => $label, 'section' => $section] = $columns[$index];
            if ($labelCount[$label] > 1 && '' !== $section) {
                $columns[$index]['label'] = $section . ': ' . $label;
            }
            unset($columns[$index]['section']);
        }

        return $columns;
    }

    protected function _questionLabel(string $label): string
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
                EventManager_Model_Registration::FLD_FORM_RESPONSE => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        Forms_Model_FormResponse::FLD_ANSWERS => [],
                    ],
                ],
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
     * the answers of the registration as text: in the language of the response the texts at the time of answering,
     * in another language the current texts of the form
     *
     * @return array<string, string> item id => answer
     */
    protected function _getAnswerTexts(
        EventManager_Model_Registration $registration,
        ?Forms_Model_Form $form,
        string $language
    ): array {
        $response = $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE};
        if (null === $form || !$response instanceof Forms_Model_FormResponse) {
            return [];
        }

        $answers = [];
        $responseController = Forms_Controller_FormResponse::getInstance();
        foreach ($responseController->getAnswerList($response, $language, false, $form) as $answer) {
            $answers[$answer['item_id']] = $answer['value'];
        }
        return $answers;
    }

    /**
     * @param array<string, string> $answers item id => answer
     */
    protected function _answerToString(Forms_Model_FormItem $item, array $answers): string
    {
        $answer = trim($answers[$item->getId()] ?? '');
        $type = $item->getItemType();
        if ('' === $answer && $type instanceof Forms_ItemType_Consent && !$type->isYesNo($item)) {
            // a single checkbox: not ticked is no answer (consent not given / file not acknowledged)
            return $this->_booleanToString(false);
        }
        return $answer;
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
     * the evaluation of the answers of the registrations as rows (Forms_Controller_Evaluation, like the evaluation in
     * the exports of Forms): the header first - no rows: the event has no form
     *
     * @return array<int, array<int, string|int|float>>
     */
    protected function _getEvaluationRows(EventManager_Model_Event $event): array
    {
        $form = EventManager_Controller_Event::getInstance()->getForm($event->getId());
        if (null === $form) {
            return [];
        }
        $evaluationController = Forms_Controller_Evaluation::getInstance();
        return $evaluationController->getRows(
            // the generic words in the language of the export, the texts of the form in a language it has (as the
            // exports of Forms)
            $evaluationController->evaluate(
                $form,
                $this->_locale instanceof Zend_Locale ? $this->_locale->getLanguage() : null
            ),
            Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, $this->_locale)
        );
    }

    /**
     * the first part of the name of the file
     */
    protected function _getDownloadFilenamePrefix(): string
    {
        return $this->_translate->_('Participants');
    }

    /**
     * e.g. Participants_Summer_camp_2026.csv
     */
    public function getDownloadFilename($_appName = null, $_format = null)
    {
        if (null === $this->_exportEvent) {
            return parent::getDownloadFilename($_appName, $_format);
        }

        return $this->_getRowsDownloadFilename(
            $this->_getDownloadFilenamePrefix() . '_' . $this->_getEventName($this->_exportEvent),
            $_format
        );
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
