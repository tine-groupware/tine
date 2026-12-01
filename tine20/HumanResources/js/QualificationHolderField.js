/*
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * the models a qualification can be assigned to (contacts only with the feature)
 *
 * @return {String[]}
 */
const getHolderModels = () => {
    const app = Tine.Tinebase.appMgr.get('HumanResources');
    return _.get(Tine.HumanResources.Model.QualificationAssignment.getModelConfiguration(),
        'fields.holder_model.config.availableModels', [])
        .filter((model) => model !== 'Addressbook_Model_Contact' || app.featureEnabled('featureQualificationsContacts'));
};

/**
 * picker for the holder of a qualification (dynamic record): a record picker for each holder model, the one of the
 * current holder_model of the record is shown
 */
const QualificationHolderField = Ext.extend(Ext.Container, {
    layout: 'anchor',
    isFormField: true,
    allowBlank: false,

    initComponent() {
        this.fieldLabel = Tine.Tinebase.appMgr.get('HumanResources').i18n._('Holder');
        this.pickers = {};
        this.items = getHolderModels().map((model) => {
            const recordClass = Tine.Tinebase.data.RecordMgr.get(model);
            this.pickers[model] = Tine.widgets.form.RecordPickerManager.get(
                recordClass.getMeta('appName'),
                recordClass.getMeta('modelName'),
                {
                    allowBlank: this.allowBlank,
                    anchor: '100%',
                    hideLabel: true,
                    hidden: true,
                    listeners: {
                        scope: this,
                        select: () => this.fireEvent('select', this)
                    }
                }
            );
            return this.pickers[model];
        });
        this.holderModel = this.holderModel || getHolderModels()[0];
        this.pickers[this.holderModel]?.show();

        QualificationHolderField.superclass.initComponent.call(this);
    },

    getEditDialogRecord() {
        return this.findParentBy((c) => c instanceof Tine.widgets.dialog.EditDialog)?.record;
    },

    getActivePicker() {
        return this.pickers[this.holderModel];
    },

    setHolderModel(model) {
        if (!this.pickers[model] || model === this.holderModel) return;
        const previous = this.getActivePicker();
        previous?.hide();
        previous?.clearValue();
        this.holderModel = model;
        this.getActivePicker().show();
        this.doLayout();
    },

    checkState(editDialog, record) {
        this.setHolderModel(record.get('holder_model'));
    },

    getName() {
        return this.name;
    },

    getValue() {
        return this.getActivePicker()?.getValue() || null;
    },

    setValue(value) {
        const model = this.getEditDialogRecord()?.get('holder_model');
        if (model) {
            this.setHolderModel(model);
        }
        this.getActivePicker()?.setValue(value);
        return this;
    },

    getRawValue() {
        return this.getActivePicker()?.getRawValue();
    },

    isDirty() {
        return !!this.getActivePicker()?.isDirty();
    },

    reset() {
        _.each(this.pickers, (picker) => picker.reset());
    },

    isValid(preventMark) {
        return this.getActivePicker() ? this.getActivePicker().isValid(preventMark) : this.allowBlank;
    },

    validate() {
        return this.getActivePicker() ? this.getActivePicker().validate() : this.allowBlank;
    },

    markInvalid(msg) {
        this.getActivePicker()?.markInvalid(msg);
    },

    clearInvalid() {
        _.each(this.pickers, (picker) => picker.clearInvalid());
    },

    setReadOnly(readOnly) {
        _.each(this.pickers, (picker) => picker.setReadOnly(readOnly));
    }
});
Ext.reg('humanresources-qualificationholderfield', QualificationHolderField);

Tine.widgets.form.FieldManager.register('HumanResources', 'QualificationAssignment', 'holder_id', {
    xtype: 'humanresources-qualificationholderfield'
}, Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG);

Tine.widgets.form.FieldManager.register('HumanResources', 'QualificationAssignment', 'holder_model', {
    xtype: 'tw-modelpicker',
    includeAppName: false,
    initComponent() {
        this.availableModels = getHolderModels();
        this.fieldLabel = Tine.Tinebase.appMgr.get('HumanResources').i18n._('Holder type');
        this.hidden = this.availableModels.length < 2;
        Tine.Tinebase.widgets.form.ModelPicker.prototype.initComponent.call(this);
    }
}, Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG);

export { getHolderModels, QualificationHolderField };
