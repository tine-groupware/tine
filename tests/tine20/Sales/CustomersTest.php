<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2013-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * 
 */

/**
 * Test helper
 */
require_once dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Tinebase_Group
 */
class Sales_CustomersTest extends TestCase
{
    protected $_contactController;
    protected $_contractController;
    protected $_json;
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();
        
        $this->_contactController = Addressbook_Controller_Contact::getInstance();
        $this->_contractController = Sales_Controller_Contract::getInstance();
        $this->_json = new Sales_Frontend_Json();
    }
    
    /*
     * returns relation
    */
    protected function _getRelation($contract, $ipnet) {
        $r = new Tinebase_Model_Relation();
        $ra = array(
            'own_model' => 'Sales_Model_Coustomer',
            'own_backend' => 'Sql',
            'own_id' => $ipnet->getId(),
            'related_degree' => 'sibling',
            'name' => 'phpunit test',
            'related_model' => 'Sales_Model_Contract',
            'related_backend' => 'Sql',
            'related_id' => $contract->getId(),
            'type' => 'CONTRACT');
        $r->setFromArray($ra);
        return $r;
    }
    
    /**
     * @param Tinebase_Model_Container|null $adbContainer
     * @return array
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    protected function _createCustomer(?Tinebase_Model_Container $adbContainer = null, array $customerOverwrite = []): array
    {
        if (! $adbContainer) {
            $adbContainer = Tinebase_Container::getInstance()->getSharedContainer(
                Tinebase_Core::getUser()->getId(),
                Addressbook_Model_Contact::class,
                'WRITE'
            )->getFirstRecord();
        }
        
        $containerContracts = Tinebase_Container::getInstance()->getSharedContainer(
            Tinebase_Core::getUser()->getId(),
            Sales_Model_Contract::class,
            'WRITE'
        );
        
        $contact1 = $this->_contactController->create(new Addressbook_Model_Contact(
            array('n_given' => 'Yiting', 'n_family' => 'Huang', 'container_id' => $adbContainer->getId()))
        );
        $contact2 = $this->_contactController->create(new Addressbook_Model_Contact(
            array('n_given' => 'Hans Friedrich', 'n_family' => 'Ochs', 'container_id' => $adbContainer->getId()))
        );
        
        $contract = $this->_contractController->create(new Sales_Model_Contract(
            array('number' => '123', 'title' => 'Testing', 'description' => 'test123', 'container_id' => $containerContracts->getId())
        ));
        
        $customerData = array_merge(array(
            'name' => 'Worldwide Electronics International',
            'cpextern_id' => $contact1->getId(),
            'cpintern_id' => $contact2->getId(),
            'number'      => 4294967,
        
            'iban'        => 'CN09234098324098234598',
            'bic'         => '0239580429570923432444',
            'url'         => 'http://wwei.cn',
            'vatid'       => '239rc9mwqe9c2q',
            'credit_term' => '30',
            'currency'    => 'EUR',
            'curreny_trans_rate' => 7.034,
            'discount'    => 12.5,
        
            'postal' => [
                'prefix1' => 'no prefix 1',
                'prefix2' => 'no prefix 2',
                'street' => 'Mao st. 2000',
                'postalcode' => '1',
                'locality' => 'Shanghai',
                'region' => 'Shanghai',
                'countryname' => 'China',
                'pobox'   => '7777777',
            ],

            Sales_Model_Customer::FLD_DEBITORS => [
                [
                    Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Config::getInstance()->{Sales_Config::DEFAULT_DIVISION},
                    Sales_Model_Debitor::FLD_BILLING => [[
                        // setting id here (id is needed in fe store)
                        'id' => '1406708670499',
                        'prefix1' => 'no prefix1',
                        'prefix2' => 'no prefix2',
                        'street' => 'Mao st. 1',
                        'postalcode' => '2345425',
                        'locality' => 'Shenzen',
                        'region' => 'Sichuan',
                        'countryname' => 'China',
                        'pobox'   => '999999999',
                        'type' => 'billing',
                        'relations' => array(
                            array(
                                'own_model' => 'Sales_Model_Address',
                                'own_backend' => 'Sql',
                                'related_degree' => 'sibling',
                                'remark' => 'phpunit test',
                                'related_model' => 'Sales_Model_Contract',
                                'related_backend' => 'Sql',
                                'related_id' => $contract->getId(),
                                'type' => 'CONTRACT'
                            )
                        )
                    ]],
                    Sales_Model_Debitor::FLD_DELIVERY => [[
                        'id' => '1406708670491',
                        'prefix1' => 'no prefix 1',
                        'prefix2' => 'no prefix 2',
                        'street' => 'Mao st. 2',
                        'postalcode' => '1',
                        'locality' => 'Peking',
                        'region' => 'Peking',
                        'countryname' => 'China',
                        'pobox'   => '888888888',
                        'type' => 'delivery'
                    ]],
                    Sales_Model_Debitor::FLD_EINVOICE_CONFIG => null,
                ]
            ],
        ), $customerOverwrite);
        
        return $this->_json->saveCustomer($customerData);
    }

    public function testCreditTermNull()
    {
        $retVal = $this->_createCustomer(null, ['credit_term' => null]);
        $this->assertSame(Sales_Config::getInstance()->{Sales_Config::DEFAULT_PAYMENT_TERMS}, $retVal['credit_term']);
    }

    public function testCreditTermZero()
    {
        $retVal = $this->_createCustomer(null, ['credit_term' => 0]);
        $this->assertSame(0, $retVal['credit_term']);
    }

    /**
     * a new debitor gets the price type of the config (e.g. gross for private customers), a price type given is kept
     */
    public function testDebitorPriceTypeDefaultFromConfig(): void
    {
        $oldPriceType = Sales_Config::getInstance()->{Sales_Config::DEFAULT_DEBITOR_PRICE_TYPE};
        Sales_Config::getInstance()->set(Sales_Config::DEFAULT_DEBITOR_PRICE_TYPE, Sales_Config::PRICE_TYPE_GROSS);
        // the default of the field is taken from the config when the model configuration is built
        Sales_Model_Debitor::resetConfiguration();
        try {
            $customer = $this->_createCustomer(null, [
                'name' => 'price type ' . Tinebase_Record_Abstract::generateUID(8),
                'number' => random_int(100000, 999999),
            ]);
            $debitor = $customer[Sales_Model_Customer::FLD_DEBITORS][0];
            $this->assertSame(Sales_Config::PRICE_TYPE_GROSS, $debitor[Sales_Model_Debitor::FLD_PRICE_TYPE]);

            $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_PRICE_TYPE] =
                Sales_Config::PRICE_TYPE_NET;
            $customer = $this->_json->saveCustomer($customer);
            $debitor = $customer[Sales_Model_Customer::FLD_DEBITORS][0];
            $this->assertSame(Sales_Config::PRICE_TYPE_NET, $debitor[Sales_Model_Debitor::FLD_PRICE_TYPE]);
        } finally {
            Sales_Config::getInstance()->set(Sales_Config::DEFAULT_DEBITOR_PRICE_TYPE, $oldPriceType);
            Sales_Model_Debitor::resetConfiguration();
        }
    }

    public function testLifecycleCustomer()
    {
        $retVal = $this->_createCustomer();
        
        $this->assertEquals(4294967, $retVal["number"]);
        $this->assertEquals("Worldwide Electronics International", $retVal["name"]);
        $this->assertEquals("http://wwei.cn", $retVal["url"]);
        $this->assertEquals(NULL, $retVal['description']);
        $this->assertSame(30, $retVal['credit_term']);
        
        $this->assertEquals('Yiting', $retVal['cpextern_id']['n_given']);
        $this->assertEquals('Huang', $retVal['cpextern_id']['n_family']);
        
        $this->assertEquals('Hans Friedrich', $retVal['cpintern_id']['n_given']);
        $this->assertEquals('Ochs', $retVal['cpintern_id']['n_family']);

        // test billing and delivery addresses get resolved
        $this->assertTrue(is_array($retVal['debitors'][0]['delivery']));
        $this->assertEquals(1, count($retVal['debitors'][0]['delivery']));
        $this->assertEquals('Peking', $retVal['debitors'][0]['delivery'][0]['locality']);
        $this->assertEquals('China', $retVal['debitors'][0]['delivery'][0]['countryname']);

        $this->assertTrue(is_array($retVal['debitors'][0]['billing']));
        $this->assertEquals(1, count($retVal['debitors'][0]['billing']));
        $this->assertEquals('Shenzen', $retVal['debitors'][0]['billing'][0]['locality']);
        $this->assertEquals('China', $retVal['debitors'][0]['billing'][0]['countryname']);

        // @see: 0009378: create a test for resolving dependent records recursively
        $this->assertEquals('Sales_Model_Contract', $retVal['debitors'][0]['billing'][0]['relations'][0]['related_model']);
        $this->assertEquals('Testing', $retVal['debitors'][0]['billing'][0]['relations'][0]['related_record']['title']);

        $this->assertArrayHasKey('fulltext', $retVal['debitors'][0]['billing'][0]);
        
        // delete record (set deleted=1) of customer and assigned addresses
        $this->_json->deleteCustomers(array($retVal['id']));
        
        $customerBackend = new Sales_Backend_Customer();
        $deletedCustomer = $customerBackend->get($retVal['id'], true);
        $this->assertEquals(1, $deletedCustomer->is_deleted);
        
        $addressBackend = new Sales_Backend_Address();
        $deletedAddresses = $addressBackend->getMultipleByProperty($retVal['id'], 'customer_id', true);

        $this->assertEquals(1, $deletedAddresses->count());
        
        foreach($deletedAddresses as $address) {
            $this->assertEquals(1, $address->is_deleted);
        }

        $deletedAddresses = $addressBackend->getMultipleByProperty($retVal['debitors'][0]['id'], 'debitor_id', true);

        $this->assertEquals(2, $deletedAddresses->count());

        foreach($deletedAddresses as $address) {
            $this->assertEquals(1, $address->is_deleted);
        }

        $this->expectException('Tinebase_Exception_NotFound');
        
        return $this->_json->getCustomer($retVal['id']);
    }
    
    /**
     * checks if the number is always set to the correct value
     */
    public function testNumberable()
    {
        $controller = Sales_Controller_Customer::getInstance();
    
        $record = $controller->create(new Sales_Model_Customer(array('name' => 'auto1',
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        )));
    
        $this->assertEquals(1, $record->number);
    
        $record = $controller->create(new Sales_Model_Customer(array('name' => 'auto2',
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        )));
    
        $this->assertEquals(2, $record->number);
    
        // set number to 4, should return the formatted number
        $record = $controller->create(new Sales_Model_Customer(array('name' => 'manu1', 'number' => 4,
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        )));
        $this->assertEquals(4, $record->number);
    
        // the next number should be a number after the manual number
        $record = $controller->create(new Sales_Model_Customer(array('name' => 'auto3',
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        )));
        $this->assertEquals(5, $record->number);
    }

    public function testResolvingBillingAddressesOnSearch()
    {
        $customer = $this->_createCustomer();
        
        $this->assertEquals(1, count($customer['debitors'][0]['billing']));
        $this->assertEquals(1, count($customer['debitors'][0]['delivery']));
        
        $customers = $this->_json->searchCustomers(array(), array());
        
        $this->assertEquals(1, count($customers['results'][0]['debitors'][0]['billing']));
        $this->assertEquals(1, count($customers['results'][0]['debitors'][0]['delivery']));
    }
    
    /**
     * a debitor has one default billing and one default delivery address
     */
    public function testDefaultAddresses(): void
    {
        $customer = $this->_createCustomer();
        // the only one is the default one
        $this->assertTrue((bool) $customer['debitors'][0]['billing'][0][Sales_Model_Address::FLD_IS_DEFAULT]);
        $this->assertTrue((bool) $customer['debitors'][0]['delivery'][0][Sales_Model_Address::FLD_IS_DEFAULT]);

        // two marked (e.g. a client that didn't unset the first one): the first one marked stays the default one
        $second = $customer['debitors'][0]['billing'][0];
        unset($second['id']);
        $second['street'] = 'Mao st. 3';
        $second[Sales_Model_Address::FLD_IS_DEFAULT] = true;
        $customer['debitors'][0]['billing'][] = $second;
        $customer = $this->_json->saveCustomer($customer);
        $defaults = array_column(array_filter($customer['debitors'][0]['billing'],
            fn($address) => (bool) $address[Sales_Model_Address::FLD_IS_DEFAULT]), 'street');
        $this->assertSame(['Mao st. 1'], $defaults, 'the first one marked stays the default one');

        // none marked: the first one is the default one
        foreach ($customer['debitors'][0]['billing'] as &$address) {
            $address[Sales_Model_Address::FLD_IS_DEFAULT] = false;
        }
        unset($address);
        $customer['debitors'][0]['billing'] = array_reverse($customer['debitors'][0]['billing']);
        $customer = $this->_json->saveCustomer($customer);
        $this->assertCount(1, array_filter($customer['debitors'][0]['billing'],
            fn($address) => (bool) $address[Sales_Model_Address::FLD_IS_DEFAULT]));
    }

    /**
     * tests if the last billing address gets deleted
     */
    public function testDeleteLastBillingAddress()
    {
        $customer = $this->_createCustomer();
        
        $this->assertEquals(1, count($customer['debitors'][0]['billing']));
        $this->assertEquals(1, count($customer['debitors'][0]['delivery']));
        
        $customer['debitors'][0]['billing'] = array();
        $this->_json->saveCustomer($customer);
        
        $customer = $this->_json->getCustomer($customer['id']);
        
        $this->assertTrue(empty($customer['debitors'][0]['billing']));
    }
    
    /**
     * tests if an exception gets thrown if a address is used as a billing address
     */
    public function testDeleteUsedBillingAddress()
    {
        $customer = $this->_createCustomer();
        
        $containerContracts = Tinebase_Container::getInstance()->getSharedContainer(
            Tinebase_Core::getUser()->getId(),
            Sales_Model_Contract::class,
            'WRITE'
        );
        
        $contract = $this->_contractController->create(new Sales_Model_Contract(array(
            'number' => '123', 
            'title' => 'Testing', 
            'description' => 'test123', 
            'container_id' => $containerContracts->getId(),
            'start_date' => Tinebase_DateTime::now(),
            'billing_address_id' => $customer['debitors'][0]['billing'][0]['id'],
        )));

        $this->assertInstanceOf(Sales_Model_Address::class, $contract->billing_address_id);

        // if the property is set to null, no handling of this dependent records must be done
        $customer['debitors'][0]['billing'] = NULL;
        $customer = $this->_json->saveCustomer($customer);
        $this->assertEquals(1, count($customer['debitors'][0]['billing']));
        
        // if the property is set to an empty array, all (in this case the last) dependent record(s) should 
        // be deleted (in this case deleting should fail, because the billing address is used in a contract)
        
        $this->expectException('Sales_Exception_DeleteUsedBillingAddress');
        
        $customer['debitors'][0]['billing'] = array();
        $this->_json->saveCustomer($customer);
    }

    /**
     * customers and debitors have the evaluation dimensions cost center and cost bearer, contracts also the cost bearer
     */
    public function testEvaluationDimensions(): void
    {
        $createItem = function (string $dimensionName, string $number): string {
            $dimension = Tinebase_Controller_EvaluationDimension::getInstance()->getAll()
                ->find(Tinebase_Model_EvaluationDimension::FLD_NAME, $dimensionName);
            return Tinebase_Controller_EvaluationDimensionItem::getInstance()->create(
                new Tinebase_Model_EvaluationDimensionItem([
                    Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER => $number,
                    Tinebase_Model_EvaluationDimensionItem::FLD_NAME => $dimensionName . ' ' . $number,
                    Tinebase_Model_EvaluationDimensionItem::FLD_EVALUATION_DIMENSION_ID => $dimension->getId(),
                ], true)
            )->getId();
        };
        $costCenter = $createItem(Tinebase_Model_EvaluationDimension::COST_CENTER, '4711');
        $costBearer = $createItem(Tinebase_Model_EvaluationDimension::COST_BEARER, '0815');
        $id = fn($value) => is_array($value) ? $value['id'] : $value;

        $customer = $this->_createCustomer(null, [
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER => $costCenter,
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_BEARER => $costBearer,
        ]);
        $customer[Sales_Model_Customer::FLD_DEBITORS][0][Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_BEARER] =
            $costBearer;
        $customer = $this->_json->saveCustomer($customer);

        $this->assertSame($costCenter, $id($customer[Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER]));
        $this->assertSame($costBearer, $id($customer[Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_BEARER]));
        $debitor = $customer[Sales_Model_Customer::FLD_DEBITORS][0];
        $this->assertSame($costBearer, $id($debitor[Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_BEARER]));
        $this->assertArrayHasKey(
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER,
            Sales_Model_Debitor::getConfiguration()->getFields()
        );
        $this->assertArrayHasKey(
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_BEARER,
            Sales_Model_Contract::getConfiguration()->getFields()
        );
    }

    /**
     * tests setting a debitor number of a billing address
     */
    public function testChangeDebitorNumber()
    {
        $customer = $this->_createCustomer();
        $customer['debitors'][0]['delivery'] = array();
        $customer = $this->_json->saveCustomer($customer);
        
        //$this->assertEquals(1406708670499, $customer['debitors'][0]['billing'][0]['id']);
        $this->assertEquals(1, count($customer['debitors'][0]['billing']));
        $this->assertEquals(0, count($customer['debitors'][0]['delivery']));
        
        $customer = $this->_json->getCustomer($customer['id']);
        $customer['debitors'][0]['delivery'] = NULL;
        $customer = $this->_json->saveCustomer($customer);
    
        $this->assertEquals(0, count($customer['debitors'][0]['delivery']));
    }

    public function testAutoCustomerContactRelation()
    {
        // create contact (in container with $container->xprops()[Sales_Config::XPROP_CUSTOMER_ADDRESSBOOK]
        // -> auto creates customer
        $container = Tinebase_Container::getInstance()->getSharedContainer(
            Tinebase_Core::getUser()->getId(),
            Addressbook_Model_Contact::class,
            'WRITE'
        )->getFirstRecord();
        $container->xprops()[Sales_Config::XPROP_CUSTOMER_ADDRESSBOOK] = true;
        $container = Tinebase_Container::getInstance()->update($container);
        Tinebase_Container::getInstance()->resetClassCache();
        Tinebase_Record_Expander_DataRequest::clearCache();

        $contact = $this->_contactController->create(new Addressbook_Model_Contact([
            'container_id' => $container->getId(),
            'n_family' => 'new vip customer',
        ]));

        // TODO assert customer + special relation (TYPE CONTACTCUSTOMER - see \Sales_Controller::createUpdatePostalAddress)
//        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Customer::class, [
//            ['field' => 'relations', 'operator' => 'definedBy', 'value' => [
//                ['field' => 'related_id', 'operator' => 'equals' , 'value' => $contact->getId()],
//                ['field' => 'type', 'operator' => 'equals' , 'value' => 'CONTACTCUSTOMER'],
//                ['field' => 'own_model',     'operator' => 'equals', 'value' => Sales_Model_Customer::class],
//                ['field' => 'related_model', 'operator' => 'equals', 'value' => Addressbook_Model_Contact::class],
//            ]],
//        ]);
//        $customer = Sales_Controller_Customer::getInstance()->search($filter);
//        self::assertCount(1, count($customer));

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_Relation::class, [
            ['field' => 'related_id', 'operator' => 'equals' , 'value' => $contact->getId()],
            ['field' => 'type', 'operator' => 'equals' , 'value' => 'CONTACTCUSTOMER'],
            ['field' => 'own_model',     'operator' => 'equals', 'value' => Sales_Model_Customer::class],
            ['field' => 'related_model', 'operator' => 'equals', 'value' => Addressbook_Model_Contact::class],
        ]);
        $relations = Tinebase_Relations::getInstance()->search($filter);
        self::assertCount(1, $relations, 'contact-customer relation not found');

        // TODO assert customer
    }

    public function testMultiDivisionNoGrants()
    {
        $div = Sales_Controller_Division::getInstance()->create($this->getDivision([
            Sales_Model_Division::FLD_TITLE => 'unittest',
            Sales_Model_Division::FLD_GRANTS => [[
                'account_id'      => Tinebase_Core::getUser()->getId(),
                'account_type'    => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                Sales_Model_DivisionGrants::GRANT_ADMIN => true,
            ]],
        ]));
        $customer = $this->_createCustomer();
        $customer[Sales_Model_Customer::FLD_DEBITORS] = [[
            Sales_Model_Debitor::FLD_NAME => 'unittest',
            Sales_Model_Debitor::FLD_DIVISION_ID => $div->getId(),
            Sales_Model_Debitor::FLD_BILLING => [[
                Sales_Model_Address::FLD_NAME => 'a'
            ],
        ]]];

        $customer = $this->_json->saveCustomer($customer);
        $this->assertSame(1, count($customer['debitors']));
        $this->assertSame('unittest', $customer['debitors'][0]['name'] ?? '?? escape');

        Tinebase_Core::setUser($this->_personas['sclever']);
        $result = $this->_json->searchCustomers([
            ['field' => 'number', 'operator' => 'equals', 'value' => $customer['number']],
        ], []);

        $this->assertSame(0, $result['totalcount']);
    }

    /**
     * no division grants access to a customer without debitors (its delegated acl field is an empty record set): only
     * the admins of Sales may access it - before, everybody could get, update and delete it. Creating a customer
     * without debitors stays possible (it gets a default debitor after it is created).
     */
    public function testCustomerWithoutDebitorsOnlyForAdmins(): void
    {
        // the customer gets a default debitor, the admin removes it
        $customer = $this->_json->saveCustomer(
            $this->_createCustomer(null, [Sales_Model_Customer::FLD_DEBITORS => []])
        );
        $this->assertCount(1, $customer[Sales_Model_Customer::FLD_DEBITORS], 'default debitor');
        $customer[Sales_Model_Customer::FLD_DEBITORS] = [];
        $customer = $this->_json->saveCustomer($customer);
        $this->assertSame([], $customer[Sales_Model_Customer::FLD_DEBITORS]);
        $controller = Sales_Controller_Customer::getInstance();

        // the user may manage customers, but is no admin of Sales anymore
        $originalRoleRights = $this->_removeRoleRight(Sales_Config::APP_NAME, Tinebase_Acl_Rights::ADMIN);
        $user = Tinebase_Core::getUser();
        $this->assertFalse($user->hasRight(Sales_Config::APP_NAME, Tinebase_Acl_Rights::ADMIN));
        $this->assertTrue($user->hasRight(Sales_Config::APP_NAME, Sales_Acl_Rights::MANAGE_CUSTOMERS));

        try {
            $controller->get($customer['id']);
            $this->fail('get of a customer without debitors should be denied');
        } catch (Tinebase_Exception_AccessDenied) {
        }
        // NOTE: update / delete via the grant check - their AccessDenied would roll back all transactions, also the
        //       one of the test
        $aclChecks = $controller->doContainerACLChecks(false);
        try {
            $record = $controller->get($customer['id']);
        } finally {
            $controller->doContainerACLChecks($aclChecks);
        }
        foreach (['update', 'delete'] as $action) {
            $this->assertFalse(
                $controller->checkGrant($record, $action, false),
                $action . ' of a customer without debitors should be denied'
            );
        }
        // creating a customer without debitors is not affected (it gets a default debitor afterwards)
        $this->assertTrue($controller->checkGrant(new Sales_Model_Customer([
            'name' => 'unittest',
            Sales_Model_Customer::FLD_DEBITORS => [],
        ]), 'create', false));

        // the admin of Sales may access it
        foreach ($originalRoleRights as $roleId => $rights) {
            Tinebase_Acl_Roles::getInstance()->setRoleRights($roleId, $rights);
        }
        Tinebase_Acl_Roles::getInstance()->resetClassCache();
        $this->assertSame($customer['id'], $controller->get($customer['id'])->getId());
        $this->assertTrue($controller->checkGrant($record, 'update', false));
    }
}
