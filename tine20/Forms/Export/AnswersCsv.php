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
 * the answers of the responses of a form of the app as csv: one row per response, one column per question
 *
 * @package     Forms
 * @subpackage  Export
 */
class Forms_Export_AnswersCsv extends Tinebase_Export_CsvNew
{
    use Forms_Export_AnswersTrait;

    protected function _exportRecords()
    {
        $form = $this->_exportForm = $this->_getExportForm();
        $responses = $this->_getExportResponses($form);
        $this->_writeRows($this->_getRows($form, $responses, $this->_getExportLanguage()));
        $this->_onAfterExportRecords(['totalcount' => $responses->count(), 'results' => []]);
    }

    /**
     * @return array<int, array<int, string|int|float>> the header first
     */
    protected function _getRows(Forms_Model_Form $form, Tinebase_Record_RecordSet $responses, string $language): array
    {
        return $this->_getAnswerRows($form, $responses, $language);
    }

    /**
     * numbers as they are (no escaping of negative numbers), texts escaped against formulas
     *
     * @param mixed $_value
     * @param ?string $_type
     */
    protected function _writeValue($_value, ?string $_type = null)
    {
        if (is_int($_value) || is_float($_value)) {
            $this->_currentRow[] = (string)$_value;
            return;
        }
        parent::_writeValue((string)$_value, $_type);
    }
}
