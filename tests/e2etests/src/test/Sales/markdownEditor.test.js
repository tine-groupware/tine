import lib from '../../lib/browser.js';

// The wysiwyg editor of markdown fields (Tinebase MarkdownEditorPlugin), here the description of a product: a localized
// markdown field in the east panel of the product dialog. The editor shows the markdown formatted, the toolbar and
// typing change it, and the field saves markdown - per language of the localized field.
const suffix = Math.round(Math.random() * 10000000);
const NAME = `E2E Markdown ${suffix}`;
const MARKDOWN_EN = 'Title\n===\nIntro **bold** *italic*\nsecond line\n\n- one\n- two\n  - sub\n\n> quoted';
const MARKDOWN_DE = 'deutscher **Text**';

let productId = null;
let dialog = null;

// the editor of the description (its ProseMirror element), once it shows the description of the product
// NOTE: the editor can be there before the product is loaded (e.g. its code is cached from the dialog of the test
//       before) - it shows an empty text then, and the description replaces it a moment later
const getEditor = () => dialog.waitForFunction(() => {
    const editor = document.querySelector('.tb-markdown-editor .ProseMirror');
    return editor?.querySelector('h1')?.textContent === 'Title' && editor;
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

// a button of the toolbar of the editor, by its text (the format buttons are first, the narrow panel shows them)
const getToolbarButton = (html) => dialog.evaluateHandle((html) => [...document.querySelectorAll('.tb-markdown-editor-toolbar button')]
    .find((button) => button.innerHTML === html && button.offsetParent), html);

const getDescription = () => global.page.evaluate(async (id) => (await Tine.Sales.getProduct(id)).description
    .reduce((texts, {language, text}) => ({...texts, [language]: text}), {}), productId);

beforeAll(async () => {
    await lib.getBrowser('Sales');
    productId = await global.page.evaluate(async ({name, en, de}) => (await Tine.Sales.saveProduct({
        name: ['de', 'en'].map((language) => ({language, text: name})),
        description: [{language: 'en', text: en}, {language: 'de', text: de}],
        salesprice: 10,
        // required in the dialog
        accountable: 'Sales_Model_Product',
    })).id, {name: NAME, en: MARKDOWN_EN, de: MARKDOWN_DE});
    await lib.clickOnElementWithLabel(global.page, '.t-app-sales .tine-mainscreen-centerpanel-west .x-tree-node a span', 'Produkte');
    await lib.refreshGridAndWaitForReady(global.page, '.t-app-sales');
});

afterAll(async () => {
    await lib.setQuickFilter(global.page, '.t-app-sales', '');
    await global.page.evaluate(async (id) => { await Tine.Sales.deleteProducts([id]); }, productId);
    await lib.closeBrowser();
});

describe('Markdown editor of the product description', () => {
    beforeEach(async () => {
        // only this product (the grid may still show the rows of before, e.g. of other tests)
        await lib.setQuickFilter(global.page, '.t-app-sales', NAME);
        // NOTE: the name cell of the grid shows the language too (a second div) - the name is the first div of the
        //       cell. getEditDialog() finds the cell again if the grid rendered its rows again meanwhile (the cell
        //       found before is detached then).
        dialog = await lib.getEditDialog(NAME, null, {
            selector: '.t-app-sales .x-grid3-row .tine-grid-cell-action-fit > div:first-child',
            clickCount: 2,
            timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY'),
        });
        await getEditor();
    });

    afterEach(async () => {
        if (dialog && !dialog.isClosed()) await dialog.close();
        dialog = null;
    });

    test('the markdown is shown formatted', async () => {
        // the heading is shown (getEditor() waits for it)
        expect(await dialog.evaluate(() => {
            const editor = document.querySelector('.tb-markdown-editor .ProseMirror');
            return {
                bold: [...editor.querySelectorAll('strong')].map((el) => el.textContent),
                italic: [...editor.querySelectorAll('em')].map((el) => el.textContent),
                items: [...editor.querySelectorAll('li > p')].map((el) => el.textContent),
                quote: editor.querySelector('blockquote')?.textContent,
                lineBreaks: editor.querySelectorAll('p > br:not(.ProseMirror-trailingBreak)').length,
                // the textarea of the field holds the markdown, the editor is shown instead
                textareaShown: !!editor.closest('.x-form-element').querySelector('textarea').offsetParent,
            };
        })).toEqual({bold: ['bold'], italic: ['italic'], items: ['one', 'two', 'sub'], quote: 'quoted', lineBreaks: 1,
            textareaShown: false});
    });

    test('typing and the toolbar are saved as markdown, per language', async () => {
        // a new paragraph after the quote: "new **fat** end"
        await dialog.click('.tb-markdown-editor .ProseMirror blockquote p');
        await dialog.keyboard.press('End');
        await dialog.keyboard.press('Enter');
        await dialog.keyboard.press('Enter');
        await dialog.keyboard.type('new ');
        const bold = await getToolbarButton('<b>B</b>');
        await bold.click();
        await dialog.keyboard.type('fat');
        await bold.click();
        await dialog.keyboard.type(' end & a < b');
        await dialog.waitForFunction(() => [...document.querySelectorAll('.tb-markdown-editor .ProseMirror p')]
            .some((p) => p.textContent === 'new fat end & a < b' && p.querySelector('strong')?.textContent === 'fat'),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

        await lib.clickOnElementWaitPageClosed(dialog, '.x-panel-btns button', 'Ok');
        dialog = null;

        // markdown as the web client and the docx exports render it: setext heading, a newline as line break, no html
        // entities; the other language stays as it was
        await global.page.waitForFunction(async (id) => (await Tine.Sales.getProduct(id)).description
            .some(({language, text}) => language === 'en' && text.endsWith('end & a \\< b')), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, productId);
        expect(await getDescription()).toEqual({
            en: 'Title\n===\n\nIntro **bold** *italic*\nsecond line\n\n- one\n- two\n  - sub\n\n> quoted\n\nnew **fat** end & a \\< b',
            de: MARKDOWN_DE,
        });
    });
});
