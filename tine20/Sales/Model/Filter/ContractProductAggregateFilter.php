<?php
/**
 * Tine 2.0
 *
 * @package     Sales
 * @subpackage  Filter
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2017-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the products of contracts (product aggregates)
 *
 * - definedBy / notDefinedBy: by the fields of the product aggregates, e.g. contracts with a product that has no
 *   invoice position yet: [['field' => 'invoice_position_number', 'operator' => 'equals', 'value' => '']]
 * - contains: the names of the products (the filter of before, e.g. in saved favorites)
 *
 * @package     Sales
 * @subpackage  Filter
 */
class Sales_Model_Filter_ContractProductAggregateFilter extends Tinebase_Model_Filter_ForeignRecords
{
    /**
     * @var array list of allowed operators
     */
    protected $_operators = [
        'definedBy',
        'notDefinedBy',
        'contains',
    ];

    /**
     * set options
     *
     * @param array $_options
     */
    protected function _setOptions(array $_options)
    {
        parent::_setOptions(array_merge([
            'refIdField'    => 'contract_id',
            'controller'    => Sales_Controller_ProductAggregate::class,
            'filtergroup'   => Sales_Model_ProductAggregateFilter::class,
        ], $_options));
    }

    /**
     * set value
     *
     * @param mixed $_value
     */
    public function setValue($_value)
    {
        if ('contains' === $this->_operator) {
            $this->_orgValue = $_value;
            $this->_value = $_value;
            $this->_valueIsNull = false;
            return;
        }

        parent::setValue($_value);
    }

    /**
     * NOTE: a sub filter with an empty value is a condition on that field (e.g. "invoice position equals ''": a
     *       product without invoice position), not "without products" as for other foreign records - only an empty
     *       sub filter is
     *
     * @param mixed $_value
     * @return bool
     */
    protected function isValueNull($_value): bool
    {
        return empty($_value);
    }

    /**
     * appends sql to given select statement
     *
     * @param Zend_Db_Select                $_select
     * @param Tinebase_Backend_Sql_Abstract $_backend
     */
    public function appendFilterSql($_select, $_backend)
    {
        if ('contains' === $this->_operator) {
            $this->_appendProductNameFilterSql($_select, $_backend);
            return;
        }

        parent::appendFilterSql($_select, $_backend);
    }

    /**
     * returns array with the filter settings of this filter
     *
     * @param  bool $_valueToJson resolve value for json api?
     * @return array
     */
    public function toArray($_valueToJson = false)
    {
        if ('contains' === $this->_operator) {
            $result = [
                'field'     => $this->_field,
                'operator'  => $this->_orgOperator,
                'value'     => $this->_value,
            ];
            if ($this->_id) {
                $result['id'] = $this->_id;
            }
            return $result;
        }

        return parent::toArray($_valueToJson);
    }

    /**
     * contracts with a product whose name contains the value
     *
     * @param Zend_Db_Select                $_select
     * @param Tinebase_Backend_Sql_Abstract $_backend
     */
    protected function _appendProductNameFilterSql($_select, $_backend)
    {
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Product::class, [
            ['field' => 'query', 'operator' => $this->_operator, 'value' => $this->_value]
        ]);
        $productIds = Sales_Controller_Product::getInstance()
            ->search($filter, new Tinebase_Model_Pagination(), false, true);

        $filter = new Tinebase_Model_Filter_FilterGroup();
        $filter->addFilter(new Tinebase_Model_Filter_Id([
            'field' => 'product_id',
            'operator' => 'in',
            'value' => $productIds,
        ]));
        $contractIds = Sales_Controller_ProductAggregate::getInstance()->search($filter)->contract_id;

        $field = $_backend->getAdapter()->quoteIdentifier($_backend->getTableName() . '.id');
        $_select->where($field . ' IN (?)', empty($contractIds) ? new Zend_Db_Expr('NULL') : $contractIds);
    }
}
