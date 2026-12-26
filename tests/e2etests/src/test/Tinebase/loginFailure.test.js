import lib from '../../lib/browser.js';

// After a failed login the focus is in the password field again once the message is confirmed, so the user can type the
// password again right away. The message box returns the focus to the element that had it before (e.g. the login
// button), this must not take it away from the password field.
let context;
let page;

// NOTE: a browser context of its own: the page of the lib is logged in already. The failed logins use a user that
//       doesn't exist, so the test user doesn't get blocked.
beforeAll(async () => {
    await lib.getBrowser();
    context = await global.page.browser().createBrowserContext();
    page = await context.newPage();
    // like the configured pages of the lib: the login screen takes the language of the browser
    await page.setExtraHTTPHeaders({'Accept-Language': 'de'});
    await page.goto(process.env.TEST_URL, {waitUntil: 'domcontentloaded'});
    await page.waitForSelector('input[name=username]', {visible: true, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await lib.formFillInputField(page, {
        selector: 'input[name=username]', value: `e2e-unknown-${Math.random().toString(36).slice(2, 10)}`
    });
});

afterAll(async () => {
    await context?.close();
    await lib.closeBrowser();
});

const MESSAGE_BOX = '.modal.vue-message-box';

const submit = {
    'enter in the password field': () => page.keyboard.press('Enter'),
    'a click on the login button': () => lib.clickOnElementWithLabel(page, '.login-form button', 'Anmelden'),
};

const closeMessage = {
    'ok': () => lib.answerMessageBox(page, 'ok', {title: 'Anmeldung fehlgeschlagen'}),
    // the X in the header, answerMessageBox only clicks the buttons in the footer
    'X': async () => {
        await page.waitForFunction((selector) => document.querySelector(`${selector}.show .modal-title`)
            ?.textContent.trim() === 'Anmeldung fehlgeschlagen',
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, MESSAGE_BOX);
        await lib.clickOnElement(page, `${MESSAGE_BOX}.show .modal-header .btn-close`);
        await lib.waitForElement(page, MESSAGE_BOX, {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    },
};

const combinations = Object.keys(submit).flatMap((how) => Object.keys(closeMessage).map((button) => [how, button]));

describe('failed login', () => {
    test.each(combinations)('with %s, message closed with %s: the password field has the focus', async (how, button) => {
        await page.click('input[name=password]', {clickCount: 3});
        await page.keyboard.type('wrong password');

        await submit[how]();
        // the box is gone afterwards: it returns the focus while it closes
        await closeMessage[button]();

        await page.waitForFunction(() => document.activeElement?.name === 'password',
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    });
});
