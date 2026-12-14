/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * positions taken over from a product keep the price type of the product (net / gross). If it doesn't fit the price
 * type of the debitor, the user is asked whether to convert the prices (with the tax rate of the position).
 *
 * @param {Tine.Tinebase.Application} app Sales
 * @param {Array<Tine.Tinebase.data.Record>} positions the position of the product first, then its subpositions (set)
 * @param {String|null} debitorPriceType net / gross, null: no debitor (no question)
 * @param {String} vatProcedure of the document: gross prices only with the standard procedure
 * @return {Promise<Boolean>} converted
 */
export const confirmPriceTypeOfProduct = async (app, positions, debitorPriceType, vatProcedure) => {
    if (!debitorPriceType) return false;
    // see setFromProduct: without the standard vat procedure the prices are net
    const priceType = debitorPriceType === 'gross' && (!vatProcedure || vatProcedure === 'standard') ? 'gross' : 'net';

    // positions without a unit price (a set, the parts of a bundle) have nothing to convert
    const others = positions.filter((position) => position.isProductType()
        && [null, undefined, ''].indexOf(position.get('unit_price')) < 0 && position.get('unit_price_type') !== priceType);
    if (!others.length) return false;

    const title = positions[0].get('title');
    let msg;
    if (others.length === 1) {
        const prices = {
            title,
            from: Ext.util.Format.money(others[0].get('unit_price')),
            to: Ext.util.Format.money(others[0].getUnitPriceOfType(priceType)),
        };
        msg = priceType === 'gross'
            ? app.formatMessage('The price of "{title}" is a net price, but the debitor gets gross prices. Convert it into the gross price ({from} → {to})?', prices)
            : app.formatMessage('The price of "{title}" is a gross price, but the debitor gets net prices. Convert it into the net price ({from} → {to})?', prices);
    } else {
        msg = priceType === 'gross'
            ? app.formatMessage('The prices of "{title}" and its subproducts are net prices, but the debitor gets gross prices. Convert them into gross prices?', { title })
            : app.formatMessage('The prices of "{title}" and its subproducts are gross prices, but the debitor gets net prices. Convert them into net prices?', { title });
    }
    const hint = app.formatMessage('With "No" the prices of the product are taken over as they are.');

    const answer = await Ext.MessageBox.show({
        icon: Ext.MessageBox.QUESTION,
        buttons: Ext.MessageBox.YESNO,
        title: app.formatMessage('Convert Prices?'),
        // the title of the product is text entered by users
        msg: [msg, hint].map((text) => Ext.util.Format.htmlEncode(text)).join('<br /><br />'),
    });
    if (answer !== 'yes') return false;

    others.forEach((position) => position.convertPriceType(priceType));
    return true;
};
