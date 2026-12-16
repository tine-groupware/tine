<?php
/**
 * Tine 2.0
 * 
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2008-2020 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'TestHelper.php';

class Tinebase_TransactionManagerTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var string
     */
    protected $_testTableName = null;
    
    /**
     * @var Tinebase_TransactionManager
     */
    protected $_instance = NULL;
    
    protected static $_tableXML = '
        <table>
            <name>transactiontest</name>
            <version>1</version>
            <declaration>
                <field>
                    <name>Column1</name>
                    <type>text</type>
                    <length>64</length>
                </field>
                <field>
                    <name>contact_id</name>
                    <type>text</type>
                    <length>64</length>
                </field>
            </declaration>
        </table>
    ';
    
    /**
     * setup test
     */
    protected function setUp(): void
    {
        $setupBackend = Setup_Backend_Factory::factory();
        $setupBackend->dropTable('transactiontest');
        $setupBackend->createTable(new Setup_Backend_Schema_Table_Xml(self::$_tableXML));

        $this->_testTableName = SQL_TABLE_PREFIX . 'transactiontest';
        $this->_instance      = Tinebase_TransactionManager::getInstance();
    }

    protected function tearDown(): void
    {
        // a failed test must not leave its transaction to the next tests
        if ($this->_instance->hasOpenTransactions()) {
            $this->_instance->rollBack();
        }
    }

    /**
     * This method is called after the last test of this test class is run.
     *
     * @since Method available since Release 3.4.0
     */
    public static function tearDownAfterClass(): void
    {
        $setupBackend = Setup_Backend_Factory::factory();
        $setupBackend->dropTable('transactiontest');
    }
    
    /**
     * test getInstance()
     */
    public function testGetInstance()
    {
        $instance = Tinebase_TransactionManager::getInstance();
        $this->assertTrue($instance instanceof Tinebase_TransactionManager, 'Could not get an instance of Tinebase_TransactionManager');
    }
    
    /**
     * tests transaction ids
     */
    public function testUniqueTransactionIds()
    {
        $db = Zend_Registry::get('dbAdapter');
        
        $transactionId01 = $this->_instance->startTransaction($db);
        $this->assertEquals('string', gettype($transactionId01), 'TransactionId is not a string');
        $this->assertGreaterThan(10, strlen($transactionId01) , 'TransactionId is weak');
        
        $transactionId02 = $this->_instance->startTransaction($db);
        $this->assertNotEquals($transactionId01, $transactionId02, 'TransactionId is not unique');
        
        $this->_instance->rollBack();
    }
    
    /**
     * test transaction exception on non transactionable
     */
    public function testNonTransactionable()
    {
        $date = Tinebase_DateTime::now();
        $this->expectException('Tinebase_Exception_UnexpectedValue');
        $this->_instance->startTransaction($date);
    }
    
    /**
     * test one single transaction
     */
    public function testOneDbSingleTransaction()
    {
        $db = Zend_Registry::get('dbAdapter');

        $transactionId = $this->_instance->startTransaction($db);
        $db->insert($this->_testTableName, array(
            'Column1' => $transactionId
        ));
        $this->_instance->commitTransaction($transactionId);
        
        $columns = $db->fetchAll("SELECT * FROM " . $this->_testTableName . " WHERE " . $db->quoteInto($db->quoteIdentifier('Column1') . ' = ?', $transactionId) . ";");
        $this->assertEquals(1, count($columns), 'Transaction failed');
        $this->assertEquals($transactionId, $columns[0]['Column1'], 'Transaction was not executed properly');
    }

    /**
     * 
     */
    public function testOneDbRollback()
    {
        $db = Zend_Registry::get('dbAdapter');

        $transactionId = $this->_instance->startTransaction($db);
        $db->insert($this->_testTableName, array(
            'Column1' => $transactionId
        ));
        $this->_instance->rollBack();
        
        $columns = $db->fetchAll("SELECT * FROM " . $this->_testTableName . " WHERE " . $db->quoteInto($db->quoteIdentifier('Column1') . ' = ?', $transactionId) . ";");
        $this->assertSame(0, count($columns));
    }
    
    /**
     * tests if nested transactions will be rolled back, if the outer fails
     */
    public function testNestedTransactions()
    {
        $c1 = Sales_Controller_Contract::getInstance();
        $c2 = Tinebase_Controller_EvaluationDimensionItem::getInstance();
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_EvaluationDimension::class, [
            ['field' => Tinebase_Model_EvaluationDimension::FLD_NAME, 'operator' => 'equals', 'value' => Tinebase_Model_EvaluationDimension::COST_CENTER],
        ]), null, new Tinebase_Record_Expander(Tinebase_Model_EvaluationDimension::class, Tinebase_Model_EvaluationDimension::getConfiguration()->jsonExpander))->getFirstRecord();

        $tm = Tinebase_TransactionManager::getInstance();
        
        $tm->startTransaction(Tinebase_Core::getDb());

        try {
            // create cost center
            $costCenter = $c2->create(new Tinebase_Model_EvaluationDimensionItem(
                array('name' => 'unittest123', 'number' => 123, Tinebase_Model_EvaluationDimensionItem::FLD_EVALUATION_DIMENSION_ID => $cc->getId())
            ));

            // exception should be thrown (title needed)
            $c1->create(new Sales_Model_Contract(array()));
            
        } catch (Exception $e) {
            $tm->rollBack();
        }
        
        $this->expectException('Tinebase_Exception_NotFound');
        
        // try to get the created cost center
        $c2->get($costCenter->getId());
    }

    /**
     * a deadlock / snapshot conflict: the transaction is rolled back and run again - the rows of the failed try are
     * gone
     */
    public function testRetryOnDbConflict(): void
    {
        $db = Zend_Registry::get('dbAdapter');
        $value = Tinebase_Record_Abstract::generateUID();
        $calls = 0;
        $result = $this->_instance->retryOnDbConflict(function () use ($db, $value, &$calls) {
            $calls++;
            $transactionId = $this->_instance->startTransaction($db);
            $db->insert($this->_testTableName, ['Column1' => $value, 'contact_id' => (string)$calls]);
            if (1 === $calls) {
                // like the controllers: the transaction is still open when the exception leaves $fn
                throw $this->_getDbConflict();
            }
            $this->_instance->commitTransaction($transactionId);
            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertSame(2, $calls);
        $this->assertFalse($this->_instance->hasOpenTransactions());
        $rows = $db->fetchCol('SELECT ' . $db->quoteIdentifier('contact_id') . ' FROM ' . $this->_testTableName
            . ' WHERE ' . $db->quoteInto($db->quoteIdentifier('Column1') . ' = ?', $value));
        $this->assertSame(['2'], $rows, 'the insert of the failed try is rolled back');
    }

    /**
     * no retry for other exceptions, after the last try, and inside an open transaction (the conflict rolled back the
     * transaction of the caller)
     */
    public function testRetryOnDbConflictGivesUp(): void
    {
        $conflict = $this->_getDbConflict();
        $cases = [
            'other exception'   => [new Tinebase_Exception_NotFound('not found'), 3, false, 1],
            'conflict, 3 tries' => [$conflict, 3, false, 3],
            'conflict, 1 try'   => [$conflict, 1, false, 1],
            'open transaction'  => [$conflict, 3, true, 1],
        ];
        $db = Zend_Registry::get('dbAdapter');
        foreach ($cases as $case => [$exception, $tries, $openTransaction, $expectedCalls]) {
            $transactionId = $openTransaction ? $this->_instance->startTransaction($db) : null;
            $calls = 0;
            $thrown = null;
            try {
                $this->_instance->retryOnDbConflict(function () use ($exception, &$calls) {
                    $calls++;
                    throw $exception;
                }, $tries);
            } catch (Exception $e) {
                $thrown = $e;
            } finally {
                if ($transactionId) {
                    $this->assertTrue($this->_instance->hasOpenTransactions(), $case . ': the caller rolls back');
                    $this->_instance->rollBack();
                }
            }
            $this->assertSame($exception, $thrown, $case);
            $this->assertSame($expectedCalls, $calls, $case);
        }
    }

    /**
     * an on-commit callback runs in the commit of the outer transaction: $fn runs once and the commit fails - a retry
     * would roll back the outer transaction, commit only its own one, and the commit of the outer one would succeed
     * without its rows
     */
    public function testRetryOnDbConflictInCommitCallback(): void
    {
        $db = Zend_Registry::get('dbAdapter');
        $value = Tinebase_Record_Abstract::generateUID();
        $calls = 0;
        $transactionId = $this->_instance->startTransaction($db);
        $db->insert($this->_testTableName, ['Column1' => $value, 'contact_id' => 'outer']);
        $this->_instance->registerOnCommitCallback(function () use ($db, $value, &$calls) {
            $this->_instance->retryOnDbConflict(function () use ($db, $value, &$calls) {
                $calls++;
                $transactionId = $this->_instance->startTransaction($db);
                $db->insert($this->_testTableName, ['Column1' => $value, 'contact_id' => 'callback ' . $calls]);
                if (1 === $calls) {
                    throw $this->_getDbConflict();
                }
                $this->_instance->commitTransaction($transactionId);
            });
        });

        $thrown = null;
        try {
            $this->_instance->commitTransaction($transactionId);
        } catch (Zend_Db_Statement_Exception $e) {
            $thrown = $e;
            $this->_instance->rollBack();
        }

        $this->assertSame(1, $calls, '$fn runs once inside the commit of the outer transaction');
        $this->assertNotNull($thrown, 'the conflict fails the commit of the outer transaction');
        $this->assertSame([], $this->_getContactIds($value));
    }

    /**
     * a real conflict of the database: MariaDB with innodb_snapshot_isolation, the error message in another language
     */
    public function testRetryOnDbConflictOfTheDatabase(): void
    {
        $db = Zend_Registry::get('dbAdapter');
        try {
            $db->query('SET SESSION innodb_snapshot_isolation = ON');
        } catch (Zend_Db_Exception $zde) {
            self::markTestSkipped('needs MariaDB >= 10.6.18 (innodb_snapshot_isolation): ' . $zde->getMessage());
        }
        $db->query("SET SESSION lc_messages = 'de_DE'");
        $other = Tinebase_Core::createAndConfigureDbAdapter(Tinebase_Core::getConfig()->database->toArray());
        $value = Tinebase_Record_Abstract::generateUID();
        $where = $db->quoteInto($db->quoteIdentifier('Column1') . ' = ?', $value);
        $db->insert($this->_testTableName, ['Column1' => $value, 'contact_id' => 'initial']);

        $calls = 0;
        try {
            $this->_instance->retryOnDbConflict(function () use ($db, $other, $where, &$calls) {
                $calls++;
                $transactionId = $this->_instance->startTransaction($db);
                $current = $db->fetchOne('SELECT ' . $db->quoteIdentifier('contact_id') . ' FROM '
                    . $this->_testTableName . ' WHERE ' . $where);
                if (1 === $calls) {
                    // a concurrent request changes the row after this transaction read it
                    $other->update($this->_testTableName, ['contact_id' => 'concurrent'], $where);
                }
                $db->update($this->_testTableName, ['contact_id' => $current . ' + try ' . $calls], $where);
                $this->_instance->commitTransaction($transactionId);
            });
        } finally {
            $db->query('SET SESSION lc_messages = DEFAULT');
            $db->query('SET SESSION innodb_snapshot_isolation = DEFAULT');
            $other->closeConnection();
        }

        $this->assertSame(2, $calls);
        $this->assertSame(['concurrent + try 2'], $this->_getContactIds($value));
    }

    protected function _getDbConflict(): Zend_Db_Statement_Exception
    {
        // like Zend_Db_Statement_Pdo::_execute()
        $message = 'Deadlock found when trying to get lock; try restarting transaction';
        $pdoException = new PDOException('SQLSTATE[40001]: Serialization failure: 1213 ' . $message);
        $pdoException->errorInfo = ['40001', 1213, $message];
        return new Zend_Db_Statement_Exception($pdoException->getMessage(), 40001, $pdoException);
    }

    protected function _getContactIds(string $value): array
    {
        $db = Zend_Registry::get('dbAdapter');
        return $db->fetchCol('SELECT ' . $db->quoteIdentifier('contact_id') . ' FROM ' . $this->_testTableName
            . ' WHERE ' . $db->quoteInto($db->quoteIdentifier('Column1') . ' = ?', $value));
    }
}
