<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * Test class for Tinebase_Model_Pagination
 *
 * @package     Tinebase
 */
class Tinebase_Model_PaginationTest extends TestCase
{
    protected function _getOrderSql(Tinebase_Model_Pagination $pagination): string
    {
        $select = Tinebase_Core::getDb()->select()->from(['addressbook' => SQL_TABLE_PREFIX . 'addressbook']);
        $pagination->appendSort($select);
        return (string)$select;
    }

    public function testSortSqlInjection()
    {
        $sql = $this->_getOrderSql(new Tinebase_Model_Pagination([
            'sort' => 'IF(/*foreignSortCol*/(SELECT 1 FROM ' . SQL_TABLE_PREFIX . 'credential_cache LIMIT 1)=1,SLEEP(5),0)',
            'dir' => 'ASC',
        ]));
        $this->assertStringNotContainsString('SLEEP', $sql);
        $this->assertStringNotContainsString('credential_cache', $sql);
    }

    public function testDirSqlInjection()
    {
        $sql = $this->_getOrderSql(new Tinebase_Model_Pagination([
            'sort' => 'n_family',
            'dir' => ', IF((SELECT 1)=1,SLEEP(5),0) ASC',
        ]));
        $this->assertStringNotContainsString('SLEEP', $sql);
        $this->assertStringContainsString('n_family', $sql);

        $sql = $this->_getOrderSql(new Tinebase_Model_Pagination([
            'sort' => ['n_family', 'n_given'],
            'dir' => ['desc', ', SLEEP(5) ASC'],
        ]));
        $this->assertStringNotContainsString('SLEEP', $sql);
        $this->assertStringContainsString('DESC', $sql);
    }

    public function testSearchContactsSortInjection()
    {
        $json = new Addressbook_Frontend_Json();
        $start = microtime(true);
        $result = $json->searchContacts([], [
            'sort' => ['IF(/*foreignSortCol*/(SELECT 1)=1,SLEEP(5),0)', 'n_family'],
            'dir' => ['ASC', ', IF((SELECT 1)=1,SLEEP(5),0) ASC'],
            'limit' => 1,
        ]);
        $this->assertLessThan(5, microtime(true) - $start, 'sql injection via paging possible');
        $this->assertArrayHasKey('results', $result);
    }

    public function testValidSort()
    {
        $sql = $this->_getOrderSql(new Tinebase_Model_Pagination([
            'sort' => ['addressbook.n_family', 'n_given'],
            'dir' => ['DESC', 'ASC'],
        ]));
        $this->assertStringContainsString('`addressbook`.`n_family` DESC', $sql);
        $this->assertStringContainsString('`addressbook`.`n_given` ASC', $sql);
    }

    /**
     * group must never be set by clients: Zend_Db_Select::group() turns "word(...)" into a raw sql expression
     */
    public function testGroupIsNotSetFromJson()
    {
        $pagination = new Tinebase_Model_Pagination([], true);
        $data = ['sort' => 'id', 'dir' => 'ASC', 'group' => 'if(1=1,1,id)'];
        $pagination->setFromJson($data);

        self::assertEmpty($pagination->group, 'group must be dropped from client supplied paging');
    }

    /**
     * even when set by server code, group only accepts plain column names
     */
    public function testGroupRejectsExpressions()
    {
        $select = Tinebase_Core::getDb()->select()->from(SQL_TABLE_PREFIX . 'notes', ['id']);
        $pagination = new Tinebase_Model_Pagination(['group' => 'record_id']);
        $pagination->appendGroup($select);
        self::assertStringContainsString('GROUP BY', $select->assemble());

        $select = Tinebase_Core::getDb()->select()->from(SQL_TABLE_PREFIX . 'notes', ['id']);
        $pagination = new Tinebase_Model_Pagination(['group' => 'if(1=1,1,id)']);
        $this->expectException(Tinebase_Exception_UnexpectedValue::class);
        $pagination->appendGroup($select);
    }

    /**
     * end to end: a group expression in the paging of json search methods must not change the result
     */
    public function testSearchIgnoresGroupInPaging()
    {
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family' => 'pagination group test',
            'notes'    => [['note_type_id' => Tinebase_Model_Note::SYSTEM_NOTE_NAME_NOTE, 'note' => 'test note']],
        ]));
        $filter = [
            ['field' => 'record_model', 'operator' => 'equals', 'value' => Addressbook_Model_Contact::class],
            ['field' => 'record_id', 'operator' => 'equals', 'value' => $contact->getId()],
        ];
        $json = new Tinebase_Frontend_Json();

        $plain = $json->searchNotes($filter, []);
        $grouped = $json->searchNotes($filter, ['group' => 'if(1=1,1,id)']);
        self::assertGreaterThan(1, count($plain['results']), 'expected creation note + user note');
        self::assertCount(count($plain['results']), $grouped['results']);

        $plain = $json->searchRoles([], []);
        $grouped = $json->searchRoles([], ['group' => 'if(1=1,1,id)']);
        self::assertGreaterThan(1, count($plain['results']));
        self::assertCount(count($plain['results']), $grouped['results']);
    }
}
