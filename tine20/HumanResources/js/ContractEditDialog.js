/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * @copyright   Copyright (c) 2013 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.HumanResources');

import './convertTsPtWtToTimeSlotExplainer'

/**
 * @namespace   Tine.HumanResources
 * @class       Tine.HumanResources.ContractEditDialog
 * @extends     Tine.widgets.dialog.EditDialog
 * 
 * <p>Contract Compose Dialog</p>
 * <p></p>
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * 
 * @param       {Object} config
 * @constructor
 * Create a new Tine.HumanResources.ContractEditDialog
 */
Tine.HumanResources.ContractEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {
    
    /**
     * @private
     */
    appName: 'HumanResources',
    evalGrants: false,
    
    windowHeight: 550,
    
    /**
     * just update the contract grid panel, no persisten
     * 
     * @type String
     */
    mode: 'local',
    
    /**
     * The record is editable if the valid interval is in the future or not older than 2 hours
     * This property is set accordingly
     * 
     * @type 
     */
    allowEdit: null,

    displayNotes: true,

    /**
     * overwrite update toolbars function (we don't have record grants yet)
     * @private
     */
    updateToolbars: function() {
    },

    /**
     * inits the component
     */
    initComponent: function() {
        Tine.HumanResources.ContractEditDialog.superclass.initComponent.call(this);
        this.window.confirmLeavSite = false
    },

    onRecordLoad: function() {
        // interrupt process flow until dialog is rendered
        if (! this.rendered) {
            this.onRecordLoad.defer(250, this);
            return;
        }
        
        Tine.HumanResources.ContractEditDialog.superclass.onRecordLoad.call(this);

        const isNewRecord = !this.record.get('creation_time');

        if (isNewRecord) {
            if (! this.record.get('feast_calendar_id')) {
                this.getForm().findField('feast_calendar_id').setValue(Tine.Tinebase.configManager.get('defaultFeastCalendar', 'HumanResources'));
            }
        } else {
            this.window.setTitle(String.format(i18n._('Edit {0}'), this.i18nRecordName));
        }

        this.loadedWorkingTimeSchemeId = _.get(this.record.get('working_time_scheme'), 'id', null);
        this.applyWorkingTimeSchema(this.record.get('working_time_scheme'));
        // existing contracts keep their vacation days until the vacation days of a 5-day week or the working time change
        if (isNewRecord) {
            this.updateVacationDays();
        }

        // the holiday calendar and the working time scheme (another scheme) can't be changed if there are cleared
        // working time reports in the period of the contract (is_editable is resolved by the server, which also checks
        // it on save) - a change of the working time is a new contract (see ContractGridPanel.onNewContract)
        if (this.record.get('creation_time') && this.record.get('is_editable') === false) {
            this.getForm().items.each(function(formField) {
                if (['start_date', 'feast_calendar_id', 'working_time_scheme'].includes(formField.name)) {
                    formField.setDisabled(true);
                }
            }, this);
        }

        // the period can't be reduced such that cleared working time reports are outside of it (checked by the server)
        const clearedUntil = this.record.get('cleared_until');
        const endDateField = this.getForm().findField('end_date');
        endDateField.setMinValue(!clearedUntil ? null : (Ext.isDate(clearedUntil) ? clearedUntil.clearTime(true) :
            Date.parseDate(String(clearedUntil).substr(0, 10), 'Y-m-d')));
        endDateField.minText = this.app.i18n._('There are cleared working time reports until {0}, the contract can not end before.');
        endDateField.validate();
    },

    applyWorkingTimeSchema: function(workingtimeSchema) {
        // the record holds the data of the scheme (see onWorkingtimeSchemaSelect)
        const schemeData = this.record.get('working_time_scheme');
        if (! workingtimeSchema || ! _.isObject(schemeData)) {
            return;
        }

        // shared schemes are edited in the working time scheme dialog
        const readOnly = _.get(schemeData, 'type') === 'shared';
        if (!readOnly) {
            // individual schemes (and templates copied into them) have no versions
            schemeData.versions = [];
        }
        const changeableFrom = schemeData.id && schemeData.id === this.loadedWorkingTimeSchemeId ?
            this.record.get('working_time_changeable_from') : null;

        // only shared schemes have versions (edited in the working time scheme dialog), a change of an individual
        // scheme after cleared working time reports is a new contract
        this.workingTimeSchemeVersions.init(schemeData, changeableFrom, readOnly, false);

        const locked = !!changeableFrom;
        const hint = locked ? String.format(
            this.app.i18n._('There are cleared working time reports in the period of the contract. A change of the working time is a new contract from {0} on.'),
            Date.parseDate(this.workingTimeSchemeVersions.changeableFrom, 'Y-m-d').format(Ext.form.DateField.prototype.format)) : '';
        // the contract grid of the employee dialog creates the new contract (see onNewContract)
        const canCreate = !!this.record.get('creation_time') && this.hasListener('newcontract');
        if (this.workingTimeLockedHint.rendered) {
            this.workingTimeLockedHint.update(Ext.util.Format.htmlEncode(hint));
        } else {
            this.workingTimeLockedHint.html = Ext.util.Format.htmlEncode(hint);
        }
        this.newContractButton.setVisible(canCreate);
        this.newContractBar.setVisible(locked || canCreate);
        this.newContractBar.ownerCt.doLayout();
    },

    /**
     * the contract grid of the employee dialog asks for the start date and opens the new contract - changes of this
     * dialog are applied to the contract before, the new contract starts with them
     */
    onNewContract: async function() {
        this.onRecordUpdate();
        if (Object.keys(this.record.getChanges()).length) {
            // resolves only if the changes are valid (else the dialog shows the errors and stays open)
            await this.applyChanges();
        }
        this.fireEvent('newcontract', this.record.id);
        this.onCancel(true);
    },

    /**
     * applies the json data to the form
     * 
     * @param {Object} jsonData
     */
    applyJsonData: function(jsonData) {
        jsonData = Ext.isString(jsonData) ? Ext.decode(jsonData) : jsonData;

        var days = jsonData.days,
        form = this.getForm(),
        sum = 0.0;

        for (var index = 0; index < 7; index++) {
            form.findField('weekdays_' + index).setValue(days[index]);
            sum = sum + parseFloat(days[index]);
        }
        
        form.findField('working_hours').setValue(sum);
    },
    
    updateWorkingHours: function(formField, newValue, oldValue) {
        var sum = 0;
        for (var index = 0; index < 7; index++) {
            sum += parseFloat(this.getForm().findField(('weekdays_' + index)).getValue());
        }
        
        this.getForm().findField('working_hours').setValue(sum);
        this.updateVacationDays();
    },

    /**
     * the weekly working days for the vacation: the weekdays with working time of the scheme valid at the start of
     * the contract (individual schemes: the working hours of the form, shared schemes: the version valid at the start)
     *
     * @return {Number|null} null if there is no working time scheme
     */
    getWeeklyWorkingDays: function() {
        const scheme = this.record.get('working_time_scheme');
        if (!_.isObject(scheme)) {
            return null;
        }

        let json = this.getJsonData();
        if (_.get(scheme, 'type') === 'shared') {
            const startDate = this.getForm().findField('start_date').getValue();
            const start = Ext.isDate(startDate) ? startDate.format('Y-m-d') : null;
            const version = _.last(_.sortBy(_.filter(_.get(scheme, 'versions') || [], (v) =>
                start && String(v.valid_from).substr(0, 10) <= start), (v) => String(v.valid_from).substr(0, 10)));
            json = _.get(version || scheme, 'json');
            json = Ext.isString(json) ? Ext.decode(json) : json;
        }

        return _.filter(_.get(json, 'days') || [], (seconds) => parseFloat(seconds) > 0).length;
    },

    /**
     * the vacation days of a calendar year: the vacation days of a 5-day week converted to the weekly working days,
     * rounded to whole days (half days up, like Section 5 (2) BUrlG) - same as HumanResources_Model_Contract::
     * calculateVacationDays
     *
     * @param {Number} baseDays vacation days of a 5-day week
     * @param {Number} weeklyWorkingDays
     * @return {Number}
     */
    calculateVacationDays: function(baseDays, weeklyWorkingDays) {
        return Math.round(baseDays * weeklyWorkingDays / 5);
    },

    /**
     * derives the weekly working days from the working time scheme and calculates the vacation days
     */
    updateVacationDays: function() {
        const form = this.getForm();
        const weeklyWorkingDays = this.getWeeklyWorkingDays();
        if (weeklyWorkingDays === null) {
            return;
        }
        form.findField('vacation_entitlement_days').setValue(weeklyWorkingDays);

        const baseDays = form.findField('vacation_entitlement_base').getValue();
        form.findField('vacation_days').setValue(Ext.isNumber(baseDays) ?
            this.calculateVacationDays(baseDays, weeklyWorkingDays) : '');
    },

    /**
     * returns appropriate json for the template or the contract
     * 
     * @return {String}
     */
    getJsonData: function() {
        var values = this.getForm().getFieldValues(),
            days = [];
        
        for (var index = 0; index < 7; index++) {
            days[index] = parseFloat(values['weekdays_' + index]);
        }
        
        return {days: days};
    },

    /**
     * closes open subpanels on cancel
     */
    onCancel: function() {
        Tine.HumanResources.ContractEditDialog.superclass.onCancel.call(this);
    },
    
    /**
     * executed when record gets updated from form
     * @private
     */
    onRecordUpdate: function() {
        // the shown working hours / rules may be the ones of a version (see WorkingTimeSchemeVersions)
        this.workingTimeSchemeVersions.beforeRecordUpdate();

        const working_time_scheme = this.record.get('working_time_scheme');

        Tine.HumanResources.ContractEditDialog.superclass.onRecordUpdate.call(this);

        this.record.set('working_time_scheme', working_time_scheme);
        this.blConfigPanel.onParentRecordUpdate(this, this.record);
        _.set(this.record, 'data.working_time_scheme.json', this.getJsonData());
        this.workingTimeSchemeVersions.afterRecordUpdate(this.record.get('working_time_scheme'));

        // in local mode the data of the selected record of record pickers is returned - this would be the scheme as
        // loaded / selected without the changed working hours and rules
        const wtsPicker = this.getForm().findField('working_time_scheme');
        if (_.get(wtsPicker, 'selectedRecord.data') && _.isObject(this.record.get('working_time_scheme'))) {
            wtsPicker.selectedRecord.data = this.record.get('working_time_scheme');
        }
    },
    
    /**
     * returns dialog
     * 
     * NOTE: when this method gets called, all initalisation is done.
     * 
     * @return {Object}
     * @private
     */
    getFormItems: function() {
        const fieldManager = _.bind(Tine.widgets.form.FieldManager.get,
            Tine.widgets.form.FieldManager, 'HumanResources', 'Contract', _,
            Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG);

        // blpipes is of type records with subrecord hr.blconfig
        this.blConfigPanel = new Tine.Tinebase.BL.BLConfigPanel({
            app: this.app,
            height: 150,
            // sits in a fieldset already - no additional frame (QuickaddGridPanel default)
            frame: false,
            editDialog: this,
            owningRecordClass: Tine.HumanResources.Model.WorkingTimeScheme,
            dataPath: 'data.working_time_scheme.blpipe',
            title: this.app.i18n._('Working Time Rules')
        });

        this.workingTimeSchemeVersions = new Tine.HumanResources.WorkingTimeSchemeVersions({
            app: this.app,
            blConfigPanel: this.blConfigPanel,
            applyJsonData: this.applyJsonData.bind(this),
            getJsonData: this.getJsonData.bind(this),
            getWeekdayFields: () => _.map(_.range(7), (index) => this.getForm().findField('weekdays_' + index))
        });

        var weekdayFieldDefaults = {

            xtype: 'durationspinner',
            baseUnit: 'seconds',
            anchor: '100%',
            labelSeparator: '',
            allowBlank: true,
            columnWidth: 1/7,
            listeners: {
                scope:  this,
                blur: this.updateWorkingHours.createDelegate(this),
                spin: this.updateWorkingHours.createDelegate(this)
            }
        };

        return {
            xtype: 'tabpanel',
            plain:true,
            plugins: [{
                ptype : 'ux.tabpanelkeyplugin'
            }],
            defaults: {
                hideMode: 'offsets'
            },
            activeTab: 0,
            items: [{
            title: this.app.i18n._('Contract'),
            autoScroll: true,
            border: false,
            frame: true,
            layout: 'fit',
            items: [{
                layout: 'hfit',
                items: [{
                    xtype: 'fieldset',
                    layout: 'hfit',
                    autoHeight: true,
                    title: this.app.i18n._('Contract'),
                    items: [{
                        xtype: 'columnform',
                        defaults: {columnWidth: 1/2},
                        items: [[
                                {xtype: 'datefield', name: 'start_date', fieldLabel: this.app.i18n._('Start Date'), allowBlank: false, columnWidth: 1/2,
                                    // shared schemes: the version valid at the start gives the weekly working days
                                    listeners: {scope: this, change: this.updateVacationDays, select: this.updateVacationDays}},
                                {xtype: 'extuxclearabledatefield', name: 'end_date',   fieldLabel: this.app.i18n._('End Date'), columnWidth: 1/2}
                            ], [
                                fieldManager('feast_calendar_id', { allowBlank: false, blurOnSelect: true, columnWidth: 1/2 })
                            ], [
                                // the vacation days are calculated from the vacation days of a 5-day week and the
                                // weekly working days of the working time scheme (see updateVacationDays)
                                {
                                    xtype: 'numberfield',
                                    name: 'vacation_entitlement_base',
                                    fieldLabel: this.app.i18n._('Vacation days of a 5-day week'),
                                    allowBlank: false,
                                    allowDecimals: false,
                                    allowNegative: false,
                                    enableKeyEvents: true,
                                    columnWidth: 1/3,
                                    listeners: {
                                        scope: this,
                                        keyup: this.updateVacationDays,
                                        change: this.updateVacationDays
                                    }
                                }, {
                                    xtype: 'numberfield',
                                    name: 'vacation_entitlement_days',
                                    fieldLabel: this.app.i18n._('Weekly working days for vacation'),
                                    readOnly: true,
                                    columnWidth: 1/3
                                }, {
                                    xtype: 'numberfield',
                                    name: 'vacation_days',
                                    fieldLabel: this.app.i18n._('Vacation days of one calendar year'),
                                    readOnly: true,
                                    columnWidth: 1/3
                                }
                        ]]
                    }]
                }, {
                    xtype: 'fieldset',
                    layout: 'hfit',
                    autoHeight: true,
                    title: this.app.i18n._('Working Time'),
                    items: [this.newContractBar = new Ext.Container({
                        // hint and button for a new contract (a change of the working time)
                        hidden: true,
                        layout: 'column',
                        style: 'padding-bottom: 8px;',
                        items: [this.workingTimeLockedHint = new Ext.BoxComponent({
                            columnWidth: 1,
                            style: 'padding: 4px 8px 0 0;'
                        }), this.newContractButton = new Ext.Button({
                            text: this.app.i18n._('New contract from ...'),
                            tooltip: this.app.i18n._('A change of the working time is a new contract: the current contract ends, the new one starts with its data.'),
                            iconCls: 'action_add',
                            scope: this,
                            handler: this.onNewContract
                        })]
                    }), {
                        xtype: 'columnform',
                        labelAlign: 'top',
                        items: [
                        [
                                Tine.widgets.form.RecordPickerManager.get('HumanResources', 'WorkingTimeScheme', {
                                    fieldLabel: this.app.i18n._('Working Time Schema'),
                                    columnWidth: 2/3,
                                    name: 'working_time_scheme',
                                    additionalFilters: [{field: 'type', operator: 'not', value: 'individual'}],
                                    listeners: {
                                        scope:  this,
                                        select: this.onWorkingtimeSchemaSelect.createDelegate(this)
                                    }
                                }), {
                                    fieldLabel: this.app.i18n._('Working Hours per Week'),
                                    xtype: 'durationspinner',
                                    baseUnit: 'seconds',
                                    disabled: true,
                                    name: 'working_hours',
                                    columnWidth: 1/3
                                }
                            ],
                            this.workingTimeSchemeVersions.getItems(),
                            
                            [Ext.apply({
                                fieldLabel: this.app.i18n._('Mon.'),
                                name: 'weekdays_0'
                            }, weekdayFieldDefaults), Ext.apply({
                                fieldLabel: this.app.i18n._('Tue.'),
                                name: 'weekdays_1'
                            }, weekdayFieldDefaults), Ext.apply({
                                fieldLabel: this.app.i18n._('Wed.'),
                                name: 'weekdays_2'
                            }, weekdayFieldDefaults), Ext.apply({
                                fieldLabel: this.app.i18n._('Thu.'),
                                name: 'weekdays_3'
                            }, weekdayFieldDefaults), Ext.apply({
                                fieldLabel: this.app.i18n._('Fri.'),
                                name: 'weekdays_4'
                            }, weekdayFieldDefaults), Ext.apply({
                                fieldLabel: this.app.i18n._('Sat.'),
                                name: 'weekdays_5'
                            }, weekdayFieldDefaults), Ext.apply({
                                fieldLabel: this.app.i18n._('Sun.'),
                                name: 'weekdays_6'
                            }, weekdayFieldDefaults)],
                            [this.blConfigPanel]
                        ]
                    }]
                }, {
                    xtype: 'fieldset',
                    layout: 'hfit',
                    autoHeight: true,
                    title: this.app.i18n._('Additional Parameters'),
                    items: [{
                        xtype: 'columnform',
                        items: [
                            [fieldManager('yearly_turnover_goal', {columnWidth: 1/2})]
                        ]
                    }]
                }]
            }]
        }]
        };
    },

    onSaveAndClose: function () {
        const start = this.getForm().findField('start_date').getValue()
        const end = this.getForm().findField('end_date').getValue()
        if (end && start > end) {
            Ext.MessageBox.alert(
              this.app.i18n._('Failed'),
              this.app.i18n._('The start date of the contract must be before the end date!')
            );
            return
        }

        Tine.HumanResources.ContractEditDialog.superclass.onSaveAndClose.call(this);
    },

    onWorkingtimeSchemaSelect: function(combo, record, index) {
        this.record.set('working_time_scheme', record.data);
        this.applyWorkingTimeSchema(record);
        this.updateVacationDays();
    }
});
