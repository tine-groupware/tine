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
 * - with removable, the action "Remove default" leaves the grid without default (e.g. keyfields may have none)
 * - with groupFn, each group of records has its own default (e.g. the keyfield values per parent value)
 *
 * usage (model config of the records field): 'uiconfig' => ['plugins' => [['ptype' => 'tb-grid-default-record',
 * 'field' => 'is_default']]]
 *
 * without a boolean field (e.g. the preferred e-mail of a contact, a field of the contact that names one of the rows):
 * isDefaultFn / setDefaultFn / canBeDefaultFn instead of field, and label / text for the wording.
 *
 * Ext.grid.PropertyGrid is supported: the name of the property in bold, the star and the label at the end of its value -
 * the label only if there is room for it, the star always.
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
     * @cfg {Boolean} removable the default can be removed (action "Remove default"), the grid has none then
     */
    removable: false,

    /**
     * @cfg {Function} isDefaultFn (record) => Boolean, instead of field
     */
    isDefaultFn: null,

    /**
     * @cfg {Function} setDefaultFn (record) => void, instead of field
     */
    setDefaultFn: null,

    /**
     * @cfg {Function} unsetDefaultFn (record) => void, instead of field (removable)
     */
    unsetDefaultFn: null,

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

    /**
     * @cfg {String} removeText text of the action to remove the default (translated), default "Remove default"
     */
    removeText: null,

    /**
     * @cfg {String} markColumn dataIndex of the column with the mark, default: the first visible column
     */
    markColumn: null,

    init: function(grid) {
        if (this.removable) {
            this.autoDefault = false;
        }

        this.action = new Ext.Action({
            text: this.text || i18n._('Set as default'),
            iconCls: 'action_default_record',
            disabled: true,
            scope: this,
            handler: () => this.setDefault(this.grid.getSelectionModel().getSelected())
        });
        this.removeAction = new Ext.Action({
            text: this.removeText || i18n._('Remove default'),
            iconCls: 'action_default_record_remove',
            disabled: true,
            hidden: !this.removable,
            scope: this,
            handler: () => this.unsetDefault(this.grid.getSelectionModel().getSelected())
        });

        // binds the handlers of the store (getStoreListeners) - after the ones of the view, see OneIsTruePlugin
        OneIsTruePlugin.prototype.init.call(this, grid);

        this.initColumns();

        grid.getSelectionModel().on('selectionchange', this.updateAction, this);

        if (grid.contextMenu) {
            grid.contextMenu.add(this.action);
            if (this.removable) {
                grid.contextMenu.add(this.removeAction);
            }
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
            this.initPropertyGrid(cm);
            return;
        }

        const fieldIndex = cm.findColumnIndex(this.field);
        if (fieldIndex >= 0) {
            cm.setHidden(fieldIndex, true);
            cm.config[fieldIndex].hideable = false;
        }

        const titleIndex = this.markColumn ? cm.findColumnIndex(this.markColumn)
            : _.findIndex(cm.config, (col) => !col.hidden && col.dataIndex && col.dataIndex !== this.field
                && !col.isActionColumn && !col.actions);
        if (titleIndex < 0) return;

        const renderer = cm.getRenderer(titleIndex);
        cm.setRenderer(titleIndex, function(value, metaData, record) {
            const html = renderer ? renderer.apply(this, arguments) : Ext.util.Format.htmlEncode(value);
            return me.isDefault(record) ? me.getMark() + `<b>${html}</b>` : html;
        });
    },

    /**
     * Ext.grid.PropertyGrid: the name of the property in bold, the mark at the end of its value (getValueMark)
     *
     * @param {Ext.grid.PropertyColumnModel} cm
     */
    initPropertyGrid: function(cm) {
        const me = this;
        const renderProp = cm.renderPropDelegate;
        cm.renderPropDelegate = function(value, metaData, record) {
            const html = renderProp.apply(this, arguments);
            return me.isDefault(record) ? `<b>${html}</b>` : html;
        };
        const renderCell = cm.renderCellDelegate;
        cm.renderCellDelegate = function(value, metaData, record) {
            const html = renderCell.apply(this, arguments);
            return me.isDefault(record) ? me.getValueMark(html) : html;
        };

        // the label of the mark only if there is room for it (after each rendering of the rows and each resize)
        const view = this.grid.getView();
        const fit = () => this.fitValueMarks();
        view.on('refresh', fit);
        view.on('rowupdated', fit);
        view.on('rowsinserted', fit);
        this.grid.on('resize', fit);
        this.grid.on('columnresize', fit);
        // NOTE: also a layout without these events changes the width of a value (e.g. the columns fitted to the width
        //       of the grid after it got its size): the width of each value is observed (fitValueMarks), the fit is
        //       deferred to the next frame - no loop of the observer
        if (window.ResizeObserver) {
            this.observedValues = new Set();
            this.valueObserver = new ResizeObserver(() => {
                cancelAnimationFrame(this.fitFrame);
                this.fitFrame = requestAnimationFrame(fit);
            });
            this.grid.on('destroy', () => {
                cancelAnimationFrame(this.fitFrame);
                this.valueObserver.disconnect();
                this.observedValues.clear();
            });
        }
    },

    /**
     * the value with the star and the label at its end (Ext.grid.PropertyGrid)
     *
     * @param {String} html of the value
     * @return {String}
     */
    getValueMark: function(html) {
        const label = Ext.util.Format.htmlEncode(this.label || i18n._('Default'));
        return `<div class="tb-default-record-value"><span class="tb-default-record-value-text">${html}</span>`
            + `<span class="tb-default-record-mark" ext:qtip="${label}">★</span>`
            + `<span class="tb-default-record-badge">${label}</span></div>`;
    },

    /**
     * hides the label of a mark at the end of a value that doesn't fit next to the value
     */
    fitValueMarks: function() {
        const el = this.grid.getView()?.mainBody?.dom;
        if (!el) return;
        // the values rendered again are new elements: the old ones aren't observed anymore
        this.observedValues?.forEach((text) => {
            if (!text.isConnected) {
                this.valueObserver.unobserve(text);
                this.observedValues.delete(text);
            }
        });
        el.querySelectorAll('.tb-default-record-value').forEach((mark) => {
            mark.classList.remove('tb-default-record-value-narrow');
            const text = mark.querySelector('.tb-default-record-value-text');
            if (text && text.scrollWidth > text.clientWidth) {
                mark.classList.add('tb-default-record-value-narrow');
            }
            if (text && this.valueObserver && !this.observedValues.has(text)) {
                this.valueObserver.observe(text);
                this.observedValues.add(text);
            }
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
            if (this.removable) {
                toolbar.add(this.removeAction);
            }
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

    /**
     * the grid (or the group of the record) has no default then (removable)
     *
     * @param {Tine.Tinebase.data.Record} record
     */
    unsetDefault: function(record) {
        if (!this.removable || !this.isDefault(record)) return;
        if (this.unsetDefaultFn) {
            this.unsetDefaultFn(record);
        } else {
            record.set(this.field, false);
        }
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
        if (this.autoDefault && this.field && store.getCount() > 0 && !store.data.find((record) => this.isDefault(record))) {
            store.getAt(0).set(this.field, true);
        }
        this.updateAction();
    },

    updateAction: function() {
        const selections = this.grid.getSelectionModel().getSelections?.() || [];
        const one = !this.grid.readOnly && selections.length === 1;
        this.action.setDisabled(!one || this.isDefault(selections[0]) || !this.canBeDefault(selections[0]));
        this.removeAction.setDisabled(!one || !this.isDefault(selections[0]));
    }
});

Ext.preg('tb-grid-default-record', DefaultRecordPlugin);

export default DefaultRecordPlugin
