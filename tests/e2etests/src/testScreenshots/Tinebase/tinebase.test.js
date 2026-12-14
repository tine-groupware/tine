const expect = require('expect-puppeteer');
const lib = require('../../lib/browser');
require('dotenv').config();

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
    const menuButton = '.action_menu.application-menu-btn';

    // opens the app menu: waits until its button isn't covered (e.g. by the loading mask of an app), clicks it and
    // waits for the menu items; retries - like lib.openAppMenu() of 2026.11
    const openAppMenu = async (attempts = 4) => {
        for (let i = 1; i <= attempts; i++) {
            const unblocked = await page.evaluate((selector) => {
                const el = document.querySelector(selector);
                if (!el) return false;
                const r = el.getBoundingClientRect();
                const top = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
                return !!top && (top === el || el.contains(top));
            }, menuButton);
            if (unblocked) {
                await expect(page).toClick(menuButton);
                try {
                    await page.waitForSelector('.application-menu-item', {visible: true, timeout: 10000});
                    return;
                } catch (e) {
                    console.warn('openAppMenu: menu did not open (attempt ' + i + ')');
                }
            } else {
                console.warn('openAppMenu: menu button still blocked (attempt ' + i + ')');
            }
            await page.keyboard.press('Escape').catch(() => {});
            await page.waitForTimeout(500);
        }
        throw new Error('openAppMenu: could not open the application menu');
    };

    // NOTE: the CI hung after an app was opened: the click on the menu button hit while the app was still loading, the
    //       menu didn't open and the wait for it (30 s default timeout) let the test run into its timeout - and the
    //       other tests of the file after it. openAppMenu() waits until the button isn't covered and retries.
    //       Apps that aren't installed are not in the menu: the test reads the apps of the menu once and opens only
    //       these (a failed click waited 10 s; closing the menu again with Escape didn't work in the CI).
    test('all apps', async () => {
        await page.waitForSelector(menuButton);
        await openAppMenu();
        const menuApps = await page.$$eval('.application-menu-item__text',
            (items) => items.filter((item) => item.offsetParent).map((item) => item.textContent.trim()));
        for (const [index, app] of Apps.filter((app) => menuApps.includes(app.text)).entries()) {
            // the click on an app closes the menu
            if (index > 0) {
                await openAppMenu();
            }
            await expect(page).toClick('.application-menu-item__text', {text: app.text});
            await page.waitForSelector('#tine-docked-app-' + app.id, {timeout: 30000});
        }
        await expect(page).toClick('#tine-docked-app-addressbook');
        await page.waitForSelector('.tine-bar__active-app' , {text: 'Adressbuch'});
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/1_standardbedienhinweise_alle_reiter.png'});
    // NOTE: opens up to 19 apps - 19 seconds in the CI, the default timeout (60 seconds) is tight on a busy runner
    }, 120000);
});

describe('usersettings', () => {
    let newPage;
    let settings;
    test('open usersettings', async () => {
        await page.waitForTimeout(2000);
        await page.click('.account-user-avatar');
        await page.waitForTimeout(2000);
        settings = await expect(page).toMatchElement('.main-menu-item.px-3.py-1.d-flex.align-items-center.pe-5 .ms-2', {text: 'Einstellungen', visible: true});
        await settings.hover();
        await lib.makeScreenshot(
            page, {path: 'screenshots/Benutzereinstellungen/1_benutzereinstellungen_link.png',
            clip: {x: 1000, y: 0, width: 1366 - 1000, height: 100}}
        );
    });
    test('usersettings', async () => {
        newPage = lib.getNewWindow();
        await settings.click();
        newPage = await newPage;
        await newPage.waitForTimeout(5000);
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
        await expect(newPage).toClick('span', {text: 'Generelle Einstellungen'});
        await newPage.waitForTimeout(2000);
        await newPage.click('.x-btn-image.action_adminMode');
        await newPage.waitForTimeout(2000);
        await lib.makeScreenshot(newPage, {path: 'screenshots/Benutzereinstellungen/3_benutzereinstellungen_generelle_einstellungen_adminmodus.png'});
        await expect(newPage).toClick('button', {text: 'Abbrechen'});
    });
});

afterAll(async () => {
    browser.close();
});

async function getSettingScreenshots(newPage, text, screenName) {
    await expect(newPage).toClick('span', {text: text});
    await newPage.waitForTimeout(1000);
    await lib.makeScreenshot(newPage, {path: 'screenshots/Benutzereinstellungen/' + screenName + '.png'});
}
