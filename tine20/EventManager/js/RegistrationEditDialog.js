/*
 * Tine 2.0
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

Ext.namespace('Tine.EventManager');

Tine.EventManager.RegistrationEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {

    initComponent: function () {
        Tine.EventManager.RegistrationEditDialog.superclass.initComponent.call(this);
        this.on('beforerender', this.onBeforeRender, this);
        this.on('afterrender', this.onAfterRender, this);
    },

    onBeforeRender: function () {
        if (this.record.data.registration_date === '') {
            this.record.set('registration_date', new Date());
        }
        this.showReasonWaitingList();
    },

    onAfterRender: function () {
        (function () {
            const registrantField = this.form.findField('registrant');
            const hasRegistrantField = this.form.findField('has_registrant');
            this.setParticipantListener();

            if (hasRegistrantField.getValue()) {
                registrantField.show();
            } else {
                registrantField.hide();
            }
            const purgeDateField = this.form.findField('purge_date');
            if (purgeDateField) {
                purgeDateField.hide();
                this.doLayout();
            }
        }).defer(100, this);

        this.initResponsePanel();
        this.setStatusListener();
        this.waitingListListener();
        this.hasRegistrantListener();
        let registerOthers = this.form.openerCt.parentEditDialog.record.data.register_others;
        if (registerOthers === '2') {
            const hasRegistrantField = this.form.findField('has_registrant');
            hasRegistrantField.hide();
        }
    },

    /**
     * the answers belong to the stored form of the event (as the event dialog loaded or saved it): the server saves the
     * registrations of an event before its form and checks their answers against the stored form - answers to
     * questions or choices added in the event dialog would be lost. They can be answered once the event is saved.
     */
    initResponsePanel: function () {
        const responsePanel = this.findByType('forms.responsepanel')[0];
        if (!responsePanel) {
            return;
        }
        const eventDialog = this.form.openerCt?.parentEditDialog;
        const storedForm = eventDialog?.storedForm || null;
        responsePanel.setForm(storedForm);

        // questions / choices of the form in the event dialog that aren't stored yet (new ones have no stored id)
        const formField = eventDialog?.form?.findField('form');
        const idsOf = (form) => _.flatMap(_.get(form, 'items') || [], (item) => [
            item.id,
            ..._.map(item.choices || [], 'id')
        ]);
        const storedIds = idsOf(storedForm);
        const unsavedIds = _.filter(idsOf(formField ? formField.getValue() : null), (id) => !id || !storedIds.includes(id));
        const hint = this.findBy((cmp) => cmp.unsavedQuestionsHint)[0];
        if (hint) {
            hint.setVisible(unsavedIds.length > 0);
        }
    },

    setParticipantListener: function () {
        this.form.findField('participant').on('select', function (combo, record, index) {
            const registrantField = this.form.findField('registrant');
            if (registrantField.getValue() === '') {
                this.form.findField('registrant').setValue(combo.getValue());
            }
        }, this);
    },

    setStatusListener: function () {
        return this.form.findField('status').on('change', function (combo) {
            this.showReasonWaitingList();
        },this);
    },

    showReasonWaitingList: function () {
        const registration_deadline = this.form.openerCt.parentEditDialog.record.data.registration_possible_until;
        const statusField = this.form.findField('status');
        const reasonField = this.form.findField('reason_waiting_list');
        if (statusField.getValue() === "2") {
            const deadlineTime = new Date(registration_deadline).getTime();
            const currentTime = Date.now();
            if (currentTime > deadlineTime) {
                reasonField.setValue("2");
            } else {
                reasonField.setValue("1");
            }
            reasonField.show();

            if (reasonField.wrap) {
                reasonField.wrap.setWidth('auto');
                reasonField.wrap.setDisplayed(true);
            }
        } else {
            reasonField.setValue("3");
            reasonField.hide();
        }
    },

    isUnlimited: function () {
        const parent = this.form.openerCt.parentEditDialog;
        const field = parent.form?.findField('unlimited_places');
        return field ? !!field.getValue() : !!parent.record.data.unlimited_places;
    },

    waitingListListener: function () {
        const parent = this.form.openerCt.parentEditDialog;
        const statusField = this.form.findField('status');
        const isBlocked = () => !parent.hasFreePlace(this.record.id);

        if (isBlocked() && statusField.getValue() === '1') {
            statusField.setValue('2');
            this.showReasonWaitingList();
        }

        statusField.on('expand', function (combo) {
            setTimeout(function () {
                const list = combo.list ? document.getElementById(combo.list.id) : null;
                if (!list) return;
                const items = Ext.query('.x-combo-list-item', list);
                combo.getStore().each(function (record, index) {
                    if (record.get('id') !== '1' || !items[index]) return;
                    ['color', 'background-color', 'opacity'].forEach(p => items[index].style.removeProperty(p));
                    if (isBlocked()) {
                        items[index].style.setProperty('color', '#999', 'important');
                        items[index].style.setProperty('background-color', '#f0f0f0', 'important');
                        items[index].style.setProperty('opacity', '0.6', 'important');
                    }
                });
            }, 10);
        }, this);

        statusField.on('beforeselect', function (combo, record) {
            return !(isBlocked() && record.get(combo.valueField) === "1");
        }, this);

        statusField.on('select', function () {
            const reasonField = this.form.findField('reason_waiting_list');
            if (statusField.getValue() !== "2") {
                reasonField.setValue("3");
                reasonField.hide();
                this.doLayout();
            } else {
                this.showReasonWaitingList();
            }
        }, this);
    },

    hasRegistrantListener : function () {
        const hasRegistrantField = this.form.findField('has_registrant');
        const registrantField = this.form.findField('registrant');
        const participantField = this.form.findField('participant');

        hasRegistrantField.on('change', function (checkbox, checked) {
            if (checked) {
                if (!participantField.getValue()) {
                    Ext.MessageBox.show({
                        buttons: Ext.Msg.OK,
                        icon: Ext.MessageBox.WARNING,
                        title: this.app.i18n._('Missing Participant'),
                        msg: this.app.i18n._('Please select a participant first')
                    });
                    checkbox.setValue(false);
                    return;
                }
                registrantField.show();
                if (registrantField.wrap) {
                    registrantField.wrap.setWidth('auto');
                    registrantField.wrap.setDisplayed(true);
                }

                const value = participantField.getValue();
                registrantField.setValue(value);

                if (registrantField.el && registrantField.el.dom) {
                    registrantField.el.dom.style.height = 'auto';
                    registrantField.el.dom.style.minHeight = '18px';
                }
            } else {
                registrantField.setValue(participantField.getValue());
                registrantField.hide();
            }

            this.doLayout();
        },this);
    },
});

// the answers to the form of the event (app Forms)
Ext.ux.ItemRegistry.registerItem('EventManager-Registration-EditDialog-TabPanel', Ext.extend(Ext.Panel, {
    border: false,
    frame: true,
    layout: 'fit',

    initComponent: function () {
        this.app = Tine.Tinebase.appMgr.get('EventManager');
        this.title = this.app.i18n._('Answers');
        if (Ext.ComponentMgr.isRegistered('forms.responsepanel')) {
            // the hint above the answers, the tab scrolls
            this.layout = 'auto';
            this.autoScroll = true;
        }
        this.items = Ext.ComponentMgr.isRegistered('forms.responsepanel') ? [{
            // shown by the dialog (initResponsePanel())
            xtype: 'v-alert',
            variant: 'info',
            hidden: true,
            unsavedQuestionsHint: true,
            style: 'margin-bottom: 10px;',
            label: Ext.util.Format.htmlEncode(
                this.app.i18n._('The questions added to the form of the event can be answered once the event is saved.')
            )
        }, {
            xtype: 'forms.responsepanel',
            name: 'form_response',
            autoHeight: true,
            // the file types EventManager accepts (EventManager_Controller::checkFileType())
            allowedFileTypes: Tine.Tinebase.configManager.get('allowedFileType', 'EventManager') || []
        }] : [{
            xtype: 'box',
            html: Ext.util.Format.htmlEncode(
                this.app.i18n._('The answers can only be shown with the app Forms. Please ask your administrator for the right to use it.')
            )
        }];
        this.supr().initComponent.call(this);
    }
}), 5);
