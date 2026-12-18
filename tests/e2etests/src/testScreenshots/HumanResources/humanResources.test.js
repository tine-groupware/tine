import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

beforeAll(async () => {
    //expect.setDefaultOptions({timeout: 1000});
    await lib.getBrowser('Human Resources');
    // modules
    await lib.makeScreenshot(
        page, {path: 'screenshots/HumanResources/1_humanresources_module.png',
        clipTo: '.t-app-humanresources .tine-mainscreen-centerpanel-west-modules'}
    )
});

describe('MainScreen', () => {

});

describe.skip('employee', () => {
    let newPage;
    test('open EditDialog', async () => {
        await expect(page).toClick('.tine-mainscreen-centerpanel-west span', {text: 'Mitarbeitende'});
        var [button] = await lib.getElement('button', page, 'Mitarbeitende hinzufügen');
        await button.click();
        //console.log('Klick Button');
        newPage = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 5000)); //@todo wait for selector etc...
        await lib.makeScreenshot(newPage, {path: 'screenshots/StandardBedienhinweise/16_standardbedienhinweise_hr_eingabemaske_neu.png'});
        await lib.makeScreenshot(newPage, {path: 'screenshots/HumanResources/6_humanresources_mitarbeiter_dialog.png'});
        let stick = await newPage.$$('button');
        await stick[1].hover();
        await new Promise(r => setTimeout(r, 1000));
        // the upper third of the dialog
        const viewport = newPage.viewport() || lib.getEnvJson('TEST_RESOLUTION');
        await lib.makeScreenshot(
            newPage, {path: 'screenshots/HumanResources/7_humanresources_mitarbeiter_kontaktdaten_zauberstab.png',
            clip: {x: 0, y: 0, width: viewport.width, height: viewport.height / 3}}
        );
    });

    test('costcenter', async () => {
        await expectPuppeteer(newPage).toClick('span', {text: 'Kostenstellen'});
        await lib.makeScreenshot(newPage, {path: 'screenshots/HumanResources/8_humanresources_mitarbeiter_kostenstellen.png'});
    });

    test('contracts', async () => {
        await expectPuppeteer(newPage).toClick('.x-tab-strip-text', {text: 'Verträge'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(newPage, {path: 'screenshots/HumanResources/9_humanresources_mitarbeiter_vertraege.png'});
        let popup = await lib.getEditDialog('Vertrag hinzufügen', newPage);
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(popup, {path: 'screenshots/HumanResources/10_humanresources_mitarbeiter_vertragsdialog.png'});
        await popup.close();
    });

    test('add Tag', async () => {
        await expect(newPage).toClick('span', {text: 'Mitarbeitende'});
        //await newPage.waitForTimeout(1000);
        let arrowtrigger = await newPage.$$('.x-form-arrow-trigger');
        arrowtrigger.forEach(async function (element, index) {
            //console.log(index + ' \n ' + element);
            if (index == 5) await element.click();
        });
        await newPage.waitForSelector('.x-widget-tag-tagitem-text');
        await lib.makeScreenshot(newPage, {path: 'screenshots/StandardBedienhinweise/19_standardbedienhinweise_hr_eingabemaske_neu_tag.png'});
        let btn_text = await newPage.$$('.x-btn-text');
        btn_text.forEach(async function (element, index) {
            //console.log(index + ' \n ' + element);
            if (index == 2) await element.click();
        });
        await newPage.waitForSelector('.ext-mb-input');
        await expectPuppeteer(newPage).toFill('.ext-mb-input', 'Persönlicher Tag');
        await lib.makeScreenshot(newPage, {path: 'screenshots/StandardBedienhinweise/20_standardbedienhinweise_hr_eingabemaske_neu_tag_auswahl.png'});
        await newPage.keyboard.press('Escape');
        await newPage.close();
    });

    describe('edit employee', () => {
        let newPage;
        test('open', async () => {
            let row = await page.$$('.t-app-humanresources .t-contenttype-employee .x-grid3-row');
            await row[3].click({clickCount: 2});
            newPage = await lib.getNewWindow();
        });

        test('vacation', async () => {
            await new Promise(r => setTimeout(r, 2000));
            await expectPuppeteer(newPage).toClick('span', {text: 'Urlaub'});
            await new Promise(r => setTimeout(r, 2000));
            await lib.makeScreenshot(newPage, {path: 'screenshots/HumanResources/11_humanresources_mitarbeiter_vertraege.png'});
            await expectPuppeteer(newPage).toClick('button', {text: 'Urlaubstage hinzufügen'});
            let popup = await lib.getNewWindow();
            await new Promise(r => setTimeout(r, 2000));
            await lib.makeScreenshot(popup,{path: 'screenshots/HumanResources/12_humanresources_mitarbeiter_urlaub.png'});
            await expectPuppeteer(popup).toClick('button', {text: 'Abbrechen'});
            await newPage.close();
        })
    })
});

describe.skip('employee accounts', () => {
    let newPage;
    test('mainpage', async () => {
        await expectPuppeteer(page).toClick('.tine-mainscreen-centerpanel-west span', {text: 'Personalkonten'});
        await new Promise(r => setTimeout(r, 2000));
        let row = await page.$$('.t-app-humanresources .t-contenttype-account .x-grid3-row');
        await new Promise(r => setTimeout(r, 2000));
        await row[2].click({clickCount: 2});
        newPage = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 5000));
        await lib.makeScreenshot(newPage, {path: 'screenshots/HumanResources/14_humanresources_personalkonten_dialog.png'});
    });

    // not in BE
    test.skip('special leave', async () => {
        await expectPuppeteer(newPage).toClick('span', {text: 'Sonderurlaub'});
        await new Promise(r => setTimeout(r, 2000));
        await expectPuppeteer(newPage).toClick('button', {text: 'Sonderurlaub hinzufügen'});
        let popup = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(popup,{path: 'screenshots/HumanResources/16_humanresources_personalkonten_sonderurlaub.png'});
    });
});

afterAll(async () => {
    global.browser.close();
});
