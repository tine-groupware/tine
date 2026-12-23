<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Import
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Tinebase_Import_Db_Abstract
 *
 * @package     Tinebase
 * @subpackage  Import
 */
class Tinebase_Import_DbTest extends TestCase
{
    protected const SOURCE_ROWS = 5;

    protected string $_sourceTable;

    protected function setUp(): void
    {
        parent::setUp();

        // a temporary table doesn't commit the test transaction and is gone with the connection
        $db = Tinebase_Core::getDb();
        $this->_sourceTable = SQL_TABLE_PREFIX . 'phpunit_import_db_source';
        $db->query('CREATE TEMPORARY TABLE ' . $db->quoteIdentifier($this->_sourceTable)
            . ' (id INT NOT NULL PRIMARY KEY, name VARCHAR(64) NOT NULL)');
        for ($i = 1; $i <= self::SOURCE_ROWS; $i++) {
            $db->insert($this->_sourceTable, ['id' => $i, 'name' => 'import db ' . $i]);
        }
    }

    protected function tearDown(): void
    {
        $db = Tinebase_Core::getDb();
        $db->query('DROP TEMPORARY TABLE IF EXISTS ' . $db->quoteIdentifier($this->_sourceTable));

        parent::tearDown();
    }

    public function testImportLimit()
    {
        $importer = $this->_getImporter();
        $importer->setImportLimit(3);

        $this->_assertImported(['import db 1', 'import db 2', 'import db 3'], $importer->import());
    }

    public function testImportLimitOverSeveralPages()
    {
        $importer = $this->_getImporter(2);
        $importer->setImportLimit(3);

        $this->_assertImported(['import db 1', 'import db 2', 'import db 3'], $importer->import());
    }

    public function testImportWithoutLimit()
    {
        $importer = $this->_getImporter(2);

        $this->_assertImported(
            ['import db 1', 'import db 2', 'import db 3', 'import db 4', 'import db 5'],
            $importer->import()
        );
    }

    protected function _assertImported(array $expectedNames, array $importedIds): void
    {
        $names = Addressbook_Controller_Contact::getInstance()->getMultiple($importedIds)->n_family;
        sort($names);
        self::assertSame($expectedNames, $names);
    }

    protected function _getImporter(int $pageCount = 100): Tinebase_Import_Db_Abstract
    {
        $importer = new class extends Tinebase_Import_Db_Abstract {
            protected bool $_duplicateCheck = false;
            protected ?string $_importOrder = 'id';
            public string $containerId;

            public function setSource(string $table, int $pageCount): void
            {
                $this->_mainTableName = $table;
                $this->_pageCount = $pageCount;
            }

            protected function _getRecord($row): Tinebase_Record_Interface
            {
                return new Addressbook_Model_Contact([
                    'id' => Tinebase_Record_Abstract::generateUID(),
                    'n_family' => $row['name'],
                    'container_id' => $this->containerId,
                ]);
            }

            protected function _getController(): Tinebase_Controller_Record_Abstract
            {
                return Addressbook_Controller_Contact::getInstance();
            }
        };
        $importer->containerId = $this->_getPersonalContainer(Addressbook_Model_Contact::class)->getId();
        $importer->setSource($this->_sourceTable, $pageCount);

        return $importer;
    }
}
