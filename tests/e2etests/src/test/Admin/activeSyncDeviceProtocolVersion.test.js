import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

const APP = '.t-app-admin';

// The ActiveSync demo data has devices. The test changes the protocol version of one of them and restores it in
// afterAll - no other test uses the ActiveSync devices.
let device = null;

beforeAll(async () => {
    await lib.getBrowser('Admin', 'ActiveSync Geräte');
    device = await global.page.evaluate(async () => {
        const result = await Tine.ActiveSync.searchSyncDevices([], {sort: 'deviceid', dir: 'ASC', limit: 1});
        const record = result.results[0];
        return record ? {id: record.id, deviceid: record.deviceid, maxProtocolVersion: record.max_protocol_version || ''} : null;
    });
    if (!device) {
        throw new Error('no ActiveSync device found - the test needs the demo data of ActiveSync');
    }
});

afterAll(async () => {
    await (device && global.page?.evaluate(async (data) => {
        const record = await Tine.ActiveSync.getSyncDevice(data.id);
        record.max_protocol_version = data.maxProtocolVersion;
        record.owner_id = record.owner_id?.accountId ?? record.owner_id;
        await Tine.ActiveSync.saveSyncDevice(record);
    }, device).catch((err) => console.warn(`restoring the protocol version of device ${device.deviceid} failed: ${err.message ?? err}`)));
    await lib.closeBrowser();
});

/**
 * the text of the protocol version column in the row of the device
 */
const getGridProtocolVersion = () => global.page.evaluate((app, deviceid) => {
    const row = Array.from(document.querySelectorAll(`${app} .x-grid3-row`))
        .find((el) => el.querySelector('.x-grid3-col-deviceid')?.textContent.trim() === deviceid);
    return row ? row.querySelector('.x-grid3-col-max_protocol_version').textContent.replace(/\s+/g, ' ').trim() : null;
}, APP, device.deviceid);

describe('protocol version of an ActiveSync device', () => {
    let popupWindow = null;

    test('the device uses the default', async () => {
        // a device without a version of its own shows the default of the config (14.1 if not configured)
        expect(await getGridProtocolVersion()).toMatch(/^Standard \(1[46]\.[01]\)$/);
    });

    test('open the device', async () => {
        popupWindow = await lib.getEditDialog(device.deviceid, global.page,
            {selector: `${APP} .x-grid3-col-deviceid`, clickCount: 2});
        await lib.assertFormInputValue(popupWindow, 'input[name="max_protocol_version"]',
            await getGridProtocolVersion());
    });

    test('allow 16.1 for the device', async () => {
        // The combo isn't editable (no typing), a click into the field opens its list.
        await lib.clickOnElement(popupWindow, 'input[name="max_protocol_version"]');
        await expectPuppeteer(popupWindow).toClick('.x-combo-list-item', {text: '16.1 (Vorschau)'});
        await lib.assertFormInputValue(popupWindow, 'input[name="max_protocol_version"]', '16.1 (Vorschau)');

        await lib.clickOnElementWaitPageClosed(popupWindow, 'button', 'Ok');
    });

    test('the grid and the server have the new version', async () => {
        await global.page.waitForFunction((app, deviceid) => {
            const row = Array.from(document.querySelectorAll(`${app} .x-grid3-row`))
                .find((el) => el.querySelector('.x-grid3-col-deviceid')?.textContent.trim() === deviceid);
            return row?.querySelector('.x-grid3-col-max_protocol_version').textContent.trim() === '16.1 (Vorschau)';
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, APP, device.deviceid);

        expect(await global.page.evaluate(async (id) => (await Tine.ActiveSync.getSyncDevice(id)).max_protocol_version,
            device.id)).toBe('16.1');
    });
});
