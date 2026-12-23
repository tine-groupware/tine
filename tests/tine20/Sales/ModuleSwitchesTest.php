<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 */

/**
 * the switches of the Sales modules (Sales_Config::ENABLED_FEATURES):
 * - each module has its own switch: the documents (with their positions) and the legacy modules
 * - the billing from contracts (auto invoices) and the invoices of the timetracker have their own switches, they don't
 *   depend on the switches of the modules
 */
class Sales_ModuleSwitchesTest extends Sales_Document_Abstract
{
    protected ?array $_featuresBefore = null;

    protected function tearDown(): void
    {
        if (null !== $this->_featuresBefore) {
            Sales_Config::getInstance()->set(Sales_Config::ENABLED_FEATURES, $this->_featuresBefore);
        }
        parent::tearDown();
    }

    /**
     * sets the given features, the other switches of the modules and the billing off
     */
    protected function _setFeatures(array $enabled): void
    {
        $config = Sales_Config::getInstance();
        if (null === $this->_featuresBefore) {
            $this->_featuresBefore = $config->get(Sales_Config::ENABLED_FEATURES)->toArray();
        }
        $features = $this->_featuresBefore;
        foreach ([
            Sales_Config::FEATURE_DOCUMENT_OFFERS_MODULE,
            Sales_Config::FEATURE_DOCUMENT_ORDERS_MODULE,
            Sales_Config::FEATURE_DOCUMENT_DELIVERIES_MODULE,
            Sales_Config::FEATURE_DOCUMENT_INVOICES_MODULE,
            Sales_Config::FEATURE_DOCUMENT_CREDITS_MODULE,
            Sales_Config::FEATURE_LEGACY_OFFERS_MODULE,
            Sales_Config::FEATURE_LEGACY_ORDERCONFIRMATIONS_MODULE,
            Sales_Config::FEATURE_LEGACY_INVOICES_MODULE,
            Sales_Config::FEATURE_AUTO_INVOICES,
            Sales_Config::FEATURE_TIMETRACKER_INVOICES,
        ] as $feature) {
            $features[$feature] = in_array($feature, $enabled);
        }
        $config->set(Sales_Config::ENABLED_FEATURES, $features);
    }

    protected function _getRights(): array
    {
        return Sales_Acl_Rights::getInstance()->getAllApplicationRights();
    }

    public function testRightsOfTheDocuments(): void
    {
        $this->_setFeatures([
            Sales_Config::FEATURE_DOCUMENT_OFFERS_MODULE,
            Sales_Config::FEATURE_DOCUMENT_ORDERS_MODULE,
            Sales_Config::FEATURE_DOCUMENT_DELIVERIES_MODULE,
            Sales_Config::FEATURE_DOCUMENT_INVOICES_MODULE,
            Sales_Config::FEATURE_DOCUMENT_CREDITS_MODULE,
        ]);
        $rights = $this->_getRights();

        foreach ([
            Sales_Acl_Rights::MANAGE_OFFERS,
            Sales_Acl_Rights::MANAGE_ORDERCONFIRMATIONS,
            Sales_Acl_Rights::MANAGE_INVOICES,
            Sales_Acl_Rights::MANAGE_CREDITS,
        ] as $right) {
            self::assertContains($right, $rights, $right . ' is the right of a document module');
        }
        // the rights of the legacy modules only
        self::assertNotContains(Sales_Acl_Rights::SET_INVOICE_NUMBER, $rights);
        self::assertNotContains(Sales_Acl_Rights::CHANGE_OC_NUMBER, $rights);
    }

    public function testRightsOfOneDocumentModule(): void
    {
        $this->_setFeatures([Sales_Config::FEATURE_DOCUMENT_DELIVERIES_MODULE]);
        $rights = $this->_getRights();

        self::assertContains(Sales_Acl_Rights::MANAGE_ORDERCONFIRMATIONS, $rights, 'deliveries need the right');
        self::assertNotContains(Sales_Acl_Rights::MANAGE_OFFERS, $rights);
        self::assertNotContains(Sales_Acl_Rights::MANAGE_INVOICES, $rights);
        self::assertNotContains(Sales_Acl_Rights::MANAGE_CREDITS, $rights);
    }

    public function testRightsOfTheLegacyModules(): void
    {
        $this->_setFeatures([
            Sales_Config::FEATURE_LEGACY_INVOICES_MODULE,
            Sales_Config::FEATURE_LEGACY_ORDERCONFIRMATIONS_MODULE,
        ]);
        $rights = $this->_getRights();

        self::assertContains(Sales_Acl_Rights::MANAGE_INVOICES, $rights);
        self::assertContains(Sales_Acl_Rights::SET_INVOICE_NUMBER, $rights);
        self::assertContains(Sales_Acl_Rights::MANAGE_ORDERCONFIRMATIONS, $rights);
        self::assertContains(Sales_Acl_Rights::CHANGE_OC_NUMBER, $rights);
        // credits are documents
        self::assertNotContains(Sales_Acl_Rights::MANAGE_CREDITS, $rights);
        self::assertNotContains(Sales_Acl_Rights::MANAGE_OFFERS, $rights);
    }

    /**
     * the legacy models are always configured: other models refer to them (e.g. of other apps) - their switches only
     * hide the modules, their rights and their relations
     */
    public function testLegacyModelsAreAlwaysConfigured(): void
    {
        $relatable = fn() => (new ReflectionProperty(Sales_Frontend_Json::class, '_relatableModels'))
            ->getValue(new Sales_Frontend_Json());
        foreach ([[], [
            Sales_Config::FEATURE_LEGACY_OFFERS_MODULE,
            Sales_Config::FEATURE_LEGACY_ORDERCONFIRMATIONS_MODULE,
            Sales_Config::FEATURE_LEGACY_INVOICES_MODULE,
        ]] as $features) {
            $this->_setFeatures($features);
            $models = array_keys((new Sales_Frontend_Json())->getModelsConfiguration());
            foreach (['Offer', 'OrderConfirmation', 'Invoice', 'InvoicePosition',
                         Sales_Model_Document_Offer::MODEL_NAME_PART] as $model) {
                self::assertContains($model, $models, $model . ' with the switches: ' . implode(', ', $features));
            }
        }

        $this->_setFeatures([]);
        self::assertEmpty(array_intersect([Sales_Model_Invoice::class, Sales_Model_Offer::class], $relatable()),
            'no relations to the legacy models without their switches');
        $this->_setFeatures([Sales_Config::FEATURE_LEGACY_INVOICES_MODULE]);
        self::assertContains(Sales_Model_Invoice::class, $relatable(),
            'relations to the legacy invoices with their switch');
    }

    public function testAutoInvoicesHaveTheirOwnSwitch(): void
    {
        $cli = new Sales_Frontend_Cli();
        $opts = new Zend_Console_Getopt('abp:');
        $opts->setArguments([]);

        // the legacy invoices don't enable the billing from contracts
        $this->_setFeatures([Sales_Config::FEATURE_LEGACY_INVOICES_MODULE]);
        self::assertFalse($cli->create_auto_invoices($opts), 'no auto invoices without the switch');
        self::assertSame(0, Sales_Controller_Invoice::getInstance()->createAutoInvoices()['created_count']);
        self::assertFalse((new Sales_Frontend_Cli())->removeUnbilledAutoInvoices());
    }

    public function testTimetrackerInvoicesHaveTheirOwnSwitch(): void
    {
        $invoice = $this->_createInvoice();

        foreach ([true, false] as $timetrackerInvoices) {
            // the module of the invoices doesn't matter
            $this->_setFeatures($timetrackerInvoices
                ? [Sales_Config::FEATURE_TIMETRACKER_INVOICES]
                : [Sales_Config::FEATURE_DOCUMENT_INVOICES_MODULE, Sales_Config::FEATURE_LEGACY_INVOICES_MODULE]);

            $timeaccount = Timetracker_Controller_Timeaccount::getInstance()->create(new Timetracker_Model_Timeaccount([
                'title' => Tinebase_Record_Abstract::generateUID(),
                'number' => Tinebase_Record_Abstract::generateUID(8),
                'invoice_id' => $invoice->getId(),
            ], true));
            $timesheet = Timetracker_Controller_Timesheet::getInstance()->create(new Timetracker_Model_Timesheet([
                'account_id' => Tinebase_Core::getUser()->getId(),
                'timeaccount_id' => $timeaccount->getId(),
                'description' => 'module switches',
                'duration' => 30,
                'start_date' => Tinebase_DateTime::now()->toString('Y-m-d'),
                'is_billable' => true,
            ], true));

            $timeaccount->status = Timetracker_Model_Timeaccount::STATUS_BILLED;
            Timetracker_Controller_Timeaccount::getInstance()->update($timeaccount);

            $timesheet = Timetracker_Controller_Timesheet::getInstance()->get($timesheet->getId());
            self::assertTrue((bool)$timesheet->is_cleared, 'the timesheet is cleared in both cases');
            $invoiceId = $timesheet->invoice_id instanceof Tinebase_Record_Interface ? $timesheet->invoice_id->getId()
                : $timesheet->invoice_id;
            self::assertSame($timetrackerInvoices ? $invoice->getId() : null, $invoiceId,
                'the invoice of the timeaccount only with the switch of the timetracker invoices');
        }
    }

    public function testTimetrackerFieldsOfTheInvoicesHaveTheSwitch(): void
    {
        foreach ([Timetracker_Model_Timesheet::class, Timetracker_Model_Timeaccount::class] as $model) {
            $field = $model::getConfiguration()->getFields()['invoice_id'];
            self::assertSame(Sales_Config::FEATURE_TIMETRACKER_INVOICES,
                $field[Tinebase_ModelConfiguration_Const::UI_CONFIG][Tinebase_ModelConfiguration_Const::UI_CONFIG_FEATURE]
                    [Tinebase_ModelConfiguration_Const::UI_CONFIG_FEATURE], $model);
        }
    }
}
