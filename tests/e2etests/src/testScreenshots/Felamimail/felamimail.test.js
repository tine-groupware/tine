import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

beforeAll(async () => {
    //expect.setDefaultOptions({timeout: 1000});
    await lib.getBrowser('E-Mail');
    const currenUser = await lib.getCurrentUser(page);
    await expectPuppeteer(page).toClick('span', {text: currenUser.accountEmailAddress, button: 'right'});
    await page.waitForSelector('.x-menu-item-icon.action_update_cache', {visible: true});
    await page.click('.x-menu-item-icon.action_update_cache');
    try {
        await page.waitForSelector('.x-tree-node-el.x-unselectable.felamimail-node-account.x-tree-node-expanded.x-tree-node-loading');
    } catch {}
    await expectPuppeteer(page).not.toMatchElement('.x-tree-node-el.x-unselectable.felamimail-node-account.x-tree-node-expanded.x-tree-node-loading');
    await page.waitForSelector('a span',{text: "Posteingang"});
    await expectPuppeteer(page).toClick('a span',{text: "Posteingang"});
});

describe('MainScreen', () => {
    test('Grid', async () => {
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/5_standardbedienhinweise_email.png'});
        await lib.makeScreenshot(page, {path: 'screenshots/EMail/2_email_posteingang_geflaggt.png'});
        await lib.makeScreenshot(
            page, {path: 'screenshots/EMail/3_email_posteingang_speicherplatz.png',
            // the quota of the account in the paging toolbar of the mails
            clipTo: '.t-app-felamimail .x-toolbar:has(.x-tbar-page-number)'}
        ); //@todo needs Mail data and select one mail
    });

    test('choose grid fields', async () => {
        await expectPuppeteer(page).toMatchElement('span', {text: process.env.TEST_USER});
        //await app.click('.ext-ux-grid-gridviewmenuplugin-menuBtn.x-grid3-hd-btn');
        await page.click('.t-app-felamimail .ext-ux-grid-gridviewmenuplugin-menuBtn.x-grid3-hd-btn');
        await page.waitForSelector('.x-menu-list');
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/6_standardbedienhinweise_email_spaltenauswahl.png',  //@ todo x/y of element +/-.
            clipTo: ['.t-app-felamimail .ext-ux-grid-gridviewmenuplugin-menuBtn', '.x-menu']}
        );
        await lib.makeScreenshot(
            page, {path: 'screenshots/EMail/1_email_favoriten_und_konten.png',
            clipTo: '.t-app-felamimail .tine-mainscreen-centerpanel-west-treecards'}
        )
    });
});

describe('editDialog', () => {
    let newPage;
    test('open editDialog', async () => {
        newPage = await lib.getEditDialog('Konto hinzufügen', page, {selector: '.t-app-felamimail .x-btn-text'});
        await new Promise(r => setTimeout(r, 2000));
        await expectPuppeteer(newPage).toFill('input[name=from]', 'Rauch, Tim');
        await lib.makeScreenshot(newPage, {path: 'screenshots/EMail/4_email_neues_konto.png'});
    });
    test('imap', async () => {
        await expectPuppeteer(newPage).toClick('span', {text: 'IMAP'});
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(newPage).toFill('input[name=host]', 'mail.tine20.net');
        await lib.makeScreenshot(newPage, {path: 'screenshots/EMail/5_email_neues_konto_imap.png'});
    });
    test('smtp', async () => {
        await expectPuppeteer(newPage).toClick('span', {text: 'SMTP'});
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(newPage).toFill('input[name=smtp_hostname]', 'mail.tine20.net');
        await lib.makeScreenshot(newPage, {path: 'screenshots/EMail/6_email_neues_konto_smtp.png'});
    });
    test('other settings', async () => {
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(newPage).toClick('span', {text: 'Andere Einstellungen'});
        await lib.makeScreenshot(newPage, {path: 'screenshots/EMail/7_email_neues_konto_andere.png'});
        await newPage.close()
    })
});

describe('context menu', () => {
    let mail;
    test('open context menu', async () => {
        await new Promise(r => setTimeout(r, 1000));
        mail = await lib.getCurrentUser(page);
        await expectPuppeteer(page).toClick('span', {text: mail.accountEmailAddress, button: 'right'}); // @todo currten user mail
        await new Promise(r => setTimeout(r, 1000));
        await page.hover('.x-menu-item-icon.action_add');
        await lib.makeScreenshot(page, {path: 'screenshots/EMail/8_email_konto_kontextmenu.png'});
    });
    test.skip('absence note', async () => {
        await page.hover('.x-menu-item-icon.action_email_replyAll');
        await lib.makeScreenshot(page, {path: 'screenshots/EMail/18_email_server_kontextmenu.png'});
        await page.click('.x-menu-item-icon.action_email_replyAll');
        let newPage = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 2000));
        await newPage.click('.x-form-text.x-form-field.x-trigger-noedit[name=enabled]');
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(newPage, {path: 'screenshots/EMail/10_email_abwesenheitsnotiz.png'});
        await newPage.close();
    });
    test.skip('add mail filter', async () => {
        await expectPuppeteer(page).toClick('span', {text: mail.accountEmailAddress, button: 'right'});
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(page).toClick('.x-menu-item-icon.action_email_forward');
        let newPage = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 2000));
        await newPage.click('.x-btn-image.action_add');
        let popup = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(popup,{path: 'screenshots/EMail/12_email_filterregeln_editieren.png'});
        let combo = await popup.$$('.x-form-trigger.x-form-arrow-trigger');
        await combo[1].click();
        await popup.hover('.x-combo-list-item.tw-ftb-field-subject');
        await lib.makeScreenshot(popup,{path: 'screenshots/EMail/13_email_filterregeln_auswahl.png'});
        await popup.click('.x-combo-list-item.tw-ftb-field-subject');
        await popup.type('.x-form-text.x-form-field.x-form-empty-field', 'Einladung zum Termin');
        await popup.keyboard.press('Enter');
        combo = await popup.$$('.x-form-trigger.x-form-arrow-trigger');
        await combo[3].click();
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(popup,{path: 'screenshots/EMail/14_email_filteraktion_auswahl.png'});
        await popup.close();
        await lib.makeScreenshot(newPage, {path: 'screenshots/EMail/11_email_empfangsfilter.png'});
        await newPage.close();
    });
    test('create folder', async () => {
        await expectPuppeteer(page).toClick('span', {text: 'Posteingang', button: 'right'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/EMail/9_email_ordner_kontextmenu.png'});
        await page.keyboard.press('Escape')
    });
});

/**
 * clicks the visible element of the selector: the quick search field of the main screen can exist twice, e.g. after a
 * screenshot in a small size (TEST_SCREENSHOT_RESOLUTIONS), the first one hidden
 */
const clickVisible = async (selector) => {
    const handle = await page.waitForFunction((sel) => Array.from(document.querySelectorAll(sel))
        .find((el) => el.offsetParent !== null && el.getBoundingClientRect().width > 0) || null,
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, selector);
    await handle.asElement().click();
};

describe('filterBar', () => {

    test('default search', async () => {
        await lib.ensureFilterToolbarVisible(page, '.t-app-felamimail', {visible: false});
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/8_standardbedienhinweise_suchfilter.png'
            , clipTo: '.t-app-felamimail .x-toolbar-right-row:has(.x-form-search-trigger)', clipPadding: 20}
        );
        await page.type('.t-app-felamimail .x-toolbar-right-row .x-form-text.x-form-field.x-form-empty-field', 'Test Search');
        await new Promise(r => setTimeout(r, 2000));
        await clickVisible('div.t-app-felamimail .x-form-trigger.x-form-search-trigger');
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/9_standardbedienhinweise_suchfilter_x_button.png'
            , clipTo: '.t-app-felamimail .x-toolbar-right-row:has(.x-form-search-trigger)', clipPadding: 20}
        );
        await clickVisible('div.t-app-felamimail .x-form-trigger.x-form-clear-trigger');
        await clickVisible('div.t-app-felamimail .x-form-trigger.x-form-search-trigger');
        await new Promise(r => setTimeout(r, 2000));
    });

    test('details display', async () => {
        await lib.ensureFilterToolbarVisible(page, '.t-app-felamimail');
        await expectPuppeteer(page).toMatchElement('.t-app-felamimail button', {text: 'Suche starten', visible: true})
        let arrowtrigger = await page.$$('.t-app-felamimail .tw-filtertoolbar .x-form-arrow-trigger');
        await arrowtrigger[0].click();
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/7_standardbedienhinweise_email_suchoptionen.png'});
        await page.keyboard.press('Escape');
    });

    test('delete all filter', async () => {
        await page.click('.t-app-felamimail .action_addFilter');
        await page.waitForSelector('.t-app-felamimail .action_delAllFilter');

        await page.hover('.t-app-felamimail .action_delAllFilter');
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/110_standardbedienhinweise_alle_filter_zuruecksetzen.png',
            clipTo: ['.t-app-felamimail .tw-filtertoolbar', '.x-tip']}
        );
        await page.click('.t-app-felamimail .action_delAllFilter');
        //console.log('delete all filter!');
    });

    test('operator for filter', async () => {
        await new Promise(r => setTimeout(r, 2000));
        let arrowtrigger = await page.$$('.t-app-felamimail .x-form-arrow-trigger');
        await arrowtrigger[0].click();
        await new Promise(r => setTimeout(r, 2000));
        await page.click('.x-combo-list-item.tw-ftb-field-path');
        await new Promise(r => setTimeout(r, 2000));
        arrowtrigger = await page.$$('.t-app-felamimail .x-form-arrow-trigger');
        await arrowtrigger[1].click();
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/11_standardbedienhinweise_email_suchfilter_operatoren.png'});
    });

    test('alternate filter', async () => {
        await expectPuppeteer(page).toClick('.t-app-felamimail span', {text: 'oder alternativ'});
        await page.hover('.t-app-felamimail .action_addFilter');
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/12_standardbedienhinweise_alternative_oder_filter.png',
            clipTo: ['.t-app-felamimail .tw-filtertoolbar', '.t-app-felamimail .tw-ftb-filterstructure-treepanel', '.x-tip']}
        );
        await expectPuppeteer(page).toClick('.t-app-felamimail span', {text: 'Alternativen Filter hinzufügen'});
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/13_standardbedienhinweise_weitere_alternative_filter.png',
            clipTo: ['.t-app-felamimail .tw-filtertoolbar', '.t-app-felamimail .tw-ftb-filterstructure-treepanel', '.x-tip']}
        );
        await page.keyboard.press('Enter');
        await page.click('.t-app-felamimail .tw-ftb-filterstructure-treepanel .x-tree-selected .x-tree-node-anchor', {button: 'right'});
        await lib.makeScreenshot(
            page, {path: 'screenshots/StandardBedienhinweise/14_standardbedienhinweise_alternativen_filter_entfernen.png',
            clipTo: ['.t-app-felamimail .tw-filtertoolbar', '.t-app-felamimail .tw-ftb-filterstructure-treepanel', '.x-menu']}
        );
        await page.click('.x-menu-item-icon.action_remove');

    });

    test('save filter as favoriten', async () => {

        await page.click('.t-app-felamimail .action_addFilter');
        await page.click('.t-app-felamimail .action_saveFilter');
        await new Promise(r => setTimeout(r, 500));
        await page.type('.x-form-text.x-form-field.x-form-invalid', 'Filter');
        await lib.makeScreenshot(page, {path: 'screenshots/EMail/15_allgemein_email_filter_favoriten.png'});
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/15_standardbedienhinweise_email_filter_favoriten.png'});
        await page.keyboard.press('Escape');
        await new Promise(r => setTimeout(r, 500));
        try {
            await page.click('.x-btn-image.action_delAllFilter');
        } catch (e) {
            
        }
    });
});

describe.skip('write E-Mail', () => {
    test('open editDialog', async () => {
        let popupWindow = await lib.getEditDialog('Verfassen');
        await new Promise(r => setTimeout(r, 2000));
        await popupWindow.click('.x-btn-image.AddressbookIconCls');
        let popup = await lib.getNewWindow();
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(popup,{path: 'screenshots/EMail/16_email_auswahl_empfaenger.png'});
        await popup.close();
        await popupWindow.close();
    });
});

afterAll(async () => {
    await lib.closeBrowser();
});
