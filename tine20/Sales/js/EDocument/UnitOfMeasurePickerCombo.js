/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * picker of the units of measure (UN/ECE Recommendation N°20, e.g. the unit of a document position): it shows only
 * the active units - the recommendation has some 1750 units, only a few of them are used. "Show inactive" in the
 * footer of the list shows all of them (like "Show closed" of the time account picker).
 */
const UnitOfMeasurePickerCombo = Ext.extend(Tine.Tinebase.widgets.form.RecordPickerComboBox, {
    /**
     * @cfg {Boolean} showInactive
     */
    showInactive: false,

    /**
     * @property showInactiveBtn
     * @type Tine.widgets.grid.FilterButton
     */
    showInactiveBtn: null,

    /**
     * @cfg {Number} minListWidth
     * the footer of the list (paging, language, "Show inactive") needs the room - e.g. the unit column of the positions
     * grid is narrow, the button was in the overflow menu of the footer then. With wider fonts / longer texts it still
     * may not fit: see displayPriority of the button.
     */
    minListWidth: 600,

    initComponent() {
        this.recordClass = this.recordClass || Tine.Tinebase.data.RecordMgr.get('Sales', 'EDocument_UnitOfMeasure');
        this.recordProxy = this.recordProxy || Tine.Sales.edocument_unitofmeasureBackend;

        UnitOfMeasurePickerCombo.superclass.initComponent.call(this);
    },

    initList() {
        UnitOfMeasurePickerCombo.superclass.initList.apply(this, arguments);

        if (this.pageTb && !this.showInactiveBtn) {
            const app = Tine.Tinebase.appMgr.get('Sales');
            this.showInactiveBtn = new Tine.widgets.grid.FilterButton({
                text: app.i18n._('Show inactive'),
                iconCls: 'action_showArchived',
                field: 'active',
                invert: true,
                pressed: this.showInactive,
                // a footer that doesn't fit moves the items of the lowest priority into its overflow menu first: refresh
                // and language (0) before this button, the paging items (60 - 90) after it
                displayPriority: 50,
                scope: this,
                handler: () => {
                    this.showInactive = this.showInactiveBtn.pressed;
                    // the first page of the other list, the list stays open
                    this.pageTb.moveFirst();
                    this.hasFocus = true;
                    this.expand();
                }
            });
            this.pageTb.add('-', this.showInactiveBtn);
            this.pageTb.doLayout();
        }
    },

    onBeforeLoad(store, options) {
        UnitOfMeasurePickerCombo.superclass.onBeforeLoad.apply(this, arguments);

        // NOTE: the filter of the query is kept for the next pages (baseParams)
        const filter = (store.baseParams.filter || []).filter((f) => f.field !== 'active');
        if (!this.showInactive) {
            filter.push({ field: 'active', operator: 'equals', value: true });
        }
        store.baseParams.filter = filter;
    }
});

Tine.widgets.form.RecordPickerManager.register('Sales', 'EDocument_UnitOfMeasure', UnitOfMeasurePickerCombo);

export default UnitOfMeasurePickerCombo;
