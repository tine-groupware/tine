/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import DocumentMixin from '../Document/AbstractMixin'

let defaultUnitPromise = null

const AbstractMixin = {
    parentOnly() {
        console.error('parentOnly');
    },
    parent() {
        console.error('parent');
    },

    setFromProduct(product, lang, document) {
        const productClass = Tine.Sales.Model.Product;
        const productData = product.data || product;
        const vatProcedure = _.get(document, 'vat_procedure', 'standard');

        if (!lang) {
            const languagesAvailableDef = _.get(productClass.getModelConfiguration(), 'languagesAvailable')
            const keyFieldDef = Tine.Tinebase.widgets.keyfield.getDefinition(_.get(languagesAvailableDef, 'config.appName', productClass.getMeta('appName')), languagesAvailableDef.name)
            lang = keyFieldDef.default
        }
        const genericFieldNames = Tine.Tinebase.Model.modlogFields.reduce((a, f) => {return a.concat(f.name);}, [this.constructor.getMeta('idProperty')]);
        Object.keys(productData).forEach((fieldName) => {
            if (genericFieldNames.indexOf(fieldName) < 0 && this.constructor.hasField(fieldName)) {
                const value = _.get(productClass.getField(fieldName), 'fieldDefinition.config.specialType') === 'localizedString' ?
                    _.find(productData[fieldName], { language: lang })?.text || _.get(productData, `${fieldName}[0].text`) : productData[fieldName];
                this.set(fieldName, value);
            }
        });

        this.set('type', 'PRODUCT');
        this.set('title', _.find(productData['name'], { language: lang })?.text || _.get(productData, 'name[0].text'));
        this.set('product_id', productData);
        this.set('quantity', 1);
        this.set('position_discount_type', 'SUM');
        this.set('position_discount_percentage', 0);
        this.set('position_discount_sum', 0);
        this.set('unit_price_type', productData.salesprice_type || 'net');
        this.set('unit_price', productData.salesprice||0);
        this.set('sales_tax_rate', productData.salestaxrate || 0)
        this.set('grouping', productData.default_grouping);
        this.set('sorting', productData.default_sorting);

        if (vatProcedure !== 'standard' && this.get('unit_price_type') === 'gross') {
            this.computePrice();
            this.set('unit_price', this.get('unit_price') - (this.get('sales_tax') || 0))
            this.set('unit_price_type', 'net')
            this.set('sales_tax_rate', 0)
        }

        this.computePrice();
        this.commit();
    },

    /**
     * defaults of a product position without product (manual position) - only for the values that are not set yet
     *
     * @param {String} vatProcedure of the document
     * @param {Object} unit (record data), see getDefaultUnit()
     * @param {String} priceType of the debitor of the document (net / gross) - gross only with the standard vat procedure
     */
    setManualProductDefaults(vatProcedure, unit, priceType) {
        const debitorPriceType = priceType === 'gross' && (!vatProcedure || vatProcedure === 'standard') ? 'gross' : null;
        // the price type of the debitor replaces the default of the model (net) - as long as no price was entered
        if (debitorPriceType && this.get('unit_price_type') === 'net' && !this.get('unit_price')) {
            this.set('unit_price_type', debitorPriceType);
        }
        const defaults = {
            quantity: 1,
            unit,
            unit_price_type: debitorPriceType || 'net',
            unit_price: 0,
            position_discount_type: 'SUM',
            position_discount_sum: 0,
            sales_tax_rate: vatProcedure && vatProcedure !== 'standard' ? 0 : Tine.Tinebase.configManager.get('salesTax'),
            // NOTE: computed below - purchase invoice positions don't compute them (entered by the user)
            position_price: 0,
            net_price: 0,
            sales_tax: 0,
            gross_price: 0,
        };
        Object.keys(defaults).forEach((fieldName) => {
            if ([null, undefined, ''].indexOf(this.get(fieldName)) >= 0) {
                this.set(fieldName, defaults[fieldName]);
            }
        });
        this.computePrice();
    },

    clearPrice() {
        this.constructor.priceFields.forEach((fieldName) => this.set(fieldName, null));
    },

    /**
     * the unit price in the given price type (net / gross), with the tax rate of the position
     *
     * @param {String} priceType net / gross
     * @return {Number|null}
     */
    getUnitPriceOfType(priceType) {
        const unitPrice = this.get('unit_price');
        if ([null, undefined, ''].indexOf(unitPrice) >= 0 || priceType === this.get('unit_price_type')) {
            return unitPrice;
        }
        const factor = 1 + (this.get('sales_tax_rate') || 0) / 100;
        return this.constructor.toFixed(priceType === 'gross' ? unitPrice * factor : unitPrice / factor);
    },

    /**
     * converts the unit price into the given price type (net / gross) and computes the prices again
     *
     * @param {String} priceType net / gross
     */
    convertPriceType(priceType) {
        if (priceType === this.get('unit_price_type')) return;
        this.set('unit_price', this.getUnitPriceOfType(priceType));
        this.set('unit_price_type', priceType);
        this.computePrice();
    },

    computePrice() {
        if (this.isProductType()) {
            // NOTE: like Sales_Model_DocumentPosition_Abstract::computePrice()
            // no quantity (e.g. cleared for a heading or text entered as normal position): no unit and no unit price
            // either - and so no prices (below). The price type stays like for a cleared price (needed by the form)
            if ([null, undefined, ''].indexOf(this.get('quantity')) >= 0) {
                this.set('quantity', null);
                this.set('unit', null);
                this.set('unit_price', null);
            }
            // no unit price (e.g. cleared, or a part of a bundle): no prices and no tax rate - nothing to print or to sum up
            if ([null, undefined, ''].indexOf(this.get('unit_price')) >= 0) {
                ['position_price', 'position_discount_sum', 'position_discount_percentage', 'net_price', 'sales_tax_rate',
                    'sales_tax', 'gross_price'].forEach((fieldName) => this.set(fieldName, null));
                return;
            }
            const price = this.constructor.toFixed(this.get('unit_price') * this.get('quantity'));
            this.set('position_price', price);
            const discount = this.get('position_discount_type') === 'SUM' ? this.get('position_discount_sum') :
                (price / 100 * this.get('position_discount_percentage'));
            // the amount of a percentage discount (like the server), e.g. after the quantity or the percentage changed
            if (this.get('position_discount_type') === 'PERCENTAGE') {
                this.set('position_discount_sum', this.constructor.toFixed(discount));
            }
            const total = price - discount;
            let tax = 0
            const taxRate = this.get('sales_tax_rate') || 0;
            if (this.get('unit_price_type') === 'gross') {
                this.set('gross_price', this.constructor.toFixed(total));
                tax = total - total * 100/(100+taxRate);
                this.set('net_price', this.constructor.toFixed(total - tax));
            } else {
                this.set('net_price', this.constructor.toFixed(total));
                tax = total / 100 * taxRate;
                this.set('gross_price', this.constructor.toFixed(total + tax));
            }
            this.set('sales_tax', this.constructor.toFixed(tax));
        } else if (this.get('type')) {
            // headings, texts, page breaks: no quantity, unit and prices - also not the ones left from a product type
            // (the position dialog leaves e.g. a discount of 0 when the type is changed)
            ['quantity', 'unit'].concat(this.constructor.priceFields).forEach((fieldName) => {
                if ([null, undefined].indexOf(this.get(fieldName)) < 0) this.set(fieldName, null);
            });
        }
    },

    isProductType() {
        return ['PRODUCT', 'ALTERNATIVE', 'OPTIONAL'].indexOf(this.get('type')) >= 0;
    },

    statics: {
        toFixed: DocumentMixin.statics.toFixed,

        // the fields of the price of a position (see clearPrice), only product types have them
        priceFields: ['unit_price_type', 'unit_price', 'position_price', 'position_discount_type', 'position_discount_sum',
            'position_discount_percentage', 'net_price', 'sales_tax_rate', 'sales_tax', 'gross_price'],

        /**
         * unit of a manual product position: piece (H87)
         *
         * NOTE: the unit is a record (UN/ECE Recommendation N°20, Sales_Model_EDocument_UnitOfMeasure) - the former
         *       string 'PIECE' isn't a valid unit anymore (record with id = PIECE not found)
         *
         * @return {Promise<Object|null>} unit (record data)
         */
        getDefaultUnit() {
            if (!defaultUnitPromise) {
                defaultUnitPromise = Tine.Sales.searchEDocument_UnitOfMeasures([
                    { field: 'code', operator: 'equals', value: 'H87' }
                ], {}).then((result) => result?.results?.[0] || null).catch(() => null);
            }
            return defaultUnitPromise;
        },
        parentOnly() {
            console.error('parentOnlyStatic');
        },
        parent() {
            console.error('parentStatic');
        },
    }
}

export default AbstractMixin
