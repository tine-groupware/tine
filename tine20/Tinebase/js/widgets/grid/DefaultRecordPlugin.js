/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import OneIsTruePlugin from './OneIsTruePlugin'

/**
 * one record of a grid is the default one (a boolean field of the records, e.g. the default address of a debitor):
 * - a star and the label "Default" in front of its title (the first visible column), the title in bold
 * - the action "Set as default" (toolbar and context menu) makes the selected record the default one
 * - only one record is the default one (OneIsTruePlugin), the column of the field is hidden
 * - with autoDefault, the first record is the default one if there is none (e.g. the first one added, or the default
 *   one was removed)
 *
 * usage (model config of the records field): 'uiconfig' => ['plugins' => [['ptype' => 'tb-grid-default-record',
 * 'field' => 'is_default']]]
 */
const DefaultRecordPlugin = function(config) {
    OneIsTruePlugin.call(this, config);
};

Ext.extend(DefaultRecordPlugin, OneIsTruePlugin, {
    /**
     * @cfg {String} field the boolean field
     */
    field: null,

    /**
     * @cfg {Boolean} autoDefault the first record is the default one if there is none
     */
    autoDefault: true,

    init: function(grid) {
        this.action = new Ext.Action({
            text: i18n._('Set as default'),
            iconCls: 'action_default_record',
            disabled: true,
            scope: this,
            handler: () => this.setDefault(this.grid.getSelectionModel().getSelected())
        });

        // binds the handlers of the store (getStoreListeners) - after the ones of the view, see OneIsTruePlugin
        OneIsTruePlugin.prototype.init.call(this, grid);

        this.initColumns();

        grid.getSelectionModel().on('selectionchange', this.updateAction, this);

        if (grid.contextMenu) {
            grid.contextMenu.add(this.action);
        }
        if (grid.rendered) {
            this.addToToolbar();
        } else {
            grid.on('render', this.addToToolbar, this, {single: true});
        }
        if (grid.setReadOnly) {
            grid.setReadOnly = grid.setReadOnly.createSequence(() => this.updateAction());
        }
    },

    /**
     * hides the column of the field, the first visible column shows the mark
     */
    initColumns: function() {
        const cm = this.grid.getColumnModel ? this.grid.getColumnModel() : this.grid.colModel;
        if (!cm) return;

        const fieldIndex = cm.findColumnIndex(this.field);
        if (fieldIndex >= 0) {
            cm.setHidden(fieldIndex, true);
            cm.config[fieldIndex].hideable = false;
        }

        const titleIndex = _.findIndex(cm.config, (col) => !col.hidden && col.dataIndex && col.dataIndex !== this.field
            && !col.isActionColumn && !col.actions);
        if (titleIndex < 0) return;

        const me = this;
        const renderer = cm.getRenderer(titleIndex);
        cm.setRenderer(titleIndex, function(value, metaData, record) {
            const html = renderer ? renderer.apply(this, arguments) : Ext.util.Format.htmlEncode(value);
            return me.isDefault(record) ? me.getMark() + `<b>${html}</b>` : html;
        });
    },

    getMark: function() {
        const label = Ext.util.Format.htmlEncode(i18n._('Default'));
        return `<span class="tb-default-record-mark" ext:qtip="${label}">★</span>`
            + `<span class="tb-default-record-badge">${label}</span>`;
    },

    isDefault: function(record) {
        return !!+record?.get(this.field);
    },

    addToToolbar: function() {
        const toolbar = this.grid.getBottomToolbar?.() || this.grid.getTopToolbar?.();
        if (toolbar) {
            toolbar.add(this.action);
            toolbar.doLayout();
        }
        this.updateAction();
    },

    /**
     * @param {Tine.Tinebase.data.Record} record
     */
    setDefault: function(record) {
        if (!record || this.isDefault(record)) return;
        // OneIsTruePlugin unsets the others
        record.set(this.field, true);
        this.grid.getView().refresh();
        this.updateAction();
    },

    getStoreListeners: function() {
        return {
            ...OneIsTruePlugin.prototype.getStoreListeners.call(this),
            remove: this.onStoreChange
        };
    },

    onStoreAdd: function() {
        OneIsTruePlugin.prototype.onStoreAdd.apply(this, arguments);
        this.onStoreChange();
    },

    onStoreUpdate: function() {
        OneIsTruePlugin.prototype.onStoreUpdate.apply(this, arguments);
        this.updateAction();
    },

    // NOTE: the view inserts / removes the rows of added / removed records itself, and updates the row of a changed
    //       record (update event) - a refresh of the whole view here made it show an added record twice
    onStoreChange: function() {
        const store = this.grid.store;
        if (this.autoDefault && store.getCount() > 0 && !store.data.find((record) => this.isDefault(record))) {
            store.getAt(0).set(this.field, true);
        }
        this.updateAction();
    },

    updateAction: function() {
        const selections = this.grid.getSelectionModel().getSelections?.() || [];
        this.action.setDisabled(!!this.grid.readOnly || selections.length !== 1 || this.isDefault(selections[0]));
    }
});

Ext.preg('tb-grid-default-record', DefaultRecordPlugin);

export default DefaultRecordPlugin
