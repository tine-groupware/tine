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

/**
 * participant list of one event with one column per question of its form as xlsx - and the evaluation of the answers
 * on a second sheet. The answers as text (they come from the public registration form and must never become
 * formulas, phone numbers keep their leading zeros), the counts of the evaluation as numbers
 *
 * @package     EventManager
 * @subpackage  Export
 */
class EventManager_Export_RegistrationListXls extends Tinebase_Export_Xls
{
    use EventManager_Export_RegistrationListTrait;
    use Tinebase_Export_SpreadsheetRowsTrait;

    /**
     * the participants on the first sheet, the evaluation of the answers on a second one (like the answers export of
     * Forms) - if the event has a form
     */
    protected function _onAfterExportRecords(array $result)
    {
        parent::_onAfterExportRecords($result);

        $sheet = $this->_spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($this->_translate->_('Participants'), 0, 31));
        $this->_finishSheet($sheet);

        $rows = $this->_exportEvent ? $this->_getEvaluationRows($this->_exportEvent) : [];
        if (count($rows) > 0) {
            $sheet = $this->_startSheet(
                $this->_spreadsheet->createSheet(),
                Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, $this->_locale)->_('Evaluation')
            );
            $this->_writeRows($rows, true);
            $this->_finishSheet($sheet);
            // opened with the participants
            $this->_spreadsheet->setActiveSheetIndex(0);
        }
    }
}
