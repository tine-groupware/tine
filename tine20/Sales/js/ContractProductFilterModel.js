/**
 * Tine 2.0
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2017-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

Ext.ns('Tine.Sales');

/**
 * the products of contracts (Sales_Model_Filter_ContractProductAggregateFilter)
 * - defined by: the fields of the products of the contract (product aggregates), e.g. the product or no invoice position
 * - contains: the names of the products (the filter of before)
 *
 * @namespace   Tine.Sales
 * @class       Tine.Sales.ContractProductFilterModel
 * @extends     Tine.widgets.grid.ForeignRecordFilter
 */
Tine.Sales.ContractProductFilterModel = Ext.extend(Tine.widgets.grid.ForeignRecordFilter, {

    // private
    field: 'products',
    linkType: 'foreignId',
    defaultOperator: 'definedBy',

    initComponent: function() {
        this.app = Tine.Tinebase.appMgr.get('Sales');
        this.label = this.app.i18n._('Products');
        this.foreignRecordClass = Tine.Sales.Model.ProductAggregate;

        Tine.Sales.ContractProductFilterModel.superclass.initComponent.call(this);

        // NOTE: after the init of the superclass - it allows only definedBy for dependent records (the products of
        //       the contract)
        this.operators = ['definedBy', 'contains'];
    },

    // NOTE: ForeignRecordFilter sends every operator it doesn't map as definedBy - contains stays contains
    operatorRenderer: function(filter, el) {
        const operator = Tine.Sales.ContractProductFilterModel.superclass.operatorRenderer.apply(this, arguments);
        const getValue = operator.getValue;
        operator.getValue = () => operator.origGetValue() === 'contains' ? 'contains' : getValue();
        return operator;
    },

    // contains: a text field (the names of the products), definedBy: the definition of the product aggregates
    valueRenderer: function(filter, el) {
        if ((filter.get('operator') || this.defaultOperator) === 'contains') {
            return Tine.widgets.grid.FilterModel.prototype.valueRenderer.call(this, filter, el);
        }
        return Tine.Sales.ContractProductFilterModel.superclass.valueRenderer.call(this, filter, el);
    }
});

Tine.widgets.grid.FilterToolbar.FILTERS['sales.contract-product'] = Tine.Sales.ContractProductFilterModel;
