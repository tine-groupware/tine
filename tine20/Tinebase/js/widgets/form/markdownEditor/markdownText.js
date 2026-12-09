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
 * markdown of the wysiwyg editor (tiptapMarkdown.js) as tine renders it: the web client (util/markdown) and the docx
 * exports (Tinebase_Export_Richtext_DocxMarkdown) know backslash escapes, but the docx exports and html mails show html
 * entities as they are
 */

/**
 * text as markdown, escaped with backslashes instead of the html entities of tiptap (&amp; &lt; &gt;)
 * - the markdown characters of inline formats (\ ` * _ [ ] ~)
 * - < : typed text never becomes html
 * - & only where it would start an entity
 * - > at the start of a text: it would start a quote
 *
 * @param {String} text
 * @return {String}
 */
export const escapeText = (text) => text
    .replace(/([\\`*_[\]~<])/g, '\\$1')
    .replace(/&(?=#?[a-z0-9]+;)/gi, '\\&')
    .replace(/^(\s*)>/, '$1\\>');

/**
 * the markdown tiptap writes, cleaned up
 * - empty paragraphs / list items: tiptap writes &nbsp; - a non-breaking space is an empty line everywhere
 * - no whitespace at the end
 *
 * @param {String} markdown
 * @return {String}
 */
export const normalizeMarkdown = (markdown) => markdown
    .replace(/^(\s*(?:(?:[-*+]|\d+[.)])\s+)?)&nbsp;$/gm, '$1\u00a0')
    .replace(/\s+$/, '');
