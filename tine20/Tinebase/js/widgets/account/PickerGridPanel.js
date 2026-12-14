/*
 * Tine 2.0
 * 
 * @package     Tinebase
 * @subpackage  widgets
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2009-2012 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/*global Ext, Tine*/

Ext.ns('Tine.widgets.account');

/**
 * Account Picker GridPanel
 *
 * @namespace   Tine.widgets.account
 * @class       Tine.widgets.account.PickerGridPanel
 * @extends     Tine.widgets.grid.PickerGridPanel
 *
 * <p>Account Picker GridPanel</p>
 * <p><pre>
 * TODO         use selectAction config?
 * </pre></p>
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schuele <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2009 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 * @param       {Object} config
 * @constructor Create a new Tine.widgets.account.PickerGridPanel
 */
Tine.widgets.account.PickerGridPanel = Ext.extend(Tine.widgets.grid.PickerGridPanel, {
    /**
     * @cfg {String} one of 'user', 'group', 'both', 'myself'
     * selectType
     */
    selectType: 'user',

    /**
     * @cfg{String} selectTypeDefault 'user' or 'group' defines which accountType is selected when  {selectType} is true
     */
    selectTypeDefault: 'user',

    /**
     * @cfg {Ext.Action}
     * selectAction
     */
    //selectAction: false,

    /**
     * @cfg {bool}
     * add 'anyone' selection if selectType == 'both'
     */
    selectAnyone: true,

    /**
     * @cfg {bool}
     * add button to add the current user
     */
    selectMyself: false,

    /**
     * @cfg {bool}
     * add role selection
     */
    selectRole: false,

    /**
     * @cfg {bool}
     * show hidden (user) contacts / (group) lists
     */
    showHidden: false,

    /**
     * get only users with defined status (enabled, disabled, expired)
     * get all -> 'enabled expired disabled'
     *
     * @type String
     * @property userStatus
     */
    userStatus: 'enabled',

    /**
     * @cfg {bool} have the record account properties an account prefix?
     */
    hasAccountPrefix: false,

    /**
     * @cfg {String} recordPrefix
     */
    recordPrefix: '',

    /**
     * grid config
     * @private
     */
    autoExpandColumn: 'name',

    /**
     * @private
     */
    initComponent: function () {
        this.recordPrefix = (this.hasAccountPrefix) ? 'account_' : '';

        this.recordClass = this.recordClass || Tine.Tinebase.Model.Account;
        this.groupRecordClass = this.groupRecordClass || Tine.Addressbook.Model.List;
        this.roleRecordClass = this.roleRecordClass || Tine.Tinebase.Model.Role;

        if (Tine.Tinebase.configManager.get('anyoneAccountDisabled')) {
            Tine.log.info('Tine.widgets.account.PickerGridPanel::initComponent() -> select anyone disabled in config');
            this.selectAnyone = false;
        }
        Tine.widgets.account.PickerGridPanel.superclass.initComponent.call(this);

        this.store.sort(this.recordPrefix + 'name');

        this.initProvenanceButton();
    },

    /**
     * @cfg {String} provenanceObjectType the type of the object of the grants (e.g. customfield, mailaccount) - shows
     *   the button "Who has access, and why" (origin of rights and grants)
     */
    provenanceObjectType: null,

    /**
     * @cfg {Function} provenanceObject returns {type, id, name?} of the object of the grants (null while it isn't
     *   saved)
     */
    provenanceObject: null,

    /**
     * @return {Object|null} the account grants of the current user on the object (containers)
     */
    getProvenanceAccountGrants: function () {
        return null;
    },

    /**
     * button "Who has access, and why" in the bottom toolbar
     */
    initProvenanceButton: function () {
        const bbar = this.getBottomToolbar();
        if (!this.provenanceObjectType || !bbar) {
            return;
        }
        this.provenanceButton = Tine.widgets.permissionProvenance.createObjectButton(
            () => this.provenanceObject ? this.provenanceObject() : null,
            this.provenanceObjectType,
            this.getProvenanceAccountGrants()
        );
        if (this.provenanceButton) {
            bbar.add('->', this.provenanceButton);
        }
    },

    /**
     * "Who has access, and why" is also there for read only grants
     */
    setReadOnly: function (readOnly) {
        Tine.widgets.account.PickerGridPanel.superclass.setReadOnly.apply(this, arguments);
        const bbar = this.getBottomToolbar();
        if (this.provenanceButton && bbar) {
            bbar.items.each((item) => {
                if (item !== this.provenanceButton && item.setVisible) {
                    item.setVisible(!readOnly);
                }
            });
            bbar.show();
        }
    },

    /**
     * init top toolbar: the picker of a subject (Tine.widgets.form.SubjectPicker), a subject chosen is a new row
     */
    initTbar: function() {
        this.subjectPicker = new Tine.widgets.form.SubjectPicker({
            types: this.getSubjectTypes(),
            defaultType: this.selectTypeDefault,
            selectMyself: this.selectType === 'myself' || this.selectMyself === true,
            clearOnSelect: true,
            showHidden: this.showHidden,
            groupRecordClass: this.groupRecordClass,
            roleRecordClass: this.roleRecordClass,
            columnWidth: 1,
            listeners: {
                scope: this,
                subjectselect: this.onSubjectSelect
            }
        });
        if (this.selectType === 'myself') {
            // only the current user (menu of the picker)
            this.subjectPicker.combos.user?.setDisabled(true);
        }

        this.descriptionField = new Ext.form.Label({
            text: '',
        });

        this.tbar = new Ext.Panel({
            layout: 'fit',
            items: [
                this.descriptionField,
                new Ext.Toolbar({
                    items: [
                        this.subjectPicker
                    ],
                    layout: 'column'
                })
            ]
        });
    },

    /**
     * the types of subjects of the picker (selectType, selectRole, selectAnyone)
     *
     * @return {String[]}
     */
    getSubjectTypes: function() {
        switch (this.selectType) {
            case 'both':
                return ['user', 'group']
                    .concat(this.selectRole ? ['role'] : [])
                    .concat(this.selectAnyone ? ['anyone'] : []);
            case 'group':
                return ['group'];
            default:
                return ['user'];
        }
    },

    /**
     * a subject was chosen in the picker: a new row (anyone and myself: onAddAnyone / onAddMyself)
     *
     * @param {Tine.widgets.form.SubjectPicker} picker
     * @param {Object} subject {type, id, name, data, isMyself}
     */
    onSubjectSelect: function(picker, subject) {
        if (subject.type === 'anyone') {
            this.onAddAnyone();
        } else if (subject.isMyself) {
            this.onAddMyself();
        } else {
            this.onAddSubject(subject);
        }
    },

    /**
     * the new row is selected - while the picker has the focus, it keeps it: the next subject can be typed right away
     * (focusRow would take it while typing, the list of the search closes)
     */
    focusAndSelect: function(store, records, index) {
        var pickerEl = this.subjectPicker?.getEl()?.dom;
        if (!pickerEl || !pickerEl.contains(document.activeElement)) {
            return Tine.widgets.account.PickerGridPanel.superclass.focusAndSelect.apply(this, arguments);
        }
        (function() {
            // NOTE: grid might be destroyed meanwhile (e.g. dialog closed)
            if (this.rendered && !this.isDestroyed && this.getView().mainBody && this.selectRowAfterAdd) {
                this.getSelectionModel().selectRow(index);
            }
        }).defer(300, this);
    },

    /**
     * a user, group or role as new row
     *
     * @param {Object} subject {type, id, name, data}
     */
    onAddSubject: function(subject) {
        var recordData = Ext.apply({}, this.recordDefaults || {});
        recordData[this.recordPrefix + 'id'] = subject.id;
        recordData[this.recordPrefix + 'type'] = subject.type;
        recordData[this.recordPrefix + 'name'] = subject.name;
        recordData[this.recordPrefix + 'data'] = subject.data;

        var record = new this.recordClass(recordData, subject.id);

        // check if already in
        if (! this.store.getById(record.id)) {
            this.store.add([record]);
        }
    },

    /**
     * add anyone to grid
     */
    onAddAnyone: function() {
        var recordData = (this.recordDefaults !== null) ? this.recordDefaults : {};
        recordData[this.recordPrefix + 'type'] = 'anyone';
        recordData[this.recordPrefix + 'name'] = i18n._('Anyone');
        recordData[this.recordPrefix + 'id'] = 0;
        var record = new this.recordClass(recordData, 0);

        // check if already in
        if (! this.store.getById(record.id)) {
            this.store.add([record]);
        }
    },

    onAddMyself: function () {
        var currentUser = Tine.Tinebase.registry.get('currentAccount'),
            record,
            recordData = (this.recordDefaults !== null) ? this.recordDefaults : {};

        // user record
        recordData[this.recordPrefix + 'id'] = currentUser.accountId;
        recordData[this.recordPrefix + 'type'] = 'user';
        recordData[this.recordPrefix + 'name'] = currentUser.accountDisplayName;
        recordData[this.recordPrefix + 'data'] = currentUser;


        record = new this.recordClass(recordData, currentUser.accountId);

        // check if already in
        if (! this.store.getById(record.id)) {
            this.store.add([record]);
        }
    },

    /**
     * @return {Ext.form.ComboBox|Tine.widgets.form.SubjectPicker} the search combo of the picker shown
     */
    getSearchCombo: function() {
        return this.subjectPicker?.combos[this.subjectPicker.searchType] || this.subjectPicker;
    },

    /**
     * @return Ext.grid.ColumnModel
     * @private
     */
    getColumnModel: function () {
        if (! this.colModel) {
            this.colModel = new Ext.grid.ColumnModel({
                defaults: {
                    sortable: true
                },
                columns: [
                    {
                        id: 'name',
                        header: i18n._('Name'),
                        width: 200,
                        dataIndex: this.recordPrefix + 'name',
                        renderer: Tine.Tinebase.common.accountRenderer
                    }
                ].concat(this.configColumns)
            });
        }

        return this.colModel;
    }
});
Ext.reg('tinerecordpickergrid', Tine.widgets.account.PickerGridPanel);
