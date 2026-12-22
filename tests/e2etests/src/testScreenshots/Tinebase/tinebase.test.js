import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

beforeAll(async () => {
    //expect.setDefaultOptions({timeout: 1000});
    await lib.getBrowser('Adressbuch');
});

describe('mainScreen', () => {
    //let Apps = ['Admin', 'Adressbuch', 'Dateimanager', 'Kalender', 'Crm', 'Aufgaben', 'E-Mail', 'Sales', 'Human Resources', 'Zeiterfassung', 'Inventarisierung'];
    let Apps = [
        {text:'Admin', id:'admin'},
        {text:'Adressbuch', id:'addressbook'},
        {text:'Aufgaben', id:'tasks'},
        {text:'BeispielAnwendung', id:'exampleapplication'},
        {text:'Crm', id:'crm'},
        {text:'DFCom', id:'dfcom'},
        {text:'Dateimanager', id:'filemanager'},
        {text:'FAQ', id:'simplefaq'},
        {text:'E-Mail', id:'felamimail'},
        {text:'EventManager', id:'eventmanager'},
        {text:'Human Resources', id:'humanresources'},
        {text:'Inventarisierung', id:'inventory'},
        {text:'Kalender', id:'calendar'},
        {text:'Klassen', id:'courses'},
        {text:'Lesezeichen', id:'bookmarks'},
        {text:'Projekte', id:'projects'},
        {text:'Sales', id:'sales'},
        {text:'Stammdaten', id:'coredata'},
        {text:'Zeiterfassung', id:'timetracker'}
    ];
    // NOTE: the CI hung after an app was opened: the click on the menu button hit while the app was still loading, the
    //       menu didn't open and the wait for it (30 s default timeout) let the test run into its timeout - and the
    //       other tests of the file after it. openAppMenu() waits until the button isn't covered and retries.
    //       Apps that aren't installed are not in the menu: the test reads the apps of the menu once and opens only
    //       these (a failed click waited 10 s; closing the menu again with Escape didn't work in the CI).
    test('all apps', async () => {
        await lib.openAppMenu(page);
        const menuApps = await page.$$eval('.application-menu-item__text',
            (items) => items.filter((item) => item.offsetParent).map((item) => item.textContent.trim()));
        for (const [index, app] of Apps.filter((app) => menuApps.includes(app.text)).entries()) {
            // the click on an app closes the menu
            if (index > 0) {
                await lib.openAppMenu(page);
            }
            await lib.clickOnElementWithLabel(page, '.application-menu-item__text', app.text);
            await page.waitForSelector(`#tine-docked-app-${app.id}`, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
        }
        await expectPuppeteer(page).toClick('#tine-docked-app-addressbook');
        await page.waitForSelector('.tine-bar__active-app' , {text: 'Adressbuch'});
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/1_standardbedienhinweise_alle_reiter.png'});
    // NOTE: opens 19 apps - 25 seconds in the CI, the default timeout (60 seconds) is tight on a busy runner
    }, 120000);
});

describe('usersettings', () => {
    let newPage;

    // the item "Einstellungen" of the account menu, the menu opened if it is closed
    const getSettingsItem = async () => {
        const isOpen = await page.$$eval('.main-menu-item', (items) => items.some((item) => item.offsetParent
            && item.textContent.includes('Einstellungen')));
        if (!isOpen) {
            await page.click('.account-user-avatar');
        }
        return expectPuppeteer(page).toMatchElement('.main-menu-item', {text: 'Einstellungen', visible: true});
    };

    test('open usersettings', async () => {
        await new Promise(r => setTimeout(r, 2000));
        await page.click('.account-user-avatar');
        await new Promise(r => setTimeout(r, 2000));
        const settings = await expectPuppeteer(page).toMatchElement('.main-menu-item', {text: 'Einstellungen', visible: true});
        await settings.hover();
        await lib.makeScreenshot(
            page, {path: 'screenshots/Benutzereinstellungen/1_benutzereinstellungen_link.png',
            clip: {x: 1000, y: 0, width: 1366 - 1000, height: 100}}
        );
    });
    test('usersettings', async () => {
        // the item is looked up again: the menu may have closed since the test before (e.g. a notification took the
        // focus) - the item kept from there wasn't clickable then ("Node is either not clickable or not an Element")
        const settings = await getSettingsItem();
        const newPagePromise = lib.getNewWindow();
        await settings.click();
        newPage = await newPagePromise;
        await new Promise(r => setTimeout(r, 5000));
        await lib.makeScreenshot(newPage, {path: 'screenshots/Benutzereinstellungen/2_benutzereinstellungen_generelle_einstellungen.png'});
    });

    test('appsettings', async () => {
        await getSettingScreenshots(newPage, 'Mein Profil', '4_benutzereinstellungen_profil');
        await getSettingScreenshots(newPage, 'ActiveSync', '5_benutzereinstellungen_activesync');
        await getSettingScreenshots(newPage, 'Zeiterfassung', '6_benutzereinstellungen_zeiterfassung');
        await getSettingScreenshots(newPage, 'Inventarisierung', '7_benutzereinstellungen_inventar');
        await getSettingScreenshots(newPage, 'E-Mail', '9_benutzereinstellungen_email');
        await getSettingScreenshots(newPage, 'Crm', '10_benutzereinstellungen_crm');
        await getSettingScreenshots(newPage, 'Kalender', '11_benutzereinstellungen_kalender');
        await getSettingScreenshots(newPage, 'Adressbuch', '12_benutzereinstellungen_adressbuch');
        await getSettingScreenshots(newPage, 'Aufgaben', '8_benutzereinstellungen_aufgaben');
    });


    test('admin mode', async () => {
        await expectPuppeteer(newPage).toClick('span', {text: 'Generelle Einstellungen'});
        await new Promise(r => setTimeout(r, 2000));
        await newPage.click('.x-btn-image.action_adminMode');
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(newPage, {path: 'screenshots/Benutzereinstellungen/3_benutzereinstellungen_generelle_einstellungen_adminmodus.png'});
        await expectPuppeteer(newPage).toClick('button', {text: 'Abbrechen'});
    });
});

afterAll(async () => {
    global.browser.close();
});

async function getSettingScreenshots(newPage, text, screenName) {
    await expectPuppeteer(newPage).toClick('span', {text: text});
    await new Promise(r => setTimeout(r, 1000));
    await lib.makeScreenshot(newPage, {path: 'screenshots/Benutzereinstellungen/' + screenName + '.png'});
}
