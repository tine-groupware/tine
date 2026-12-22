import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

beforeAll(async () => {
    //expect.setDefaultOptions({timeout: 1000});
    await lib.getBrowser('Admin');
});

describe('accounts', () => {
    test('User Mainpage', async () => {
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west a span', {text: 'Benutzer*innen'});
        await lib.makeScreenshot(page, {path:'screenshots/Administration/1_admin_benutzertabelle.png'});
    });
    test('choose grid fields', async () => {
        await expectPuppeteer(page).toMatchElement('.x-grid3-cell-inner.x-grid3-col-accountLoginName', {text: 'tine20admin'});
        await page.click('.t-app-admin .ext-ux-grid-gridviewmenuplugin-menuBtn');
        await page.waitForSelector('.x-menu-list');
        await lib.makeScreenshot(page ,{path: 'screenshots/Administration/2_admin_spaltenauswahl.png'});
    });
    let newUserDialog;
    test('new user', async () => {
        newUserDialog = lib.getNewWindow();
        await expect(page).toClick('button', {text: 'Benutzer*in hinzufügen'});
        newUserDialog = await newUserDialog;
        await new Promise(r => setTimeout(r, 2500));
        await lib.makeScreenshot(newUserDialog,{path: 'screenshots/Administration/3_admin_benutzer_neu.png'});
    });
    test('groups', async () => {
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(newUserDialog).toClick('span', {text: 'Gruppen'});
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(newUserDialog,{path: 'screenshots/Administration/4_admin_benutzer_gruppe.png'});
        await clickAndWaitForPopupClose(newUserDialog, 'button', {text: 'Abbrechen', visible: true});
    });
    test('edit user', async () => {
        let row = await page.$$('#gridAdminUsers .x-grid3-row');
        let userDialog = lib.getNewWindow();
        await row[3].click({count: 2});
        userDialog = await userDialog;
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(userDialog,{path: 'screenshots/Administration/5_admin_benutzer_editieren.png'});
        await new Promise(r => setTimeout(r, 500));
        await clickAndWaitForPopupClose(userDialog, 'button', {text: 'Abbrechen', visible: true});
    });
});

describe('groups', () => {
    test('group mainpage', async () => {
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Gruppen'});
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/6_admin_gruppen.png'});
    });
    test('edit group', async () => {
        // The groups grid sorts the groups by id and shows one page, so on an installation with many groups (e.g. more
        // apps installed) Administrators may not be on it. Its search field loads the grid when the field loses the
        // focus (formFillInputField leaves it with tab) - wait for the load of this search before the double click.
        await page.evaluate(() => {
            const store = Tine.Admin.Groups.Main.gridPanel.getStore();
            window.e2eGroupsSearched = false;
            // the search field sets the filter of each load (beforeload), the load event passes these options
            const onLoad = (s, records, options) => {
                if (options?.params?.filter === 'Administrators') {
                    window.e2eGroupsSearched = true;
                    store.un('load', onLoad);
                }
            };
            store.on('load', onLoad);
        });
        await lib.formFillInputField(page, {selector: '#GroupsAdminQuickSearchField', value: 'Administrators'});
        await page.waitForFunction(() => window.e2eGroupsSearched === true,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
        let groupDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('.t-app-admin .x-grid3-cell-inner.x-grid3-col-name', {text: 'Administrators', count: 2});
        groupDialog = await groupDialog;
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(groupDialog, {path: 'screenshots/Administration/7_admin_gruppen_editieren.png'});
        await new Promise(r => setTimeout(r, 500));
        await clickAndWaitForPopupClose(groupDialog, 'button', {text: 'Abbrechen'});
    })
});

describe('roles', () => {
    test('roles mainpage', async () => {
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Rollen'});
        //await lib.makeScreenshot(page, {path: 'screenshots/Administration/6_admin_gruppen.png'});
    });
    test('edit roles', async () => {
        let roleDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('.t-app-admin .x-grid3-cell-inner.x-grid3-col-name', {text: 'user role', count: 2});
        roleDialog = await roleDialog;
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(roleDialog, {path: 'screenshots/Administration/8_admin_rolle_editieren.png'});
        await expectPuppeteer(roleDialog).toClick('span', {text: 'Rechte'});
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(roleDialog, {path: 'screenshots/Administration/9_admin_rolle_rechte_editieren.png'});
        await new Promise(r => setTimeout(r, 500));
        await clickAndWaitForPopupClose(roleDialog, 'button', {text: 'Abbrechen'});
    })
});

describe('application', () => {
    test('apps mainpage', async () => {
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Anwendungen'});
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/10_admin_anwendungen.png'});
    });
    test('addressbook settings', async () => {
        let editDialog = await getAppConfigDialog('Adressbuch');
        await lib.makeScreenshot(editDialog, {path: 'screenshots/Administration/11_admin_admin_einstellung.png'});
        await editDialog.close();
    });
    test('add resousce', async () => {
        let editDialog = await getAppConfigDialog('Kalender');
        await lib.makeScreenshot(editDialog,{path: 'screenshots/Administration/12_admin_kalender_einstellung.png'});
        let popup = lib.getNewWindow();
        await expectPuppeteer(editDialog).toClick('button', {text: 'Ressource hinzufügen'});
        popup = await popup;
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(popup,{path: 'screenshots/Administration/13_admin_kalender_ressource_neu.png'});
        await expectPuppeteer(popup).toClick('span', {text: 'Zugriffsrechte'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(popup, {path: 'screenshots/Administration/14_admin_kalender_ressource_rechte.png'});
        await popup.close();
        await editDialog.close();
    });
    test('crm settings', async () => {
        let editDialog = await getAppConfigDialog('Crm');
        await lib.makeScreenshot(editDialog,{path: 'screenshots/Administration/15_admin_crm_einstellungen.png'});
        let rows = await editDialog.$$('.x-grid3-cell-inner.x-grid3-col-value');
        await rows[3].click({count: 2, delay: 500});
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(editDialog,{path: 'screenshots/Administration/16_admin_crm_lead_status.png'});
        await editDialog.close();
    });
    test('hr settings', async () => {
        let editDialog = await getAppConfigDialog('Human Resources');
        await lib.makeScreenshot(editDialog,{path: 'screenshots/Administration/17_admin_hr_einstellungen.png'});
        await editDialog.close();
    });
    test('sales settings', async () => {
        let editDialog = await getAppConfigDialog('Sales');
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(editDialog,{path: 'screenshots/Administration/18_admin_sales_einstellungen.png'});
        await editDialog.close();
    });
    test('tinebase settings', async () => {
        let editDialog = await getAppConfigDialog('Tinebase');
        await expectPuppeteer(editDialog).toClick('span', {text: 'Profilinformation'});
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(editDialog,{path: 'screenshots/Administration/19_admin_tinebase_einstellungen.png'});
        await editDialog.close();
    });
});

describe('container', () => {
    test('container mainpage', async () => {
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Container'});
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/24_admin_container.png'});
        // the name of the internal addressbook depends on the language of the installation
        const internalAddressbookName = await page.evaluate(
            () => Tine.Admin.registry.get('defaultInternalAddressbook').name);
        let containerDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('.x-grid3-cell-inner.x-grid3-col-name', {text: internalAddressbookName, count: 2});
        containerDialog = await containerDialog;
        await new Promise(r => setTimeout(r, 3000));
        await lib.makeScreenshot(containerDialog,{path: 'screenshots/Administration/25_admin_container_editieren.png'});
        await containerDialog.close();
    });
    test('add container', async () => {
        let containerDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('button', {text: 'Container hinzufügen'});
        containerDialog = await containerDialog;
        await new Promise(r => setTimeout(r, 3000));
        await lib.makeScreenshot(containerDialog,{path: 'screenshots/Administration/26_admin_container_neu.png'});
        await containerDialog.close();
    })
});

describe('shared tags', () => {
    test('tag mainpage', async () => {
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Gemeinsame Tags'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/21_admin_gemeinsame_tags.png'});
        let tagDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('.x-grid3-cell-inner.x-grid3-col-name', {text: 'internal', count: 2});
        tagDialog = await tagDialog;
        // NOTE: the dialog is masked until Admin.getTag returned (rights, context tree) - a click on the tab before
        //       hits the mask, the tab isn't switched and the context tree stays hidden
        await lib.waitForAppReady(tagDialog);
        await lib.makeScreenshot(tagDialog,{path: 'screenshots/Administration/22_admin_gemeinsame_tags_rechte.png'});
        await lib.clickOnElementWithLabel(tagDialog, '.x-tab-strip-text', 'Kontexte');
        // select an app in the tree and restrict the tag to a model of the app (not saved)
        const salesId = await tagDialog.evaluate(() => Tine.Tinebase.appMgr.get('Sales').id);
        await lib.clickOnElement(tagDialog, `#adminSharedTagsContextPanel [ext\\:tree-node-id="${salesId}"] .x-tree-node-anchor`);
        await tagDialog.waitForSelector('.admin-tag-context-models input[type=checkbox]', {visible: true});
        const checkboxId = await tagDialog.evaluate(() => Array.from(document.querySelectorAll('.admin-tag-context-models input[type=checkbox]'))
            .find((cb) => Ext.getCmp(cb.id).modelName === 'Sales_Model_DocumentPosition_Offer')?.id);
        await lib.clickOnElement(tagDialog, `#${checkboxId}`);
        await tagDialog.waitForSelector('.x-tree-node-el.admin-tag-context-restricted', {visible: true});
        await lib.makeScreenshot(tagDialog,{path: 'screenshots/Administration/23_admin_gemeinsame_tags_kontexte.png'});
        await tagDialog.close();
    });
});

describe('custom fields', () => {
    test('mainpage', async () => {
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Zusatzfelder'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/27_admin_zusatzfelder.png'});
    });
    test('edit custom fields', async () => {
        let cfDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('.t-app-admin button', {text: 'Zusatzfeld hinzufügen'});
        cfDialog = await cfDialog;
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(cfDialog,{path: 'screenshots/Administration/28_admin_zusatzfelder_neu.png'});
        cfDialog.close();
    });
});

describe('activSync', () => {
    test('mainpage', async () => {
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'ActiveSync Geräte'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/30_admin_activesync_devices.png'});
    });
    test('edit dialog', async () => {
        let activSyncDialog = lib.getNewWindow();
        await expectPuppeteer(page).toClick('.t-app-admin .x-grid3-cell-inner.x-grid3-col-devicetype', {
            text: 'android',
            count: 2
        });
        activSyncDialog = await activSyncDialog;
        await new Promise(r => setTimeout(r, 3000));
        await lib.makeScreenshot(activSyncDialog,{path: 'screenshots/Administration/31_admin_activesync_devices_editieren.png'});
        await activSyncDialog.close()
    });
});


describe('access log', () => {
    test('mainpage', async () => {
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Zugriffslog'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/20_admin_zugriffslog.png'});
    })
});

describe('server info', () => {
    test('mainpage', async () => {
        await expectPuppeteer(page).toClick('.t-app-admin .tine-mainscreen-centerpanel-west span', {text: 'Server Informationen'});
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Administration/29_admin_serverinfo.png'});
    })
});

afterAll(async () => {
    global.browser.close();
});

async function getAppConfigDialog(text) {
    await new Promise(r => setTimeout(r, 1000));
    let popupWindow = lib.getNewWindow();
    await expectPuppeteer(page).toClick('.t-app-admin .x-grid3-cell-inner.x-grid3-col-name', {text: text, count: 2});
    popupWindow = await popupWindow;
    try {
        await popupWindow.waitForSelector('.ext-el-mask', {timeout: 5000});
    } catch {}
    await popupWindow.waitForFunction(() => !document.querySelector('.ext-el-mask'));
    return popupWindow
}

/**
 * Clicks a button that closes the popup (e.g. "Abbrechen") and waits until the popup is closed.
 *
 * The popup can close before puppeteer has finished the click: the button reacts to the mouse up, and the popup is
 * gone before puppeteer gets the answer to it. The click then fails with "Protocol error
 * (Input.dispatchMouseEvent): Target closed", although it did what it should. So a "Target closed" error of the
 * click doesn't count, only whether the popup closes.
 *
 * On a slow machine the button appears only after the pauses of the test, while the loading mask still covers the dialog:
 * the mask would get the click, and the popup would stay open. So wait until the button itself can be clicked.
 */
async function clickAndWaitForPopupClose(popup, selector, options, timeout = 10000) {
    await popup.waitForFunction((sel, text) => {
        const button = [...document.querySelectorAll(sel)]
            .find((el) => el.textContent.includes(text) && el.getBoundingClientRect().width > 0);
        if (!button) return false;
        const rect = button.getBoundingClientRect();
        return button.contains(document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2));
    }, {timeout: 30000}, selector, options.text);
    const closed = new Promise((resolve) => popup.once('close', resolve));
    try {
        await expect(popup).toClick(selector, options);
    } catch (err) {
        if (!/Target closed|Session closed/i.test(String(err && err.message))) {
            throw err;
        }
    }
    let timer;
    try {
        await Promise.race([closed, new Promise((resolve, reject) => {
            timer = setTimeout(() => reject(new Error(
                `the popup did not close within ${timeout} ms after the click on "${options.text}"`)), timeout);
        })]);
    } finally {
        clearTimeout(timer);
    }
}
