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
     * data a new poll can take from the crew scheduling the dialog was opened from: the period, sites and event types
     * shown there - "Add Poll" asks whether to take them
     */
    recordDefaults: null,

    initComponent() {
        this.app = Tine.Tinebase.appMgr.get('CrewScheduling')

        const medBtnStyle = { scale: 'medium', rowspan: 2, iconAlign: 'top' }
        this.action_addForNextPeriod = new Ext.Action({
            text: this.app.formatMessage('Create Poll for Next Period'),
            tooltip: this.app.formatMessage('New poll like the selected one, for the period after it'),
            iconCls: 'action_copy',
            disabled: true,
            scope: this,
            // only for one poll: the new poll is like it
            actionUpdater(action, grants, records, isFilterSelect) {
                const enabled = records.length === 1 && ! isFilterSelect && ! _.get(records, '[0].phantom')
                action.setDisabled(!enabled)
                action.baseAction?.setDisabled(!enabled)
            },
            handler: () => this.onAddForNextPeriod()
        })

        const gridDialog = this
        this.pollGridPanel = new Tine.CrewScheduling.PollGridPanel({
            contextMenuItems: [this.action_addForNextPeriod],
            // NOTE: a config, not an override after the creation - the add action binds the method when it is created
            onEditInNewWindow(button, record, ...args) {
                if (gridDialog.recordDefaults && ! record && button?.actionType === 'add') {
                    return gridDialog.onAddPoll()
                }
                return Tine.CrewScheduling.PollGridPanel.prototype.onEditInNewWindow.call(this, button, record, ...args)
            }
        })
        // NOTE: the context menu is created now, not on the first right click (after the selection): its actions follow
        //       the selection from the start, e.g. "Show in Crew Scheduling" (context menu only) takes the selected poll
        this.pollGridPanel.getContextMenu()

        this.tbar = this.pollGridPanel.getActionToolbar()
        // next to "Add Poll" (the end of the toolbar is in its overflow menu)
        this.tbar.items.get(0).insert(1, Ext.apply(new Ext.Button(this.action_addForNextPeriod), medBtnStyle))
        this.items = [this.pollGridPanel]

        return this.supr().initComponent.call(this)
    },

    /**
     * "Add Poll" of the dialog opened from the crew scheduling: asks whether the new poll takes the period, sites and
     * event types shown there or is empty
     */
    async onAddPoll() {
        const defaults = this.recordDefaults
        const renderDate = (date) => Tine.Tinebase.common.dateRenderer(Date.parseDate(date, Date.patterns.ISO8601Long))
        let option
        try {
            option = await Tine.widgets.dialog.MultiOptionsDialog.getOption({
                title: this.app.formatMessage('New Poll'),
                questionText: this.app.formatMessage('Take the data of the crew scheduling for the new poll?'),
                allowCancel: true,
                options: [{
                    text: this.app.formatMessage('Take period ({ period }), sites and event types of the crew scheduling',
                        { period: `${renderDate(defaults.from)} - ${renderDate(defaults.until)}` }),
                    name: 'crewScheduling',
                    checked: true
                }, {
                    text: this.app.formatMessage('Start an empty poll'),
                    name: 'empty'
                }]
            })
        } catch (e) {
            return // USERABORT
        }

        if (option === 'crewScheduling') {
            this.openNewPoll(defaults)
        } else {
            Tine.CrewScheduling.PollGridPanel.prototype.onEditInNewWindow.call(this.pollGridPanel, { actionType: 'add' })
        }
    },

    /**
     * opens the dialog of a new poll
     *
     * @param {Object} data of the poll
     */
    openNewPoll(data) {
        const recordClass = this.pollGridPanel.recordClass
        const record = Tine.Tinebase.data.Record.setFromJson(Object.assign(recordClass.getDefaultData(), data), recordClass)
        record.phantom = true
        record.setId(0)
        this.pollGridPanel.onEditInNewWindow({ actionType: 'add' }, record)
    },

    /**
     * a new poll like the selected one for the period after it: role, sites, event types and description of the poll,
     * the deadline moved like the period
     */
    async onAddForNextPeriod() {
        const selected = this.pollGridPanel.grid.getSelectionModel().getSelected()
        if (! selected) return

        const poll = await Tine.CrewScheduling.getPoll(selected.id)
        const from = Date.parseDate(poll.from, Date.patterns.ISO8601Long)
        const until = Date.parseDate(poll.until, Date.patterns.ISO8601Long)
        const next = GridDialog.getNextPeriod(from, until)
        const deadline = poll.deadline ? Date.parseDate(poll.deadline, Date.patterns.ISO8601Long) : null
        // NOTE: by the days of the move (rounded: summer / winter time)
        const movedDays = Math.round((next.from.getTime() - from.getTime()) / 86400000)

        this.openNewPoll({
            scheduling_role: poll.scheduling_role,
            description: poll.description,
            from: next.from.format(Date.patterns.ISO8601Long),
            // the poll includes its until day
            until: next.until.format(Date.patterns.ISO8601Long),
            deadline: deadline ? deadline.add(Date.DAY, movedDays).format(Date.patterns.ISO8601Long) : null,
            sites: _.map(poll.sites, (site) => ({ site_id: site.site_id })),
            event_types: _.map(poll.event_types, (eventType) => ({ event_type_id: eventType.event_type_id }))
        })
    }
})

/**
 * the period after the one of a poll: the next week / month / quarter / half year / year if the poll is one of them
 * exactly, else as many days as the poll has
 *
 * @static
 * @param {Date} from first day of the poll
 * @param {Date} until last day of the poll (included)
 * @return {Object} {from: Date, until: Date} first and last day
 */
GridDialog.getNextPeriod = (from, until) => {
    const PP = Ext.ux.form.PeriodPicker
    const period = PP.getCustomPeriod(from, until, false)
    const range = PP.getRange(period, 'week,month,quarter,halfyear,year,custom', false)
    const numberOfDays = Math.round((period.until.getTime() - period.from.getTime()) / 86400000)
    const next = range === 'custom' ?
        PP.getCustomPeriod(period.until, period.until.add(Date.DAY, numberOfDays - 1), false) :
        PP.getPeriod(period.until, range, false)

    return { from: next.from, until: PP.getLastDay(next, false) }
}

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
