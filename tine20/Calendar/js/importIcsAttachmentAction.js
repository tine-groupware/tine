/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * import an ics attachment of an email into a calendar (attachment menu of the mail details panel)
 */
Promise.all([Tine.Tinebase.appMgr.isInitialised('Calendar'),
    Tine.Tinebase.appMgr.isInitialised('Felamimail')]).then(() => {
    const app = Tine.Tinebase.appMgr.get('Calendar');

    const isIcsAttachment = (record) => {
        return /^(text\/calendar|application\/ics)$/i.test(String(record?.get('content-type')).split(';')[0].trim())
            || /\.(ics|ical|icalendar)$/i.test(String(record?.get('filename')));
    };

    /**
     * @return {Promise<Object|null>} selected calendar or null (canceled)
     */
    const selectCalendar = () => {
        return new Promise((resolve) => {
            const dialog = new Tine.widgets.container.SelectionDialog({
                recordClass: Tine.Calendar.Model.Event,
                requiredGrants: ['addGrant'],
                title: app.i18n._('Import into which calendar?')
            });
            dialog.on('select', (dlg, node) => {
                resolve(node.attributes.container);
            });
            dialog.win.on('close', () => resolve(null));
        });
    };

    const importAction = new Ext.Action({
        text: app.i18n._('Import into Calendar...'),
        iconCls: 'action_import',
        actionUpdater(action, grants, records) {
            action[records.length === 1 && isIcsAttachment(records[0]) ? 'show' : 'hide']();
        },
        handler: async (cmp) => {
            const record = cmp.initialConfig.selections?.[0];
            if (!record) return;

            const container = await selectCalendar();
            if (!container) return;

            // the details panel is the opener of the attachment menu
            const detailsPanel = cmp.parentMenu?.openerCt;
            const sourceModel = detailsPanel?.record?.get('from_node') ? 'Filemanager_Model_Node' : 'Felamimail_Model_Message';
            const fileLocation = {
                model_name: 'Felamimail_Model_AttachmentCache_FileLocation',
                location: {
                    cache_id: `${sourceModel}:${record.get('messageId')}:${record.get('partId')}`
                }
            };
            const importOptions = Tine.Calendar.ImportDialog.getDirectImportOptions(container);
            const filename = Ext.util.Format.htmlEncode(record.get('filename'));

            const doImport = async () => {
                const mask = new Ext.LoadMask(detailsPanel?.getEl?.() || Ext.getBody(), {msg: app.i18n._('Importing Events...')});
                mask.show();
                try {
                    return {status: 'fulfilled', value: await Tine.Calendar.importEventsFromFileLocation(fileLocation,
                        app.getRegistry().get('defaultImportDefinition')?.id, importOptions, [])};
                } catch (reason) {
                    return {status: 'rejected', reason};
                } finally {
                    mask.hide();
                }
            };

            let result = await doImport();

            // iMIP message (e.g. an invitation): should be answered via the iMIP flow, which notifies the organizer
            if (result.status === 'rejected' && (result.reason?.code ?? result.reason?.data?.code) === 921) {
                const hasImipPanel = _.some(detailsPanel?.record?.get('preparedParts'), {contentType: 'text/calendar'});
                const confirmed = await Ext.MessageBox.confirm(app.i18n._('Import Invitation?'),
                    `${filename}: ${app.i18n._('This file is an invitation (or a reply to one). Importing it does not notify the organizer.')} `
                    + (hasImipPanel ? `${app.i18n._('Please answer the invitation shown in this email instead.')} ` : '')
                    + app.i18n._('Do you want to import it anyway?'));
                if (confirmed !== 'yes') return;

                importOptions.ignoreImipMethod = true;
                result = await doImport();
            }

            // refresh calendar if it is already open
            if (app.mainScreen?.getCenterPanel()?.rendered) {
                app.mainScreen.getCenterPanel().refresh(true);
            }

            const errors = Tine.Calendar.ImportDialog.getDirectImportErrors(result);
            if (errors.length) {
                return Ext.Msg.alert(app.i18n._('Import Failed'),
                    `${filename}: ${Ext.util.Format.htmlEncode(errors.join(', '))}`);
            }

            const calendar = Ext.util.Format.htmlEncode(container.name);
            const duplicates = result.value?.duplicatecount ?? 0;
            // events that failed without exception (e.g. create errors caught by the importer) are only counted
            const failed = result.value?.failcount ?? 0;
            Ext.Msg.alert(failed ? app.i18n._('Import Failed') : app.i18n._('Import Events'), app.formatMessage(
                '{count, plural, =0 {No event was imported into the calendar "{calendar}".} one {One event was imported into the calendar "{calendar}".} other {# events were imported into the calendar "{calendar}".}}',
                {count: result.value?.totalcount ?? 0, calendar}) + (duplicates ? ' ' + app.formatMessage(
                '{duplicates, plural, one {One event already exists.} other {# events already exist.}}',
                {duplicates}) : '') + (failed ? ' ' + app.formatMessage(
                '{failed, plural, one {One event could not be imported.} other {# events could not be imported.}}',
                {failed}) : ''));
        }
    });

    Ext.ux.ItemRegistry.registerItem('Tine.Felamimail.MailDetailPanel.AttachmentMenu', importAction, 17);
});
