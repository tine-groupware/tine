/*
 * Tine 2.0
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schuele <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

Ext.namespace('Tine.Sales');

Tine.Sales.MainScreen = Ext.extend(Tine.widgets.MainScreen, {
    appName: 'Sales',
    activeContentType: 'Product',
    /**
     * requiredFeature: the switch of the module (Sales_Config::ENABLED_FEATURES), see initComponent
     * text: untranslated name of the module, if it is not the one of its model
     */
    contentTypes: [
        // all users with access to Sales can see the products (read only without manage_products), it is the start module
        {modelName: 'Product', singularContainerMode: true},
        {modelName: 'Customer', requiredRight: 'manage_customers', singularContainerMode: true},
        {modelName: 'Debitor', requiredRight: 'manage_customers', singularContainerMode: true},
        {modelName: 'Contract', requiredRight: 'manage_contracts', singularContainerMode: true, genericCtxActions: ['grants']},
        // {modelName: 'Supplier', requiredRight: 'manage_suppliers', singularContainerMode: true},
        // {modelName: 'PurchaseInvoice', requiredRight: 'manage_purchase_invoices', singularContainerMode: true},

        // legacy (non-document) modules
        // TODO add migration to new documents
        // _('Offers (legacy)') _('Order Confirmations (legacy)') _('Invoices (legacy)')
        {modelName: 'Offer', requiredRight: 'manage_offers', requiredFeature: 'legacyOffersModule', singularContainerMode: true, text: 'Offers (legacy)'},
        {modelName: 'OrderConfirmation', requiredRight: 'manage_orderconfirmations', requiredFeature: 'legacyOrderConfirmationsModule', singularContainerMode: true, text: 'Order Confirmations (legacy)'},
        {modelName: 'Invoice', requiredRight: 'manage_invoices', requiredFeature: 'legacyInvoicesModule', singularContainerMode: true, text: 'Invoices (legacy)'},

        // new documents
        {modelName: 'Document_Offer', requiredRight: 'manage_offers', requiredFeature: 'documentOffersModule', singularContainerMode: true},
        {modelName: 'Document_Order', requiredRight: 'manage_orderconfirmations', requiredFeature: 'documentOrdersModule', singularContainerMode: true},
        {modelName: 'Document_Delivery', requiredRight: 'manage_orderconfirmations', requiredFeature: 'documentDeliveriesModule', singularContainerMode: true},
        {modelName: 'Document_Invoice', requiredRight: 'manage_invoices', requiredFeature: 'documentInvoicesModule', singularContainerMode: true},
        {modelName: 'Document_Credit', requiredRight: 'manage_credits', requiredFeature: 'documentCreditsModule', singularContainerMode: true},


        // special/advanced lists - group: _('Document lines')
        {modelName: 'DocumentPosition_Offer', requiredRight: 'manage_offers', requiredFeature: 'documentOffersModule', singularContainerMode: true, group: 'Document lines'},
        {modelName: 'DocumentPosition_Order', requiredRight: 'manage_orderconfirmations', requiredFeature: 'documentOrdersModule', singularContainerMode: true, group: 'Document lines'},
        {modelName: 'DocumentPosition_Delivery', requiredRight: 'manage_orderconfirmations', requiredFeature: 'documentDeliveriesModule', singularContainerMode: true, group: 'Document lines'},
        {modelName: 'DocumentPosition_Invoice', requiredRight: 'manage_invoices', requiredFeature: 'documentInvoicesModule', singularContainerMode: true, group: 'Document lines'},
        {modelName: 'DocumentPosition_Credit', requiredRight: 'manage_credits', requiredFeature: 'documentCreditsModule', singularContainerMode: true, group: 'Document lines'},

    ],

    initComponent: function() {
        const app = Tine.Tinebase.appMgr.get(this.appName);
        // only the modules whose switch is on, with their translated names
        this.contentTypes = this.contentTypes
            .filter((ct) => !ct.requiredFeature || app.featureEnabled(ct.requiredFeature))
            .map((ct) => ct.text ? {...ct, text: app.i18n._hidden(ct.text)} : ct);

        Tine.Sales.MainScreen.superclass.initComponent.call(this);
    }
});

