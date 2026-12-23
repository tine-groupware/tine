<?php
/**
 * customer controller for Sales application
 * 
 * @package     Sales
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * @copyright   Copyright (c) 2013-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * customer controller class for Sales application
 * 
 * @package     Sales
 * @subpackage  Controller
 */
class Sales_Controller_Invoice extends Sales_Controller_NumberableAbstract
{
    /** @use Tinebase_Controller_SingletonTrait<Sales_Controller_Invoice> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * shared tags of auto invoice positions: to check by hand / quantity filled from the billables of a product
     */
    public const CHECK_TAG = 'kontrollieren';
    public const AUTO_FILLED_TAG = 'auto filled';

    protected $_cachedProducts = NULL;
    
    /**
     * the contract which is handled by _createAutoInvoicesForContract
     * 
     * @var Sales_Model_Contract
     */
    protected $_currentBillingContract = NULL;
    
    /**
     * the date which is used in _createAutoInvoicesForContract
     * 
     * @var Tinebase_DateTime
     */
    protected $_currentBillingDate = NULL;
    
    /**
     * the costcenter of the contract which is handled by _createAutoInvoicesForContract
     * 
     * @var Tinebase_Model_EvaluationDimensionItem
     */
    protected $_currentBillingCostCenter = NULL;
    
    /**
     * the customer of the contract which is handled by _createAutoInvoicesForContract
     *
     * @var Sales_Model_Customer
     */
    protected $_currentBillingCustomer = NULL;
    
    /**
     * the date of the month that needs to be billed next for the current contract
     * 
     * @var Tinebase_DateTime
     */
    protected $_currentMonthToBill = NULL;
    /**
     * holds the limit the iterator should have
     * 
     * @var integer
     */
    protected $_autoInvoiceIterationLimit = 25;
    
    /**
     * the number gets prefixed zeros until this amount of chars is reached
     * 
     * @var integer
     */
    protected $_numberZerofill = 5;
    
    /**
     * the prefix for the invoice
     * 
     * @var string
     */
    protected $_numberPrefix = 'R-';
    
    /**
     * holds the ids of all created invoices
     * 
     * @var array
     */
    protected $_autoInvoiceIterationResults = NULL;

    /**
     * holds the records of all created invoices
     *
     * @var array
     */
    protected $_autoInvoiceIterationDetailResults = NULL;

    /**
     * holds the failures caught on a run
     * 
     * @var array
     */
    protected $_autoInvoiceIterationFailures = NULL;
    
    /**
     * the constructor
     *
     * don't use the constructor. use the singleton 
     */
    protected function __construct()
    {
        $this->_applicationName = 'Sales';
        $this->_backend = new Sales_Backend_Invoice();
        $this->_modelName = 'Sales_Model_Invoice';
        $this->_doContainerACLChecks = FALSE;
        $this->_cachedProducts = new Tinebase_Record_RecordSet('Sales_Model_Product');
        // TODO this should be done automatically if model has customfields (hasCustomFields)
        $this->_resolveCustomFields = true;
    }

    /**
     * processAutoInvoiceIteration
     * 
     * @param Tinebase_Record_RecordSet $contracts
     * @param Tinebase_DateTime $currentDate
     * @param boolean $merge
     */
    public function processAutoInvoiceIteration($contracts, $currentDate, $merge)
    {
        Timetracker_Controller_Timeaccount::getInstance()->resolveCustomfields(FALSE);
        Timetracker_Controller_Timesheet::getInstance()->resolveCustomfields(FALSE);
        
        Sales_Controller_Contract::getInstance()->resolveCustomfields(FALSE);
        Sales_Controller_Contract::getInstance()->setHandleDependentRecords(FALSE);
        Sales_Controller_ProductAggregate::getInstance()->resolveCustomfields(FALSE);
        
        foreach ($contracts as $contract) {
            
            $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
            
            try {
                $this->_createAutoInvoicesForContract($contract, clone $currentDate, $merge);
                Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);
            } catch (Exception $e) {
                Tinebase_TransactionManager::getInstance()->rollBack();
                
                $failure = 'Could not create auto invoice for contract "' . $contract->title . '" Exception: ' . $e->getCode() . ' has been thrown: "' . $e->getMessage() . '".';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Exception::log($e, FALSE);
            }
        }
        
        Sales_Controller_Contract::getInstance()->setHandleDependentRecords(TRUE);
        Sales_Controller_Contract::getInstance()->resolveCustomfields(TRUE);
        Sales_Controller_ProductAggregate::getInstance()->resolveCustomfields(TRUE);
        
        Timetracker_Controller_Timeaccount::getInstance()->resolveCustomfields(TRUE);
        Timetracker_Controller_Timesheet::getInstance()->resolveCustomfields(TRUE);
    }
    
    /**
     * relation defaults
     * 
     * @return array
     */
    protected function _getRelationDefaults()
    {
        return array(
            'own_model'              => 'Sales_Model_Invoice',
            'own_backend'            => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'own_id'                 => NULL,
            'related_degree'         => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_backend'        => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'type'                   => 'INVOICE_ITEM'
        );
    }
    
    /**
     * finds the costcenter of $this->_currentContract
     */
    protected function _findCurrentCostCenter(): ?Tinebase_Model_EvaluationDimensionItem
    {
        if ($this->_currentBillingContract->eval_dim_cost_center && !$this->_currentBillingContract->eval_dim_cost_center instanceof Tinebase_Model_EvaluationDimensionItem) {
            $this->_currentBillingContract->eval_dim_cost_center = Tinebase_Controller_EvaluationDimensionItem::getInstance()->get($this->_currentBillingContract->eval_dim_cost_center);
        }
        $this->_currentBillingCostCenter = $this->_currentBillingContract->eval_dim_cost_center;

        return $this->_currentBillingCostCenter;
    }
    
    /**
     * finds the customer of $this->_currentContract
     * 
     * @return Sales_Model_Customer|NULL
     */
    protected function _findCurrentCustomer()
    {
        $this->_currentBillingCustomer = NULL;
            
        foreach ($this->_currentBillingContract->relations as $relation) {
            if ($relation->type == 'CUSTOMER' && $relation->related_model == 'Sales_Model_Customer') {
                $this->_currentBillingCustomer = $relation->related_record;
                Tinebase_Record_Expander::expandRecord($this->_currentBillingCustomer);
                break;
            }
        }

        return $this->_currentBillingCustomer;
    }

    /**
     * @param Sales_Model_Invoice $invoice
     *
     * @return NULL|Sales_Model_Customer
     */
    protected function _getCustomerFromInvoiceRelations(Sales_Model_Invoice $invoice) {
       if (null === $invoice->relations) {
           return null;
       }

       $customers = $invoice->relations->filter('type', 'CUSTOMER');
       
       return count($customers) > 0 ? $customers->getFirstRecord()->related_record : null;
    }
    
    /**
     * validates $this->_currentContract and sets $this->_current...
     * 
     * @param Sales_Model_Contract
     * @return boolean
     */
    protected function _validateContract(Sales_Model_Contract $contract)
    {
        $this->_currentBillingContract = $contract;
        
        $this->_findCurrentCostCenter();
        $this->_findCurrentCustomer();
        
        // find address, otherwise do not bill this contract
        if (! $contract->billing_address_id) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                $failure = 'Could not create auto invoice for contract "' . $contract->number . '", because no billing address could be found!';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' ' . $failure);
            }
            
            $this->_currentBillingContract = NULL;
        }
        
        if (! $this->_currentBillingCostCenter) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                $failure = 'Could not create auto invoice for contract "' . $contract->number . '", because no costcenter could be found!';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' ' . $failure);
            }
            
            $this->_currentBillingContract = NULL;
        }
        
        if (! $this->_currentBillingCustomer) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                $failure = 'Could not create auto invoice for contract "' . $contract->number . '", because no customer could be found!';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' ' . $failure);
            }
            
            $this->_currentBillingContract = NULL;
        }

        if(! $contract->start_date) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                $failure = 'Could not create auto invoice for contract "' . $contract->number . '", because no start date is set!';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' ' . $failure);
            }

            $this->_currentBillingContract = NULL;
        }
        
        return ($this->_currentBillingContract != NULL);
    }
    
    /**
     * finds product aggregates for $this->_currentBillingContract
     * 
     * @return Tinebase_Record_RecordSet
     */
    protected function _findProductAggregates()
    {
        $filter = new Sales_Model_ProductAggregateFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(
                array('field' => 'contract_id', 'operator' => 'equals', 'value' => $this->_currentBillingContract->getId())
        ));
        
        return Sales_Controller_ProductAggregate::getInstance()->search($filter);
    }
    
    /**
     * fire event to allow other applications do some work before billing
     */
    protected function _firePrebillEvent()
    {
        $event = new Sales_Event_BeforeBillContract();
        $event->contract = $this->_currentBillingContract;
        $event->date     = $this->_currentBillingDate;
        
        Tinebase_Event::fireEvent($event);
    }
    
    /**
     * prepares the relations and finds all billable accountables for the invoice
     * 
     * @param Tinebase_Record_RecordSet $productAggregates
     * @return array
     */
    protected function _prepareInvoiceRelationsAndFindBillableAccountables($productAggregates)
    {
        $modelsToBill = array();
        $billedRelations = array();
        $simpleProductsToBill = array();
        $modelsToSkip = array();
        // this holds all relations for the invoice
        $relations            = array();
        $billableAccountables = array();

        
        // iterate product aggregates to get the billing definition for the models
        foreach ($productAggregates as $productAggregate) {
            // is null, if this is the first time to bill the product aggregate
            $lastBilled = $productAggregate->last_autobill == NULL ? NULL : clone $productAggregate->last_autobill;
            $productEnded = false;
            $endDate = NULL;
            
            if (NULL != $productAggregate->end_date)
                $endDate = clone $productAggregate->end_date;
            if ($this->_currentBillingContract->end_date != NULL && (NULL === $endDate || $endDate->isLater($this->_currentBillingContract->end_date)))
                $endDate = clone $this->_currentBillingContract->end_date;
            
            // if the product has been billed already, add the interval
            if ($lastBilled) {
                $nextBill = $lastBilled;
                $nextBill->setDate($nextBill->format('Y'), $nextBill->format('m'), 1);
                $nextBill->addMonth($productAggregate->interval);
                if (NULL !== $endDate && $endDate->isEarlier($nextBill)) {
                    if ($productAggregate->billing_point == 'end') {
                        if ($productAggregate->last_autobill->isEarlier($endDate)) {
                            // ok, fix nextBill to be close to endDate
                            $nextBill = $endDate;
                            $nextBill->setDate($nextBill->format('Y'), $nextBill->format('m'), 1);
                            $nextBill->addMonth(1);
                        } else {
                            // not ok, ignore
                            $productEnded = true;
                        }
                    } else {
                        // not ok, ignore
                        $productEnded = true;
                    }
                }
            } else {
                // it hasn't been billed already
                if (NULL != $productAggregate->start_date && $productAggregate->start_date->isLaterOrEquals($this->_currentBillingContract->start_date)) {
                    $nextBill = clone $productAggregate->start_date;
                } else {
                    $nextBill = clone $this->_currentBillingContract->start_date;
                }
                $nextBill->setDate($nextBill->format('Y'), $nextBill->format('m'), 1);
                
                // add interval, if the billing point is at the end of the interval
                if ($productAggregate->billing_point == 'end') {
                    $nextBill->addMonth($productAggregate->interval);
                    if (NULL !== $endDate && $endDate->isEarlier($nextBill))
                    {
                        // ok, fix nextBill to be close to endDate
                        $nextBill = $endDate;
                        $nextBill->setDate($nextBill->format('Y'), $nextBill->format('m'), 1);
                        $nextBill->addMonth(1);
                    }
                }
            }
            
            $nextBill->setTime(0,0,0);
            
            $product = $this->_cachedProducts->getById($productAggregate->product_id);
            if (! $product) {
                $product = Sales_Controller_Product::getInstance()->get($productAggregate->product_id);
                $this->_cachedProducts->addRecord($product);
            }
            
            // find out if this model has to be billed or skipped
            if (! $productEnded && $this->_currentMonthToBill->isLaterOrEquals($nextBill)) {
                if (($product->accountable == 'Sales_Model_Product') || ($product->accountable == '')) {
                    $simpleProductsToBill[] = array('pa' => $productAggregate, 'ac' => $productAggregate);
                } else {

                    if ($productAggregate->json_attributes && isset($productAggregate->json_attributes['assignedAccountables']) &&
                        is_array($productAggregate->json_attributes['assignedAccountables']) && count($productAggregate->json_attributes['assignedAccountables'])) {

                        foreach ($productAggregate->json_attributes['assignedAccountables'] as $relation) {
                            $cRelation = $this->_currentBillingContract->relations
                                ->filter('related_id', $relation['id'])->find('related_model', $relation['model']);
                            if (null !== $cRelation) {
                                $billedRelations[$cRelation->getId()] = true;
                                $record = $cRelation->related_record;
                            } else {
                                $controller = Tinebase_Core::getApplicationInstance($relation['model']);
                                $record = $controller->get($relation['id']);
                            }

                            $relations[] = array_merge(array(
                                'related_model'  => $relation['model'],
                                'related_id'     => $relation['id'],
                                'related_record' => $record->toArray(),
                            ), $this->_getRelationDefaults());

                            $billableAccountables[] = array(
                                'ac' => $record,
                                'pa' => $productAggregate
                            );
                        }
                    } else {
                        $modelsToBill[$product->accountable] = $productAggregate;
                    }
                }
            } else {
                $modelsToSkip[] = $product->accountable;
            }
        }
        

        
        // iterate relations, look for accountables, prepare relations
        foreach ($this->_currentBillingContract->relations as $relation) {
            if (isset($billedRelations[$relation->id]) ||
                    !$relation->related_record instanceof Tinebase_Record_Interface) {
                continue;
            }
            // use productaggregate definition, if it has been found
            if (isset($modelsToBill[$relation->related_model]) && (! in_array($relation->related_model, $modelsToSkip))) {
                $relations[] = array_merge(array(
                    'related_model'  => $relation->related_model,
                    'related_id'     => $relation->related_id,
                    'related_record' => $relation->related_record->toArray(),
                ), $this->_getRelationDefaults());

                $billableAccountables[] = array(
                    'ac' => $relation->related_record,
                    'pa' => $modelsToBill[$relation->related_model]
                );

                if (Timetracker_Model_Timeaccount::class === $relation->related_model && ($modelsToBill[Timetracker_Model_TimeaccountNotBillable::class] ?? false)) {
                    $billableAccountables[] = array(
                        'ac' => new Timetracker_Model_TimeaccountNotBillable($relation->related_record->toArray()),
                        'pa' => $modelsToBill[Timetracker_Model_TimeaccountNotBillable::class]
                    );
                }
        
            } elseif ((! in_array($relation->related_model, $modelsToSkip)) && in_array('Sales_Model_Accountable_Interface', class_implements($relation->related_model))) {
                // no product aggregate definition has been found -> use default values
                $relations[] = array_merge(array(
                    'related_model'  => $relation->related_model,
                    'related_id'     => $relation->related_id,
                    'related_record' => $relation->related_record->toArray(),
                ), $this->_getRelationDefaults());
        
                $billableAccountables[] = array(
                    'ac' => $relation->related_record, 
                    'pa' => $relation->related_record->getDefaultProductAggregate($this->_currentBillingContract)
                );
            }
        }
        
        foreach ($simpleProductsToBill as $product) {
            $relations[] = array_merge(array(
                    'related_model'  => 'Sales_Model_ProductAggregate',
                    'related_id'     => $product['pa']->getId(),
                    'related_record' => $product['pa']->toArray(),
            ), $this->_getRelationDefaults());
        
            $billableAccountables[] = $product;
        }
        
        // add contract relation
        $relations[] = array(
            'own_model'              => 'Sales_Model_Invoice',
            'own_backend'            => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'own_id'                 => NULL,
            'related_degree'         => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_model'          => 'Sales_Model_Contract',
            'related_backend'        => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_id'             => $this->_currentBillingContract->getId(),
            'related_record'         => $this->_currentBillingContract->toArray(),
            'type'                   => 'CONTRACT',
        );
        
        // add customer relation
        $relations[] = array(
            'own_model'              => 'Sales_Model_Invoice',
            'own_backend'            => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'own_id'                 => NULL,
            'related_degree'         => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_model'          => 'Sales_Model_Customer',
            'related_backend'        => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_id'             => $this->_currentBillingCustomer['id'],
            'related_record'         => $this->_currentBillingCustomer,
            'type'                   => 'CUSTOMER'
        );
        
        return array($relations, $billableAccountables);
    }
    
    /**
     * 
     * @param array $billableAccountables
     * @return array
     */
    protected function _findInvoicePositionsAndInvoiceInterval(&$billableAccountables)
    {
        // put each position into
        $invoicePositions = new Tinebase_Record_RecordSet('Sales_Model_InvoicePosition');
        $earliestStartDate = $latestEndDate = NULL;
        
        foreach ($billableAccountables as &$ba) {
            $ba['partOfInvoice'] = false;
            //fixme: isBillable only filtered timesheets with is_cleared = 0, how to make cleared timesheet billable ?
            if (!$ba['ac']->isBillable($this->_currentMonthToBill, $this->_currentBillingContract, $ba['pa'])) {
                if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) {
                    Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . ' isBillable failed for the accountable ' . $ba['ac']->getId() . ' of contract "' . $this->_currentBillingContract->number . '"');
                }
                continue;
            }
        
            $ba['ac']->loadBillables($this->_currentMonthToBill, $ba['pa']);
            $billables = $ba['ac']->getBillables($this->_currentMonthToBill, $ba['pa']);
        
            if (empty($billables)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->log(__METHOD__ . '::' . __LINE__ . ' No efforts for the accountable ' . $ba['ac']->getId() . ' of contract "' . $this->_currentBillingContract->number . '" could be found.', Zend_Log::INFO);
                }
                continue;
            } elseif (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) {
                Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . ' billables: ' . count($billables, true) . ' found for the accountable ' . $ba['ac']->getId() . ' of contract "' . $this->_currentBillingContract->number . '"');
            }

            $ba['partOfInvoice'] = true;

            // the invoice positions of each product aggregate fill the invoice document position it points to
            $ba['invoicePositions'] = $this->_getInvoicePositionsFromBillables($billables, $ba['ac']);
            $invoicePositions = $invoicePositions->merge($ba['invoicePositions']);
        
            list($startDate, $endDate) = $ba['ac']->getInterval();
            // service period of the invoice position the product aggregate fills (_fillPositionsOfProductAggregates)
            $ba['interval'] = [$startDate ? clone $startDate : null, $endDate ? clone $endDate : null];

            if (! $latestEndDate) {
                $latestEndDate = $endDate;
            } elseif ($endDate > $latestEndDate) {
                $latestEndDate = $endDate;
            }
            if (! $earliestStartDate) {
                $earliestStartDate = $startDate;
            } elseif ($startDate < $earliestStartDate) {
                $earliestStartDate = $startDate;
            }
        }

        if ($earliestStartDate) {
            $earliestStartDate->hasTime(false);
        }
        if ($latestEndDate) {
            $latestEndDate->hasTime(false);
        }
        return array($invoicePositions, $earliestStartDate, $latestEndDate);
    }

    public function checkForContractOrInvoiceUpdates(?\Sales_Model_Contract $contract = null)
    {
        $contractController = Sales_Controller_Contract::getInstance();

        //get ids of invoices of which the contract was changed
        /** @phpstan-ignore-next-line */
        $ids = Sales_Controller_Document_Invoice::getInstance()->getBackend()->getInvoicesWithChangedContract((null!==$contract?$contract->getId():null));
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' found ' . count($ids) . ' invoices with a contract change after creation time');
        }
        $contracts = array();
        foreach ($ids as $row) {
            $contracts[$row[1]][] = $row[0];
        }
        foreach ($contracts as $contractId => $invoiceIds) {
            $tmpContract = $contractController->get($contractId);
            try {
                $this->_deleteInvoicesNotGeneratedAnymore($invoiceIds, $tmpContract);
            } catch (Exception $e) {
                $failure = 'Could not check invoices for recreation of contract "' . $tmpContract->title . '" Exception: ' . $e->getCode() . ' has been thrown: "' . $e->getMessage() . '".';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Exception::log($e, FALSE);
            }
        }

        // update all auto invoices that are not billed yet
        $filter = [
            ['field' => Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE, 'operator' => 'notnull', 'value' => null],
            ['field' => Sales_Model_Document_Invoice::FLD_INVOICE_STATUS, 'operator' => 'equals', 'value' => Sales_Model_Document_Invoice::STATUS_PROFORMA],
        ];
        if ($contract) {
            $filter[] = ['field' => Sales_Model_Document_Invoice::FLD_CONTRACT_ID, 'operator' => 'equals', 'value' => $contract->getId()];
        }
        // ASC is important, we want to update the oldest invoice first! otherwise a newer invoice might take away data from an older one!
        $invoiceIds = Sales_Controller_Document_Invoice::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, $filter),
            new Tinebase_Model_Pagination(['sort' => 'creation_time', 'dir' => 'ASC']),
            /* $_getRelations = */ false,
            /* only ids */ true
        );
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' found ' . count($invoiceIds) . ' invoices which are not yet billed');
        }

        $result = [];
        foreach ($invoiceIds as $id) {
            try {
                $result = array_merge($result, $this->checkForUpdate($id));
            } catch (Exception $e) {
                $failure = 'Could not update auto invoice ' . $id
                    . ' Exception: ' . $e->getCode() . ' has been thrown: "' . $e->getMessage() . '".';
                $this->_autoInvoiceIterationFailures[] = $failure;
                Tinebase_Exception::log($e, FALSE);
            }
        }

        return $result;
    }

    public function getInvoicesWithChangedContract($contractId = NULL)
    {
        return $this->_backend->getInvoicesWithChangedContract($contractId);
    }

    /**
     * checks if the invoice positions of an auto invoice changed and updates them
     *
     * the newer invoices of the contract and the invoice are deleted (newest first) and the invoice positions are
     * recreated like the auto invoicing does, then this is undone (rollback). If the recreated invoice positions differ
     * from the existing ones, the invoice gets the recreated invoice positions and their billables.
     *
     * NOTE: the rollback rolls back all open transactions, so this does nothing inside a transaction
     *
     * @param string $id
     * @param bool $persist false: only check, the invoice is not updated
     * @return array the id of the invoice if it was updated (or would have been updated)
     */
    public function checkForUpdate($id, bool $persist = true)
    {
        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $invoice = $invoiceController->get($id);

        if (null === $invoice->{Sales_Model_Document_Invoice::FLD_CONTRACT_ID}
                || null === $invoice->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE}) {
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' invoice ' . $id
                . ' is no auto invoice of a contract');
            return [];
        }

        // newest first, an invoice can't be deleted if a newer one of the contract exists (see unrollInvoice())
        $invoicesToDelete = $invoiceController->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, [
                ['field' => Sales_Model_Document_Invoice::FLD_CONTRACT_ID, 'operator' => 'equals',
                    'value' => $invoice->getIdFromProperty(Sales_Model_Document_Invoice::FLD_CONTRACT_ID)],
                ['field' => Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE, 'operator' => 'after',
                    'value' => $invoice->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE}],
                ['field' => Sales_Model_Document_Invoice::FLD_REVERSED_STATUS, 'operator' => 'not',
                    'value' => Sales_Config::DOCUMENT_REVERSED_STATUS_REVERSED],
                ['field' => Sales_Model_Document_Invoice::FLD_REVERSAL, 'operator' => 'equals', 'value' => false],
            ]),
            new Tinebase_Model_Pagination(['sort' => Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE, 'dir' => 'DESC'])
        );
        $invoicesToDelete->addRecord($invoice);

        foreach ($invoicesToDelete as $invoiceToDelete) {
            // booked invoices are not deleted
            if ($invoiceToDelete->isBooked()) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' invoice ' . $invoiceToDelete->getId()
                        . ' is booked, not checking invoice ' . $id . ' for updates');
                }
                return [];
            }
        }

        if (Tinebase_TransactionManager::getInstance()->hasOpenTransactions()) {
            // e.g. called by a timesheet update, the next check for updates updates the invoice
            Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' the check would roll back the open'
                . ' transactions, not checking invoice ' . $id . ' for updates');
            return [];
        }

        $invoicePositionController = Sales_Controller_InvoicePosition::getInstance();
        $oldInvoicePositions = $invoicePositionController->search(new Sales_Model_InvoicePositionFilter([
            ['field' => 'document_id', 'operator' => 'equals', 'value' => $invoice->getId()],
        ]));

        Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
        try {
            foreach ($invoicesToDelete as $invoiceToDelete) {
                $invoiceController->delete([$invoiceToDelete->getId()]);
            }

            // recreate the invoice positions like _createAutoInvoicesForContract() does
            // get the contract after deleting the invoices, they changed its relations
            $contract = Sales_Controller_Contract::getInstance()->get(
                $invoice->getIdFromProperty(Sales_Model_Document_Invoice::FLD_CONTRACT_ID));
            if (! $this->_validateContract($contract)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' contract ' . $contract->getId()
                    . ' can not be billed, not checking invoice ' . $id . ' for updates');
                return [];
            }
            $this->_currentMonthToBill = clone $invoice->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE};
            $productAggregates = $this->_findProductAggregates();
            list(, $billableAccountables) = $this->_prepareInvoiceRelationsAndFindBillableAccountables(
                $productAggregates);
            list($invoicePositions, $earliestStartDate, $latestEndDate) =
                $this->_findInvoicePositionsAndInvoiceInterval($billableAccountables);
        } finally {
            // the invoices were deleted only to recreate the invoice positions
            Tinebase_TransactionManager::getInstance()->rollBack();
        }

        if ($this->_getInvoicePositionsSignature($invoicePositions)
                === $this->_getInvoicePositionsSignature($oldInvoicePositions)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) {
                Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . ' no updates found for: ' . $id);
            }
            return [];
        }

        if (! $persist) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' invoice positions of invoice ' . $id
                    . ' changed, not updating them');
            }
            return [$invoice->getId()];
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' invoice positions of invoice ' . $id
                . ' changed, updating them');
        }

        $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
        try {
            // the invoice gets the billables of the recreated invoice positions
            $invoiceController->unlinkBillables($invoice, $oldInvoicePositions);
            $relations = $invoice->relations->toArray();
            foreach ($billableAccountables as $ba) {
                if (! $ba['partOfInvoice']) {
                    continue;
                }
                $ba['ac']->conjunctInvoiceWithBillables($invoice);

                foreach ($relations as $relation) {
                    if ($relation['related_id'] === $ba['ac']->getId()) {
                        continue 2;
                    }
                }
                $relations[] = array_merge([
                    'related_model' => get_class($ba['ac']),
                    'related_id'    => $ba['ac']->getId(),
                ], $this->_getRelationDefaults());
            }
            $invoice->relations = $relations;

            // replaces the invoice positions (dependent records)
            $invoice->invoice_positions = $invoicePositions;

            // the positions the product aggregates point to get the quantities and service periods of the recreated
            // invoice positions
            if (!empty($this->_getProductAggregatesFillingPositions($productAggregates))) {
                if (!$invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS} instanceof Tinebase_Record_RecordSet) {
                    (new Tinebase_Record_Expander(Sales_Model_Document_Invoice::class, [
                        Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                            Sales_Model_Document_Invoice::FLD_POSITIONS => [],
                        ],
                    ]))->expand(new Tinebase_Record_RecordSet(Sales_Model_Document_Invoice::class, [$invoice]));
                }
                $this->_fillPositionsOfProductAggregates(
                    $invoice->{Sales_Model_Document_Invoice::FLD_POSITIONS},
                    $productAggregates,
                    $billableAccountables
                );
            }
            if ($earliestStartDate) {
                $invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START} = $earliestStartDate;
            }
            if ($latestEndDate) {
                $invoice->{Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END} = $latestEndDate;
            }
            $invoiceController->update($invoice);

            // like a recreated invoice: created after the last change of its contract
            $dt = Tinebase_DateTime::now()->toString();
            $invoiceController->getBackend()->updateMultiple([$invoice->getId()], [
                'creation_time' => $dt,
                'last_modified_time' => $dt,
            ]);

            Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);
        } catch (Exception $e) {
            Tinebase_TransactionManager::getInstance()->rollBack();
            throw $e;
        }

        return [$invoice->getId()];
    }

    /**
     * @param Tinebase_Record_RecordSet<Sales_Model_InvoicePosition> $invoicePositions
     * @return array<string> sorted, to compare invoice positions
     */
    protected function _getInvoicePositionsSignature(Tinebase_Record_RecordSet $invoicePositions): array
    {
        $signature = [];
        foreach ($invoicePositions as $position) {
            $signature[] = implode('|', [
                $position->model,
                $position->accountable_id,
                $position->month,
                (string) $position->type,
                $position->title,
                $position->unit,
                sprintf('%.4F', (float) $position->quantity),
            ]);
        }
        sort($signature);
        return $signature;
    }

    /**
     * saves the invoice relevant fields of the contract (and its customer, the debitor and category of the invoice) in
     * its unbooked invoices
     */
    public function updateUnbookedInvoicesOfContract(Sales_Model_Contract $contract): void
    {
        $customer = Tinebase_Relations::getInstance()->getRelations(Sales_Model_Contract::class, 'Sql',
            $contract->getId(), null, ['CUSTOMER'], false, [Sales_Model_Customer::class])
            ->getFirstRecord()?->related_record;
        if (! $customer instanceof Sales_Model_Customer) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' contract ' . $contract->getId()
                    . ' has no customer, not updating its invoices');
            }
            return;
        }
        Tinebase_Record_Expander::expandRecord($customer);
        $debitors = $customer->{Sales_Model_Customer::FLD_DEBITORS};

        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $invoiceIds = $invoiceController->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, [
                ['field' => Sales_Model_Document_Invoice::FLD_CONTRACT_ID, 'operator' => 'equals', 'value' => $contract->getId()],
                ['field' => Sales_Model_Document_Invoice::FLD_INVOICE_STATUS, 'operator' => 'in', 'value' =>
                    Sales_Config::getInstance()->{Sales_Config::DOCUMENT_INVOICE_STATUS}->records
                        ->filter(Sales_Model_Document_Status::FLD_BOOKED, false)->getArrayOfIds()],
            ]),
            null,
            false,
            true
        );

        $categories = [];
        foreach ($invoiceIds as $invoiceId) {
            $invoice = $invoiceController->get($invoiceId);
            // the debitor and the category of the invoice itself
            $documentDebitor = $invoice->{Sales_Model_Document_Invoice::FLD_DEBITOR_ID};
            $debitorId = $documentDebitor instanceof Sales_Model_Document_Debitor
                ? $documentDebitor->{Sales_Model_Document_Debitor::FLD_ORIGINAL_ID} : null;
            $debitor = ($debitorId ? $debitors?->getById($debitorId) : null) ?: $debitors?->getFirstRecord();
            $categoryId = $invoice->getIdFromProperty(Sales_Model_Document_Invoice::FLD_DOCUMENT_CATEGORY);
            if ($categoryId && !array_key_exists($categoryId, $categories)) {
                $categories[$categoryId] = Sales_Controller_Document_Category::getInstance()->get($categoryId);
            }
            $fields = Sales_Controller_Document_Abstract::getTakeOverFields(
                Sales_Model_Document_Invoice::class,
                $contract,
                $customer,
                $debitor ?: null,
                $categoryId ? $categories[$categoryId] : null
            );
            $changed = false;
            foreach ($fields as $field => $value) {
                // records (evaluation dimensions) by id
                $current = $invoice->{$field} instanceof Tinebase_Record_Interface ? $invoice->{$field}->getId()
                    : $invoice->{$field};
                if ($current != $value) {
                    $invoice->{$field} = $value;
                    $changed = true;
                }
            }
            if ($changed) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' updating invoice ' . $invoiceId
                        . ' with the fields of contract ' . $contract->getId());
                }
                $invoiceController->update($invoice);
            }
        }
    }

    /**
     * checks which invoices would still be generated after their contract changed, deletes the others
     *
     * the invoices are deleted and recreated only to check that, then this is undone (rollback). The invoices that
     * would not be generated anymore are deleted, the others are kept.
     *
     * @param array $ids ids of not yet booked invoices of the contract, newest first
     * @param Sales_Model_Contract $contract
     */
    protected function _deleteInvoicesNotGeneratedAnymore(array $ids, Sales_Model_Contract $contract): void
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' for contract ' . $contract->getId()
                . ' invoices: ' . print_r($ids, true));
        }

        $invoiceController = Sales_Controller_Document_Invoice::getInstance();
        $oldInvoices = [];
        $generatedBillingDates = [];

        $this->_autoInvoiceIterationResults = [];
        $this->_autoInvoiceIterationDetailResults = [];

        Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
        try {
            foreach ($ids as $id) {
                $invoice = $invoiceController->get($id);
                $oldInvoices[$id] = $invoice;
                if ($invoice->isBooked()) {
                    Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' Invoice ' . $id
                        . ' is already booked, keeping all invoices of contract ' . $contract->getId());
                    return;
                }
                try {
                    $invoiceController->delete([$invoice]);
                } catch (Sales_Exception_DeletePreviousInvoice $sedpi) {
                    // a newer invoice of the contract exists
                    Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' Could not delete invoice '
                        . $id . ' to check if it would still be generated, keeping all invoices of contract '
                        . $contract->getId() . ' Error: ' . $sedpi->getMessage());
                    return;
                }
            }

            // reload the contract, its relations changed with deleting the invoices
            $this->_currentBillingContract = Sales_Controller_Contract::getInstance()->get($contract->getId());
            // up to the billing date of the newest invoice
            $newestBillingDate = $oldInvoices[$ids[0]]->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE};
            if (false === $this->_createAutoInvoicesForContract($this->_currentBillingContract, clone $newestBillingDate)) {
                // the contract can't be billed (e.g. no billing address), don't delete its invoices because of that
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' Contract ' . $contract->getId()
                    . ' can not be billed, keeping all its invoices');
                return;
            }

            foreach ($this->_autoInvoiceIterationDetailResults as $newInvoice) {
                $generatedBillingDates[] = $newInvoice->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE};
            }
        } finally {
            // the recreation was done only for the check
            Tinebase_TransactionManager::getInstance()->rollBack();
            $this->_autoInvoiceIterationResults = [];
            $this->_autoInvoiceIterationDetailResults = [];
        }

        // newest first, an invoice can't be deleted if a newer one of the contract exists
        foreach ($ids as $id) {
            $billingDate = $oldInvoices[$id]->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE};
            foreach ($generatedBillingDates as $generatedBillingDate) {
                if ($billingDate->equals($generatedBillingDate)) {
                    continue 2;
                }
            }

            try {
                $invoiceController->delete([$id]);
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' deleted invoice ' . $id
                        . ' of contract ' . $contract->getId() . ', it would not be generated anymore');
                }
            } catch (Sales_Exception_DeletePreviousInvoice $sedpi) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' Invoice ' . $id . ' of contract '
                    . $contract->getId() . ' would not be generated anymore, but can not be deleted, keeping it. Error: '
                    . $sedpi->getMessage());
            }
        }
    }

    /**
     * get or create the shared tag 'kontrollieren' for invoice document positions
     *
     * @return Tinebase_Model_Tag
     */
    protected function _getOrCreateCheckTag(): Tinebase_Model_Tag
    {
        return $this->_getOrCreatePositionTag(self::CHECK_TAG);
    }

    /**
     * get or create a shared tag for invoice document positions
     */
    protected function _getOrCreatePositionTag(string $tagName): Tinebase_Model_Tag
    {
        $tagsController = Tinebase_Tags::getInstance();

        $tag = $tagsController->searchTags(new Tinebase_Model_TagFilter([
            'name' => $tagName,
            'type' => Tinebase_Model_Tag::TYPE_SHARED,
            'model' => Sales_Model_DocumentPosition_Invoice::class,
        ]), null, true)->find('name', $tagName);

        if (null === $tag) {
            $tag = $tagsController->createTag(new Tinebase_Model_Tag([
                'type' => Tinebase_Model_Tag::TYPE_SHARED,
                'name' => $tagName,
            ]), true);
            $tagsController->setRights(new Tinebase_Model_TagRight([
                'tag_id' => $tag->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                'account_id' => 0,
                'view_right' => true,
                'use_right' => true,
            ]));
            $tagsController->setContexts([], $tag->getId(), [Sales_Model_DocumentPosition_Invoice::class]);
        }

        return $tag;
    }

    /**
     * create auto invoices for one contract
     * 
     * @param Sales_Model_Contract $contract
     * @param Tinebase_DateTime $currentDate
     * @param boolean $merge
     */
    protected function _createAutoInvoicesForContract(Sales_Model_Contract $contract, Tinebase_DateTime $currentDate, $merge = false)
    {
        // set this current billing date (user timezone)
        $this->_currentBillingDate = clone $currentDate;
        $this->_currentBillingDate->setDate($this->_currentBillingDate->format('Y'),
            $this->_currentBillingDate->format('m'), 1);
        $this->_currentBillingDate->hasTime(false);
        
        // check all prerequisites needed for billing of the contract
        if (! $this->_validateContract($contract)) {
            return false;
        }
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Processing contract "'
                . $this->_currentBillingContract->number . '"');
        }
        
        // fire event to allow other applications do some work before billing
        $this->_firePrebillEvent();
        
        // find product aggregates of the current contract
        $productAggregates = $this->_findProductAggregates();
        
        // note: _currentMonthToBill is the 01-01 00:00:00 of the next month, its the border, like last_autobill
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Find month that needs to be billed next');
        }

        $this->_currentMonthToBill = null;
        foreach ($productAggregates as $productAggregate) {
            if ( null != $productAggregate->last_autobill ) {
                if ($productAggregate->last_autobill->isEarlier($contract->start_date)) {
                    $productAggregate->last_autobill = null;
                    continue;
                }
                $tmp = clone $productAggregate->last_autobill;
                $tmp->setDate($tmp->format('Y'), $tmp->format('m'), 1);
                $tmp->hasTime(false);
                if ( null == $this->_currentMonthToBill || $tmp->isLater($this->_currentMonthToBill) ) {
                    $this->_currentMonthToBill = $tmp;
                }
            }
        }
        
        // this contract has no productAggregates, maybe just time accounts? use last invoice to find already billed month
        if (null == $this->_currentMonthToBill) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Find newest invoice of contract');
            }
            $invoiceRelations = Tinebase_Relations::getInstance()->getRelations(Sales_Model_Contract::class, 'Sql', $contract->getId(), NULL, array(), TRUE, array(Sales_Model_Document_Invoice::Class));
            // do not modify $newestInvoiceTime!!!! it does NOT get cloned!
            $newestInvoiceTime = null;
            $newestInvoice = null;
            foreach ($invoiceRelations as $invoiceRelation) {
                if ($invoiceRelation->related_record) {
                    if (null == $newestInvoiceTime || $invoiceRelation->related_record->creation_time->isLater($newestInvoiceTime)) {
                        $newestInvoiceTime = $invoiceRelation->related_record->creation_time;
                        $newestInvoice = $invoiceRelation->related_record;
                    }
                }
            }

            if (null != $newestInvoice && $newestInvoice->end_date instanceof DateTime) {
                // we can only take the end_date because there are no product aggregates (that have a last_autobill set)
                // in this contract, otherwise it might be one interval ahead!
                $this->_currentMonthToBill = clone $newestInvoice->end_date;
                $this->_currentMonthToBill->addDay(4);
                $this->_currentMonthToBill->subMonth(1);
            }
        }
        
        $_addMonth = true;
        if (null == $this->_currentMonthToBill) {
            $this->_currentMonthToBill = clone $contract->start_date;
            $_addMonth = false;
        }
        $this->_currentMonthToBill->setDate($this->_currentMonthToBill->format('Y'), $this->_currentMonthToBill->format('m'), 1);
        $this->_currentMonthToBill->hasTime(false);
        if ($_addMonth) {
            $this->_currentMonthToBill->addMonth(1);
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' currentMonthToBill: ' . $this->_currentMonthToBill->toString());
        }

        $checkTag = $this->_getOrCreateCheckTag();

        $doSleep = false;
        
        if (($merge || $contract->merge_invoices) && $this->_currentMonthToBill->isEarlier($this->_currentBillingDate)) {
            $this->_currentMonthToBill = clone $this->_currentBillingDate;
        }
        
        while ( $this->_currentMonthToBill->isEarlierOrEquals($this->_currentBillingDate) ) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' $this->_currentMonthToBill: ' . $this->_currentMonthToBill
                    . ' $this->_currentBillingDate ' . $this->_currentBillingDate);
                foreach ($productAggregates as $productAggregate) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $productAggregate->id . ' ' . $productAggregate->last_autobill . ' ' . $productAggregate->interval);
                }
            }
            
            //required to have one sec difference in the invoice creation_time, can be optimized to look for milliseconds
            if ($doSleep) {
                sleep(1);
                $doSleep = false;
            }
            // prepare relations and find all billable accountables of the current contract
            list($relations, $billableAccountables) = $this->_prepareInvoiceRelationsAndFindBillableAccountables($productAggregates);
            
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' count $billableAccountables: ' . count($billableAccountables));
                foreach ($billableAccountables as $ba) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' accountable: ' . get_class($ba['ac']) . ' id: ' . $ba['ac']->getId());
                }
            }
            
            // find invoice positions and the first start date and last end date of all billables
            list($invoicePositions, $earliestStartDate, $latestEndDate) = $this->_findInvoicePositionsAndInvoiceInterval($billableAccountables);
            
            /**** TODO ****/
            // if there are no positions, no more bills need to be created,
            // but the last_autobill info is set, if the current date is later
            if ($invoicePositions->count() > 0 && $invoicePositions->count() > $invoicePositions->filter('model', Timetracker_Model_TimeaccountNotBillable::class)->count()) {
                // clean up relations
                foreach ($billableAccountables as $ba) {
                    if (!$ba['partOfInvoice']) {
                        foreach ($relations as $key => $relation) {
                            if ($relation['related_id'] === $ba['ac']->getId()) {
                                unset($relations[$key]);
                                break;
                            }
                        }
                    }
                }

                $debitor = $this->_currentBillingCustomer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord();

                // find the previous auto invoice (not reversed - a reversed invoice is replaced by a new one; an
                // invoice of the contract written by hand is no previous invoice)
                $positions = null;
                $newInvoice = null;
                $isLLMInvoice = false;
                $positionsFromPreviousInvoicePdf = false;
                if (null !== ($prevInvoice = Sales_Model_Document_Invoice::findPreviousInvoice($contract->getId()))) {
                    if (Sales_Model_Document_Invoice::isPositionsInPdf($prevInvoice)) {
                        $attachment = Sales_Model_Document_Invoice::getPdfAttachment($prevInvoice);

                        if (null !== $attachment) {
                            // also if reading fails: the positions can be read again from the invoice dialog
                            $positionsFromPreviousInvoicePdf = true;
                            try {
                                $newInvoice = Sales_Model_Document_Invoice::createPositionsFromPdfAttachment(
                                    $prevInvoice,
                                    $attachment
                                );
                                $positions = $newInvoice->{Sales_Model_Document_Invoice::FLD_POSITIONS};
                                Sales_Model_Document_Invoice::preparePositionsFromPreviousInvoicePdf(
                                    $positions,
                                    $prevInvoice,
                                    $earliestStartDate,
                                    $latestEndDate,
                                    $checkTag
                                );
                                foreach ($positions as $position) {
                                    if (
                                        Sales_Model_DocumentPosition_Abstract::POS_TYPE_PRODUCT !==
                                        $position->{Sales_Model_DocumentPosition_Invoice::FLD_TYPE}
                                    ) {
                                        continue;
                                    }
                                    $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START} = $earliestStartDate;
                                    $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END} = $latestEndDate;
                                }
                                $isLLMInvoice = true;

                            } catch (Exception $e) {
                                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' reading positions from previous invoice pdf failed: ' . $e->getMessage());
                                Tinebase_Exception::log($e);
                            }
                        }

                    } else {
                        $positions = $prevInvoice->{Sales_Model_Document_Invoice::FLD_POSITIONS};
                        Tinebase_Tags::getInstance()->getMultipleTagsOfRecords($positions);
                        $positions->{Sales_Model_DocumentPosition_Invoice::ID} = null;
                        $positions->{Sales_Model_DocumentPosition_Invoice::FLD_DOCUMENT_ID} = null;
                        Sales_Model_Document_Invoice::movePositionsAPeriodAhead($positions, $earliestStartDate,
                            $latestEndDate, $checkTag);
                        foreach ($positions as $position) {
                            /** @var Tinebase_Model_Tag $tag */
                            foreach ($position->tags ?? [] as $tag) {
                                if ('dynamisch' === $tag->name) {
                                    $position->tags->addRecord(clone $checkTag);
                                    break;
                                }
                            }
                        }
                    }
                }

                if ($positions instanceof Tinebase_Record_RecordSet) {
                    $this->_fillPositionsOfProductAggregates(
                        $positions,
                        $productAggregates,
                        $billableAccountables,
                        $checkTag
                    );
                }

                // prepare invoice
                $category = Sales_Controller_Document_Category::getInstance()->get(
                    Sales_Config::getInstance()->{Sales_Config::DOCUMENT_CATEGORY_DEFAULT}
                );
                $invoice = new Sales_Model_Document_Invoice([
                    Sales_Model_Document_Invoice::FLD_INVOICE_STATUS => Sales_Model_Document_Invoice::STATUS_PROFORMA,
                    Sales_Model_Document_Invoice::FLD_DOCUMENT_DATE => clone $this->_currentMonthToBill,
                    Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE => clone $this->_currentMonthToBill,
                    Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START => $earliestStartDate,
                    Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END => $latestEndDate,
                    Sales_Model_Document_Invoice::FLD_DOCUMENT_CATEGORY => $category,
                    Sales_Model_Document_Invoice::FLD_DEBITOR_ID => $debitor,
                    Sales_Model_Document_Invoice::FLD_PAYMENT_MEANS => $debitor->{Sales_Model_Debitor::FLD_PAYMENT_MEANS}->toArray(),
                    Sales_Model_Document_Invoice::FLD_CUSTOMER_ID => clone $this->_currentBillingCustomer,
                    Sales_Model_Document_Invoice::FLD_CONTRACT_ID => $contract,
                    Sales_Model_Document_Invoice::FLD_RECIPIENT_ID => Sales_Controller_Address::getInstance()->get($this->_currentBillingContract->billing_address_id),
                    Sales_Model_Document_Invoice::FLD_DOCUMENT_LANGUAGE => 'de',
                    // like the invoice dialog: contract number, references, vat procedure, payment terms, discount,
                    // evaluation dimensions (contract < customer < debitor < category)
                    ...Sales_Controller_Document_Abstract::getTakeOverFields(
                        Sales_Model_Document_Invoice::class,
                        $contract,
                        $this->_currentBillingCustomer,
                        $debitor,
                        $category
                    ),
                    Sales_Model_Document_Invoice::FLD_POSITIONS => $positions,
                    Sales_Model_Document_Invoice::FLD_DOCUMENT_TITLE => $newInvoice?->{Sales_Model_Document_Invoice::FLD_DOCUMENT_TITLE} ?: ($prevInvoice?->{Sales_Model_Document_Invoice::FLD_DOCUMENT_TITLE} ? preg_replace('/ \(\d\d\d\d-\d\d-\d\d \d\d:\d\d:\d\d\)$/', '', $prevInvoice->{Sales_Model_Document_Invoice::FLD_DOCUMENT_TITLE}) : ($this->_currentBillingContract->title . ' (' . $this->_currentMonthToBill->toString() . ')')),
                    'invoice_positions' => $invoicePositions,
                    'is_auto' => true,
                    'tags' => $isLLMInvoice ? new Tinebase_Record_RecordSet(Tinebase_Model_Tag::class, [clone $checkTag]) : null,
                ]);
                
                $invoice->relations = $relations;
                if ($positionsFromPreviousInvoicePdf) {
                    $invoice->xprops()[Sales_Model_Document_Invoice::XPROP_POSITIONS_FROM_PREVIOUS_INVOICE_PDF] = true;
                }
                
                $invoice->setTimezone('UTC', TRUE);
        
                // create invoice
                $invoice = Sales_Controller_Document_Invoice::getInstance()->create($invoice);
                $this->_autoInvoiceIterationResults[] = $invoice->getId();
                $this->_autoInvoiceIterationDetailResults[] = $invoice;
                
                $paToUpdate = array();
                
                // conjunct billables with invoice, find out which productaggregates to update
                foreach($billableAccountables as $ba) {
                    if ($ba['partOfInvoice']) {
                        $ba['ac']->conjunctInvoiceWithBillables($invoice);
                        if ($ba['pa']->getId()) {
                            $paToUpdate[$ba['pa']->getId()] = $ba['pa'];
                        }
                    }
                }

                /** @var Sales_Model_ProductAggregate $productAggregate */
                foreach($paToUpdate as $paId => $productAggregate) {
                    $firstBill = (! $productAggregate->last_autobill);
                    
                    $lab = $productAggregate->last_autobill ? clone $productAggregate->last_autobill : ($productAggregate->start_date ? clone $productAggregate->start_date : clone $this->_currentBillingContract->start_date);
                    $lab->setDate($lab->format('Y'), $lab->format('m'), 1);
                    $lab->hasTime(false);
                    
                    if (! $firstBill) {
                        $lab->addMonth($productAggregate->interval);
                    } else {
                        if ($productAggregate->billing_point == 'end') {
                            // if first bill, add interval on billing_point end
                            $lab->addMonth($productAggregate->interval);
                        }
                    }
                    
                    while ($this->_currentMonthToBill->isLater($lab)) {
                        $lab->addMonth($productAggregate->interval);
                    }
                    if ($lab->isLater($productAggregate->billing_point == 'end' ? $this->_currentMonthToBill->getClone()->addMonth($productAggregate->interval) : $this->_currentMonthToBill)) {
                        $lab->subMonth($productAggregate->interval);
                    }
                    
                    $productAggregate->last_autobill = $lab;
                    
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Updating last_autobill of "' . $productAggregate->getId() . '": ' . $lab->__toString());
                    }
                    
                    Sales_Controller_ProductAggregate::getInstance()->update($productAggregate);

                    $productAggregate->runConvertToRecord();

                    // update the invoice to set creation time after all the last_modified_time of the updates above here
                    Sales_Controller_Document_Invoice::getInstance()->getBackend()->updateMultiple([$invoice->getId()], ['creation_time' => Tinebase_DateTime::now()->toString()]);
                }
                
                $doSleep = true;
            } elseif (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' $invoicePositions->count() == false');
            }
            
            $this->_currentMonthToBill->addMonth(1);
        }
    }
    
    /**
     * creates the auto invoices, gets called by cli
     * 
     * @param Tinebase_DateTime $currentDate
     * @param Sales_Model_Contract $contract
     * @param boolean $merge
     * @param boolean $checkUpdate
     * @return array
     */
    public function createAutoInvoices(?\Tinebase_DateTime $currentDate = NULL, ?\Sales_Model_Contract $contract = NULL, $merge = false, $checkUpdate = false)
    {
        if (!Sales_Config::getInstance()->featureEnabled(Sales_Config::FEATURE_INVOICES_MODULE)) {
            return [
                'failures'       => 0,
                'failures_count' => 0,
                'created'        => 0,
                'created_count'  => 0,
                'updated'        => [],
                'updated_count'  => 0,
            ];
        }

        if (!Tinebase_Core::acquireMultiServerLock(__METHOD__)) {
            throw new Tinebase_Exception_ConcurrencyConflict('there is already a auto invoice process running');
        }

        try {
            return $this->_createAutoInvoices($currentDate, $contract, $merge, $checkUpdate);
        } finally {
            // the lock lives as long as the db connection, a process (e.g. the tests) may create auto invoices again
            Tinebase_Core::releaseMultiServerLock(__METHOD__);
        }
    }

    protected function _createAutoInvoices(?Tinebase_DateTime $currentDate, ?Sales_Model_Contract $contract, bool $merge, bool $checkUpdate): array
    {
        if (!$currentDate) {
            $currentDate = Tinebase_DateTime::now();
            $currentDate->setTimezone(Tinebase_Core::getUserTimezone());
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Creating invoices for ' . $currentDate->toString());
        }
        
        $this->_autoInvoiceIterationResults  = array();
        $this->_autoInvoiceIterationDetailResults = array();
        // NOTE: before the check for updates, it adds its failures
        $this->_autoInvoiceIterationFailures = array();

        $updated = $checkUpdate ? $this->checkForContractOrInvoiceUpdates($contract) : [];

        $contractBackend = new Sales_Backend_Contract();
        $ids = $contract ? array($contract->getId()) : $contractBackend->getBillableContractIds($currentDate);
        
        $filter = new Sales_Model_ContractFilter(array());
        $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'id', 'operator' => 'in', 'value' => $ids)));
        
        $iterator = new Tinebase_Record_Iterator(array(
            'iteratable' => $this,
            'controller' => Sales_Controller_Contract::getInstance(),
            'filter'     => $filter,
            'options'    => array(
                'getRelations' => TRUE,
                'limit' => $this->_autoInvoiceIterationLimit
            ),
            'function'   => 'processAutoInvoiceIteration',
        ));
        
        $iterator->iterate($currentDate, $merge);

        unset($this->_autoInvoiceIterationDetailResults);

        $result = array(
            'failures'       => $this->_autoInvoiceIterationFailures,
            'failures_count' => count($this->_autoInvoiceIterationFailures),
            'created'        => $this->_autoInvoiceIterationResults,
            'created_count'  => count($this->_autoInvoiceIterationResults),
            // the auto invoices updated by the check for updates
            'updated'        => $updated,
            'updated_count'  => count($updated),
        );

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . print_r($result, true));
        }
        
        return $result;
    }
    
    /**
     * creates invoice positions by the billables per each month
     * 
     * @param array $billables
     * @param Sales_Model_Accountable_Interface $accountable
     * @return Tinebase_Record_RecordSet
     */
    protected function _getInvoicePositionsFromBillables(array $billables, Sales_Model_Accountable_Interface $accountable)
    {
        $invoicePositions = new Tinebase_Record_RecordSet('Sales_Model_InvoicePosition');
        
        foreach($billables as $month => $billablesPerMonth) {
            
            if ($accountable->sumBillables()) {
                $sumQuantity = 0.0;
                
                foreach($billablesPerMonth as $billable) {
                    $qty = $billable->getQuantity();
                    $sumQuantity = $sumQuantity + $qty;
                }
                
                $pos = array(
                    'month' => $month,
                    'model' => get_class($accountable),
                    'accountable_id' => $accountable->getId(),
                    'title' => $accountable->getTitle(),
                    'quantity' => $sumQuantity,
                    'unit' => $billable->getUnit()
                );
            
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->log(__METHOD__ . '::' . __LINE__ . ' Create invoice position ' . print_r($pos, 1) . ' for contract: ' . $this->_currentBillingContract->getId(), Zend_Log::DEBUG);
                }
                
                $invoicePositions->addRecord(new Sales_Model_InvoicePosition($pos));
                
            } else {
                foreach($billablesPerMonth as $billable) {
                    $pos = array(
                        'month' => $month,
                        'model' => get_class($accountable),
                        'accountable_id' => $accountable->getId(),
                        'title' => $accountable->getTitle(),
                        'quantity' => $billable->getQuantity(),
                        'unit' => $billable->getUnit()
                    );
                    
                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                        Tinebase_Core::getLogger()->log(__METHOD__ . '::' . __LINE__ . ' Create invoice position ' . print_r($pos, 1), Zend_Log::DEBUG);
                    }
                    
                    $invoicePositions->addRecord(new Sales_Model_InvoicePosition($pos));
                }
            }
        }
        
        return $invoicePositions;
    }
    
    /**
     * @param Tinebase_Record_RecordSet<Sales_Model_ProductAggregate> $productAggregates
     * @return array<string, Sales_Model_ProductAggregate> the product aggregates with an invoice position number, by id
     */
    protected function _getProductAggregatesFillingPositions(Tinebase_Record_RecordSet $productAggregates): array
    {
        $result = [];
        foreach ($productAggregates as $productAggregate) {
            if ('' !== trim((string) $productAggregate->{Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER})) {
                $result[$productAggregate->getId()] = $productAggregate;
            }
        }
        return $result;
    }

    /**
     * auto invoices: the position (pos_number) a product aggregate of the contract points to (invoice_position_number)
     * gets the quantity of the invoice positions (billables) of the product aggregate in this invoice, converted to the
     * unit of the position, minus the quota of the product aggregate, not below 0 (0 if nothing was billed). Several
     * product aggregates pointing to the same position add up. The filled positions get the shared tag 'auto filled'
     * (also if 0 is set).
     *
     * the service period of the position is the one of the billables of its product aggregates in this invoice: the
     * earliest start and the latest end of their intervals (like the service period of the invoice). Without billables
     * in this invoice the position keeps its service period.
     *
     * if a unit can't be converted, the position keeps its quantity and gets the check tag (the service period is set)
     *
     * @param Tinebase_Record_RecordSet<Sales_Model_DocumentPosition_Invoice> $positions positions of the invoice
     * @param Tinebase_Record_RecordSet<Sales_Model_ProductAggregate> $productAggregates of the contract
     * @param array $billableAccountables see _findInvoicePositionsAndInvoiceInterval()
     * @param Tinebase_Model_Tag|null $checkTag
     */
    protected function _fillPositionsOfProductAggregates(
        Tinebase_Record_RecordSet $positions,
        Tinebase_Record_RecordSet $productAggregates,
        array $billableAccountables,
        ?Tinebase_Model_Tag $checkTag = null
    ): void {
        $quantities = [];
        $periods = [];
        $targets = [];
        $failed = [];
        foreach ($this->_getProductAggregatesFillingPositions($productAggregates) as $paId => $productAggregate) {
            $posNumber = trim((string) $productAggregate->{Sales_Model_ProductAggregate::FLD_INVOICE_POSITION_NUMBER});
            $position = $targets[$posNumber] ?? $positions->find(fn($position) => $posNumber ===
                trim((string) $position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER}), null);
            if (null === $position) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' contract '
                    . $this->_currentBillingContract?->getId() . ': no invoice position ' . $posNumber
                    . ' for the product aggregate ' . $paId);
                continue;
            }
            $targets[$posNumber] = $position;
            $unitCode = $this->_getUnitOfMeasureCode($position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT});
            $billedAccountables = array_filter($billableAccountables, fn($ba) => ($ba['partOfInvoice'] ?? false)
                && $ba['pa']->getId() === $paId);

            foreach ($billedAccountables as $ba) {
                [$start, $end] = $ba['interval'] ?? [null, null];
                if ($start && (!isset($periods[$posNumber][0]) || $start < $periods[$posNumber][0])) {
                    $periods[$posNumber][0] = $start;
                }
                if ($end && (!isset($periods[$posNumber][1]) || $end > $periods[$posNumber][1])) {
                    $periods[$posNumber][1] = $end;
                }
            }

            $quantity = 0.0;
            foreach ($billedAccountables as $ba) {
                /** @var Sales_Model_InvoicePosition $invoicePosition */
                foreach ($ba['invoicePositions'] as $invoicePosition) {
                    $factor = $this->_getUnitConversionFactor(
                        $invoicePosition->unit,
                        $unitCode,
                        $invoicePosition->model
                    );
                    if (null === $factor) {
                        Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' contract '
                            . $this->_currentBillingContract?->getId() . ': can not convert the unit "'
                            . $invoicePosition->unit . '" of the product aggregate ' . $paId . ' to the unit "'
                            . $unitCode . '" of invoice position ' . $posNumber . ', keeping its quantity');
                        $failed[$posNumber] = true;
                        continue 3;
                    }
                    $quantity += (float) $invoicePosition->quantity * $factor;
                }
            }

            $quantities[$posNumber] = ($quantities[$posNumber] ?? 0.0)
                + max(0.0, $quantity - (float) $productAggregate->{Sales_Model_ProductAggregate::FLD_QUOTA});
        }

        $autoFilledTag = null;
        $periodFields = [
            0 => Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START,
            1 => Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END,
        ];
        foreach ($targets as $posNumber => $position) {
            foreach ($periodFields as $idx => $field) {
                if (isset($periods[$posNumber][$idx])) {
                    $date = clone $periods[$posNumber][$idx];
                    $date->hasTime(false);
                    $position->{$field} = $date;
                }
            }
            if (isset($failed[$posNumber])) {
                $this->_addTagToPosition($position, $checkTag ??= $this->_getOrCreateCheckTag());
                continue;
            }
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' contract '
                    . $this->_currentBillingContract?->getId() . ': quantity of invoice position ' . $posNumber . ': '
                    . $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY} . ' -> '
                    . $quantities[$posNumber] . ', service period '
                    . $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START} . ' - '
                    . $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END});
            }
            $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY} = round($quantities[$posNumber], 4);
            // also if 0 is set
            $autoFilledTag ??= $this->_getOrCreatePositionTag(self::AUTO_FILLED_TAG);
            $this->_addTagToPosition($position, $autoFilledTag);
        }
    }

    /**
     * adds the tag to the tags of the position - the tags of a saved position are loaded first, otherwise saving the
     * position would remove them
     */
    protected function _addTagToPosition(Sales_Model_DocumentPosition_Invoice $position, Tinebase_Model_Tag $tag): void
    {
        if (is_array($position->tags)) {
            $position->tags = new Tinebase_Record_RecordSet(Tinebase_Model_Tag::class, $position->tags);
        } elseif (!$position->tags instanceof Tinebase_Record_RecordSet) {
            $position->tags = $position->getId() ? Tinebase_Tags::getInstance()->getTagsOfRecord($position)
                : new Tinebase_Record_RecordSet(Tinebase_Model_Tag::class, []);
        }
        if (false === $position->tags->getById($tag->getId())) {
            $position->tags->addRecord(clone $tag);
        }
    }

    /**
     * @param Sales_Model_EDocument_UnitOfMeasure|array|string|null $unit unit (or its id) of a document position
     * @return string|null the code (UN/ECE Recommendation N°20) of the unit
     */
    protected function _getUnitOfMeasureCode($unit): ?string
    {
        if ($unit instanceof Sales_Model_EDocument_UnitOfMeasure) {
            return $unit->{Sales_Model_EDocument_UnitOfMeasure::FLD_CODE};
        }
        if (is_array($unit)) {
            return $unit[Sales_Model_EDocument_UnitOfMeasure::FLD_CODE]
                ?? $this->_getUnitOfMeasureCode($unit['id'] ?? null);
        }
        if (is_string($unit) && '' !== $unit) {
            try {
                return Sales_Controller_EDocument_UnitOfMeasure::getInstance()->get($unit)
                    ->{Sales_Model_EDocument_UnitOfMeasure::FLD_CODE};
            } catch (Tinebase_Exception_NotFound) {
            }
        }
        return null;
    }

    /**
     * the units of the billables (Sales_Model_Accountable_Interface::getUnit(), lower case) as unit of measure
     * (UN/ECE Recommendation N°20 code) and the factor from the billable's quantity to it
     */
    public const BILLABLE_UNITS = [
        'hour'                      => ['HUR', 1.0], // Timetracker
        'piece'                     => ['H87', 1.0], // Sales_Model_ProductAggregate
        // accountables of other apps (hosting / accounting)
        'data volume'               => ['AD', 1.0], // bytes
        'user account'              => ['H87', 1.0],
        'domain name registration'  => ['H87', 1.0],
        'ssl certificate'           => ['H87', 1.0],
    ];

    /**
     * accountables whose billables give a unit in another scale than BILLABLE_UNITS: model => unit => [code, factor]
     */
    public const BILLABLE_UNITS_BY_MODEL = [
        // the data volume of storage / backup paths is in MB (the client renders it multiplied by 1000²)
        'WebAccounting_Model_StoragePath'   => ['data volume' => ['4L', 1.0]],
        'WebAccounting_Model_BackupPath'    => ['data volume' => ['4L', 1.0]],
    ];

    /**
     * units of measure that can be converted into each other: code => size in the base unit of the group
     */
    public const UNIT_OF_MEASURE_GROUPS = [
        // units of time without ambiguity (a day of work is not 24 hours)
        'time'  => ['SEC' => 1, 'MIN' => 60, 'HUR' => 3600],
        'data'  => [
            'AD'  => 1,
            '2P'  => 1e3, '4L'  => 1e6, 'E34' => 1e9, 'E35' => 1e12, 'E36' => 1e15,
            'E64' => 2 ** 10, 'E63' => 2 ** 20, 'E62' => 2 ** 30, 'E61' => 2 ** 40, 'E60' => 2 ** 50, 'E59' => 2 ** 60,
        ],
        // piece and one
        'piece' => ['H87' => 1, 'C62' => 1],
    ];

    /**
     * units of billables matched by a pattern (regular expression without delimiters, lower case unit): pattern => code
     */
    public const BILLABLE_UNIT_PATTERNS = [
        // virtual machines (Proxmox): vCPU hours are hours. Memory / storage are given in MB / GB hours, there is no
        // unit of measure for them
        '^(total|inclusive|exceeding) cpu time in vcpu hour$' => 'HUR',
    ];

    /**
     * the tables of the unit conversion, for the client (registry of Sales: billableUnitConversion) - it converts like
     * _getUnitConversionFactor(), e.g. the quantity above the quota of a contract product in the invoice accounting
     *
     * @return array<string, array> billableUnits, billableUnitsByModel, unitOfMeasureGroups, billableUnitPatterns
     */
    public static function getUnitConversionConfig(): array
    {
        return [
            'billableUnits'         => self::BILLABLE_UNITS,
            'billableUnitsByModel'  => self::BILLABLE_UNITS_BY_MODEL,
            'unitOfMeasureGroups'   => self::UNIT_OF_MEASURE_GROUPS,
            'billableUnitPatterns'  => self::BILLABLE_UNIT_PATTERNS,
        ];
    }

    /**
     * @param string|null $unit unit of a billable (Sales_Model_Accountable_Interface::getUnit(), e.g. 'hour', 'Piece')
     * @param string|null $code unit (UN/ECE Recommendation N°20 code) of the document position
     * @param string|null $model model of the accountable (Sales_Model_InvoicePosition::model)
     * @return float|null factor to convert a quantity of $unit to $code, null if not convertible
     */
    protected function _getUnitConversionFactor(?string $unit, ?string $code, ?string $model = null): ?float
    {
        if (null === $code || '' === trim((string) $unit)) {
            // nothing to convert
            return 1.0;
        }
        [$from, $factor] = $this->_getBillableUnitOfMeasure($unit, $model);
        $to = strtoupper($code);
        if ($from === $to) {
            return $factor;
        }
        foreach (self::UNIT_OF_MEASURE_GROUPS as $sizes) {
            if (isset($sizes[$from], $sizes[$to])) {
                return $factor * $sizes[$from] / $sizes[$to];
            }
        }
        return null;
    }

    /**
     * @param string $unit unit of a billable
     * @param string|null $model model of the accountable
     * @return array{0: string, 1: float} unit of measure code and the factor from the billable's quantity to it
     */
    protected function _getBillableUnitOfMeasure(string $unit, ?string $model = null): array
    {
        $unit = strtolower(trim($unit));
        if (null !== $model && isset(self::BILLABLE_UNITS_BY_MODEL[$model][$unit])) {
            return self::BILLABLE_UNITS_BY_MODEL[$model][$unit];
        }
        if (isset(self::BILLABLE_UNITS[$unit])) {
            return self::BILLABLE_UNITS[$unit];
        }
        foreach (self::BILLABLE_UNIT_PATTERNS as $pattern => $code) {
            if (preg_match('/' . $pattern . '/', $unit)) {
                return [$code, 1.0];
            }
        }
        // the unit may be a unit of measure code already
        return [strtoupper($unit), 1.0];
    }

    /**
     * inspect creation of one record (before create)
     *
     * @param   Sales_Model_Invoice $_record
     * @return  void
     */
    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        throw new Tinebase_Exception_NotImplemented('use document invoice instead, legacy invoices are read only now');
        
        if ($_record->is_auto) {
            $this->_checkCleared($_record);
        }
        
        if (! empty($_record->number) || $_record->cleared === 'CLEARED') {
            if (! Tinebase_Core::getUser()->hasRight('Sales', Sales_Acl_Rights::SET_INVOICE_NUMBER)) {
                throw new Tinebase_Exception_AccessDenied('You have no right to set the invoice number!');
            }
            
            $this->_setNextNumber($_record);
        }

        $this->_inspectPaymentMeans($_record);
    }
    
    /**
     * checks cleared state and sets the date to the current date, also sets all billables billed
     * 
     * @param Tinebase_Record_Interface $record
     * @param Tinebase_Record_Interface $oldRecord
     */
    protected function _checkCleared(Tinebase_Record_Interface &$record, ?\Tinebase_Record_Interface $oldRecord = NULL)
    {
        $foundCustomer = NULL;
        
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__
            . ' Invoice: ' . print_r($record->toArray(), true));
        
        if (is_array($record->relations)) {
            foreach ($record->relations as $relation) {
                if ($relation['related_model'] == 'Sales_Model_Customer') {
                    $foundCustomer = $relation['related_record'];
                    break;
                }
                if ($relation['related_model'] == 'Sales_Model_Contract') {
                    $foundContractRecord = Sales_Controller_Contract::getInstance()->get($relation['related_record']['id']);
                    if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__
                        . ' Contract: ' . print_r($foundContractRecord->toArray(), true));
                    foreach ($foundContractRecord->relations as $relation) {
                        if ($relation['related_model'] == 'Sales_Model_Customer') {
                            $foundCustomer = $relation['related_record'];
                            break;
                        }
                    }
                }
            }
        }
        
        if (empty($record->address_id) && $foundCustomer) {
            $json = new Sales_Frontend_Json();
            $resolved = $json->getCustomer($foundCustomer->getId());
            //TODO FIXME!!!
            if (! empty($resolved['billing'])) {
                $record->address_id = $resolved['billing'][0]['id'];
            } else {
                throw new Tinebase_Exception_Data('You have to set a billing address!');
            }
        }
        
        // if the record hasn't been cleared before, clear billables
        if ($record->cleared == 'CLEARED' && (! $oldRecord || $oldRecord->cleared != 'CLEARED')) {

            if (!$oldRecord) {
                throw new Tinebase_Exception_SystemGeneric('you cant create cleared invoices directly');
            }

            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->log(__METHOD__ . '::' . __LINE__ . ' Clearing Invoice ' . print_r($record->toArray(), 1), Zend_Log::INFO);
            }
            
            if (! $record->date) {
                $record->date = new Tinebase_DateTime();
            }
            
            $this->_setNextNumber($record, true /*isset($oldRecord)*/);
            
            $address = Sales_Controller_Address::getInstance()->get(is_string($record->address_id) ? $record->address_id : $record->address_id->id);
            
            $string = (isset($foundCustomer['name']) ? $foundCustomer['name'] : '') . PHP_EOL;
            $string .= $address->prefix1 ? $address->prefix1 . "\n" : '';
            $string .= $address->prefix2 ? $address->prefix2 . "\n" : '';
            $string .= $address->pobox   ? $address->pobox   . "\n" : '';
            
            $string .= $address->street  ? $address->street   . "\n" : '';
            
            $poloc  = $address->postalcode ? $address->postalcode . " " : '';
            $poloc .= $address->locality ? $address->locality : '';
            
            if (! empty($poloc)) {
                $string .= $poloc . PHP_EOL;
            }
            
            $string .= $address->countryname ? $address->countryname : '';
            
            $record->fixed_address = $string;
            
            // clear all billables
            if (! empty($record->relations)) {
                foreach($record->relations as $relation) {
                    if (in_array('Sales_Model_Accountable_Interface', class_implements($relation['related_model']))) {
                        
                        if (is_array($relation['related_record'])) {
                            $rr = new $relation['related_model']($relation['related_record']);
                        } else {
                            $rr = $relation['related_record'];
                        }

                        $rr->clearBillables($record);
                        
                        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                            Tinebase_Core::getLogger()->log(__METHOD__ . '::' . __LINE__ . ' Clearing billables ' . print_r($rr->toArray(), 1), Zend_Log::INFO);
                        }
                    }
                }
            }
        }
    }

    protected function _inspectAfterSetRelatedDataUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterSetRelatedDataUpdate($updatedRecord, $record, $currentRecord);

        // TODO FIXME storno?!
        if ($updatedRecord->cleared === 'CLEARED' && $currentRecord->cleared !== 'CLEARED') {
            /** @var Sales_Model_Invoice $updatedRecord */
            $this->createXRechnungsAttachment($updatedRecord);
        }
    }

    public function createXRechnungsAttachment(Sales_Model_Invoice $invoice): void
    {
        $remove = null;
        foreach ($invoice->attachments?->filter(fn($rec) => str_ends_with($rec->name, '-xrechnung.xml') || str_ends_with($rec->name, '-xrechnung.validation.html')) ?? [] as $remove) {
            $invoice->attachments->removeRecord($remove);
        }
        if (null !== $remove) {
            Tinebase_FileSystem_RecordAttachments::getInstance()->setRecordAttachments($invoice);
        }

        try {
            $customer = $this->_getCustomerFromInvoiceRelations($invoice) ?? throw new Tinebase_Exception_SystemGeneric('invoice does not have a customer');
            Tinebase_Record_Expander::expandRecord($customer);
            if ($contract = $invoice->relations->find('type', 'CONTRACT')?->related_record) {
                Tinebase_Record_Expander::expandRecord($contract);
            }
            $debitor = null;
            /** @var Sales_Model_Contract $contract */
            if ($contract?->billing_address_id) {
                $debitor = $customer->{Sales_Model_Customer::FLD_DEBITORS}->find(fn($deb) => $deb->{Sales_Model_Debitor::FLD_BILLING}->getById($contract->getIdFromProperty('billing_address_id')), null);
            }
            if (null === $debitor) {
                $debitor = $customer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord();
            }

            $preceedingInvoice = $invoice->relations->find('type', 'REVERSAL')?->related_record;

            $vatProcedure = Sales_Config::getInstance()->{Sales_Config::VAT_PROCEDURES}->records->getById($customer->{Sales_Model_Customer::FLD_VAT_PROCEDURE});


            // type (invoice_type) => REVERSAL => storno gibt verknüpfung

            $ublInvoice = new Sales_Model_Document_Invoice([
                Sales_Model_Document_Invoice::FLD_DOCUMENT_NUMBER => $invoice->number,
                Sales_Model_Document_Invoice::FLD_DOCUMENT_DATE => $invoice->date,
                Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_START => $invoice->start_date,
                Sales_Model_Document_Invoice::FLD_SERVICE_PERIOD_END => $invoice->end_date,
                Sales_Model_Document_Invoice::FLD_DOCUMENT_CATEGORY => Sales_Controller_Document_Category::getInstance()->get(Sales_Config::getInstance()->{Sales_Config::DOCUMENT_CATEGORY_DEFAULT}),
                Sales_Model_Document_Invoice::FLD_DEBITOR_ID => $debitor,
                Sales_Model_Document_Invoice::FLD_PAYMENT_MEANS => $invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS},
                Sales_Model_Document_Invoice::FLD_CUSTOMER_ID => $customer,
                Sales_Model_Document_Invoice::FLD_CONTRACT_ID => $contract,
                Sales_Model_Document_Invoice::FLD_RECIPIENT_ID => new Sales_Model_Document_Address(
                    // the billing address of the contract, else the default one of the debitor
                    ($contract?->billing_address_id ?:
                        ($debitor->{Sales_Model_Debitor::FLD_BILLING}->find(Sales_Model_Address::FLD_IS_DEFAULT, true)
                            ?: $debitor->{Sales_Model_Debitor::FLD_BILLING}->getFirstRecord()))->toArray(), true
                ),
                // TODO FIXME do we have a FLD_CONTACT_ID?
                Sales_Model_Document_Invoice::FLD_DOCUMENT_LANGUAGE => 'de',
                Sales_Model_Document_Invoice::FLD_VAT_PROCEDURE => $customer->{Sales_Model_Customer::FLD_VAT_PROCEDURE},
                Sales_Model_Document_Invoice::FLD_BUYER_REFERENCE => $invoice->{Sales_Model_Invoice::FLD_BUYER_REFERENCE},
                Sales_Model_Document_Invoice::FLD_PURCHASE_ORDER_REFERENCE => $invoice->{Sales_Model_Invoice::FLD_PURCHASE_ORDER_REFERENCE},
                Sales_Model_Document_Invoice::FLD_PROJECT_REFERENCE => $invoice->{Sales_Model_Invoice::FLD_PROJECT_REFERENCE},
                Sales_Model_Document_Invoice::FLD_POSITIONS => [
                    new Sales_Model_DocumentPosition_Invoice([
                        Sales_Model_DocumentPosition_Invoice::FLD_TITLE => 'Gesamtbetrag gem. Anlage',
                        Sales_Model_DocumentPosition_Invoice::FLD_TYPE => Sales_Model_DocumentPosition_Invoice::POS_TYPE_PRODUCT,
                        Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY => $invoice->type === 'REVERSAL' ? -1 : 1,
                        Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE => abs($invoice->price_gross),
                        Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_GROSS,
                        Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE => $invoice->sales_tax,
                        Sales_Model_DocumentPosition_Invoice::FLD_REVERSAL => $invoice->type === 'REVERSAL',
                    ], true),
                ],
                Sales_Model_Document_Invoice::FLD_PRECURSOR_DOCUMENTS => $preceedingInvoice ? new Tinebase_Record_RecordSet(Tinebase_Model_DynamicRecordWrapper::class, [
                    new Tinebase_Model_DynamicRecordWrapper([
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => new Sales_Model_Document_Invoice([
                                Sales_Model_Document_Invoice::FLD_DOCUMENT_NUMBER => $preceedingInvoice->number,
                                Sales_Model_Document_Invoice::FLD_DOCUMENT_DATE => $preceedingInvoice->date,
                            ], true),
                        Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME => Sales_Model_Document_Invoice::class,
                    ])
                ]) : null,
            ]);

            if (count($vatProcedure->{Sales_Model_EDocument_VATProcedure::FLD_VATEX} ?? []) === 1) {
                $ublInvoice->{Sales_Model_Document_Abstract::FLD_VATEX_ID} = Sales_Controller_EDocument_VATEX::getInstance()->getByCode($vatProcedure->{Sales_Model_EDocument_VATProcedure::FLD_VATEX}[0]);
            }

            if (empty($invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS}) || 0 === $invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS}->count()) {
                $ublInvoice->{Sales_Model_Document_Invoice::FLD_PAYMENT_MEANS} =
                    $debitor->{Sales_Model_Debitor::FLD_PAYMENT_MEANS}->filter(Sales_Model_PaymentMeans::FLD_DEFAULT, true);
            }

            if (is_numeric($invoice->credit_term)) {
                $ublInvoice->{Sales_Model_Document_Invoice::FLD_PAYMENT_TERMS} = $invoice->credit_term;
            }

            $ublInvoice->calculatePricesIncludingPositions();

            if (!($stream = fopen('php://temp', 'r+'))) {
                throw new Tinebase_Exception('cant create temp stream');
            }
            fwrite($stream, $ublInvoice->toUbl());
            rewind($stream);

            if (Sales_Config::getInstance()->{Sales_Config::EDOCUMENT}->{Sales_Config::VALIDATION_SVC}) {
                $validationResult = (new Sales_EDocument_Service_Validate())->validateXRechnung($stream);
                rewind($stream); // redundant, but cheap and good for readability
                if (!empty($validationResult['errors'])) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                        Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                            . ' edocument validation service reported errors: ' . print_r($validationResult['errors'], true));
                    }
                    throw new Tinebase_Exception_HtmlReport($validationResult['html'], 'Validation Errors');
                }
            } else {
                if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                    Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                        . ' edocument validation service not configured, skipping! created xrechnung is not validated!');
                }
            }

            $attachmentName = str_replace('/', '_', $customer->getTitle() . '_' . $invoice->number . '-xrechnung.xml');
            Tinebase_FileSystem_RecordAttachments::getInstance()->addRecordAttachment($invoice, $attachmentName, $stream);
            Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($invoice);
        } catch (Tinebase_Exception_HtmlReport $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' ' . $e->getMessage());
            }

            Tinebase_TransactionManager::getInstance()->rollBack();
            $transaction = Tinebase_RAII::getTransactionManagerRAII();
            /** @var Sales_Model_Invoice $invoice */
            $invoice = $this->get($invoice->getId());

            $stream = fopen('php://temp', 'w+');
            fwrite($stream, $e->getHtml());
            rewind($stream);

            foreach ($invoice->attachments->filter(fn($rec) => str_ends_with($rec->name, '-xrechnung.xml') || str_ends_with($rec->name, '-xrechnung.validation.html')) ?? [] as $remove) {
                $invoice->attachments->removeRecord($remove);
            }
            $invoice->attachments->addRecord(new Tinebase_Model_Tree_Node([
                'name' => str_replace('/', '-', $customer->getTitle() . '_' . $invoice->number . '-xrechnung.validation.html'),
                'tempFile' => $stream,
            ], true));

            $this->update($invoice);
            $transaction->release();

            throw $e;
        } catch (Exception $e) {
            Tinebase_Exception::log($e, additionalData: ['invoice id: ' . $invoice->getId()]);
            throw $e;
        }
    }

    /**
     * inspects delete action
     *
     * @param array $_ids
     * @return array of ids to actually delete
     */
    protected function _inspectDelete(array $_ids)
    {
        throw new Tinebase_Exception_NotImplemented('use document invoice instead, legacy invoices are read only now');

        $records = $this->_backend->getMultiple($_ids);
        
        $invoicePositionController = Sales_Controller_InvoicePosition::getInstance();
        $contractController = Sales_Controller_Contract::getInstance();
        
        foreach ($records as $record) {
            if (! $record->is_auto) {
                continue;
            }
            
            if ($record->cleared == 'CLEARED') {
                // cleared invoices must not be deleted
                throw new Sales_Exception_InvoiceAlreadyClearedDelete();
                
            } else {
                // try to find a invoice after this one
                
                // there should be a contract
                $contractRelation = Tinebase_Relations::getInstance()->getRelations(
                    'Sales_Model_Invoice',
                    'Sql', $record->getId(),
                    NULL,
                    array(),
                    TRUE,
                    array('Sales_Model_Contract')
                )->getFirstRecord();
                
                if ($contractRelation) {
                    $contract = $contractRelation->related_record;
                    
                    // get all invoices related to this contract. throw exception if a follwing invoice has been found
                    $invoiceRelations = Tinebase_Relations::getInstance()->getRelations('Sales_Model_Contract', 'Sql', $contract->getId(), NULL, array(), TRUE, array('Sales_Model_Invoice'));
                    foreach ($invoiceRelations as $invoiceRelation) {
                        if ($invoiceRelation->related_record) {
                            if ($record->getId() !== $invoiceRelation->related_record->getId() && $record->creation_time < $invoiceRelation->related_record->creation_time) {
                                throw new Sales_Exception_DeletePreviousInvoice();
                            }
                        }
                    }
                    $this->_currentBillingContract = $contract;
                    $productAggregates = $this->_findProductAggregates();
                } else {
                    if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                        . ' Could not find contract relation -> skip contract handling');
                    $contract = null;
                    $productAggregates = array();
                }
                
                // remove invoice_id from billables
                $filter = new Sales_Model_InvoicePositionFilter(array());
                $filter->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $record->getId())));
                $invoicePositions = $invoicePositionController->search($filter);
                
                $allModels = array_unique($invoicePositions->model);
                
                foreach ($allModels as $model) {
                    
                    if ($model == 'Sales_Model_ProductAggregate') {
                        continue;
                    }
                    
                    $billableControllerName = $model::getBillableControllerName();
                    $billableFilterName     = $model::getBillableFilterName();
                    
                    $filterInstance = new $billableFilterName(array());
                    $filterInstance->addFilter(new Tinebase_Model_Filter_Text(
                        array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $record->getId())
                    ));
                    
                    
                    // TODO move this to Timetracker (as on delete hook/fn)
                    if ($model == 'Timetracker_Model_Timeaccount') {
                        // prevent throwing of Tinebase_Exception_Confirmation for closed accounts (see \Timetracker_Controller_Timesheet::_checkGrant)
                        $billableControllerName::getInstance()->setRequestContext([
                            'skipClosedCheck' => true,
                        ]);
                        $billableControllerName::getInstance()->updateMultiple($filterInstance, array('invoice_id' => NULL));
                        $billableControllerName::getInstance()->setRequestContext([]);
                      
                        // set invoice ids of the timeaccounts
                        $filterInstance = new Timetracker_Model_TimeaccountFilter(array());
                        $filterInstance->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'invoice_id', 'operator' => 'equals', 'value' => $record->getId())));
                        $filterInstance->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'status', 'operator' => 'equals', 'value' => Timetracker_Model_Timeaccount::STATUS_BILLED)));
                        $filterInstance->addFilter(new Tinebase_Model_Filter_Text(array('field' => 'cleared_at', 'operator' => 'isnull', 'value' => '')));
                        
                        Timetracker_Controller_Timeaccount::getInstance()->updateMultiple($filterInstance, array('invoice_id' => NULL, 'status' => Timetracker_Model_Timeaccount::STATUS_TO_BILL));
                    } else {
                        $billableControllerName::getInstance()->updateMultiple($filterInstance, array('invoice_id' => NULL));
                    }
                }
                
                // delete invoice positions
                $invoicePositionController->delete($invoicePositions->getArrayOfIds());
                
                // set last_autobill a period back
                if ($contract) {
                    //find the month of each productAggregate we have to set it back to
                    $undoProductAggregates = array();
                    $paController = Sales_Controller_ProductAggregate::getInstance();
                    
                    foreach($invoicePositions as $inPos)
                    {
                        if ($inPos->model != 'Sales_Model_ProductAggregate')
                            continue;
                        
                        //if we didnt find a month for the productAggreagte yet or if the month found is greater than the one we have at hands
                        if ( !isset($undoProductAggregates[$inPos->accountable_id]) || strcmp($undoProductAggregates[$inPos->accountable_id], $inPos->month) > 0 )
                        {
                            $undoProductAggregates[$inPos->accountable_id] = $inPos->month;
                        }
                    }

                    $isLastInvoice = false;
                    if (0 === $this->_backend->searchCount(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                        Sales_Model_Invoice::class, [
                            ['field' => 'contract', 'operator' => 'equals', 'value' => $contract->getId()],
                            ['field' => 'id', 'operator' => 'notin', 'value' => $_ids],
                        ]
                    ))) {
                        $isLastInvoice = true;
                    }
                    
                    foreach($productAggregates as $productAggregate) {
                        
                        if (!$productAggregate->last_autobill)
                            continue;
                        if ($isLastInvoice) {
                            $productAggregate->last_autobill = NULL;
                        } elseif ( !isset($undoProductAggregates[$productAggregate->id]) ) {
                            $product = $this->_cachedProducts->getById($productAggregate->product_id);
                            if (! $product) {
                                $product = Sales_Controller_Product::getInstance()->get($productAggregate->product_id);
                                $this->_cachedProducts->addRecord($product);
                            }
                            if ($product->accountable == 'Sales_Model_Product' || ($record->date != null && $record->date->isLater($productAggregate->last_autobill))) {
                                continue;
                            }
                            
                            $productAggregate->last_autobill->subMonth($productAggregate->interval);
                        } else {
                            
                            $productAggregate->last_autobill = new Tinebase_DateTime($undoProductAggregates[$productAggregate->id] . '-01 00:00:00', 'UTC');
                            if ($productAggregate->billing_point == 'begin') {
                                $productAggregate->last_autobill->subMonth($productAggregate->interval);
                            }
                            if ( $productAggregate->start_date && $productAggregate->last_autobill < $productAggregate->start_date) {
                                if ($productAggregate->last_autobill < $productAggregate->start_date || ($productAggregate->billing_point == 'end' && $productAggregate->last_autobill == $productAggregate->start_date)) {
                                    $productAggregate->last_autobill = NULL;
                                }
                            }
                        }
                        $paController->update($productAggregate);
                    }
                }
            }
        }
        
        return $_ids;
    }

    protected function _inspectPaymentMeans(Sales_Model_Invoice $invoice): void
    {
        if ($invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS} instanceof Tinebase_Record_RecordSet) {
            if ($invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS}->count() === 1) {
                $invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS}->{Sales_Model_PaymentMeans::FLD_DEFAULT} = true;
            } elseif ($invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS}->count() > 1 && $invoice->{Sales_Model_Invoice::FLD_PAYMENT_MEANS}->filter(Sales_Model_PaymentMeans::FLD_DEFAULT, true)->count() !== 1) {
                throw new Tinebase_Exception_SystemGeneric(Tinebase_Translation::getDefaultTranslation(Sales_Config::APP_NAME)->_('payment means need to have one default record'));
            }
        }
    }

    /**
     * inspect update of one record (before update)
     *
     * @param   Sales_Model_Invoice $_record the update record
     * @param   Sales_Model_Invoice $_oldRecord the current persistent record
     * @return  void
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        throw new Tinebase_Exception_NotImplemented('use document invoice instead, legacy invoices are read only now');

        if ($_record->number != $_oldRecord->number) {
            if (! Tinebase_Core::getUser()->hasRight('Sales', Sales_Acl_Rights::SET_INVOICE_NUMBER)) {
                throw new Tinebase_Exception_AccessDenied('You have no right to set the invoice number!');
            }
            $this->_setNextNumber($_record);
        }

        // 2022-06-23 - cweiss - why to do this for is_auto only? see #203517
//        if (! $_record->is_auto) {
//            return;
//        }
        
        if ($_oldRecord->cleared == 'CLEARED') {
            $diff = $_record->diff($_oldRecord);
            $diff = $diff['diff'];
            
            $allowChange = array('relations', 'notes', 'tags', 'attachments', 'description', 'created_by', 'creation_time',
                'last_modified_by', 'last_modified_time', 'is_deleted', 'deleted_by', 'deleted_time', 'date', 'start_date', 'end_date', 'seq',
                'last_datev_send_date'
            );
            
            foreach($allowChange as $field) {
                unset($diff[$field]);
            }
            
            if (! empty($diff)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Differences found: ' . print_r($diff, 1));
                }
                throw new Sales_Exception_InvoiceAlreadyClearedEdit();
            }
        }
        $this->_checkCleared($_record, $_oldRecord);

        $this->_inspectPaymentMeans($_record);
    }

    /**
     * check if user has the right to manage invoices
     *
     * @param string $_action {get|create|update|delete}
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_AreaLocked
     */
    protected function _checkRight($_action)
    {
        switch ($_action) {
            case 'create':
            case 'update':
            case 'delete':
                throw new Tinebase_Exception_NotImplemented('use document invoice instead, legacy invoices are read only now');
                /*if (! Tinebase_Core::getUser()->hasRight('Sales', Sales_Acl_Rights::MANAGE_INVOICES)) {
                    throw new Tinebase_Exception_AccessDenied("You don't have the right to manage invoices!");
                }
                break;*/
        }

        parent::_checkRight($_action);
    }

    /**
     * @param Sales_Model_Invoice $invoice
     * @return array|Tinebase_Record_RecordSet
     */
    protected function _getTimeaccountPositionsForInvoice(Sales_Model_Invoice $invoice) {
        return Sales_Controller_InvoicePosition::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Sales_Model_InvoicePosition::class,
            [
                [
                    'field' => 'invoice_id',
                    'operator' => 'AND',
                    'value' => [
                        [
                            'field' => ':id',
                            'operator' => 'equals',
                            'value' => $invoice->getId()
                        ]
                    ]
                ],
                ['field' => 'model', 'operator' => 'equals', 'value' => Timetracker_Model_Timeaccount::class]
            ])
        );
    }


    /**
     * @param $files
     * @return string
     * @throws Tinebase_Exception
     */
    protected function _mergePdfFiles($files) {
        $mergedPdf = Tinebase_TempFile::getTempPath();
        file_put_contents($mergedPdf, Tinebase_Core::getPreviewService()->mergePdfFiles($files, true));

        return $mergedPdf;
    }

    public function createAutoInvoicesTask()
    {
        try {
            $this->createAutoInvoices(checkUpdate: true);
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
            return false;
        }

        return true;
    }
}
