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
 * the rows of the exports of a form of the app: the answers (one row per response, one column per question, written
 * chunk by chunk of the responses) and the evaluation of the answers (Forms_Controller_Evaluation) - the rows are built
 * here instead of iterating the forms of the filter
 *
 * The answers show what each person answered: in the language of a response the texts at the time of answering (e.g.
 * an option renamed since keeps its old text in the responses before), in other languages the current texts
 * (Forms_Controller_FormResponse::getAnswerList()). The evaluation counts the options by their id, with their current
 * texts.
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
     * the form of the app of the filter (grid selection or edit dialog) - the export grant of its folder is checked by
     * the controller. The forms of owners are exported by their owner (e.g. the participant list of an event), not
     * here - also with the grants of the owner record.
     */
    protected function _getExportForm(): Forms_Model_Form
    {
        $controller = Forms_Controller_Form::getInstance();
        $forms = $controller->search($this->_filter, null, false, false, 'export');
        foreach ($forms->asArray() as $form) {
            if ($form->{Forms_Model_Form::FLD_OWNER_MODEL}) {
                $forms->removeRecord($form);
            }
        }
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
        return Forms_Controller::getAvailableLanguage($this->_getRequestedLanguage());
    }

    /**
     * the language of the export (its headers and generic words, also in the evaluation) - the texts of the form may be
     * in another one (_getExportLanguage())
     */
    protected function _getRequestedLanguage(): ?string
    {
        return $this->_locale instanceof Zend_Locale ? $this->_locale->getLanguage() : null;
    }

    /**
     * writes the header of the answers (received, from, language, one column per question) and returns the writer of
     * the rows of a chunk of responses (one row per response) for Forms_Controller_Evaluation::walkResponses() /
     * evaluate(): the rows are written chunk by chunk - the responses have the grants of their form, the export grant
     * of the form is checked (_getExportForm())
     *
     * @return callable(Tinebase_Record_RecordSet<Forms_Model_FormResponse>): void
     */
    protected function _startAnswerRows(Forms_Model_Form $form, string $language): callable
    {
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
        $this->_writeRows([$header], true);

        $responseController = Forms_Controller_FormResponse::getInstance();
        return function (Tinebase_Record_RecordSet $responses) use ($form, $items, $language, $responseController) {
            $rows = [];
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
            $this->_writeRows($rows);
        };
    }

    /**
     * @param array $evaluation of Forms_Controller_Evaluation::evaluate()
     * @return array<int, array<int, string|int|float>> the header first (question, answer, count, percent, value),
     *  the number of responses, then per question the number of its answers (a single checkbox also the number of
     *  responses that showed it) and the rows of its evaluation - an empty row before each question and each section
     *  (a section stays with its first question), easier to read
     */
    protected function _getEvaluationRows(array $evaluation): array
    {
        $responseCount = $evaluation['responses'];
        $emptyRow = ['', '', '', '', ''];
        $afterSection = false;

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
            $isSection = Forms_Controller_Evaluation::KIND_SECTION === $item['kind'];
            if ($isSection || !$afterSection) {
                $rows[] = $emptyRow;
            }
            $afterSection = $isSection;
            if ($isSection) {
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
            if (isset($item['shown'])) {
                // a single checkbox: the responses that showed it - the base of the percent of its rows
                $rows[] = [
                    $item['label'],
                    $this->_translate->_('Shown'),
                    $item['shown'],
                    $responseCount > 0 ? round($item['shown'] * 100 / $responseCount, 1) : 0.0,
                    '',
                ];
            }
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
     * @param array<int, array<int, string|int|float>> $rows
     * @param bool $withHeader the first row is the header
     */
    protected function _writeRows(array $rows, bool $withHeader = false): void
    {
        foreach (array_values($rows) as $index => $row) {
            $this->_currentRowType = $withHeader && 0 === $index
                ? self::ROW_TYPE_GENERIC_HEADER
                : self::ROW_TYPE_RECORD;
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
