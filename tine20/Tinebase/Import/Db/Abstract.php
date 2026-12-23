<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Import
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2023-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * import data from db
 *
 * @package     Tinebase
 * @subpackage  Import
 */
abstract class Tinebase_Import_Db_Abstract
{
    protected Zend_Db_Adapter_Abstract $_importDb;
    protected ?string $_mainTableName = null;
    protected bool $_duplicateCheck = true;
    protected bool $_mergeExistingRecords = true;
    protected array $_descriptionFields = [];
    protected ?string $_importFilter = null;
    protected ?string $_importOrder = null;
    protected int $_initialPageNumber = 0;
    protected int $_pageCount = 100;

    /**
     * max number of rows of the main table to import (imported or failed) - 0 = no limit
     */
    protected int $_importLimit = 0;

    public function __construct(?Zend_Db_Adapter_Abstract $db = null)
    {
        $this->_importDb = $db ?: Tinebase_Core::getDb();
    }

    /**
     * @param int $limit max number of rows of the main table to import (imported or failed) - 0 = no limit
     * @return $this
     */
    public function setImportLimit(int $limit): self
    {
        $this->_importLimit = max(0, $limit);
        return $this;
    }

    /**
     * @return array of imported IDs
     */
    public function import(): array
    {
        $count = 0;
        $skipcount = 0;
        $failcount = 0;
        $pageNumber = $this->_initialPageNumber;
        $pageCount = $this->_pageCount;
        $importedIds = [];
        do {
            $select = $this->_getSelect(++$pageNumber, $pageCount);
            $stmt = $select->query();
            $rows = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);
            $stmt->closeCursor();
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' fetched ' . count($rows) . ' rows  / pagenumber: ' . $pageNumber);

            foreach ($rows as $row) {
                if ($this->_isImportLimitReached($count + $failcount)) {
                    break;
                }
                try {
                    if ($record = $this->_importRecord($row)) {
                        $count++;
                        $importedIds[] = $record->getId();
                    } else {
                        $failcount++;
                    }
                } catch (Exception $e) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::ERR)) Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__
                        . ' Could not import ' . $this->_mainTableName . ' record: ' . $e);
                    $failcount++;
                }
            }
        } while (count($rows) >= $pageCount && ! $this->_isImportLimitReached($count + $failcount));

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Imported ' . $count . ' records from ' . $this->_mainTableName
                . ' (failcount: ' . $failcount . ' | skipcount: ' . $skipcount . ')'
                . ($this->_isImportLimitReached($count + $failcount)
                    ? ' - stopped at the import limit of ' . $this->_importLimit . ' records' : ''));
        }

        $this->_onAfterImport();

        return $importedIds;
    }

    protected function _isImportLimitReached(int $processedCount): bool
    {
        return $this->_importLimit > 0 && $processedCount >= $this->_importLimit;
    }

    protected function _getSelect(int $pageNumber, int $pageCount): Zend_Db_Select
    {
        $select = $this->_importDb->select()->from($this->_mainTableName)->limitPage($pageNumber, $pageCount);
        if ($this->_importFilter) {
            $select->where($this->_importFilter);
        }
        if ($this->_importOrder) {
            $select->order($this->_importOrder);
        }
        return $select;
    }

    protected function _importRecord($row)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' Importing data from table ' . $this->_mainTableName . ': ' . print_r($row, true));
        }

        $recordToImport = $this->_getRecord($row);

        $controller = $this->_getController();
        try {
            $record = $controller->get($recordToImport->getId());
            if ($this->_mergeExistingRecords) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . ' Merge with existing record');
                }
                $record->merge($recordToImport);
                $record = $controller->update($record);
                $this->_onAfterImportRecord($record, $row);
            } else if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Ignore existing record');
            }
        } catch (Tinebase_Exception_NotFound) {
            $record = $controller->create($recordToImport, $this->_duplicateCheck);
            $this->_onAfterImportRecord($record, $row);
        }

        return $record;
    }

    abstract protected function _getRecord($row): Tinebase_Record_Interface;
    abstract protected function _getController(): Tinebase_Controller_Record_Abstract;

    protected function _onAfterImportRecord(Tinebase_Record_Interface $record, array $row): void
    {
    }

    protected function _onAfterImport(): void
    {
    }

    protected function _getDescription(array $row): string
    {
        $note = '';
        foreach ($this->_descriptionFields as $field) {
            if (! empty($row[$field])) {
                $note .= "$field: " . $row[$field] . "\n";
            }
        }

        return $note;
    }

    protected function _parseTime(?string $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        if (preg_match('/^([0-9][0-9]).([0-9][0-9])/', $value, $matches)) {
            if ($matches[1] >= 0 && $matches[1] < 24 && $matches[2] >=0 && $matches[2] < 59) {
                return $matches[1] . ':' . $matches[2];
            } else {
                return null;
            }
        } else {
            return null;
        }
    }

    protected function _parseFloat(?string $value): ?float
    {
        if ($value !== 0 && empty($value)) {
            return null;
        }

        return (float) preg_replace(['/[\.a-z ]*/i', '/,/'],['','.'], $value);
    }

    /**
     * get data from a table
     *
     * @param string $table
     * @param string $fk
     * @param string $id
     * @return array
     * @throws Zend_Db_Statement_Exception
     */
    protected function _getAdditionalData(string $table, string $fk, string $id): array
    {
        $stmt = $this->_importDb->select()->from($table)->where($fk . ' = ?', $id)->query();
        $result = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);
        $stmt->closeCursor();
        return $result;
    }
}
