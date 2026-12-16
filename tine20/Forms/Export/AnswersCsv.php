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
        $responseCount = $this->_writeFormRows($form, $this->_getExportLanguage());
        $this->_onAfterExportRecords(['totalcount' => $responseCount, 'results' => []]);
    }

    /**
     * the header, then one row per response - chunk by chunk of the responses
     *
     * @return int the number of responses
     */
    protected function _writeFormRows(Forms_Model_Form $form, string $language): int
    {
        return Forms_Controller_Evaluation::getInstance()->walkResponses(
            $form,
            $this->_startAnswerRows($form, $language)
        );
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
