/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2016-2017 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.widgets.form');

/**
 * Generic 'Edit Record' form
 *
 * @namespace   Tine.widgets.form
 * @class       Tine.widgets.form.RecordForm
 * @extends     Ext.ux.form.ColumnFormPanel
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @constructor
 * @param {Object} config The configuration options.
 */

Tine.widgets.form.RecordForm = Ext.extend(Ext.FormPanel, {
    /**
     * record definition class  (required)
     * @cfg {Ext.data.Record} recordClass
     */
    recordClass: null,

    /**
     * {Tine.widgets.dialog.EditDialog} editDialog
     */
    editDialog: null,

    /**
     * tab panel plugin
     */
    tabPanelPlugin: null,

    labelAlign: 'top',

    initComponent: function() {
        var appName = this.recordClass.getMeta('appName'),
            app = Tine.Tinebase.appMgr.get(appName),
            fieldDefinitions = Tine.widgets.form.RecordForm.getFieldDefinitions(this.recordClass);

        let _ = window.lodash

        this.defaults = this.defaults || {};
        Ext.applyIf(this.defaults, {
            anchor: '100%',
            labelSeparator: ''
        });

        this.items = [];
        this.plugins = this.plugins || [];
        this.plugins.push({
            ptype: 'ux.itemregistry',
            key:   [app.appName, this.recordClass.getMeta('modelName'), 'RecordForm'].join('-')
        })

        // sometimes we need the instances from registry (e.g. printing)
        this.editDialog.recordForm = this;

        if (this.tabPanelPlugin) {
            let tabs = _.groupBy(fieldDefinitions, 'uiconfig.tab');
            this.tabPanelPlugin.init = this.tabPanelPlugin.init.createSequence((tabPanel) => {
                _.each(tabs, (fieldDefinitions, tabName) => {
                    if (tabName && tabName !== 'undefined') {
                        let items = [];
                        _.each(fieldDefinitions, (fieldDefinition) => {
                            items.push(Tine.widgets.form.FieldManager.get(app, this.recordClass, fieldDefinition.fieldName, 'editDialog'))
                        })
                        tabPanel.add({
                            title: app.i18n._hidden(tabName),
                            layout: 'form',
                            layoutConfig: {
                                enableResponsive: true,
                            },
                            border: true,
                            frame: true,
                            labelAlign: 'top',
                            autoScroll: true,
                            items: items,
                            defaults: {
                                anchor: '100%',
                                labelSeparator: ''
                            }
                        })
                    }
                })
            });
        }

        const fieldsToExclude = _.get(this, 'editDialog.fieldsToExclude', this.fieldsToExclude);
        const fieldsToInclude = _.get(this, 'editDialog.fieldsToInclude', this.fieldsToInclude);

        Ext.each(fieldDefinitions, function(fieldDefinition) {
            if (_.isArray(fieldsToExclude) && _.indexOf(fieldsToExclude, fieldDefinition.fieldName) >=0) return;
            if (_.isArray(fieldsToInclude) && _.indexOf(fieldsToInclude, fieldDefinition.fieldName) <0) return;
            if (fieldDefinition.uiconfig.tab) return;

            var field = Tine.widgets.form.FieldManager.get(app, this.recordClass, fieldDefinition.fieldName, 'editDialog');
            if (field) {
                // apply basic layout
                field.columnWidth = 1;
                // add edit dialog
                if (this.editDialog) {
                    field.editDialog = this.editDialog;
                }
                if (_.indexOf(this.editDialog.hideFields, fieldDefinition.fieldName) >= 0 || (this.editDialog.showFields && this.editDialog.showFields.length && this.editDialog.showFields.indexOf(fieldDefinition.fieldName) < 0)) {
                    field.hidden = true;
                }
                this.items.push([field]);
            }
        }, this);

        Tine.widgets.form.RecordForm.superclass.initComponent.call(this);
    },
    initBodyCfg: Ext.emptyFn
});

/**
 * get fieldDefinitions of all fields which should be present in recordForm
 *
 * @param recordClass
 * @return []
 */
Tine.widgets.form.RecordForm.getFieldDefinitions = function(recordClass) {
    var fieldNames = recordClass.getFieldNames(),
        modelConfig = recordClass.getModelConfiguration(),
        fieldsToExclude = ['description', 'tags', 'notes', 'attachments', 'relations', 'customfields', 'account_grants', 'grants'];

    Ext.each(Tine.Tinebase.Model.genericFields, function(field) {fieldsToExclude.push(field.name)});
    fieldsToExclude.push(recordClass.getMeta('idProperty'));

    let fieldDefs = _.sortBy(_.reduce(fieldNames, function(fieldDefinitions, fieldName) {
        var fieldDefinition = _.cloneDeep(modelConfig.fields[fieldName]);
        if (fieldDefinition && fieldsToExclude.indexOf(fieldDefinition.fieldName) < 0) {
            _.set(fieldDefinition, 'uiconfig.sorting', _.get(fieldDefinition, 'uiconfig.sorting', fieldDefinitions.length * 10));
            fieldDefinitions.push(fieldDefinition);
        }
        return fieldDefinitions;
    }, []), (field) => {return _.get(field, 'uiconfig.sorting')});


    return fieldDefs;
};

Tine.widgets.form.RecordForm.getFormFields = function(recordClass, configInterceptor) {
    const fieldDefinitions = Tine.widgets.form.RecordForm.getFieldDefinitions(recordClass);
    const fieldManager = _.bind(Tine.widgets.form.FieldManager.get,
        Tine.widgets.form.FieldManager, recordClass.getMeta('appName'), recordClass.getMeta('modelName'), _,
        Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG);

    return _.reduce(fieldDefinitions, function(formFields, fieldDefinition) {
        const fieldName = fieldDefinition.fieldName;
        const config = {};
        if (configInterceptor) {
            configInterceptor(fieldName, config, fieldDefinition)
        }
        const formFieldDefinition = fieldManager(fieldName, config);
        if (formFieldDefinition) {
            formFields[fieldDefinition.fieldName] = Ext.create(formFieldDefinition);
        }
        return formFields;
    }, {});
};

/**
 * height of the window of an edit dialog with a record form
 *
 * NOTE: the form has one field per row with the label on top (labelAlign: 'top')
 */
Tine.widgets.form.RecordForm.getFormHeight = function(recordClass, showFields, hideFields) {
    var dlgConstructor = Tine.widgets.dialog.EditDialog.getConstructor(recordClass),
        fieldDefinitions = Tine.widgets.form.RecordForm.getFieldDefinitions(recordClass),
        formHeight = 95; // btnfooter + tabpanel + paddings

    if (dlgConstructor) {
        // toolbar
        if (dlgConstructor.prototype.hasOwnProperty('initButtons')) {
            formHeight += 30;
        }
    }

    Ext.each(fieldDefinitions, function(fieldDefinition) {
        if ((showFields && showFields.length && showFields.indexOf(fieldDefinition.fieldName) < 0) ||
             hideFields && hideFields.indexOf(fieldDefinition.fieldName) >= 0) {
            return;
        }
        var app = Tine.Tinebase.appMgr.get(recordClass.getMeta('appName')),
            field = Tine.widgets.form.FieldManager.get(app, recordClass, fieldDefinition.fieldName, 'editDialog');

        if (!field || field.hidden) return;
        if (field.height) {
            formHeight += field.height + 30; // + label + margin
        } else if (field.xtype === 'checkbox' && field.hideLabel) {
            formHeight += 34; // box label next to the checkbox
        } else {
            formHeight += 58; // label + field + margin
        }
    });

    return formHeight;
};

Ext.reg('recordform', Tine.widgets.form.RecordForm);
