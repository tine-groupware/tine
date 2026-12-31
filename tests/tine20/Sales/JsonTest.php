<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Sales_Frontend_Json
 */
class Sales_JsonTest extends Sales_Document_Abstract
{
    /**
     * @var Sales_Frontend_Json
     */
    protected $_instance = null;

    protected $_deleteContracts = array();

    /**
     * committed customers, removed in tearDown()
     */
    protected array $_deleteCustomers = [];

    /**
     * committed contacts, removed in tearDown()
     */
    protected array $_deleteContacts = [];

    /**
     * Runs the test methods of this class.
     *
     * @access public
     * @static
     */
    public static function main()
    {
        $suite  = new \PHPUnit\Framework\TestSuite('Tine 2.0 Sales Json Tests');
        PHPUnit_TextUI_TestRunner::run($suite);
    }
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();
        
        $this->_instance = new Sales_Frontend_Json();

        $this->_deleteContracts = array();
        $this->_deleteCustomers = [];
        $this->_deleteContacts = [];
    }

    protected function tearDown(): void
    {
        Tinebase_Core::getPreference()->setValue(Tinebase_Preference::ADVANCED_SEARCH, false);

        parent::tearDown();

        if (count($this->_deleteContracts) > 0) {
            $this->_instance->deleteContracts($this->_deleteContracts);
        }
        // after the contracts, they are related to the customers
        if (count($this->_deleteCustomers) > 0) {
            Sales_Controller_Customer::getInstance()->delete($this->_deleteCustomers);
        }
        if (count($this->_deleteContacts) > 0) {
            Addressbook_Controller_Contact::getInstance()->delete($this->_deleteContacts);
        }
    }

    /**
     * try to add a contract
     * 
     * @return array
     */
    public function testAddContract()
    {
        $contract = $this->_getContract();
        $contractData = $this->_instance->saveContract($contract->toArray());
        
        // checks
        $this->assertGreaterThan(0, $contractData['number']);
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $contractData['created_by']['accountId'],
                'created_by not correct/resolved: ' . print_r($contractData, true));
        
        return $contractData;
    }

    /**
     * try to get a contract
     */
    public function testGetContract()
    {
        $contract = $this->_getContract();
        $contractData = $this->_instance->saveContract($contract->toArray());
        $contractData = $this->_instance->getContract($contractData['id']);

        // checks
        $this->assertGreaterThan(0, $contractData['number']);
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $contractData['created_by']['accountId']);
    }

    /**
     * Tests multiple update with relations
     */
    public function testUpdateMultipleWithRelations()
    {
        $contract1 = $this->_getContract('contract 1');
        $contract2 = $this->_getContract('contract 2');
        $contract1 = Sales_Controller_Contract::getInstance()->create($contract1);
        $contract2 = Sales_Controller_Contract::getInstance()->create($contract2);
        
        // peter, bob, laura, lisa
        list($contact1, $contact2, $contact3, $contact4) = $this->_createContacts();
        
        // add contact2 as customer relation to contract2
        $this->_setContractRelations($contract2, array($contact2), 'CUSTOMER');

        $contract1and2Ids = array($contract1->id, $contract2->id);

        $tbJson = new Tinebase_Frontend_Json();
        // add Responsible contact1 to both contracts
        $response = $tbJson->updateMultipleRecords('Sales', 'Contract',
            array(
                array('name' => '%RESPONSIBLE-Addressbook_Model_Contact', 'value' => $contact1->getId()),
                array('name' => '%add', 'value' => json_encode(array(
                    'own_model' => 'Sales_Model_Contract',
                    'own_backend' => 'Sql',
                    'related_degree' => 'sibling',
                    'related_model' => 'Addressbook_Model_Contact',
                    'related_backend' => 'Sql',
                    'related_id' => $contact1->getId(),
                    'type' => 'RESPONSIBLE',
                    // create relation failed if we set relation id here
                    //'id' => Tinebase_Record_Abstract::generateUID()
                )))
            ),
            array(array('field' => 'id', 'operator' => 'in', 'value' => $contract1and2Ids))
        );
        $this->assertEquals(2, count($response['results']));
        
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel('Tinebase_Model_Relation', [
            ['field' => 'own_model', 'operator' => 'equals', 'value' => 'Sales_Model_Contract'],
            ['field' => 'related_model', 'operator' => 'equals', 'value' => 'Addressbook_Model_Contact'],
            ['field' => 'type', 'operator' => 'equals', 'value' => 'RESPONSIBLE'],
        ]);
        $contractRelations = Tinebase_Relations::getInstance()->search($filter);
        $this->assertEquals(2, count($contractRelations));

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel('Tinebase_Model_Relation', [
            ['field' => 'own_model', 'operator' => 'equals', 'value' => 'Addressbook_Model_Contact'],
            ['field' => 'related_model', 'operator' => 'equals', 'value' => 'Sales_Model_Contract'],
            ['field' => 'type', 'operator' => 'equals', 'value' => 'RESPONSIBLE'],
        ]);
        $contactRelations = Tinebase_Relations::getInstance()->search($filter);
        $this->assertEquals(2, count($contactRelations));

        
        $contract1re = $this->_instance->getContract($contract1->getId());
        $contract2re = $this->_instance->getContract($contract2->getId());

        // only one CUSTOMER relation is allowed, contract2 still has related contact2
        $this->assertEquals(1, count($contract1re['relations']),
            'contract1 relations count failed: ' . print_r($contract1re, true));
        $this->assertEquals(2, count($contract2re['relations']),
            'contract2 relations count failed: ' . print_r($contract2re['relations'], true));

        $this->assertEquals($contact1->getId(), $contract1re['relations'][0]['related_id']);
        
        if ($contract2re['relations'][1]['related_id'] == $contact1->getId()) {
            $this->assertEquals($contact1->getId(), $contract2re['relations'][1]['related_id']);
            $this->assertEquals($contact2->getId(), $contract2re['relations'][0]['related_id']);
        } else {
            $this->assertEquals($contact2->getId(), $contract2re['relations'][1]['related_id']);
            $this->assertEquals($contact1->getId(), $contract2re['relations'][0]['related_id']);
        }
        
        // update customer to contact3 and add responsible to contact4, so contract1 and 2 will have 2 relations
        $response = $tbJson->updateMultipleRecords('Sales', 'Contract',
            array(
                array('name' => '%CUSTOMER-Addressbook_Model_Contact', 'value' => $contact3->getId()),
                array('name' => '%RESPONSIBLE-Addressbook_Model_Contact', 'value' => $contact4->getId()),
                ),
            array(array('field' => 'id', 'operator' => 'in', 'value' => $contract1and2Ids))
        );
        $this->assertEquals(count($response['results']), 2);
        
        $contract1re = $this->_instance->getContract($contract1->getId());
        $contract2re = $this->_instance->getContract($contract2->getId());
        
        $this->assertEquals(2, count($contract1re['relations']));
        $this->assertEquals(2, count($contract2re['relations']));
        
        // remove customer
        $response = $tbJson->updateMultipleRecords('Sales', 'Contract',
            array(array('name' => '%CUSTOMER-Addressbook_Model_Contact', 'value' => '')),
            array(array('field' => 'id', 'operator' => 'in', 'value' => $contract1and2Ids))
        );
        
        $this->assertEquals(2, count($response['results']));
        
        $contract1res = $this->_instance->getContract($contract1->getId());
        $contract2res = $this->_instance->getContract($contract2->getId());
        
        $this->assertEquals(1, count($contract1res['relations']));
        $this->assertEquals(1, count($contract2res['relations']));
    }
    
    /**
     * create some contacts
     * 
     * @param integer $number 
     * @return array
     */
    protected function _createContacts($number = 4)
    {
        $contact1 = new Addressbook_Model_Contact(array(
           'n_given' => 'peter', 'n_family' => 'wolf',
        ));
        
        for ($i = 0; $i < $number; $i++) {
            $contact = clone $contact1;
            switch ($i) {
                case 0:
                    break;
                case 1:
                    $contact->n_given = 'bob';
                    break;
                case 2:
                    $contact->n_given = 'laura';
                    break;
                case 3:
                    $contact->n_given = 'lisa';
                    break;
                default:
                    $contact->n_given = Tinebase_Record_Abstract::generateUID(20);
            }
            $contact = Addressbook_Controller_Contact::getInstance()->create($contact, false);
            $result[] = $contact;
        }
        
        return $result;
    }
    
    /**
     * set relations for contract
     * 
     * @param array|Sales_Model_Contract $contract
     * @param array $contacts
     * @param string $type
     */
    protected function _setContractRelations($contract, $contacts, $type = 'PARTNER')
    {
        $relationData = array();
        foreach ($contacts as $contact) {
            $relationData[] = array(
                'related_degree' => 'sibling',
                'related_degree' => 'sibling',
                'related_model' => 'Addressbook_Model_Contact',
                'related_backend' => 'Sql',
                'related_id' => $contact->getId(),
                'type' => $type
            );
        }
        $contractId = ($contract instanceof Sales_Model_Contract) ? $contract->getId() : $contract['id'];
        Tinebase_Relations::getInstance()->setRelations('Sales_Model_Contract', 'Sql', $contractId, $relationData);
    }

    /**
     * try to get an empty contract
     */
    public function testGetEmptyContract()
    {
        $contractData = $this->_instance->getContract(0);

        $this->assertEquals(Sales_Controller_Contract::getSharedContractsContainer()->getId(), $contractData['container_id']['id']);
    }

    /**
     * try to get a contract
     */
    public function testSearchContracts()
    {
        Tinebase_Config::getInstance()->get(Tinebase_Config::FULLTEXT)->{Tinebase_Config::FULLTEXT_QUERY_FILTER} = true;

        // create
        $contract = $this->_getContract();
        $contractData = $this->_instance->saveContract($contract->toArray());

        $this->_deleteContracts = array($contractData['id']);
        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        // search & check
        $search = $this->_instance->searchContracts($this->_getFilter(), $this->_getPaging());
        self::assertGreaterThan(0, $search['totalcount']);
        self::assertEquals($contract->title, $search['results'][0]['title']);
        self::assertEquals(1, $search['totalcount']);
    }

    /**
     * try to find a contract by customer name via quick search (query filter)
     */
    public function testSearchContractsByCustomerName()
    {
        $customerName = 'Peek GmbH ' . Tinebase_Record_Abstract::generateUID(6);
        $customer = Sales_Controller_Customer::getInstance()->create(new Sales_Model_Customer([
            'name' => $customerName,
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ]));
        $this->_deleteCustomers = [$customer->getId()];

        $contract = $this->_getContract();
        $contractData = $this->_instance->saveContract($contract->toArray());
        $this->_deleteContracts = [$contractData['id']];

        Tinebase_Relations::getInstance()->setRelations('Sales_Model_Contract', 'Sql', $contractData['id'], [[
            'related_degree' => 'sibling',
            'related_model'  => 'Sales_Model_Customer',
            'related_backend' => 'Sql',
            'related_id'     => $customer->getId(),
            'type'           => 'CUSTOMER',
        ]]);

        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        $search = $this->_instance->searchContracts($this->_getFilter($customerName), $this->_getPaging());
        self::assertEquals(1, $search['totalcount'], 'contract should be found by customer name via quick search');
        self::assertEquals($contractData['id'], $search['results'][0]['id']);
    }

    /**
     * try to get a contract by product
     */
    public function testSearchContractsByProduct()
    {
        // create & add aggregate
        $prodTest = new Sales_ProductControllerTest('setUp');
        $product = $prodTest->testCreateProduct();

        $contract = $this->_getContract();
        $contract->products = array(
            array(
                'product_id' => $product->getId(),
                'quantity' => 1,
                'interval' => 1,
                'billing_point' => 1,
            ),
        );
        $contractData = $this->_instance->saveContract($contract->toArray());

        // search & check
        $filter = $this->_getFilter($contract->title);
        $filter[] = array('field' => 'products', 'operator' => 'contains', 'value' => 'product');
        $search = $this->_instance->searchContracts($filter, $this->_getPaging());
        $this->assertEquals($contract->title, $search['results'][0]['title']);
        $this->assertEquals(1, $search['totalcount']);

        $result = $this->_instance->searchProductAggregates([], null);
        $this->assertGreaterThan(0, count($result['results']));
        $this->assertArrayHasKey('product_id', $result['results'][0]);
        $this->assertIsArray($result['results'][0]['product_id']);
        $this->assertArrayHasKey('name', $result['results'][0]['product_id']);
        $this->assertIsArray($result['results'][0]['product_id']['name']);
    }

    /**
     * the products of contracts defined by their fields, e.g. contracts with a product that has no invoice position yet
     */
    public function testSearchContractsByProductsDefinedBy(): void
    {
        $product = (new Sales_ProductControllerTest('setUp'))->testCreateProduct();
        $title = 'phpunit contract products ' . Tinebase_Record_Abstract::generateUID(8);
        $aggregate = [
            'product_id' => $product->getId(),
            'quantity' => 1,
            'interval' => 1,
            'billing_point' => 1,
        ];
        // a quota of 0 is a quota (only an empty one is none)
        $withPosition = $this->_instance->saveContract($this->_getContract($title . ' with position', 'blabla', [
            'products' => [$aggregate + [
                Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER => '10',
                Sales_Model_ProductAggregate::FLD_QUOTA => 0,
            ]],
        ])->toArray());
        $withoutPosition = $this->_instance->saveContract($this->_getContract($title . ' without position', 'blabla', [
            'products' => [$aggregate],
        ])->toArray());

        $search = fn(array $filter) => array_column($this->_instance->searchContracts(
            array_merge($this->_getFilter($title), [$filter]), $this->_getPaging())['results'], 'id');

        self::assertEqualsCanonicalizing([$withPosition['id'], $withoutPosition['id']], $search([
            'field' => 'products', 'operator' => 'definedBy', 'value' => [
                ['field' => 'product_id', 'operator' => 'equals', 'value' => $product->getId()],
            ],
        ]), 'both contracts have the product');
        self::assertEquals([$withoutPosition['id']], $search([
            'field' => 'products', 'operator' => 'definedBy', 'value' => [
                ['field' => Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER, 'operator' => 'equals', 'value' => ''],
            ],
        ]), 'only the contract with a product without invoice position');
        self::assertEquals([$withoutPosition['id']], $search([
            'field' => 'products', 'operator' => 'definedBy?condition=and&setOperator=oneOf', 'value' => [
                ['field' => Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER, 'operator' => 'equals', 'value' => null],
            ],
        ]), 'the same as the filter toolbar sends it (empty value: null)');
        self::assertEquals([$withPosition['id']], $search([
            'field' => 'products', 'operator' => 'notDefinedBy', 'value' => [
                ['field' => Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER, 'operator' => 'equals', 'value' => ''],
            ],
        ]), 'only the contract without a product without invoice position');
        self::assertEquals([$withoutPosition['id']], $search([
            'field' => 'products', 'operator' => 'definedBy', 'value' => [
                ['field' => Sales_Model_ProductAggregate::FLD_QUOTA, 'operator' => 'equals', 'value' => ''],
            ],
        ]), 'only the contract with a product without quota (0 is a quota)');
        self::assertEquals([$withoutPosition['id']], $search([
            'field' => 'products', 'operator' => 'definedBy?condition=and&setOperator=oneOf', 'value' => [
                ['field' => Sales_Model_ProductAggregate::FLD_QUOTA, 'operator' => 'equals', 'value' => null],
            ],
        ]), 'quota: the same as the filter toolbar sends it (empty value: null)');
        // the search of the product names, as before (e.g. in saved favorites)
        self::assertEqualsCanonicalizing([$withPosition['id'], $withoutPosition['id']], $search([
            'field' => 'products', 'operator' => 'contains', 'value' => 'product',
        ]), 'both contracts have a product with "product" in its name');
    }

    /**
     * testSearchActiveAndInactiveContracts
     */
    public function testSearchActiveAndInactiveContracts()
    {
        $contract = $this->_getContract('phpunit contract', 'blabla', [
            // inactive contract
            'end_date' => Tinebase_DateTime::now()->subDay(1)->toString()
        ]);
        $this->_instance->saveContract($contract->toArray());

        // search & check
        $filter = $this->_getFilter($contract->title);
        $filter[] = array('field' => 'end_date', 'operator' => 'before', 'value' => Tinebase_Model_Filter_Date::DAY_THIS);
        $search = $this->_instance->searchContracts($filter, $this->_getPaging());
        $this->assertEquals(1, $search['totalcount'], 'inactive contract should be found');
        $this->assertEquals($contract->title, $search['results'][0]['title']);

        $filter = $this->_getFilter($contract->title);
        $filter[] = array('field' => 'end_date', 'operator' => 'after', 'value' => Tinebase_Model_Filter_Date::DAY_LAST);
        $search = $this->_instance->searchContracts($filter, $this->_getPaging());
        $this->assertEquals(0, $search['totalcount'], 'inactive contract should not be found');
    }

    /**
     * assert products filter
     */
    public function testContractFilterModel()
    {
        $config = Sales_Model_Contract::getConfiguration();
        $filterModel = $config->getFilterModel();
        $this->assertTrue(isset($filterModel['_filterModel']['customer']), 'customer not found in filter model: ' . print_r($filterModel, true));
        $this->assertTrue(isset($filterModel['_filterModel']['products']), 'products not found in filter model: ' . print_r($filterModel, true));
    }

    public function testDebitorDispatchConfig(): void
    {
        $createFun = fn($id = null) => $this->_instance->saveCustomer([
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Config::getInstance()->{Sales_Config::DEFAULT_DIVISION},
                Sales_Model_Debitor::FLD_EDOCUMENT_DISPATCH_TYPE => Sales_Model_EDocument_Dispatch_Custom::class,
                Sales_Model_Debitor::FLD_EDOCUMENT_DISPATCH_CONFIG => [
                    Sales_Model_EDocument_Dispatch_Custom::FLD_DISPATCH_CONFIGS => [[
                        Sales_Model_EDocument_Dispatch_DynamicConfig::FLD_DISPATCH_TYPE => Sales_Model_EDocument_Dispatch_Manual::class,
                        Sales_Model_EDocument_Dispatch_DynamicConfig::FLD_DISPATCH_CONFIG => [
                            Sales_Model_EDocument_Dispatch_Manual::FLD_DOCUMENT_TYPES => [
                                [Sales_Model_EDocument_Dispatch_DocumentType::FLD_DOCUMENT_TYPE => array_merge([
                                    '__foo' => 'bar',
                                ], $id ? ['id' => $id] : [])],
                            ],
                        ],
                    ]],
                ],
            ]],
        ]);

        // the failing creates would roll back the test transaction, the customer created below would be committed
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        try {
            try {
                $createFun();
                $this->fail('validation should fail');
            } catch (Tinebase_Exception_Record_Validation) {}

            try {
                $createFun('wrongId');
                $this->fail('validation should fail');
            } catch (Tinebase_Exception_Record_Validation) {}
        } finally {
            Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(false);
        }

        try {
            $customer = $createFun(Sales_Config::ATTACHED_DOCUMENT_TYPES_PAPERSLIP);
        } catch (Tinebase_Exception_Record_Validation) {
            $this->fail('validation should NOT fail');
        }

        $this->assertSame(Sales_Config::ATTACHED_DOCUMENT_TYPES_PAPERSLIP, $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_EDOCUMENT_DISPATCH_CONFIG]
            [Sales_Model_EDocument_Dispatch_Custom::FLD_DISPATCH_CONFIGS][0][Sales_Model_EDocument_Dispatch_DynamicConfig::FLD_DISPATCH_CONFIG]
            [Sales_Model_EDocument_Dispatch_Abstract::FLD_DOCUMENT_TYPES][0][Sales_Model_EDocument_Dispatch_DocumentType::FLD_DOCUMENT_TYPE]);
    }

    public function testSearchEmptyDateTimeFilter()
    {
        Tinebase_Config::getInstance()->get(Tinebase_Config::FULLTEXT)->{Tinebase_Config::FULLTEXT_QUERY_FILTER} = true;

        // create
        $contract = $this->_getContract();
        $contractData = $this->_instance->saveContract($contract->toArray());

        $this->_deleteContracts = array($contractData['id']);
        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        $filter = $this->_getFilter();
        $filter[] = array('field' => 'end_date', 'operator' => 'equals', 'value' => '');

        $result = $this->_instance->searchContracts($filter, $this->_getPaging());

        $this->assertEquals(1, $result['totalcount']);
        $this->assertEquals('', $result['filter'][1]['value']);
    }

    public function testChangeCustomersDebitorNumber(): void
    {
        Sales_Controller_Debitor::getInstance()->delete(Sales_Controller_Debitor::getInstance()->getAll());
        
        $customer = $this->_instance->saveCustomer([
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ]);

        $this->assertSame('DEB-1', $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_NUMBER]);
        $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_NUMBER] = 'DEB-3';
        $customer = $this->_instance->saveCustomer($customer);
        $this->assertSame('DEB-3', $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_NUMBER]);
        $customer = $this->_instance->saveCustomer([
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ]);
        $this->assertSame('DEB-4', $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_NUMBER]);
        $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_NUMBER] = 'DEB-3';
        $this->expectException(Tinebase_Exception_UnexpectedValue::class);
        $this->_instance->saveCustomer($customer);
    }

    /**
     * testSearchCustomers
     *
     * search and resolve
     */
    public function testSearchCustomers()
    {
        $customerController = Sales_Controller_Customer::getInstance();
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByUserId($this->_personas['sclever']->getId());
        $i = 0;
        
        while ($i < 104) {
            $customerController->create(new Sales_Model_Customer([
                'name' => Tinebase_Record_Abstract::generateUID(),
                'cpextern_id' => $contact->getId(),
                'bic' => 'SOMEBIC',
                Sales_Model_Customer::FLD_DEBITORS => [[
                    Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
                ]],
            ]));
            $i++;
        }
        $result = $this->_instance->searchCustomers([
            ['field' => 'bic', 'operator' => 'equals', 'value' => 'SOMEBIC']
        ], array('limit' => 50));
        
        $this->assertEquals(50, count($result['results']));
        $this->assertEquals(104, $result['totalcount']);
        $firstcustomer = $result['results'][0];
        $this->assertTrue(is_array($firstcustomer['created_by']), 'creator not resolved: '
            . print_r($firstcustomer, true));
        $this->assertTrue(is_array($firstcustomer['cpextern_id']), 'cpextern_id not resolved: '
            . print_r($firstcustomer, true));
        $this->assertTrue(
            $firstcustomer['cpextern_id']['created_by'] === null
                || is_array($firstcustomer['cpextern_id']['created_by']),
            'cpextern_id creator not resolved: ' . print_r($firstcustomer, true));
    }

    /**
     * testSearchCustomers
     *
     * search and resolve
     */
    public function testSearchSuppliers()
    {
        $this->clear(Sales_Config::APP_NAME, 'Supplier');
        Tinebase_Core::getDb()->query('DELETE FROM ' . SQL_TABLE_PREFIX . 'sales_numbers WHERE model = "' . Sales_Model_Supplier::class . '"');

        $record = Sales_Controller_Supplier::getInstance()->create(new Sales_Model_Supplier(array('name' => 'auto1')));
        $result = $this->_instance->searchSuppliers($this->_getFilter('auto1'), array('limit' => 50));

        $this->assertEquals('1 - auto1', $record->getTitle());
        $this->assertEquals(1, count($result['results']));
    }


    /**
     * test product json api
     *
     * @param bool $autoNumber
     */
    public function testAddGetSearchDeleteProduct(bool $autoNumber = true)
    {
        $product = $this->_testSimpleRecordApi('Product', null, null, true, [
            'name' => [[
                Sales_Model_ProductLocalization::FLD_LANGUAGE => 'en',
                Sales_Model_ProductLocalization::FLD_TEXT => 'test name',
            ]],
            'description' => [[
                Sales_Model_ProductLocalization::FLD_LANGUAGE => 'en',
                Sales_Model_ProductLocalization::FLD_TEXT => 'test desc',
            ]],
            'price' => 10000,
            'default_sorting' => '',
            'number' => $autoNumber ? null : Tinebase_Record_Abstract::generateUID(8)
        ], false);
        $this->assertArrayHasKey(Sales_Model_ProductLocalization::FLD_RECORD_ID, $product['name'][0]);
        $this->assertSame($product['id'], $product['name'][0][Sales_Model_ProductLocalization::FLD_RECORD_ID]);
    }

    public function testAddProductWithManualNumberConfig()
    {
        Sales_Config::getInstance()->set(Sales_Config::PRODUCT_NUMBER_GENERATION,
            Sales_Config::PRODUCT_NUMBER_GENERATION_MANUAL);
        $this->testAddGetSearchDeleteProduct(false);
        Sales_Config::getInstance()->set(Sales_Config::PRODUCT_NUMBER_GENERATION,
            Sales_Config::PRODUCT_NUMBER_GENERATION_AUTO);
    }

    /**
     * a product save that fails must not use up a product number - else the product numbers have gaps
     */
    public function testFailedProductCreateDoesNotUseUpNumber()
    {
        // the rollback of the failed create frees the number: it needs a real transaction, not the one of the test.
        // commit the (still empty) test transaction and start a new one afterwards for the tearDown
        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);

        $numberBackend = new Sales_Backend_Number();
        $numberBefore = $numberBackend->getCurrent(Sales_Model_Product::class);

        // a sub product mapping needs a product
        $product = $this->_getProduct()->toArray();
        $product[Sales_Model_Product::FLD_SUBPRODUCTS] = [[
            Sales_Model_SubProductMapping::FLD_SHORTCUT => 'shoo',
            Sales_Model_SubProductMapping::FLD_QUANTITY => 1,
        ]];
        try {
            $this->_instance->saveProduct($product);
            self::fail('the product with an invalid sub product must not be saved');
        } catch (Tinebase_Exception_Record_Validation) {
        } finally {
            $this->_transactionId = Tinebase_TransactionManager::getInstance()
                ->startTransaction(Tinebase_Core::getDb());
        }

        self::assertEquals($numberBefore, $numberBackend->getCurrent(Sales_Model_Product::class),
            'the failed save used up a product number');
    }

    /**
     * save product with note
     * 
     * @return array
     */
    protected function _addProduct($withNote = TRUE)
    {
        $product    = $this->_getProduct();
        $productData = $product->toArray();
        if ($withNote) {
            $note = array(
                'note' => 'phpunit test note',
            );
            $productData['notes'] = array($note);
        }
        $savedProduct = $this->_instance->saveProduct($productData);
        
        return $savedProduct;
    }

    /**
     * testGetRegistryData (shared contracts container)
     */
    public function testGetRegistryData()
    {
        $data = $this->_instance->getRegistryData();

        $this->assertTrue(isset($data['defaultContractContainer']));
        $this->assertTrue(isset($data['defaultContractContainer']['path']));
        $this->assertTrue(isset($data['defaultContractContainer']['account_grants']));
        $this->assertTrue(is_array($data['defaultContractContainer']['account_grants']));
    }

    /**
     * replicas must not create the shared contracts container themselves - they get it from the primary via
     * replication (else the replication of the primary's container fails with "The container already exists")
     */
    public function testSharedContractsContainerOnReplica()
    {
        $onReplica = function (callable $fn) {
            $replicaProp = new ReflectionProperty(Tinebase_Core::class, '_isReplicationSlave');
            $primaryProp = new ReflectionProperty(Tinebase_Core::class, '_isReplicationMaster');
            $oldReplica = $replicaProp->getValue();
            $oldPrimary = $primaryProp->getValue();
            try {
                $replicaProp->setValue(null, true);
                $primaryProp->setValue(null, false);
                return $fn();
            } finally {
                $replicaProp->setValue(null, $oldReplica);
                $primaryProp->setValue(null, $oldPrimary);
            }
        };

        $sharedContainer = Sales_Controller_Contract::getSharedContractsContainer();
        $this->assertSame(
            $sharedContainer->getId(),
            $onReplica(fn() => Sales_Controller_Contract::getSharedContractsContainer()->getId()),
            'replica should use the replicated container'
        );

        // state of a replica before the primary's container got replicated
        $containerController = Tinebase_Container::getInstance();
        $containerController->deleteContainer($sharedContainer, true);
        $containerController->resetClassCache();

        $data = $onReplica(fn() => $this->_instance->getRegistryData());
        $this->assertArrayHasKey('defaultContractContainer', $data);
        $this->assertNull($data['defaultContractContainer']);
        try {
            $containerController->getContainerByName(
                Sales_Model_Contract::class,
                Sales_Controller_Contract::SHARED_CONTRACTS_CONTAINER_NAME,
                Tinebase_Model_Container::TYPE_SHARED
            );
            $this->fail('replica must not create the shared contracts container');
        } catch (Tinebase_Exception_NotFound) {
        }
    }

    public function testSMD()
    {
        $this->markTestSkipped('doesnt work running with all tests, locally it works');
        unset($_REQUEST['method']);
        $smd = Tinebase_Frontend_Http::getServiceMap();
        $this->assertArrayHasKey('services', $smd);
        $this->assertArrayHasKey('Sales.getDocument_Offer', $smd['services'], print_r($smd['services'], true));
    }

    /**
     * testNoteConcurrencyManagement
     * 
     * @see 0006278: concurrency conflict when saving product
     */
    public function testNoteConcurrencyManagement()
    {
        $savedProduct = $this->_addProduct(FALSE);
        $savedProduct['notes'][] = array(
            'note' => 'another phpunit test note',
        );
        $savedProduct = $this->_instance->saveProduct($savedProduct);
        
        $savedProduct['name'][0][Sales_Model_ProductLocalization::FLD_TEXT] = 'changed name';
        $savedProductNameChanged = $this->_instance->saveProduct($savedProduct);
        
        $savedProductNameChanged['name'][0][Sales_Model_ProductLocalization::FLD_TEXT] = 'PHPUnit test product';
        $savedProductNameChangedAgain = $this->_instance->saveProduct($savedProductNameChanged);
        
        $this->assertEquals('PHPUnit test product', $savedProductNameChangedAgain['name'][0][Sales_Model_ProductLocalization::FLD_TEXT]);
    }

    public function testSubProducts()
    {
        $product = $this->_getProduct();
        $subProduct1 = $this->_getProduct();
        $subProduct1->name[0][Sales_Model_ProductLocalization::FLD_TEXT] = 'sub1';
        $savedSubProduct1 = $this->_instance->saveProduct($subProduct1->toArray());
        $subMapping1 = new Sales_Model_SubProductMapping([
            Sales_Model_SubProductMapping::FLD_PRODUCT_ID => $savedSubProduct1,
            Sales_Model_SubProductMapping::FLD_SHORTCUT => 'shoo',
            Sales_Model_SubProductMapping::FLD_QUANTITY => 1,
        ], true);
        $subProduct2 = $this->_getProduct();
        $subProduct2->name[0][Sales_Model_ProductLocalization::FLD_TEXT] = 'sub2';
        $savedSubProduct2 = $this->_instance->saveProduct($subProduct2->toArray());
        $subMapping2 = new Sales_Model_SubProductMapping([
            Sales_Model_SubProductMapping::FLD_PRODUCT_ID => $savedSubProduct2,
            Sales_Model_SubProductMapping::FLD_SHORTCUT => 'lorem',
            Sales_Model_SubProductMapping::FLD_QUANTITY => 2,
        ], true);

        $product->{Sales_Model_Product::FLD_SUBPRODUCTS} = [
            $subMapping1->toArray(),
            $subMapping2->toArray(),
        ];

        $savedProduct = $this->_instance->saveProduct($product->toArray());
        $this->assertArrayHasKey(Sales_Model_Product::FLD_SUBPRODUCTS, $savedProduct);
        $this->assertCount(2, $savedProduct[Sales_Model_Product::FLD_SUBPRODUCTS]);
        $this->assertArrayHasKey(Sales_Model_SubProductMapping::FLD_PRODUCT_ID, $savedProduct[Sales_Model_Product::FLD_SUBPRODUCTS][0]);
        $this->assertArrayHasKey(Sales_Model_Product::FLD_NAME, $savedProduct[Sales_Model_Product::FLD_SUBPRODUCTS][0][Sales_Model_SubProductMapping::FLD_PRODUCT_ID]);
        $this->assertCount(1, $savedProduct[Sales_Model_Product::FLD_SUBPRODUCTS][0][Sales_Model_SubProductMapping::FLD_PRODUCT_ID][Sales_Model_Product::FLD_NAME]);
    }
    
    /**
     * testCustomerConcurrencyManagement
     */
    public function testCustomerConcurrencyManagement()
    {
        $customer = $this->_instance->saveCustomer(array(
            'name'      => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ));
        
        $customer['postal']['prefix1'] = 'test';
        $customer = $this->_instance->saveCustomer($customer);
        $this->assertEquals(1, $customer['postal']['seq']);
        
        $customer['postal']['prefix1'] = 'test test';
        // js client does not send adr_seq
        unset($customer['postal']['seq']);
        $updatedCustomer = $this->_instance->saveCustomer($customer);
        $this->assertEquals('test test', $updatedCustomer['postal']['prefix1']);
        $this->assertEquals(2, $updatedCustomer['postal']['seq']);
    }

    public function testSaveCustomerAndCreateInvoiceAddress(bool $withDebitor = true)
    {
        $debitors = $withDebitor ? [
            [
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]
        ] : [];
        $customer = $this->_instance->saveCustomer(array(
            'name'      => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => $debitors,
            'postal' => [
                'street' => '11212stree',
                'postalcode' => '1111',
                'locality' => '1dscscsd',
            ]
        ));

        self::assertEquals('11212stree', $customer['postal']['street']);

        if ($withDebitor) {
            // assert invoice address (same as postal address)
            self::assertTrue(is_array($customer[Sales_Model_Customer::FLD_DEBITORS][0]['billing']), print_r($customer, true));
            self::assertCount(1, $customer[Sales_Model_Customer::FLD_DEBITORS][0]['billing'], print_r($customer, true));
        }
    }

    public function testSaveCustomerAndCreateInvoiceAddressWithoutDebitor()
    {
        $this->testSaveCustomerAndCreateInvoiceAddress(false);
    }

    /**
     * testSaveContractWithManyRelations
     * 
     * @see 0008586: when saving record with too many relations, modlog breaks
     * @see 0008712: testSaveContractWithManyRelations test lasts too long
     * @see 0009152: saving of record fails because of too many relations
     */
    #[\PHPUnit\Framework\Attributes\Group('longrunning')]
    public function testSaveContractWithManyRelations()
    {
        $contractArray = $this->testAddContract();
        $contacts = $this->_createContacts(500);
        $this->_setContractRelations($contractArray, $contacts);
        
        sleep(1);
        $updatedContractArray = $this->_instance->getContract($contractArray['id']);
        $updatedAgainContractArray = $this->_instance->saveContract($updatedContractArray);
        
        $this->assertEquals(500, count($updatedAgainContractArray['relations']));
        $this->assertTrue(empty($updatedAgainContractArray['relations'][0]['last_modified_time']), 'relation changed');
        
        $updatedAgainContractArray['relations'][0]['related_backend'] = 'sql';
        $updatedAgainContractArray['relations'][0]['related_record']['adr_one_locality'] = 'örtchen';
        $updatedAgainContractArray = $this->_instance->saveContract($updatedAgainContractArray);
        $this->assertEquals(500, count($updatedAgainContractArray['relations']));
    }

    public function testApplicableBoilerplates()
    {
        $customer = $this->_instance->saveCustomer(array(
            'name'      => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ));

        $ctrl = Sales_Controller_Boilerplate::getInstance();

        $boilerDefault = $ctrl->create(Sales_BoilerplateControllerTest::getBoilerplate());

        $boilerDate = clone $boilerDefault;
        $boilerDate->setId(null);
        $boilerDate->{Sales_Model_Boilerplate::FLD_FROM} = Tinebase_DateTime::now()->addDay(1);
        $boilerDate = $ctrl->create($boilerDate);

        $boilerCustomer = clone $boilerDefault;
        $boilerCustomer->setId(null);
        $boilerCustomer->{Sales_Model_Boilerplate::FLD_CUSTOMER} = $customer['id'];
        $boilerCustomer = $ctrl->create($boilerCustomer);

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' ' . print_r($ctrl->getAll()->toArray(), true));

        $result = $this->_instance->getApplicableBoilerplates(Sales_Model_Document_Offer::class, isDefault: false);
        $this->assertCount(1, $result['results']);
        $this->assertSame($boilerDefault->getId(), $result['results'][0]['id']);

        $result = $this->_instance->getApplicableBoilerplates(Sales_Model_Document_Offer::class, null, $customer['id'], isDefault: false);
        $this->assertCount(1, $result['results']);
        $this->assertSame($boilerCustomer->getId(), $result['results'][0]['id']);

        $result = $this->_instance->getApplicableBoilerplates(Sales_Model_Document_Offer::class, Tinebase_DateTime::now()->addDay(5), isDefault: false);
        $this->assertCount(1, $result['results']);
        $this->assertSame($boilerDate->getId(), $result['results'][0]['id']);
    }
    
    /************ protected helper funcs *************/

    /**
     * get contract
     *
     * @param $title
     * @param $desc
     * @param $additionaldata
     * @return Sales_Model_Contract
     */
    protected function _getContract($title = 'phpunit contract', $desc = 'blabla', $additionaldata = [])
    {
        return new Sales_Model_Contract(array_merge([
            'title'         => $title,
            'description'   => $desc,
        ], $additionaldata), TRUE);
    }

    /**
     * get paging
     *
     * @return array
     */
    protected function _getPaging()
    {
        return array(
            'start' => 0,
            'limit' => 50,
            'sort' => 'number',
            'dir' => 'ASC',
        );
    }

    /**
     * get filter
     *
     * @param string $search
     * @return array
     */
    protected function _getFilter($search ='blabla' )
    {
        return array(
            array('field' => 'query', 'operator' => 'contains', 'value' => $search),
        );
    }

    /**
     * get product
     *
     * @return Sales_Model_Product
     */
    protected function _getProduct()
    {
        return new Sales_Model_Product(array(
            'name'          => [[
                Sales_Model_ProductLocalization::FLD_LANGUAGE => 'en',
                Sales_Model_ProductLocalization::FLD_TEXT => 'PHPUnit test product',
            ]],
            'price'         => 10000,
            'description'   => [[
                Sales_Model_ProductLocalization::FLD_LANGUAGE => 'en',
                Sales_Model_ProductLocalization::FLD_TEXT => 'test product description',
            ]],
        ));
    }

    /**
     * get product filter
     *
     * @return array
     */
    protected function _getProductFilter()
    {
        return array(
            array('field' => 'query',           'operator' => 'contains',       'value' => 'PHPUnit'),
        );
    }
    
    /**
     * @see https://forge.tine20.org/mantisbt/view.php?id=8840
     */
    public function testRelationConstraintsOwnSide()
    {
        $contract = Sales_Controller_Contract::getInstance()->create($this->_getContract());
    
        list($contact1, $contact2, $contact3, $contact4) = $this->_createContacts();
        
        $this->expectException('Tinebase_Exception_InvalidRelationConstraints');
        
        $this->_setContractRelations($contract, array($contact1, $contact2), 'CUSTOMER');
    }
    
    /**
     * @see https://forge.tine20.org/mantisbt/view.php?id=8840
     */
    public function testRelationConstraintsOtherSide()
    {
        $contract = Sales_Controller_Contract::getInstance()->create($this->_getContract());
        
        list($contact1, $contact2, $contact3, $contact4) = $this->_createContacts(4);
        
        $this->_setContractRelations($contract, array($contact1), 'RESPONSIBLE');

        unset($contact1->relations);
        Addressbook_Controller_Contact::getInstance()->update($contact1);
        $contact1 = Addressbook_Controller_Contact::getInstance()->get($contact1->getId(), NULL, TRUE);
        $this->assertEquals(1, count($contact1->relations), 'did not find expected relation in contact');
        
        // a partner may be added
        $relation = new Tinebase_Model_Relation(array(
            'related_degree' => 'sibling',
            'own_model'  => 'Addressbook_Model_Contact',
            'own_backend' => 'Sql',
            'own_id' => $contact2->getId(),
            'related_degree' => 'sibling',
            'related_model' => 'Sales_Model_Contract',
            'related_backend' => 'Sql',
            'related_id' => $contract->getId(),
            'type' => 'PARTNER'
        ));
        
        $contact2->relations = array($relation);

        $contact2 = Addressbook_Controller_Contact::getInstance()->update($contact2);
        $contact2 = Addressbook_Controller_Contact::getInstance()->get($contact2->getId(), NULL, TRUE);
        $this->assertEquals(1, count($contact2->relations));
        
        // a second partner may be added also
        $relation = new Tinebase_Model_Relation(array(
            'related_degree' => 'sibling',
            'own_model'  => 'Addressbook_Model_Contact',
            'own_backend' => 'Sql',
            'own_id' => $contact3->getId(),
            'related_degree' => 'sibling',
            'related_model' => 'Sales_Model_Contract',
            'related_backend' => 'Sql',
            'related_id' => $contract->getId(),
            'type' => 'PARTNER'
        ));
        
        $contact3->relations = array($relation);
        Addressbook_Controller_Contact::getInstance()->update($contact3);
        $contact3 = Addressbook_Controller_Contact::getInstance()->get($contact3->getId(), NULL, TRUE);
        $this->assertEquals(1, count($contact3->relations));
        
        $contract = Sales_Controller_Contract::getInstance()->get($contract->getId(), NULL, TRUE);
        $this->assertEquals(3, count($contract->relations));

        // but a second responsible must not be added
        $relation = new Tinebase_Model_Relation(array(
            'related_degree' => 'sibling',
            'own_model'  => 'Addressbook_Model_Contact',
            'own_backend' => 'Sql',
            'own_id' => $contact4->getId(),
            'related_degree' => 'sibling',
            'related_model' => 'Sales_Model_Contract',
            'related_backend' => 'Sql',
            'related_id' => $contract->getId(),
            'type' => 'RESPONSIBLE'
        ));
        
        $contact4->relations = array($relation);
        
        $this->expectException('Tinebase_Exception_InvalidRelationConstraints');
        $contact4 = Addressbook_Controller_Contact::getInstance()->update($contact4);
    }
    
    /**
     * tests if a product interval of 36 is possible and if an empty string gets converted to null
     */
    public function testContract()
    {
        $product = Sales_Controller_Product::getInstance()->create($this->_getProduct());
        $contract = array('id' => NULL, 'number' => 1, 'title' => 'test123', 'products' => array(array(
            'product_id' => $product->getId(),
            'interval' => 36,
            'billing_point' => 'begin',
            'quantity' => ''
        )));
        
        $contract = $this->_instance->saveContract($contract);
        
        $this->assertEquals(NULL, $contract['products'][0]['quantity']);
        $this->assertEquals(36, $contract['products'][0]['interval']);
    }

    /**
     * @see 0011494: activate advanced search for contracts (customers, ...)
     */
    public function testAdvancedContractsSearch()
    {
        Tinebase_Config::getInstance()->get(Tinebase_Config::FULLTEXT)->{Tinebase_Config::FULLTEXT_QUERY_FILTER} = true;

        $title = Tinebase_Record_Abstract::generateUID(20);
        Tinebase_Core::getPreference()->setValue(Tinebase_Preference::ADVANCED_SEARCH, true);
        $contract = Sales_Controller_Contract::getInstance()->create($this->_getContract($title));
        list($contact1) = $this->_createContacts(1);
        $this->_deleteContacts = [$contact1->getId()];
        $this->_setContractRelations($contract, array($contact1), 'RESPONSIBLE');
        $result = $this->_instance->searchContracts($this->_getFilter('wolf'), array());

        $this->assertEquals(1, $result['totalcount'], 'should find contract of customer person Peter Wolf');

        // test notcontains
        $contract2 = Sales_Controller_Contract::getInstance()->create($this->_getContract($title));

        $this->_deleteContracts = array($contract->getId(), $contract2->getId());

        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);

        $result = $this->_instance->searchContracts($this->_getFilter(), array());
        $this->assertEquals(2, $result['totalcount'], 'should find 2 contracts');

        // search with notcontains
        $search = $this->_instance->searchContracts(array(
            array('field' => 'query', 'operator' => 'notcontains', 'value' => 'wolf'),
            array('field' => 'title', 'operator' => 'equals', 'value' => $title),
        ), $this->_getPaging());

        $this->assertEquals(1, $search['totalcount']);
        $this->assertEquals($contract2->title, $search['results'][0]['title']);

        // search with notcontains
        $search = $this->_instance->searchContracts(array(
            array('field' => 'query', 'operator' => 'notcontains', 'value' => 'sheeeeep'),
            array('field' => 'title', 'operator' => 'equals', 'value' => $title),
        ), $this->_getPaging());
        
        $this->assertEquals(2, $search['totalcount']);
    }

    public function testExportPurchaseInvoiceToDatev()
    {
        Sales_Config::getInstance()->set(Sales_Config::DATEV_RECIPIENT_EMAILS_PURCHASE_INVOICE, [Tinebase_Core::getUser()->accountEmailAddress]);
        
        $pit = new Sales_PurchaseInvoiceTest('setUp');
        $pit->setUp();
        $invoice = $pit->createPurchaseInvoice();
        //insert attachment to invoice
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'testAttachmentData');
        $invoice = Sales_Controller_PurchaseInvoice::getInstance()->get($invoice['id']);
        $invoice->attachments = new Tinebase_Record_RecordSet('Tinebase_Model_Tree_Node', [
            [
                'name'      => 'testAttachmentData.txt',
                'tempFile'  => Tinebase_TempFile::getInstance()->createTempFile($path),
            ]
        ], true);
        $invoice = Sales_Controller_PurchaseInvoice::getInstance()->update($invoice);
        // feed test invoice data
        Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($invoice);
        $attachments = $invoice->attachments;
        $invoiceData[$invoice['id']] = $attachments->id;
        $this->_instance->exportInvoicesToDatevEmail('PurchaseInvoice', $invoiceData);
        // assert actionLog and decode data
        $actionLog = Tinebase_ControllerTest::assertActionLogEntry(Tinebase_Model_ActionLog::TYPE_DATEV_EMAIL, 1);
        $actionLog = $actionLog->getFirstRecord();
        $data = json_decode($actionLog->data, true);
        
        $invoice = Sales_Controller_PurchaseInvoice::getInstance()->get($invoice['id']);
        $this->assertEquals($invoice['last_datev_send_date'], $actionLog->datetime, 'invoice datev sent date should be the same as action log datetime');
        $this->assertStringContainsString('testAttachmentData.txt', $data['attachments'][0], 'attachement is invalid');
    }

    public function testInvoiceReversalStatusUpdate()
    {
        $invoice = $this->_createInvoice();
        $invoice->{Sales_Model_Document_Invoice::FLD_REVERSED_STATUS} = Sales_Config::DOCUMENT_REVERSED_STATUS_REVERSED;
        $updatedInvoice = Sales_Controller_Document_Invoice::getInstance()->update($invoice);
        self::assertEquals(Sales_Config::DOCUMENT_REVERSED_STATUS_REVERSED,
            $updatedInvoice->{Sales_Model_Document_Invoice::FLD_REVERSED_STATUS});

        $invoiceUpdatedViaJsonFE = $this->_instance->saveDocument_Invoice($updatedInvoice->toArray());
        self::assertEquals(Sales_Config::DOCUMENT_REVERSED_STATUS_REVERSED,
            $invoiceUpdatedViaJsonFE[Sales_Model_Document_Invoice::FLD_REVERSED_STATUS],
            'reversal status should stay the same');
    }

    /**
     * a quota of 0 is kept, an empty one is none
     */
    public function testContractProductQuotaZero()
    {
        $product = Sales_Controller_Product::getInstance()->create($this->_getProduct());
        $contract = $this->_instance->saveContract(['id' => null, 'number' => 1, 'title' => 'quota', 'products' => [[
            'product_id' => $product->getId(),
            'interval' => 1,
            'billing_point' => 'begin',
            Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER => '1',
            Sales_Model_ProductAggregate::FLD_QUOTA => 0,
        ]]]);
        $this->assertSame(0.0, (float) $contract['products'][0][Sales_Model_ProductAggregate::FLD_QUOTA]);
        $this->assertNotNull($contract['products'][0][Sales_Model_ProductAggregate::FLD_QUOTA]);

        $contract['products'][0][Sales_Model_ProductAggregate::FLD_QUOTA] = '';
        $contract = $this->_instance->saveContract($contract);
        $this->assertNull($contract['products'][0][Sales_Model_ProductAggregate::FLD_QUOTA]);
    }

    public function testUnitConversionConfigInRegistry()
    {
        $config = $this->_instance->getRegistryData()['billableUnitConversion'];
        $this->assertSame(['E34' => 1e9], array_intersect_key($config['unitOfMeasureGroups']['data'], ['E34' => 0]));
        $this->assertSame(['4L', 1.0], $config['billableUnitsByModel']['WebAccounting_Model_StoragePath']['data volume']);
        $this->assertSame('HUR', current($config['billableUnitPatterns']));
    }
}
