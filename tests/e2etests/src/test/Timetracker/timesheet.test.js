import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

const APP = '.t-app-timetracker';
const RANDOM = Math.round(Math.random() * 10000000);
const testDescription = `test description ${RANDOM}`;

// The test books on its own time account, so it doesn't need demo data. Number and title are unique, so the time
// account combo of the dialog offers only this one when the number is typed.
const TIMEACCOUNT = {number: `e2e-${RANDOM}`, title: `e2e time account ${RANDOM}`};
const TIMEACCOUNT_LABEL = `${TIMEACCOUNT.number} - ${TIMEACCOUNT.title}`;
let timeaccountId = null;

beforeAll(async () => {
    await lib.getBrowser('Zeiterfassung', 'Stundenzettel');
    timeaccountId = await global.page.evaluate(async (timeaccount) => (await Tine.Timetracker.saveTimeaccount(timeaccount)).id, TIMEACCOUNT);
});

afterAll(async () => {
    // A test that failed before deleting its time sheet leaves it on the time account. The server refuses to delete a
    // time account with time sheets without a confirmation, so delete them first.
    await (timeaccountId && global.page?.evaluate(async (id) => {
        const timesheets = await Tine.Timetracker.searchTimesheets([{field: 'timeaccount_id', operator: 'equals', value: id}], {});
        if (timesheets.results.length) {
            await Tine.Timetracker.deleteTimesheets(timesheets.results.map((timesheet) => timesheet.id));
        }
        await Tine.Timetracker.deleteTimeaccounts([id]);
    }, timeaccountId).catch((err) => console.warn(`cleanup of time account ${TIMEACCOUNT.number} failed: ${err.message ?? err}`)));
    await lib.closeBrowser();
});

describe('Create and delete time sheet', () => {
    let popupWindow = null;

    test('Open dialog', async () => {
        popupWindow = await lib.getEditDialog('Stundenzettel hinzufügen', global.page, {selector: '.t-app-timetracker .tine-mainscreen-centerpanel-north .x-btn-text'});
        await expectPuppeteer(popupWindow).toMatchElement('span.x-tab-strip-text', {text: 'Stundenzettel'});
    });

    test('Select time account', async() => {
        await lib.formFillComboField(popupWindow, {selector: 'input[name="timeaccount_id"]', inputValue: TIMEACCOUNT.number, itemValue: TIMEACCOUNT_LABEL});
    });

    test('Enter duration and end time', async() => {
        // Invalid duration first, see if validation works properly.
        await lib.formFillInputField(popupWindow, {selector: 'input[name="duration"]', value: 'abcdef', expectedValue: '00:00', typingDelay: 100});

        // Try different duration formats for 3h 30m.
        for (const val of ['03:30', '3:30', '3.5', '3,5']) {
            await lib.formFillInputField(popupWindow, {selector: 'input[name="duration"]', value: val, expectedValue: '03:30', typingDelay: 100});
        }

        // Try different time formats for 8:30.
        for (const val of ['08:30', '8:30', '830']) {
            await lib.formFillInputField(popupWindow, {selector: 'input[name="start_time"]', value: val, expectedValue: '08:30'});
        }

        // Check if the current username is correct.
        const currentUser = await lib.getCurrentUser(popupWindow);
        expect(await popupWindow.evaluate(() => document.querySelector('input[name=account_id]').value)).toEqual(currentUser.accountDisplayName);
    });

    test('Enter description', async () => {
        await lib.formFillInputField(popupWindow, {selector: '[name="description"]', value: testDescription});
    });

    test('Confirm', async() => {
        await lib.clickOnElementWaitPageClosed(popupWindow, 'button', 'Ok');
    });

    test('Check values in the grid', async() => {
        // Show only the time sheet of the test: the grid has time sheets of other users and tests too, and the new
        // one may not be on the first page. The quick filter reloads the grid and waits for its load.
        await lib.setQuickFilter(global.page, APP, testDescription);
        expect(await getRowValues(testDescription)).toEqual({
            timeaccount: TIMEACCOUNT_LABEL,
            duration: '3 Stunden, 30 Minuten',
            durationShort: '3:30',
            accountingTime: '3 Stunden, 30 Minuten',
        });
    });

    test('Delete and confirm', async() => {
        // Select the entry and press Delete key.
        await selectOnlyRowForDelete(testDescription);
        await global.page.keyboard.press('Delete');

        await verifyGridPanelDeleteRecordsWorks(testDescription);

        // Wait for modal confirmation dialog to appear, click on "Ja" and wait until the dialog disappears.
        try {
            await lib.answerMessageBox(global.page, 'yes');
        } catch (err) {
            // tell why the Delete key did nothing (CI only failures)
            err.message += ` - grid state: ${JSON.stringify(await getDeleteState())}`;
            throw err;
        }

        // Refresh grid and check for absence of the entry.
        await lib.refreshGridAndWaitForReady(global.page, APP);
        await expectPuppeteer(global.page).not.toMatchElement('.t-app-timetracker div.x-grid3-col-description', {text: testDescription});

        // Clear the quick filter, so a shared debug browser shows all time sheets again.
        await lib.setQuickFilter(global.page, APP, '');
    });
});

/**
 * The cell texts of the grid row with the given description (whitespace-normalized). Waits for the row, the grid
 * may still render it.
 *
 * @param {String} description
 */
async function getRowValues(description) {
    const handle = await global.page.waitForFunction((selector, text) => {
        const row = Array.from(document.querySelectorAll(selector))
            .find((cell) => cell.textContent.replace(/\s+/g, ' ').trim() === text)?.closest('.x-grid3-row');
        if (!row) {
            return null;
        }
        const cellText = (sel) => (row.querySelector(sel)?.textContent ?? '').replace(/\s+/g, ' ').trim();
        return {
            timeaccount: cellText('.x-grid3-col-timeaccount_id'),
            duration: cellText('.x-grid3-col-duration span.duration-renderer-medium'),
            durationShort: cellText('.x-grid3-col-duration span.duration-renderer-small'),
            accountingTime: cellText('.x-grid3-col-accounting_time span.duration-renderer-medium'),
        };
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, descriptionSelector, description);
    return handle.jsonValue();
}

const deleteButtonSelector = '.t-app-timetracker .tine-mainscreen-centerpanel-north .x-btn-image.action_delete';
const descriptionSelector = '.t-app-timetracker div.x-grid3-col-description';

/**
 * descriptions of the selected rows
 */
function getSelectedDescriptions() {
    return global.page.evaluate(() => Array.from(document.querySelectorAll('.t-app-timetracker .x-grid3-row-selected'))
        .map((row) => (row.querySelector('.x-grid3-col-description')?.textContent || '').replace(/\s+/g, ' ').trim()));
}

/**
 * selects the row with the given description (only this row) and waits until it can be deleted
 *
 * NOTE: the rows of a day have no fixed order (sorted by date only) and the grid can be reloaded between looking up
 *       the row and the click (e.g. by the notification of the own change). The click then hits the coordinates of
 *       the row before - another row or nothing gets selected. Selecting and deleting another row would delete a
 *       time sheet of someone else (the quick filter of the test hides the others, the check stays as a safeguard),
 *       so the selection is checked and the row clicked again otherwise.
 * NOTE: the delete action is disabled while the grid (re)loads (GridPanel.onStoreBeforeload), the row still looks
 *       selected then and the Delete key does nothing. Like a user, press it when the delete button is enabled.
 *
 * @param {String} description
 */
async function selectOnlyRowForDelete(description) {
    const timeout = lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    const deadline = Date.now() + timeout;
    for (;;) {
        const remaining = deadline - Date.now();
        if (remaining <= 0) {
            throw new Error(`row "${description}" not selected after ${timeout}ms - grid state: ${JSON.stringify(await getDeleteState())}`);
        }
        await lib.clickOnElementWithLabel(global.page, descriptionSelector, description, {timeout: remaining});
        try {
            await waitForDeleteButtonEnabled(Math.min(2000, Math.max(deadline - Date.now(), 1)));
            if (JSON.stringify(await getSelectedDescriptions()) === JSON.stringify([description])) {
                return;
            }
        } catch (err) {
            // grid (re)loads - click again
        }
    }
}

function getDeleteState() {
    return global.page.evaluate((selector) => {
        const button = document.querySelector(selector);
        return {
            deleteButton: button ? !button.closest('.x-item-disabled') : 'not found',
            selectedRows: Array.from(document.querySelectorAll('.t-app-timetracker .x-grid3-row-selected'))
                .map((row) => (row.querySelector('.x-grid3-col-description')?.textContent || '').trim()),
            focus: document.activeElement ? `${document.activeElement.tagName}.${document.activeElement.className}` : null,
        };
    }, deleteButtonSelector);
}

async function waitForDeleteButtonEnabled(timeout = lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')) {
    try {
        await global.page.waitForFunction((selector) => {
            const button = document.querySelector(selector);
            return button && !button.closest('.x-item-disabled');
        }, {timeout}, deleteButtonSelector);
    } catch (err) {
        err.message = `delete button not enabled - grid state: ${JSON.stringify(await getDeleteState())}`;
        throw err;
    }
}

/**
 * Regression guard for the GridPanel.deleteRecords scope fix: the grid reloads while the confirmation is open (like
 * the reload by a broadcast of a change), which detaches the records of the rows - the confirmed delete must still
 * delete the record selected before.
 *
 * NOTE: the row of the record is the marker, not the selected row: a reload of the grid before (e.g. by the broadcast
 *       of the own change) may have cleared the selection already - in the CI the confirmation was open then, but no
 *       row was selected any more ("no selected row found to mark for reload").
 *
 * @param {String} description - of the time sheet to delete
 */
async function verifyGridPanelDeleteRecordsWorks(description) {
    // Wait for the confirmation modal to open (ensures the selected records are captured before the reload below).
    await global.page.waitForSelector('.modal.vue-message-box', {visible: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

    // the row of the record may be re-rendered by a reload that is still running
    const row = await global.page.waitForFunction((selector, text) => Array.from(document.querySelectorAll(selector))
        .find((cell) => cell.textContent.replace(/\s+/g, ' ').trim() === text)?.closest('.x-grid3-row') || null,
    {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, descriptionSelector, description);
    await global.page.evaluate((marker) => {
        window.__e2eReloadMarker = marker;
        window.postal.publish({channel: 'recordchange', topic: 'Timetracker.Timesheet.bulk', data: []});
    }, row);
    // Wait until the grid re-rendered (old row node removed), proving the record was detached.
    await global.page.waitForFunction(() => {
        return window.__e2eReloadMarker && !document.contains(window.__e2eReloadMarker);
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
}
