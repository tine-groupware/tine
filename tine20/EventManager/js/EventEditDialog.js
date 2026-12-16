/*
 * tine Groupware
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Stefanie Stamer <s.stamer@metaways.de> Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2021-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */
import './filePanel';
import EvaluationDimensionForm from "../../Tinebase/js/widgets/form/EvaluationDimensionForm";
import ContactFieldsFieldset from "../../Tinebase/js/widgets/form/ContactFieldsFieldset";
import formatAddress from "util/postalAddressFormater";
import MarkdownEditorPlugin from 'widgets/form/markdownEditor/MarkdownEditorPlugin';

Ext.namespace('Tine.EventManager');

// the contact fields of the public registration come from the server (EventManager_Model_ContactFields)
const getContactFieldsConfig = (app) => {
    const contactFields = app.getRegistry().get('contactFields') || {};
    return {
        allowedFields: contactFields.fields || [],
        defaultCheckedFields: contactFields.defaultFields || [],
        defaultRequiredFields: contactFields.requiredFields || [],
    };
};

Tine.EventManager.EventEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {
    appName: 'EventManager',
    modelName: 'Event',
    windowHeight: 930,
    windowWidth: 1050,

    windowNamePrefix: 'EventEditWindow_',
    showContainerSelector: true,

    initComponent: function () {
        this.app = Tine.Tinebase.appMgr.get('EventManager');
        // the evaluation of the answers of the registrations (tab "Evaluation", the panel of the app Forms)
        this.evaluationPanel = Ext.ComponentMgr.isRegistered('forms.evaluationpanel') ? Ext.ComponentMgr.create({
            xtype: 'forms.evaluationpanel',
            loadEvaluation: (eventId) => Tine.EventManager.getEventEvaluation(eventId)
        }) : null;
        this.supr().initComponent.apply(this, arguments);

        this.rrulePanel = new Tine.Calendar.RrulePanel({
            eventEditDialog : this
        });
    },

    /**
     * "Copy event": the generic copy omits the form - the copied questions come from the server (new ids, rules point
     * to the copied questions, no booked places), like "create event from template"
     */
    doCopyRecord: function () {
        const sourceId = this.record.id;
        this.supr().doCopyRecord.apply(this, arguments);
        this.on('load', (dialog, record, ticketFn) => {
            const ticket = ticketFn();
            Tine.EventManager.copyEvent(sourceId, false)
                .then((copy) => record.set('form', copy.form || null))
                .catch(() => {
                    Ext.MessageBox.alert(
                        this.app.i18n._('Failed'),
                        this.app.i18n._('The questions of the form could not be copied.')
                    );
                })
                .finally(ticket);
        }, this, { single: true });
    },

    initButtons: function () {
        this.supr().initButtons.apply(this, arguments);

        // Move localized lang picker to the end so everything else stays left-aligned.
        if (this.localizedLangPicker) {
            this.tbar.on('beforerender', (tb) => {
                const toMove = tb.items.filterBy(item =>
                    item instanceof Ext.Toolbar.Fill || item === this.localizedLangPicker
                ).getRange();
                toMove.forEach(item => tb.remove(item, false));
                tb.add(toMove);
            }, this, { single: true });
        }
    },

    onAfterRecordLoad: function () {
        this.supr().onAfterRecordLoad.apply(this, arguments);
        // the form as stored on the server (also after "Apply"), not yet for a new event or a copy - the answers of the
        // registrations belong to it (RegistrationEditDialog.initResponsePanel()). A copy: the editor and the record
        // change, this one stays as loaded
        this.storedForm = this.isNewRecord() ? null : _.cloneDeep(this.record.get('form') || null);

        const hasContainer = this.record.id && Ext.isObject(this.record.get('container_id')) && this.record.get('container_id').id;

        if (!hasContainer) {
            const container = Tine.EventManager.registry.get('eventSharedContainerName');
            const field = this.form.findField('container_id');
            if (field && container) {
                field.setValue(container);
            }
        }

        if (this.templateAlert) {
            this.templateAlert.setVisible(!this.isNewRecord() && !!this.record.get('is_template'));
        }
        this.toggleUnlimitedPlacesFields();

        // the evaluation of the stored registrations (a new event has none), loaded when it is shown
        if (this.evaluationPanel) {
            this.evaluationPanel.setFormId(this.record.id && !this.record.phantom ? this.record.id : null);
            if (this.evaluationPanel.isVisible()) {
                this.evaluationPanel.load();
            }
        }
    },

    checkStates: function () {
        this.supr().checkStates.apply(this, arguments);
        if (this.templateAlert) {
            this.templateAlert.setVisible(!this.isNewRecord() && !!this.record.get('is_template'));
        }
        this.toggleTemplateLockedFields();
        this.toggleUnlimitedPlacesFields();
    },

    /**
     * marks the end field invalid if the event ends before it starts
     *
     * @return {Boolean}
     */
    validateEnd: function () {
        const startField = this.form.findField('start');
        const endField = this.form.findField('end');
        if (!startField || !endField) {
            return true;
        }
        const start = startField.getValue();
        const end = endField.getValue();

        if (Ext.isDate(start) && Ext.isDate(end) && end.getTime() < start.getTime()) {
            endField.markInvalid(this.app.i18n._('The event should end after the start date'));
            return false;
        }
        endField.clearInvalid();
        return true;
    },

    isValid: function () {
        const isValid = this.supr().isValid.apply(this, arguments);
        // NOTE: the form validation clears the mark of the end field -> validate it afterwards
        if (!this.validateEnd()) {
            isValid.catch(() => {});
            return Promise.reject(this.getValidationErrorMessage());
        }
        return isValid;
    },

    toggleTemplateLockedFields: function () {
        const isTemplate = !!this.form.findField('is_template')?.getValue();
        const templateLockedFields = ['start', 'end', 'status', 'fee', 'registration_possible_until'];

        templateLockedFields.forEach(name => {
            const field = this.form.findField(name);
            if (field) {
                field.setDisabled(isTemplate);
            }
        });
    },

    onCreateEventFromTemplate: async function () {
        const me = this;
        const mask = new Ext.LoadMask(this.getEl(), {
            msg: this.app.i18n._('Creating new event from template...')
        });
        mask.show();

        try {
            // persist = false
            const recordData = await Tine.EventManager.copyEvent(this.record.id, false);

            recordData.is_template = false;
            recordData.registrations = [];
            recordData.booked_places = 0;
            recordData.available_places = recordData.total_places;
            recordData.name[0]['text'] = recordData.name[0]['text'].replace(recordData.name[0]['text'], recordData.name[0]['text'] + me.app.i18n._(' (Copy)'));

            const newRecord = new Tine.EventManager.Model.Event(
                recordData,
                Tine.Tinebase.data.Record.generateUID()
            );
            newRecord.phantom = true;

            Tine.EventManager.EventEditDialog.openWindow({
                record: newRecord
            });
        } catch (e) {
            Ext.MessageBox.alert(
                this.app.i18n._('Failed'),
                this.app.i18n._('Could not create event from template.')
            );
        } finally {
            mask.hide();
        }
    },

    getFormItems: function () {
        const me = this;
        const fieldManager = _.bind(
            Tine.widgets.form.FieldManager.get,
            Tine.widgets.form.FieldManager,
            this.appName,
            this.modelName,
            _,
            Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG
        );

        return {
            xtype: 'tabpanel',
            border: false,
            plain: true,
            activeTab: 0,
            plugins: [{
                ptype : 'ux.tabpanelkeyplugin'
            }, {
                ptype: 'ux.itemregistry',
                key:   [this.app.appName, this.recordClass.getMeta('modelName'), 'EditDialog-TabPanel'].join('-')
            }],
            items: [{
                title: this.app.i18n._('Event'),
                autoScroll: true,
                border: false,
                frame: true,
                layout: 'border',
                layoutConfig: {
                    enableResponsive: true,
                },
                items: [{
                    region: 'center',
                    layout: 'vbox',
                    border: false,
                    items: [{
                        xtype: 'fieldset',
                        flex: 6,
                        autoScroll: true,
                        title: this.app.i18n._('Event Information'),
                        items: [{
                            xtype: 'panel',
                            layout: 'hbox',
                            align: 'stretch',
                            // grows with the form (e.g. a long description), the fieldset scrolls
                            autoHeight: true,
                            items: [{
                                flex: 1,
                                xtype: 'columnform',
                                autoHeight: true,
                                items: [
                                    [(() => {
                                        return [{
                                            xtype: 'v-alert',
                                            variant: 'info',
                                            columnWidth: 1,
                                            hidden: true,
                                            label: '<a href="#">' + me.app.i18n._('This event is a template. Click here to create a new event based on it.') + '</a>',
                                            listeners: {
                                                scope: me,
                                                render: function (cmp) {
                                                    me.templateAlert = cmp;
                                                    cmp.getEl().on('click', function (e) {
                                                        e.stopEvent();
                                                        if (!e.getTarget('a')) {
                                                            return;
                                                        }
                                                        me.onCreateEventFromTemplate();
                                                    });
                                                }
                                            }
                                        }]
                                    })()],
                                    [
                                        fieldManager('is_template'),
                                    ],
                                    [
                                        fieldManager('name'),
                                        fieldManager('subheading'),
                                        fieldManager('event_employee'),
                                    ],
                                    [
                                        fieldManager('start'),
                                        fieldManager('end', {
                                            // NOTE: only mark the field - the time of the end might not be entered yet
                                            checkState: function () {
                                                me.validateEnd();
                                            }
                                        }),
                                    ],
                                    [
                                        fieldManager('type'),
                                        fieldManager('status'),
                                    ],
                                    [
                                        fieldManager('location_record', {
                                            listeners: {
                                                scope: me,
                                                select: async function (combo, rec) {
                                                    const aStruct = await formatAddress(rec.getPreferredAddressObject());
                                                    this.form.findField('location').setValue(aStruct.join('\n'));
                                                }
                                            }
                                        }),
                                        fieldManager('location', {
                                            xtype: 'textarea',
                                            grow: true,
                                            growMin: 18,
                                            growAppend: '',
                                        }),
                                    ],
                                    [
                                        fieldManager('unlimited_places', {
                                            listeners: {
                                                scope: me,
                                                check: () => me.toggleUnlimitedPlacesFields()
                                            }
                                        }),
                                        fieldManager('total_places', {
                                            checkState: function () {
                                                const total = me.form.findField('total_places').getValue() || 0;
                                                const booked = me.form.findField('booked_places').getValue() || 0;
                                                me.form.findField('available_places').setValue(total - booked);
                                            }
                                        }),
                                        fieldManager('booked_places'),
                                        fieldManager('available_places'),
                                    ],
                                    [
                                        fieldManager('fee'),
                                        fieldManager('registration_possible_until'),
                                        fieldManager('register_others'),
                                    ],
                                    [ new EvaluationDimensionForm({
                                        maxItemsPerRow: 2,
                                        recordClass: this.recordClass
                                    })],
                                    [
                                        fieldManager('description', {
                                            plugins: [new MarkdownEditorPlugin({model: this.recordClass, fieldName: 'description'})]
                                        })
                                    ],
                                ]
                            }]
                        }]
                    }]
                },
                    {
                        // EventManager and tags
                        region: 'east',
                        layout: 'ux.multiaccordion',
                        animate: true,
                        width: 210,
                        split: true,
                        collapsible: true,
                        collapseMode: 'mini',
                        header: false,
                        margins: '0 5 0 5',
                        border: true,
                        items: [
                            new Tine.widgets.tags.TagPanel({
                                app: 'EventManager',
                                border: false,
                            })
                        ]
                }]
            }, {
                title: this.app.i18n._('Form'),
                border: false,
                frame: true,
                layout: 'fit',
                items: [Ext.ComponentMgr.isRegistered('forms.formeditpanel') ? {
                    // the questions of the registration (app Forms)
                    xtype: 'forms.formeditpanel',
                    name: 'form'
                } : {
                    xtype: 'box',
                    html: Ext.util.Format.htmlEncode(
                        this.app.i18n._('The form can only be edited with the app Forms. Please ask your administrator for the right to use it.')
                    )
                }]
            }, {
                title: this.app.i18n._('Registrations'),
                autoScroll: true,
                border: false,
                frame: true,
                layout: 'form',
                items: [{
                    xtype: 'fieldset',
                    flex: 1,
                    title: this.app.i18n._('Registrations'),
                    layout: 'border',
                    height: 600,
                    items: [{
                        region: 'north',
                        xtype: 'columnform',
                        labelAlign: 'top',
                        border: false,
                        height: 45,
                        formDefaults: {
                            anchor: '100%',
                            labelSeparator: '',
                            columnWidth: 1
                        },
                        items: [[
                            this.participantSearchCombo = Tine.widgets.form.RecordPickerManager.get('Addressbook', 'Contact', {
                                mode: 'local',
                                useEditPlugin: false,
                                fieldLabel: this.app.i18n._('Search Participant'),
                                emptyText: this.app.i18n._('Search participant ...'),
                                anchor: '100%',
                                columnWidth: 1,
                                listeners: {
                                    scope: this,
                                    render: function (combo) {
                                        combo.store.filter = function (field, value) {
                                            value = Ext.isEmpty(value) ? '' : String(value).toLowerCase();

                                            this.clearFilter(true);
                                            if (value) {
                                                this.filterBy(function (record) {
                                                    const given  = (record.get('n_given')  || '').toLowerCase();
                                                    const family = (record.get('n_family') || '').toLowerCase();
                                                    const fileas = (record.get('n_fileas') || '').toLowerCase();
                                                    return given.indexOf(value) !== -1
                                                        || family.indexOf(value) !== -1
                                                        || fileas.indexOf(value) !== -1;
                                                });
                                            }
                                        };

                                        const originalDoQuery = combo.doQuery;
                                        combo.doQuery = function (q, forceAll) {
                                            if (Ext.isEmpty(q)) {
                                                forceAll = true;
                                            }
                                            originalDoQuery.call(this, q, forceAll);
                                        };
                                    },
                                    select: function (combo, record) {
                                        const grid = this.form.findField('registrations');
                                        const idx = grid.store.findBy(function (r) {
                                            return _.get(r.get('participant'), 'id') === record.get('id');
                                        });
                                        if (idx !== -1) {
                                            grid.getSelectionModel().selectRow(idx);
                                            grid.getView().focusRow(idx);
                                        }
                                    }
                                }
                            }),
                        ]]
                    }, {
                        region: 'center',
                        xtype: 'panel',
                        layout: 'fit',
                        border: false,
                        items: [
                            fieldManager('registrations', {
                                defaultData: function () {
                                    return {
                                        status: me.hasFreePlace() ? "1" : "2"
                                    };
                                },
                                listeners: {
                                    render: function (grid) {
                                        me.blockConfirmedStatus = false;
                                        grid.on('beforeedit', function (e) {
                                            const editor = e.grid.getColumnModel().getCellEditor(e.column, e.row);
                                            const statusField = editor?.field;
                                            if (!statusField) {
                                                return;
                                            }
                                            me.blockConfirmedStatus = !me.hasFreePlace(e.record.get('id') || e.record.id);

                                            if (statusField._waitingListHooked) {
                                                return;
                                            }
                                            statusField._waitingListHooked = true;

                                            statusField.on('expand', function (combo) {
                                                setTimeout(function () {
                                                    const list = combo.list ? document.getElementById(combo.list.id) : null;
                                                    if (!list) return;
                                                    const items = Ext.query('.x-combo-list-item', list);
                                                    combo.getStore().each(function (record, index) {
                                                        if (record.get('id') !== '1' || !items[index]) return;
                                                        ['color', 'background-color', 'opacity'].forEach(p => items[index].style.removeProperty(p));
                                                        if (me.blockConfirmedStatus) {
                                                            items[index].style.setProperty('color', '#999', 'important');
                                                            items[index].style.setProperty('background-color', '#f0f0f0', 'important');
                                                            items[index].style.setProperty('opacity', '0.6', 'important');
                                                        }
                                                    });
                                                }, 10);
                                            });

                                            statusField.on('beforeselect', function (combo, record) {
                                                // prevent selection of value confirmed
                                                return !(me.blockConfirmedStatus && record.get(combo.valueField) === "1");
                                            });
                                        });

                                        grid.store.on('add', function (store, records) {
                                            Ext.each(records, record => {
                                                if (String(record.get('status')) === '1'
                                                    && !me.hasFreePlace(record.get('id') || record.id)) {
                                                    record.set('status', '2');
                                                    record.set('reason_waiting_list', '1');
                                                }
                                            });
                                        });

                                        const originalSort = grid.store.sort;
                                        grid.store.sort = function (fieldName, dir) {
                                            if (fieldName !== 'participant') {
                                                return originalSort.call(this, fieldName, dir);
                                            }

                                            dir = dir || (
                                                this.sortInfo && this.sortInfo.field === fieldName && this.sortInfo.direction === 'ASC'
                                                    ? 'DESC' : 'ASC'
                                            );
                                            this.sortInfo = { field: fieldName, direction: dir };

                                            const getKey = (record) => {
                                                const participant = record.get ? record.get('participant') : record.data?.participant;
                                                return (_.get(participant, 'n_fileas') || _.get(participant, 'n_family') || '').toLowerCase();
                                            };

                                            this.data.sort(dir, function (a, b) {
                                                const ak = getKey(a);
                                                const bk = getKey(b);
                                                return ak > bk ? 1 : (ak < bk ? -1 : 0);
                                            });

                                            this.fireEvent('datachanged', this);
                                        };

                                        const syncParticipantStore = () => {
                                            const participants = grid.store.getRange()
                                                .map(r => r.get('participant'))
                                                .filter(Boolean);
                                            me.participantSearchCombo.store.loadData(participants);
                                        };

                                        grid.store.on('add', syncParticipantStore);
                                        grid.store.on('remove', syncParticipantStore);
                                        grid.store.on('update', syncParticipantStore);
                                        grid.store.on('load', syncParticipantStore);

                                        syncParticipantStore();

                                    }
                                }
                            }),
                        ]
                    }]
                }
                ]
            }, {
                title: this.app.i18n._('Evaluation'),
                border: false,
                frame: true,
                layout: 'fit',
                items: [this.evaluationPanel || {
                    xtype: 'box',
                    html: Ext.util.Format.htmlEncode(
                        this.app.i18n._('The evaluation can only be shown with the app Forms. Please ask your administrator for the right to use it.')
                    )
                }],
                listeners: {
                    // the answers of the registrations as stored now
                    activate: () => this.evaluationPanel?.load()
                }
            }, {
                title: this.app.i18n._('Multi-appointment'),
                autoScroll: true,
                border: false,
                frame: true,
                layout: 'form',
                items: [{
                    xtype: 'fieldset',
                    flex: 1,
                    title: this.app.i18n._('Appointments'),
                    layout: 'fit',
                    items: [
                        fieldManager('appointments', {
                            checkState: function () {
                                const field = me.form.findField('appointments');
                                const sessions = field.getValue() || [];

                                const getDateStr = (sessionDate) => {
                                    if (!sessionDate) return null;
                                    return (sessionDate instanceof Date)
                                        ? `${sessionDate.getFullYear()}-${String(sessionDate.getMonth() + 1).padStart(2, '0')}-${String(sessionDate.getDate()).padStart(2, '0')}`
                                        : sessionDate.substring(0, 10);
                                };

                                const getTimeStr = (time) => {
                                    if (!time || time === '') return null;
                                    if (time instanceof Date) return time.toTimeString().substring(0, 8);
                                    return time.length > 8 ? time.substring(11, 19) : time;
                                };

                                const sorted = [...sessions].sort((session1, session2) => {
                                    const date1 = getDateStr(session1['session_date']);
                                    const date2 = getDateStr(session2['session_date']);

                                    if (date1 === null && date2 === null) return 0;
                                    if (date1 === null) return 1;
                                    if (date2 === null) return -1;
                                    if (date1 !== date2) return date1 < date2 ? -1 : 1;

                                    const time1 = getTimeStr(session1['start_time']);
                                    const time2 = getTimeStr(session2['start_time']);
                                    if (time1 === null && time2 === null) return 0;
                                    if (time1 === null) return 1;
                                    if (time2 === null) return -1;
                                    return time1 < time2 ? -1 : (time1 > time2 ? 1 : 0);
                                });

                                let changed = false;
                                sorted.forEach((session, index) => {
                                    if (session !== sessions[index]) {
                                        changed = true;
                                    }
                                    if (Number(session['session_number']) !== index + 1) {
                                        session['session_number'] = index + 1;
                                        changed = true;
                                    }
                                });

                                if (!changed) {
                                    return;
                                }

                                const sm = field.getSelectionModel?.();
                                const selected = sm?.getSelected?.();
                                const selectedId = selected?.get?.('id') ?? selected?.id;

                                field.setValue(sorted);

                                if (sm && selectedId) {
                                    const idx = field.store.findBy(r => (r.get('id') ?? r.id) === selectedId);
                                    if (idx !== -1) {
                                        sm.selectRow(idx);
                                    }
                                }
                            }
                    })]
                }
                ]
            }, {
                title: this.app.i18n._('Registration Participant Fields'),
                autoScroll: true,
                border: false,
                frame: true,
                layout: 'form',
                items: [
                    new ContactFieldsFieldset({
                        title: this.app.i18n._('Participant Contact Fields'),
                        name: 'participant_contact_fields',
                        ...getContactFieldsConfig(this.app),
                    })
                ]
            }, {
                title: this.app.i18n._('Registration Registrant Fields'),
                autoScroll: true,
                border: false,
                frame: true,
                layout: 'form',
                items: [
                    new ContactFieldsFieldset({
                        title: this.app.i18n._('Registrant Fields'),
                        name: 'registrant_contact_fields',
                        ...getContactFieldsConfig(this.app),
                    })
                ]
            }, new Tine.widgets.activities.ActivitiesTabPanel({
                app: this.appName,
                record_id: this.record.id,
                record_model: this.appName + '_Model_' + this.recordClass.getMeta('modelName')
            })]
        };
    },

    isUnlimitedPlaces: function () {
        return !!this.form.findField('unlimited_places')?.getValue();
    },

    toggleUnlimitedPlacesFields: function () {
        const unlimited = this.isUnlimitedPlaces();
        ['total_places', 'available_places'].forEach(name => {
            const field = this.form.findField(name);
            if (!field) return;
            field.setVisible(!unlimited);
            const wrap = field.ownerCt;
            if (wrap && wrap.items?.getCount() === 1) {
                wrap.setVisible(!unlimited);
            }
        });
        this.doLayout();
    },

    getConfirmedCount: function (excludeId) {
        const store = this.form.findField('registrations').store;
        return store.getRange().filter(r => {
            const status = String(r.get('status'));
            // waiting list, cancelled and awaiting parent consent (4) don't take a place
            return (r.get('id') || r.id) !== excludeId && !['2', '3', '4'].includes(status);
        }).length;
    },

    hasFreePlace: function (excludeId) {
        if (this.isUnlimitedPlaces()) {
            return true;
        }
        const total = Number(this.form.findField('total_places').getValue()) || 0;
        return this.getConfirmedCount(excludeId) < total;
    },
});
