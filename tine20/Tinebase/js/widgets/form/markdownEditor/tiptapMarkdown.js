/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Heading from '@tiptap/extension-heading';
import HardBreak from '@tiptap/extension-hard-break';
import Image from '@tiptap/extension-image';
import { Markdown } from '@tiptap/markdown';
import { escapeText, normalizeMarkdown } from './markdownText';

/**
 * the wysiwyg editor of markdown fields (tiptap), writing the markdown of tine: what the web client (util/markdown,
 * marked) and the docx exports (Tinebase_Export_Richtext_DocxMarkdown) render the same
 * - line breaks (shift + enter) are newlines - in fields without breaks (see util/markdownBreaks: a single line break
 *   is a space there, commonmark) newlines after two spaces
 * - headings of level 1 and 2 are underlined with === / ---
 * - no html entities: text is escaped with backslashes
 */

// headings of level 1 and 2 as setext headings (underlined with === / ---): the docx exports don't know # headings
const SetextHeading = Heading.extend({
    renderMarkdown: (node, h) => {
        if (!node.content) return '';
        const level = parseInt(node.attrs?.level, 10) || 1;
        const text = h.renderChildren(node.content);
        return level > 2 ? '#'.repeat(level) + ' ' + text : text + '\n' + (level === 1 ? '===' : '---');
    }
});

/**
 * a line break: with breaks a newline (the renderers show every newline as a line break) - else a hard line break of
 * commonmark, two spaces and a newline
 *
 * @param {Boolean} breaks
 */
const lineBreak = (breaks) => HardBreak.extend({
    renderMarkdown: () => (breaks ? '\n' : '  \n')
});

/**
 * the extensions of the editor
 *
 * NOTE: the toolbar offers the formats tine renders everywhere, but the editor knows more of markdown (links, images,
 *       code, rules, all heading levels): what it doesn't know, it would drop when loading existing markdown
 *
 * @param {Boolean} [breaks=true] a single line break is a line break (see util/markdownBreaks)
 */
export const getExtensions = (breaks = true) => [
    StarterKit.configure({
        heading: false,
        hardBreak: false,
        link: { openOnClick: false, autolink: false }
    }),
    SetextHeading,
    lineBreak(breaks),
    Image.configure({ inline: true }),
    Markdown.configure({
        markedOptions: { gfm: true, breaks }
    })
];

/**
 * a wysiwyg editor for markdown
 *
 * @param {HTMLElement} element
 * @param {Object} options tiptap editor options, e.g. content (markdown), editable, onUpdate - and markdownBreaks:
 *                         a single line break is a line break (default true, see util/markdownBreaks)
 * @return {Editor}
 */
export const createMarkdownEditor = (element, options = {}) => {
    const { markdownBreaks = true, ...editorOptions } = options;
    const editor = new Editor({
        element,
        extensions: getExtensions(markdownBreaks !== false),
        contentType: 'markdown',
        ...editorOptions
    });

    // NOTE: the markdown manager encodes text with html entities, see escapeText - code stays as it is
    const manager = editor.markdown;
    const encode = manager.encodeTextForMarkdown;
    manager.encodeTextForMarkdown = function (text, node, parentNode) {
        return encode.call(this, text, node, parentNode) === text ? text : escapeText(text);
    };

    return editor;
};

/**
 * the markdown of the editor
 *
 * NOTE: an empty editor gives an empty string
 *
 * @param {Editor} editor
 * @return {String}
 */
export const getMarkdown = (editor) => (editor.isEmpty ? '' : normalizeMarkdown(editor.getMarkdown()));

/**
 * sets the markdown of the editor without an update event
 *
 * @param {Editor} editor
 * @param {String} markdown
 */
export const setMarkdown = (editor, markdown) => {
    editor.commands.setContent(markdown || '', { contentType: 'markdown', emitUpdate: false });
};
