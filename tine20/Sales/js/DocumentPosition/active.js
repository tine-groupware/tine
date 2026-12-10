/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * positions of a document can be inactive: they are not exported, not in the eDocument and not in the sums, and they
 * can't be edited - see Sales_Model_DocumentPosition_Abstract::isActive()
 *
 * the feature documentPositionActive shows the field active in the client (grid column, dialog, filter), so positions
 * can be (de)activated. Switched off again, inactive positions stay inactive (documents don't change and can be
 * recalculated), they just can't be activated anymore.
 *
 * @param {Object|Tine.Tinebase.data.Record} position - data of a position or the record
 * @return {Boolean}
 */
const isActivePosition = (position) => {
    const active = position?.data ? position.data.active : position?.active
    return active === undefined || active === null || !(active === false || active === 0 || active === '0')
}

export {
    isActivePosition
}
