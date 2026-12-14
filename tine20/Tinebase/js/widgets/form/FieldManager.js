/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2016 Metaways Infosystems GmbH (http://www.metaways.de)
 */
import TimezoneCombo from "../TimezoneCombo";

Ext.ns('Tine.widgets.form');

import 'widgets/form/AceField';
import 'widgets/form/ModelPicker';
import 'widgets/form/LanguagePicker';
import 'widgets/form/RecordEditField';
import 'widgets/form/LocalizedField';
import 'widgets/form/UrlField';
import 'widgets/form/EmailField';
import 'widgets/TimezoneCombo';
import {supportedTypes as supportedACETypes} from "./AceField";
import MarkdownEditorPlugin from 'widgets/form/markdownEditor/MarkdownEditorPlugin';
import 'widgets/form/NumberableField';

/**
 * central form field manager
 * - get form field for a given field
 * - register form field for a given field
 *
 * @namespace   Tine.widgets.form
 * @class       Tine.widgets.form.FieldManager
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @singleton
 */
Tine.widgets.form.FieldManager = function() {
    var fields = {};

    return {
        /**
         * const for category editDialog
         */
        CATEGORY_EDITDIALOG: 'editDialog',

        /**
         * const for category propertyGrid
         */
        CATEGORY_PROPERTYGRID: 'propertyGrid',

        specialTypeMap: {
            password: 'tw-passwordTriggerField',
            country: 'widget-countrycombo',
            currency: 'widget-currencycombo',
            timezone: 'widget-timezonecombo',
            url: 'urlfield',
            email: 'tw-emailField',
            application: 'tw-app-picker',
            preferenceOverride: 'widget-preferencecombo'
        },

        /**
         * get form field of well known field names
         *
         * @param {String} fieldName
         * @param {Object} config
         * @return {Object}
         */
        getByFieldname: function(fieldName, config) {
            var field = null;

            return field;
        },

        /**
         * get form field by data type
         *
         * @param {String} appName
         * @param {Record/String} modelName
         * @param {String} fieldName
         * @param {String} category {editDialog|propertyGrid} optional.
         * @param {Object} config
         * @return {Object}
         */
        getByModelConfig: function(appName, modelName, fieldName, category, config) {
            var recordClass = Tine.Tinebase.data.RecordMgr.get(appName, modelName),
                modelConfig = recordClass ? recordClass.getModelConfiguration() : null,
                fieldDefinition = _.get(modelConfig, 'fields.' + fieldName, {});

            // have self contained fieldDefinition
            fieldDefinition.appName = appName;
            fieldDefinition.modelName = modelName;
            fieldDefinition.fieldName = fieldName;

            if (_.get(fieldDefinition, 'disabled') || _.get(fieldDefinition, 'uiconfig.disabled')) {
                return null;
            }

            if (! Tine.Tinebase.fieldUiFeatureEnabled(fieldDefinition)) {
                return null;
            }

            return this.getByFieldDefinition(fieldDefinition, category, config);
        },

        getByFieldDefinition: function(fieldDefinition, category, config) {
            category = category || Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG;
            config = config || {};

            var field = {},
                fieldType = fieldDefinition.type || 'textfield',
                app = Tine.Tinebase.appMgr.get(fieldDefinition.owningApp || fieldDefinition.appName),
                i18n = fieldDefinition.useGlobalTranslation ? window.i18n : app.i18n;

            if (_.get(fieldDefinition, 'config.validate'))  delete fieldDefinition.config.validate; // server only
            Object.assign(field, fieldDefinition, fieldDefinition.config || {},  fieldDefinition.uiconfig || {}, fieldDefinition.uiconfig?.fieldConfig || {}, _.get(fieldDefinition, `uiconfig.fieldConfig.${category}`, {}));
            if (fieldType === 'virtual' && fieldDefinition.config) {
                fieldType = fieldDefinition.config.type || 'textfield';
                fieldDefinition = _.merge({}, fieldDefinition, fieldDefinition.config);
            }
            if (fieldType === 'text' && fieldDefinition.length && fieldDefinition.length <= 256) {
                fieldType = 'textfield';
            }
            if (_.get(fieldDefinition, 'config.specialType') === 'localizedString') {
                fieldType = fieldDefinition.type = 'localizedString';
            }

            field.fieldLabel = i18n._hidden(fieldDefinition.label || fieldDefinition.fieldName);
            if (fieldDefinition.description) {
                // class icon_dialog_info needs to be defined in css of app
                field.fieldLabel += this.getDescriptionHTML(i18n._hidden(fieldDefinition.description));
            }
            if (field.emptyText) {
                field.emptyText = i18n._hidden(field.emptyText);
            }
            field.name = fieldDefinition.fieldName || fieldDefinition.name;
            field.readOnly = field.hasOwnProperty('readOnly') ? field.readOnly : (!! fieldDefinition.readOnly || !! _.get(fieldDefinition, 'uiconfig.readOnly'));
            // @TODO blank means ''/null. A int/float/bool/date which is not nullable can't be blank
            field.nullable = !!fieldDefinition.nullable;
            field.allowBlank = !! (fieldDefinition.validators && fieldDefinition.validators.allowEmpty);
            field.emptyValue = field.hasOwnProperty('emptyValue') ? field.emptyValue : (fieldDefinition.nullable ? null : '');

            // make field available via recordForm.formfield_NAME
            field.ref = 'formfield_' + field.name;

            if (fieldDefinition['default']) {
                field['default'] = i18n._hidden(fieldDefinition['default']);
            }

            switch (fieldType) {
                case 'money':
                    field.xtype = 'extuxmoneyfield';
                    if (fieldDefinition.hasOwnProperty('allowNegative')) {
                        field.allowNegative = fieldDefinition.allowNegative;
                    }
                    break;
                case 'date':
                case 'datetime_separated_date':
                    field.xtype = 'datefield';
                    if (fieldDefinition.dateFormat) {
                        field.dateFormat = fieldDefinition.dateFormat;
                    }
                    if (fieldDefinition.format) {
                        field.format = fieldDefinition.format;
                    }
                    if (fieldDefinition.nullable) {
                        field.xtype = 'extuxclearabledatefield';
                    }
                    break;
                case 'time':
                    field.xtype = 'timefield';
                    field.format = fieldDefinition.format || 'H:i';
                    break;
                case 'datetime':
                    field.xtype = 'datetimefield'; // form ux.datetimefield
                    break;
                case 'bool':
                case 'boolean':
                    if (category === 'editDialog') {
                        field.xtype = 'checkbox';
                        field.boxLabel = i18n._hidden(_.get(fieldDefinition, 'boxLabel', field.fieldLabel));
                        field.checked = field['default'];
                        field.hideLabel = !_.get(fieldDefinition, 'boxLabel');
                        field.blurOnChange = true;
                    } else {
                        field.xtype = 'booleancombo';
                        field.blurOnSelect = true;
                    }
                    break;
                case 'bigint':
                case 'integer':
                    field.xtype = 'numberfield';
                    field.allowDecimals = false;

                    if (fieldDefinition.specialType && fieldDefinition.specialType === 'percent') {
                        field.xtype = 'extuxnumberfield';
                        field.useThousandSeparator = false;
                        field.suffix = ' %';
                    }

                    if (fieldDefinition.specialType && fieldDefinition.specialType === 'durationSec') {
                        field.xtype = 'durationspinner';
                        field.baseUnit = 'seconds';
                    }

                    if (fieldDefinition.specialType && fieldDefinition.specialType === 'minutes') {
                        field.xtype = 'durationspinner';
                        field.baseUnit = 'minutes';
                    }
                    
                    if (fieldDefinition.specialType && fieldDefinition.specialType === 'bytes1000') {
                        field.xtype = 'extuxbytesfield';
                        field.forceUnit = _.get(fieldDefinition, 'uiconfig.forceUnit', null);
                    }
                    
                    if (fieldDefinition.max) {
                        field.maxValue = fieldDefinition.max;
                    }

                    if (fieldDefinition.min || fieldDefinition.unsigned) {
                        field.minValue = fieldDefinition.min || 0;
                        field.allowNegative = false;
                    }

                    const spinnerConfig = _.get(fieldDefinition, 'uiconfig.fieldConfig.spinner', null);
                    if (spinnerConfig) {
                        field.xtype = 'uxspinner';
                        field.strategy = Object.assign({
                            xtype: 'number',
                            incrementValue : 1,
                            minValue: field.minValue,
                            maxValue: field.maxValue,
                        }, spinnerConfig);
                    }

                    break;
                case 'float':
                    field.xtype = field.xtype || 'numberfield';
                    field.decimalPrecision = field.decimalPrecision || 2;

                    if (fieldDefinition.specialType && fieldDefinition.specialType === 'percent') {
                        field.xtype = 'extuxnumberfield';
                        field.suffix = ' %';
                    }

                    if (fieldDefinition.specialType && fieldDefinition.specialType === 'discount') {
                        field.xtype = 'discountfield';
                    }

                    if (fieldDefinition.max) {
                        field.maxValue = fieldDefinition.max;
                    }

                    if (fieldDefinition.min) {
                        field.minValue = fieldDefinition.min;
                    }
                    break;
                case 'user':
                    field.xtype = 'addressbookcontactpicker';
                    field.userOnly = true;
                    field.useAccountRecord = true;
                    break;
                case 'relation':
                case 'relations':
                    if (fieldDefinition.config && fieldDefinition.config.appName && fieldDefinition.config.modelName) {
                        field.xtype = 'tinerelationpickercombo';
                        field.recordClass = Tine[fieldDefinition.config.appName].Model[fieldDefinition.config.modelName];
                        field.app = fieldDefinition.config.appName;
                        field.relationType = fieldDefinition.config.type;
                        field.modelUnique = true;
                        if (fieldDefinition.config.additionalFilterSpec) {
                            field.additionalFilterSpec = fieldDefinition.config.additionalFilterSpec;
                        }
                        // TODO pass degree and other options in config?
                        field.relationDegree = 'sibling';

                        if (fieldType === 'relations') {
                            _.assign(field, {
                                title: i18n._(fieldDefinition.label),
                                xtype: 'tinerelationpickergridpanel',
                                isFormField: true,
                                fieldName: fieldDefinition.fieldName,
                                hideHeaders: true,
                                height: 80 /* 4 records */ + 2 * 26 /* 2 toolbars */
                            });
                        }
                    }
                    break;
                case 'record':
                    if (fieldDefinition.config && fieldDefinition.config.appName && fieldDefinition.config.modelName) {
                        if (fieldDefinition.config.additionalFilterSpec) {
                            field.additionalFilterSpec = fieldDefinition.config.additionalFilterSpec;
                        }
                        field.fieldLabel = field.fieldLabel ? field.fieldLabel :
                            Tine.Tinebase.data.RecordMgr.get(fieldDefinition.config.appName, fieldDefinition.config.modelName)?.getRecordName();

                        // @TODO: denormalizationOf should have an edit plugin
                        if (category === 'editDialog' && fieldDefinition.config.dependentRecords && !fieldDefinition.config.denormalizationOf) {
                            field.xtype = 'tw-recordEditField';
                            field.enableDelete = true;
                            field.appName = fieldDefinition.config.appName;
                            field.modelName = fieldDefinition.config.modelName;
                            break;
                        }
                        var picker = Tine.widgets.form.RecordPickerManager.get(
                            fieldDefinition.config.appName,
                            fieldDefinition.config.modelName,
                            Ext.apply(field, config)
                        );
                        // avoid overwriting plugins from config (see Ext.apply bellow)
                        delete config.plugins;

                        field = picker;
                    }
                    break;
                case 'records':
                    if (category === 'editDialog') {
                        Ext.apply(field, config);
                        field.xtype = field.xtype || 'wdgt.pickergrid';
                        field.fieldLabel = field.fieldLabel ? field.fieldLabel :
                            Tine.Tinebase.data.RecordMgr.get(fieldDefinition.config.appName, fieldDefinition.config.modelName)?.getRecordsName();
                        field.recordClass = Tine[fieldDefinition.config.appName].Model[fieldDefinition.config.modelName];
                        field.isFormField = true;
                        field.fieldName = fieldDefinition.fieldName;
                        // NOTE: it's hard to compute height here as enableTbar, hideHeaders is calculated on runtime
                        //       default: the column headers (two lines in narrow dialogs), three records, the toolbar
                        field.height = _.get(fieldDefinition, 'uiconfig.height')
                            || 42 /* headers */ + 3 * 24 /* 3 records */ + (field.enableTbar || 0) * 26 + 26 /* toolbar */;
                        if (_.get(fieldDefinition, 'config.dependentRecords', false) || _.get(fieldDefinition, 'config.storage') === 'json') {
                            // @TODO use different widget here (e.g. quickadd gird)
                            var modelConf = field.recordClass.getModelConfiguration() || {};
                            if (modelConf.isMetadataModelFor) {
                                field.isMetadataModelFor = modelConf.isMetadataModelFor;
                                field.height = field.height + 26; // picker
                            }
                            field.allowCreateNew = true;
                            field.refIdField = _.get(fieldDefinition, 'config.refIdField', undefined);
                            _.set(field, 'editDialogConfig.mode', 'local');
                        }
                        if (fieldDefinition.config.additionalFilterSpec) {
                            field.additionalFilterSpec = fieldDefinition.config.additionalFilterSpec;
                        }
                    } else {
                        config.allowMultiple = true;
                        var picker = Tine.widgets.form.RecordPickerManager.get(
                            fieldDefinition.config.appName,
                            fieldDefinition.config.modelName,
                            Ext.apply(field, config)
                        );
                        field = picker;
                    }
                    break;
                case 'localizedString':
                    field.xtype = field.type === 'string' ?
                        'tw-localized-string-text-field' :
                        'tw-localized-string-text-area';
                    break;
                case 'model':
                    field.xtype = 'tw-modelpicker';
                    break
                case 'dynamicRecord':
                    if (fieldDefinition.uiconfig?.subjectTypes) {
                        // one user, group or role (uiconfig subjectTypes: type => the value stored for it): the picker
                        // sets the type field too (config.refModelField, without own control: uiconfig disabled)
                        field.xtype = 'tw-subjectpicker';
                        field.types = fieldDefinition.uiconfig.subjectTypes;
                        field.typeField = fieldDefinition.config.refModelField;
                        break;
                    }
                    // NOTE: this editor depends and the className _data_ and therefore can't be assigned statically
                    //       as the editor api (get/setValue) does not know about the record the value comes from
                    //       it's not possible to auto create a editor here
                    field.xtype = 'tw-recordEditField';
                    field.appName = fieldDefinition.config.appName;
                    field.modelName = fieldDefinition.config.refModelField;
                    field.fieldName = fieldDefinition.fieldName;
                    break
                case 'keyfield':
                    field.xtype = 'widget-keyfieldcombo';
                    field.app = fieldDefinition.config?.application || app;
                    field.keyFieldName = fieldDefinition.name;
                    break;
                case 'text':
                case 'fulltext':
                    if (! field.xtype && supportedACETypes.indexOf(fieldDefinition.specialType) >= 0) {
                        field.xtype = 'tw-acefield';
                        field.mode = fieldDefinition.specialType;
                    }
                    field.xtype = field.xtype || 'textarea';
                    field.height = _.get(fieldDefinition, 'uiconfig.fieldConfig.height') || _.get(fieldDefinition, 'uiconfig.height') || 70;
                    break;
                case 'stringAutocomplete':
                    field.xtype = 'tine.widget.field.AutoCompleteField';
                    field.appName = fieldDefinition.config.appName;
                    field.modelName = fieldDefinition.config.modelName;
                    break;
                case 'numberableStr':
                case 'numberableInt':
                    field.xtype = 'numberablefield';
                    field.readOnly = ! _.get(field, 'config.editable');
                    field.emptyText = window.i18n._('Gets assigned automatically');
                    break;
                case 'json':
                    field.xtype = field.xtype || 'tw-acefield';
                    field.mode = 'json';
                    field.height = 150; // 12 lines
                    break;
                case 'xml':
                    field.xtype = 'tw-acefield';
                    field.mode = 'xml';
                    field.height = 150; // 12 lines
                    break;
                case 'container':
                    field.xtype = 'tinewidgetscontainerselectcombo';
                    break;
                case 'containers':
                    field.xtype = 'containerspicker';
                    field.appName = fieldDefinition.config.appName;
                    field.modelName = fieldDefinition.config.modelName;
                    break;
                case 'filelocation':
                    field.xtype = 'fileselectionfield';
                    field.mode = fieldDefinition.config.mode;
                    field.locationTypesEnabled = fieldDefinition.config.locationTypesEnabled;
                    field.allowMultiple = fieldDefinition.config.allowMultiple;
                    field.constraint = fieldDefinition.config.constraint;
                    field.initialPath = fieldDefinition.config.initialPath;
                    field.fileName = fieldDefinition.config.fileName;
                    break;
                case 'hexcolor':
                    field.xtype = 'colorfield';
                    field.width = 80;
                    break;
                case 'language':
                    field.xtype = 'tw-languagepicker';
                    break;
                case 'label':
                    field.xtype = 'label';
                    break;
                case 'url':
                    field.xtype = 'urlfield';
                    break;
                case 'password':
                    field.xtype = field.xtype || 'tw-passwordTriggerField';
                    break;
                default:
                    field.xtype = field.xtype || this.specialTypeMap[fieldDefinition.specialType] || 'textfield';

                    if (fieldDefinition.length) {
                        field.maxLength = fieldDefinition.length;
                    }
                    break;
            }

            Ext.apply(field, config);

            // markdown: wysiwyg editor (formats, markdown source, cheat sheet) - in edit dialogs, not in grids
            if (fieldDefinition.specialType === 'markdown' && category === Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG
                && ['textarea', 'tw-localized-string-text-area'].indexOf(field.xtype) >= 0
                && !_.some([].concat(field.plugins || []), (plugin) => plugin instanceof MarkdownEditorPlugin)) {
                field.plugins = [].concat(field.plugins || [], new MarkdownEditorPlugin({
                    // the line breaks of the field
                    model: fieldDefinition.appName && fieldDefinition.modelName
                        ? `${fieldDefinition.appName}_Model_${fieldDefinition.modelName}` : undefined,
                    fieldName: fieldDefinition.fieldName
                }));
            }

            return field;
        },

        /**
         * returns form field for given field
         *
         * @param {String/Tine.Tinebase.Application} appName
         * @param {Record/String} modelName
         * @param {String} fieldName
         * @param {String} category {editDialog|propertyGrid} optional.
         * @param {Object} config
         * @return {Object}
         */
        get: function(appName, modelName, fieldName, category, config) {
            var appName = this.getAppName(appName),
                modelName = this.getModelName(modelName),
                categoryKey = this.getKey([appName, modelName, fieldName, category]),
                genericKey = this.getKey([appName, modelName, fieldName]),
                config = config || {};

            // check for registered field
            var field = fields[categoryKey] ? fields[categoryKey] : fields[genericKey];
            field = field ? Object.assign({}, field, config) : null;

            // check for common names
            if (! field) {
                field = this.getByFieldname(fieldName, config);
            }

            // check for known datatypes
            if (! field) {
                field = this.getByModelConfig(appName, modelName, fieldName, category, config);
            }

            return field;
        },

        /**
         * register renderer for given field
         *
         * @param {String/Tine.Tinebase.Application} appName
         * @param {Record/String} modelName
         * @param {String} fieldName
         * @param {Object} field
         * @param {String} category {editDialog|propertyGrid} optional.
         */
        register: function(appName, modelName, fieldName, field, category) {
            var appName = this.getAppName(appName),
                modelName = this.getModelName(modelName),
                categoryKey = this.getKey([appName, modelName, fieldName, category]),
                genericKey = this.getKey([appName, modelName, fieldName]);

            field.name = fieldName;
            field.fieldName = fieldName;
            fields[category ? categoryKey : genericKey] = field;
        },

        /**
         * check if a field is explicitly registered
         *
         * @param {String/Tine.Tinebase.Application} appName
         * @param {Record/String} modelName
         * @param {String} fieldName
         * @param {String} category {editDialog|propertyGrid} optional.
         * @return {Boolean}
         */
        has: function(appName, modelName, fieldName, category) {
            var appName = this.getAppName(appName),
                modelName = this.getModelName(modelName),
                categoryKey = this.getKey([appName, modelName, fieldName, category]),
                genericKey = this.getKey([appName, modelName, fieldName]);

            // check for registered renderer
            return (fields[categoryKey] ? fields[categoryKey] : fields[genericKey]) ? true : false;
        },

        /**
         * returns the modelName by modelName or record
         *
         * @param {Record/String} modelName
         * @return {String}
         */
        getModelName: function(modelName) {
            return Ext.isFunction(modelName) ? modelName.getMeta('modelName') : modelName;
        },

        /**
         * returns the modelName by appName or application instance
         *
         * @param {String/Tine.Tinebase.Application} appName
         * @return {String}
         */
        getAppName: function(appName) {
            return Ext.isString(appName) ? appName : appName.appName;
        },

        /**
         * returns a key by joining the array values
         *
         * @param {Array} params
         * @return {String}
         */
        getKey: function(params) {
            return params.join('_');
        },

        getDescriptionHTML: function (description) {
            //todo: implement onclick with pop up dialog, extend ext:qtip
            return '<span class="field-description" ext:qtip="' + Ext.util.Format.htmlEncode(description) + '"/>';
        }
    };
}();
