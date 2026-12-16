/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import waitFor from 'util/waitFor.es6'

/**
 * the icon of a record field (Tine.widgets.grid.RendererManager.getRecordLink) jumps to the record:
 * - click: opens its edit dialog (the generic record link handler of tineInit), or shows it in its list - uiconfig
 *   recordLinkAction ('edit' / 'list') of the field or of the model of the record
 * - context menu: open it, or show it in the list of its main screen (filter "<record name> is <record>")
 */

/**
 * shows the record in the main screen of its model, filtered to it
 *
 * @param {String} phpClassName e.g. Sales_Model_Contract
 * @param {String} recordId
 */
const showInList = async (phpClassName, recordId) => {
    const mainWindow = Ext.ux.PopupWindowMgr.getMainWindow();
    const MainTine = mainWindow.Tine;
    const recordClass = MainTine.Tinebase.data.RecordMgr.get(phpClassName);
    const appName = recordClass.getMeta('appName');
    const modelName = recordClass.getMeta('modelName');
    const app = MainTine.Tinebase.appMgr.get(appName);

    // the filter shows the title of the record
    const recordData = await MainTine[appName][`get${modelName}`](recordId);

    mainWindow.focus();
    MainTine.Tinebase.MainScreenPanel.show(app);
    await waitFor(() => MainTine.Tinebase.MainScreen?.getActiveApp?.() === app, 10000);

    const mainScreen = app.getMainScreen();
    if (mainScreen.getActiveContentType() !== modelName) {
        mainScreen.setActiveContentType(modelName);
        mainScreen.getModuleTreePanel?.()?.getSelectionModel?.()?.select?.(
            mainScreen.getModuleTreePanel().getRootNode().findChild('contentType', modelName));
    }
    const grid = await waitFor(() => {
        const centerPanel = mainScreen.getCenterPanel(modelName);
        return centerPanel?.filterToolbar?.rendered ? centerPanel : null;
    }, 10000);

    grid.filterToolbar.setValue([{field: recordClass.getMeta('idProperty'), operator: 'equals', value: recordData}]);
    // the user sees why the list has one record only (without changing the saved state of the filter button)
    grid.filterToolbar.quickFilterPlugin?.setDetailsHidden(false);
    grid.filterToolbar.onFiltertrigger();
};

let menu = null;

/**
 * context menu of the record icon
 *
 * @param {Event} e native contextmenu event
 */
const onContextMenu = (e) => {
    const link = e.target?.closest?.('a.tine-record-link');
    if (!link) return;

    // not the native context menu, and not the one of the grid row
    e.preventDefault();
    e.stopPropagation();

    const phpClassName = link.dataset.recordClass;
    const recordId = link.dataset.recordId;
    const recordClass = Tine.Tinebase.data.RecordMgr.get(phpClassName);
    if (!recordClass) return;

    const recordName = recordClass.getRecordName();
    if (menu) {
        menu.destroy();
    }
    const items = [{
        text: formatMessage('Open {recordName}', { recordName }),
        iconCls: 'action_edit',
        handler: () => {
            const EditDialog = Tine.widgets.dialog.EditDialog.getConstructor(recordClass);
            EditDialog.openWindow({recordId, record: {id: recordId}, mode: 'remote'});
        }
    }, {
        text: formatMessage('Show in list of {recordsName}', { recordsName: recordClass.getRecordsName() }),
        iconCls: recordClass.getIconCls(),
        handler: () => showInList(phpClassName, recordId).catch((error) => {
            Tine.log.error('showInList failed', error);
        })
    }];
    // the default action of a click first
    menu = new Ext.menu.Menu({
        items: link.dataset.recordAction === 'list' ? items.reverse() : items
    });
    menu.showAt([e.pageX, e.pageY]);
};

/**
 * registers the context menu of the record icons of this window: before the grids see the event (capture)
 */
const init = () => {
    document.addEventListener('contextmenu', onContextMenu, true);
};

export {
    init,
    showInList
}
