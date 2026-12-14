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
 * participant list of one event with one column per question of its form as xlsx - all values as text (the answers
 * come from the public registration form and must never become formulas, phone numbers keep their leading zeros)
 *
 * @package     EventManager
 * @subpackage  Export
 */
class EventManager_Export_RegistrationListXls extends Tinebase_Export_Xls
{
    use EventManager_Export_RegistrationListTrait;
    use Tinebase_Export_SpreadsheetRowsTrait;

    protected function _onAfterExportRecords(array $result)
    {
        parent::_onAfterExportRecords($result);

        $sheet = $this->_spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr($this->_translate->_('Participants'), 0, 31));
        $this->_finishSheet($sheet);
    }
}
