/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

Promise.all([Tine.Tinebase.appMgr.isInitialised('CrewScheduling'),
    Tine.Tinebase.ApplicationStarter.isInitialised()]).then(() => {
    const app = Tine.Tinebase.appMgr.get('CrewScheduling')

    // the dialog window (e.g. of the poll grid) the button / menu item is in
    const getWindow = (cmp) => {
        for (let c = cmp; c; c = c.ownerCt || c.parentMenu) {
            if (c.window && Ext.isFunction(c.window.close)) return c.window
        }
        return null
    }

    const getAction = (config) => {
        return new Ext.Action(Object.assign({
            text: config.text || app.formatMessage('Show in Crew Scheduling'),
            qtip: config.qtip || app.formatMessage('Show period, sites and event types of the poll in the crew scheduling'),
            iconCls: app.getIconCls(),
            actionUpdater(action, grants, records, isFilterSelect, filteredContainers) {
                let enabled = records.length === 1
                enabled = enabled && ! _.get(records, '[0].phantom')

                action.setDisabled(!enabled)
                action.baseAction.setDisabled(!enabled) // WTF?
            },
            handler(cmp) {
                const record = this.initialConfig.selections[0]
                // NOTE: the app (and its main screen) is the one of the main window, also in popups
                app.showPoll(record.id)
                // the main screen is behind this dialog
                getWindow(cmp)?.close()
            }
        }, config))
    }

    const action = getAction({})
    Ext.ux.ItemRegistry.registerItem(`CrewScheduling-Poll-GridPanel-ContextMenu`, action, 45)
})
