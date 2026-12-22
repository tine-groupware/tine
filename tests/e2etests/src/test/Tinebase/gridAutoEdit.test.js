import lib from '../../lib/browser.js';

// grids with clicksToEdit 'auto' (Ext.grid.EditorGridPanel) start the editor with a click on the selected row - like the
// file managers of the desktop, only if the grid has the focus already and no key is pressed right after the click
// (e.g. space for the preview of a file). Here with the title of a task in the grid of the Tasks app.
const APP = '.t-app-tasks';
const SUMMARY = `E2E grid auto edit ${Math.round(Math.random() * 10000000)}`;
const QUICK_FILTER = `${APP} input.x-form-search-trigger`;
const EDITOR = `${APP} .x-grid-editor input`;

let taskId = null;

const timeout = () => lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY');

// the title cell of the task of this test (other tests add tasks meanwhile) - looked up for every click, the grid may
// render its rows again meanwhile
const getSummaryCell = async () => (await global.page.waitForFunction((app, summary) =>
    [...document.querySelectorAll(`${app} .x-grid3-row .x-grid3-col-summary`)]
        .find((el) => el.offsetParent && el.textContent.trim() === summary), {timeout: timeout()}, APP, SUMMARY)).asElement();

const clickSummary = async () => (await getSummaryCell()).click();

const waitForSelected = () => global.page.waitForFunction((app, summary) =>
    [...document.querySelectorAll(`${app} .x-grid3-row-selected .x-grid3-col-summary`)]
        .some((el) => el.offsetParent && el.textContent.trim() === summary), {timeout: timeout()}, APP, SUMMARY);

// the editor starts 300ms after the click (Ext.grid.EditorGridPanel.startEditingIf): null if it doesn't show up in time
const waitForEditor = (ms) => global.page.waitForSelector(EDITOR, {visible: true, timeout: ms}).catch(() => null);

beforeAll(async () => {
    await lib.getBrowser('Aufgaben');
    taskId = await global.page.evaluate(async (summary) => (await Tine.Tasks.saveTask({summary})).id, SUMMARY);

    // only the task of this test in the grid (the app loads its grid first - keys typed meanwhile get lost)
    await lib.waitForAppReady(global.page);
    await lib.formFillInputField(global.page, {selector: QUICK_FILTER, value: SUMMARY});
    // enter in the field starts the search
    await (await global.page.$(QUICK_FILTER)).press('Enter');
    await lib.waitForAppReady(global.page);
});

afterAll(async () => {
    if (taskId) {
        await global.page.evaluate((id) => Tine.Tasks.deleteTasks([id]), taskId);
    }
    await lib.closeBrowser();
});

describe('Start of the inline editor of grids', () => {
    test('a click on the selected row edits only if the grid has the focus', async () => {
        // the first click selects the task (a click on a row that wasn't selected never edits)
        await clickSummary();
        await waitForSelected();
        expect(await waitForEditor(1000)).toBeNull();

        // the focus is somewhere else: the click on the selected task only brings the focus back into the grid
        await global.page.click(QUICK_FILTER);
        await clickSummary();
        expect(await waitForEditor(1000)).toBeNull();

        // the next click edits
        await clickSummary();
        expect(await waitForEditor(timeout())).not.toBeNull();
        await global.page.keyboard.press('Escape');
        await lib.waitForElement(global.page, EDITOR, {hidden: true});
    });

    test('a key pressed right after the click is no edit click', async () => {
        await waitForSelected();
        // the grid has the focus (the cancelled editor gives it back): a click and a key within the 300ms before the
        // editor starts, like space for the preview of a selected file. A browser under load may handle the click and
        // the key further apart - then the editor starts rightly, the try doesn't count: cancel it, try again. The
        // page measures when it handles them: the time of the test process doesn't tell (the key may wait in the
        // browser while the timer of the editor runs out)
        let editor;
        let inTime = false;
        for (let attempt = 1; attempt <= 5; attempt++) {
            const cell = await getSummaryCell();
            const times = await global.page.evaluateHandle(() => {
                const times = {};
                document.addEventListener('click', () => { times.click = performance.now(); }, {capture: true, once: true});
                document.addEventListener('keydown', () => { times.key = performance.now(); }, {capture: true, once: true});
                return times;
            });
            await cell.click();
            // ' ' instead of 'Space': Firefox (WebDriver BiDi) knows the key by its value only
            await global.page.keyboard.press(' ');
            editor = await waitForEditor(1000);
            inTime = await times.evaluate((times) => times.key - times.click < 250);
            if (inTime || !editor) break;
            await global.page.keyboard.press('Escape');
            await lib.waitForElement(global.page, EDITOR, {hidden: true});
        }
        // an editor after a key in time is the bug - after a key too late in all tries the test couldn't try
        expect(editor && !inTime ? 'the browser handled the key too late in all tries' : '').toBe('');
        expect(editor).toBeNull();

        const summary = await global.page.evaluate(async (id) => (await Tine.Tasks.getTask(id)).summary, taskId);
        expect(summary).toBe(SUMMARY);
    });
});
