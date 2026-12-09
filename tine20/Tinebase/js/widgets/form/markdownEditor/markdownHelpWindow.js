/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */
import { parsePurified } from 'util/markdown';

/**
 * markdown examples of the cheat sheet
 *
 * NOTE: plain strings and i18n._() only - xgettext parses js as python (template literals with # are comments)
 *
 * @param {Object} i18n gettext (Tinebase)
 * @return {String[]}
 */
const getExamples = (i18n) => [
    '**' + i18n._('bold text') + '**',
    '*' + i18n._('italic text') + '*',
    '~~' + i18n._('strikethrough text') + '~~',
    '# ' + i18n._('Heading'),
    '## ' + i18n._('Subheading'),
    '- ' + i18n._('List item') + '\n- ' + i18n._('List item'),
    '1. ' + i18n._('First item') + '\n2. ' + i18n._('Second item'),
    '[' + i18n._('link text') + '](https://www.tine-groupware.de)',
    '> ' + i18n._('Quote'),
    '---',
];

const openLinksInNewTab = (el) => {
    el.on('click', (e) => {
        const a = e.getTarget('a');
        if (a && a.href) {
            e.stopEvent();
            window.open(a.href, '_blank', 'noopener,noreferrer');
        }
    });
};

/**
 * shows a cheat sheet with the markdown syntax (what you type / what you get)
 *
 * @param {Object} i18n gettext (Tinebase)
 * @param {Object} [options]
 * @param {Boolean} [options.breaks=true] a single line break is a line break (see util/markdownBreaks)
 * @return {Promise<Ext.Window>}
 */
const showMarkdownHelp = async (i18n, { breaks = true } = {}) => {
    const enc = Ext.util.Format.htmlEncode;
    const cellStyle = 'padding: 6px 8px; border-bottom: 1px solid #ddd; vertical-align: top;';

    const rows = await Promise.all(getExamples(i18n).map(async (markdown) => {
        let result;
        try {
            result = await parsePurified(markdown, { breaks });
        } catch (e) {
            result = enc(markdown);
        }
        return `<tr>
            <td style="${cellStyle}"><pre style="margin: 0; font-family: monospace; white-space: pre-wrap;">${enc(markdown)}</pre></td>
            <td style="${cellStyle}">${result}</td>
        </tr>`;
    }));

    const intro = breaks
        ? i18n._('This field supports Markdown. Line breaks are kept, an empty line starts a new paragraph.')
        : i18n._('This field supports Markdown. A single line break is a space: end a line with two spaces or a backslash for a line break. An empty line starts a new paragraph.');
    const youType = i18n._('You type');
    const youGet = i18n._('You get');
    const html = `<p style="margin-bottom: 10px;">${enc(intro)}</p>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <th style="${cellStyle} font-weight: bold; text-align: left;">${enc(youType)}</th>
                <th style="${cellStyle} font-weight: bold; text-align: left;">${enc(youGet)}</th>
            </tr>
            ${rows.join('')}
        </table>`;

    const win = new Ext.Window({
        title: i18n._('Markdown help'),
        modal: true,
        width: 560,
        height: 560,
        layout: 'fit',
        items: [{
            border: false,
            autoScroll: true,
            bodyStyle: 'padding: 10px; background: #fff;',
            html,
            listeners: {
                render: (panel) => openLinksInNewTab(panel.body)
            }
        }],
        buttons: [{
            text: window.i18n._('Close'),
            handler: () => win.close()
        }]
    });
    win.show();

    return win;
};

export {
    showMarkdownHelp,
    openLinksInNewTab
};
