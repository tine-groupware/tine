/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 */
import { confirmPriceTypeOfProduct } from './priceTypeOfProduct';

Ext.ns('Tine.Sales');

Tine.Sales.AbstractEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {
    initComponent() {
        Tine.Sales.AbstractEditDialog.superclass.initComponent.call(this);
        
        // @TODO add filter for product_id
        
        this.getForm().findField('product_id').on('select', this.onProductSelect, this);

        // NOTE: a new position gets the default unit with the first check of the states (setManualProductDefaults),
        //       before the dialog commits the record after the load - set later, the unit was a change and the dialog
        //       asked "Leave site?" on cancel without any change of the user. Only a new position waits for it, the
        //       others load without delay.
        this.on('load', (editDialog, record, ticketFn) => {
            if (this.defaultUnit !== undefined || !this.isNewPosition(record)) return;
            const ticket = ticketFn();
            this.recordClass.getDefaultUnit().then((unit) => {
                this.defaultUnit = unit;
            }).finally(ticket);
        });
    },

    /**
     * a product was picked: take over its values - if the position has own values already, ask first. "no" only
     * references the product and keeps the values of the position
     */
    async onProductSelect(combo, product) {
        const lang = this.localizedLangPicker?.getValue() ||_.get(this.app.getRegistry().get('config'), 'languagesAvailable.definition.default.default')
        // NOTE: the record still has the values of before the selection (form → record happens in checkStates)
        const previousProduct = this.record.get('product_id');
        const form = this.getForm();
        const hasValues = ['title', 'description', 'unit_price'].some((fieldName) => form.findField(fieldName)?.getValue());

        const answer = !hasValues ? 'yes' : await Ext.MessageBox.show({
            icon: Ext.MessageBox.QUESTION,
            buttons: Ext.MessageBox.YESNOCANCEL,
            title: this.app.formatMessage('Apply Product Values?'),
            msg: this.app.formatMessage('Apply the title, description, unit, price and tax rate of the product to this position? With "No" only the product is referenced and the current values of the position are kept.'),
        });

        if (answer === 'cancel') {
            if (previousProduct) {
                combo.setValue(previousProduct);
            } else {
                combo.clearValue();
            }
            return;
        }

        // values entered in the form so far
        this.onRecordUpdate();
        if (answer === 'yes') {
            // the position stays where it is, quantity and discount are no product values (a new position gets the
            // defaults of the product, like in the quickadd)
            const keep = hasValues ? ['sorting', 'grouping', 'quantity', 'position_discount_type', 'position_discount_percentage', 'position_discount_sum'] : ['sorting'];
            const kept = _.pickBy(_.pick(this.record.data, keep), (value) => value !== null && value !== undefined);

            this.record.setFromProduct(product, lang, this.documentEditDialog.record.getData());
            Object.keys(kept).forEach((fieldName) => this.record.set(fieldName, kept[fieldName]));

            // NOTE: like in the quickadd - the unit of a position is a record, products may still have a keyfield
            //       unit (e.g. 'PIECE')
            if (this.record.get('unit') && !Ext.isObject(this.record.get('unit'))) {
                this.record.set('unit', await this.recordClass.getDefaultUnit());
            }

            // the price type of the product doesn't fit the one of the debitor: ask whether to convert the price.
            // NOTE: the form shows the values of the product first - while the question is open, the dialog takes the
            //       values of the form into the record (checkStates), which would bring back the values of before
            this.record.computePrice();
            this.onRecordLoad();
            const salesDocument = this.documentEditDialog?.record;
            await confirmPriceTypeOfProduct(this.app, [this.record], salesDocument?.get('debitor_id')?.price_type,
                salesDocument?.get('vat_procedure'));
        } else {
            this.record.set('product_id', product.data);
        }
        this.record.computePrice();
        this.onRecordLoad();
    },

    /**
     * a new (empty) position gets the defaults of a manual product position, not e.g. a set / bundle position without
     * price
     *
     * @param {Tine.Sales.Model.DocumentPosition_Invoice} record
     * @return {Boolean}
     */
    isNewPosition(record) {
        return !record.get('title') && !record.get('product_id');
    },

    /**
     * a product position doesn't need a product (manual position, like in the quickadd): defaults for a new position
     * and when the type is changed to a product type
     */
    setManualProductDefaults() {
        const vatProcedure = this.documentEditDialog?.record?.get('vat_procedure');
        this.record.setManualProductDefaults(vatProcedure, this.defaultUnit || null, this.documentEditDialog?.record?.get('debitor_id')?.price_type);
        ['quantity', 'unit', 'unit_price_type', 'unit_price', 'position_discount_type', 'position_discount_sum', 'sales_tax_rate'].forEach((fieldName) => {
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

    /**
     * the fields of the prices are hidden and empty for headings, texts and page breaks (see checkStates) - but an empty
     * money field gives 0, which would be a change of the position (and the dialog asked "Seite verlassen?" on
     * cancel): computePrice clears the prices of these types again
     */
    onRecordUpdate() {
        Tine.Sales.AbstractEditDialog.superclass.onRecordUpdate.apply(this, arguments);
        if (this.record.get('type') && !this.record.isProductType()) {
            this.record.computePrice();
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
        if (isProductType && (isFirstCheck ? this.isNewPosition(this.record) : !this.lastCheckedIsProductType)) {
            this.setManualProductDefaults();
        }
        this.lastCheckedIsProductType = isProductType;

        this.getForm().items.items.forEach((field) => {
            // NOTE: the position (number, sorting) is needed for all types - clearing it moves the position
            //       tags belong to every position type
            const isGenericField = ['type', 'pos_number', 'title', 'grouping', 'sorting', 'tags'].concat(type === 'TEXT' ? 'description' : []).indexOf(field.name) >= 0;

            // manage type relevant fields
            const isTypeField = isProductType || isGenericField;
            // the tags field is a hidden field of the tags panel, it only carries the value - showing it renders an empty
            // input in the tags panel
            if (!(field instanceof Tine.widgets.tags.TagFormField)) {
                field[!isTypeField ? 'hide' : 'show']();
            }
            if (!isTypeField) {
                field.setValue(null);
                if (field.clearValue) field.clearValue();
            }

            field.setDisabled(!!this.fixedFields.get(field.name));

            this.currencySymbol && _.isFunction(field.setCurrencySymbol) ? field.setCurrencySymbol(this.currencySymbol) : null;
        });
        if (isProductType) {
            this.record.computePrice();
            // NOTE: without unit price the discount and the tax rate are empty too, without quantity also the unit and
            //       the price (see computePrice)
            ['position_price', 'net_price', 'sales_tax', 'gross_price'].concat(
                this.record.get('unit_price') === null ? ['position_discount_sum', 'sales_tax_rate'] : [],
                this.record.get('quantity') === null ? ['quantity', 'unit', 'unit_price'] : []
            ).forEach((fieldName) => {
                this.getForm().findField(fieldName)?.setValue(this.record.get(fieldName), this.record);
            });
        } else if (type) {
            // the discount field (hidden) initializes the empty prices of the position with 0 / SUM (checkState of
            // Tine.widgets.form.DiscountField) - no values of a heading, text or page break
            this.record.computePrice();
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

Tine.Sales.DocumentPosition_CreditEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});

Tine.Sales.DocumentPosition_PurchaseInvoiceEditDialog = Ext.extend(Tine.Sales.AbstractEditDialog, {

});