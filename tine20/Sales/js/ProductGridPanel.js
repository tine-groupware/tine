/*
 * Tine 2.0
 * 
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2009-2014 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */
 
Ext.namespace('Tine.Sales');

/**
 * Product grid panel
 * 
 * @namespace   Tine.Sales
 * @class       Tine.Sales.ProductGridPanel
 * @extends     Tine.widgets.grid.GridPanel
 * 
 * <p>Product Grid Panel</p>
 * <p><pre>
 * </pre></p>
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * 
 * @param       {Object} config
 * @constructor
 * Create a new Tine.Sales.ProductGridPanel
 */
Tine.Sales.ProductGridPanel = Ext.extend(Tine.widgets.grid.GridPanel, {
    /**
     * inits this cmp
     * @private
     */
    initComponent: function() {
        Tine.Sales.ProductGridPanel.superclass.initComponent.call(this);

        // without the right manage_products the products are read only (Sales_Controller_Product::_checkRight): they
        // open in the edit dialog (read only, see ProductEditDialog), but can't be added, copied, deleted or tagged
        if (! Tine.Tinebase.common.hasRight('manage', 'Sales', 'products')) {
            [this.action_addInNewWindow, this.action_editCopyInNewWindow, this.action_deleteRecord,
                this.action_tagsMassAttach, this.action_tagsMassDetach, this.action_tagsMenu].forEach((action) => {
                if (! action) return;
                action.setDisabled(true);
                // the action updater of the action has precedence over the generic one (grants)
                Ext.Action.setInitialConfig(action, 'actionUpdater', (action) => action.setDisabled(true));
            });
        }
    }
});
