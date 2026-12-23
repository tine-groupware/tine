<?php

/**
 * tine Groupware
 *
 * @package     Tinebase
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

declare(strict_types=1);

/**
 * an export of rows built by the export (instead of one row per record of the filter): e.g. the participants of one
 * event, the answers to one form - for the exports with rows (Tinebase_Export_Xls, _Ods, _CsvNew). The export
 * overrides _exportRecords(): it gets the record of the filter (_getSingleRecordOfFilter()), writes the header and
 * the rows (_writeRows()) and calls _onAfterExportRecords().
 *
 * @package     Tinebase
 * @subpackage  Export
 */
trait Tinebase_Export_RowsTrait
{
    /**
     * the one record of the filter (grid selection or edit dialog) - the controller checks the grant of $action
     *
     * @param string $message (translated) if the filter has not exactly one record
     * @param string $action of the grant check - default: the export grant, like the export of the records of a
     *  filter (Tinebase_Export_Abstract::_exportRecords())
     * @throws Tinebase_Exception_SystemGeneric not exactly one record
     */
    protected function _getSingleRecordOfFilter(
        Tinebase_Controller_Record_Abstract $controller,
        string $message,
        string $action = 'export'
    ): Tinebase_Record_Interface {
        $records = $controller->search($this->_filter, null, false, false, $action);
        if ($records->count() !== 1) {
            throw new Tinebase_Exception_SystemGeneric($message);
        }
        return $records->getFirstRecord();
    }

    /**
     * writes the rows, one value per column - the first row as header ($withHeader)
     *
     * @param iterable<array<int|string, mixed>> $rows
     */
    protected function _writeRows(iterable $rows, bool $withHeader = false): void
    {
        $first = true;
        foreach ($rows as $row) {
            $this->_currentRowType = $withHeader && $first ? self::ROW_TYPE_GENERIC_HEADER : self::ROW_TYPE_RECORD;
            $first = false;
            $this->_startRow();
            foreach ($row as $value) {
                $this->_writeValue($value);
            }
            $this->_endRow();
        }
    }

    /**
     * the name of the file after the exported record: e.g. Participants_Summer_party_2026.xlsx - only letters, digits,
     * "." and "-" (the rest as "_")
     *
     * @param string $name e.g. the translated kind of the export and the name of the record
     * @param ?string $format default: the format of the export (newCsv: csv)
     */
    protected function _getRowsDownloadFilename(string $name, ?string $format = null): string
    {
        $name = trim((string)preg_replace('/[^\p{L}\p{N}.-]+/u', '_', $name), '_');
        $format = strtolower((string)preg_replace('/^new/', '', (string)($format ?: $this->getFormat())));
        return $name . '.' . $format;
    }
}
