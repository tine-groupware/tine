/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */
import { showMarkdownHelp } from './markdownHelpWindow';
import { hasBreaks } from '../../../util/markdownBreaks';

/**
 * plugin for textareas with markdown content: a wysiwyg editor (tiptap) instead of the textarea, with a toolbar for
 * the formats tine renders everywhere (web client and docx exports), and the markdown source on demand
 *
 * The textarea stays the field: it holds the markdown (getValue / setValue, also of localized fields) and is shown
 * instead of the editor in the source view.
 *
 * usage: fieldManager('description', { plugins: [new MarkdownEditorPlugin({ model: recordClass, fieldName })] })
 *
 * works with plain and localized textareas (tw-localized-string-text-area), translations: Tinebase
 */
// the editor (tiptap) is loaded on demand, with the first markdown field shown
const loadEditor = () => import(/* webpackChunkName: "Tinebase/js/markdownEditor" */ './tiptapMarkdown');

class MarkdownEditorPlugin {
    /**
     * @param {Object} [config]
     * @param {String|Function} [config.model] the model of the field (php class name or record class) and
     * @param {String} [config.fieldName] the field: the line breaks of the field (see util/markdownBreaks)
     * @param {Boolean} [config.breaks] or the line breaks given: a single line break is a line break
     */
    constructor(config = {}) {
        this.i18n = window.i18n;
        this.sourceView = false;
        this.model = config.model;
        this.fieldName = config.fieldName;
        this.breaks = config.breaks;
    }

    /**
     * a single line break is a line break (or a space, commonmark)
     *
     * @return {Boolean}
     */
    hasBreaks() {
        return typeof this.breaks === 'boolean' ? this.breaks : hasBreaks(this.model, this.fieldName);
    }

    init(field) {
        this.field = field;

        field.on('render', this.onFieldRender, this);
        field.on('resize', this.onFieldResize, this);
        field.on('enable', this.updateEditable, this);
        field.on('disable', this.updateEditable, this);
        field.on('destroy', this.onFieldDestroy, this);

        // the edit dialog sets readOnly (grants) and the value (record load, language of localized fields) after
        // rendering
        field.setReadOnly = field.setReadOnly.createSequence(this.updateEditable, this);
        field.setValue = field.setValue.createSequence(this.onFieldSetValue, this);
        // the form validates / marks the field - the editor is what the user sees
        field.markInvalid = field.markInvalid.createSequence(() => this.editorEl?.addClass(field.invalidClass));
        field.clearInvalid = field.clearInvalid.createSequence(() => this.editorEl?.removeClass(field.invalidClass));
    }

    onFieldRender() {
        const field = this.field;
        const i18n = this.i18n;

        // own wrap for textarea + editor: field trigger plugins (e.g. the language badge of localized fields)
        // position themselves in the .x-form-field-wrap and take its height - the toolbar has to be outside
        this.wrapEl = field.el.wrap({ tag: 'div', cls: 'x-form-field-wrap' });
        this.toolbarCt = this.wrapEl.insertSibling({ tag: 'div' }, 'before');
        // the look of the textarea (form-control)
        this.editorEl = field.el.insertSibling({
            tag: 'div',
            cls: 'x-form-field x-form-textarea form-control tb-markdown tb-markdown-editor'
        }, 'after');
        // without a height (layout, config) the editor grows with its text, like a textarea with grow
        this.editorEl.setStyle({ 'min-height': `${field.growMin}px`, 'max-height': `${field.growMax}px` });
        field.el.setDisplayed(false);

        // field triggers (e.g. the language badge of localized fields) make room for themselves with the padding of
        // the textarea - the text of the editor needs it
        this.paddingObserver = new MutationObserver(() => this.syncTriggerPadding());
        this.paddingObserver.observe(field.el.dom, { attributes: true, attributeFilter: ['style'] });

        loadEditor().then((markdownEditor) => {
            if (this.destroyed) return;
            this.markdownEditor = markdownEditor;
            this.editor = markdownEditor.createMarkdownEditor(this.editorEl.dom, {
                // the value set meanwhile
                content: field.getRawValue() || '',
                markdownBreaks: this.hasBreaks(),
                editable: this.isEditable() && !this.sourceView,
                onUpdate: () => this.onEditorUpdate(),
                onTransaction: () => this.updateButtonState(),
                onFocus: () => {
                    this.focusValue = field.getValue();
                    this.editorEl.addClass('x-form-focus');
                },
                onBlur: () => this.onEditorBlur()
            });
            this.syncTriggerPadding();
            this.updateButtonState();
        });

        const formatButton = (text, tooltip, isActive, command) => new Ext.Button({
            text,
            tooltip,
            enableToggle: true,
            // the editor keeps its selection: the button doesn't take the focus
            listeners: { render: (btn) => btn.el.on('mousedown', (e) => e.preventDefault()) },
            toggleHandler: (btn) => {
                // state follows the editor, see updateButtonState
                btn.toggle(isActive(), true);
                if (this.isEditable()) {
                    if (_.isFunction(command)) {
                        command(this.editor.chain().focus()).run();
                    } else {
                        this[command]();
                    }
                }
            },
            isActive
        });
        const active = (name, attrs) => () => !!this.editor && this.editor.isActive(name, attrs);

        this.formatButtons = [
            formatButton('<b>B</b>', i18n._('Bold') + ' (Ctrl+B)', active('bold'), (c) => c.toggleBold()),
            formatButton('<i>I</i>', i18n._('Italic') + ' (Ctrl+I)', active('italic'), (c) => c.toggleItalic()),
            formatButton('<u>U</u>', i18n._('Underline') + ' (Ctrl+U)', active('underline'),
                (c) => c.toggleUnderline()),
            formatButton('<s>S</s>', i18n._('Strikethrough'), active('strike'), (c) => c.toggleStrike()),
            formatButton('H1', i18n._('Heading'), active('heading', { level: 1 }),
                (c) => c.toggleHeading({ level: 1 })),
            formatButton('H2', i18n._('Subheading'), active('heading', { level: 2 }),
                (c) => c.toggleHeading({ level: 2 })),
            formatButton('&bull;', i18n._('Bulleted list'), active('bulletList'), (c) => c.toggleBulletList()),
            formatButton('1.', i18n._('Numbered list'), active('orderedList'), (c) => c.toggleOrderedList()),
            formatButton('&rdquo;', i18n._('Quote'), active('blockquote'), (c) => c.toggleBlockquote()),
            formatButton(i18n._('Link'), i18n._('Link'), active('link'), 'editLink')
        ];

        this.sourceButton = new Ext.Button({
            text: i18n._('Markdown'),
            tooltip: i18n._('Show the markdown source'),
            enableToggle: true,
            toggleHandler: (btn, pressed) => this.setSourceView(pressed)
        });

        this.toolbar = new Ext.Toolbar({
            cls: 'tb-markdown-editor-toolbar',
            items: [
                ...this.formatButtons,
                '->',
                this.sourceButton,
                '-',
                {
                    text: i18n._('Markdown help'),
                    handler: () => showMarkdownHelp(i18n, { breaks: this.hasBreaks() })
                }
            ]
        });
        this.toolbar.render(this.toolbarCt);

        // the source view: changes in the textarea go into the editor when it is shown again (setSourceView)
        this.updateEditable();
    }

    onFieldResize(field, width, height) {
        if (this.editorEl && Ext.isNumber(height)) {
            // the height of the layout: the editor scrolls
            this.editorEl.setStyle({ 'min-height': '', 'max-height': '' });
            this.editorEl.setSize(width, height);
        }
        if (this.toolbar) {
            this.toolbar.doLayout();
        }
    }

    onFieldSetValue() {
        if (!this.editor || this.syncing) return;

        const markdown = this.field.getRawValue() || '';
        if (markdown !== this.markdownEditor.getMarkdown(this.editor)) {
            this.markdownEditor.setMarkdown(this.editor, markdown);
        }
    }

    syncTriggerPadding() {
        if (this.editor) {
            this.editor.view.dom.style.paddingRight = this.field.el.dom.style.paddingRight;
        }
    }

    onFieldDestroy() {
        this.destroyed = true;
        this.paddingObserver?.disconnect();
        if (this.toolbar) {
            this.toolbar.destroy();
        }
        if (this.editor) {
            this.editor.destroy();
            this.editor = null;
        }
    }

    onEditorUpdate() {
        // NOTE: raw value only - the value of localized fields is an array of {language, text}
        // the field fires change on the blur of the editor, like a textarea (onEditorBlur)
        this.syncing = true;
        try {
            this.field.setRawValue(this.markdownEditor.getMarkdown(this.editor));
        } finally {
            this.syncing = false;
        }
    }

    onEditorBlur() {
        const field = this.field;
        this.editorEl.removeClass('x-form-focus');

        const value = field.getValue();
        if (!_.isEqual(value, this.focusValue)) {
            field.fireEvent('change', field, value, this.focusValue);
        }
        // no second change on the blur of the textarea
        field.startValue = value;
        field.validate();
    }

    isEditable() {
        return !this.field.readOnly && !this.field.disabled;
    }

    updateEditable() {
        if (!this.editor) return;

        this.editor.setEditable(this.isEditable() && !this.sourceView, false);
        this.updateButtonState();
    }

    updateButtonState() {
        if (!this.toolbar) return;

        const disabled = !this.editor || !this.isEditable() || this.sourceView;
        this.formatButtons.forEach((btn) => {
            btn.setDisabled(disabled);
            btn.toggle(!disabled && btn.isActive(), true);
        });
    }

    /**
     * removes the link at the cursor, or asks for the address of a new one: the selection is its text, without a
     * selection the address
     */
    editLink() {
        const editor = this.editor;
        if (editor.isActive('link')) {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
            return;
        }

        Ext.MessageBox.prompt(this.i18n._('Link'), this.i18n._('Address (URL)'), (btn, text) => {
            let href = String(text || '').trim();
            if (btn !== 'ok' || !href) {
                editor.commands.focus();
                return;
            }
            if (!/^[a-z][a-z0-9+.-]*:/i.test(href)) {
                href = 'https://' + href;
            }
            // NOTE: the link extension refuses addresses like javascript:
            const chain = editor.chain().focus();
            if (editor.state.selection.empty) {
                chain.insertContent({ type: 'text', text: href, marks: [{ type: 'link', attrs: { href } }] });
            } else {
                chain.setLink({ href });
            }
            chain.run();
        }, this, false, 'https://');
    }

    /**
     * shows the markdown source (the textarea) instead of the editor
     *
     * @param {Boolean} sourceView
     */
    setSourceView(sourceView) {
        this.sourceView = sourceView;
        const fieldEl = this.field.el;

        if (sourceView) {
            fieldEl.setSize(this.editorEl.getWidth(), this.editorEl.getHeight());
            this.editorEl.setDisplayed(false);
            fieldEl.setDisplayed(true);
        } else {
            // the changes of the source
            if (this.editor) {
                this.markdownEditor.setMarkdown(this.editor, this.field.getRawValue() || '');
            }
            fieldEl.setDisplayed(false);
            this.editorEl.setDisplayed(true);
        }

        this.updateEditable();
    }
}

export default MarkdownEditorPlugin;
