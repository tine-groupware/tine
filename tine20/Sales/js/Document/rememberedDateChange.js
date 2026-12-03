/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

// state of the box "Change Document Date?" of the document edit dialog. The grid actions (book, create follow-up)
// apply its remembered answer too, so the date of a booked document doesn't depend on where it was booked.
export const DATE_CHANGE_STATE_ID = 'sales-document-confirm-date-change'

/**
 * remembered answer of "Change document date to today?"
 *
 * @return {String|null} 'yes' (change to today), 'no' (keep the date) or null (not remembered: ask)
 */
export const getRememberedDateChange = () => {
    const state = Ext.state.Manager.get(DATE_CHANGE_STATE_ID)
    return state?.doNotShowAgain ? (state.lastClickedButton || 'yes') : null
}
