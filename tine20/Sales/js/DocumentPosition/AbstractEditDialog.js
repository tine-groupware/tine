/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.Sales');

Tine.Sales.AbstractEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {
    initComponent() {
        Tine.Sales.AbstractEditDialog.superclass.initComponent.call(this);
        
        // @TODO add filter for product_id
        
        this.getForm().findField('product_id').on('select', this.onProductSelect, this);
    },

    onProductSelect(combo, record, idx) {
        const lang = this.localizedLangPicker?.getValue() ||_.get(this.app.getRegistry().get('config'), 'languagesAvailable.definition.default.default')

        this.record.setFromProduct(record, lang, this.documentEditDialog.record.getData());
        this.onRecordLoad();
    },

    /**
     * a product position doesn't need a product (manual position, like in the quickadd): defaults for a new position
     * and when the type is changed to a product type
     */
    setManualProductDefaults() {
        const vatProcedure = this.documentEditDialog?.record?.get('vat_procedure');
        this.record.setManualProductDefaults(vatProcedure, null);
        ['quantity', 'unit_price_type', 'unit_price', 'position_discount_type', 'position_discount_sum', 'sales_tax_rate'].forEach((fieldName) => {
            this.getForm().findField(fieldName)?.setValue(this.record.get(fieldName));
        });

        if (!this.record.get('unit')) {
            this.recordClass.getDefaultUnit().then((unit) => {
                if (unit && !this.isDestroyed && !this.record.get('unit')) {
                    this.record.set('unit', unit);
                    this.getForm().findField('unit')?.setValue(unit);
                }
            });
        }
    },

    checkStates() {
        if (this.loadRequest) {
            return _.delay(_.bind(this.checkStates, this), 250);
        }
        Tine.Sales.AbstractEditDialog.superclass.checkStates.call(this);

        const type = this.record.get('type');
        const isProductType = this.record.isProductType();

        // NOTE: the first check is the load: only a new (empty) position gets defaults, not e.g. a set / bundle
        //       position without price
        const isFirstCheck = this.lastCheckedIsProductType === undefined;
        const isNewPosition = !this.record.get('title') && !this.record.get('product_id');
        if (isProductType && (isFirstCheck ? isNewPosition : !this.lastCheckedIsProductType)) {
            this.setManualProductDefaults();
        }
        this.lastCheckedIsProductType = isProductType;

        this.getForm().items.items.forEach((field) => {
            // NOTE: the position (number, sorting) is needed for all types - clearing it moves the position
            const isGenericField = ['type', 'pos_number', 'title', 'grouping', 'sorting'].concat(type === 'TEXT' ? 'description' : []).indexOf(field.name) >= 0;

            // manage type relevant fields
            const isTypeField = isProductType || isGenericField;
            field[!isTypeField ? 'hide' : 'show']();
            if (!isTypeField) {
                field.setValue(null);
                if (field.clearValue) field.clearValue();
            }

            field.setDisabled(!!this.fixedFields.get(field.name));

            this.currencySymbol && _.isFunction(field.setCurrencySymbol) ? field.setCurrencySymbol(this.currencySymbol) : null;
        });
        if (isProductType) {
            this.record.computePrice();
            ['position_price', 'net_price', 'sales_tax', 'gross_price'].forEach((fieldName) => {
                this.getForm().findField(fieldName).setValue(this.record.get(fieldName));
            });
        }
        _.defer(_.bind(this.doLayout, this));
    }
    
});


Tine.Sales.DocumentPosition_OfferEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});

Tine.Sales.DocumentPosition_OrderEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});

Tine.Sales.DocumentPosition_InvoiceEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});

Tine.Sales.DocumentPosition_DeliveryEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});

Tine.Sales.DocumentPosition_PurchaseInvoiceEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});