/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * an empty value in any of its representations: null, undefined, '', [] and {}
 *
 * @param {*} value
 * @return {Boolean}
 */
const isEmptyValue = (value) => {
    if (value === null || value === undefined || value === '') return true;
    if (Array.isArray(value)) return value.length === 0;
    if (Object.prototype.toString.call(value) === '[object Object]') return Object.keys(value).length === 0;
    return false;
};

/**
 * the id of a value which is a record (data) or the id of a record
 *
 * @param {*} value
 * @return {String|null}
 */
const getRecordId = (value) => {
    if (value === null || value === undefined) return null;
    if (typeof value === 'string' || typeof value === 'number') return String(value);
    if (Object.prototype.toString.call(value) === '[object Object]') {
        const id = value.id ?? value.accountId;
        return id === null || id === undefined || typeof id === 'object' ? null : String(id);
    }
    return null;
};

/**
 * the two values differ only in their representation, not for the user:
 * - both are empty (e.g. a picker gives '', the record had null)
 * - a record (data) and its id (e.g. a picker gives the id, the record has the data of the record)
 *
 * @param {*} oldValue
 * @param {*} newValue
 * @return {Boolean}
 */
const isSameValue = (oldValue, newValue) => {
    if (isEmptyValue(oldValue) && isEmptyValue(newValue)) return true;

    const oldIsObject = Object.prototype.toString.call(oldValue) === '[object Object]';
    const newIsObject = Object.prototype.toString.call(newValue) === '[object Object]';
    if (oldIsObject !== newIsObject) {
        const oldId = getRecordId(oldValue);
        return oldId !== null && oldId === getRecordId(newValue);
    }
    return false;
};

/**
 * the changes of a record the user would lose when closing its dialog: the changes since it was loaded / saved
 * without the ones that differ only in their representation (see isSameValue)
 *
 * @param {Object} changes fieldName => new value (record.getChanges())
 * @param {Object} modified fieldName => value before (record.modified)
 * @return {Object} fieldName => new value
 */
const getUnsavedChanges = (changes, modified) => {
    return Object.keys(changes || {}).reduce((unsaved, fieldName) => {
        if (!isSameValue(modified?.[fieldName], changes[fieldName])) {
            unsaved[fieldName] = changes[fieldName];
        }
        return unsaved;
    }, {});
};

export {
    isEmptyValue,
    isSameValue,
    getUnsavedChanges
};
