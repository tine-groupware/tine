/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import('./ComposeEMailAction')
import('./OpenPollPageAction')
import('./ShowInCrewSchedulingAction')

const GridDialog = Ext.extend(Tine.Tinebase.dialog.Dialog, {
    /**
     * @cfg {Object} recordDefaults
     * default data of new polls (e.g. the period of the crew scheduling)
     */
    recordDefaults: null,

    initComponent() {
        this.app = Tine.Tinebase.appMgr.get('CrewScheduling')
        this.pollGridPanel = new Tine.CrewScheduling.PollGridPanel({
            recordDefaults: this.recordDefaults
        })

        this.tbar = this.pollGridPanel.getActionToolbar()
        this.items = [this.pollGridPanel]

        return this.supr().initComponent.call(this)
    }
})

Tine.CrewScheduling.PollGridDialog = GridDialog

GridDialog.openWindow = (config) => {
    return Tine.WindowFactory.getWindow({
        // NOTE: room for all actions of the toolbar
        width: 1200,
        height: 600,
        name: 'CrewScheduling.PollGridDialog',
        contentPanelConstructor: 'Tine.CrewScheduling.PollGridDialog',
        contentPanelConstructorConfig: config
    })
}

export default GridDialog