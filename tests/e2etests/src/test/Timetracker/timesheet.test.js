import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

// TODO: Create a dummy time account in the test setup, use it for testing instead of relying on existing data, and delete it again.

beforeAll(async () => {
    await lib.getBrowser('Zeiterfassung', 'Stundenzettel');
});

describe('Create and delete time sheet', () => {
    const testDescription = 'test description ' + Math.round(Math.random() * 10000000);
    let popupWindow = null;

    test('Open dialog', async () => {
        popupWindow = await lib.getEditDialog('Stundenzettel hinzufügen', global.page, {selector: '.t-app-timetracker .tine-mainscreen-centerpanel-north .x-btn-text'});
        await expectPuppeteer(popupWindow).toMatchElement('span.x-tab-strip-text', {text: 'Stundenzettel'});
    });

    test('Select time account', async() => {
        await lib.formFillComboField(popupWindow, {selector: 'input[name="timeaccount_id"]', inputValue: 'test', itemValue: '1 - Test Timeaccount 1'});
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
        // Refresh grid and compare the values.
        await lib.refreshGridAndWaitForReady(global.page, '.t-app-timetracker');
        await expectPuppeteer(global.page).toMatchElement('.t-app-timetracker div.x-grid3-col-timeaccount_id', {text: '1 - Test Timeaccount 1', visible: true});
        await expectPuppeteer(global.page).toMatchElement('.t-app-timetracker div.x-grid3-col-description', {text: testDescription, visible: true});
        await expectPuppeteer(global.page).toMatchElement('.t-app-timetracker div.x-grid3-col-duration span.duration-renderer-medium', {text: '3 Stunden, 30 Minuten'});
        await expectPuppeteer(global.page).toMatchElement('.t-app-timetracker div.x-grid3-col-duration span.duration-renderer-small', {text: '3:30'});
        await expectPuppeteer(global.page).toMatchElement('.t-app-timetracker div.x-grid3-col-accounting_time span.duration-renderer-medium', {text: '3 Stunden, 30 Minuten'});
    });

    test('Delete and confirm', async() => {
        // Select the entry and press Delete key.
        await selectOnlyRowForDelete(testDescription);
        await global.page.keyboard.press('Delete');

        await verifyGridPanelDeleteRecordsWorks();

        // Wait for modal confirmation dialog to appear, click on "Ja" and wait until the dialog disappears.
        try {
            await lib.answerMessageBox(global.page, 'yes');
        } catch (err) {
            // tell why the Delete key did nothing (CI only failures)
            err.message += ` - grid state: ${JSON.stringify(await getDeleteState())}`;
            throw err;
        }

        // Refresh grid and check for absence of the entry.
        await lib.refreshGridAndWaitForReady(global.page, '.t-app-timetracker');
        await expectPuppeteer(global.page).not.toMatchElement('.t-app-timetracker div.x-grid3-col-description', {text: testDescription});
    });
});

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
 *       the row before - another row or nothing gets selected. Selecting and deleting another row deletes a time
 *       sheet of someone else (e.g. demo data), so the selection is checked and the row clicked again otherwise.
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

async function verifyGridPanelDeleteRecordsWorks() {
    // Wait for the confirmation modal to open (ensures the selected records are captured before the reload below).
    await global.page.waitForSelector('.modal.vue-message-box', {visible: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

    // Regression guard: simulate the broadcast-leak grid reload that detaches the selected record
    // before deleting is confirmed (guards the GridPanel.deleteRecords scope fix).
    const markerSet = await global.page.evaluate(() => {
        window.__e2eReloadMarker = document.querySelector('.t-app-timetracker .x-grid3-row-selected');
        window.postal.publish({channel: 'recordchange', topic: 'Timetracker.Timesheet.bulk', data: []});
        return !!window.__e2eReloadMarker;
    });
    if (!markerSet) {
        throw new Error('Regression guard: no selected row found to mark for reload');
    }
    // Wait until the grid re-rendered (old row node removed), proving the record was detached.
    await global.page.waitForFunction(() => {
        return window.__e2eReloadMarker && !document.contains(window.__e2eReloadMarker);
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
}

afterAll(async () => {
    await lib.closeBrowser();
});
