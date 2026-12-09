/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * markdown fields: whether a single line break is a line break ("breaks", like GitHub comments) or a space (the
 * commonmark standard: a line break needs two spaces or a backslash at the end of the line) - the same rule as
 * Tinebase_Markdown::hasBreaks() on the server
 *
 * From the most specific on:
 * 1. installation: override of the field ("<model>.<field>" in the config Tinebase markdown.breaksOverrides)
 * 2. installation: override of the model ("<model>")
 * 3. installation: override of the application ("<app>")
 * 4. developer: the field definition of the model config (markdownBreaks)
 * 5. developer: the model config (markdownBreaks)
 * 6. installation: Tinebase markdown.breaks
 * 7. true
 *
 * @param {Object} config the config Tinebase markdown: {breaks, breaksOverrides}
 * @param {String} [modelName] e.g. Sales_Model_DocumentPosition_Offer
 * @param {String} [fieldName] e.g. description
 * @param {Object} [modelConfig] the model config of the model: {markdownBreaks, fields: {<field>: {markdownBreaks}}}
 * @return {Boolean}
 */
export const resolveBreaks = (config, modelName, fieldName, modelConfig) => {
    const overrides = config?.breaksOverrides || {};
    const keys = modelName ? [
        ...(fieldName ? [`${modelName}.${fieldName}`] : []),
        modelName,
        modelName.split('_')[0]
    ] : [];
    const key = keys.find((k) => Object.prototype.hasOwnProperty.call(overrides, k)
        && overrides[k] !== null && overrides[k] !== undefined);
    if (key) {
        return !!overrides[key];
    }

    const fieldBreaks = fieldName ? modelConfig?.fields?.[fieldName]?.markdownBreaks : undefined;
    if (fieldBreaks !== null && fieldBreaks !== undefined) {
        return !!fieldBreaks;
    }
    if (modelConfig?.markdownBreaks !== null && modelConfig?.markdownBreaks !== undefined) {
        return !!modelConfig.markdownBreaks;
    }
    return config?.breaks !== null && config?.breaks !== undefined ? !!config.breaks : true;
};

/**
 * the line breaks of a markdown field with the config of this installation (registry) and the model config
 *
 * @param {String|Function} [model] the php class name (e.g. Sales_Model_DocumentPosition_Offer) or the record class
 * @param {String} [fieldName] e.g. description
 * @return {Boolean}
 */
export const hasBreaks = (model, fieldName) => {
    const Tine = globalThis.Tine;
    const recordClass = typeof model === 'function' ? model
        : (model ? Tine?.Tinebase?.data?.RecordMgr?.get(model) : null);
    const modelName = typeof model === 'function' ? model.getPhpClassName?.() : model;
    return resolveBreaks(
        Tine?.Tinebase?.configManager?.get('markdown', 'Tinebase'),
        modelName || undefined,
        fieldName,
        recordClass?.getModelConfiguration?.()
    );
};
