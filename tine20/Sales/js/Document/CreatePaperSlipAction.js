/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2022-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 */

// @see https://github.com/ericmorand/twing/issues/332
// #if process.env.NODE_ENV !== 'unittest'
import getTwingEnv, { TEMPLATE_CONTEXT_MARKDOWN } from "twingEnv";
import { parsePurified } from "util/markdown";
import { hasBreaks } from "util/markdownBreaks";
import AbstractAction from "./AbstractAction";
// #endif

/**
 * create paper slip of given document
 * @param config
 *  maskEl
 *  record
 *  recordClass
 *  editDialog
 *
 * @returns {Promise<void>}
 */
const createAttachedDocument = async (config) => {
    const app = Tine.Tinebase.appMgr.get('Sales')
    const win = config.win || window
    const recordClass = config.recordClass || config.record.constructor
    const recordName = recordClass.getRecordName()
    const typeName = config.type === 'paperslip' ? app.formatMessage('Paper Slip') : app.formatMessage('eDocument')
    const api = config.type === 'paperslip' ? Tine.Sales.createPaperSlip : Tine.Sales.createEDocument
    let record
    let attachedDocument
    let mask
    if (config.maskEl) {
        const maskMsg = app.formatMessage('Creating { recordName } { typeName }', {recordName, typeName})
        mask = new win.Ext.LoadMask(config.maskEl, {msg: maskMsg})
        mask.show()
    }

    try {
        record = !config.editDialog ? config.record :
            ( (await config.editDialog.isModified()) || config.force ? Tine.Tinebase.data.Record.setFromJson(await config.editDialog.applyChanges(), recordClass) : config.editDialog.record)
        attachedDocument = record.getAttachedDocument(config.type)
        if (!attachedDocument || config.force) {
            record = Tine.Tinebase.data.Record.setFromJson(await api(recordClass.getPhpClassName(), record.id), recordClass)
            config.editDialog && config.editDialog.loadRecord ? await config.editDialog.loadRecord(record) : null
            window.postal.publish({
                channel: "recordchange",
                topic: [app.appName, recordClass.getMeta('modelName'), 'update'].join('.'),
                data: {...record.data}
            });
            attachedDocument = record.getAttachedDocument(config.type)
            if (config.type === 'paperslip' && record.isZugferd?.() && record.isBooked?.()
                    && !record.getAttachedDocument('edocument')) {
                // the e-invoice couldn't be embedded (e.g. validation errors): a paper slip without e-invoice data
                const report = _.find(record.get('attachments'), (node) => _.endsWith(node.name, '.validation.html'))
                await win.Ext.MessageBox.show({
                    title: app.formatMessage('No valid ZUGFeRD'),
                    msg: report
                        ? app.formatMessage('The PDF contains no e-invoice data. The validation report is in the attachments of the invoice.')
                        : app.formatMessage('The PDF contains no e-invoice data: the e-invoice could not be created.'),
                    buttons: win.Ext.MessageBox.OK,
                    icon: win.Ext.MessageBox.WARNING
                })
            }
        }
    } catch (e) {
        console.error(e)
        record = await record.constructor.getProxy().promiseLoadRecord(record)
        config.editDialog && config.editDialog.loadRecord ? config.editDialog.loadRecord(record) : null
        e.message = app.formatMessage('Cannot create { typeName } for { recordName }: { title } ({e.code}) { e.message }', { recordName, typeName, title: Ext.util.Format.htmlEncode(config.record.getTitle()), e: {code: e.code, message: Ext.util.Format.htmlEncode(e.message)} })
        win.Tine.Tinebase.ExceptionHandler.handleRequestException(e, async () => {
            win.close();
        });
    }

    mask ? mask.hide() : null;

    return { record, attachedDocument }
};

/**
 * shows the attached document in the preview (Filemanager.QuickLookPanel): the window opens at once with a mask, the
 * document when it is created. For a pdf with e-invoice data (ZUGFeRD) the preview switches between the pdf and the
 * eDocument view.
 * @param config see createAttachedDocument
 */
const previewAttachedDocument = (config) => {
    Tine.Filemanager.QuickLookPanel.openWindow({
        id: config.record.id,
        requiredGrant: false,
        contentPanelConstructorInterceptor: async (windowConfig) => {
            const isPopupWindow = windowConfig.window.popup
            const win = isPopupWindow ? windowConfig.window.popup : window
            const mainCardPanel = isPopupWindow ? win.Tine.Tinebase.viewport.tineViewportMaincardpanel : await windowConfig.window.afterIsRendered()
            isPopupWindow ? mainCardPanel.get(0).hide() : null;

            const { attachedDocument } = await createAttachedDocument(Object.assign(config, { win, maskEl: mainCardPanel.el }))
            Object.assign(windowConfig, {
                record: Tine.Tinebase.data.Record.setFromJson(attachedDocument, 'Filemanager.Node'),
                id: attachedDocument.id
            });
        }
    })
};

Promise.all([Tine.Tinebase.appMgr.isInitialised('Sales'),
    Tine.Tinebase.ApplicationStarter.isInitialised()]).then(() => {
    const app = Tine.Tinebase.appMgr.get('Sales')

    const getAction = (type, config) => {
        const recordClass = Tine.Tinebase.data.RecordMgr.get(`Sales.Document_${type}`)
        return new Ext.Action(Object.assign({
            text: config.text || app.formatMessage('Print Paper Slip'),
            iconCls: `action_print`,
            actionUpdater(action, grants, records, isFilterSelect, filteredContainers) {
                let enabled = records.length === 1
                action.setDisabled(!enabled)
                action.baseAction.setDisabled(!enabled) // WTF?
                // ZUGFeRD: the paper slip of a booked invoice is the eDocument
                const zugferd = enabled && records[0].isZugferd?.() && records[0].isBooked?.()
                // NOTE: the action updater gets the component (button)
                action.setTooltip?.(zugferd ? app.formatMessage('Creates the ZUGFeRD: the PDF with the e-invoice data') : '')
            },
            async handler(cmp, e) {
                let record = this.initialConfig.selections[0];
                const editDialog = cmp.findParentBy((c) => {return c instanceof Tine.widgets.dialog.EditDialog})

                if (editDialog) {
                    try {
                        await editDialog.isValid()
                    } catch (e) {
                        return
                    }
                }

                const getMailAction = async (win, record, paperSlip) => {
                    const recipientData = _.get(record, 'data.recipient_id.data', _.get(record, 'data.recipient_id')) || {};
                    paperSlip.attachment_type = 'attachment';

                    return new Ext.Button({
                        scale: 'medium',
                        rowspan: 2,
                        iconAlign: 'top',
                        text: app.formatMessage('Send by Email'),
                        iconCls: `action_composeEmail`,
                        disabled: !recipientData.email,
                        handler: () => {
                            win.Tine.Felamimail.MessageEditDialog.openWindow({
                                contentPanelConstructorInterceptor: async (config) => {
                                    const mailDefaults = win.Tine.Felamimail.Model.Message.getDefaultData();
                                    const emailBoilerplate = _.find(record.get('boilerplates'), (bp) => { return bp.name === 'Email'});
                                    let body = '';
                                    if (emailBoilerplate) {
                                        this.twingEnv = getTwingEnv(TEMPLATE_CONTEXT_MARKDOWN);
                                        const loader = this.twingEnv.getLoader();
                                        loader.setTemplate(`${record.id}-email`, emailBoilerplate.boilerplate);
                                        body = await this.twingEnv.render(`${record.id}-email`, {record: record.data});
                                        // the email boilerplate is markdown: html mails get it formatted, text mails as it is
                                        if (mailDefaults.content_type === 'text/html') {
                                            body = await parsePurified(body, { breaks: hasBreaks('Sales_Model_Document_Boilerplate', 'boilerplate') });
                                        }
                                    }

                                    const mailRecord = new win.Tine.Felamimail.Model.Message(Object.assign(mailDefaults, {
                                        subject: `${record.constructor.getRecordName()} ${record.get('document_number')}: ${record.get('document_title')}`,
                                        body: body,
                                        to: [`${recipientData.name} < ${recipientData.email} >`],
                                        attachments: [paperSlip]
                                    }), 0);

                                    Object.assign(config, {
                                        record: mailRecord
                                    });
                                }
                                // listeners: {
                                //     update: (mail) => {
                                //         const docType = editDialog.record.constructor.getMeta('recordName');
                                //         const currentStatus = editDialog.record.get(editDialog.statusFieldName);
                                //         let changeStatusTo = null;
                                //
                                //         if (docType === 'Invoice' && currentStatus === 'STATUS_BOOKED') {
                                //             changeStatusTo = 'SHIPPED';
                                //         } else if (docType === 'Offer' && currentStatus === 'DRAFT') {
                                //             // don't change status - might still be a draft!
                                //         }
                                //
                                //         editDialog.getForm().findField(editDialog.statusFieldName).set(changeStatusTo);
                                //
                                //         debugger
                                //     }
                                // }
                            });
                        },
                    });
                };

                const paperSlipConfig = { record, recordClass, editDialog, type: 'paperslip' }
                paperSlipConfig.force = e.ctrlKey || e.altKey || e.shiftKey
                if (record.isZugferd?.() && record.isBooked?.()) {
                    // ZUGFeRD: the paper slip of a booked invoice is the eDocument - OnlyOffice shows only the pdf,
                    // the preview the pdf and the e-invoice data
                    previewAttachedDocument(paperSlipConfig)
                } else if (Tine.OnlyOfficeIntegrator) {
                    Tine.OnlyOfficeIntegrator.OnlyOfficeEditDialog.openWindow({
                        id: record.id,
                        contentPanelConstructorInterceptor: async (config) => {
                            const isPopupWindow = config.window.popup
                            const win = isPopupWindow ? config.window.popup : window
                            const mainCardPanel = isPopupWindow ? win.Tine.Tinebase.viewport.tineViewportMaincardpanel : await config.window.afterIsRendered()
                            isPopupWindow ? mainCardPanel.get(0).hide() : null;

                            const {record, attachedDocument } = await createAttachedDocument(Object.assign(paperSlipConfig, { win, maskEl: mainCardPanel.el }))
                            Object.assign(config, {
                                recordData: attachedDocument,
                                id: attachedDocument.id
                            });
                        }
                    })
                } else {
                    const maskEl = cmp.findParentBy((c) => {return c instanceof Tine.widgets.dialog.EditDialog || c instanceof Tine.widgets.MainScreen }).getEl()
                    await createAttachedDocument(Object.assign(paperSlipConfig, { maskEl }))
                    alert('OnlyOfficeIntegrator missing -> find paperSlip in attachments')
                }
            },
            menu: [
                new AbstractAction({
                    documentType: type,
                    // ZUGFeRD debitors: hidden, see actionUpdater
                    text: app.formatMessage('Create XRechnung (XML)'),
                    iconCls: `SalesEDocument`,
                    actionUpdater(action, grants, records, isFilterSelect, filteredContainers) {
                        let enabled = records.length === 1

                        enabled = enabled && type === 'Invoice'

                        enabled = records.reduce((enabled, record) => {
                            return enabled && _.find(action.initialConfig.statusDef.records, {id: record.get(action.initialConfig.statusFieldName) })?.booked
                        }, enabled)

                        action.setDisabled(!enabled) // this is the action which sets all instances
                        // ZUGFeRD: the paper slip is the eDocument, "Print Paper Slip" creates it
                        // NOTE: the action updater gets the component (menu item) - it has no setHidden
                        const hidden = records.length === 1 && !!records[0].isZugferd?.()
                        action.setVisible ? action.setVisible(!hidden) : action.setHidden(hidden)
                    },
                    handler: async function(cmp, e) {
                        AbstractAction.prototype.handler.call(this, cmp);

                        let record = this.selections = [...this.initialConfig.selections][0]
                        const paperSlipConfig = { record, recordClass, editDialog: cmp.editDialog, type: 'edocument' }
                        paperSlipConfig.force = e.ctrlKey || e.altKey
                        previewAttachedDocument(paperSlipConfig)
                    }
                })
            ]
        }, config))
    }

    ['Offer', 'Order', 'Delivery', 'Invoice'].forEach((type) => {
        const action = getAction(type, {})
        const medBtnStyle = { scale: 'medium', rowspan: 2, iconAlign: 'top'}
        Ext.ux.ItemRegistry.registerItem(`Sales-Document_${type}-editDialog-Toolbar`, Ext.apply({ xtype: 'splitbutton', overrides: medBtnStyle }, action), 10)
    })
})

export {
    createAttachedDocument
}