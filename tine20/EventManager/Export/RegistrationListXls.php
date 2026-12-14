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

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * participant list of one event with one column per answered option as xlsx
 *
 * @package     EventManager
 * @subpackage  Export
 */
class EventManager_Export_RegistrationListXls extends Tinebase_Export_Xls
{
    use EventManager_Export_RegistrationListTrait;

    /**
     * all values as text: the answers come from the public registration form and must never become formulas,
     * phone numbers keep their leading zeros
     *
     * @param mixed $_value
     * @param ?string $_type
     */
    protected function _writeValue($_value, ?string $_type = null)
    {
        $this->_spreadsheet->getActiveSheet()
            ->getCell(Coordinate::stringFromColumnIndex($this->_columnCount++) . $this->_rowCount)
            ->setValueExplicit((string)$_value, DataType::TYPE_STRING);
    }

    protected function _onAfterExportRecords(array $result)
    {
        parent::_onAfterExportRecords($result);

        $sheet = $this->_spreadsheet->getActiveSheet();
        $lastColumn = $sheet->getHighestColumn();
        $sheet->setTitle(mb_substr($this->_translate->_('Participants'), 0, 31));
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastColumn . $sheet->getHighestRow());
        for ($column = 1; $column <= Coordinate::columnIndexFromString($lastColumn); ++$column) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
        }
    }
}
