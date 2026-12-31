<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Test class for Tinebase_Group
 */
class Sales_ControllerTest extends TestCase
{
    /**
     * @var Sales_Controller_Contract
     */
    protected $_backend = array();
    
    /**
     * the costcenter number used for the tests
     * 
     * @var string
     */
    protected $_costCenterNumber;
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->_backend = Sales_Controller_Contract::getInstance();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // the numberables are cached with the settings of their numbering range
        Tinebase_Numberable::clearCache();
    }

    public function testEvalDimFilter()
    {
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->getAll()->find(Tinebase_Model_EvaluationDimension::FLD_NAME, Tinebase_Model_EvaluationDimension::COST_CENTER);
        $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS} =
            new Tinebase_Record_RecordSet(Tinebase_Model_EvaluationDimensionItem::class, [
                new Tinebase_Model_EvaluationDimensionItem([
                    Tinebase_Model_EvaluationDimensionItem::FLD_NAME => 'foo',
                    Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER => '1',
                ], true),
                new Tinebase_Model_EvaluationDimensionItem([
                    Tinebase_Model_EvaluationDimensionItem::FLD_NAME => 'bar',
                    Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER => '2',
                    'divisions' => new Tinebase_Record_RecordSet(Sales_Model_DivisionEvalDimensionItem::class, [
                        new Sales_Model_DivisionEvalDimensionItem([
                            Sales_Model_DivisionEvalDimensionItem::FLD_DIVISION_ID => Sales_Config::getInstance()->{Sales_Config::DEFAULT_DIVISION},
                        ], true),
                    ]),
                ], true),
            ]);
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->update($cc);
        $foo = $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->find(Tinebase_Model_EvaluationDimensionItem::FLD_NAME, 'foo');
        $bar = $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->find(Tinebase_Model_EvaluationDimensionItem::FLD_NAME, 'bar');

        $result = Tinebase_Controller_EvaluationDimensionItem::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_EvaluationDimensionItem::class, [
            ['field' => 'divisions', 'operator' => 'definedBy', 'value' => null],
            ['field' => 'divisions', 'operator' => 'definedBy', 'value' => [
                ['field' => 'division_id', 'operator' => 'in', 'value' => [Sales_Config::getInstance()->{Sales_Config::DEFAULT_DIVISION}]]
            ]],
        ], Tinebase_Model_Filter_FilterGroup::CONDITION_OR));

        $this->assertGreaterThanOrEqual(2, $result->count());
        $this->assertInstanceOf(Tinebase_Model_EvaluationDimensionItem::class, $result->getById($foo->getId()));
        $this->assertInstanceOf(Tinebase_Model_EvaluationDimensionItem::class, $result->getById($bar->getId()));
    }
    
    /**
     * try to add a contract
     *
     */
    public function testAddContract()
    {
        $contractData = $this->_getContract();
        $contract = $this->_backend->create($contractData);
        
        // checks
        $this->assertEquals($contractData->getId(), $contract->getId());
        $this->assertGreaterThan(0, $contract->number);
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $contract->created_by);
        
        // cleanup
        $this->_backend->delete($contract->getId());
    }
    
    /**
     * try to get a contract
     *
     */
    public function testGetContract()
    {
        $contractData = $this->_getContract();
        $this->_backend->create($contractData);
        $contract = $this->_backend->get($contractData->getId());
        
        // checks
        $this->assertEquals($contractData->getId(), $contract->getId());
        $this->assertGreaterThan(0, $contract->number);
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $contract->created_by);
        
        // cleanup
        $this->_backend->delete($contract->getId());
    }

    public function testRelatedContractTouch()
    {
        $contract = $this->_backend->create($this->_getContract());
        $this->assertSame(1, (int)$contract->seq);
        Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_fn' => 'unittest',
            'relations' => [[
                'related_model' => Sales_Model_Contract::class,
                'related_id' => $contract->getId(),
                'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
                'type' => 'foo'
            ]]
        ]));

        $contract = $this->_backend->get($contract->getId());
        $this->assertSame(2, (int)$contract->seq);
    }
    
    /**
     * get contract
     *
     * @return Sales_Model_Contract
     */
    protected function _getContract()
    {
        return new Sales_Model_Contract(array(
            'title'         => 'phpunit contract',
            'description'   => 'blabla',
            'id'            => Tinebase_Record_Abstract::generateUID()
        ), TRUE);
    }
    
    protected function _getContractNumberingRange(): Tinebase_Model_NumberableConfig
    {
        foreach (Sales_Model_Contract::getConfiguration()->getAutoincrementFields() as $fieldDef) {
            if ('number' === $fieldDef['fieldName']) {
                return Tinebase_Numberable::getCreateUpdateNumberableConfig(Sales_Model_Contract::class, 'number',
                    $fieldDef);
            }
        }
        self::fail('contract number is no numberable');
    }

    protected function _setContractNumberingRange(array $data): Tinebase_Model_NumberableConfig
    {
        $numberingRange = $this->_getContractNumberingRange();
        foreach ($data as $field => $value) {
            $numberingRange->{$field} = $value;
        }
        $numberingRange = Tinebase_Controller_NumberableConfig::getInstance()->update($numberingRange);
        Tinebase_Numberable::clearCache();
        return $numberingRange;
    }

    /**
     * the contract numbers come from the numbering range "Sales_Model_Contract number" (CoreData -> Numbering
     * Ranges) - not editable: a given number is ignored, a changed number is kept
     */
    public function testContractNumberFromNumberingRange()
    {
        $numberingRange = $this->_getContractNumberingRange();
        self::assertSame('V-', $numberingRange->{Tinebase_Model_NumberableConfig::FLD_PREFIX});
        self::assertEquals(5, $numberingRange->{Tinebase_Model_NumberableConfig::FLD_ZEROFILL});
        self::assertFalse((bool)$numberingRange->{Tinebase_Model_NumberableConfig::FLD_EDITABLE});

        $contract1 = $this->_backend->create($this->_getContract());
        self::assertMatchesRegularExpression('/^V-\d{5,}$/', $contract1->number);

        $contract2 = $this->_getContract();
        $contract2->number = 'V-99999';
        $contract2 = $this->_backend->create($contract2);
        self::assertSame((int)substr($contract1->number, 2) + 1, (int)substr($contract2->number, 2),
            'the given number must be ignored');

        $contract2->number = 'V-99999';
        $contract2 = $this->_backend->update($contract2);
        self::assertNotSame('V-99999', $contract2->number, 'the number must not be changed');
    }

    /**
     * editable numbering range: the numbers can be set and changed, a changed number is freed
     */
    public function testEditableContractNumber()
    {
        $this->_setContractNumberingRange([Tinebase_Model_NumberableConfig::FLD_EDITABLE => true]);

        $contract1 = $this->_getContract();
        $contract1->number = 'V-90000';
        $contract1 = $this->_backend->create($contract1);
        self::assertSame('V-90000', $contract1->number);

        $contract2 = $this->_backend->create($this->_getContract());
        self::assertSame('V-90001', $contract2->number, 'next number after the highest one');

        // renumber the last contract: its number is freed and the next contract gets it again (no gap)
        $contract2->number = 'V-90005';
        $contract2 = $this->_backend->update($contract2);
        self::assertSame('V-90005', $contract2->number);
        $contract2->number = 'V-90001';
        $this->_backend->update($contract2);
        $contract3 = $this->_backend->create($this->_getContract());
        self::assertSame('V-90002', $contract3->number);

        // a number in use can't be set twice
        $contract4 = $this->_getContract();
        $contract4->number = 'V-90000';
        try {
            $this->_backend->create($contract4);
            self::fail('a contract number must not be used twice');
        } catch (Tinebase_Exception_UnexpectedValue) {}
    }

    /**
     * a contract save that fails must not use up a contract number - else the contract numbers have gaps
     */
    public function testFailedContractCreateDoesNotUseUpNumber()
    {
        // the rollback of the failed create frees the number: it needs a real transaction, not the one of the test.
        // commit the (still empty) test transaction and start a new one afterwards for the tearDown
        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);

        $db = Tinebase_Core::getDb();
        $bucket = $this->_getContractNumberingRange()->{Tinebase_Model_NumberableConfig::FLD_BUCKET_KEY};
        $countNumbers = fn() => (int)$db->fetchOne('SELECT COUNT(*) FROM ' . $db->quoteIdentifier(SQL_TABLE_PREFIX
            . 'numberable') . ' WHERE ' . $db->quoteInto($db->quoteIdentifier('bucket') . ' = ?', $bucket));
        $numbersBefore = $countNumbers();

        // a contract has max one customer
        $contract = $this->_getContract();
        $contract->relations = array_map(fn($persona) => [
            'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_model' => Addressbook_Model_Contact::class,
            'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_id' => $this->_personas[$persona]->contact_id,
            'type' => 'CUSTOMER',
        ], ['sclever', 'pwulf']);
        try {
            $this->_backend->create($contract);
            self::fail('the contract with two customers must not be saved');
        } catch (Tinebase_Exception_InvalidRelationConstraints) {
        } finally {
            $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction($db);
        }

        self::assertSame($numbersBefore, $countNumbers(), 'the failed save used up a contract number');
    }

    /**
     * update Sales 19.17: the contract numbers move from the old counter to the numbering range, the old settings
     * "manually" / "number" become an editable range without prefix
     */
    public function testUpdateMovesContractNumbersToNumberingRange()
    {
        $db = Tinebase_Core::getDb();
        $salesAppId = Tinebase_Application::getInstance()->getApplicationByName(Sales_Config::APP_NAME)->getId();
        $numberableTable = SQL_TABLE_PREFIX . 'numberable';
        $db->delete($numberableTable, $db->quoteInto($db->quoteIdentifier('bucket') . ' LIKE ?',
            Sales_Model_Contract::class . '#%'));
        foreach (['contractNumberGeneration' => 'manual', 'contractNumberValidation' => 'integer'] as $name => $value) {
            $db->insert(SQL_TABLE_PREFIX . 'config', [
                'id' => Tinebase_Record_Abstract::generateUID(),
                'application_id' => $salesAppId,
                'name' => $name,
                'value' => json_encode($value),
            ]);
        }
        // contracts with manual numbers (written by the backend, like before the update)
        $contractBackend = new Sales_Backend_Contract();
        foreach (['17', '18', 'X-3', '25'] as $number) {
            $contract = $this->_getContract();
            $contract->number = $number;
            $contract->container_id = Sales_Controller_Contract::getSharedContractsContainer()->getId();
            $contract = $contractBackend->create($contract);
            if ('25' === $number) {
                $contract->is_deleted = 1;
                $contractBackend->update($contract);
            }
        }

        // like setup.php --update
        Tinebase_Core::setUser(Setup_Update_Abstract::getSetupFromConfigOrCreateOnTheFly());
        (new Sales_Setup_Update_19(Setup_Backend_Factory::factory()))->update017();
        Tinebase_Core::setUser($this->_originalTestUser);

        $numberingRange = $this->_getContractNumberingRange();
        self::assertTrue((bool)$numberingRange->{Tinebase_Model_NumberableConfig::FLD_EDITABLE});
        self::assertSame('', $numberingRange->{Tinebase_Model_NumberableConfig::FLD_PREFIX});
        $numbers = $db->fetchCol('SELECT ' . $db->quoteIdentifier('number') . ' FROM '
            . $db->quoteIdentifier($numberableTable) . ' WHERE ' . $db->quoteInto($db->quoteIdentifier('bucket')
            . ' = ?', $numberingRange->{Tinebase_Model_NumberableConfig::FLD_BUCKET_KEY}));
        self::assertContains('17', array_map('strval', $numbers));
        self::assertContains('18', array_map('strval', $numbers));
        self::assertNotContains('25', array_map('strval', $numbers), 'number of a deleted contract');
        self::assertSame('0', (string)$db->fetchOne('SELECT COUNT(*) FROM ' . $db->quoteIdentifier(SQL_TABLE_PREFIX
            . 'config') . ' WHERE ' . $db->quoteInto($db->quoteIdentifier('name') . ' IN (?)',
            ['contractNumberGeneration', 'contractNumberValidation'])), 'old settings removed');

        Tinebase_Numberable::clearCache();
        $contract = $this->_backend->create($this->_getContract());
        self::assertSame((string)(max(array_map('intval', $numbers)) + 1), $contract->number);
    }

    /**
     * tests resolving the fulltext property of the address
     */
    public function testResolveVirtualFields()
    {
        $address = array(
            'prefix1' => 'Meister',
            'prefix2' => 'Eder',
            'street' => 'Brunnengässla 4',
            'postalcode' => '80331',
            'locality' => 'Munich',
            'region' => 'Bavaria',
            'countryname' => 'DE',
            'type' => 'billing',
        );
        
        $i18nTypeString = Tinebase_Translation::getTranslation('Sales')->_('billing');
        
        $result = Sales_Controller_Address::getInstance()->resolveVirtualFields($address);
        $this->assertEquals($result['fulltext'], "Meister Eder, Brunnengässla 4, 80331 Munich ($i18nTypeString)");
    }

    /**
     * tests adding and removing of products to a contract
     */
    public function testAddDeleteProducts()
    {
        $prodTest = new Sales_ProductControllerTest('setUp');
        $productOne = $prodTest->testCreateProduct();
        $productTwo = $prodTest->testCreateProduct();

        $contractData = $this->_getContract();
        $contractData->products = array(
            array(
                'product_id' => $productOne->getId(),
                'quantity' => 1,
                'interval' => 1,
                'billing_point' => 1,
                'json_attributes' => [
                    'assignedAccountables' => [[
                            'model' => 'a',
                            'id'    => 1,
                        ], [
                            'model' => 'a',
                            'id'    => 1,
                        ]],
                    ],
            ),
            array(
                'product_id' => $productTwo->getId(),
                'quantity' => 1,
                'interval' => 1,
                'billing_point' => 1,
            ),
        );
        $this->_backend->create($contractData);
        $contract = $this->_backend->get($contractData->getId());

        // checks
        $this->assertEquals($contractData->getId(), $contract->getId());
        $this->assertGreaterThan(0, $contract->number);
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $contract->created_by);

        // check count of product aggregates
        $filter = new Sales_Model_ProductAggregateFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(
            array('field' => 'contract_id', 'operator' => 'equals', 'value' => $contract->getId())
        ));
        $productAggregates = Sales_Controller_ProductAggregate::getInstance()->search($filter);
        $this->assertEquals(2, count($productAggregates));
        static::assertEquals(1, count($productAggregates->find('product_id', $productOne->getId())
            ->json_attributes['assignedAccountables']));

        $contractData->products = array(
            array(
                'product_id' => $productOne->getId(),
                'quantity' => 1,
                'interval' => 1,
                'billing_point' => 1,
                'json_attributes' => [
                    'assignedAccountables' => [[
                        'model' => 'a',
                        'id'    => 1,
                    ], [
                        'model' => 'a',
                        'id'    => 1,
                    ]],
                ],
            ),
        );
        $this->_backend->update($contractData);
        $contract = $this->_backend->get($contractData->getId());

        // check count of product aggregates
        $filter = new Sales_Model_ProductAggregateFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(
            array('field' => 'contract_id', 'operator' => 'equals', 'value' => $contract->getId())
        ));
        $productAggregates = Sales_Controller_ProductAggregate::getInstance()->search($filter);
        $this->assertEquals(1, count($productAggregates));
        static::assertEquals(1, count($productAggregates->find('product_id', $productOne->getId())
            ->json_attributes['assignedAccountables']));

        $contractData->products = array(
            array(
                'product_id' => $productOne->getId(),
                'quantity' => 1,
                'interval' => 1,
                'billing_point' => 1,
                'json_attributes' => [
                    'assignedAccountables' => '',
                ],
            ),
        );
        $this->_backend->update($contractData);
        $contract = $this->_backend->get($contractData->getId());

        // check count of product aggregates
        $filter = new Sales_Model_ProductAggregateFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(
            array('field' => 'contract_id', 'operator' => 'equals', 'value' => $contract->getId())
        ));
        $productAggregates = Sales_Controller_ProductAggregate::getInstance()->search($filter);
        $this->assertEquals(1, count($productAggregates));
        static::assertFalse(isset($productAggregates->find('product_id', $productOne->getId())
            ->json_attributes['assignedAccountables']));

        // cleanup
        $this->_backend->delete($contract->getId());
        $prodTest->getUit()->delete(array($productOne->getId(), $productTwo->getId()));
    }

    /**
     * Creates a contact and relates it to the customer. Checks if updating the contact address also updates the Customer postal Address
     */
    public function testContactUpdatesCustomerPostal()
    {
        $adbController = Addressbook_Controller_Contact::getInstance();
        
        $contact = $adbController->create(new Addressbook_Model_Contact(array(
            'n_family' => 'test customer contact',
            'adr_one_street' => 'test Str. 1',
            'adr_one_postalcode' => '1234',
            'adr_one_locality' => 'Test City'
        )));
        
        $customer = Sales_Controller_Customer::getInstance()->create(new Sales_Model_Customer(array(
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_NAME => '-',
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        )));

        $relationData = [
            'own_model'         => Addressbook_Model_Contact::class,
            'own_id'            => $contact->getId(),
            'related_degree'    => Tinebase_Model_Relation::DEGREE_CHILD,
            'related_model'     => Sales_Model_Customer::class,
            'related_backend'   => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_id'        => $customer->getId(),
            'type'              => 'CONTACTCUSTOMER'
        ];
        Tinebase_Relations::getInstance()->addRelation(new Tinebase_Model_Relation($relationData), $contact);
        $contact = $adbController->get($contact->getId());
        
        $contact->adr_one_locality = 'Foobar';
        $contact = $adbController->update($contact);
        
        $relations = Tinebase_Relations::getInstance()->getRelations(Addressbook_Model_Contact::class,'Sql', $contact->getId());
        $customerRelation = $relations->filter('type', 'CONTACTCUSTOMER')->getFirstRecord();
        
        self::assertEquals($customer->getId(), $customerRelation->related_id);
        
        $postal = Sales_Controller_Address::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Address::class, [
            ['field' => Sales_Model_Address::FLD_CUSTOMER_ID, 'operator' => 'equals', 'value' => $customerRelation->related_id],
            ['field' => Sales_Model_Address::FLD_TYPE, 'operator' => 'equals', 'value' => 'postal'],
        ]))->getFirstRecord();
        
        self::assertEquals($contact->adr_one_locality, $postal->locality);
    }

    public function testCustomerBillingAddressSearch()
    {
        $division1 = Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId();
        $division2 = Sales_Controller_Division::getInstance()->create($this->getDivision([
            Sales_Model_Division::FLD_TITLE => 'test',
        ]))->getId();
        Sales_Controller_Customer::getInstance()->create(new Sales_Model_Customer(array(
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_NAME => '-',
                Sales_Model_Debitor::FLD_DIVISION_ID => $division1,
                Sales_Model_Debitor::FLD_BILLING => [[
                    Sales_Model_Address::FLD_LOCALITY => 'loco',
                ]],
            ], [
                Sales_Model_Debitor::FLD_NAME => '--',
                Sales_Model_Debitor::FLD_DIVISION_ID => $division2,
                Sales_Model_Debitor::FLD_BILLING => [[
                    Sales_Model_Address::FLD_LOCALITY => 'lupo',
                ]],
            ]],
        )));

        $deliveries = Sales_Controller_Address::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Address::class, [
            ['field' => Sales_Model_Address::FLD_TYPE, 'operator' => 'not', 'value' => 'postal'],
            ['field' => Sales_Model_Address::FLD_DEBITOR_ID, 'operator' => 'definedBy', 'value' => [
                ['field' => Sales_Model_Debitor::FLD_NAME, 'operator' => 'equals', 'value' => '-'],
            ]],
        ]));

        $this->assertSame(1, $deliveries->count());
        self::assertEquals('loco', $deliveries->getFirstRecord()->locality);
    }

    public function testCustomerDebitorWithXROverwrite()
    {
        $division = Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId();

        $customer = Sales_Controller_Customer::getInstance()->create(new Sales_Model_Customer([
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_NAME => '-',
                Sales_Model_Debitor::FLD_DIVISION_ID => $division,
                Sales_Model_Debitor::FLD_EINVOICE_TYPE => Sales_Model_Einvoice_XRechnung::class,
                Sales_Model_Debitor::FLD_EINVOICE_CONFIG => new Sales_Model_Einvoice_XRechnung([
                    Sales_Model_Einvoice_XRechnung::FLD_OVERWRITES => new Tinebase_Record_RecordSet(Sales_Model_Einvoice_XRechnungOverwrite::class,[
                        [
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_VALUE => 'test-value-1',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_DESCRIPTION => 'Overwrite for BT-1',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_ACTION => Sales_Model_Einvoice_XRechnungOverwrite::ACTION_STATIC,
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT => $bt1 = Sales_Controller_EDocument_XRechnungElement::getInstance()->search(
                                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_EDocument_XRechnungElement::class, [
                                    [TMFA::FIELD => Sales_Model_EDocument_XRechnungElement::FLD_BT_NUMBER, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => 'BT-1'],
                                ])
                            )->getFirstRecord()->getId(),
                        ],
                        [
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_VALUE => 'test-value-2',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_DESCRIPTION => 'Overwrite for BT-2',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_ACTION => Sales_Model_Einvoice_XRechnungOverwrite::ACTION_STATIC,
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT => $bt2 = Sales_Controller_EDocument_XRechnungElement::getInstance()->search(
                                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_EDocument_XRechnungElement::class, [
                                    [TMFA::FIELD => Sales_Model_EDocument_XRechnungElement::FLD_BT_NUMBER, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => 'BT-2'],
                                ])
                            )->getFirstRecord()->getId(),
                        ],
                    ]),
                ]),
            ]],
        ]));
        
        $createdDebitor = $customer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord();
        $createdEinvoiceConfig = $createdDebitor->{Sales_Model_Debitor::FLD_EINVOICE_CONFIG};
        $this->assertInstanceOf(Sales_Model_Einvoice_XRechnung::class, $createdEinvoiceConfig);
        $createdOverwrites = $createdEinvoiceConfig->{Sales_Model_Einvoice_XRechnung::FLD_OVERWRITES};
        $this->assertCount(2, $createdOverwrites);
        foreach ($createdOverwrites as $overwrite) {
            $this->assertInstanceOf(Sales_Model_Einvoice_XRechnungOverwrite::class, $overwrite);
            $this->assertInstanceOf(Sales_Model_EDocument_XRechnungElement::class, $overwrite->{Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT});
            $this->assertTrue($bt1 === $overwrite->{Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT}->getId() || $bt2 === $overwrite->{Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT}->getId());
        }
    }

    public function testCustomerDebitorWithInvalidXROverwriteActionFails()
    {
        $this->expectException(Tinebase_Exception_Record_Validation::class);

        $division = Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId();

        Sales_Controller_Customer::getInstance()->create(new Sales_Model_Customer([
            'name' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_NAME => '-',
                Sales_Model_Debitor::FLD_DIVISION_ID => $division,
                Sales_Model_Debitor::FLD_EINVOICE_TYPE => Sales_Model_Einvoice_XRechnung::class,
                Sales_Model_Debitor::FLD_EINVOICE_CONFIG => new Sales_Model_Einvoice_XRechnung([
                    Sales_Model_Einvoice_XRechnung::FLD_OVERWRITES => new Tinebase_Record_RecordSet(Sales_Model_Einvoice_XRechnungOverwrite::class,[
                        [
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_VALUE => 'test-value-1',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_DESCRIPTION => 'Overwrite for BT-1',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_ACTION => 'invalid_action',
                            Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT => Sales_Controller_EDocument_XRechnungElement::getInstance()->search(
                                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_EDocument_XRechnungElement::class, [
                                    [TMFA::FIELD => Sales_Model_EDocument_XRechnungElement::FLD_BT_NUMBER, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => 'BT-1'],
                                ])
                            )->getFirstRecord()->getId(),
                        ],
                    ]),
                ]),
            ]],
        ]));
    }
}
