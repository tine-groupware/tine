<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2014-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * 
 */

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Test class for Sales Invoice Controller
 */
class Sales_InvoiceControllerTests extends Sales_InvoiceTestCase
{
    use GetProtectedMethodTrait;

    protected $_testUser = NULL;

    protected $sharedTimesheet = null;

    protected bool $_fixturesCommitted = false;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        if (! Sales_Config::getInstance()->featureEnabled(Sales_Config::FEATURE_INVOICES_MODULE)) {
            $this->markTestSkipped('0011670: fix Sales_Invoices Tests with postgresql backend');
        }

        parent::setUp();
    }

    /**
     * (non-PHPdoc)
     * @see TestCase::tearDown()
     */
    protected function tearDown(): void
{
        // switch back to admin user
        if ($this->_testUser) {
            Tinebase_Core::set(Tinebase_Core::USER, $this->_testUser);
        }

        if ($this->_fixturesCommitted) {
            $this->_removeCommittedFixtures();
        }

        parent::tearDown();
        
    }
    
    protected function _createFailingContracts()
    {
        // add contract not to bill
        $this->_contractRecords->addRecord($this->_contractController->create(new Sales_Model_Contract(array(
            'number'       => 5,
            'title'        => Tinebase_Record_Abstract::generateUID(),
            'description'  => '5 unittest no auto',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_address_id' => $this->_addressRecords->filter('customer_id', $this->_customerRecords->filter('name', 'Customer3')->getFirstRecord()->getId())->filter('type', 'billing')->getFirstRecord()->getId(),
            'start_date' => $this->_referenceDate,
            'end_date' => NULL,
        ))));
        
        // add contract without customer
        $contract = new Sales_Model_Contract(array(
            'number'       => 6,
            'title'        => Tinebase_Record_Abstract::generateUID(),
            'description'  => '6 unittest auto not possible',
            'container_id' => $this->_sharedContractsContainerId,
            'start_date' => $this->_referenceDate,
            'end_date' => NULL,
            'billing_address_id' => $this->_addressRecords->filter('customer_id', $this->_customerRecords->filter('name', 'Customer3')->getFirstRecord()->getId())->filter('type', 'billing')->getFirstRecord()->getId(),
            'eval_dim_cost_center' => $this->_costcenterRecords->getFirstRecord()->getId(),
        ));
        
        $this->_contractRecords->addRecord($this->_contractController->create($contract));
        
        // add contract without address
        $contract = new Sales_Model_Contract(array(
            'number'       => 7,
            'title'        => Tinebase_Record_Abstract::generateUID(),
            'description'  => '7 unittest auto not possible',
            'container_id' => $this->_sharedContractsContainerId,
            'start_date' => $this->_referenceDate,
            'end_date' => NULL,
        ));
        
        $this->_contractRecords->addRecord($this->_contractController->create($contract));
    }

    public function testAutoBillUnbillableTS(): void
    {
        $this->_createCostCenters();
        $this->_createProducts([[
            'name' => 'Unbillable Hours',
            'description' => 'timesheets',
            'price' => '0',
            'accountable' => Timetracker_Model_TimeaccountNotBillable::class,
        ]]);
        $products = $this->_productRecords;
        $this->_createProducts();
        $this->_productRecords->mergeById($products);
        $this->_createCustomers();
        $this->_timesheetController = Timetracker_Controller_Timesheet::getInstance();
        $this->_createTimeaccounts();
        $this->_timesheetRecords = new Tinebase_Record_RecordSet('Timetracker_Model_Timesheet');
        $tsDate = clone $this->_referenceDate;
        $tsDate->subMonth(1)->addDay(5);
        // this is a ts on 20xx-01-06
        $this->_timesheetRecords->addRecord($this->_timesheetController->create(new Timetracker_Model_Timesheet(array(
            'account_id' => Tinebase_Core::getUser()->getId(),
            'timeaccount_id' => $this->_timeaccountRecords->getByIndex(2)->getId(),
            'start_date' => $tsDate,
            'duration' => 105,
            'description' => 'ts from ' . (string) $tsDate,
        ))));
        $this->_timesheetRecords->addRecord($this->_timesheetController->create(new Timetracker_Model_Timesheet(array(
            'account_id' => Tinebase_Core::getUser()->getId(),
            'timeaccount_id' => $this->_timeaccountRecords->getByIndex(2)->getId(),
            'start_date' => $tsDate,
            'duration' => 180,
            'description' => 'ts from ' . (string) $tsDate,
            'is_billable' => false,
        ))));

        $startDate = $this->_referenceDate->getClone()->subMonth(1);
        $endDate   = $startDate->getClone()->addMonth(7);
        $hoursId = $this->_productRecords->find(function($val) {
            return null !== $val->name->find('text', 'Hours');
        }, null)->getId();
        $hoursUnbillableId = $this->_productRecords->find(function($val) {
            return null !== $val->name->find('text', 'Unbillable Hours');
        }, null)->getId();

        $this->_createContracts([[],[],[
            'number'       => 1,
            'title'        => Tinebase_Record_Abstract::generateUID(),
            'description'  => '1 unittest begin',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_address_id' => $this->_addressRecords->filter(
                Sales_Model_Address::FLD_DEBITOR_ID, $this->_customerRecords->filter(
                'name', 'Customer3')->getFirstRecord()->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                'type', 'billing')->getFirstRecord()->getId(),

            'start_date' => clone $startDate,
            'end_date' => $endDate,
            'products' => [
                ['start_date' => $startDate, 'end_date' => $endDate, 'quantity' => 1, 'interval' => 1, 'billing_point' => 'begin', 'product_id' => $hoursId],
                ['start_date' => $startDate, 'end_date' => $endDate, 'quantity' => 1, 'interval' => 1, 'billing_point' => 'begin', 'product_id' => $hoursUnbillableId],
            ],
        ]]);

        $this->_invoiceController->createAutoInvoices($this->_referenceDate);

        $allInvoices = Sales_Controller_Document_Invoice::getInstance()->getAll(Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START, 'DESC');
        $this->assertSame(1, $allInvoices->count());
        $positions = Sales_Controller_InvoicePosition::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_InvoicePosition::class, [
            ['field' => 'document_id', 'operator' => 'equals', 'value' => $allInvoices->getFirstRecord()->getId()],
        ]));
        $this->assertSame(2, $positions->count());
        $this->assertNotNull($positions->find('quantity', 1.75));
        $this->assertNotNull($positions->find('quantity', 3.0));
    }

    /**
     * the position a product of the contract points to (invoice_position_number) gets the hours of the timesheets of
     * the invoice: in the unit of the position (minutes), minus the quota of the product. It gets the tag 'auto filled',
     * its other tags stay.
     */
    public function testProductAggregateFillsInvoicePosition(): void
    {
        $invoiceId = $this->_createProductAggregateInvoiceFixtures();
        $this->_assertInvoicePositions($invoiceId, ['1' => [1.0, []], '2' => [150.0, ['auto fill test', 'auto filled']]]);

        // position 2 gets the service period of its billables (the month of the timesheets) - here the one of the
        // invoice, its only billables. Position 1 isn't filled and has none.
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoiceId);
        Tinebase_Record_Expander::expandRecord($invoice);
        $period = fn($record) => [
            $record->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START}?->format('Y-m-d'),
            $record->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END}?->format('Y-m-d'),
        ];
        $positions = $invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS};
        $this->assertNotNull($invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START});
        $this->assertSame($period($invoice),
            $period($positions->find(Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER, '2')));
        $this->assertSame([null, null],
            $period($positions->find(Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER, '1')));
    }

    /**
     * an invoice of the contract written by hand between two runs of the auto invoicing: the next auto invoice takes
     * its positions from the previous auto invoice, not from the invoice written by hand
     */
    public function testInvoiceWrittenByHandIsNoPreviousInvoice(): void
    {
        $invoiceId = $this->_createProductAggregateInvoiceFixtures(withInvoiceWrittenByHand: true);
        $this->_assertInvoicePositions($invoiceId,
            ['1' => [1.0, []], '2' => [150.0, ['auto fill test', 'auto filled']]]);
    }

    /**
     * the billables of an unbooked auto invoice changed: the check for updates fills the position again
     *
     * NOTE: needs the invoice positions of document invoices (document_id), like the other checkForUpdate() tests
     */
    public function testProductAggregateFillsInvoicePositionOnUpdate(): void
    {
        $invoiceId = $this->_createProductAggregateInvoiceFixtures();
        $this->_commitFixtures();
        try {
            $tsDate = $this->_referenceDate->getClone()->addDay(6);
            $this->_timesheetController->create(new Timetracker_Model_Timesheet([
                'account_id' => Tinebase_Core::getUser()->getId(),
                'timeaccount_id' => $this->_timeaccountRecords->getByIndex(2)->getId(),
                'start_date' => $tsDate,
                'duration' => 15,
                'description' => 'ts from ' . $tsDate,
            ]));
            $this->assertSame([$invoiceId], $this->_invoiceController->checkForUpdate($invoiceId));
            // 195 minutes - 30 minutes quota, the tags of the position stay
            $this->_assertInvoicePositions($invoiceId,
                ['1' => [1.0, []], '2' => [165.0, ['auto fill test', 'auto filled']]]);
        } finally {
            Tinebase_Tags::getInstance()->deleteTags([$this->_positionTag->getId()], true);
        }
    }

    protected ?Tinebase_Model_Tag $_positionTag = null;
    protected ?string $_firstInvoiceId = null;

    /**
     * positions of the newest invoice get new numbers: the product of the contract follows its position, also if the
     * numbers are swapped - renumbering an older invoice doesn't change the product
     */
    public function testInvoicePositionNumberChangeUpdatesContractProduct(): void
    {
        $invoiceId = $this->_createProductAggregateInvoiceFixtures();
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $swapNumbers = function (string $id) use ($invoiceController) {
            $invoice = $invoiceController->get($id);
            Tinebase_Record_Expander::expandRecord($invoice);
            foreach ($invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS} as $position) {
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER} =
                    '1' === $position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER} ? '2' : '1';
            }
            $invoiceController->update($invoice);
        };
        $positionNumber = fn() => Sales_Controller_ProductAggregate::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_ProductAggregate::class, [
                ['field' => 'contract_id', 'operator' => 'equals', 'value' => $this->_contractRecords->getFirstRecord()->getId()],
            ]))->getFirstRecord()->{Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER};

        // older invoice: the next auto invoice doesn't take its positions from it
        $swapNumbers($this->_firstInvoiceId);
        $this->assertSame('2', $positionNumber());

        // newest invoice: 'Support' is position 1 now
        $swapNumbers($invoiceId);
        $this->assertSame('1', $positionNumber());
        $invoice = $invoiceController->get($invoiceId);
        Tinebase_Record_Expander::expandRecord($invoice);
        $support = $invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS}
            ->find(Sales_Model_DocumentPosition_Invoice::FLD_TITLE, 'Support');
        $this->assertSame('1', $support->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER});
    }

    /**
     * a contract with the product 'Hours' pointing to position 2 (quota 30), its first auto invoice gets positions
     * 1 (piece) and 2 (minutes, with a shared tag), then a timesheet of 180 minutes and the second auto invoice
     *
     * @param bool $withInvoiceWrittenByHand an invoice of the contract written by hand between the two auto invoices
     * @return string id of the second invoice
     */
    protected function _createProductAggregateInvoiceFixtures(bool $withInvoiceWrittenByHand = false): string
    {
        $this->_createCostCenters();
        $this->_createProducts();
        $this->_createCustomers();
        $this->_timesheetController = Timetracker_Controller_Timesheet::getInstance();
        $this->_createTimeaccounts();
        $timeaccountId = $this->_timeaccountRecords->getByIndex(2)->getId();
        $tsDate = $this->_referenceDate->getClone()->subMonth(1)->addDay(5);
        $this->_timesheetController->create(new Timetracker_Model_Timesheet([
            'account_id' => Tinebase_Core::getUser()->getId(),
            'timeaccount_id' => $timeaccountId,
            'start_date' => $tsDate,
            'duration' => 105,
            'description' => 'ts from ' . $tsDate,
        ]));

        $startDate = $this->_referenceDate->getClone()->subMonth(1);
        $hoursId = $this->_productRecords->find(fn($product) => null !== $product->name->find('text', 'Hours'), null)
            ->getId();
        $this->_createContracts([[], [], [
            'number'       => 1,
            'title'        => Tinebase_Record_Abstract::generateUID(),
            'description'  => 'unittest invoice position number',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_address_id' => $this->_addressRecords->filter(
                Sales_Model_Address::FLD_DEBITOR_ID, $this->_customerRecords->filter('name', 'Customer3')
                    ->getFirstRecord()->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())
                ->filter('type', 'billing')->getFirstRecord()->getId(),
            'start_date' => clone $startDate,
            'end_date' => null,
            'products' => [[
                'start_date' => $startDate, 'end_date' => null, 'quantity' => 1, 'interval' => 1,
                'billing_point' => 'begin', 'product_id' => $hoursId,
                Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER => '2',
                Sales_Model_ProductAggregate::FLD_QUOTA => 30,
            ]],
        ]]);

        // the first invoice has no previous invoice to take the positions from
        $result = $this->_invoiceController->createAutoInvoices($this->_referenceDate);
        $this->assertSame(1, $result['created_count'], print_r($result, true));
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $this->_firstInvoiceId = $result['created'][0];
        $invoice = $invoiceController->get($this->_firstInvoiceId);
        $units = Sales_Controller_EDocument_UnitOfMeasure::getInstance();
        $minute = $units->getAll()->find(Sales_Model_EDocument_UnitOfMeasure::FLD_CODE, 'MIN');
        $piece = $units->getAll()->find(Sales_Model_EDocument_UnitOfMeasure::FLD_CODE, 'H87');
        $this->_positionTag = $this->_createSharedTag(['name' => 'auto fill test']);
        $support = $this->_getInvoicePosition('2', 'Support', 99, $minute->getId());
        $support->tags = new Tinebase_Record_RecordSet(Tinebase_Model_Tag::class, [$this->_positionTag]);
        $invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS} = new Tinebase_Record_RecordSet(
            Sales_Model_DocumentPosition_Invoice::class, [
                $this->_getInvoicePosition('1', 'Flat rate', 1, $piece->getId()),
                $support,
            ]);
        $invoiceController->update($invoice);

        if ($withInvoiceWrittenByHand) {
            // between the two runs: an invoice of the contract written by hand (a copy of the first one) with another
            // position - the latest invoice of the contract
            $byHand = $invoiceController->copy($this->_firstInvoiceId, persist: false);
            $byHand->{Sales_Model_Document_Invoice::FLD_DOCUMENT_DATE} = $this->_referenceDate->getClone()->addDay(10);
            $byHand->{Sales_Model_Document_Invoice::FLD_POSITIONS} = new Tinebase_Record_RecordSet(
                Sales_Model_DocumentPosition_Invoice::class, [
                    $this->_getInvoicePosition('1', 'One-off', 3, $piece->getId()),
                ]);
            $invoiceController->create($byHand);
        }

        // 180 minutes - 30 minutes quota
        $tsDate = $this->_referenceDate->getClone()->addDay(5);
        $this->_timesheetController->create(new Timetracker_Model_Timesheet([
            'account_id' => Tinebase_Core::getUser()->getId(),
            'timeaccount_id' => $timeaccountId,
            'start_date' => $tsDate,
            'duration' => 180,
            'description' => 'ts from ' . $tsDate,
        ]));
        $result = $this->_invoiceController->createAutoInvoices($this->_referenceDate->getClone()->addMonth(1));
        $this->assertSame(1, $result['created_count'], print_r($result, true));
        return $result['created'][0];
    }

    protected function _getInvoicePosition(string $posNumber, string $title, float $quantity, string $unitId): Sales_Model_DocumentPosition_Invoice
    {
        return new Sales_Model_DocumentPosition_Invoice([
            Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER => $posNumber,
            Sales_Model_DocumentPosition_Invoice::FLD_TITLE => $title,
            Sales_Model_DocumentPosition_Invoice::FLD_TYPE => Sales_Model_DocumentPosition_Invoice::POS_TYPE_PRODUCT,
            Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY => $quantity,
            Sales_Model_DocumentPosition_Invoice::FLD_UNIT => $unitId,
            Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE => 2,
            Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
            Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE => 19,
        ], true);
    }

    /**
     * @param array $expected pos number => [quantity, sorted tag names]
     */
    protected function _assertInvoicePositions(string $invoiceId, array $expected): void
    {
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoiceId);
        Tinebase_Record_Expander::expandRecord($invoice);
        $positions = $invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS};
        Tinebase_Tags::getInstance()->getMultipleTagsOfRecords($positions);
        $actual = [];
        $prices = [];
        foreach ($positions as $position) {
            $posNumber = $position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER};
            $tagNames = $position->tags->name;
            sort($tagNames);
            $actual[$posNumber] = [(float) $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY}, $tagNames];
            $prices[$posNumber] = (float) $position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_PRICE};
        }
        ksort($actual);
        $this->assertSame($expected, $actual);
        // the price follows the quantity
        foreach ($expected as $posNumber => [$quantity]) {
            $this->assertEqualsWithDelta($quantity * 2, $prices[$posNumber], 0.001);
        }
    }

    /**
     * units (also those of other apps), quota, not below 0, several product aggregates for one position, units that
     * can't be converted - and the service period of the billables
     */
    public function testFillPositionsOfProductAggregates(): void
    {
        $units = Sales_Controller_EDocument_UnitOfMeasure::getInstance()->getAll();
        $unitId = fn($code) => $units->find(Sales_Model_EDocument_UnitOfMeasure::FLD_CODE, $code)->getId();
        $positions = new Tinebase_Record_RecordSet(Sales_Model_DocumentPosition_Invoice::class, [
            $this->_getInvoicePosition('1', 'hours', 9, $unitId('HUR')),
            $this->_getInvoicePosition('2', 'quota exceeds hours', 9, $unitId('HUR')),
            $this->_getInvoicePosition('3', 'two products in minutes', 9, $unitId('MIN')),
            $this->_getInvoicePosition('4', 'days', 9, $unitId('DAY')),
            $this->_getInvoicePosition('5', 'pieces', 9, $unitId('C62')),
            $this->_getInvoicePosition('6', 'nothing billed', 9, $unitId('HUR')),
            $this->_getInvoicePosition('7', 'not pointed to', 9, $unitId('HUR')),
            $this->_getInvoicePosition('8', 'data volume in GB', 9, $unitId('E34')),
            $this->_getInvoicePosition('9', 'data volume in GiB', 9, $unitId('E62')),
            $this->_getInvoicePosition('10', 'certificates and domains', 9, $unitId('C62')),
            $this->_getInvoicePosition('11', 'vCPU hours', 9, $unitId('HUR')),
            $this->_getInvoicePosition('12', 'memory MB hours', 9, $unitId('HUR')),
            $this->_getInvoicePosition('13', 'storage in GB', 9, $unitId('E34')),
        ]);
        // positions without billables in this invoice keep their service period
        foreach (['6', '7'] as $posNumber) {
            $position = $positions->find(Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER, $posNumber);
            $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START} =
                new Tinebase_DateTime('2025-12-01 00:00:00');
            $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END} =
                new Tinebase_DateTime('2025-12-31 00:00:00');
        }
        $productAggregates = new Tinebase_Record_RecordSet(Sales_Model_ProductAggregate::class);
        $billableAccountables = [];
        // $month: the interval of the billables (see _findInvoicePositionsAndInvoiceInterval())
        $addProductAggregate = function (string $posNumber, ?float $quota, array $invoicePositions,
                string $month = '2026-01') use ($productAggregates, &$billableAccountables) {
            $productAggregate = new Sales_Model_ProductAggregate([
                'id' => Tinebase_Record_Abstract::generateUID(),
                Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER => $posNumber,
                Sales_Model_ProductAggregate::FLD_QUOTA => $quota,
            ], true);
            $productAggregates->addRecord($productAggregate);
            $start = new Tinebase_DateTime($month . '-01 00:00:00');
            $billableAccountables[] = [
                'pa' => $productAggregate,
                'partOfInvoice' => !empty($invoicePositions),
                'invoicePositions' => new Tinebase_Record_RecordSet(Sales_Model_InvoicePosition::class, array_map(
                    fn($ip) => ['quantity' => $ip[0], 'unit' => $ip[1], 'model' => $ip[2] ?? null], $invoicePositions)),
                'interval' => [$start, $start->getClone()->addMonth(1)->subSecond(1)],
            ];
        };
        $addProductAggregate('1', 0.5, [[1.75, 'hour'], [2.0, 'hour']]);
        $addProductAggregate('2', 5, [[1.75, 'hour']]);
        // two product aggregates of different months: from the start of the first to the end of the second
        $addProductAggregate('3', 30, [[1.5, 'hour']], '2026-02');
        $addProductAggregate('3', null, [[0.25, 'hour']]);
        $addProductAggregate('4', null, [[8, 'hour']]);
        $addProductAggregate('5', 1, [[3, 'Piece']]);
        $addProductAggregate('6', null, []);
        $addProductAggregate('99', null, [[1, 'hour']]);
        // units of other apps: data volume in bytes, pieces, Proxmox vCPU hours (MB hours can't be converted)
        $addProductAggregate('8', null, [[3e9, 'Data Volume']]);
        $addProductAggregate('9', 1, [[2 ** 31, 'Data Volume'], [2 ** 30, 'Data Volume']]);
        $addProductAggregate('10', null, [[2, 'SSL Certificate'], [1, 'Domain Name Registration']]);
        $addProductAggregate('11', null, [[5, 'Exceeding CPU time in vCPU hour']]);
        $addProductAggregate('12', null, [[100, 'Total Memory time in MB hour']]);
        // the data volume of storage paths is in MB
        $addProductAggregate('13', null, [[1500, 'Data Volume', 'WebAccounting_Model_StoragePath']]);
        $checkTag = new Tinebase_Model_Tag(['id' => Tinebase_Record_Abstract::generateUID(), 'name' => 'check']);

        $this->getProtectedMethod(Sales_Controller_Invoice::class, '_fillPositionsOfProductAggregates')
            ->invoke($this->_invoiceController, $positions, $productAggregates, $billableAccountables, $checkTag);

        $quantities = [];
        foreach ($positions as $position) {
            $quantities[$position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER}] =
                (float) $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY};
        }
        $this->assertSame([
            '1' => 3.25,
            '2' => 0.0,
            '3' => 75.0,
            '4' => 9.0, // hours can't be converted to days: kept
            '5' => 2.0,
            '6' => 0.0,
            '7' => 9.0,
            '8' => 3.0,
            '9' => 2.0,
            '10' => 3.0,
            '11' => 5.0,
            '12' => 9.0, // MB hours can't be converted: kept
            '13' => 1.5,
        ], $quantities);
        // filled (also with 0): 'auto filled', not convertible: the check tag
        $tags = [];
        foreach ($positions as $position) {
            $tags[$position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER}] =
                $position->tags instanceof Tinebase_Record_RecordSet ? $position->tags->name : [];
        }
        $this->assertSame([
            '1' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '2' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '3' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '4' => ['check'],
            '5' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '6' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '7' => [],
            '8' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '9' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '10' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '11' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
            '12' => ['check'],
            '13' => [Sales_Controller_Invoice::AUTO_FILLED_TAG],
        ], $tags);
        $autoFilledTag = Tinebase_Tags::getInstance()->getTagByName(Sales_Controller_Invoice::AUTO_FILLED_TAG);
        $this->assertSame(Tinebase_Model_Tag::TYPE_SHARED, $autoFilledTag->type);

        // the service period of the billables, also for units that can't be converted
        $periods = [];
        foreach ($positions as $position) {
            $start = $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START};
            $end = $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END};
            $periods[$position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER}] =
                $start ? $start->format('Y-m-d') . ' - ' . $end->format('Y-m-d') : null;
        }
        $january = '2026-01-01 - 2026-01-31';
        $this->assertSame([
            '1' => $january,
            '2' => $january,
            '3' => '2026-01-01 - 2026-02-28',
            '4' => $january,
            '5' => $january,
            '6' => '2025-12-01 - 2025-12-31', // nothing billed: kept
            '7' => '2025-12-01 - 2025-12-31', // not pointed to: kept
            '8' => $january,
            '9' => $january,
            '10' => $january,
            '11' => $january,
            '12' => $january,
            '13' => $january,
        ], $periods);
    }

    public function testXRechnungAttachment()
    {
        $this->_createFullFixtures();

        $this->_invoiceController->createAutoInvoices($this->_referenceDate);

        $allInvoices = Sales_Controller_Document_Invoice::getInstance()->getAll(Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START, 'DESC');

        /** @var Sales_Model_Invoice $invoice */
        $invoice = $allInvoices->getFirstRecord();
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoice->getId());
        $invoice->{Sales_Model_Document_Invoice::FLD_INVOICE_STATUS} = Sales_Model_Document_Invoice::STATUS_BOOKED;

        $oldSvc = Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL};
        Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL} = 'http://unittest:3000/';

        Sales_EDocument_Service_Validate::$zendHttpClientAdapter = new Zend_Http_Client_Adapter_Test();
        Sales_EDocument_Service_Validate::$zendHttpClientAdapter->setResponse(new Zend_Http_Response(200, [],
            '<?xml version="1.0" encoding="UTF-8"?><rep:report xmlns:html="http://www.w3.org/1999/xhtml" xmlns:in="http://www.xoev.de/de/validator/framework/1/createreportinput" xmlns:rep="http://www.xoev.de/de/validator/varl/1" xmlns:s="http://www.xoev.de/de/validator/framework/1/scenarios" xmlns:svrl="http://purl.oclc.org/dsdl/svrl" xmlns:xd="http://www.oxygenxml.com/ns/doc/xsl" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" varlVersion="1.0.0" valid="false"><rep:engine><rep:name>KoSIT Validator 1.5.0</rep:name></rep:engine><rep:timestamp>2025-01-15T15:25:46.039Z</rep:timestamp><rep:documentIdentification><rep:documentHash><rep:hashAlgorithm>SHA-256</rep:hashAlgorithm><rep:hashValue>AJkMRyTwjQiADJefuHOyDzGFaB4xHiDVhPBeFdE6NFQ=</rep:hashValue></rep:documentHash><rep:documentReference>StreamSource</rep:documentReference></rep:documentIdentification><rep:scenarioMatched><s:scenario><s:name>EN16931 XRechnung (UBL Invoice)</s:name><s:description><s:p>Validates UBL Invoice in version 2.1</s:p><s:p>Uses UBL Invoice 2.1 XML Schema,                 Schematron rules from EN16931:2017, and XRechnung                 3.0.2 </s:p><s:p>Download of UBL XML Schema on 2024-11-19 from                 http://docs.oasis-open.org/ubl/os-UBL-2.1/UBL-2.1.zip</s:p><s:p>Download of UBL Schematron rules on 2024-11-19 from                 https://github.com/ConnectingEurope/eInvoicing-EN16931/releases/download/validation-1.3.12/en16931-ubl-1.3.12.zip</s:p><s:p>Download of XRechnung Schematron rules on 2024-11-19 from                 https://github.com/itplr-kosit/xrechnung-schematron/releases/download/release-2.2.0/xrechnung-3.0.2-schematron-2.2.0.zip</s:p></s:description><s:namespace prefix="cbc">urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2</s:namespace><s:namespace prefix="invoice">urn:oasis:names:specification:ubl:schema:xsd:Invoice-2</s:namespace><s:namespace prefix="rep">http://www.xoev.de/de/validator/varl/1</s:namespace><s:match>exists(/invoice:Invoice/cbc:CustomizationID[])</s:match><s:validateWithXmlSchema><s:resource><s:name>XML Schema for UBL 2.1 Invoice</s:name><s:location>resources/ubl/2.1/xsd/maindoc/UBL-Invoice-2.1.xsd</s:location></s:resource></s:validateWithXmlSchema><s:validateWithSchematron><s:resource><s:name>Schematron rules for EN16931 (UBL)</s:name><s:location>resources/ubl/2.1/xsl/EN16931-UBL-validation.xsl</s:location></s:resource></s:validateWithSchematron><s:validateWithSchematron><s:resource><s:name>Schematron rules for Invoice - CIUS XRechnung (UBL)</s:name><s:location>resources/xrechnung/3.0.2/xsl/XRechnung-UBL-validation.xsl</s:location></s:resource></s:validateWithSchematron><s:createReport><s:resource><s:name>Validation report for XRechnung</s:name><s:location>resources/xrechnung-report.xsl</s:location></s:resource><s:customLevel level="warning">BR-CL-23</s:customLevel><s:customLevel level="warning">BR-CL-21</s:customLevel></s:createReport><s:acceptMatch>/rep:report/rep:assessment[1]/rep:accept[1]</s:acceptMatch></s:scenario><rep:documentData xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2" xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100" xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100" xmlns:ubl="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100"><seller>Mit Namen bef?llen</seller><id>R-00001</id><issueDate>2024-01-01</issueDate></rep:documentData><rep:validationStepResult id="val-xsd" valid="true"><s:resource><s:name>XML Schema for UBL 2.1 Invoice</s:name><s:location>resources/ubl/2.1/xsd/maindoc/UBL-Invoice-2.1.xsd</s:location></s:resource></rep:validationStepResult><rep:validationStepResult id="val-sch.1" valid="true"><s:resource><s:name>Schematron rules for EN16931 (UBL)</s:name><s:location>resources/ubl/2.1/xsl/EN16931-UBL-validation.xsl</s:location></s:resource></rep:validationStepResult><rep:validationStepResult id="val-sch.2" valid="true"><s:resource><s:name>Schematron rules for Invoice - CIUS XRechnung (UBL)</s:name><s:location>resources/xrechnung/3.0.2/xsl/XRechnung-UBL-validation.xsl</s:location></s:resource><rep:message id="val-sch.2.1" level="error" xpathLocation="/Invoice/cac:AccountingCustomerParty[1]/cac:Party[1]" code="PEPPOL-EN16931-R010">Buyer electronic address MUST be provided</rep:message></rep:validationStepResult><rep:validationStepResult id="val-xml" valid="true"/></rep:scenarioMatched><rep:assessment><rep:reject><rep:explanation><html xmlns="http://www.w3.org/1999/xhtml" data-report-type="report"></html></rep:explanation></rep:reject></rep:assessment></rep:report>'));

        try {
            $invoice = Sales_Controller_Document_Invoice::getInstance()->update($invoice);
            $invoice = Sales_Controller_Document_Invoice::getInstance()->createEDocument($invoice->getId());
        } finally {
            Sales_EDocument_Service_Validate::$zendHttpClientAdapter = null;
            Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::EDOCUMENT_SVC_BASE_URL} = $oldSvc;
        }

        $this->assertSame(1, $invoice->attachments->count());
    }

    public function testTimeAccountBudget()
    {
        $this->_createFullFixtures();

        $ta1 = $this->_timeaccountController->create(new Timetracker_Model_Timeaccount(array(
            'title'         => 'TA-for-budget1',
            'description'   => 'blabla',
            'is_open'       => 1,
            'status'        => Timetracker_Model_Timeaccount::STATUS_TO_BILL,
            'budget' => 100
        )));
        $ta2 = $this->_timeaccountController->create(new Timetracker_Model_Timeaccount(array(
            'title'         => 'TA-for-budget2',
            'description'   => 'blabla',
            'is_open'       => 1,
            'status'        => Timetracker_Model_Timeaccount::STATUS_NOT_YET_BILLED,
            'budget' => 100
        )));

        $contract = $this->_contractRecords->getFirstRecord();
        $contract->relations = array_merge($contract->relations->toArray(), [[
            'related_degree'         => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_model'          => 'Timetracker_Model_Timeaccount',
            'related_backend'        => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_id'             => $ta1->getId(),
            'type'                   => 'TIME_ACCOUNT'
        ],[
        'related_degree'         => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_model'          => 'Timetracker_Model_Timeaccount',
            'related_backend'        => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_id'             => $ta2->getId(),
            'type'                   => 'TIME_ACCOUNT'
        ]]);
        $this->_contractController->update($contract);

        $date = clone $this->_referenceDate;
        $date->addMonth(1);

        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertSame(2, count($result['created']));

        $allInvoices = Sales_Controller_Document_Invoice::getInstance()->getAll(Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START, 'DESC');
        $this->assertEquals(2, $allInvoices->count(), print_r($allInvoices->toArray(), true));
        $invoice = $allInvoices->filter(Sales_Model_Document_Abstract::FLD_DOCUMENT_TITLE, $contract->title . ' (' .
            $this->_referenceDate->format('Y-m-d H:i:s') . ')');
        static::assertEquals(1, $invoice->count(), 'did not find contracts invoice');
        $invoice = $invoice->getFirstRecord();

        $filterArr = [
            ['field' => Sales_Model_Document_Invoice::FLD_CUSTOMER_ID, 'operator' => 'equals', 'value' => null]
        ];
        $tmp = Sales_Controller_Document_Invoice::getInstance()->search($filter= Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, $filterArr));
        static::assertSame(0, $tmp->count());
        static::assertSame($filterArr, $filter->toArray(true));

        $ip = Sales_Controller_InvoicePosition::getInstance()->search(new Sales_Model_InvoicePositionFilter([
            ['field' => 'document_id', 'operator' => 'equals', 'value' => $invoice->getId()]
        ]));
        static::assertEquals(2, $ip->count(), 'invoice should have only two positions');
        static::assertEquals(0, $ip->filter('accountable_id', $ta2->getId())->count());
        static::assertEquals(1, $ip->filter('accountable_id', $ta1->getId())->count());
        $updatedTa1 = $this->_timeaccountController->get($ta1->getId());
        $updatedTa2 = $this->_timeaccountController->get($ta2->getId());
        static::assertEquals($ta2->seq, $updatedTa2->seq);
        static::assertNotEquals($ta1->seq, $updatedTa1->seq);

        $invoice->relations = Tinebase_Relations::getInstance()->getRelations(get_class($invoice), 'Sql', $invoice->getId());
        static::assertNotNull($customer = $invoice->relations->find('type', 'CUSTOMER'));
        static::assertSame(1, ($searchResult = Sales_Controller_Document_Invoice::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, [
            ['field' => Sales_Model_Document_Invoice::FLD_CUSTOMER_ID, 'operator' => 'notDefinedBy', 'value' => [
                ['field' => 'original_id', 'operator' => 'equals', 'value' => $customer->related_id],
            ]]
        ])))->count());
        static::assertNotSame($searchResult->getFirstRecord()->getId(), $invoice->getId());

        static::assertSame(1, ($searchResult = Sales_Controller_Document_Invoice::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, [
            ['field' => Sales_Model_Document_Invoice::FLD_CUSTOMER_ID, 'operator' => 'definedBy', 'value' => [
                ['field' => 'original_id', 'operator' => 'equals', 'value' => $customer->related_id],
            ]]
        ])))->count());
        static::assertSame($searchResult->getFirstRecord()->getId(), $invoice->getId());
    }

    public function testDeleteInvoice()
    {
        $this->_createFullFixtures();
        
        $date = clone $this->_referenceDate;
        $date->addMonth(12);
        
        $this->_invoiceController->createAutoInvoices($date);
        
        $paController = Sales_Controller_ProductAggregate::getInstance();
        $productAggregates = $paController->getAll();
        $contracts = $this->_contractController->getAll();
        $contracts->sort('id', 'DESC');
        
        $c1 = $contracts->getFirstRecord();
        
        $this->assertEquals(5, $productAggregates->count());
        
        $taController = Timetracker_Controller_Timeaccount::getInstance();
        $tsController = Timetracker_Controller_Timesheet::getInstance();
        
        $allTimesheets = $tsController->getAll();
        $allTimeaccounts = $taController->getAll();
        
        foreach($allTimesheets as $ts) {
            $this->assertTrue($ts->invoice_id != NULL);
        }
        
        foreach($allTimeaccounts as $ta) {
            if (intval($ta->budget) == 0) {
                $this->assertTrue($ta->invoice_id == NULL);
            }
        }

        $allInvoices = Sales_Controller_Document_Invoice::getInstance()->getAll(Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START, 'DESC');
        $this->assertEquals(9, $allInvoices->count(), print_r($allInvoices->toArray(), 1));
        
        foreach($allInvoices as $invoice) {
            Sales_Controller_Document_Invoice::getInstance()->delete($invoice);
        }
        
        $allTimesheets = $tsController->getAll();
        $allTimeaccounts = $taController->getAll();
        
        foreach($allTimeaccounts as $ta) {
            if (intval($ta->budget) == 0) {
                $this->assertTrue($ta->invoice_id == NULL, print_r($ta->toArray(), 1));
            }
        }
        
        foreach($allTimesheets as $ts) {
            $this->assertTrue($ts->invoice_id == NULL, print_r($ts->toArray(), 1));
        }
    }

    protected function _createInvoiceUpdateRecreationFixtures($createTimesheet = true)
    {
        $this->_createFullFixtures();

        // we dont want this contract 1 to be part of the runs below, move it out of the way
        $contract = $this->_contractRecords->getByIndex(0);
        $contract->start_date->addMonth(12);
        Sales_Controller_Contract::getInstance()->update($contract);

        $date = clone $this->_referenceDate;
        $customer4Timeaccount = $this->_timeaccountRecords->filter('title', 'TA-for-Customer4')->getFirstRecord();
        $customer4Timeaccount->status = 'to bill';
        $customer4Timeaccount->budget = NULL;

        if (null === $this->_timesheetController)
            $this->_timesheetController = Timetracker_Controller_Timesheet::getInstance();
        if (null === $this->_timeaccountController)
            $this->_timeaccountController = Timetracker_Controller_Timeaccount::getInstance();
        // don't update relations
        unset($customer4Timeaccount->relations);
        $this->_timeaccountController->update($customer4Timeaccount);

        // this is a ts on 20xx-03-18
        $this->sharedTimesheet = new Timetracker_Model_Timesheet(array(
            'account_id' => Tinebase_Core::getUser()->getId(),
            'timeaccount_id' => $customer4Timeaccount->getId(),
            'start_date' => $date->addMonth(2)->addDay(17),
            'duration' => 120,
            'description' => 'ts from ' . (string) $date,
        ));
        if (true === $createTimesheet)
            $this->_timesheetController->create($this->sharedTimesheet);

        //run autoinvoicing with 20xx-04-01
        $date = clone $this->_referenceDate;
        $date->addMonth(3);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(2, count($result['created']));

        return $result;
    }

    /**
     * a contract change keeps the invoices that would still be generated and updates them
     */
    public function testCheckForContractOrInvoiceUpdatesContractChangedKeepsInvoices()
    {
        $result = $this->_createInvoiceUpdateRecreationFixtures();
        $this->_commitFixtures();
        // invoices of 01-01 and 04-01, the timesheet of 03-18 is in the second one
        list($invoiceId0, $invoiceId1) = $result['created'];

        sleep(1);
        $contract4 = $this->_contractController->get($this->_contractRecords->getByIndex(3)->getId());
        $contract4->title = $contract4->title . ' changed';
        $this->_contractController->update($contract4);

        $this->sharedTimesheet->id = null;
        $this->_timesheetController->create($this->sharedTimesheet);

        $result = $this->_invoiceController->checkForContractOrInvoiceUpdates();

        $this->assertSame([$invoiceId1], $result, 'only the invoice with the new timesheet should be updated');
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $this->assertSame($invoiceId0, $invoiceController->get($invoiceId0)->getId());
        $this->_checkInvoiceUpdateExistingTimeaccount($invoiceId1);
    }

    /**
     * a contract change deletes the invoices that would not be generated anymore, they are not updated
     */
    public function testCheckForContractOrInvoiceUpdatesContractChangedDeletesInvoice()
    {
        // without timesheet: the invoice of 04-01 has only the quarterly product
        $result = $this->_createInvoiceUpdateRecreationFixtures(false);
        $this->_commitFixtures();
        list($invoiceId0, $invoiceId1) = $result['created'];

        sleep(1);
        // the contract ends before the 2nd quarter, the invoice of 04-01 would not be generated anymore
        $contract4 = $this->_contractController->get($this->_contractRecords->getByIndex(3)->getId());
        $contract4->end_date = $this->_referenceDate->getClone()->addMonth(3)->subDay(1);
        $this->_contractController->update($contract4);

        $result = $this->_invoiceController->checkForContractOrInvoiceUpdates();

        $this->assertNotContains($invoiceId1, $result, 'the deleted invoice should not be updated');
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $this->assertSame($invoiceId0, $invoiceController->get($invoiceId0)->getId());
        try {
            $invoiceController->get($invoiceId1);
            $this->fail('the invoice of 04-01 should be deleted');
        } catch (Tinebase_Exception_NotFound) {
        }
    }

    /**
     * checkForContractOrInvoiceUpdates() undoes its recreation check with a rollback, that would roll back the test
     * transaction as well: commit the fixtures, they are removed in tearDown()
     */
    protected function _commitFixtures(): void
    {
        $this->_testNeedsTransaction();
        $this->_fixturesCommitted = true;
    }

    protected function _removeCommittedFixtures(): void
    {
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        foreach ($this->_contractRecords ?? [] as $contract) {
            // newest first, an invoice can't be deleted while a newer one of its contract exists
            $invoiceIds = $invoiceController->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, [
                    ['field' => Sales_Model_Document_Invoice::FLD_CONTRACT_ID, 'operator' => 'equals', 'value' => $contract->getId()],
                ]),
                new Tinebase_Model_Pagination(['sort' => Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE, 'dir' => 'DESC']),
                false,
                true
            );
            foreach ($invoiceIds as $invoiceId) {
                $invoiceController->delete([$invoiceId]);
            }
        }
        // before the customers (_removeFixtures()), the contracts use their billing addresses
        if ($this->_contractRecords) {
            $this->_contractController->delete($this->_contractRecords->getArrayOfIds());
        }
        foreach ($this->_timeaccountRecords ?? [] as $timeaccount) {
            Timetracker_Controller_Timesheet::getInstance()->deleteByFilter(new Timetracker_Model_TimesheetFilter([
                ['field' => 'timeaccount_id', 'operator' => 'equals', 'value' => $timeaccount->getId()],
            ]));
            Timetracker_Controller_Timeaccount::getInstance()->delete([$timeaccount->getId()]);
        }
        if ($this->_productRecords) {
            Sales_Controller_Product::getInstance()->delete($this->_productRecords->getArrayOfIds());
        }
        // otherwise _createCostCenters() of the next tests fails (duplicate) and rolls back their test transaction
        if ($this->_costcenterRecords) {
            Tinebase_Controller_EvaluationDimensionItem::getInstance()->delete($this->_costcenterRecords->getArrayOfIds());
        }
    }

    public function testInvoiceUpdateAddTimesheet()
    {
        $result = $this->_createInvoiceUpdateRecreationFixtures();
        $this->_commitFixtures();

        sleep(1);

        $this->sharedTimesheet->id = NULL;
        $this->_timesheetController->create($this->sharedTimesheet);

        $result = $this->_invoiceController->checkForUpdate($result['created'][1]);
        $this->assertArrayHasKey(0, $result);

        sleep(1);

        $this->assertEmpty($this->_invoiceController->checkForUpdate($result[0]));
    }

    public function testCheckForContractOrInvoiceUpdatesExistingTimeaccount()
    {
        $this->_createInvoiceUpdateRecreationFixtures();
        $this->_commitFixtures();

        sleep(1);

        $this->sharedTimesheet->id = NULL;
        $this->_timesheetController->create($this->sharedTimesheet);

        $result = $this->_invoiceController->checkForContractOrInvoiceUpdates();
        $this->assertArrayHasKey(0, $result);

        sleep(1);

        $this->assertEmpty($this->_invoiceController->checkForUpdate($result[0]));
    }

    /**
     * an auto invoice is checked for updates before it is booked, the booking is refused if its positions changed
     */
    public function testCheckForUpdateBeforeBooking()
    {
        $result = $this->_createInvoiceUpdateRecreationFixtures();
        $this->_commitFixtures();
        // invoices of 01-01 and 04-01, the timesheet of 03-18 is in the second one
        $invoiceId = $result['created'][1];
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $invoice = $invoiceController->get($invoiceId);
        $invoice->{Sales_Model_Document_Invoice::FLD_INVOICE_STATUS} = Sales_Model_Document_Invoice::STATUS_BOOKED;

        // nothing changed: the booking is not refused
        // (not booked here, the committed fixtures are removed in tearDown(), booked invoices can't be deleted)
        $checkBeforeBooking = $this->getProtectedMethod(Sales_Controller_Document_Invoice::class,
            '_checkAutoInvoiceForUpdateBeforeBooking');
        $checkBeforeBooking->invoke($invoiceController, $invoice);

        $this->sharedTimesheet->id = null;
        $this->_timesheetController->create($this->sharedTimesheet);

        try {
            $invoiceController->update($invoice);
            $this->fail('the booking of the invoice with changed accountables should be refused');
        } catch (Tinebase_Exception_SystemGeneric $e) {
            $this->assertSame(Tinebase_Translation::getTranslation(Sales_Config::APP_NAME)->_(
                'The accountables of the invoice changed, its positions are not up to date anymore. The invoice can only be booked after it has been updated.'
            ), $e->getMessage());
        }

        // the check doesn't update the invoice
        $this->assertFalse($invoiceController->get($invoiceId)->isBooked());
        $this->_checkInvoiceUpdateExistingTimeaccount($invoiceId, 2);

        // updated, the booking is not refused anymore
        $this->assertSame([$invoiceId], $this->_invoiceController->checkForUpdate($invoiceId));
        $this->_checkInvoiceUpdateExistingTimeaccount($invoiceId);
        $invoice = $invoiceController->get($invoiceId);
        $invoice->{Sales_Model_Document_Invoice::FLD_INVOICE_STATUS} = Sales_Model_Document_Invoice::STATUS_BOOKED;
        $checkBeforeBooking->invoke($invoiceController, $invoice);
    }

    /**
     * Sales.updateAutoInvoice() (e.g. "update invoice" in the accounting of an auto invoice): updates the accounting of
     * the invoice, which can be booked then
     */
    public function testUpdateAutoInvoiceJson()
    {
        $result = $this->_createInvoiceUpdateRecreationFixtures();
        $this->_commitFixtures();
        // invoices of 01-01 and 04-01, the timesheet of 03-18 is in the second one
        $invoiceId = $result['created'][1];
        $json = new Sales_Frontend_Json();

        // nothing changed
        $response = $json->updateAutoInvoice($invoiceId);
        $this->assertFalse($response['updated']);
        $this->assertSame($invoiceId, $response['invoice']['id']);

        $this->sharedTimesheet->id = null;
        $this->_timesheetController->create($this->sharedTimesheet);

        $response = $json->updateAutoInvoice($invoiceId);
        $this->assertTrue($response['updated']);
        $this->_checkInvoiceUpdateExistingTimeaccount($invoiceId);
        // the invoice of the response is the updated one
        $timeaccountPositions = array_filter(
            $response['invoice']['invoice_positions'],
            fn($position) => 'Timetracker_Model_Timeaccount' === $position['model']
        );
        $quantities = array_column($timeaccountPositions, 'quantity');
        $this->assertEquals([4], $quantities);

        // up to date now: no update, the booking is not refused
        $this->assertFalse($json->updateAutoInvoice($invoiceId)['updated']);
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $invoice = $invoiceController->get($invoiceId);
        $invoice->{Sales_Model_Document_Invoice::FLD_INVOICE_STATUS} = Sales_Model_Document_Invoice::STATUS_BOOKED;
        $this->getProtectedMethod(Sales_Controller_Document_Invoice::class, '_checkAutoInvoiceForUpdateBeforeBooking')
            ->invoke($invoiceController, $invoice);
    }

    /**
     * the invoice relevant fields of a contract (and its customer) are saved in its unbooked invoices
     */
    public function testContractUpdateUpdatesUnbookedInvoices()
    {
        $result = $this->_createInvoiceUpdateRecreationFixtures();
        // invoices of 01-01 and 04-01 of contract 4
        list($bookedInvoiceId, $invoiceId) = $result['created'];
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $bookedInvoice = $invoiceController->get($bookedInvoiceId);
        $bookedInvoice->{Sales_Model_Document_Invoice::FLD_INVOICE_STATUS} = Sales_Model_Document_Invoice::STATUS_BOOKED;
        $bookedInvoice = $invoiceController->update($bookedInvoice);

        $contract = $this->_contractController->get($this->_contractRecords->getByIndex(3)->getId());
        $customerController = Sales_Controller_Customer::getInstance();
        $customer = $customerController->get($contract->relations->find('type', 'CUSTOMER')->related_id);
        $customer->credit_term = 45;
        $customerController->update($customer);

        $contract->{Sales_Model_Contract::FLD_BUYER_REFERENCE} = 'buyer reference';
        $contract->{Sales_Model_Contract::FLD_PURCHASE_ORDER_REFERENCE} = 'purchase order reference';
        $contract->{Sales_Model_Contract::FLD_PROJECT_REFERENCE} = 'project reference';
        $this->_contractController->update($contract);

        $invoice = $invoiceController->get($invoiceId);
        $this->assertSame('buyer reference', $invoice->{Sales_Model_Document_Invoice::FLD_BUYER_REFERENCE});
        $this->assertSame('purchase order reference', $invoice->{Sales_Model_Document_Invoice::FLD_PURCHASE_ORDER_REFERENCE});
        $this->assertSame('project reference', $invoice->{Sales_Model_Document_Invoice::FLD_PROJECT_REFERENCE});
        $this->assertEquals(45, $invoice->{Sales_Model_Document_Invoice::FLD_PAYMENT_TERMS});

        // booked invoices are never changed
        $this->assertSame($bookedInvoice->seq, $invoiceController->get($bookedInvoiceId)->seq);
    }

    protected function _checkInvoiceUpdateExistingTimeaccount($invoiceId, $result = 4)
    {
        $ipc = Sales_Controller_InvoicePosition::getInstance();
        $f = new Sales_Model_InvoicePositionFilter(array(
            array('field' => 'model', 'operator' => 'equals', 'value' => 'Timetracker_Model_Timeaccount'),
            array('field' => 'document_id', 'operator' => 'equals', 'value' => $invoiceId),
        ));
        $positions = $ipc->search($f);
        $this->assertEquals(1, $positions->count(), 'no invoice position found');
        $this->assertEquals($result, $positions->getFirstRecord()->quantity);
    }

    public function testCheckForContractOrInvoiceUpdatesWithUpdatedTimesheet()
    {
        $this->_createInvoiceUpdateRecreationFixtures();
        $this->_commitFixtures();

        sleep(1);

        $oldTimesheet = $this->sharedTimesheet;
        $this->sharedTimesheet->id = NULL;
        $this->sharedTimesheet = $this->_timesheetController->create($this->sharedTimesheet);

        $result = $this->_invoiceController->checkForContractOrInvoiceUpdates();
        $this->assertArrayHasKey(0, $result);

        sleep(1);

        $oldTimesheet->duration = 180;
        $this->sharedTimesheet = $this->_timesheetController->update($oldTimesheet);

        $result = $this->_invoiceController->checkForContractOrInvoiceUpdates();
        $this->assertArrayHasKey(0, $result);

        $this->_checkInvoiceUpdateExistingTimeaccount($result[0], 5);

        $oldTimesheet->accounting_time_factor = 0;
        $filter = new Timetracker_Model_TimesheetFilter(array(
            array('field' => 'id', 'operator' => 'equals', 'value' => $oldTimesheet->getId()),
        ));
        $this->_timesheetController->update($oldTimesheet);
        $this->assertEquals(0.0, $oldTimesheet->accounting_time_factor, 'accounting_time_factor should not be changed');

        $result = $this->_timesheetController->updateMultiple($filter, array('invoice_id' => null));
        $record = $result['results']->getFirstRecord();
        $this->assertEquals(0.0, $record->accounting_time_factor, 'accounting_time_factor should not be changed');
    }

    protected function _checkInvoiceUpdateWithNewTimeaccount($invoiceId)
    {
        $ipc = Sales_Controller_InvoicePosition::getInstance();
        $f = new Sales_Model_InvoicePositionFilter(array(
            array('field' => 'model', 'operator' => 'equals', 'value' => 'Timetracker_Model_Timeaccount'),
            array('field' => 'document_id', 'operator' => 'equals', 'value' => $invoiceId),
        ));
        $positions = $ipc->search($f);
        $this->assertEquals(1, $positions->count());
        $this->assertEquals(2, $positions->getFirstRecord()->quantity);
    }
    /**
     *
     */
    public function testInvoiceUpdateWithNewTimeaccount()
    {
        $result = $this->_createInvoiceUpdateRecreationFixtures(false);
        $this->_commitFixtures();

        $this->_timesheetController->create($this->sharedTimesheet);

        $result = $this->_invoiceController->checkForUpdate($result['created'][1]);
        $this->assertArrayHasKey(0, $result);

        $this->_checkInvoiceUpdateWithNewTimeaccount($result[0]);

        //check that the same update run doesnt do anything anymore
        $this->assertEmpty($this->_invoiceController->checkForUpdate($result[0]));
    }

    public function testCheckForContractOrInvoiceUpdatesWithNewTimeaccount()
    {
        $this->_createInvoiceUpdateRecreationFixtures(false);
        $this->_commitFixtures();

        $this->_timesheetController->create($this->sharedTimesheet);

        $result = $this->_invoiceController->checkForContractOrInvoiceUpdates();
        $this->assertArrayHasKey(0, $result);
        $this->_checkInvoiceUpdateWithNewTimeaccount($result[0]);

        $this->assertEmpty($this->_invoiceController->checkForContractOrInvoiceUpdates());
    }

    /**
     * @see: rt127444
     * 
     * make sure timeaccounts won't be billed if they shouldn't
     */
    public function testBudgetTimeaccountBilled()
    {
        $this->_createFullFixtures();
        
        $date = clone $this->_referenceDate;
        $i = 0;
        
        // do not set to bill, this ta has a budget
        $customer1Timeaccount = $this->_timeaccountRecords->filter('title', 'TA-for-Customer1')->getFirstRecord();
        $customer1Timeaccount->status = 'not yet billed';
        
        $tsController = Timetracker_Controller_Timesheet::getInstance();
        $taController = Timetracker_Controller_Timeaccount::getInstance();
        unset($customer1Timeaccount->relations);
        $taController->update($customer1Timeaccount);
        
        // this is a ts on 20xx-01-18
        $timesheet = new Timetracker_Model_Timesheet(array(
            'account_id' => Tinebase_Core::getUser()->getId(),
            'timeaccount_id' => $customer1Timeaccount->getId(),
            'start_date' => $date->addDay(17),
            'duration' => 120,
            'description' => 'ts from ' . (string) $date,
        ));
        
        $tsController->create($timesheet);
        
        // this is a ts on 20xx-02-03
        $timesheet->id = NULL;
        $timesheet->start_date  = $date->addDay(17);
        $timesheet->description = 'ts from ' . (string) $date;
        
        $tsController->create($timesheet);
        
        $date = clone $this->_referenceDate;
        $date->addMonth(1);
        
        $result = $this->_invoiceController->createAutoInvoices($date);
        
        $this->assertEquals(1, count($result['created']));
        
        $customer1Timeaccount->status = 'to bill';
        unset($customer1Timeaccount->relations);
        $taController->update($customer1Timeaccount);
        
        $date->addSecond(1);
        
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(1, count($result['created']));
        
        $invoiceId = $result['created'][0];
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoiceId);
        $found = FALSE;
        
        foreach($invoice->relations as $relation) {
            if ($relation->related_model == 'Timetracker_Model_Timeaccount') {
                $this->assertEquals('TA-for-Customer1',     $relation->related_record->title);
                $found = TRUE;
            }
        }

        $this->assertTrue($found, 'the timeaccount could not be found in the invoice!');
    }

    /**
     * tests invoice merging
     */
    public function testMergingInvoices()
    {
        $startDate = clone $this->_referenceDate;
        
        $this->_createProducts();
        
        $this->_createCustomers(1);
        $this->_createCostCenters();
        
        $monthBack = clone $this->_referenceDate;
        $monthBack->subMonth(1);
        $addressId = $this->_addressRecords->filter(
                'debitor_id', $this->_customerRecords->filter(
                    'name', 'Customer1')->getFirstRecord()->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                        'type', 'billing')->getFirstRecord()->getId();
        
        $this->assertTrue($addressId !== NULL);
        
        // this contract begins 6 months before the first invoice will be created
        $this->_createContracts(array(array(
            'number'       => 100,
            'title'        => 'MyContract',
            'description'  => 'unittest',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_point' => 'begin',
            'billing_address_id' => $addressId,
            
            'interval' => 1,
            'start_date' => $startDate->subMonth(6),
            'last_autobill' => clone $this->_referenceDate,
            'end_date' => NULL,
            'products' => array(
                array('product_id' => $this->_productRecords->getByIndex(0)->getId(), 'quantity' => 1, 'interval' => 1, 'last_autobill' => $monthBack),
            )
        )));
        
        $startDate = clone $this->_referenceDate;
        $startDate->addDay(5);
        $startDate->addMonth(24);
        
        $result = $this->_invoiceController->createAutoInvoices($startDate, null, true);
        $this->assertEquals(1, $result['created_count']);
    }
    
    /**
     * tests if a product aggregate gets billed in the correct periods
     */
    public function testOneProductContractInterval()
    {
        $startDate = clone $this->_referenceDate;
        
        $this->_createProducts();
        
        $this->_createCustomers(1);
        $this->_createCostCenters();
        
        $monthBack = clone $this->_referenceDate;
        $monthBack->subMonth(1);
        $addressId = $this->_addressRecords->filter(
                'debitor_id', $this->_customerRecords->filter(
                    'name', 'Customer1')->getFirstRecord()->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                        'type', 'billing')->getFirstRecord()->getId();
        
        $this->assertTrue($addressId !== NULL);
        
        // this contract begins 6 months before the first invoice will be created
        $this->_createContracts(array(array(
            'number'       => 100,
            'title'        => 'MyContract',
            'description'  => 'unittest',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_point' => 'begin',
            'billing_address_id' => $addressId,
            
            'interval' => 1,
            'start_date' => $startDate->subMonth(6),
            'last_autobill' => clone $this->_referenceDate,
            'end_date' => NULL,
            'products' => array(
                array('product_id' => $this->_productRecords->getByIndex(0)->getId(), 'quantity' => 1, 'interval' => 1, 'last_autobill' => $monthBack),
            )
        )));
        
        $startDate = clone $this->_referenceDate;
        $startDate->addDay(5);
        $startDate->addMonth(24);
        
        $result = $this->_invoiceController->createAutoInvoices($startDate);
        $this->assertEquals(25, $result['created_count']);
        
        $invoices = Sales_Controller_Document_Invoice::getInstance()->getAll(Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START);
        $firstInvoice = $invoices->getFirstRecord();
        $this->assertInstanceOf('Tinebase_DateTime', $firstInvoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START});
        $this->assertEquals('0101', $firstInvoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START}->format('md'));
        
        $this->assertEquals(25, $invoices->count());
        
        $filter = new Sales_Model_InvoicePositionFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'document_id', 'operator' => 'in', 'value' => $invoices->getArrayOfIds())));
        
        $pagination = new Tinebase_Model_Pagination(array('sort' => 'month', 'dir' => 'ASC'));
        
        $invoicePositions = Sales_Controller_InvoicePosition::getInstance()->search($filter, $pagination);
        
        // get sure each invoice positions has the same month as the invoice and the start_date is the first
        foreach($invoices as $invoice) {
            $month = (int) $invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START}->format('n');
            $index = $month - 1;
            
            $this->assertEquals('01', $invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START}->format('d'));
            $this->assertEquals($invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END}->format('t'), $invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END}->format('d'), print_r($invoice->toArray(), 1));
            
            $this->assertEquals(1, $invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START}->format('d'));
            
            $pos = $invoicePositions->filter('document_id', $invoice->getId())->getFirstRecord();
            $this->assertEquals($invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START}->format('Y-m'), $pos->month);
            $this->assertEquals($invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END}->format('Y-m'), $pos->month);
        }
        
        $this->assertEquals(25, $invoicePositions->count());
        
        $this->assertEquals($this->_referenceYear . '-01', $invoicePositions->getFirstRecord()->month);
        
        $invoicePositions->sort('month', 'DESC');
        
        $this->assertEquals($this->_referenceYear + 2 . '-01', $invoicePositions->getFirstRecord()->month);
    }
    
    /**
     * test product only contract setting last_autobill and resetting last_autobill on delete
     */
    public function testLastAutobillAfterDeleteInvoice()
    {
        $startDate = clone $this->_referenceDate;
        $lab = clone $this->_referenceDate;
        $lab->subMonth(1);
        $this->_createProducts(array(array(
            'name' => 'Hours',
            'description' => 'timesheets',
            'price' => '100',
            'accountable' => 'Timetracker_Model_Timeaccount'
        )));
        
        $this->_createCustomers(1);
        $this->_createCostCenters();
        
        // has budget, is to bill
        $ta = $this->_createTimeaccounts(array(array(
            'title'         => 'Tacss',
            'description'   => 'blabla',
            'is_open'       => 1,
            'budget'        => NULL,
            
        )))->getFirstRecord();
        
        // has timeaccount without budget, must be billed at end of the period (each month has at least one timesheet)
        $this->_createContracts(array(array(
            'number'       => 100,
            'title'        => 'MyContract',
            'description'  => 'unittest',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_address_id' => $this->_addressRecords->/*filter(
                'debitor_id', $this->_customerRecords->filter(
                    'name', 'Customer1')->getFirstRecord()->getIdFromProperty('debitor_id'))->*/filter(
                        'type', 'billing')->getFirstRecord()->getId(),
        
            'start_date' => $startDate,
            'last_autobill' => NULL,
            'end_date' => NULL,
            'products' => array(
                array('product_id' => $this->_productRecords->getByIndex(0)->getId(), 
                    'quantity' => 1, 'interval' => 1, 'billing_point' => 'end'),
            )
        )));
        
        // create timesheets
        $tsDate = clone $this->_referenceDate;
        $tsDate->addDay(10);
        
        $i = 0;
        while($i < 12) {
            $this->_createTimesheets(array(array(
                'account_id' => Tinebase_Core::getUser()->getId(),
                'timeaccount_id' => $ta->getId(),
                'start_date' => $tsDate,
                'duration' => 105,
                'description' => 'ts from ' . (string) $tsDate,
            )));
            $tsDate->addMonth(1);
            $i++;
        }
        
        
        $contract = $this->_contractController->getAll()->getFirstRecord();
        $this->assertEquals($startDate->__toString(), $contract->start_date->__toString());
        
        // find product aggregate
        $paController = Sales_Controller_ProductAggregate::getInstance();
        $productAggregate = $paController->getAll()->getFirstRecord();
        $productAggregate->setTimezone(Tinebase_Core::getUserTimezone());
        
        $this->assertEquals(NULL, $productAggregate->last_autobill);
        
        // create 6 invoices - each month one invoice - last autobill must be increased each month
        for ($i = 1; $i < 7; $i++) {
            $myDate = clone $this->_referenceDate;
            $myDate->addMonth($i)->addHour(3);
            
            $testDate = clone $this->_referenceDate;
            $testDate->addMonth($i);
            
            $result = $this->_invoiceController->createAutoInvoices($myDate);
            $this->assertEquals(1, $result['created_count']);
            
            $productAggregate = $paController->get($productAggregate->getId());
            $productAggregate->setTimezone(Tinebase_Core::getUserTimezone());
            $this->assertEquals($testDate, $productAggregate->last_autobill);
        }
        
        $testDate = clone $this->_referenceDate;
        $testDate->addMonth(6);
        $this->assertEquals($testDate, $productAggregate->last_autobill);
        
        // delete all created invoices again
        $allInvoices = Sales_Controller_Document_Invoice::getInstance()->getAll(Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START, 'DESC');
        $lastInvoice = $allInvoices->getLastRecord();
        $allInvoices->removeRecord($lastInvoice);
        
        foreach($allInvoices as $invoice) {
            Sales_Controller_Document_Invoice::getInstance()->delete($invoice);
        }
        
        $productAggregate = $paController->get($productAggregate->getId());
        $productAggregate->setTimezone(Tinebase_Core::getUserTimezone());

        $this->assertEquals($this->_referenceDate->getClone()->addMonth(1), $productAggregate->last_autobill);

        Sales_Controller_Document_Invoice::getInstance()->delete($lastInvoice);
        $productAggregate = $paController->get($productAggregate->getId());
        $productAggregate->setTimezone(Tinebase_Core::getUserTimezone());
        static::assertNull($productAggregate->last_autobill);
        
        // create 6 invoices again - each month one invoice - last autobill must be increased each month
        for ($i = 1; $i < 7; $i++) {
            $myDate = clone $this->_referenceDate;
            $myDate->addMonth($i)->addHour(3);
        
            $testDate = clone $this->_referenceDate;
            $testDate->addMonth($i);
        
            $result = $this->_invoiceController->createAutoInvoices($myDate);
            $this->assertEquals(1, $result['created_count']);
        
            $productAggregate = $paController->get($productAggregate->getId());
            $productAggregate->setTimezone(Tinebase_Core::getUserTimezone());
            $this->assertEquals($testDate, $productAggregate->last_autobill);
        }
        
        $testDate = clone $this->_referenceDate;
        $testDate->addMonth(6);
        $this->assertEquals($testDate, $productAggregate->last_autobill);
        
    }
    
    /**
     * @see step2 FS0012
     * 
     * products must be billed on the beginning of a period
     * the first dates must fit
     */
    public function testProductWithOneYearInterval()
    {
        // last year, the 1.1 in usertimezone
        $date      = clone $this->_referenceDate;
        
        $startDateContract = clone $this->_referenceDate;
        $startDateContract->subMonth(13);
        
        // this has been billed for the last year.
        $startDateProduct = clone $this->_referenceDate;
        $startDateProduct->subMonth(12);
        
        $this->_createProducts();
        
        $this->_createCustomers(1);
        $this->_createCostCenters();
        
        $addressId = $this->_addressRecords->filter(
                'debitor_id', $this->_customerRecords->filter(
                    'name', 'Customer1')->getFirstRecord()->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                        'type', 'billing')->getFirstRecord()->getId();
        
        // the contract has an interval of 0, but it has to be billed
        $this->_createContracts(array(array(
            'number'       => 100,
            'title'        => 'MyContract',
            'description'  => 'unittest',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_point' => 'begin',
            'billing_address_id' => $addressId,
            'interval' => 0,
            'start_date' => $startDateContract,
            'last_autobill' => clone $this->_referenceDate,
            'end_date' => NULL,
            'products' => array(
                array('product_id' => $this->_productRecords->getByIndex(0)->getId(),
                    'quantity' => 1, 'interval' => 12, 'last_autobill' => $startDateProduct),
            )
        )));
        
        $startDate = clone $this->_referenceDate;
        $startDate->addHour(3);
        
        $i=0;
        
        $result = $this->_invoiceController->createAutoInvoices($startDate);
        $this->assertEquals(1, $result['created_count']);
        
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($result['created'][0]);
        
        $invoicePositions = Sales_Controller_InvoicePosition::getInstance()->getAll('month')->filter('document_id', $result['created'][0]);
        $this->assertEquals(12, $invoicePositions->count());
        
        $i = 1;
        
        foreach($invoicePositions as $ipo) {
            $this->assertEquals($this->_referenceYear . '-' . ($i > 9 ? '' : '0') . $i, $ipo->month, print_r($invoicePositions->toArray(), 1));
            $this->assertEquals($ipo->document_id, $invoice->getId());
            $i++;
        }
    }
    
    /**
     * make sure that timesheets get created for the right month
     */
    public function testTimesheetOnMonthEndAndBegin()
    {
        $dates = array(
            clone $this->_referenceDate,
            clone $this->_referenceDate,
            clone $this->_referenceDate,
            clone $this->_referenceDate
        );
        // 0: 1.1.xxxx, 1: 31.1.xxxx, 2: 1.2.xxxx, 3: 28/29.2.xxxx
        $dates[1]->addMonth(1)->subDay(1);
        $dates[2]->addMonth(1);
        $dates[3]->addMonth(2)->subDay(1);
        
        $customer = $this->_createCustomers(1)->getFirstRecord();
        $this->_createCostCenters();
        
        // has no budget
        $ta = $this->_createTimeaccounts(array(array(
            'title'         => 'TaTest',
            'description'   => 'blabla',
            'is_open'       => 1,
            'status'        => 'not yet billed',
            'budget'        => null
        )))->getFirstRecord();
        
        foreach($dates as $date) {
            $this->_createTimesheets(array(
                array(
                    'account_id' => Tinebase_Core::getUser()->getId(),
                    'timeaccount_id' => $ta->getId(),
                    'start_date' => $date,
                    'duration' => 105,
                    'description' => 'ts from ' . (string) $date,
                ))
            );
        }
        
        $this->assertEquals(4, $this->_timesheetRecords->count());
        
        $csDate = clone $this->_referenceDate;
        $csDate->subMonth(10);
        
        $lab = clone $this->_referenceDate;
        // set start position (must be manually set on introducing the invoice module)
        $lab->subMonth(1);
        $this->_createProducts();
        $this->_createContracts(array(array(
            'number'       => 100,
            'title'        => 'MyContract',
            'description'  => 'unittest',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_point' => 'begin',
            'billing_address_id' => $this->_addressRecords->filter(
                'debitor_id', $customer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                        'type', 'billing')->getFirstRecord()->getId(),
        
            'start_date' => $csDate,
            'end_date' => NULL,
            'products' => array(
                    array('start_date' => $csDate, 'end_date' => NULL, 'quantity' => 1, 'interval' => 1, 'billing_point' => 'end', 'product_id' => $this->_productRecords->find(function($val) {
                        return null !== $val->name->find('text', 'Hours');
                    }, null)->getId()),
            )
        )));
        
        $json = new Sales_Frontend_Json();

        $date = clone $this->_referenceDate;
        // this is set by cli if called by cli
        $date->setTime(3,0,0);
        
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(0, $result['created_count'], (string) $date);
        sleep(1);
        $date->addMonth(1);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(1, $result['created_count'], (string) $date);
        $invoice1Id = $result['created'][0];
        $invoice = $json->getDocument_Invoice($invoice1Id);
        $this->assertEquals(1, count($invoice['invoice_positions']), print_r($invoice['invoice_positions'], 1));
        sleep(1);
        $date->addMonth(1);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(1, $result['created_count'], (string) $date);
        $invoice2Id = $result['created'][0];
        $invoice = $json->getDocument_Invoice($invoice2Id);
        $this->assertEquals(1, count($invoice['invoice_positions']));
        sleep(1);
        $date->addMonth(1);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(0, $result['created_count'], (string) $date);
        
        $filter = new Timetracker_Model_TimesheetFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $invoice1Id)));
        $timesheets = $this->_timesheetController->search($filter);
        $this->assertEquals(2, $timesheets->count());
        
        $filter = new Timetracker_Model_TimesheetFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $invoice2Id)));
        $timesheets = $this->_timesheetController->search($filter);
        $this->assertEquals(2, $timesheets->count());
        
        // now try to delete the first invoice, which is not allowed
        $this->expectException('Sales_Exception_DeletePreviousInvoice');
        
        Sales_Controller_Document_Invoice::getInstance()->delete(array($invoice1Id));
    }
    
    /**
     * make sure that timesheets get created for the right month
     */
    public function test2MonthIntervalTimesheetOnMonthEndAndBegin()
    {
        $dates = array(
            clone $this->_referenceDate,
            clone $this->_referenceDate,
            clone $this->_referenceDate,
            clone $this->_referenceDate
        );
        // 0: 1.1.xxxx, 1: 31.1.xxxx, 2: 1.2.xxxx, 3: 28/29.2.xxxx
        $dates[1]->addMonth(1)->subDay(1);
        $dates[2]->addMonth(1);
        $dates[3]->addMonth(2)->subDay(1);
    
        // create much more timesheets
        $dt = clone $this->_referenceDate;
        for ($i = 0; $i < 80; $i++) {
            $dt->addHour(12);
            $dates[] = clone $dt;
        }

        $customer = $this->_createCustomers(1)->getFirstRecord();
        $this->_createCostCenters();
    
        // has no budget
        $ta = $this->_createTimeaccounts(array(array(
            'title'         => 'TaTest',
            'description'   => 'blabla',
            'is_open'       => 1,
            'status'        => 'not yet billed',
            'budget'        => null
        )))->getFirstRecord();
    
        foreach($dates as $date) {
            $this->_createTimesheets(array(
                array(
                    'account_id' => Tinebase_Core::getUser()->getId(),
                    'timeaccount_id' => $ta->getId(),
                    'start_date' => $date,
                    'duration' => 105,
                    'description' => 'ts from ' . (string) $date,
                ))
            );
        }
    
        $this->assertEquals(84, $this->_timesheetRecords->count());
        $this->_createProducts();
        $csDate = clone $this->_referenceDate;
        $csDate->subMonth(10);
    
        $lab = clone $this->_referenceDate;
        $this->_createContracts(array(array(
            'number'       => 100,
            'title'        => 'MyContract',
            'description'  => 'unittest',
            'container_id' => $this->_sharedContractsContainerId,
            'billing_point' => 'begin',
            'billing_address_id' => $this->_addressRecords->filter(
                'debitor_id', $customer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                    'type', 'billing')->getFirstRecord()->getId(),
    
            'start_date' => $csDate,
            'end_date' => NULL,
            'products' => array(
                array('start_date' => $csDate, 'end_date' => NULL, 'quantity' => 1, 'interval' => 1, 'billing_point' => 'end', 'product_id' => $this->_productRecords->find(function($val) {
                    return null !== $val->name->find('text', 'Hours');
                }, null)->getId())
            )
        )));
    
        $json = new Sales_Frontend_Json();
    
        $date = clone $this->_referenceDate;
        // this is set by cli if called by cli
        $date->setTime(3,0,0);
    
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(0, $result['created_count']);
    
        $date->addMonth(1);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(1, $result['created_count']);
        
        $invoice1Id = $result['created'][0];
        $filter = new Timetracker_Model_TimesheetFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $invoice1Id)));
        $timesheets = $this->_timesheetController->search($filter);
        $this->assertEquals(63, $timesheets->count());
        
        $date->addMonth(1);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(1, $result['created_count'], (string) $date);
        $invoice2Id = $result['created'][0];
        $invoice = $json->getDocument_Invoice($invoice2Id);
        $this->assertEquals(1, count($invoice['invoice_positions']));
    
        $date->addMonth(1);
        $result = $this->_invoiceController->createAutoInvoices($date);
        $this->assertEquals(0, $result['created_count']);
    
        $filter = new Timetracker_Model_TimesheetFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $invoice2Id)));
        $timesheets = $this->_timesheetController->search($filter);
        $this->assertEquals(21, $timesheets->count());
    }
    
    /**
     * tests if timesheets get resetted properly after deleting the invoice
     * and recreate the same invoice again containing the same timesheets
     */
    public function testDeleteAndRunAgainInvoice()
    {
        $this->_createFullFixtures();
    
        $date = clone $this->_referenceDate;
        $date->addMonth(8);
        $i = 0;
    
        $result = $this->_invoiceController->createAutoInvoices($date);
    
        $this->assertEquals(6, count($result['created']));
        
        $tsController = Timetracker_Controller_Timesheet::getInstance();
    
        // get first valid invoice id from all timesheets
        $tsInvoiceIds = array_unique($tsController->getAll()->invoice_id);
        sort($tsInvoiceIds);
        $tsInvoiceIds = array_reverse($tsInvoiceIds);
        $this->assertTrue(! empty($tsInvoiceIds[0]));
        $myInvoice = Sales_Controller_Document_Invoice::getInstance()->get($tsInvoiceIds[0]);

        $f = new Timetracker_Model_TimesheetFilter(array());
        $f->addFilter(new Tinebase_Model_Filter_Text(
                array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $myInvoice->getId())
        ));
        $myTimesheets = $tsController->search($f);
        $this->assertEquals(4, $myTimesheets->count(), 'timesheets not found for invoice ' . $myInvoice->getId());

        Sales_Controller_Document_Invoice::getInstance()->delete(array($myInvoice->getId()));
        $allTimesheets = $tsController->getAll();
        foreach($allTimesheets as $ts) {
            $this->assertSame(NULL, $ts->invoice_id, 'invoice id should be reset');
        }
        
        $this->_invoiceController->createAutoInvoices($date);
        
        $tsId = $myTimesheets->getFirstRecord()->getId();
        
        $myTimesheet = $tsController->get($tsId);
        $f = new Timetracker_Model_TimesheetFilter(array());
        $f->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $myTimesheet->invoice_id)));
        
        $myTimesheets = $tsController->search($f);
        $this->assertEquals(4, $myTimesheets->count());
        
        foreach($myTimesheets as $ts) {
            $this->assertEquals(40, strlen($ts->invoice_id));
        }
    }
    
    public function testInterval12LastAutobill()
    {
        $startDate = clone $this->_referenceDate;
        $startDate->subYear(1);
        
        $this->_createProducts(array(
                array('name' => 'bill yearly',
                'description' => 'bill every year',
                'price' => '1002','accountable' => 'Sales_Model_Product')
        ));
        $this->_createCustomers(1);
        $this->_createCostCenters();
        $addressId = $this->_addressRecords->filter(
                        'debitor_id', $this->_customerRecords->filter('name', 'Customer1')->getFirstRecord()
                            ->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                                        'type', 'billing')->getFirstRecord()->getId();
        
        // this contract begins 6 months before the first invoice will be created
        $this->_createContracts(array(array(
                'number'       => 100,
                'title'        => 'MyContract',
                'description'  => 'unittest',
                'container_id' => $this->_sharedContractsContainerId,
                'billing_point' => 'begin',
                'billing_address_id' => $addressId,
                'interval' => 12,
                'start_date' => $startDate,
                'last_autobill' => $startDate,
                'end_date' => NULL,
                'products' => array(
                        array('product_id' => $this->_productRecords->getByIndex(0)->getId(), 'quantity' => 1, 'interval' => 12, 'last_autobill' => $startDate),
                )
        )));
        
        $startDate = clone $this->_referenceDate;
        $startDate->subMonth(1);
        
        $startDate = clone $this->_referenceDate;
        $startDate->addDay(5);
        $result = $this->_invoiceController->createAutoInvoices($startDate);
        
        $this->assertEquals(1, $result['created_count']);
        
        $invoices = Sales_Controller_Document_Invoice::getInstance()->getAll();
        $this->assertEquals(1, $invoices->count());
        
        $filter = new Sales_Model_InvoicePositionFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'document_id', 'operator' => 'in', 'value' => $invoices->getArrayOfIds())));
        
        $invoicePositions = Sales_Controller_InvoicePosition::getInstance()->search($filter);
        
        $this->assertEquals(12, $invoicePositions->count());
        
        $contract = $this->_contractRecords->getFirstRecord();
        $contract->setTimezone(Tinebase_Core::getUserTimezone());
        
        $autobillDate = clone $this->_referenceDate;
        
        for ($i = 0; $i < 8; $i++) {
            $startDate->addDay(1);
            $result = $this->_invoiceController->createAutoInvoices($startDate);
            $this->assertEquals(0, $result['created_count']);
        }
        
        $productAggregate = Sales_Controller_ProductAggregate::getInstance()->getAll()->getFirstRecord();
        $productAggregate->setTimezone(Tinebase_Core::getUserTimezone());
        $this->assertEquals($autobillDate, $productAggregate->last_autobill);
    }
    
    /**
     * tests if uncleared invoices gets deleted
     */
    public function testUnclearedDeletion()
    {
        $this->_createFullFixtures();
    
        $date = clone $this->_referenceDate;
        $date->addMonth(8);
    
        $result = $this->_invoiceController->createAutoInvoices($date);
    
        $this->assertEquals(6, count($result['created']));
        
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($result['created'][0]);
        $invoice->{Sales_Model_Document_Invoice::FLD_INVOICE_STATUS} = Sales_Model_Document_Invoice::STATUS_BOOKED;
        Sales_Controller_Document_Invoice::getInstance()->update($invoice);
        
        $cli = new Sales_Frontend_Cli();
        $cli->removeUnbilledAutoInvoices();
        
        $invoices = Sales_Controller_Document_Invoice::getInstance()->getAll();
        $this->assertEquals(1, $invoices->count());
    }
    
    /**
     * if no productaggregates are defined for a contract, but 
     * accountables are related, use default billing Info from accountable
     * (product will be created if it does not exist - is needed in the invoice position)
     */
    public function testDefaultAutobillInterval()
    {
        $startDate = clone $this->_referenceDate;
        $startDate->subYear(1);
        
        $this->_createCustomers(1);
        $this->_createCostCenters();
    
        $this->_createTimeaccounts(array(array(
                'title'         => 'TA',
                'description'   => 'blabla',
                'is_open'       => 1,
                'status'        => 'to bill',
                'budget'        => 100
        )));
        
        $addressId = $this->_addressRecords->filter(
                        'debitor_id', $this->_customerRecords->filter('name', 'Customer1')->getFirstRecord()
                            ->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord()->getId())->filter(
                                        'type', 'billing')->getFirstRecord()->getId();
        
        // this contract begins 6 months before the first invoice will be created
        $this->_createContracts(array(array(
                'number'       => 100,
                'title'        => 'MyContract',
                'description'  => 'unittest',
                'container_id' => $this->_sharedContractsContainerId,
                'billing_point' => 'begin',
                'billing_address_id' => $addressId,
    
                'start_date' => $startDate,
                'end_date' => NULL,
        )));
    
        $startDate = clone $this->_referenceDate;
        $startDate->subMonth(1);
    
        $startDate = clone $this->_referenceDate;
        $startDate->addDay(5);
        $result = $this->_invoiceController->createAutoInvoices($startDate);
    
        $this->assertEquals(1, $result['created_count'], 'no invoice was created');
        
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Product::class, array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'accountable', 'operator' => 'equals', 'value' => 'Timetracker_Model_Timeaccount')));
        
        $products = Sales_Controller_Product::getInstance()->search($filter);
        $this->assertEquals(1, $products->count());
        
        
        $this->assertEquals('Timetracker_Model_Timeaccount', $products->getFirstRecord()->accountable);
        
        $filter = new Sales_Model_InvoicePositionFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'document_id', 'operator' => 'equals', 'value' => $result['created'][0])));
        
        $invoicePositions = Sales_Controller_InvoicePosition::getInstance()->search($filter);
        
        $this->assertEquals(1, $invoicePositions->count());
    }

    /**
     *
     * @throws Exception
     * @throws Tinebase_Exception
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws \PhpOffice\PhpSpreadsheet\Writer\Exception
     */
    public function testGenerateTimesheet()
    {
        $fsConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::FILESYSTEM);
        if (!$fsConfig || !$fsConfig->{Tinebase_Config::FILESYSTEM_CREATE_PREVIEWS}) {
            $this->markTestSkipped('PreviewService not configured.');
        }
        
        if ($this->_addressRecords === null) {
            $this->_createCustomers(1);
        }
        
        $costcenter = new Tinebase_Model_EvaluationDimensionItem([], true);
        $costcenter->number = 1337;
        $costcenter->name = 'Foobar Costcenter';
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_EvaluationDimension::class, [
            ['field' => Tinebase_Model_EvaluationDimension::FLD_NAME, 'operator' => 'equals', 'value' => Tinebase_Model_EvaluationDimension::COST_CENTER],
        ]), null, new Tinebase_Record_Expander(Tinebase_Model_EvaluationDimension::class, Tinebase_Model_EvaluationDimension::getConfiguration()->jsonExpander))->getFirstRecord();
        $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->addRecord($costcenter);
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->update($cc);
        $costcenter = $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->find(Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER, $costcenter->number);
        
        $invoice = new Sales_Model_Invoice();
        $invoice->description = 'Foobar Rechnung';
        $invoice->start_date = (new Tinebase_DateTime())->subMonth(1);
        $invoice->end_date = new Tinebase_DateTime();
        $invoice->costcenter_id = $costcenter->getId();
        $invoice->address_id = $this->_addressRecords->getFirstRecord()->getId();
        
        /* @var $invoice Sales_Model_Invoice */
        $invoice = Sales_Controller_Invoice::getInstance()->create($invoice);

        $customer = new Sales_Model_Customer(['name' => 'Test Customer',
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ]);
        $customer = Sales_Controller_Customer::getInstance()->create($customer);
        
        Tinebase_Relations::getInstance()->setRelations(
            Sales_Model_Invoice::class,
            'Sql',
            $invoice->getId(),
            [
                [
                    'related_degree' => 'sibling',
                    'related_model' => Sales_Model_Customer::class,
                    'related_backend' => 'Sql',
                    'related_id' => $customer->getId(),
                    'type' => 'CUSTOMER'
                ]
            ]
        );
        
        $timeaccount1 = new Timetracker_Model_Timeaccount();
        $timeaccount1->title = 'Foobar 1';
        $timeaccount1->is_billable = true;
        $timeaccount1 = Timetracker_Controller_Timeaccount::getInstance()->create($timeaccount1);
        
        $timeaccount2 = new Timetracker_Model_Timeaccount();
        $timeaccount2->title = 'Foobar 2';      
        $timeaccount2->is_billable = true;
        $timeaccount2 = Timetracker_Controller_Timeaccount::getInstance()->create($timeaccount2);

        $bereitschaftTag = new Tinebase_Model_Tag(array(
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
            'name'  => 'Bereitschaft',
            'description' => 'Bereitschaft für Admins',
            'color' => '#009B31',
        ));
        $bereitschaftTag = Tinebase_Tags::getInstance()->createTag($bereitschaftTag);

        $right = new Tinebase_Model_TagRight([
            'tag_id'        => $bereitschaftTag->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'view_right'    => true,
            'use_right'     => true
        ]);
        Tinebase_Tags::getInstance()->setRights($right);
        
        $timesheets = [];
        
        for($i = 0; $i < 16; $i++) {
            $timesheet = new Timetracker_Model_Timesheet();
            $timesheet->timeaccount_id = ($i % 2) ? $timeaccount1->getId() : $timeaccount2->getId();
            $timesheet->is_billable = true;
            $timesheet->description = $i . ' Test Task';
            $timesheet->account_id = Tinebase_Core::getUser()->getId();
            $timesheet->start_date = (clone $invoice->start_date)->addDay($i);
            $timesheet->duration = 30;
            
            // @FIXME: not sure about this one??? when is it filled in real world data
            $timesheet->invoice_id = $invoice->getId();
            
            $timesheet = Timetracker_Controller_Timesheet::getInstance()->create($timesheet);
            $timesheets[] = $timesheet;

            if ($i % 5) {
                $filter = new Timetracker_Model_TimesheetFilter([
                    ['field' => 'id', 'operator' => 'in', 'value' => [$timesheet->getId()]]
                ]);
                Tinebase_Tags::getInstance()->attachTagToMultipleRecords($filter, $bereitschaftTag);
            }
        }
     
        $productAggregateTimeaccount1 = new Sales_Model_InvoicePosition();
        $productAggregateTimeaccount1->model = Timetracker_Model_Timeaccount::class;
        $productAggregateTimeaccount1->invoice_id = $invoice->getId();
        $productAggregateTimeaccount1->accountable_id = $timeaccount1->getId();
        $productAggregateTimeaccount1->title = $timeaccount1->title;
        $productAggregateTimeaccount1->unit = 'hour';
        $productAggregateTimeaccount1->month = '';
        $productAggregateTimeaccount1 = Sales_Controller_InvoicePosition::getInstance()->create($productAggregateTimeaccount1);

        $productAggregateTimeaccount2 = new Sales_Model_InvoicePosition();
        $productAggregateTimeaccount2->model = Timetracker_Model_Timeaccount::class;
        $productAggregateTimeaccount2->invoice_id = $invoice->getId();
        $productAggregateTimeaccount2->accountable_id = $timeaccount2->getId();
        $productAggregateTimeaccount2->title = $timeaccount2->title;
        $productAggregateTimeaccount2->unit = 'hour';
        $productAggregateTimeaccount2->month = '';
        $productAggregateTimeaccount2 = Sales_Controller_InvoicePosition::getInstance()->create($productAggregateTimeaccount2);
        
        // watch out, this call requires that ghostscript is installed on the machine and available in path through "gs"!
        $invoice = Sales_Controller_Invoice::getInstance()->createTimesheetFor($invoice->getId());
     
        static::assertInstanceOf(Sales_Model_Invoice::class, $invoice);
        static::assertEquals(3, Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($invoice)->count());
    }

    /**
     *
     * @throws Exception
     * @throws Tinebase_Exception
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws \PhpOffice\PhpSpreadsheet\Writer\Exception
     */
    public function testGenerateTimesheetForAutoInvoice()
    {
        $this->_createFullFixtures();
        $date = clone $this->_referenceDate;
        $date->addMonth(4);
        $from = $date->setTime(0,0,0)->toString();
        $until = $date->addMonth(1)->toString();
        $dateFilter = ['field' => 'start_date', 'operator' => 'within', 'value' => [
            'from' => $from,
            'until' => $until,
        ]];
        
        $customer3Timeaccount = $this->_timeaccountRecords->filter('title', 'TA-for-Customer3')->getFirstRecord();
        $timeaccountFilter = ['field' => 'timeaccount_id', 'operator' => 'equals', 'value' => $customer3Timeaccount->getId()];
        $tsFilter = new Timetracker_Model_TimesheetFilter([$dateFilter, $timeaccountFilter]);
        $timesheets = $this->_timesheetController->search($tsFilter);
        $bereitschaftTag = new Tinebase_Model_Tag(array(
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
            'name'  => 'Bereitschaft',
            'description' => 'Bereitschaft für Admins',
            'color' => '#009B31',
        ));
        $bereitschaftTag = Tinebase_Tags::getInstance()->createTag($bereitschaftTag);

        $right = new Tinebase_Model_TagRight([
            'tag_id'        => $bereitschaftTag->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'view_right'    => true,
            'use_right'     => true
        ]);
        Tinebase_Tags::getInstance()->setRights($right);
        
        foreach ($timesheets as $idx => $timeSheet) {
            $timeSheet['is_billable'] = $idx % 2;

            if ($idx === 0) {
                $timeSheet['is_billable'] = 0;
                $timeSheet->description = 'none billable ts';
                $timeSheet->start_time = '10:20:00';
                $timeSheet->end_time = '12:20:00';
                $this->_timesheetController->update($timeSheet);
            }
            if ($idx === 1) {
                $timeSheet['is_billable'] = 1;
                $timeSheet->description = 'ts with tag and factor is 1';
                $timeSheet->start_time = '10:20:00';
                $timeSheet->end_time = '12:20:00';
                $filter = new Timetracker_Model_TimesheetFilter([
                    ['field' => 'id', 'operator' => 'in', 'value' => [$timeSheet->getId()]]
                ]);
                Tinebase_Tags::getInstance()->attachTagToMultipleRecords($filter, $bereitschaftTag);
                $this->_timesheetController->update($timeSheet);
            }
            if ($idx === 2) {
                $timeSheet['is_billable'] = 1;
                $timeSheet->description = 'ts without tag and factor is 1';
                $timeSheet->start_time = '10:20:00';
                $timeSheet->end_time = '12:20:00';
                $this->_timesheetController->update($timeSheet);
            }
            if ($idx === 3) {
                $timeSheet['is_billable'] = 1;
                $timeSheet->description = 'ts with tag and factor is 0';
                $timeSheet->accounting_time_factor = 0;
                $timeSheet->start_time = '10:20:00';
                $timeSheet->end_time = '12:20:00';
                $filter = new Timetracker_Model_TimesheetFilter([
                    ['field' => 'id', 'operator' => 'in', 'value' => [$timeSheet->getId()]]
                ]);
                Tinebase_Tags::getInstance()->attachTagToMultipleRecords($filter, $bereitschaftTag);
                $this->_timesheetController->update($timeSheet);
            }
        }
        
        $i = 0;
        // the whole year, 12 months
        $date2 = clone $this->_referenceDate;
        while ($i < 12) {
            $this->_invoiceController->createAutoInvoices($date2);
            $date2->addMonth(1);
            $i++;
        }
        
        $timesheets = $this->_timesheetController->search($tsFilter);
        static::assertEquals(4, $timesheets->count());
        $billableTimesheets = $timesheets->filter('is_billable', 1);
        static::assertEquals(3, $billableTimesheets->count());
        $billableTimesheet = $billableTimesheets->getFirstRecord();
        
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($billableTimesheet['invoice_id']);

        $definition = Tinebase_ImportExportDefinition::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_ImportExportDefinition::class, [
            'model' => Sales_Model_Document_Invoice::class,
            'name' => 'invoice_timesheet_xlsx'
        ]))->getFirstRecord()->getId();

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class,[
            ['field' => 'id', 'operator' => 'equals', 'value' => $invoice->getId()]
        ]);
        $export = new Sales_Export_TimesheetTimeaccount($filter, null, [
            'definitionId' => $definition, 'timeaccount' => $customer3Timeaccount, 'invoice' => $invoice
        ]);
        
        try {
            // @todo caching breaks it all, we should fix caching instead of busting it
            $export->registerTwigExtension(new Tinebase_Export_TwigExtensionCacheBust(
                Tinebase_Record_Abstract::generateUID()));
            $export->generate();
            $xlsx = Tinebase_TempFile::getTempPath();
            $export->save($xlsx);
            $reader = IOFactory::createReader('Xlsx');
            $doc = $reader->load($xlsx);
            $arrayData = $doc->getActiveSheet()->rangeToArray('A1:H10');

            // search invoice positions
            $filter = new Sales_Model_InvoicePositionFilter(array());
            $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'title', 'operator' => 'contains', 'value' => 'TA-for-Customer3')));
            $invoicePositions = Sales_Controller_InvoicePosition::getInstance()->search($filter);
            static::assertEquals(2, count($invoicePositions));

            static::assertEquals($customer3Timeaccount['title'], $arrayData[0][2]);
            static::assertEquals($billableTimesheet['description'], $arrayData[4][1]);
            // only export start time when tag Bereitschaft is set
            $array = array_filter($arrayData, function ($data) {
                return $data[1] === 'ts with tag and factor is 1';
            });
            $tsWithTag = array_pop($array);
            static::assertNotNull($tsWithTag[6]);
            static::assertEquals('Bereitschaft', $tsWithTag[7]);
            $array1 = array_filter($arrayData, function ($data) {
                return $data[1] === 'ts without tag and factor is 1';
            });
            $tsWithoutTag = array_pop($array1);
            static::assertNull($tsWithoutTag[6]);
            static::assertNull($tsWithoutTag[7]);

            $array1 = array_filter($arrayData, function ($data) {
                return $data[1] === 'ts with tag and factor is 0';
            });
            static::assertEmpty($array1);
        } finally {
            @unlink($xlsx);
        }
    }

    public function testExportInvoicePositionsOds()
    {
        $fsConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::FILESYSTEM);
        if (!$fsConfig || !$fsConfig->{Tinebase_Config::FILESYSTEM_CREATE_PREVIEWS}) {
            $this->markTestSkipped('PreviewService not configured.');
        }
        
        if ($this->_addressRecords === null) {
            $this->_createCustomers(1);
        }

        $bereitschaftTag = new Tinebase_Model_Tag(array(
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
            'name'  => 'Bereitschaft',
            'description' => 'Bereitschaft für Admins',
            'color' => '#009B31',
        ));
        $bereitschaftTag = Tinebase_Tags::getInstance()->createTag($bereitschaftTag);

        $right = new Tinebase_Model_TagRight([
            'tag_id'        => $bereitschaftTag->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'view_right'    => true,
            'use_right'     => true
        ]);
        Tinebase_Tags::getInstance()->setRights($right);

        $costcenter = new Tinebase_Model_EvaluationDimensionItem([], true);
        $costcenter->number = 1337;
        $costcenter->name = 'Foobar Costcenter';
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_EvaluationDimension::class, [
            ['field' => Tinebase_Model_EvaluationDimension::FLD_NAME, 'operator' => 'equals', 'value' => Tinebase_Model_EvaluationDimension::COST_CENTER],
        ]), null, new Tinebase_Record_Expander(Tinebase_Model_EvaluationDimension::class, Tinebase_Model_EvaluationDimension::getConfiguration()->jsonExpander))->getFirstRecord();
        $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->addRecord($costcenter);
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->update($cc);
        $costcenter = $cc->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->find(Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER, $costcenter->number);

        $invoice = new Sales_Model_Invoice();
        $invoice->description = 'Foobar Rechnung';
        $invoice->start_date = (new Tinebase_DateTime())->subMonth(1);
        $invoice->end_date = new Tinebase_DateTime();
        $invoice->{Sales_Model_Invoice::FLD_DEBITOR_ID} =  $costcenter->getId();
        $invoice->address_id = $this->_addressRecords->getFirstRecord()->getId();

        /* @var $invoice Sales_Model_Invoice */
        $invoice = Sales_Controller_Invoice::getInstance()->create($invoice);

        $customer = new Sales_Model_Customer(['name' => 'Test Customer',
            Sales_Model_Customer::FLD_DEBITORS => [[
                Sales_Model_Debitor::FLD_DIVISION_ID => Sales_Controller_Division::getInstance()->getAll()->getFirstRecord()->getId(),
            ]],
        ]);
        $customer = Sales_Controller_Customer::getInstance()->create($customer);

        Tinebase_Relations::getInstance()->setRelations(
            Sales_Model_Invoice::class,
            'Sql',
            $invoice->getId(),
            [
                [
                    'related_degree' => 'sibling',
                    'related_model' => Sales_Model_Customer::class,
                    'related_backend' => 'Sql',
                    'related_id' => $customer->getId(),
                    'type' => 'CUSTOMER'
                ]
            ]
        );

        $timeaccount1 = new Timetracker_Model_Timeaccount();
        $timeaccount1->title = 'Foobar 1';
        $timeaccount1->is_billable = true;
        $timeaccount1 = Timetracker_Controller_Timeaccount::getInstance()->create($timeaccount1);

        $bereitschaftTag = new Tinebase_Model_Tag(array(
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
            'name'  => 'Bereitschaft',
            'description' => 'Bereitschaft für Admins',
            'color' => '#009B31',
        ));
        $bereitschaftTag = Tinebase_Tags::getInstance()->createTag($bereitschaftTag);

        $right = new Tinebase_Model_TagRight([
            'tag_id'        => $bereitschaftTag->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'view_right'    => true,
            'use_right'     => true
        ]);
        Tinebase_Tags::getInstance()->setRights($right);
        
        $timesheet = new Timetracker_Model_Timesheet();
        $timesheet->timeaccount_id = $timeaccount1->getId();
        $timesheet->is_billable = true;
        $timesheet->description = 'ts without tag';
        $timesheet->account_id = Tinebase_Core::getUser()->getId();
        $timesheet->start_date = (clone $invoice->start_date)->addDay(0);
        $timesheet->start_time = '05:00:00';
        $timesheet->duration = 30;

        // @FIXME: not sure about this one??? when is it filled in real world data
        $timesheet->invoice_id = $invoice->getId();
        $timesheet0 = Timetracker_Controller_Timesheet::getInstance()->create(clone($timesheet));

        $timesheet->description = 'ts without tag and factor is 0';
        $timesheet->accounting_time_factor = 0;
        $timesheet1 = Timetracker_Controller_Timesheet::getInstance()->create(clone($timesheet));
        
        $timesheet->description = 'ts with tag';
        $timesheet->accounting_time_factor = 1;
        $timesheet->start_time = '06:00:00';
        $timesheet2 = Timetracker_Controller_Timesheet::getInstance()->create(clone($timesheet));

        $timesheet->id = null;
        $timesheet->description = 'ts with tag and factor is 0';
        $timesheet->start_time = '07:00:00';
        $timesheet->end_time = '09:15:00';
        $timesheet->accounting_time_factor = 0;
        $timesheet3 = Timetracker_Controller_Timesheet::getInstance()->create(clone($timesheet));

        $filter = new Timetracker_Model_TimesheetFilter([
            ['field' => 'id', 'operator' => 'in', 'value' => [$timesheet2->getId(), $timesheet3->getId()]]
        ]);
        Tinebase_Tags::getInstance()->attachTagToMultipleRecords($filter, $bereitschaftTag);

        $productAggregateTimeaccount1 = new Sales_Model_InvoicePosition();
        $productAggregateTimeaccount1->model = Timetracker_Model_Timeaccount::class;
        $productAggregateTimeaccount1->invoice_id = $invoice->getId();
        $productAggregateTimeaccount1->accountable_id = $timeaccount1->getId();
        $productAggregateTimeaccount1->title = $timeaccount1->title;
        $productAggregateTimeaccount1->unit = 'hour';
        $productAggregateTimeaccount1->month = '';
        $productAggregateTimeaccount1 = Sales_Controller_InvoicePosition::getInstance()->create($productAggregateTimeaccount1);
        
        $filter = new Timetracker_Model_TimesheetFilter(array(
            array('field' => 'timeaccount_id', 'operator' => 'AND', 'value' => array(
                array('condition' => 'OR', 'filters' => array(
                    array('field' => 'budget', 'operator' => 'equals', 'value' => 0),
                    array('field' => 'budget', 'operator' => 'equals', 'value' => NULL),
                )),
                array('field' => 'is_billable', 'operator' => 'equals', 'value' => TRUE),
            )),
        ));
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $invoice->getId())));

        // test export with test template
        $config = [
            'definition' => __DIR__ . '/Export/definitions/rechnung_bereitschaft.xml',
            'app' => 'Timetracker'
        ];
        $app = Tinebase_Application::getInstance()->getApplicationByName($config['app']);
        $definition = Tinebase_ImportExportDefinition::getInstance()
            ->updateOrCreateFromFilename($config['definition'], $app);
        
        $export = Tinebase_Export::factory($filter, [
            'format' => 'ods',
            'definitionId' => $definition,
            ], Timetracker_Controller_Timesheet::getInstance());
        
        $result = $export->generate();
        $xmlBody = $export->getDocument()->asXML();
        $this->assertTrue(file_exists($result));

        $this->assertStringContainsString('ts without tag', $xmlBody, 'timesheet without tag should be exported');
        $this->assertStringNotContainsString('05:00:00', $xmlBody, 'timesheet start time should not be set');

        $this->assertStringContainsString('ts with tag', $xmlBody, 'timesheet with tag should be exported');
        $this->assertStringContainsString('06:00:00', $xmlBody, 'start time with tag should be set');

        // test skipZeroFactorTS = 0
        $this->assertStringContainsString('ts without tag and factor is 0', $xmlBody, 'ts with tag and accounting time factor 0 should be exported');
        $this->assertStringContainsString('ts with tag and factor is 0', $xmlBody, 'ts with tag and accounting time factor 0 should be exported');

        // test skipZeroFactorTS = 1
        $export->skipZeroFactorTS(true);
        $result = $export->generate();
        $xmlBody = $export->getDocument()->asXML();

        $this->assertStringNotContainsString('ts without tag and factor is 0', $xmlBody, 'ts with accounting time factor 0 should not be exported');
        $this->assertStringNotContainsString('ts with tag and factor is 0', $xmlBody, 'ts with tag and accounting time factor 0 should be exported');

        // cleanup / delete file
        unlink($result);
    }
}
