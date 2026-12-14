<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the rows of the exports of a form of the app: the answers (one row per response, one column per question) and the
 * evaluation of the answers (Forms_Controller_Evaluation) - the rows are built here instead of iterating the forms of
 * the filter
 *
 * @package     Forms
 * @subpackage  Export
 */
trait Forms_Export_AnswersTrait
{
    /** @var Forms_Model_Form|null the exported form (expanded) */
    protected $_exportForm = null;

    /** @var array<string, string> user id => name of the sender of a response */
    protected array $_senderNames = [];

    /**
     * the form of the filter (grid selection or edit dialog) - the export grant of its folder is checked by the
     * controller (forms of owners are denied)
     */
    protected function _getExportForm(): Forms_Model_Form
    {
        $controller = Forms_Controller_Form::getInstance();
        $forms = $controller->search($this->_filter, null, false, false, 'export');
        if ($forms->count() !== 1) {
            throw new Tinebase_Exception_SystemGeneric(
                $this->_translate->_('Please choose exactly one form for this export.')
            );
        }
        return $controller->getCachedExpandedForm($forms->getFirstRecord()->getId());
    }

    /**
     * the language of the texts of the form in the export: the language of the export if the form has texts in it
     */
    protected function _getExportLanguage(): string
    {
        return Forms_Controller::getAvailableLanguage(
            $this->_locale instanceof Zend_Locale ? $this->_locale->getLanguage() : null
        );
    }

    /**
     * the responses of the form (oldest first) with their answers - Forms checks no access for responses, the grant of
     * the form is checked (_getExportForm())
     */
    protected function _getExportResponses(Forms_Model_Form $form): Tinebase_Record_RecordSet
    {
        return Forms_Controller_Evaluation::getInstance()->getResponses($form);
    }

    /**
     * @return array<int, array<int, string|int|float>> the header first (received, from, language, one column per
     *  question), then one row per response
     */
    protected function _getAnswerRows(
        Forms_Model_Form $form,
        Tinebase_Record_RecordSet $responses,
        string $language
    ): array {
        $items = array_values(array_filter(
            $form->{Forms_Model_Form::FLD_ITEMS}->asArray(),
            fn(Forms_Model_FormItem $item) => $item->expectsAnswer()
        ));
        usort($items, fn($a, $b) => (int)$a->{Forms_Model_FormItem::FLD_SORTING}
            <=> (int)$b->{Forms_Model_FormItem::FLD_SORTING});

        $header = [
            $this->_translate->_('Received'),
            $this->_translate->_('From'),
            $this->_translate->_('Language'),
        ];
        foreach ($items as $item) {
            $header[] = Forms_Controller::getLocalizedText($item->{Forms_Model_FormItem::FLD_LABEL}, $language);
        }

        $rows = [$header];
        $responseController = Forms_Controller_FormResponse::getInstance();
        foreach ($responses as $response) {
            // in the language of the response the texts at the time of answering
            $values = [];
            foreach ($responseController->getAnswerList($response, $language, true, $form) as $answer) {
                $values[$answer['item_id']] = Forms_Model_FormItem::TYPE_NUMBER === $answer['type']
                    && is_numeric($answer['value'])
                        ? $answer['value'] + 0
                        : $answer['value'];
            }

            $row = [
                $this->_dateTimeToString($response->creation_time),
                $this->_senderToString($response->created_by),
                $this->_languageToString($response->{Forms_Model_FormResponse::FLD_LANGUAGE}),
            ];
            foreach ($items as $item) {
                $row[] = $values[$item->getId()] ?? '';
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @return array<int, array<int, string|int|float>> the header first (question, answer, count, percent, value),
     *  the number of responses, then per question the number of its answers and the rows of its evaluation
     */
    protected function _getEvaluationRows(
        Forms_Model_Form $form,
        Tinebase_Record_RecordSet $responses,
        string $language
    ): array {
        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, $language, $responses);
        $responseCount = $evaluation['responses'];

        $rows = [[
            // the msgids have a plural (names of the models)
            $this->_translate->plural('Question', 'Questions', 1),
            $this->_translate->plural('Answer', 'Answers', 1),
            $this->_translate->_('Count'),
            $this->_translate->_('Percent'),
            $this->_translate->_('Value'),
        ], [
            $this->_translate->_('Responses'), '', $responseCount, '', '',
        ]];
        foreach ($evaluation['items'] as $item) {
            if (Forms_Controller_Evaluation::KIND_SECTION === $item['kind']) {
                $rows[] = [$item['label'], '', '', '', ''];
                continue;
            }
            $rows[] = [
                $item['label'],
                $this->_translate->_('Answered'),
                $item['answered'],
                $responseCount > 0 ? round($item['answered'] * 100 / $responseCount, 1) : 0.0,
                '',
            ];
            foreach ($item['rows'] as $row) {
                $rows[] = array_key_exists('count', $row)
                    ? [$item['label'], $row['label'], $row['count'], $row['percent'], '']
                    // numbers as numbers, dates as text in the language
                    : [$item['label'], $row['label'], '', '', is_string($row['value']) ? $row['text'] : $row['value']];
            }
        }
        return $rows;
    }

    /**
     * @param array<int, array<int, string|int|float>> $rows the header first
     */
    protected function _writeRows(array $rows): void
    {
        foreach ($rows as $index => $row) {
            $this->_currentRowType = 0 === $index ? self::ROW_TYPE_GENERIC_HEADER : self::ROW_TYPE_RECORD;
            $this->_startRow();
            foreach ($row as $value) {
                $this->_writeValue($value);
            }
            $this->_endRow();
        }
    }

    protected function _dateTimeToString($date): string
    {
        if (!$date instanceof DateTime) {
            return '';
        }
        // in the timezone of the user
        return Tinebase_Translation::dateToStringInTzAndLocaleFormat($date, null, $this->_locale, 'datetime');
    }

    /**
     * the name of the user who sent the response, "anonymous" for the public link
     */
    protected function _senderToString($createdBy): string
    {
        $userId = $createdBy instanceof Tinebase_Record_Interface ? (string)$createdBy->getId() : (string)$createdBy;
        if ('' === $userId) {
            return '';
        }
        if (!isset($this->_senderNames[$userId])) {
            try {
                $user = Tinebase_User::getInstance()->getUserById($userId);
                $this->_senderNames[$userId] = Tinebase_User::SYSTEM_USER_ANONYMOUS === $user->accountLoginName
                    ? $this->_translate->_('anonymous')
                    : (string)$user->accountDisplayName;
            } catch (Tinebase_Exception_NotFound) {
                $this->_senderNames[$userId] = '';
            }
        }
        return $this->_senderNames[$userId];
    }

    /**
     * the name of the language of the response in the language of the export
     */
    protected function _languageToString($language): string
    {
        if ($language instanceof Tinebase_Config_KeyFieldRecord) {
            $language = $language->getId();
        }
        $language = (string)$language;
        if ('' === $language) {
            return '';
        }
        $name = Zend_Locale::getTranslation($language, 'language', $this->_locale);
        return is_string($name) && '' !== $name ? $name : $language;
    }

    /**
     * the first part of the name of the file
     */
    protected function _getDownloadFilenamePrefix(): string
    {
        return $this->_translate->_('Answers');
    }

    /**
     * e.g. Answers_Feedback_2026.xlsx
     */
    public function getDownloadFilename($_appName = null, $_format = null)
    {
        if (null === $this->_exportForm) {
            return parent::getDownloadFilename($_appName, $_format);
        }

        $name = $this->_getDownloadFilenamePrefix() . '_' . $this->_exportForm->{Forms_Model_Form::FLD_NAME};
        $name = trim(preg_replace('/[^\p{L}\p{N}.-]+/u', '_', $name), '_');
        // csv: the format is newCsv
        $format = strtolower(preg_replace('/^new/', '', (string)($_format ?: $this->getFormat())));
        return $name . '.' . $format;
    }
}
