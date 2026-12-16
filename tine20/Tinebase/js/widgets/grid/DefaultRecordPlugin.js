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
 *
 * without a boolean field (e.g. the preferred e-mail of a contact, a field of the contact that names one of the rows):
 * isDefaultFn / setDefaultFn / canBeDefaultFn instead of field, and label / text for the wording. Ext.grid.PropertyGrid
 * is supported (the mark is in front of the name of the property).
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

    /**
     * @cfg {Function} isDefaultFn (record) => Boolean, instead of field
     */
    isDefaultFn: null,

    /**
     * @cfg {Function} setDefaultFn (record) => void, instead of field
     */
    setDefaultFn: null,

    /**
     * @cfg {Function} canBeDefaultFn (record) => Boolean, e.g. only rows with a value
     */
    canBeDefaultFn: null,

    /**
     * @cfg {String} label of the mark (translated), default "Default"
     */
    label: null,

    /**
     * @cfg {String} text of the action (translated), default "Set as default"
     */
    text: null,

    init: function(grid) {
        OneIsTruePlugin.prototype.init.call(this, grid);
        this.grid = grid;

        this.action = new Ext.Action({
            text: this.text || i18n._('Set as default'),
            iconCls: 'action_default_record',
            disabled: true,
            scope: this,
            handler: () => this.setDefault(this.grid.getSelectionModel().getSelected())
        });

        this.initColumns();

        grid.getSelectionModel().on('selectionchange', this.updateAction, this);
        grid.store.on('add', this.onStoreChange, this);
        grid.store.on('remove', this.onStoreChange, this);
        grid.store.on('update', this.updateAction, this);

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

        const me = this;
        if (cm.renderPropDelegate) {
            // Ext.grid.PropertyGrid: the name of the property
            const renderProp = cm.renderPropDelegate;
            cm.renderPropDelegate = function(value, metaData, record) {
                const html = renderProp.apply(this, arguments);
                return me.isDefault(record) ? me.getMark() + `<b>${html}</b>` : html;
            };
            return;
        }

        const fieldIndex = cm.findColumnIndex(this.field);
        if (fieldIndex >= 0) {
            cm.setHidden(fieldIndex, true);
            cm.config[fieldIndex].hideable = false;
        }

        const titleIndex = _.findIndex(cm.config, (col) => !col.hidden && col.dataIndex && col.dataIndex !== this.field
            && !col.isActionColumn && !col.actions);
        if (titleIndex < 0) return;

        const renderer = cm.getRenderer(titleIndex);
        cm.setRenderer(titleIndex, function(value, metaData, record) {
            const html = renderer ? renderer.apply(this, arguments) : Ext.util.Format.htmlEncode(value);
            return me.isDefault(record) ? me.getMark() + `<b>${html}</b>` : html;
        });
    },

    getMark: function() {
        const label = Ext.util.Format.htmlEncode(this.label || i18n._('Default'));
        return `<span class="tb-default-record-mark" ext:qtip="${label}">★</span>`
            + `<span class="tb-default-record-badge">${label}</span>`;
    },

    isDefault: function(record) {
        if (!record) return false;
        return this.isDefaultFn ? !!this.isDefaultFn(record) : !!+record.get(this.field);
    },

    canBeDefault: function(record) {
        return !!record && (!this.canBeDefaultFn || !!this.canBeDefaultFn(record));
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
        if (!this.canBeDefault(record) || this.isDefault(record)) return;
        if (this.setDefaultFn) {
            this.setDefaultFn(record);
        } else {
            // OneIsTruePlugin unsets the others
            record.set(this.field, true);
        }
        this.grid.getView().refresh();
        this.updateAction();
    },

    onStoreChange: function() {
        const store = this.grid.store;
        if (this.autoDefault && this.field && store.getCount() > 0 && !store.data.find((record) => this.isDefault(record))) {
            store.getAt(0).set(this.field, true);
        }
        this.grid.getView()?.refresh?.();
        this.updateAction();
    },

    updateAction: function() {
        const selections = this.grid.getSelectionModel().getSelections?.() || [];
        this.action.setDisabled(!!this.grid.readOnly || selections.length !== 1 || this.isDefault(selections[0])
            || !this.canBeDefault(selections[0]));
    }
});

Ext.preg('tb-grid-default-record', DefaultRecordPlugin);

export default DefaultRecordPlugin
