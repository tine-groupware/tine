import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

// The settings of an app (Admin > Anwendungen > Einstellungen) edit a config of type object with sub keys (a struct,
// e.g. Tinebase "markdown") in a form with a field per sub key, and a list / map (e.g. the line breaks per application,
// model or field of markdown) in a grid with a row per value / key - before, both were JSON.
// NOTE: the other test files run at the same time with the same user and see the config: the test only sets values
//       that change nothing - the line breaks on (the default), an override on for a model (no model has its own
//       default).

const APP = '.t-app-admin';
const LAYER = '.ux-layercombo-layer';
const MODEL = 'Sales_Model_Document_Boilerplate';

let popup = null;

// the markdown config of the db (null: the default)
const getMarkdown = () => global.page.evaluate(async () => {
    const appId = Tine.Tinebase.appMgr.get('Tinebase').id;
    const result = await Tine.Admin.searchConfigs([{field: 'application_id', operator: 'equals', value: appId}], {});
    const markdown = result.results.find((config) => config.name === 'markdown');
    return markdown?.source === 'DB' ? {id: markdown.id, value: JSON.parse(markdown.value)} : null;
});

const resetMarkdown = async () => {
    const markdown = await getMarkdown();
    if (markdown) {
        await global.page.evaluate((id) => Tine.Admin.deleteConfigs([id]), markdown.id);
    }
};

// the cell of the value of the config "Markdown" in the config grid
const getValueCell = () => popup.waitForFunction(() => {
    const row = [...document.querySelectorAll('.x-grid3-row')].find((r) => r.offsetParent
        && [...r.querySelectorAll('.x-grid3-cell-inner')].some((cell) => cell.textContent.trim() === 'Markdown'));
    return row?.querySelector('.x-grid3-col-value') || null;
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

// the label of the first field of the open editor of the config "Markdown", null if it isn't open. The editor (a layer
// below the cell) stays in the DOM when it is closed: hidden by visibility
const findOpenEditor = (timeout) => popup.waitForFunction((layer) => [...document.querySelectorAll(`${layer} label`)]
    .find((el) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).visibility !== 'hidden'
        && el.textContent.trim() === 'Zeilenumbrüche:') || null,
{timeout}, LAYER).catch(() => null);

// opens the editor of the config "Markdown" like a user: the first click selects the row, a later click into the
// selected row edits its value. A click within 300ms after the selection changed counts as part of a double click and
// doesn't edit (Ext.grid.EditorGridPanel.startEditingIf) - so click again until the editor shows. Not while the field
// of the cell is there already: a click on it closes the editor that is just opening. The cell is looked up for every
// click, the grid may render it again meanwhile
const openEditor = async () => {
    await (await getValueCell()).asElement().click();
    await popup.waitForFunction(() => [...document.querySelectorAll('.x-grid3-row-selected .x-grid3-cell-inner')]
        .some((cell) => cell.offsetParent && cell.textContent.trim() === 'Markdown'),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    const deadline = Date.now() + lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    let label = null;
    while (!label && Date.now() < deadline) {
        const editing = await popup.evaluate(() => [...document.querySelectorAll('.x-grid-editor')]
            .some((el) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).visibility !== 'hidden'));
        if (!editing) {
            await (await getValueCell()).asElement().click();
        }
        label = await findOpenEditor(2000);
    }
    expect(label).not.toBeNull();
};

// Saving a config makes the grid load all configs twice: when the config is saved
// (Tine.widgets.grid.GridPanel.onStoreUpdate) and 100 ms after the message that the record changed (onUpdateRecord).
// Each load renders all rows again: a cell looked up before is detached from the document by the time of the click.
// Call this before the action that saves, then await the returned function: it waits until both loads have started and
// none is running anymore.
const watchConfigGridLoads = async () => {
    await popup.evaluate(() => {
        const grid = Ext.ComponentMgr.all.items.find((c) => c instanceof Tine.Admin.config.GridPanel && c.rendered && c.store);
        if (!grid) throw new Error('watchConfigGridLoads: config grid not found');
        window.e2eConfigGridLoads = {started: 0, finished: 0};
        grid.store.on('beforeload', () => { window.e2eConfigGridLoads.started++; });
        grid.store.on('load', () => { window.e2eConfigGridLoads.finished++; });
    });
    return () => popup.waitForFunction(() => {
        const {started, finished} = window.e2eConfigGridLoads;
        return started >= 2 && finished === started;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
};

// the input of a field of the form of the editor by its label
const getLayerInput = (label) => popup.waitForFunction((layer, label) => {
    const item = [...document.querySelectorAll(`${layer} .x-form-item`)].find((i) => {
        const rect = i.getBoundingClientRect();
        return rect.width > 0 && getComputedStyle(i).visibility !== 'hidden'
            && i.querySelector('label')?.textContent.trim() === label;
    });
    return item?.querySelector('input') || null;
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, LAYER, label);

// the item of the visible combo list (the lists are rendered to the body)
const clickListItem = (text) => lib.clickOnElementWithLabel(popup, '.x-combo-list .x-combo-list-item', text);

// the editor of a cell of the overrides completes its edit when it loses the focus. Without this, the click on "Ok"
// does that: the mousedown completes the edit and renders the row again within the same click - in two CI runs the
// layer stayed open then, with all values set, and nothing was saved. So: a click on the label of the overrides (in
// the layer, it doesn't close it) blurs the editor, then wait until the row shows the value and no editor is open
const completeOverrideEdit = async () => {
    await lib.clickOnElementWithLabel(popup, `${LAYER} label`, 'Zeilenumbrüche pro Anwendung, Modell oder Feld:');
    await popup.waitForFunction((layer, model) => {
        const isShown = (el) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).visibility !== 'hidden';
        const row = [...document.querySelectorAll(`${layer} .x-grid3-row`)]
            .find((r) => isShown(r) && r.textContent.includes(`(${model})`));
        return row?.querySelector('.x-grid3-col-value')?.textContent.trim() === 'Ja'
            && ![...document.querySelectorAll(`${layer} .x-grid-editor`)].some(isShown);
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, LAYER, MODEL);
};

// "Ok" of the layer: closes it and saves the config. If the layer is still open after a click (a lost click, see
// completeOverrideEdit()), click again - "Ok" only exists while the layer is open, so it can't save twice
const clickOkOfLayer = async () => {
    const isLayerOpen = () => popup.evaluate((layer) => [...document.querySelectorAll(layer)]
        .some((el) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).visibility !== 'hidden'), LAYER);
    const deadline = Date.now() + lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    while (await isLayerOpen() && Date.now() < deadline) {
        await lib.clickOnElementWithLabel(popup, `${LAYER} .x-btn-text`, 'Ok');
        await popup.waitForFunction((layer) => ![...document.querySelectorAll(layer)]
            .some((el) => el.getBoundingClientRect().width > 0 && getComputedStyle(el).visibility !== 'hidden'),
        {timeout: 3000}, LAYER).catch(() => null);
    }
    expect(await isLayerOpen()).toBe(false);
};

beforeAll(async () => {
    await lib.getBrowser('Admin', 'Anwendungen');
    await resetMarkdown();
});

afterAll(async () => {
    if (popup && !popup.isClosed()) {
        await popup.close();
    }
    await resetMarkdown();
    await lib.closeBrowser();
});

test('a struct with a map: the line breaks of markdown and an override of a model', async () => {
    await expectPuppeteer(page).toClick(`${APP} .x-grid3-row`, {
        text: 'Tinebase',
        timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')
    });
    await lib.waitForActionableButton(page, 'Einstellungen');
    const popupPromise = lib.getNewWindow();
    await expectPuppeteer(page).toClick(`${APP} .x-btn-text`, {text: 'Einstellungen'});
    popup = await popupPromise;

    // the default: the sub keys with their defaults
    await popup.waitForFunction(() => [...document.querySelectorAll('.x-grid3-col-value')]
        .some((cell) => cell.textContent.includes('Zeilenumbrüche: Ja')), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await openEditor();

    // the line breaks: on (instead of the default)
    await (await getLayerInput('Zeilenumbrüche:')).asElement().click();
    await clickListItem('Ja');

    // a row of the overrides: the model picked by a part of its name, on
    await lib.clickOnElementWithLabel(popup, `${LAYER} .x-btn-text`, 'Hinzufügen');
    // the editor of the new row focuses its field deferred - keys typed before that get lost
    await popup.waitForFunction((layer) => !!document.activeElement?.closest(`${layer} .x-grid-editor`),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, LAYER);
    await popup.keyboard.type('Document_Boilerplate');
    await clickListItem(`Sales › Textbaustein (${MODEL})`);
    // its value: a click into the cell edits it (the grid of the overrides edits with one click), a click into the field
    // opens its list. The selection completes the edit of the key: the grid renders the row again with its title
    await (await popup.waitForFunction((layer, model) => [...document.querySelectorAll(`${layer} .x-grid3-row`)]
        .find((row) => row.getBoundingClientRect().width > 0 && row.textContent.includes(`(${model})`))
        ?.querySelector('.x-grid3-col-value') || null,
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, LAYER, MODEL)).asElement().click();
    const valueInput = await popup.waitForFunction((layer) => [...document.querySelectorAll(`${layer} .x-grid-editor`)]
        .find((editor) => editor.getBoundingClientRect().width > 0 && getComputedStyle(editor).visibility !== 'hidden'
            && document.activeElement && editor.contains(document.activeElement))?.querySelector('input') || null,
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, LAYER);
    await valueInput.asElement().click();
    await clickListItem('Ja');
    await completeOverrideEdit();

    const waitForConfigGridLoads = await watchConfigGridLoads();
    await clickOkOfLayer();
    // a changed config asks to restart the application - not needed here
    await lib.answerMessageBox(popup, 'no', {title: 'Bestätigen'});
    await popup.waitForFunction((model) => [...document.querySelectorAll('.x-grid3-col-value')]
        .some((cell) => cell.textContent.includes(`${model} = Ja`)), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, MODEL);
    // the grid shows the value before the request saved it
    const saved = await (await global.page.waitForFunction(async () => {
        const appId = Tine.Tinebase.appMgr.get('Tinebase').id;
        const result = await Tine.Admin.searchConfigs([{field: 'application_id', operator: 'equals', value: appId}], {});
        const markdown = result.results.find((config) => config.name === 'markdown');
        return markdown?.source === 'DB' ? JSON.parse(markdown.value) : null;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY'), polling: 500})).jsonValue();
    expect(saved).toEqual({breaks: true, breaksOverrides: {[MODEL]: true}});

    // opened again: the form shows the config
    await waitForConfigGridLoads();
    await openEditor();
    expect(await (await getLayerInput('Zeilenumbrüche:')).evaluate((input) => input.value)).toBe('Ja');
    await popup.waitForFunction((layer, model) => [...document.querySelectorAll(`${layer} .x-grid3-row`)]
        .some((row) => row.offsetParent && row.textContent.includes(`(${model})`) && row.textContent.includes('Ja')),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, LAYER, MODEL);
    await lib.clickOnElementWithLabel(popup, `${LAYER} .x-btn-text`, 'Abbrechen');
});
