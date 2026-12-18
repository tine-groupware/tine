/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.Admin.config');

/**
 * edits a config of type array (or a sub key of a struct) as a list of values or as a map key => value
 * (Tinebase_Config_Abstract::ARRAY_TYPE), a grid with a row per value / per key. The editors of the keys / values are
 * the ones of the config grid (Tine.Admin.config.FieldManager) for their definitions (ARRAY_KEY / ARRAY_VALUE).
 */
Tine.Admin.config.ArrayField = Ext.extend(Ext.grid.EditorGridPanel, {
    /**
     * @cfg {String} arrayType list | map
     */
    arrayType: 'list',
    /**
     * @cfg {Object} arrayKey definition of the keys of a map (type, options)
     */
    arrayKey: null,
    /**
     * @cfg {Object} arrayValue definition of the values (type, options)
     */
    arrayValue: null,
    /**
     * @cfg {Tine.Tinebase.Application} app the application of the config
     */
    app: null,

    height: 200,
    clicksToEdit: 1,
    enableHdMenu: false,
    autoExpandColumn: 'value',
    border: true,

    initComponent() {
        this.store = new Ext.data.ArrayStore({fields: ['key', 'value']});

        const columns = [];
        if (this.arrayType === 'map') {
            columns.push({
                id: 'key',
                header: Tine.Tinebase.appMgr.get('Admin').i18n._('Key'),
                dataIndex: 'key',
                width: 300,
                editor: this.createEditor(this.arrayKey),
                renderer: (key) => Ext.util.Format.htmlEncode(this.arrayKey?.type === 'modelPath'
                    ? Tine.Admin.config.ModelPathPicker.getTitle(key, this.arrayKey?.options?.fieldSpecialType) : key)
            });
        }
        columns.push({
            id: 'value',
            header: i18n._('Value'),
            dataIndex: 'value',
            editor: this.createEditor(this.arrayValue),
            renderer: (value) => Tine.Admin.config.FieldManager.renderSimpleValue(this.arrayValue, value)
        });
        this.colModel = new Ext.grid.ColumnModel(columns);

        this.tbar = [{
            text: i18n._('Add'),
            iconCls: 'action_add',
            scope: this,
            handler: this.onAddRow
        }, {
            text: i18n._('Remove'),
            iconCls: 'action_delete',
            scope: this,
            handler: this.onRemoveRow
        }];

        Tine.Admin.config.ArrayField.superclass.initComponent.call(this);
    },

    /**
     * the editor of the keys / values: the one of the config grid for the definition
     *
     * @param {Object} definition type, options
     * @return {Ext.grid.GridEditor}
     */
    createEditor(definition) {
        const configRecord = new Tine.Admin.Model.Config(Object.assign({type: 'string'}, definition || {}));
        const field = Tine.Admin.config.FieldManager.create(configRecord, {app: this.app}) || new Ext.form.TextField();
        return new Ext.grid.GridEditor(field);
    },

    onAddRow() {
        const value = ['bool', 'boolean'].indexOf(this.arrayValue?.type) >= 0 ? true : '';
        this.stopEditing();
        this.store.add([new this.store.recordType({key: '', value})]);
        this.startEditing(this.store.getCount() - 1, 0);
    },

    onRemoveRow() {
        const cell = this.getSelectionModel().getSelectedCell();
        if (cell) {
            this.stopEditing();
            this.store.removeAt(cell[0]);
        }
    },

    /**
     * @return {Array|Object} the values (list) or key => value (map) - without empty values / keys. An empty map is an
     *   empty array (like an empty map in php)
     */
    getValue() {
        this.stopEditing();
        const records = this.store.getRange();
        const isEmpty = (value) => value === '' || value === null || value === undefined;

        if (this.arrayType === 'map') {
            const map = {};
            records.forEach((record) => {
                if (!isEmpty(record.get('key'))) {
                    map[record.get('key')] = record.get('value');
                }
            });
            return _.isEmpty(map) ? [] : map;
        }

        return records.map((record) => record.get('value')).filter((value) => !isEmpty(value));
    },

    /**
     * @param {Array|Object|null} value
     */
    setValue(value) {
        this.stopEditing();
        const data = this.arrayType === 'map'
            ? _.map(_.isPlainObject(value) ? value : {}, (v, key) => [key, v])
            : _.map(_.isArray(value) ? value : [], (v) => [null, v]);
        this.store.loadData(data);
    }
});

Ext.reg('admin-config-arrayfield', Tine.Admin.config.ArrayField);
