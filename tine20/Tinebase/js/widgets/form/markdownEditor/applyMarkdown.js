/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * pure text logic of the markdown toolbar (no Ext, no DOM, no globals)
 *
 * An edit describes a replacement in the textarea value: value.substring(start, end) gets replaced by text,
 * afterwards selectionStart..selectionEnd should be selected.
 *
 * @typedef {Object} MarkdownEdit
 * @property {Number} start
 * @property {Number} end
 * @property {String} text
 * @property {Number} selectionStart
 * @property {Number} selectionEnd
 */

const WRAPPERS = {
    bold: '**',
    italic: '*'
};

const LIST_PREFIX = '- ';

/**
 * splits a selection into leading whitespace, core and trailing whitespace - markdown does not render emphasis
 * like "** text**", so the whitespace has to stay outside of the markers
 */
const splitWhitespace = (selected) => {
    const lead = selected.match(/^\s*/)[0];
    if (lead.length === selected.length) {
        return { lead: selected, core: '', trail: '' };
    }
    const trail = selected.match(/\s*$/)[0];
    return { lead, core: selected.substring(lead.length, selected.length - trail.length), trail };
};

const wrap = (value, start, end, marker, placeholder) => {
    const { lead, core, trail } = splitWhitespace(value.substring(start, end));
    const inner = core || placeholder;
    const selectionStart = start + lead.length + marker.length;

    return {
        start,
        end,
        text: lead + marker + inner + marker + trail,
        selectionStart,
        selectionEnd: selectionStart + inner.length
    };
};

const link = (value, start, end, placeholder) => {
    const { lead, core, trail } = splitWhitespace(value.substring(start, end));
    const label = core || placeholder;
    const url = 'https://';
    // select the url, the user has to type it anyway
    const selectionStart = start + lead.length + 1 + label.length + 2;

    return {
        start,
        end,
        text: lead + '[' + label + '](' + url + ')' + trail,
        selectionStart,
        selectionEnd: selectionStart + url.length
    };
};

const list = (value, start, end, placeholder) => {
    const lineStart = value.lastIndexOf('\n', start - 1) + 1;

    if (start === end) {
        const lineEnd = value.indexOf('\n', start);
        const line = value.substring(lineStart, lineEnd < 0 ? value.length : lineEnd);

        if (!line.trim()) {
            // empty line: insert a new list item and select its placeholder
            const selectionStart = start + LIST_PREFIX.length;
            return {
                start,
                end,
                text: LIST_PREFIX + placeholder,
                selectionStart,
                selectionEnd: selectionStart + placeholder.length
            };
        }

        if (line.startsWith(LIST_PREFIX)) {
            // already a list item: remove the prefix
            const cursor = Math.max(lineStart, start - LIST_PREFIX.length);
            return {
                start: lineStart,
                end: lineStart + LIST_PREFIX.length,
                text: '',
                selectionStart: cursor,
                selectionEnd: cursor
            };
        }

        // cursor within a line: turn the whole line into a list item, keep the cursor where it was
        return {
            start: lineStart,
            end: lineStart,
            text: LIST_PREFIX,
            selectionStart: start + LIST_PREFIX.length,
            selectionEnd: start + LIST_PREFIX.length
        };
    }

    // selection: (un)prefix all non-empty lines it touches
    const lines = value.substring(lineStart, end).split('\n');
    const nonEmpty = lines.filter((line) => line.trim());
    const remove = nonEmpty.length > 0 && nonEmpty.every((line) => line.startsWith(LIST_PREFIX));
    const text = lines.map((line) => {
        if (!line.trim()) return line;
        return remove ? line.substring(LIST_PREFIX.length) : LIST_PREFIX + line;
    }).join('\n');

    return {
        start: lineStart,
        end,
        text,
        selectionStart: lineStart,
        selectionEnd: lineStart + text.length
    };
};

/**
 * computes the edit for a format applied to the selection of a textarea
 *
 * @param {String} value            textarea value
 * @param {Number} start            selectionStart
 * @param {Number} end              selectionEnd
 * @param {String} format           bold|italic|list|link
 * @param {Object} [placeholders]   texts to insert without selection, keys like format
 * @return {MarkdownEdit}
 */
const applyMarkdown = (value, start, end, format, placeholders = {}) => {
    value = value || '';
    start = Math.max(0, Math.min(start, value.length));
    end = Math.max(start, Math.min(end, value.length));
    const placeholder = placeholders[format] || 'text';

    switch (format) {
        case 'bold':
        case 'italic':
            return wrap(value, start, end, WRAPPERS[format], placeholder);
        case 'link':
            return link(value, start, end, placeholder);
        case 'list':
            return list(value, start, end, placeholder);
        default:
            throw new Error(`unknown markdown format "${format}"`);
    }
};

/**
 * @param {String} value
 * @param {MarkdownEdit} edit
 * @return {String} the value with the edit applied
 */
const applyEdit = (value, edit) => {
    value = value || '';
    return value.substring(0, edit.start) + edit.text + value.substring(edit.end);
};

export {
    applyMarkdown,
    applyEdit
};
