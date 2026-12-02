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
import { applyMarkdown, applyEdit } from './applyMarkdown';
import { showMarkdownHelp, openLinksInNewTab } from './markdownHelpWindow';

const KEY_B = 66;
const KEY_I = 73;

/**
 * plugin for textareas with markdown content: toolbar with formatting buttons, preview and a markdown cheat sheet
 *
 * usage: fieldManager('description', { plugins: [new MarkdownToolbarPlugin()] })
 *
 * works with plain and localized textareas (tw-localized-string-text-area), translations: Tinebase
 */
class MarkdownToolbarPlugin {
    constructor() {
        this.i18n = window.i18n;
        this.previewing = false;
    }

    init(field) {
        this.field = field;

        field.on('render', this.onFieldRender, this);
        field.on('resize', this.onFieldResize, this);
        field.on('enable', this.updateButtonState, this);
        field.on('disable', this.updateButtonState, this);
        field.on('destroy', this.onFieldDestroy, this);

        // the edit dialog sets readOnly (grants) and the value (record load) after rendering
        field.setReadOnly = field.setReadOnly.createSequence(this.updateButtonState, this);
        field.setValue = field.setValue.createSequence(this.onFieldSetValue, this);
    }

    onFieldRender() {
        const field = this.field;
        const i18n = this.i18n;

        // own wrap for textarea + preview: field trigger plugins (e.g. the language badge of localized fields)
        // position themselves in the .x-form-field-wrap and take its height - the toolbar has to be outside
        this.wrapEl = field.el.wrap({ tag: 'div', cls: 'x-form-field-wrap' });
        this.toolbarCt = this.wrapEl.insertSibling({ tag: 'div' }, 'before');
        this.previewEl = field.el.insertSibling({
            tag: 'div',
            cls: 'x-form-field x-form-textarea',
            style: 'display: none; overflow: auto; white-space: normal; padding: 3px;'
        }, 'after');
        openLinksInNewTab(this.previewEl);

        this.formatButtons = [
            new Ext.Button({
                text: '<b>B</b>',
                tooltip: i18n._('Bold') + ' (Ctrl+B)',
                handler: () => this.format('bold')
            }),
            new Ext.Button({
                text: '<i>I</i>',
                tooltip: i18n._('Italic') + ' (Ctrl+I)',
                handler: () => this.format('italic')
            }),
            new Ext.Button({
                text: '&bull;',
                tooltip: i18n._('Bulleted list'),
                handler: () => this.format('list')
            }),
            new Ext.Button({
                text: i18n._('Link'),
                handler: () => this.format('link')
            })
        ];

        this.previewButton = new Ext.Button({
            text: i18n._('Preview'),
            enableToggle: true,
            toggleHandler: (btn, pressed) => this.setPreview(pressed)
        });

        this.toolbar = new Ext.Toolbar({
            items: [
                ...this.formatButtons,
                '->',
                this.previewButton,
                '-',
                {
                    text: i18n._('Markdown help'),
                    handler: () => showMarkdownHelp(i18n)
                }
            ]
        });
        this.toolbar.render(this.toolbarCt);

        field.el.on('keydown', this.onKeyDown, this);
        this.updateButtonState();
    }

    onFieldResize() {
        if (this.toolbar) {
            this.toolbar.doLayout();
        }
    }

    onFieldSetValue() {
        if (this.previewing) {
            this.renderPreview();
        }
    }

    onFieldDestroy() {
        if (this.toolbar) {
            this.toolbar.destroy();
        }
    }

    onKeyDown(e) {
        // NOTE: Ext sets ctrlKey for the meta key (mac) too
        if (!e.ctrlKey || e.altKey || e.shiftKey) return;

        const format = { [KEY_B]: 'bold', [KEY_I]: 'italic' }[e.getKey()];
        if (format) {
            e.stopEvent();
            this.format(format);
        }
    }

    isEditable() {
        return !this.field.readOnly && !this.field.disabled && !this.previewing;
    }

    updateButtonState() {
        if (!this.toolbar) return;

        const disabled = !this.isEditable();
        this.formatButtons.forEach((btn) => btn.setDisabled(disabled));
    }

    /**
     * applies a markdown format to the selection
     *
     * @param {String} format bold|italic|list|link
     */
    format(format) {
        if (!this.isEditable()) return;

        const field = this.field;
        const el = field.el.dom;
        const oldValue = field.getValue();
        const edit = applyMarkdown(el.value, el.selectionStart, el.selectionEnd, format, {
            bold: this.i18n._('bold text'),
            italic: this.i18n._('italic text'),
            list: this.i18n._('List item'),
            link: this.i18n._('link text')
        });

        el.focus();
        el.setSelectionRange(edit.start, edit.end);

        // insertText keeps the undo history of the browser (ctrl+z), setRawValue is the fallback
        // NOTE: raw value only - the value of localized fields is an array of {language, text}
        let inserted = false;
        try {
            inserted = !!edit.text && document.execCommand('insertText', false, edit.text);
        } catch (e) {
            inserted = false;
        }
        if (!inserted) {
            field.setRawValue(applyEdit(el.value, edit));
        }
        el.setSelectionRange(edit.selectionStart, edit.selectionEnd);

        // the dom changes bypass Ext: tell the form, and do not fire change again on blur
        const newValue = field.getValue();
        field.startValue = newValue;
        field.fireEvent('change', field, newValue, oldValue);
    }

    setPreview(previewing) {
        this.previewing = previewing;
        const fieldEl = this.field.el;

        if (previewing) {
            this.previewEl.setSize(fieldEl.getWidth(), fieldEl.getHeight());
            this.renderPreview();
            fieldEl.setDisplayed(false);
            this.previewEl.setDisplayed(true);
        } else {
            this.previewEl.setDisplayed(false);
            fieldEl.setDisplayed(true);
        }

        this.updateButtonState();
    }

    renderPreview() {
        // NOTE: raw value - the value of localized fields is an array of {language, text}
        const raw = this.field.getRawValue() || '';
        // only the last preview request wins
        const token = {};
        this.previewToken = token;

        this.previewEl.update('');
        parsePurified(raw).then((html) => {
            if (this.previewToken === token) {
                this.previewEl.update(html);
            }
        }).catch((err) => {
            console.error('Markdown preview error:', err);
            if (this.previewToken === token) {
                this.previewEl.update(Ext.util.Format.htmlEncode(raw));
            }
        });
    }
}

export default MarkdownToolbarPlugin;
