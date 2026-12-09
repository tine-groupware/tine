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
 * marked with breaks) and the docx exports (Tinebase_Export_Richtext_DocxMarkdown) render the same
 * - line breaks are newlines, headings of level 1 and 2 are underlined with === / ---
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

// a line break is a newline: the web client renders markdown with breaks, the docx exports too
const NewlineHardBreak = HardBreak.extend({
    renderMarkdown: () => '\n'
});

/**
 * the extensions of the editor
 *
 * NOTE: the toolbar offers the formats tine renders everywhere, but the editor knows more of markdown (links, images,
 *       code, rules, all heading levels): what it doesn't know, it would drop when loading existing markdown
 */
export const getExtensions = () => [
    StarterKit.configure({
        heading: false,
        hardBreak: false,
        link: { openOnClick: false, autolink: false }
    }),
    SetextHeading,
    NewlineHardBreak,
    Image.configure({ inline: true }),
    Markdown.configure({
        markedOptions: { gfm: true, breaks: true }
    })
];

/**
 * a wysiwyg editor for markdown
 *
 * @param {HTMLElement} element
 * @param {Object} options tiptap editor options, e.g. content (markdown), editable, onUpdate
 * @return {Editor}
 */
export const createMarkdownEditor = (element, options = {}) => {
    const editor = new Editor({
        element,
        extensions: getExtensions(),
        contentType: 'markdown',
        ...options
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
