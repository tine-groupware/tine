import { resolveBreaks } from "util/markdownBreaks";

// the line breaks of a markdown field (same rule as Tinebase_Markdown::hasBreaks() on the server): installation
// overrides (field, model, app), the model config (field, model), the installation setting, true
const MODEL = 'Sales_Model_Boilerplate';
const modelConfig = (modelBreaks, fieldBreaks) => ({
    markdownBreaks: modelBreaks,
    fields: { boilerplate: { markdownBreaks: fieldBreaks }, name: {} }
});

describe('markdown line breaks', () => {
    it('defaults to breaks', () => {
        expect(resolveBreaks(undefined)).toBe(true);
        expect(resolveBreaks({}, MODEL, 'boilerplate', {})).toBe(true);
        expect(resolveBreaks({ breaks: null, breaksOverrides: [] }, MODEL, 'boilerplate')).toBe(true);
    });

    it('takes the installation setting', () => {
        expect(resolveBreaks({ breaks: false })).toBe(false);
        expect(resolveBreaks({ breaks: false }, MODEL, 'boilerplate', modelConfig(null, null))).toBe(false);
    });

    it('takes the model config over the installation setting', () => {
        const config = { breaks: false };
        expect(resolveBreaks(config, MODEL, 'name', modelConfig(true, false))).toBe(true);
        expect(resolveBreaks(config, MODEL, 'boilerplate', modelConfig(true, false))).toBe(false);
        expect(resolveBreaks({ breaks: true }, MODEL, 'boilerplate', modelConfig(undefined, false))).toBe(false);
    });

    it('takes the most specific installation override, also over the model config', () => {
        const breaks = (overrides, fieldName = 'boilerplate', model = MODEL) => resolveBreaks(
            { breaks: false, breaksOverrides: overrides }, model, fieldName, modelConfig(true, false));
        expect(breaks({ Sales: true })).toBe(true);
        expect(breaks({ Sales: false }, 'name')).toBe(false);
        expect(breaks({ Addressbook: true }, 'name')).toBe(true);
        expect(breaks({ Sales: true, [MODEL]: false })).toBe(false);
        expect(breaks({ [MODEL]: false, [`${MODEL}.boilerplate`]: true })).toBe(true);
        expect(breaks({ [MODEL]: false, [`${MODEL}.boilerplate`]: true }, 'name')).toBe(false);
        // null is no override
        expect(breaks({ [`${MODEL}.boilerplate`]: null, [MODEL]: true })).toBe(true);
    });

    it('takes the setting without model', () => {
        expect(resolveBreaks({ breaks: false, breaksOverrides: { Sales: true } })).toBe(false);
    });
});
