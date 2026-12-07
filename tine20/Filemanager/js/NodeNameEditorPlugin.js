/*
 * Tine 2.0
 *
 * @package     Filemanager
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.Filemanager');

/**
 * inline rename of nodes in an Ext.grid.EditorGridPanel, used by the grid of the Filemanager and by the attachments of
 * records: a click on the name of the selected node starts the editor (clicksToEdit 'auto'), the name is selected
 * without its extension, names with characters not allowed in file names are refused
 *
 * @namespace   Tine.Filemanager
 * @class       Tine.Filemanager.NodeNameEditorPlugin
 * @param       {Object} config
 */
Tine.Filemanager.NodeNameEditorPlugin = function(config) {
    Ext.apply(this, config);
};

Tine.Filemanager.NodeNameEditorPlugin.prototype = {
    /**
     * @cfg {String} dataIndex of the name column
     */
    dataIndex: 'name',

    /**
     * @cfg {Function} recordClass of the nodes (defaults to Tine.Filemanager.Model.Node)
     */
    recordClass: null,

    /**
     * @cfg {Function} canEdit (record) - may this node be renamed? (optional)
     */
    canEdit: null,

    /**
     * @cfg {Function} onRename (record, name) - called after the name of the record was changed (optional)
     */
    onRename: null,

    /**
     * @cfg {Object} scope of canEdit / onRename
     */
    scope: null,

    /**
     * @property {Ext.grid.GridEditor} editor of the name column
     */
    editor: null,

    init: function(grid) {
        this.grid = grid;
        this.app = Tine.Tinebase.appMgr.get('Filemanager');
        this.recordClass = this.recordClass || Tine.Filemanager.Model.Node;

        const cm = grid.getColumnModel();
        const col = cm.findColumnIndex(this.dataIndex);
        if (col < 0) return;
        cm.setEditor(col, this.createField());
        this.editor = cm.getCellEditor(col, 0);
        this.editor.on('canceledit', this.onCancelEdit, this);

        grid.on('beforeedit', this.onBeforeEdit, this);
        grid.on('afteredit', this.onAfterEdit, this);
    },

    createField: function() {
        return Tine.widgets.form.FieldManager.get(this.recordClass.getMeta('appName'), this.recordClass, this.dataIndex,
            Tine.widgets.form.FieldManager.CATEGORY_PROPERTYGRID, {
                validator: (value) => {
                    const invalidChar = Tine.Filemanager.Model.Node.checkForInvalidChars(value);
                    return invalidChar ? this.app.i18n._('Illegal character found:') + ` ${invalidChar}` : true;
                },
                listeners: {
                    // the name without the extension, like in a file manager of the desktop
                    show: (field) => {
                        const record = this.editor?.record;
                        const value = String(field.getValue());
                        const match = value.match(/\..*/);
                        const end = match && record?.get('type') !== 'folder' ? match.index : value.length;
                        field.selectText(0, end);
                    }
                }
            });
    },

    /**
     * @param {Object} e beforeedit event of the grid
     * @return {Boolean}
     */
    onBeforeEdit: function(e) {
        if (e.field !== this.dataIndex) return true;

        const allowed = !Ext.isFunction(this.canEdit) || !!this.canEdit.call(this.scope || this, e.record);
        if (allowed) {
            const ed = this.editor;
            ed.alignment = 'l-l';
            ed.autoSize = 'none';
            ed.on('startedit', this.alignEditor, this, {single: true});
        }
        e.cancel = e.cancel || !allowed;
        return allowed;
    },

    onAfterEdit: function(e) {
        if (e.field === this.dataIndex && Ext.isFunction(this.onRename)) {
            this.onRename.call(this.scope || this, e.record, e.value);
        }
    },

    onCancelEdit: function(ed, newValue) {
        const invalidChar = Tine.Filemanager.Model.Node.checkForInvalidChars(newValue);
        if (invalidChar) {
            Ext.Msg.alert(i18n._('Try again?'), this.app.i18n._('Illegal character found:') + ` ${invalidChar}`);
        }
    },

    /**
     * places the editor over the name (not over the icon / thumbnail) and sizes it to the name
     */
    alignEditor: function() {
        const ed = this.editor;
        const grid = this.grid;
        const record = grid.getSelectionModel().getSelected();
        if (!ed?.editing || !record) return;

        const row = grid.getStore().indexOf(record);
        const inner = grid.getView().getCell(row, ed.col)?.firstChild; // .x-grid3-cell-inner
        if (!inner) return;

        // row dom / record instance were replaced while editing
        Object.assign(ed, {record, row, boundEl: Ext.get(inner)});

        // next to the thumbnail (Filemanager), else where the text starts (after the padding for the mime icon)
        const thumbnailName = inner.querySelector('.filemanager-thumbnail-name');
        const range = document.createRange();
        range.selectNodeContents(thumbnailName || inner);
        const textBox = range.getBoundingClientRect();
        const left = thumbnailName ? thumbnailName.getBoundingClientRect().left : textBox.left;
        const offset = Math.max(0, Math.round(left - inner.getBoundingClientRect().left));
        const width = Math.min(textBox.width + 20, inner.clientWidth - offset);

        ed.field.el.dom.style.setProperty('width', `${Math.round(width)}px`, 'important');
        ed.offsets = [offset, 0];
        ed.realign();
    }
};

Ext.preg('filemanager.nodenameeditor', Tine.Filemanager.NodeNameEditorPlugin);
