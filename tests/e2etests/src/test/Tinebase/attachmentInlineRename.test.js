import lib from '../../lib/browser.js';

// the attachments of a record can be renamed inline like files in the Filemanager (Tine.Filemanager.NodeNameEditorPlugin):
// a click on the name of the selected attachment starts the editor, the name is selected without its extension, names
// with characters that are not allowed in file names are refused. Here with the attachment of a task.
const APP = '.t-app-tasks';
const SUMMARY = `E2E attachment rename ${Math.round(Math.random() * 10000000)}`;

let taskId = null;

const timeout = () => lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY');

// opens the task of this test with a double click on it in the grid - filtered by its title, as other tests add
// tasks meanwhile
const openTask = async () => {
    const quickFilter = `${APP} input.x-form-search-trigger`;
    await lib.formFillInputField(global.page, {selector: quickFilter, value: SUMMARY});
    // enter in the field starts the search
    await (await global.page.$(quickFilter)).press('Enter');
    await lib.waitForAppReady(global.page);
    const dialog = await lib.getEditDialog(SUMMARY, global.page,
        {selector: `${APP} .x-grid3-cell-inner`, clickCount: 2, timeout: timeout()});

    // the tab title shows the number of attachments, e.g. "Anhänge (1)"
    const tab = await dialog.waitForFunction(() => [...document.querySelectorAll('.x-tab-strip-text')]
        .find((el) => el.offsetParent && el.textContent.trim().startsWith('Anhänge')), {timeout: timeout()});
    await tab.asElement().click();
    await dialog.waitForSelector('.x-grid3-hd-created_by', {visible: true, timeout: timeout()});
    return dialog;
};

// the row of an attachment in the attachments grid (the grid with the column "created by")
const getRow = async (dialog, name) => (await dialog.waitForFunction((fileName) => {
    const grid = [...document.querySelectorAll('.x-grid-panel')]
        .find((el) => el.offsetParent && el.querySelector('.x-grid3-hd-created_by'));
    return [...(grid?.querySelectorAll('.x-grid3-row') ?? [])]
        .find((row) => row.querySelector('.x-grid3-col-name')?.textContent.trim() === fileName);
}, {timeout: timeout()}, name)).asElement();

// like a user: the first click selects the attachment (here on its size, which isn't editable), a later click on the
// name of the selected attachment starts the editor. A click within 300ms after the selection changed counts as part
// of a double click, which opens the preview (Ext.grid.EditorGridPanel.startEditingIf) - so click again until the
// editor shows, the clicks on the selected attachment don't change the selection. The row is looked up for every click,
// the grid may render it again meanwhile
const startRename = async (dialog, name) => {
    const row = await getRow(dialog, name);
    await (await row.$('.x-grid3-col-size')).click();
    await dialog.waitForFunction((fileName) => [...document.querySelectorAll('.x-grid3-row-selected .x-grid3-col-name')]
        .some((el) => el.offsetParent && el.textContent.trim() === fileName), {timeout: timeout()}, name);
    const deadline = Date.now() + timeout();
    let input = null;
    while (!input && Date.now() < deadline) {
        await (await (await getRow(dialog, name)).$('.x-grid3-col-name')).click();
        input = await dialog.waitForSelector('.x-grid-editor input', {visible: true, timeout: 1000}).catch(() => null);
    }
    expect(input).not.toBeNull();
    // the editor focuses its field deferred - keys typed before that get lost
    await dialog.waitForFunction((el) => document.activeElement === el, {timeout: timeout()}, input);
    // what the editor shows and which part of it is selected (typing replaces it)
    return input.evaluate((el) => ({
        value: el.value,
        selected: el.value.substring(el.selectionStart, el.selectionEnd),
    }));
};

// types over the selected name (without extension) and confirms with enter - no formFillInputField here, it would
// replace the whole value including the extension, which is kept like in a file manager of the desktop
const typeName = async (dialog, name) => {
    await dialog.keyboard.type(name);
    await dialog.keyboard.press('Enter');
};

const getSavedAttachmentNames = () => global.page.evaluate(async (id) => {
    const task = await Tine.Tasks.getTask(id);
    return (task.attachments ?? []).map((attachment) => attachment.name);
}, taskId);

beforeAll(async () => {
    await lib.getBrowser('Aufgaben');
    // test data: a task with an attachment (the file is uploaded as temp file, the task takes it over when saved)
    taskId = await global.page.evaluate(async (summary) => {
        const upload = new Ext.ux.file.Upload({
            file: new File(['attachment of the e2e test attachmentInlineRename'], 'attachment.txt', {type: 'text/plain'}),
        });
        upload.upload();
        await upload.promise;
        const task = await Tine.Tasks.saveTask({
            summary,
            attachments: [{name: 'attachment.txt', tempFile: upload.fileRecord.get('tempFile')}],
        });
        return task.id;
    }, SUMMARY);
});

afterAll(async () => {
    if (taskId) {
        await global.page.evaluate((id) => Tine.Tasks.deleteTasks([id]), taskId);
    }
    await lib.closeBrowser();
});

describe('Rename attachments inline', () => {
    test('the name is edited in the grid, the extension stays', async () => {
        expect(await getSavedAttachmentNames()).toEqual(['attachment.txt']);
        const dialog = await openTask();

        expect(await startRename(dialog, 'attachment.txt')).toEqual({value: 'attachment.txt', selected: 'attachment'});
        await typeName(dialog, 'renamed attachment');
        await lib.waitForElement(dialog, '.x-grid-editor input', {hidden: true});
        await getRow(dialog, 'renamed attachment.txt');

        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Ok');
        expect(await getSavedAttachmentNames()).toEqual(['renamed attachment.txt']);
    });

    test('a name with a character not allowed in file names is refused', async () => {
        const dialog = await openTask();

        await startRename(dialog, 'renamed attachment.txt');
        await typeName(dialog, 'a/b');
        await lib.answerMessageBox(dialog, 'ok');
        // the attachment keeps its name
        await getRow(dialog, 'renamed attachment.txt');

        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Ok');
        expect(await getSavedAttachmentNames()).toEqual(['renamed attachment.txt']);
    });
});
