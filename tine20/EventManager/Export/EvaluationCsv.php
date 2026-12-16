<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the evaluation of the answers of the registrations of one event as csv, like the evaluation (csv) of a form of the
 * app Forms: per question of the form of the event the number of its answers and the rows of its evaluation
 *
 * @package     EventManager
 * @subpackage  Export
 */
class EventManager_Export_EvaluationCsv extends Tinebase_Export_CsvNew
{
    use EventManager_Export_RegistrationListTrait;

    /**
     * the rows of the evaluation instead of the participants
     */
    protected function _exportRecords()
    {
        $this->_exportEvent = $this->_getExportEvent();
        $rows = $this->_getEvaluationRows($this->_exportEvent);
        if (0 === count($rows)) {
            throw new Tinebase_Exception_SystemGeneric(
                $this->_translate->_('The event has no form, there are no answers to evaluate.')
            );
        }

        $this->_writeRows($rows, true);

        $this->_onAfterExportRecords(['totalcount' => count($rows) - 1, 'results' => []]);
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

    protected function _getDownloadFilenamePrefix(): string
    {
        return Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, $this->_locale)->_('Evaluation');
    }
}
