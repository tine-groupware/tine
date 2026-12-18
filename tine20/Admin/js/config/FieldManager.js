/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2015 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */
Ext.ns('Tine.Admin.config');
import AceField from 'widgets/form/AceField';


/**
 * config edit field manager
 *
 *  @singleton
 */
Tine.Admin.config.FieldManager = function() {
    var items = {};

    return {

        /**
         * create field for given configRecord value
         *
         * @param configRecord
         * @param options
         * @returns Ext.form.Field|null
         */
        create: function (configRecord, options) {
            var type = configRecord.get('type'),
                constr = Ext.form.TextField;

            if (items.hasOwnProperty(type)) {
                constr = items[type]
            } else {
                switch (type) {
                    case 'array':
                    case 'object':
                        constr = Ext.ux.form.LayerCombo
                        options = Ext.apply(this.getLayerOptions(configRecord, options), options);
                        break;
                    case 'modelPath':
                        constr = Tine.Admin.config.ModelPathPicker;
                        options = Ext.apply({
                            fieldSpecialType: configRecord.get('options')?.fieldSpecialType || null
                        }, options);
                        break;
                    case 'int':
                        constr = Ext.form.NumberField;
                        break;
                    case 'string':
                        constr = Ext.form.TextField;
                        break;

                    case 'bool':
                    case 'boolean':
                        options = Ext.apply({
                            mode: 'local',
                            forceSelection: true,
                            allowBlank: false,
                            triggerAction: 'all',
                            editable: false,
                            store: [[true, i18n._('Yes')], [false, i18n._('No')]]
                        }, options);
                        constr = Ext.form.ComboBox;
                        break;

                    case 'keyField':
                        var store = [];
                        Ext.each(configRecord.get('options')['records'], function(record) {
                            store.push([record.id, options.app.i18n._hidden(record.value)]);
                        });

                        options = Ext.apply({
                            mode: 'local',
                            forceSelection: true,
                            allowBlank: false,
                            triggerAction: 'all',
                            editable: false,
                            store: store
                        }, options);
                        constr = Ext.form.ComboBox;
                        break;

                    case 'keyFieldConfig':
                        constr = Tine.Tinebase.widgets.keyfield.ConfigField;
                        break;

                    case 'record':
                        var recordOptions = configRecord.get('options'),
                            recordClass = Tine.Tinebase.data.RecordMgr.get(recordOptions.appName, recordOptions.modelName);

                        options = Ext.apply({
                            recordClass: recordClass,
                            // models without modelconfig (e.g. Tinebase.Group) need their backend
                            recordProxy: _.get(Tine, [recordOptions.appName,
                                `${recordOptions.modelName.toLowerCase()}Backend`]) || null
                        }, options);

                        constr = Tine.Tinebase.widgets.form.RecordPickerComboBox;
                        break;

                    default:
                        constr = null;
                        break;
                }
            }

            if (['string', 'int'].indexOf(type) >= 0 && _.isArray(configRecord.get('options'))) {
                var store = new Ext.data.JsonStore({
                    fields: ['id', 'title'],
                    data : configRecord.get('options')
                });

                options = {
                    mode: 'local',
                    forceSelection: true,
                    allowBlank: false,
                    triggerAction: 'all',
                    editable: false,
                    valueField: 'id',
                    displayField: 'title',
                    store: store
                };

                constr = Ext.form.ComboBox;
            }
            return Ext.isFunction(constr) ? new constr(options) : null;

        },

        /**
         * the options of the layer of an object / array config:
         * - a struct with sub keys (content): a form with a field per sub key, unset sub keys show their default
         * - a list / map (arrayType): a grid with a row per value / key (Tine.Admin.config.ArrayField)
         * - else: JSON
         *
         * @param {Tine.Admin.Model.Config} configRecord
         * @param {Object} options of create()
         * @return {Object}
         */
        getLayerOptions: function (configRecord, options) {
            const manager = this;
            const content = configRecord.get('content');
            const common = {
                layerWidth: 560,
                // the lists of the combos of the layer are rendered to the body: a click into them must not collapse
                // the layer
                collapseIf: function (e) {
                    if (e.getTarget('.x-combo-list') || e.getTarget('.x-menu') || e.getTarget('.x-date-menu')) {
                        return;
                    }
                    Ext.ux.form.LayerCombo.prototype.collapseIf.call(this, e);
                },
                // a click into the open layer is no blur of the field: in the config grid the layer opens with the
                // editor, but the editor ignores the blur only 500ms later (LayerCombo.onAfterRender) - a blur before
                // completed the edit and closed the layer. A click outside collapses the layer first (collapseIf), so
                // the field blurs then (TriggerField.mimicBlur runs deferred)
                validateBlur: function () {
                    return !this.isExpanded();
                }
            };

            if (configRecord.get('type') === 'object' && _.isPlainObject(content) && !_.isEmpty(content)) {
                return Object.assign(common, {
                    formConfig: {labelAlign: 'top', bodyStyle: 'padding: 5px;'},
                    getItems: function () {
                        this.subFields = {};
                        return _.map(content, (definition, key) => {
                            this.subFields[key] = manager.createSubField(definition, key, options?.app);
                            return this.subFields[key];
                        });
                    },
                    getFormValue: function () {
                        const value = {};
                        _.forEach(this.subFields, (field, key) => {
                            const subValue = field.getValue();
                            if (!manager.isEmptyValue(subValue)) {
                                value[key] = subValue;
                            }
                        });
                        // nothing set: the default of the config
                        return _.isEmpty(value) ? null : value;
                    },
                    setFormValue: function (value) {
                        _.forEach(this.subFields, (field, key) => {
                            const subValue = _.isPlainObject(value) ? value[key] : undefined;
                            field.setValue(field instanceof Tine.Admin.config.ArrayField ? subValue : (subValue ?? ''));
                        });
                    }
                });
            }

            if (configRecord.get('type') === 'array' && configRecord.get('arrayType')) {
                return Object.assign(common, {
                    getItems: function () {
                        this.arrayField = new Tine.Admin.config.ArrayField({
                            arrayType: configRecord.get('arrayType'),
                            arrayKey: configRecord.get('arrayKey'),
                            arrayValue: configRecord.get('arrayValue'),
                            app: options?.app,
                            height: 260,
                            hideLabel: true
                        });
                        return [this.arrayField];
                    },
                    getFormValue: function () {
                        return this.arrayField.getValue();
                    },
                    setFormValue: function (value) {
                        this.arrayField.setValue(value);
                    }
                });
            }

            return {
                getItems: function () {
                    return [new AceField({
                        mode: 'json',
                        name: 'value',
                        height: 300,
                        hideLabel: true,
                    })];
                },
                getFormValue: function () {
                    return this.getInnerForm().getForm().findField('value').getValue();
                },
                setFormValue: function (value) {
                    this.getInnerForm().getForm().findField('value').setValue(value);
                },
            };
        },

        /**
         * the field of a sub key of a struct: its label, an unset value shows the default
         *
         * @param {Object} definition of the sub key (type, label, default, options, arrayType, ...)
         * @param {String} key
         * @param {Tine.Tinebase.Application} app of the config
         * @return {Ext.Component}
         */
        createSubField: function (definition, key, app) {
            const label = definition?.label && app ? app.i18n._hidden(definition.label) : key;
            const defaultValue = definition?.default;
            let field = null;

            if (definition?.type === 'array' && definition.arrayType) {
                field = new Tine.Admin.config.ArrayField({
                    arrayType: definition.arrayType,
                    arrayKey: definition.arrayKey,
                    arrayValue: definition.arrayValue,
                    app: app,
                    height: 180
                });
            } else if (['bool', 'boolean'].indexOf(definition?.type) >= 0) {
                field = new Tine.Admin.config.BoolDefaultCombo({defaultValue: defaultValue});
            } else if (['object', 'array'].indexOf(definition?.type) < 0) {
                field = this.create(new Tine.Admin.Model.Config(Object.assign({}, definition)), {
                    app: app,
                    emptyText: [undefined, null].indexOf(defaultValue) < 0 && !_.isObject(defaultValue)
                        ? String(defaultValue) : ''
                });
            }
            if (!field) {
                // complex values (e.g. filters): JSON
                field = new AceField({mode: 'json', height: 120});
            }

            return Object.assign(field, {
                fieldLabel: Ext.util.Format.htmlEncode(label),
                anchor: '100%'
            });
        },

        /**
         * @param {*} value
         * @return {Boolean} unset - '', null, undefined, an empty list / map
         */
        isEmptyValue: function (value) {
            return value === '' || value === null || value === undefined
                || (_.isArray(value) && !value.length) || (_.isPlainObject(value) && _.isEmpty(value));
        },

        /**
         * the value of an object / array config for the config grid: the sub keys of a struct (unset ones with their
         * default), the values / keys of a list / map - else JSON
         *
         * @param {Tine.Admin.Model.Config} configRecord
         * @param {*} value
         * @param {Tine.Tinebase.Application} app of the config
         * @return {String} html
         */
        renderValue: function (configRecord, value, app) {
            const content = configRecord.get('content');
            if (configRecord.get('type') === 'object' && _.isPlainObject(content) && !_.isEmpty(content)) {
                return _.map(content, (definition, key) => {
                    const label = definition?.label && app ? app.i18n._hidden(definition.label) : key;
                    const subValue = _.isPlainObject(value) && !this.isEmptyValue(value[key]) ? value[key]
                        : definition?.default;
                    return Ext.util.Format.htmlEncode(label) + ': ' + this.renderArrayOrSimpleValue(definition, subValue);
                }).join('; ');
            }
            if (configRecord.get('type') === 'array' && configRecord.get('arrayType')) {
                return this.renderArrayOrSimpleValue(configRecord.data, value);
            }
            return Ext.util.Format.htmlEncode(Ext.encode(value));
        },

        /**
         * @param {Object} definition type, arrayType, arrayValue
         * @param {*} value
         * @return {String} html
         */
        renderArrayOrSimpleValue: function (definition, value) {
            if (definition?.type === 'array' && definition.arrayType === 'map') {
                return _.map(_.isPlainObject(value) ? value : {}, (v, key) => Ext.util.Format.htmlEncode(key) + ' = '
                    + this.renderSimpleValue(definition.arrayValue, v)).join(', ') || '-';
            }
            if (definition?.type === 'array') {
                return _.map(_.isArray(value) ? value : [], (v) => this.renderSimpleValue(definition.arrayValue, v))
                    .join(', ') || '-';
            }
            return this.renderSimpleValue(definition, value);
        },

        /**
         * @param {Object} definition type
         * @param {*} value
         * @return {String} html
         */
        renderSimpleValue: function (definition, value) {
            if (['bool', 'boolean'].indexOf(definition?.type) >= 0) {
                return value ? i18n._('Yes') : i18n._('No');
            }
            return Ext.util.Format.htmlEncode(_.isObject(value) ? Ext.encode(value) : String(value ?? ''));
        },

        /**
         * register editor field for given config
         *
         *  @static
         *  @param type string
         *  @param constructor Function
         */
        register: function (type, constructor) {
            items[type] = constructor;
        }
    };
}();

/**
 * yes / no of a sub key of a struct, or its default (unset: '')
 *
 * NOTE: string values in the store - the combo compares loosely, so false would match ''
 */
Tine.Admin.config.BoolDefaultCombo = Ext.extend(Ext.form.ComboBox, {
    /**
     * @cfg {Boolean} defaultValue
     */
    defaultValue: null,

    mode: 'local',
    triggerAction: 'all',
    editable: false,
    forceSelection: true,

    initComponent: function () {
        const yesNo = (value) => value ? i18n._('Yes') : i18n._('No');
        this.store = [
            ['default', String.format(Tine.Tinebase.appMgr.get('Admin').i18n._('Default ({0})'), yesNo(this.defaultValue))],
            ['true', yesNo(true)],
            ['false', yesNo(false)]
        ];
        Tine.Admin.config.BoolDefaultCombo.superclass.initComponent.call(this);
    },

    getValue: function () {
        const value = Tine.Admin.config.BoolDefaultCombo.superclass.getValue.call(this);
        return value === 'true' ? true : (value === 'false' ? false : '');
    },

    // the value of the config (true / false / '') or of the store (a selection: 'true' / 'false' / 'default')
    setValue: function (value) {
        return Tine.Admin.config.BoolDefaultCombo.superclass.setValue.call(this,
            value === true || value === 'true' ? 'true' : (value === false || value === 'false' ? 'false' : 'default'));
    }
});