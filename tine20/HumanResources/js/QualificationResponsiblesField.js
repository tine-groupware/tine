/*
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * users and groups responsible for a qualification (reminders of expiring qualifications)
 */
Tine.widgets.form.FieldManager.register('HumanResources', 'Qualification', 'responsibles', {
    xtype: 'tinerecordpickergrid',
    selectType: 'both',
    selectAnyone: false,
    hasAccountPrefix: true,
    isFormField: true,
    height: 150,
    initComponent() {
        this.recordClass = Tine.HumanResources.Model.QualificationResponsible;
        this.fieldLabel = Tine.Tinebase.appMgr.get('HumanResources').i18n._('Responsibles');
        Tine.widgets.account.PickerGridPanel.prototype.initComponent.call(this);
    }
}, Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG);
