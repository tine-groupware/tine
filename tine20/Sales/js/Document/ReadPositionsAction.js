/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import AbstractAction from './AbstractAction'

/**
 * invoice dialog: split button "Read Positions" - reads positions from a pdf (docling + llm) into the positions of the
 * dialog. Nothing is saved: the user checks the positions (the data is recognized by an AI) and saves the invoice.
 *
 * - "Read from PDF..." (also the button itself): any pdf, local or from the filemanager
 *   (Sales.createInvoiceFromFileLocation with the vat procedure of the dialog). The positions replace the current
 *   ones or are added to them (asked if the invoice has positions). For every unbooked invoice, also a new one.
 * - "Read Again from the Previous Invoice": the pdf of the previous invoice of the contract
 *   (Sales.importFromPreviousInvoicePdf, the service periods are moved on), replaces the positions. Only for unbooked
 *   invoices whose positions were read from that pdf (xprop positionsFromPreviousInvoicePdf, not taken into copies).
 *
 * Only if the server can parse such documents (registry canParseUnstructuredDocuments).
 */
Promise.all([Tine.Tinebase.appMgr.isInitialised('Sales'),
    Tine.Tinebase.ApplicationStarter.isInitialised()]).then(() => {
    const app = Tine.Tinebase.appMgr.get('Sales')
    if (!app.getRegistry().get('canParseUnstructuredDocuments')) return

    const XPROP = 'positionsFromPreviousInvoicePdf'
    const recordClass = Tine.Tinebase.data.RecordMgr.get('Sales.Document_Invoice')
    const statusDef = Tine.Tinebase.widgets.keyfield.getDefinitionFromMC(recordClass, 'invoice_status')

    const getUnbooked = (records) => {
        const record = records.length === 1 ? records[0] : null
        return record && !_.find(statusDef.records, { id: record.get('invoice_status') })?.booked ? record : null
    }

    /**
     * @return {Promise<Object|null>} file location of the selected pdf (a local file is uploaded), null if cancelled
     */
    const selectPdf = () => new Promise((resolve) => {
        const win = Tine.Tinebase.widgets.file.SelectionDialog.openWindow({
            mode: 'source',
            constraint: /pdf$/i,
            allowMultiple: false,
            defaultLocationType: 'local',
            uploadMode: 'upload',
            listeners: {
                // local file: a temp file location (uploadMode upload), filemanager: its path
                apply: (selection) => resolve(selection?.fileLocation || (selection?.fm_path ? {
                    model_name: 'Filemanager_Model_FileLocation',
                    location: { fm_path: selection.fm_path }
                } : null)),
                cancel: () => resolve(null)
            }
        })
        win?.on?.('close', () => resolve(null))
    })

    /**
     * puts the positions of an invoice read from a pdf into the positions of the dialog (not saved)
     *
     * @param {Tine.widgets.dialog.EditDialog} editDialog
     * @param {Function} read returns a promise of the invoice read from the pdf
     * @param {Boolean} replace replace the current positions, otherwise add them
     */
    const readPositions = async (editDialog, read, replace) => {
        Ext.MessageBox.show({
            title: i18n._('Please wait'),
            msg: app.i18n._('Reading the invoice from the file. This may take a few minutes...'),
            icon: Ext.MessageBox.INFO_WAIT,
            width: 500,
            wait: true,
            closable: false
        })
        try {
            const invoice = await read()
            const field = editDialog.getForm().findField('positions')
            const current = replace ? [] : field.getValue()
            const sortInc = field.sortInc || 10000
            let sorting = _.max(_.map(current, 'sorting')) || 0
            const positions = _.map(invoice.positions || [], (positionData) => {
                const position = Tine.Tinebase.data.Record.setFromJson(positionData, field.recordClass)
                sorting += sortInc
                position.set('sorting', sorting)
                if (!replace) {
                    // the numbers of the pdf start at 1 again: the added positions get the next numbers (below)
                    position.set('pos_number', null)
                }
                position.computePrice()
                return position.getData()
            })
            field.setValue(current.concat(positions))
            if (!replace) {
                // the next numbers of the current positions - their own numbers stay (see DocumentPosition/numbering.js)
                field.applyAutoNumbering()
                field.getView().refresh()
            }
            editDialog.checkStates()
            Ext.MessageBox.hide()
        } catch (e) {
            Ext.MessageBox.hide()
            await Ext.MessageBox.show({
                title: app.i18n._('Reading the invoice from the file failed'),
                msg: Ext.util.Format.htmlEncode(e.message || e.data?.message || ''),
                buttons: Ext.MessageBox.OK,
                icon: Ext.MessageBox.ERROR_MILD
            })
        }
    }

    const readFromPdf = async function (cmp) {
        AbstractAction.prototype.handler.apply(this, arguments)
        const editDialog = this.editDialog
        if (!getUnbooked(this.selections) || !editDialog) return

        const fileLocation = await selectPdf()
        if (!fileLocation) return

        let replace = true
        if (editDialog.getForm().findField('positions').getValue().length) {
            try {
                replace = 'replace' === await Tine.widgets.dialog.MultiOptionsDialog.getOption({
                    title: app.i18n._('Read Positions from PDF'),
                    questionText: app.i18n._('The invoice already has positions. What should happen with them?'),
                    allowCancel: true,
                    height: 180,
                    options: [
                        { text: app.i18n._('Keep them and add the positions of the PDF'), name: 'add', checked: true },
                        { text: app.i18n._('Replace them with the positions of the PDF'), name: 'replace' }
                    ]
                })
            } catch (e) {
                // cancelled
                return
            }
        }

        const vatProcedure = editDialog.getForm().findField('vat_procedure')?.getValue() || null
        await readPositions(editDialog, () => Tine.Sales.createInvoiceFromFileLocation(fileLocation, vatProcedure), replace)
    }

    const readFromPdfText = app.i18n._('Read from PDF...')
    const readFromPdfTooltip = app.i18n._('Reads the positions from a PDF, e.g. an invoice of another program, an offer or an order. The data is recognized automatically (AI): please check it before saving.')

    const action = new AbstractAction({
        documentType: 'Invoice',
        text: app.i18n._('Read Positions'),
        tooltip: readFromPdfTooltip,
        iconCls: 'SalesInvoiceFromFile',
        hidden: true,
        actionUpdater(action, grants, records) {
            const visible = !!getUnbooked(records)
            // NOTE: action is the component (button) here, see AbstractAction
            action.setVisible(visible)
            action.baseAction?.setHidden(!visible)
        },
        handler: readFromPdf,
        menu: [
            new AbstractAction({
                documentType: 'Invoice',
                text: readFromPdfText,
                tooltip: readFromPdfTooltip,
                iconCls: 'SalesInvoiceFromFile',
                handler: readFromPdf
            }),
            new AbstractAction({
                documentType: 'Invoice',
                text: app.i18n._('Read Again from the Previous Invoice'),
                tooltip: app.i18n._('Reads the positions again from the PDF of the previous invoice of the contract.'),
                iconCls: 'SalesInvoiceFromFile',
                hidden: true,
                actionUpdater(action, grants, records) {
                    const record = getUnbooked(records)
                    const hidden = !record || !record.get('xprops')?.[XPROP]
                    // NOTE: action is the menu item here
                    typeof action.setHidden === 'function' ? action.setHidden(hidden) : action.setVisible(!hidden)
                    action.baseAction?.setHidden(hidden)
                },
                async handler(cmp) {
                    AbstractAction.prototype.handler.apply(this, arguments)
                    const record = getUnbooked(this.selections)
                    const editDialog = this.editDialog
                    if (!record || !editDialog) return

                    const buttonId = await Ext.MessageBox.show({
                        title: app.i18n._('Read Positions Again?'),
                        msg: app.i18n._('The positions are read again from the PDF of the previous invoice and replace the current ones. Please check them and save the invoice.'),
                        buttons: Ext.MessageBox.YESNO,
                        icon: Ext.MessageBox.QUESTION_WARN,
                        stateId: 'sales-document-invoice-import-from-previous-invoice-pdf'
                    })
                    // NOTE: a skipped message box (doNotShowAgain) resolves with 'yes'
                    if (buttonId !== 'yes') return

                    await readPositions(editDialog, () => Tine.Sales.importFromPreviousInvoicePdf(record.id), true)
                }
            })
        ]
    })

    const medBtnStyle = { scale: 'medium', rowspan: 2, iconAlign: 'top' }
    Ext.ux.ItemRegistry.registerItem('Sales-Document_Invoice-editDialog-Toolbar', Ext.apply({ xtype: 'splitbutton', overrides: medBtnStyle }, action), 60)
})
