import lib from '../../lib/browser.js';

// Public registration of a minor with the consent of the parent / guardian - the whole chain:
// 1. the minor opens the registration form (logged in: the link of the email verification comes directly)
// 2. the minor registers with the email address of the guardian -> registration "awaiting parent consent"
// 3. the guardian gets the consent link by email (the guardian is the test user: the mail is read via Felamimail)
// 4. the guardian confirms via the link -> registration confirmed
// 5. the consent link is used up

const uid = Math.random().toString(36).slice(2, 8);
const eventName = `e2e parent consent ${uid}`;
const kid = {given: 'Kid', family: `E2e${uid}`, email: `kid.${uid}@example.org`};
// second minor for the expired links
const kid2 = {given: 'Kid', family: `E2eExp${uid}`, email: `kid2.${uid}@example.org`};

const pad = (n) => String(n).padStart(2, '0');
const tenYearsAgo = new Date();
tenYearsAgo.setFullYear(tenYearsAgo.getFullYear() - 10);
const bdayValue = `${tenYearsAgo.getFullYear()}-${pad(tenYearsAgo.getMonth() + 1)}-${pad(tenYearsAgo.getDate())}`;

const STATUS_CONFIRMED = '1';
const STATUS_AWAITING_PARENT_CONSENT = '4';

let eventId = null;
let parentEmail = null;
// the guardian is the test user: its names (the confirmation updates the addressbook contact of the email)
let parentNames = null;
let consentLink = null;
let publicPage = null;

// the form sections: participant, registrant (the labels repeat, e.g. "Vorname")
const PARTICIPANT_SECTION = '.registration-container #collapse-1';
const REGISTRANT_SECTION = '.registration-container #collapse-3';

const labelsSelector = (scope) => `${scope} label, ${scope} legend`;

/**
 * css selector of the input of a form group (b-form-group) with the given label
 */
const getInputSelectorByLabel = (page, label, scope = '.registration-container') => page.evaluate((label, labels) => {
    const normalize = (text) => text.replace(/\s+/g, ' ').replace(/\s*\*$/, '').trim();
    const labelEl = Array.from(document.querySelectorAll(labels))
        .find((el) => normalize(el.textContent) === label);
    const input = labelEl?.closest('.mb-3')?.querySelector('input, select');
    if (!input) {
        return null;
    }
    // unique path: the form groups have no ids we could rely on
    const path = [];
    for (let el = input; el && el !== document.body; el = el.parentElement) {
        path.unshift(`${el.tagName.toLowerCase()}:nth-child(${Array.from(el.parentElement.children).indexOf(el) + 1})`);
    }
    return 'body > ' + path.join(' > ');
}, label, labelsSelector(scope));

/**
 * the date picker (<input type="date">) takes typed digits in the order of the OS locale, not of the browser language
 * -> the value is set like the lib does with TEST_BYPASS_INPUT_EXTJS_VALIDATION (value + input event)
 */
const fillDateByLabel = async (page, label, isoDate) => {
    const selector = await getInputSelectorByLabel(page, label);
    if (!selector) {
        throw new Error(`no input for label "${label}"`);
    }
    await page.evaluate((sel, val) => {
        const el = document.querySelector(sel);
        el.focus();
        el.value = val;
        el.dispatchEvent(new Event('input', {bubbles: true}));
        el.dispatchEvent(new Event('change', {bubbles: true}));
    }, selector, isoDate);
    await page.keyboard.press('Tab');
    await page.waitForFunction((sel, val) => document.querySelector(sel)?.value === val,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, selector, isoDate);
};

const fillByLabel = async (page, label, value, expectedValue, scope = '.registration-container') => {
    await page.waitForFunction((label, labels) => Array.from(document.querySelectorAll(labels))
        .some((el) => el.textContent.replace(/\s+/g, ' ').replace(/\s*\*$/, '').trim() === label),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, label, labelsSelector(scope));
    const selector = await getInputSelectorByLabel(page, label, scope);
    if (!selector) {
        throw new Error(`no input for label "${label}"`);
    }
    await lib.formFillInputField(page, {selector, value, expectedValue});
};

const clickCheckbox = async (page, label) => {
    await lib.clickOnElementWithLabel(page, '.registration-container .form-check-label', label);
};

const clickRegister = async (page) => {
    await lib.clickOnElementWithLabel(page, '.registration-container .action-button', 'Anmelden');
};

/**
 * on timeout: the actual state (open modals, fields marked as missing) - a submit blocked by the validation of the
 * form shows no modal at all
 */
const waitForModal = async (page, title) => {
    try {
        await page.waitForFunction((title) => Array.from(document.querySelectorAll('.modal.show .modal-title'))
            .some((el) => el.textContent.trim() === title),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, title);
    } catch (e) {
        const state = await page.evaluate(() => ({
            modals: Array.from(document.querySelectorAll('.modal.show'))
                .map((el) => el.innerText.replace(/\s+/g, ' ').trim()),
            missingFields: Array.from(document.querySelectorAll('.required-field-error, .required-field-error-container'))
                .map((el) => el.closest('.mb-3, .mb-4')?.innerText.replace(/\s+/g, ' ').trim() || el.className),
        })).catch((err) => ({error: err.message}));
        throw new Error(`no modal "${title}": ${JSON.stringify(state)}\n${e.message}`);
    }
};

const getRegistrations = () => page.evaluate(async (eventId) => {
    const result = await Tine.EventManager.searchRegistrations(
        [{field: 'event_id', operator: 'equals', value: eventId}], {}
    );
    return result.results.map((r) => ({id: r.id, status: String(r.status?.id ?? r.status)}));
}, eventId);

const CONSENT_LINK_REGEXP = /https?:\/\/[^"'\s<>]+\/EventManager\/registration\/parentConsent\/confirm\/[A-Za-z0-9._-]+/;

/**
 * consent link from the mailbox of the test user (the guardian), read via the Felamimail api
 *
 * the consent mail is a notification of tine: with the feature accountMoveNotifications (e.g. customer builds) a sieve
 * script of the account moves notifications into a folder of their own (sieve_notification_move_folder) - so the
 * INBOX and that folder are searched
 */
const getConsentLinkFromMailbox = (kidFamily, timeout, exclude) => page.evaluate(async (kidFamily, timeout, regexpSource, exclude) => {
    const regexp = new RegExp(regexpSource);
    const accountId = Tine.Felamimail.registry.get('preferences').get('defaultEmailAccount');
    const account = await Tine.Felamimail.getAccount(accountId);
    const notificationFolder = account.sieve_notification_move !== 'INACTIVE' && account.sieve_notification_move_folder;
    const globalnames = ['INBOX', notificationFolder].filter(Boolean);
    const deadline = Date.now() + timeout;
    let inbox = null;
    while (Date.now() < deadline) {
        // the folders are not necessarily in the folder cache yet (e.g. the mail client was never opened, the
        // notification folder is created by sieve with the first notification)
        await Tine.Felamimail.updateFolderCache(accountId, '');
        const folders = (await Tine.Felamimail.searchFolders([
            {field: 'account_id', operator: 'equals', value: accountId},
            {field: 'globalname', operator: 'equals', value: ''},
        ])).results.filter((f) => globalnames.includes(f.globalname));
        inbox = inbox || folders.find((f) => f.globalname === 'INBOX');
        if (!folders.length) {
            await new Promise((resolve) => setTimeout(resolve, 1000)); // polling the folder cache
            continue;
        }
        for (const folder of folders) {
            // same call as the mail client (named params)
            await new Promise((resolve, reject) => Tine.Felamimail.folderBackend.updateMessageCache(folder.id, 10, {
                success: resolve,
                failure: reject,
            }));
        }
        // the name of the participant is in the body only (the query filter searches subject / from)
        const messages = await Tine.Felamimail.searchMessages([
            {field: 'path', operator: 'in', value: folders.map((f) => `/${accountId}/${f.id}`)},
        ], {sort: 'received', dir: 'DESC', start: 0, limit: 10});
        for (const result of messages.results) {
            const body = (await Tine.Felamimail.getMessage(result.id)).body || '';
            const match = body.includes(kidFamily) && body.match(regexp);
            if (match && match[0] !== exclude) {
                return match[0];
            }
        }
        await new Promise((resolve) => setTimeout(resolve, 1000)); // polling the mail delivery
    }
    if (!inbox) {
        throw new Error('no INBOX for the email account of the test user');
    }
    return null;
}, kidFamily, timeout, CONSENT_LINK_REGEXP.source, exclude);

beforeAll(async () => {
    // logged in main window: test data via api - the public pages run in a second tab of the same browser
    await lib.getBrowser('Adressbuch');
    await page.waitForFunction(() => typeof Tine.EventManager?.saveEvent === 'function'
        && typeof Tine.Felamimail?.searchMessages === 'function');

    ({eventId, parentEmail, parentNames} = await page.evaluate(async (eventName) => {
        const containers = await Tine.Tinebase_Container.getContainer('EventManager_Model_Event', 'shared', null, 'addGrant');
        const start = new Date(Date.now() + 30 * 24 * 3600 * 1000);
        const end = new Date(start.getTime() + 2 * 24 * 3600 * 1000);
        const toServer = (date) => date.toISOString().replace('T', ' ').slice(0, 19);
        const field = (required) => ({optional: true, required});
        const event = await Tine.EventManager.saveEvent({
            container_id: containers[0].id,
            name: [{language: 'de', text: eventName}],
            description: [{language: 'de', text: eventName}],
            start: toServer(start),
            end: toServer(end),
            type: '1',
            status: '1',
            fee: 0,
            total_places: 10,
            booked_places: 0,
            available_places: 10,
            is_live: true,
            double_opt_in: false,
            participant_contact_fields: {n_given: field(true), n_family: field(true), bday: field(true), email: field(false)},
            registrant_contact_fields: {n_given: field(true), n_family: field(true), email: field(true)},
        });
        const account = Tine.Tinebase.registry.get('currentAccount');
        return {
            eventId: event.id,
            parentEmail: account.accountEmailAddress,
            parentNames: {given: account.accountFirstName, family: account.accountLastName},
        };
    }, eventName));

    publicPage = await page.browser().newPage();
});

afterAll(async () => {
    if (publicPage) {
        await publicPage.close().catch(() => {});
    }
    await page.evaluate(async (eventId, kidFamilies, uid) => {
        if (eventId) {
            const registrations = await Tine.EventManager.searchRegistrations(
                [{field: 'event_id', operator: 'equals', value: eventId}], {}
            );
            if (registrations.results.length) {
                await Tine.EventManager.deleteRegistrations(registrations.results.map((r) => r.id));
            }
            await Tine.EventManager.deleteEvents([eventId]);
        }
        // the participant's contact is created on the consent
        const contacts = await Tine.Addressbook.searchContacts([{field: 'n_family', operator: 'in', value: kidFamilies}], {});
        if (contacts.results.length) {
            await Tine.Addressbook.deleteContacts(contacts.results.map((c) => c.id));
        }
        // the consent emails
        await Tine.Felamimail.addFlags([{field: 'query', operator: 'contains', value: uid}], ['\\Deleted']).catch(() => {});
    }, eventId, [kid.family, kid2.family], uid);
    await lib.closeBrowser();
});

const CONSENT_TEXT = 'Ich willige in die Verarbeitung und Speicherung meiner eingegebenen Daten zum Zweck der Durchführung der Veranstaltung ein.';

/**
 * the account token of the tab (see publicToken.js of the website)
 */
const getTabToken = (page) => page.evaluate(() => sessionStorage.getItem('EventManager.accountToken'));

/**
 * the minor opens the registration form via the event page and requests the consent of the guardian
 * @return {string} link of the email verification: url of the registration form with the account token (the page
 *         itself keeps the token out of the address, in the sessionStorage of the tab)
 */
const requestConsent = async (minor) => {
    await publicPage.goto(`${process.env.TEST_URL}/EventManager/view/event/${eventId}`, {waitUntil: 'networkidle2'});
    // logged in: the email verification link is returned directly -> registration form
    await Promise.all([
        publicPage.waitForNavigation({waitUntil: 'networkidle2'}),
        lib.clickOnElementWithLabel(publicPage, '.action-button', 'Anmelden / Meine Anmeldung bearbeiten'),
    ]);
    await publicPage.waitForSelector('.registration-container', {visible: true});
    const formUrl = `${publicPage.url().split('?')[0]}/${await getTabToken(publicPage)}`;

    await fillByLabel(publicPage, 'Vorname', minor.given);
    await fillByLabel(publicPage, 'Nachname', minor.family);
    await fillByLabel(publicPage, 'E-Mail', minor.email);
    await fillDateByLabel(publicPage, 'Geburtstag', bdayValue);
    // under 16 -> email of the guardian
    await fillByLabel(publicPage, 'Sorgeberechtigte E-mail', parentEmail);
    await clickCheckbox(publicPage, CONSENT_TEXT);
    await clickRegister(publicPage);

    await waitForModal(publicPage, 'Zustimmung der Sorgeberechtigten erforderlich');
    return formUrl;
};

/**
 * consent link of the minor from the email to the guardian (exclude: an older link of the same minor)
 */
const getConsentLink = (minor, exclude) => {
    // the mail delivery may take a while
    const timeout = Math.max(lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE') * 6, 60000);
    return getConsentLinkFromMailbox(minor.family, timeout, exclude);
};

const waitForConsentForm = (page) => page.waitForFunction(() => document.querySelector('.registration-container .alert-info')
    ?.textContent.includes('als sorgeberechtigte Person ab'), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

describe('registration of a minor with parent consent', () => {
    test('the minor requests the consent of the guardian', async () => {
        await requestConsent(kid);
        expect(await getRegistrations()).toEqual([{id: expect.any(String), status: STATUS_AWAITING_PARENT_CONSENT}]);
    }, 180000);

    test('the guardian gets the consent link by email', async () => {
        consentLink = await getConsentLink(kid);
        expect(consentLink).toEqual(expect.stringContaining('/EventManager/registration/parentConsent/confirm/'));
    }, 180000);

    test('the guardian confirms the registration via the link', async () => {
        await publicPage.goto(consentLink, {waitUntil: 'networkidle2'});
        await waitForConsentForm(publicPage);

        // the participant's data of the request is prefilled (rendered after the data of the consent link is loaded)
        await publicPage.waitForFunction((labels, given) => {
            const label = Array.from(document.querySelectorAll(labels))
                .find((el) => el.textContent.replace(/\s+/g, ' ').replace(/\s*\*$/, '').trim() === 'Vorname');
            return label?.closest('.mb-3')?.querySelector('input')?.value === given;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, labelsSelector(PARTICIPANT_SECTION), kid.given)
            .catch(async (err) => {
                const selector = await getInputSelectorByLabel(publicPage, 'Vorname', PARTICIPANT_SECTION);
                const value = selector ? await publicPage.$eval(selector, (el) => el.value) : '(no field "Vorname")';
                throw new Error(`participant not prefilled: "Vorname" is ${JSON.stringify(value)}, expected "${kid.given}"`,
                    {cause: err});
            });

        // the guardian's data: never prefilled from the addressbook, only from previous registrations of the
        // guardian (the test user may have some, or not)
        await fillByLabel(publicPage, 'Vorname', parentNames.given, undefined, REGISTRANT_SECTION);
        await fillByLabel(publicPage, 'Nachname', parentNames.family, undefined, REGISTRANT_SECTION);

        // preset for a minor (unchecking it shows an error)
        expect(await publicPage.evaluate(() => Array.from(document.querySelectorAll('.registration-container .form-check'))
            .find((el) => el.textContent.trim() === 'Ich bin sorgeberechtigt')?.querySelector('input')?.checked)).toBe(true);
        await clickCheckbox(publicPage, CONSENT_TEXT);
        await clickRegister(publicPage);

        await waitForModal(publicPage, 'Erfolg');
        expect(await getRegistrations()).toEqual([{id: expect.any(String), status: STATUS_CONFIRMED}]);
    }, 180000);

    test('the consent link is used up', async () => {
        await publicPage.goto(consentLink, {waitUntil: 'networkidle2'});
        await publicPage.waitForFunction(() => document.body.innerText.includes('Dieser Bestätigungslink ist ungültig oder abgelaufen.'),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    }, 180000);
});

describe('expired links', () => {
    // minimum lifetime of the links (EventManager config jwtTtl)
    const TTL = 60;
    let configId = null;
    let formUrl = null;
    let expiredConsentLink = null;

    beforeAll(async () => {
        configId = await page.evaluate(async (ttl) => {
            const app = Tine.Tinebase.appMgr.get('EventManager');
            const config = await Tine.Admin.saveConfig({application_id: app.id, name: 'jwtTtl', value: String(ttl)});
            return config.id;
        }, TTL);
    });

    afterAll(async () => {
        if (configId) {
            await page.evaluate((id) => Tine.Admin.deleteConfigs([id]), configId);
        }
    });

    test('links expire after jwtTtl', async () => {
        formUrl = await requestConsent(kid2);
        expiredConsentLink = await getConsentLink(kid2);

        // wait until the consent link has expired
        const deadline = Date.now() + (TTL + 30) * 1000;
        let expired = false;
        while (!expired && Date.now() < deadline) {
            await new Promise((resolve) => setTimeout(resolve, 5000)); // the link lifetime has to pass
            await publicPage.goto(expiredConsentLink, {waitUntil: 'networkidle2'});
            expired = await publicPage.evaluate(() => document.body.innerText.includes('Dieser Bestätigungslink ist abgelaufen.'));
        }
        expect(expired).toBe(true);
    }, 240000);

    test('an expired consent link offers a new link', async () => {
        // the page of the expired link (see above)
        await Promise.all([
            publicPage.waitForNavigation({waitUntil: 'networkidle2'}),
            lib.clickOnElementWithLabel(publicPage, 'form button', 'Neuen Link senden'),
        ]);
        await publicPage.waitForFunction(() => document.body.innerText.includes('Wir haben Ihnen einen neuen Link gesendet.'),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

        const newLink = await getConsentLink(kid2, expiredConsentLink);
        expect(newLink).toEqual(expect.stringContaining('/EventManager/registration/parentConsent/confirm/'));
        await publicPage.goto(newLink, {waitUntil: 'networkidle2'});
        await waitForConsentForm(publicPage);
    }, 180000);

    test('an expired link of the email verification offers a new link', async () => {
        // the link of the email verification with the expired token
        await publicPage.goto(formUrl, {waitUntil: 'networkidle2'});
        await waitForModal(publicPage, 'Link abgelaufen');
        const expiredToken = await getTabToken(publicPage);
        // logged in: the new link comes directly (otherwise by email) -> registration form with a new token
        await Promise.all([
            publicPage.waitForNavigation({waitUntil: 'networkidle2'}),
            lib.clickOnElementWithLabel(publicPage, '.modal.show button', 'Neuen Link senden'),
        ]);
        await publicPage.waitForSelector('.registration-container', {visible: true});
        // the token is not in the address any more: the tab holds the new one
        expect(publicPage.url()).not.toContain(expiredToken);
        expect(await getTabToken(publicPage)).not.toEqual(expiredToken);
    }, 180000);
});
