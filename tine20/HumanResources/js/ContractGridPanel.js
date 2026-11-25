/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * @copyright   Copyright (c) 2012-2013 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.HumanResources');

/**
 * @namespace   Tine.HumanResources
 * @class       Tine.HumanResources.EmployeeEditDialog
 * @extends     Tine.widgets.dialog.EditDialog
 * 
 * <p>Employee Compose Dialog</p>
 * <p></p>
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * 
 * @param       {Object} config
 * @constructor
 * Create a new Tine.HumanResources.EmployeeEditDialog
 */

Tine.HumanResources.ContractGridPanel = Ext.extend(Tine.widgets.grid.GridPanel, {
    /*
     * config
     */
    editDialogRecordProperty: 'contracts',
    /**
     * the calling editDialog
     * @type {Tine.HumanResources.EmployeeEditDialog}
     */
    editDialog: null,
    usePagingToolbar: false,

    /**
     * initializes the component
     */
    initComponent: function() {
        this.title = this.app.i18n.ngettext('Contract', 'Contracts', 2);
        if (this.editDialog) {
            this.bbar = [];
            this.storeRemoteSort = false;
            this.listenMessageBus = false;
            // the contract dialog asks for a new contract (following the edited one)
            this.editDialogConfig = Object.assign({}, this.editDialogConfig, {
                listeners: {
                    scope: this,
                    update: this.onUpdateRecord,
                    newcontract: this.onNewContract
                }
            });
        }

        this.initDetailsPanel();
        
        Tine.HumanResources.ContractGridPanel.superclass.initComponent.call(this);

        if (this.editDialog) {
            this.fillBottomToolbar();
        }
    },
    
    /**
     * @private
     */
    initDetailsPanel: function() {
        this.detailsPanel = new Tine.HumanResources.ContractDetailsPanel({
            modelConfig: this.modelConfig,
            grid: this,
            app: this.app
        });
    },
    /**
     * will be called in Edit Dialog Mode
     */
    fillBottomToolbar: function() {
        const nCondition = (action) => {
            return this.getGrid().getSelectionModel().getSelections().length === 1;
        };
        const grantsCondition = () => {
            const accountGrants = _.get(this, 'editDialog.record.data.account_grants', {});
            return accountGrants['adminGrant'] || accountGrants['updateEmployeeDataGrant'];
        };
        const isEditableCondition = () => {
            const contract = _.get(this.getGrid().getSelectionModel().getSelections(), '[0]')
            return contract.get('is_editable') || contract.id.length == 13;
        };

        this.action_addInNewWindow.actionUpdater = (action) => {
            action.setDisabled(!grantsCondition());
        };
        this.action_editInNewWindow.actionUpdater = (action) => {
            action.setDisabled(!(nCondition(action) /*&& isEditableCondition(action) always allow to open*/));
        };
        this.action_deleteRecord.actionUpdater = (action) => {
            action.setDisabled(!(nCondition(action) && grantsCondition(action)));
        };

        this.action_newContract = new Ext.Action({
            text: this.app.i18n._('New contract from ...'),
            tooltip: this.app.i18n._('A change of the working time is a new contract: the current contract ends, the new one starts with its data.'),
            iconCls: 'action_add',
            scope: this,
            handler: () => this.onNewContract(_.get(this.getGrid().getSelectionModel().getSelections(), '[0].id')),
            actionUpdater: (action) => {
                const contract = _.get(this.getGrid().getSelectionModel().getSelections(), '[0]');
                action.setDisabled(!(nCondition(action) && grantsCondition() && contract.get('creation_time')));
            }
        });
        this.actionUpdater.addActions([this.action_newContract]);

        const tbar = this.getBottomToolbar();
        tbar.addButton(new Ext.Button(this.action_addInNewWindow));
        tbar.addButton(new Ext.Button(this.action_newContract));
        tbar.addButton(new Ext.Button(this.action_editInNewWindow));
        tbar.addButton(new Ext.Button(this.action_deleteRecord));
    },

    toDate: function(value) {
        return !value ? null : (Ext.isDate(value) ? value.clearTime(true) :
            Date.parseDate(String(value).substr(0, 10), 'Y-m-d'));
    },

    /**
     * asks for the start date of a new contract following the given one
     *
     * @param {String} contractId
     */
    onNewContract: function(contractId) {
        const contract = contractId ? this.getStore().getById(contractId) : null;
        if (!contract) {
            return;
        }

        // the working time is fixed until the first month without cleared working time reports
        const changeableFrom = this.toDate(contract.get('working_time_changeable_from'));
        let minDate = this.toDate(contract.get('start_date')).add(Date.DAY, 1);
        if (changeableFrom && changeableFrom > minDate) {
            minDate = changeableFrom;
        }
        let value = changeableFrom || new Date().getFirstDateOfMonth().add(Date.MONTH, 1);
        if (value < minDate) {
            value = minDate;
        }

        const dateField = new Ext.form.DateField({
            fieldLabel: this.app.i18n._('Start Date'),
            value: value,
            minValue: minDate,
            allowBlank: false,
            anchor: '100%'
        });
        const win = new Ext.Window({
            title: this.app.i18n._('New contract'),
            modal: true,
            width: 360,
            layout: 'form',
            bodyStyle: 'padding: 10px;',
            labelAlign: 'top',
            items: [dateField, {
                xtype: 'label',
                text: this.app.i18n._('The selected contract ends the day before. The new contract starts with its data (e.g. the working time and the vacation days), which can be changed then.')
            }],
            buttons: [{
                text: i18n._('Cancel'),
                iconCls: 'action_cancel',
                handler: () => win.close()
            }, {
                text: i18n._('Ok'),
                iconCls: 'action_saveAndClose',
                handler: () => {
                    if (dateField.isValid()) {
                        win.close();
                        this.createFollowingContract(contract, dateField.getValue());
                    }
                }
            }]
        });
        win.show();
    },

    /**
     * the given contract ends the day before the given date, a new contract with its data starts at this date
     *
     * @param {Tine.HumanResources.Model.Contract} contract
     * @param {Date} startDate
     */
    createFollowingContract: function(contract, startDate) {
        startDate = startDate.clearTime(true);
        const endDate = this.toDate(contract.get('end_date'));

        const record = this.createNewRecord();
        ['employee_id', 'feast_calendar_id', 'vacation_days', 'yearly_turnover_goal', 'vacation_entitlement_base',
            'vacation_entitlement_days', 'customfields'].forEach((field) => {
            if (contract.get(field) !== undefined) {
                record.set(field, _.cloneDeep(contract.get(field)));
            }
        });
        record.set('start_date', startDate);
        record.set('end_date', endDate && endDate >= startDate ? contract.get('end_date') : null);

        // a shared scheme is referenced, an individual one is copied (the new contract gets its own scheme)
        const wts = _.cloneDeep(contract.get('working_time_scheme'));
        if (_.isObject(wts) && _.get(wts, 'type') !== 'shared') {
            delete wts.id;
            wts.type = 'individual';
            wts.versions = [];
            _.forEach(wts.blpipe || [], (bl) => { delete bl.id; });
        }
        record.set('working_time_scheme', wts);

        this.onEditInNewWindow({actionType: 'add', previousContract: contract}, record);
    },

    /**
     * the previous contract of a new contract (see createFollowingContract) ends the day before the new one starts
     */
    onUpdateRecord: function(record, mode) {
        const previous = this.previousContract;
        const data = Ext.isString(record) ? Ext.decode(record) : _.get(record, 'data', {});
        const startDate = this.toDate(data.start_date);
        const isNew = !data.id || this.getStore().indexOfId(data.id) < 0;

        Tine.HumanResources.ContractGridPanel.superclass.onUpdateRecord.apply(this, arguments);

        if (previous && isNew && startDate && startDate > this.toDate(previous.get('start_date'))) {
            this.previousContract = null;
            const endDate = this.toDate(previous.get('end_date'));
            if (!endDate || endDate >= startDate) {
                previous.set('end_date', startDate.add(Date.DAY, -1));
            }
        }
    },
    /**
     * Opens the required EditDialog
     * @param {Object} actionButton the button the action was called from
     * @param {Tine.Tinebase.data.Record} record the record to display/edit in the dialog
     * @param {Array} plugins the plugins used for the edit dialog
     * @return {Boolean}
     */
    onEditInNewWindow: function(button, record, plugins) {
        this.previousContract = _.get(button, 'previousContract', null);
        return Tine.HumanResources.ContractGridPanel.superclass.onEditInNewWindow.call(this, button, record, plugins);
    },
    
    /**
     * called when Records have been added to the Store
     */
    onStoreAdd: function(store, records, index) {
        var contract = records[0];
        
        // has a temporary id -> check vacation overlap
        if (contract.id.length == 13) {
            this.checkVacationOverlap(contract);
        }
        
        Tine.HumanResources.ContractGridPanel.superclass.onStoreAdd.call(this, store, records, index);
    },
    
    /**
     * shows message if a previous defined vacation is in the time periodof the added contract
     * 
     * @param {Tine.Sales.Model.Contract} contract
     */
    checkVacationOverlap: function(contract) {
        var startDate = contract.get('start_date');
        var store = this.editDialog.vacationGridPanel.getStore();

        // if vacation grid panel has not been loaded, fetch records from the parent record
        if (store.getCount() == 0) {
            store = new Ext.util.MixedCollection();
            if (this.editDialog.record.data.vacation && this.editDialog.record.data.vacation.length) {
                for (var index = 0; index < this.editDialog.record.data.vacation.length; index++) {
                    store.add(new Tine.HumanResources.Model.FreeDay(this.editDialog.record.data.vacation[index]));
                }
            }
            
        }
        
        var found = false;
        store.each(function(record, index) {
            if (record.get('firstday_date') >= startDate) {
                found = true;
            }
        });
        
        if (found) {
            Ext.MessageBox.show({
                title: this.app.i18n._('Vacation in the same period'),
                msg: this.app.i18n._('Some vacation days fall within the period of the contract you added. Once you save this employee, the contract can no longer be changed.'),
                buttons: Ext.Msg.OK,
                scope: this,
                icon: Ext.MessageBox.WARNING
            });
        }
    }
});

