/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Stefanie Stamer <s.stamer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * tag changes in the history (system notes) of a record
 *
 * the server writes them in two forms (Tinebase_Notes::_getSystemNoteChangeText):
 * - ids of the old and new tags, e.g. 'tags ( 0: <id> -> 0: <id> 1: <id>)'
 *   (record created, tags attached to / detached from records via the tag actions)
 * - tags added / removed by name, e.g. 'tags (1 added: <name> - 2 removed: <name>, <name>)'
 *   (record saved with changed tags)
 */

const escapeRegExp = (string) => String(string).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/**
 * @param {String} value old or new value of the change, e.g. ' 0: <id> 1: <id>'
 * @return {Array|null} ids, null if the value is no list of ids
 */
export const parseIds = (value) => {
    const ids = [];
    const rest = String(value ?? '').replace(/(?:^|\s+)\d+: (\S+)/g, (all, id) => {
        ids.push(id);
        return '';
    });
    return rest.trim() ? null : ids;
};

/**
 * @param {Array} oldIds
 * @param {Array} newIds
 * @return {Object} {added: ids, removed: ids}
 */
export const diffIds = (oldIds, newIds) => ({
    added: newIds.filter((id) => !oldIds.includes(id)),
    removed: oldIds.filter((id) => !newIds.includes(id)),
});

/**
 * @param {String} value e.g. '1 added: <name> - 2 removed: <name>, <name>'
 * @param {Object} actions translated names of the actions, e.g. {added: 'hinzugefügt', removed: 'entfernt'}
 * @return {Array|null} changes [{action, count, text, names}], null if the value is not in this form
 *  - names: null if the names can't be split (several tags and a name contains ', ')
 */
export const parseChanges = (value, actions) => {
    const words = Object.values(actions).map(escapeRegExp).join('|');
    const parts = String(value ?? '').trim().split(new RegExp(` - (?=\\d+ (?:${words}): )`));
    const changes = parts.map((part) => {
        const match = part.match(new RegExp(`^(\\d+) (${words}): (.+)$`));
        if (!match) return null;

        const count = parseInt(match[1], 10);
        const names = count === 1 ? [match[3]] : match[3].split(', ');
        return {
            action: Object.keys(actions).find((action) => actions[action] === match[2]),
            count,
            text: match[3],
            names: names.length === count ? names : null,
        };
    });
    return changes.every(Boolean) ? changes : null;
};

export default { parseIds, diffIds, parseChanges };
