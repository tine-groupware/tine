<?php declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Sales
 * @subpackage  Setup
 * @license     http://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2024-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2025.11 (ONLY!)
 */

use Tinebase_Model_Filter_Abstract as TMFA;

class Sales_Setup_Update_18 extends Setup_Update_Abstract
{
    protected const RELEASE018_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE018_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE018_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE018_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE018_UPDATE004 = __CLASS__ . '::update004';
    protected const RELEASE018_UPDATE005 = __CLASS__ . '::update005';
    protected const RELEASE018_UPDATE006 = __CLASS__ . '::update006';
    protected const RELEASE018_UPDATE007 = __CLASS__ . '::update007';
    protected const RELEASE018_UPDATE008 = __CLASS__ . '::update008';
    protected const RELEASE018_UPDATE009 = __CLASS__ . '::update009';
    protected const RELEASE018_UPDATE010 = __CLASS__ . '::update010';
    protected const RELEASE018_UPDATE011 = __CLASS__ . '::update011';
    protected const RELEASE018_UPDATE012 = __CLASS__ . '::update012';
    protected const RELEASE018_UPDATE013 = __CLASS__ . '::update013';
    protected const RELEASE018_UPDATE014 = __CLASS__ . '::update014';
    protected const RELEASE018_UPDATE015 = __CLASS__ . '::update015';
    protected const RELEASE018_UPDATE016 = __CLASS__ . '::update016';
    protected const RELEASE018_UPDATE017 = __CLASS__ . '::update017';
    protected const RELEASE018_UPDATE018 = __CLASS__ . '::update018';

    protected const RELEASE018_UPDATE019 = __CLASS__ . '::update019';
    protected const RELEASE018_UPDATE020 = __CLASS__ . '::update020';
    protected const RELEASE018_UPDATE021 = __CLASS__ . '::update021';
    protected const RELEASE018_UPDATE022 = __CLASS__ . '::update022';
    protected const RELEASE018_UPDATE023 = __CLASS__ . '::update023';
    protected const RELEASE018_UPDATE024 = __CLASS__ . '::update024';
    protected const RELEASE018_UPDATE025 = __CLASS__ . '::update025';
    protected const RELEASE018_UPDATE026 = __CLASS__ . '::update026';
    protected const RELEASE018_UPDATE027 = __CLASS__ . '::update027';

    static protected $_allUpdates = [
        self::PRIO_TINEBASE_BEFORE_STRUCT   => [
            self::RELEASE018_UPDATE012          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update012',
            ],
        ],
        self::PRIO_TINEBASE_STRUCTURE       => [
            self::RELEASE018_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
        ],
        (self::PRIO_NORMAL_APP_STRUCTURE - 1) => [
            self::RELEASE018_UPDATE027          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update027',
            ],
        ],
        self::PRIO_NORMAL_APP_STRUCTURE     => [
            self::RELEASE018_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
            self::RELEASE018_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
            self::RELEASE018_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
            self::RELEASE018_UPDATE005          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update005',
            ],
            self::RELEASE018_UPDATE006          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update006',
            ],
            self::RELEASE018_UPDATE008          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update008',
            ],
            self::RELEASE018_UPDATE009          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update009',
            ],
            self::RELEASE018_UPDATE010          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update010',
            ],
            self::RELEASE018_UPDATE011          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update011',
            ],
            self::RELEASE018_UPDATE013          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update013',
            ],
            self::RELEASE018_UPDATE018          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update018',
            ],
            self::RELEASE018_UPDATE019          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update019',
            ],
            self::RELEASE018_UPDATE021          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update021',
            ],
            self::RELEASE018_UPDATE022          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update022',
            ],
            self::RELEASE018_UPDATE024          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update024',
            ],
            self::RELEASE018_UPDATE025          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update025',
            ],
            self::RELEASE018_UPDATE026          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update026',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE018_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE018_UPDATE007          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update007',
            ],
            self::RELEASE018_UPDATE014          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update014',
            ],
            self::RELEASE018_UPDATE015          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update015',
            ],
            self::RELEASE018_UPDATE016          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update016',
            ],
            self::RELEASE018_UPDATE017          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update017',
            ],
            self::RELEASE018_UPDATE020          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update020',
            ],
            self::RELEASE018_UPDATE023          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update023',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.0', self::RELEASE018_UPDATE000);
    }

    public function update001(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_Supplier::class,
        ]);

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.1', self::RELEASE018_UPDATE001);
    }

    public function update002(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_Supplier::class,
        ]);

        /** @var Tinebase_Record_Interface $model */
        foreach ([
                     Sales_Model_Supplier::class,
                 ] as $model) {
            foreach ([
                         'taxable' => 'standard',
                         'nonTaxable' => 'outsideTaxScope',
                         'export' => 'freeExportItem',
                     ] as $old => $new) {
                $this->_db->update(
                    SQL_TABLE_PREFIX . $model::getConfiguration()->getTableName(),
                    [Sales_Model_Customer::FLD_VAT_PROCEDURE => $new],
                    Sales_Model_Customer::FLD_VAT_PROCEDURE . ' = "' . $old . '"'
                );
            }
        }


        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.2', self::RELEASE018_UPDATE002);
    }

    public function update003(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_SalesTax::class,
        ]);

        $taxCtrl = Sales_Controller_Document_SalesTax::getInstance();
        $models = [
            Sales_Model_Document_Invoice::class,
            Sales_Model_Document_Offer::class,
            Sales_Model_Document_Order::class,
        ];
        foreach ($models as $model) {
            /** @var Tinebase_Controller_Record_Abstract $ctrl */
            $ctrl = Tinebase_Core::getApplicationInstance($model);
            foreach ($this->_db->query('SELECT id, ' . Sales_Model_Document_Abstract::FLD_SALES_TAX_BY_RATE . ' FROM ' . SQL_TABLE_PREFIX . $model::TABLE_NAME . ' WHERE ' . Sales_Model_Document_Abstract::FLD_SALES_TAX_BY_RATE . ' is not null')->fetchAll(\PDO::FETCH_COLUMN) as $idJson) {
                $id = $idJson[0];
                $json = $idJson[1];
                if (null !== ($taxRates = json_decode($json, true))) {
                    foreach ($taxRates as $row) {
                        $taxCtrl->create(new Sales_Model_Document_SalesTax([
                            Sales_Model_Document_SalesTax::FLD_DOCUMENT_TYPE => $model,
                            Sales_Model_Document_SalesTax::FLD_DOCUMENT_ID => $id,
                            Sales_Model_Document_SalesTax::FLD_TAX_RATE => $row[Sales_Model_Document_Abstract::TAX_RATE],
                            Sales_Model_Document_SalesTax::FLD_TAX_AMOUNT => $row[Sales_Model_Document_Abstract::TAX_SUM],
                            Sales_Model_Document_SalesTax::FLD_NET_AMOUNT => $row[Sales_Model_Document_Abstract::NET_SUM],
                            Sales_Model_Document_SalesTax::FLD_GROSS_AMOUNT => $row[Sales_Model_Document_Abstract::NET_SUM]
                                + $row[Sales_Model_Document_Abstract::TAX_SUM],
                        ]));
                    }
                }
            }
        }

        Setup_SchemaTool::updateSchema($models);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.3', self::RELEASE018_UPDATE003);
    }

    public function update004(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_DocumentPosition_Invoice::class,
            Sales_Model_DocumentPosition_Offer::class,
            Sales_Model_DocumentPosition_Order::class,
        ]);

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.4', self::RELEASE018_UPDATE004);
    }

    public function update005(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Product::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.5', self::RELEASE018_UPDATE005);
    }

    public function update006(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_PaymentReminder::class,
            Sales_Model_Document_PurchaseInvoice::class,
            Sales_Model_Document_Supplier::class,
            Sales_Model_DocumentPosition_PurchaseInvoice::class,
            Sales_Model_Supplier::class,
        ]);

        Tinebase_Controller_EvaluationDimension::addModelsToDimension(Tinebase_Model_EvaluationDimension::COST_CENTER, [
            Sales_Model_Document_PurchaseInvoice::class,
            Sales_Model_DocumentPosition_PurchaseInvoice::class,
        ]);
        Tinebase_Controller_EvaluationDimension::addModelsToDimension(Tinebase_Model_EvaluationDimension::COST_BEARER, [
            Sales_Model_Document_PurchaseInvoice::class,
            Sales_Model_DocumentPosition_PurchaseInvoice::class,
        ]);

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.6', self::RELEASE018_UPDATE006);
    }

    public function update007(): void
    {
        $piCtrl = Sales_Controller_Document_PurchaseInvoice::getInstance();
        $refProp = new ReflectionProperty(Sales_Controller_Document_PurchaseInvoice::class, '_skipSetModlog');
        $refProp->setValue($piCtrl, true);
        $raii = new Tinebase_RAII(fn() => $refProp->setValue($piCtrl, false));
        $recAttachmentCtrl = Tinebase_FileSystem_RecordAttachments::getInstance();

        foreach (Sales_Controller_PurchaseInvoice::getInstance()->getAll()->sort(fn($a, $b) => $a->date && $b->date ? $a->date->compare($b->date) : -1) as $oldPI) {
            $oldPI->relations = Tinebase_Relations::getInstance()->getRelations(Sales_Model_PurchaseInvoice::class, 'Sql', $oldPI->getId());

            $newPI = $piCtrl->create(new Sales_Model_Document_PurchaseInvoice([
                Sales_Model_Document_PurchaseInvoice::FLD_EXTERNAL_INVOICE_NUMBER => $oldPI->number,
                Sales_Model_Document_PurchaseInvoice::FLD_PURCHASE_INVOICE_STATUS => $oldPI->payed_at ? Sales_Model_Document_PurchaseInvoice::STATUS_PAID :
                    Sales_Model_Document_PurchaseInvoice::STATUS_APPROVAL_REQUESTED,
                Sales_Model_Document_PurchaseInvoice::FLD_DESCRIPTION => $oldPI->description,
                Sales_Model_Document_PurchaseInvoice::FLD_DOCUMENT_DATE => $oldPI->date,
                Sales_Model_Document_PurchaseInvoice::FLD_DUE_AT => $oldPI->due_at,
                Sales_Model_Document_PurchaseInvoice::FLD_PAYMENT_TERMS => $oldPI->due_in,
                Sales_Model_Document_PurchaseInvoice::FLD_PAY_AT => $oldPI->pay_at,
                Sales_Model_Document_PurchaseInvoice::FLD_PAID_AT => $oldPI->payed_at,
                Sales_Model_Document_PurchaseInvoice::FLD_OVER_DUE_AT => $oldPI->overdue_at,
                Sales_Model_Document_PurchaseInvoice::FLD_DOCUMENT_CURRENCY => 'EUR',
                Sales_Model_Document_PurchaseInvoice::FLD_INVOICE_DISCOUNT_PERCENTAGE => 0,
                Sales_Model_Document_PurchaseInvoice::FLD_INVOICE_DISCOUNT_SUM => 0,
                Sales_Model_Document_PurchaseInvoice::FLD_NET_SUM => $oldPI->price_net + $oldPI->price_gross2,
                Sales_Model_Document_PurchaseInvoice::FLD_POSITIONS_NET_SUM => $oldPI->price_net + $oldPI->price_gross2,
                Sales_Model_Document_PurchaseInvoice::FLD_POSITIONS_GROSS_SUM => $oldPI->price_gross + $oldPI->price_gross2,
                Sales_Model_Document_PurchaseInvoice::FLD_POSITIONS_DISCOUNT_SUM => 0,
                Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX => $oldPI->price_tax,
                Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE => array_merge([[
                    Sales_Model_Document_SalesTax::FLD_TAX_RATE => ($salesTax = ($oldPI->sales_tax ?? 0)),
                    Sales_Model_Document_SalesTax::FLD_TAX_AMOUNT => $oldPI->price_tax,
                    Sales_Model_Document_SalesTax::FLD_NET_AMOUNT => $oldPI->price_net + ($salesTax > 0 ? 0 : $oldPI->price_gross2),
                    Sales_Model_Document_SalesTax::FLD_GROSS_AMOUNT => $oldPI->price_gross + ($salesTax > 0 ? 0 : $oldPI->price_gross2),
                ]], $oldPI->price_gross2 && $salesTax > 0 ? [[
                    Sales_Model_Document_SalesTax::FLD_TAX_RATE => 0,
                    Sales_Model_Document_SalesTax::FLD_TAX_AMOUNT => 0,
                    Sales_Model_Document_SalesTax::FLD_NET_AMOUNT => $oldPI->price_gross2,
                    Sales_Model_Document_SalesTax::FLD_GROSS_AMOUNT => $oldPI->price_gross2,
                ]] : []),
                Sales_Model_Document_PurchaseInvoice::FLD_GROSS_SUM => $oldPI->price_total,
                Sales_Model_Document_PurchaseInvoice::FLD_PAID_AMOUNT => $oldPI->price_total,
                Sales_Model_Document_PurchaseInvoice::FLD_APPROVER => $oldPI->relations->find('type', 'APPROVER')?->related_record->account_id ?: null,
                Sales_Model_Document_PurchaseInvoice::FLD_SUPPLIER_ID => $oldPI->relations->find('type', 'SUPPLIER')?->related_record,
                Sales_Model_Document_PurchaseInvoice::FLD_XPROPS => ['migration_src_id' => $oldPI->getId()],
                Sales_Model_Document_PurchaseInvoice::FLD_PAYMENT_MEANS_USED  => $oldPI->payment_method,
                Sales_Model_Document_PurchaseInvoice::FLD_PAYMENT_REMINDERS => new Tinebase_Record_RecordSet(Sales_Model_Document_PaymentReminder::class, $oldPI->dunned_at ? [
                    new Sales_Model_Document_PaymentReminder([
                        Sales_Model_Document_PaymentReminder::FLD_DATE => $oldPI->dunned_at,
                        Sales_Model_Document_PaymentReminder::FLD_FEE => 0.0,
                        Sales_Model_Document_PaymentReminder::FLD_OUTSTANDING_AMOUNT => $oldPI->price_total,
                    ], true),
                ] : []),
                Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER => $oldPI->{Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER},
                Sales_Model_Document_PurchaseInvoice::FLD_LAST_DATEV_SEND_DATE => $oldPI->last_datev_send_date,

                'created_by' => $oldPI->getIdFromProperty('created_by'),
                'creation_time' => $oldPI->creation_time,
                'last_modified_by' => $oldPI->getIdFromProperty('last_modified_by'),
                'last_modified_time' => $oldPI->last_modified_time,
                'seq' => 1,
            ]));

            $oldPath = $recAttachmentCtrl->getRecordAttachmentPath($oldPI) . '/';
            $newPath = $recAttachmentCtrl->getRecordAttachmentPath($newPI, true) . '/';
            foreach ($recAttachmentCtrl->getRecordAttachments($oldPI) as $recAttachment) {
                Tinebase_FileSystem::getInstance()->copy($oldPath . $recAttachment->name, $newPath . $recAttachment->name);
            }

        }

        Sales_Setup_Initialize::createDefaultFavoritesDocPurchaseInvoice();

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.7', self::RELEASE018_UPDATE007);

        unset($raii);
    }

    public function update008(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_Supplier::class
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.8', self::RELEASE018_UPDATE008);
    }

    public function update009(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_Address::class,
            Sales_Model_Document_Address::class,
            Sales_Model_Document_SupplierAddress::class,
        ]);

        $supplierIds = Sales_Controller_Supplier::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Supplier::class, [
                [TMFA::FIELD => 'is_deleted', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => Tinebase_Model_Filter_Bool::VALUE_NOTSET],
            ]), _onlyIds: true);
        if (!empty($supplierIds)) {
            $db = $this->getDb();
            $db->query('UPDATE ' . $db->quoteIdentifier(SQL_TABLE_PREFIX . Sales_Model_Address::TABLE_NAME) . 'SET '
                . Sales_Model_Address::FLD_SUPPLIER_ID . ' = ' . Sales_Model_Address::FLD_CUSTOMER_ID . ' WHERE ' . Sales_Model_Address::FLD_CUSTOMER_ID . ($quotedIds = $db->quoteInto(' IN (?)', $supplierIds)));
            $db->query('UPDATE ' . $db->quoteIdentifier(SQL_TABLE_PREFIX . Sales_Model_Address::TABLE_NAME) . 'SET '
                . Sales_Model_Address::FLD_CUSTOMER_ID . ' = NULL WHERE ' . Sales_Model_Address::FLD_SUPPLIER_ID . $quotedIds);
        }

        $documentSuppliers = Sales_Controller_Document_Supplier::getInstance()->getAll();
        Tinebase_Record_Expander::expandRecords($documentSuppliers);
        foreach ($documentSuppliers as $documentSupplier) {
            if (null === $documentSupplier->{Sales_Model_Document_Supplier::FLD_ORIGINAL_ID} || null !== $documentSupplier->postal_id) {
                continue;
            }
            if (null !== ($adr = Sales_Controller_Supplier::getInstance()->get($documentSupplier->{Sales_Model_Document_Supplier::FLD_ORIGINAL_ID})->postal_id)) {
                $documentSupplier->postal_id = $adr;
                Sales_Controller_Document_Supplier::getInstance()->update($documentSupplier);
            }
        }

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.9', self::RELEASE018_UPDATE009);
    }

    public function update010(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Supplier::class,
            Sales_Model_Contract::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.10', self::RELEASE018_UPDATE010);
    }

    public function update011(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_Delivery::class,
            Sales_Model_Document_Invoice::class,
            Sales_Model_Document_Offer::class,
            Sales_Model_Document_Order::class,
            Sales_Model_Document_PurchaseInvoice::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.11', self::RELEASE018_UPDATE011);
    }

    public function update012(): void
    {
        $db = $this->getDb();
        foreach ([
                    Sales_Model_Document_Delivery::TABLE_NAME,
                    Sales_Model_Document_Invoice::TABLE_NAME,
                    Sales_Model_Document_Order::TABLE_NAME,
                    Sales_Model_Document_PurchaseInvoice::TABLE_NAME,
                 ] as $tableName) {
            $tableName = SQL_TABLE_PREFIX . $tableName;
            if ($db->query('SHOW TABLES LIKE "' . $tableName . '"')->rowCount() > 0) {
                $db->query('ALTER TABLE ' . $tableName . ' RENAME COLUMN reversal_status TO reversed_status');
            }
        }

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.12', self::RELEASE018_UPDATE012);
    }

    public function update013(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_Delivery::class,
            Sales_Model_Document_Invoice::class,
            Sales_Model_Document_Offer::class,
            Sales_Model_Document_Order::class,
            Sales_Model_Document_PurchaseInvoice::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.13', self::RELEASE018_UPDATE013);
    }

    public function update014(): void
    {
        $db = $this->getDb();
        /** @var Sales_Model_Document_Abstract $doc */
        foreach ([
                     Sales_Model_Document_Delivery::class,
                     Sales_Model_Document_Invoice::class,
                     Sales_Model_Document_Order::class,
                     Sales_Model_Document_PurchaseInvoice::class,
                 ] as $doc) {
            /** @phpstan-ignore-next-line */
            $tableName = SQL_TABLE_PREFIX . $doc::TABLE_NAME;
            $db->update($tableName, [
                $doc::getStatusField() => Sales_Model_Document_Abstract::STATUS_COMPLETED,
                Sales_Model_Document_Abstract::FLD_REVERSAL => 1,
            ], $doc::getStatusField() . ' = "REVERSAL"');
        }

        $db->update(SQL_TABLE_PREFIX . Sales_Model_Document_Order::TABLE_NAME, [
            Sales_Model_Document_Order::getStatusField() => Sales_Model_Document_Abstract::STATUS_COMPLETED,
        ], Sales_Model_Document_Order::getStatusField() . ' = "DONE"');

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.14', self::RELEASE018_UPDATE014);
    }

    public function update015(): void
    {
        if ($filter = Tinebase_PersistentFilter::getInstance()->search(new Tinebase_Model_PersistentFilterFilter([
                    [TMFA::FIELD => 'application_id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => Tinebase_Application::getInstance()->getApplicationByName(Sales_Config::APP_NAME)->getId()],
                    [TMFA::FIELD => 'account_id', TMFA::OPERATOR => 'isnull', TMFA::VALUE => true],
                    [TMFA::FIELD => 'name', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => 'Unpaid Purchase Invoices'],
                ]))->getFirstRecord()) {
            $filter->filters->addFilter($filter->filters->createFilter(
                Sales_Model_Document_PurchaseInvoice::FLD_PURCHASE_INVOICE_STATUS,
                TMFA::OPERATOR_NOT,
                Sales_Model_Document_PurchaseInvoice::STATUS_COMPLETED
            ));

            Tinebase_PersistentFilter::getInstance()->update($filter);
        }

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.15', self::RELEASE018_UPDATE015);
    }

    public function update016(): void
    {
        $this->getDb()->update(Tinebase_PersistentFilter::getInstance()->getBackend()->getPrefixedTableName(), [
            'filters' => new Zend_Db_Expr('REPLACE(`filters`, \'"field":"reversal_status"\', \'"field":"reversed_status"\')'),
        ], '`model` LIKE "Sales_Model_Document_%"');

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.16', self::RELEASE018_UPDATE016);
    }

    public function update017(): void
    {
        $this->getDb()->update(Tinebase_PersistentFilter::getInstance()->getBackend()->getPrefixedTableName(), [
                'is_deleted' => 1,
                'deleted_time' => new Zend_Db_Expr('NOW()'),
            ], '`filters` LIKE "Sales_Model_Document_%" and is_deleted=0');
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.17', self::RELEASE018_UPDATE017);
    }

    public function update018(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Boilerplate::class,
            Sales_Model_Document_Boilerplate::class,
        ]);

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.18', self::RELEASE018_UPDATE018);
    }

    public function update019(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_DocumentPosition_Credit::class,
            Sales_Model_Document_Credit::class,
        ]);

        Tinebase_Controller_EvaluationDimension::addModelsToDimension(Tinebase_Model_EvaluationDimension::COST_CENTER, [
            Sales_Model_Document_Credit::class,
            Sales_Model_DocumentPosition_Credit::class,
        ]);
        Tinebase_Controller_EvaluationDimension::addModelsToDimension(Tinebase_Model_EvaluationDimension::COST_BEARER, [
            Sales_Model_Document_Credit::class,
            Sales_Model_DocumentPosition_Credit::class,
        ]);
        
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.19', self::RELEASE018_UPDATE019);
    }

    public function update020(): void
    {
        Sales_Controller_Boilerplate::getInstance()->create(new Sales_Model_Boilerplate([
            Sales_Model_Boilerplate::FLD_IS_DEFAULT => true,
            Sales_Model_Boilerplate::FLD_LANGUAGE => 'de',
            Sales_Model_Boilerplate::FLD_MODEL => Sales_Model_Document_Credit::class,
            Sales_Model_Boilerplate::FLD_NAME => 'Pretext',
            Sales_Model_Boilerplate::FLD_BOILERPLATE => 'Sehr geehrte Damen und Herren,

für die von Ihnen erbrachte Leistung erteilen wir folgende Gutschrift:',
        ]));
        Sales_Controller_Boilerplate::getInstance()->create(new Sales_Model_Boilerplate([
            Sales_Model_Boilerplate::FLD_IS_DEFAULT => true,
            Sales_Model_Boilerplate::FLD_LANGUAGE => 'de',
            Sales_Model_Boilerplate::FLD_MODEL => Sales_Model_Document_Credit::class,
            Sales_Model_Boilerplate::FLD_NAME => 'Posttext',
            Sales_Model_Boilerplate::FLD_BOILERPLATE => 'Der Betrag wird auf Ihr Konto überwiesen.
Für Rückfragen stehen wir Ihnen selbstverständlich zur Verfügung.

Mit freundlichen Grüßen
Ihr tine Team',
        ]));
        Sales_Controller_Boilerplate::getInstance()->create(new Sales_Model_Boilerplate([
            Sales_Model_Boilerplate::FLD_IS_DEFAULT => true,
            Sales_Model_Boilerplate::FLD_LANGUAGE => 'en',
            Sales_Model_Boilerplate::FLD_MODEL => Sales_Model_Document_Credit::class,
            Sales_Model_Boilerplate::FLD_NAME => 'Pretext',
            Sales_Model_Boilerplate::FLD_BOILERPLATE => 'Dear Sir or Madam,

we are issuing the following credit note for the services you have provided:',
        ]));
        Sales_Controller_Boilerplate::getInstance()->create(new Sales_Model_Boilerplate([
            Sales_Model_Boilerplate::FLD_IS_DEFAULT => true,
            Sales_Model_Boilerplate::FLD_LANGUAGE => 'en',
            Sales_Model_Boilerplate::FLD_MODEL => Sales_Model_Document_Credit::class,
            Sales_Model_Boilerplate::FLD_NAME => 'Posttext',
            Sales_Model_Boilerplate::FLD_BOILERPLATE => 'The amount will be transferred to your account.
For questions and further information, we are available at any time.

With kind regards
Your tine Team',
        ]));
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.20', self::RELEASE018_UPDATE020);
    }

    public function update021(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_Offer::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.21', self::RELEASE018_UPDATE021);
    }

    public function update022(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_EDocument_XRechnungElement::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.22', self::RELEASE018_UPDATE022);
    }

    public function update023(): void
    {
        Sales_Setup_Initialize::initializeEDocumentXRechnungElement();

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.23', self::RELEASE018_UPDATE023);
    }

    public function update024(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_Invoice::class,
        ]);

        $invoiceCtrl = Sales_Controller_Document_Invoice::getInstance();
        $raii = new Tinebase_RAII($invoiceCtrl->assertPublicUsage());
        $twigTemplates = [];

        /** @var Sales_Model_Document_Invoice $invoice */
        foreach ($invoiceCtrl->getAll() as $invoice) {
            if ($invoice->isBooked()) {
                $twigTemplate = $twigTemplates[$invoice->{Sales_Model_Document_Invoice::FLD_DOCUMENT_LANGUAGE}] ??
                    $twigTemplates[$invoice->{Sales_Model_Document_Invoice::FLD_DOCUMENT_LANGUAGE}] =
                        (new Tinebase_Twig(($local = new Zend_Locale($invoice->{Sales_Model_Document_Invoice::FLD_DOCUMENT_LANGUAGE})), Tinebase_Translation::getTranslation(Sales_Config::APP_NAME, $local)))
                            ->getEnvironment()
                            ->createTemplate(Sales_Config::getInstance()->{Sales_Config::PAYMENT_MEANS_ID_TMPL});

                $this->getDb()->update(SQL_TABLE_PREFIX . Sales_Model_Document_Invoice::TABLE_NAME, [
                    Sales_Model_Document_Invoice::FLD_REMITTANCE_INFORMATION => $twigTemplate->render(['invoice' => $invoice]),
                ], $this->getDb()->quoteInto('id = ?', $invoice->getId()));
            } else {
                $this->getDb()->update(SQL_TABLE_PREFIX . Sales_Model_Document_Invoice::TABLE_NAME, [
                    Sales_Model_Document_Invoice::FLD_REMITTANCE_INFORMATION => Sales_Config::getInstance()->{Sales_Config::PAYMENT_MEANS_ID_TMPL},
                ], $this->getDb()->quoteInto('id = ?', $invoice->getId()));
            }
        }

        unset($raii);

        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.24', self::RELEASE018_UPDATE024);
    }

    public function update025(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_Offer::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.25', self::RELEASE018_UPDATE025);
    }

    public function update026(): void
    {
        Setup_SchemaTool::updateSchema([
            Sales_Model_Document_PurchaseInvoice::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.26', self::RELEASE018_UPDATE026);
    }

    public function update027(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        $db = $this->getDb();

        foreach ([Sales_Model_DocumentPosition_Credit::TABLE_NAME,
                     Sales_Model_DocumentPosition_Delivery::TABLE_NAME,
                     Sales_Model_DocumentPosition_Invoice::TABLE_NAME,
                     Sales_Model_DocumentPosition_Offer::TABLE_NAME,
                     Sales_Model_DocumentPosition_Order::TABLE_NAME,
                     Sales_Model_DocumentPosition_PurchaseInvoice::TABLE_NAME,] as $table) {
            $db->update(SQL_TABLE_PREFIX . $table, [Sales_Model_DocumentPosition_Abstract::FLD_GROUPING => ''], $db->quoteIdentifier(Sales_Model_DocumentPosition_Abstract::FLD_GROUPING) . ' IS NULL');
        }

        Setup_SchemaTool::updateSchema([
            Sales_Model_DocumentPosition_Credit::class,
            Sales_Model_DocumentPosition_Delivery::class,
            Sales_Model_DocumentPosition_Invoice::class,
            Sales_Model_DocumentPosition_Offer::class,
            Sales_Model_DocumentPosition_Order::class,
            Sales_Model_DocumentPosition_PurchaseInvoice::class,
        ]);
        $this->addApplicationUpdate(Sales_Config::APP_NAME, '18.27', self::RELEASE018_UPDATE027);
    }
}
