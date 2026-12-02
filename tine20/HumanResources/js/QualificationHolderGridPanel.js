/*
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

Ext.ns('Tine.HumanResources');

/**
 * the qualifications of a person (holder: the record of the edit dialog, e.g. an employee or a contact)
 */
Tine.HumanResources.QualificationHolderGridPanel = Ext.extend(Tine.widgets.grid.GridPanel, {
    /**
     * @cfg {String} holderModel php class name of the holder
     */
    holderModel: null,

    /**
     * @cfg {Tine.widgets.dialog.EditDialog} editDialog of the holder
     */
    editDialog: null,

    frame: false,
    border: false,
    autoScroll: true,
    layout: 'border',
    storeRemoteSort: true,
    usePagingToolbar: false,
    hasQuickSearchFilterToolbarPlugin: false,
    stateIdSuffix: '-qualificationholder',
    // context of the user manual, e.g. /HumanResources/EditDialog/Employee/QualificationsGrid
    canonicalName: 'QualificationsGrid',

    initComponent() {
        this.app = Tine.Tinebase.appMgr.get('HumanResources');
        this.recordClass = Tine.HumanResources.Model.QualificationAssignment;
        this.modelConfig = this.recordClass.getModelConfiguration();
        this.recordProxy = Tine.HumanResources.qualificationassignmentBackend;
        this.title = this.app.i18n._('Qualifications');
        this.hideColumns = ['holder_model', 'holder_id'];
        this.defaultSortInfo = {field: 'valid_until', direction: 'ASC'};

        Tine.HumanResources.QualificationHolderGridPanel.superclass.initComponent.call(this);
    },

    getEditDialog() {
        if (!this.editDialog) {
            this.editDialog = this.findParentBy((c) => c instanceof Tine.widgets.dialog.EditDialog);
        }
        return this.editDialog;
    },

    getHolderId() {
        return this.getEditDialog()?.record?.id;
    },

    onStoreBeforeload(store, options) {
        Tine.HumanResources.QualificationHolderGridPanel.superclass.onStoreBeforeload.apply(this, arguments);
        options.params.filter.push({field: 'holder_model', operator: 'equals', value: this.holderModel});
        // a new holder has no qualifications yet
        options.params.filter.push({field: 'holder_id', operator: 'equals', value: this.getHolderId() || '-'});
    },

    getRecordDefaults() {
        return {
            holder_model: this.holderModel,
            holder_id: this.getEditDialog()?.record?.data
        };
    }
});

/**
 * tab of the qualifications of a contact in the contact edit dialog (feature featureQualificationsContacts)
 */
Tine.HumanResources.ContactQualificationsPanel = Ext.extend(Tine.HumanResources.QualificationHolderGridPanel, {
    holderModel: 'Addressbook_Model_Contact',

    initComponent() {
        Tine.HumanResources.ContactQualificationsPanel.superclass.initComponent.call(this);
        this.on('render', () => {
            const editDialog = this.getEditDialog();
            editDialog?.on('load', this.onHolderLoad, this);
            this.loadedHolderId = editDialog?.record?.id;
        }, this, {single: true});
    },

    onHolderLoad(editDialog, record) {
        const holderId = record?.id;
        this.setDisabled(!holderId);
        // the grid loads itself when it is rendered (lazy tab), later loads of the dialog (e.g. after apply) reload it
        if (this.rendered && holderId && holderId !== this.loadedHolderId) {
            this.getStore().reload();
        }
        this.loadedHolderId = holderId;
    }
});

Tine.Tinebase.ApplicationStarter.isInitialised().then(() => {
    const app = Tine.Tinebase.appMgr.get('HumanResources');
    if (app && app.featureEnabled('featureQualifications') && app.featureEnabled('featureQualificationsContacts')) {
        Ext.ux.ItemRegistry.registerItem('Tine.Addressbook.editDialog.mainTabPanel',
            Tine.HumanResources.ContactQualificationsPanel, 30);
    }
});

/**
 * validity of a qualification of a person: expired (red), expiring within the reminder days of the qualification
 * (orange), valid / unlimited
 */
const getValidityState = (record) => {
    const validUntil = record.get('valid_until');
    const status = record.get('status');
    if (!validUntil || ['SUPERSEDED', 'REVOKED'].indexOf(status) >= 0) return null;
    const date = validUntil instanceof Date ? validUntil : Date.parseDate(validUntil, Date.patterns.ISO8601Long);
    if (!date) return null;
    const today = new Date().clearTime();
    const reminderDays = parseInt(_.get(record.get('qualification_id'), 'reminder_days'), 10);
    if (date < today) return 'expired';
    if (date <= today.add(Date.DAY, isNaN(reminderDays) ? 60 : reminderDays)) return 'expiring';
    return 'valid';
};

Tine.widgets.grid.RendererManager.register('HumanResources', 'QualificationAssignment', 'valid_until',
    (value, metadata, record) => {
        const app = Tine.Tinebase.appMgr.get('HumanResources');
        if (!value) return app.i18n._('unlimited');
        const state = getValidityState(record);
        const text = Tine.Tinebase.common.dateRenderer(value);
        const color = {expired: '#d32f2f', expiring: '#f57c00'}[state];
        const qtip = {expired: app.i18n._('expired'), expiring: app.i18n._('expires soon')}[state];
        return color ? `<span style="color: ${color}; font-weight: bold;" ext:qtip="${Ext.util.Format.htmlEncode(qtip)}">${text}</span>` : text;
    });

export { getValidityState };
