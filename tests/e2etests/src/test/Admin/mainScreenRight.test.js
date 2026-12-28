import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

// A user without the right "Use main screen" (mainscreen) of Admin doesn't see Admin in the app menu. Admin (a legacy
// app) created its main screen anyway, so the user could open it via its route (#/Admin).

const PASSWORD = 'Xx1234567!e2e';

let user = null;
let role = null;
let userContext = null;

const rpc = (method, params) => page.evaluate((method, params) => new Promise((resolve, reject) => Ext.Ajax.request({
    params: Object.assign({method}, params),
    // deleting a user needs a confirmation (it triggers the account deletion events)
    headers: {'X-TINE20-REQUEST-CONTEXT-CONFIRM': true},
    success: (response) => resolve(JSON.parse(response.responseText)),
    failure: (response) => reject(new Error(response.responseText)),
})), method, params);

beforeAll(async () => {
    await lib.getBrowser();
    await page.waitForFunction(() => typeof Tine.Admin?.saveUser === 'function');

    // a user with the admin rights "run" and "view_accounts", but without "mainscreen"
    const suffix = Date.now() % 1000000;
    user = await rpc('Admin.saveUser', {recordData: {
        accountLoginName: `e2enomainscreen${suffix}`,
        accountFirstName: 'E2e',
        accountLastName: `NoMainscreen${suffix}`,
        accountPrimaryGroup: await page.evaluate(() => Tine.Admin.registry.get('defaultPrimaryGroup').id),
        accountPassword: PASSWORD,
        accountStatus: 'enabled',
    }});
    const adminAppId = await page.evaluate(() => Tine.Tinebase.registry.get('userApplications')
        .find((app) => app.name === 'Admin').id);
    role = await rpc('Admin.saveRole', {
        roleData: {name: `e2e admin without main screen ${suffix}`},
        roleMembers: [{id: user.accountId, type: 'user'}],
        roleRights: [{application_id: adminAppId, right: 'run'}, {application_id: adminAppId, right: 'view_accounts'}],
    });
});

afterAll(async () => {
    if (userContext) {
        await userContext.close();
    }
    if (role) {
        await rpc('Admin.deleteRoles', {roleIds: [role.id]});
    }
    if (user) {
        await rpc('Admin.deleteUsers', {ids: [user.accountId]});
    }
    await lib.closeBrowser();
});

describe('route of an app without main screen right', () => {
    test('the route of Admin doesn\'t open it', async () => {
        // the user opens the url with the route (e.g. a bookmark) in a browser of its own and logs in
        userContext = await browser.createBrowserContext();
        const userPage = await userContext.newPage();
        await userPage.setViewport(await page.viewport());
        await userPage.goto(`${process.env.TEST_URL}/#/Admin`, {waitUntil: 'domcontentloaded'});
        await userPage.waitForSelector('input[name=username]', {visible: true});
        await expectPuppeteer(userPage).toFill('input[name=username]', user.accountLoginName);
        await expectPuppeteer(userPage).toFill('input[name=password]', PASSWORD);
        await expectPuppeteer(userPage).toClick('button', {text: 'Anmelden'});
        await userPage.waitForSelector('.tine-dock', {timeout: 60000});

        // the title bar shows the active app: the default app instead of Admin
        await userPage.waitForFunction(() => document.querySelector('.tine-bar__active-app')?.textContent.trim(), {timeout: 30000});
        expect(await userPage.$eval('.tine-bar__active-app', (el) => el.textContent.trim())).not.toBe('Admin');
        expect(await userPage.$('.t-app-admin')).toBeNull();
    }, 120000);
});
