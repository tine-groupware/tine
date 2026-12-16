/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the unit of measure (UN/ECE Recommendation N°20 code) of the unit of a billable and the factor from its quantity
 *
 * @param {Object} config tables of the conversion
 * @param {String} unit unit of the billable (the unit of its accountable, e.g. 'hour', 'Data Volume')
 * @param {String|null} model model of the accountable
 * @return {Array} [code, factor]
 */
const getBillableUnitOfMeasure = (config, unit, model) => {
    unit = String(unit).trim().toLowerCase();
    const byModel = model ? config?.billableUnitsByModel?.[model]?.[unit] : null;
    if (byModel) {
        return byModel;
    }
    if (config?.billableUnits?.[unit]) {
        return config.billableUnits[unit];
    }
    for (const [pattern, code] of Object.entries(config?.billableUnitPatterns || {})) {
        if (new RegExp(pattern).test(unit)) {
            return [code, 1];
        }
    }
    // the unit may be a unit of measure code already
    return [unit.toUpperCase(), 1];
};

/**
 * the factor to convert a quantity of a billable to a unit of measure (the unit of a document position) - the same as
 * Sales_Controller_Invoice::_getUnitConversionFactor() on the server, with its tables (registry of Sales:
 * billableUnitConversion, see Sales_Controller_Invoice::getUnitConversionConfig())
 *
 * @param {Object} config tables of the conversion
 * @param {String} unit unit of the billable (e.g. 'hour', 'Data Volume')
 * @param {String|null} code UN/ECE code of the unit of measure (e.g. 'MIN', 'E34' for gigabyte)
 * @param {String|null} model model of the accountable (e.g. a storage path gives its data volume in MB)
 * @return {Number|null} the factor, null if the units can't be converted
 */
const getConversionFactor = (config, unit, code, model = null) => {
    if (!code || !String(unit ?? '').trim()) {
        // nothing to convert
        return 1;
    }
    const [from, factor] = getBillableUnitOfMeasure(config, unit, model);
    const to = String(code).toUpperCase();
    if (from === to) {
        return factor;
    }
    for (const sizes of Object.values(config?.unitOfMeasureGroups || {})) {
        if (sizes[from] !== undefined && sizes[to] !== undefined) {
            return factor * sizes[from] / sizes[to];
        }
    }
    return null;
};

export { getConversionFactor };
