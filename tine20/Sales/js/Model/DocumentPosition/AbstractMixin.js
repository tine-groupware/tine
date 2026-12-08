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
     */
    setManualProductDefaults(vatProcedure, unit) {
        const defaults = {
            quantity: 1,
            unit,
            unit_price_type: 'net',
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
        this.set('unit_price_type', null);
        this.set('unit_price', null);
        this.set('position_price', null);
        this.set('position_discount_type', null);
        this.set('position_discount_sum', null);
        this.set('position_discount_percentage', null);
        this.set('net_price', null);
        this.set('sales_tax_rate', null);
        this.set('sales_tax', null);
        this.set('gross_price', null);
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
        }
    },

    isProductType() {
        return ['PRODUCT', 'ALTERNATIVE', 'OPTIONAL'].indexOf(this.get('type')) >= 0;
    },

    /**
     * the number ("Pos.") was removed on purpose (xprop noPosNumber): it stays empty, the numbering doesn't count the
     * position (DocumentPosition/numbering.js) - an empty number without it is a position not numbered yet
     */
    hasNoPosNumber() {
        return !!this.get('xprops')?.noPosNumber;
    },

    /**
     * the user edited the number: empty = removed on purpose, otherwise the position is numbered again
     *
     * @param {String} number
     */
    onPosNumberEdited(number) {
        const noNumber = [null, undefined].indexOf(number) >= 0 || String(number).trim() === '';
        if (noNumber === this.hasNoPosNumber()) return;

        // NOTE: empty xprops come as array from the server
        const xprops = _.isPlainObject(this.get('xprops')) ? { ...this.get('xprops') } : {};
        if (noNumber) {
            xprops.noPosNumber = true;
        } else {
            delete xprops.noPosNumber;
        }
        this.set('xprops', xprops);
    },

    statics: {
        toFixed: DocumentMixin.statics.toFixed,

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
