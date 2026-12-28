import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

// Screenshots of the user manual of crew scheduling (docs/users/manual/va_CrewScheduling.md), with the demo data of
// crew scheduling (club events with roles like "Bar", polls of the roles).
// NOTE: the other test files run at the same time with the same user: the test changes nothing - no period chosen
//       (it is saved as a state of the user), no role column hidden, dialogs are cancelled, a dragged token is dropped
//       on the event (no change).
// NOTE: the demo data has the events of the weeks around the day it was created (two weeks back, some weeks ahead,
//       see CrewScheduling_Setup_DemoData): which event is the first one of the period depends on the date - the test
//       doesn't expect a certain event.

const APP = '.t-app-crewscheduling';
const GRID = `${APP} .cs-event-member-grid`;
const PANEL = `${APP} .cs-member-selection-panel`;
const DIR = 'screenshots/Dienstplanung';
const timeout = () => lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY');
// the event types of the demo data (German names)
const EVENT_TYPES = ['Clubnacht', 'Partynacht', 'Konzert', 'Clubkonzert', 'Aftershow-Party', 'Aufbau', 'Poetry Slam',
    'Private Veranstaltung', 'Hallenflohmarkt'];

// headless Chrome opens windows with 640 x 402 px outside, whatever their viewport - the grids of a window that small
// show the details of a clicked row in the whole window (isSmallLayout()) instead of selecting it
const setWindowSize = async (popup, width, height) => {
    const session = await popup.createCDPSession();
    try {
        const {windowId} = await session.send('Browser.getWindowForTarget');
        await session.send('Browser.setWindowBounds', {windowId, bounds: {width, height}});
    } finally {
        await session.detach();
    }
};

// Ext hides lists and menus by visibility (and moves them out of sight) - they keep their size
const waitForHidden = (page, selector, text) => page.waitForFunction((selector, text) => ![...document
    .querySelectorAll(selector)].some((el) => {
    const rect = el.getBoundingClientRect();
    return el.textContent.trim() === text && rect.width > 0 && rect.right > 0 && rect.bottom > 0
        && getComputedStyle(el).visibility !== 'hidden';
}), {timeout: timeout()}, selector, text);

// the cell of the event itself in the row of the first event
const getFirstEventCell = () => global.page.waitForFunction((grid) => document
    .querySelector(`${grid} .x-grid3-row`)?.querySelector('td.cs-members-event-wrap') || null,
{timeout: timeout()}, GRID);

// the first cell of a role (its column has the class x-grid3-td-:<key of the role>) that some of the members can
// take, but not all of them
// NOTE: who has time for an event and who is assigned to it already is different in each installation of the demo data:
//       nobody may be left for the cell of the first event - the members are empty after its selection then
const getCellWithMembers = (roleKey) => global.page.waitForFunction((grid, roleKey) => {
    const members = Ext.ComponentMgr.all.items.find((cmp) => cmp.csMembersStore)?.csMembersStore.data.items || [];
    return [...document.querySelectorAll(`${grid} .x-grid3-row td[class~="x-grid3-td-:${roleKey}"]`)].find((td) => {
        const cellId = td.querySelector('.cs-members-cell')?.id;
        const count = members.filter((member) => {
            const usages = member.data.user_id?.possibleUsages;
            return cellId && Array.isArray(usages) && usages.includes(cellId);
        }).length;
        return count && count < members.length;
    }) || null;
}, {timeout: timeout()}, GRID, roleKey);

// the overflow menu » of the toolbar - its button opens no menu while the last one fades out and for 250 ms after it
// (Ext.Button), the tests are fast enough to click it in that time
const openOverflowMenu = async () => {
    await global.page.waitForFunction((selector) => {
        const button = Ext.getCmp(document.querySelector(selector)?.id);
        return button && !button.hasVisibleMenu() && !button.ignoreNextClick;
    }, {timeout: timeout()}, `${APP} .x-toolbar-more`);
    await lib.clickOnElement(global.page, `${APP} .x-toolbar-more .x-btn-text`);
};

// the item "more actions" of the overflow menu » of the toolbar: Export, Automatische Planung
const openMoreActions = async () => {
    await openOverflowMenu();
    const item = await global.page.waitForFunction(() => [...document.querySelectorAll('.x-menu-list-item')]
        .find((el) => el.getBoundingClientRect().width > 0 && el.querySelector('.x-menu-item-arrow, a.x-menu-item-arrow')
            || (el.getBoundingClientRect().width > 0 && !el.textContent.trim())) || null, {timeout: timeout()});
    await item.asElement().hover();
    await expectPuppeteer(global.page).toMatchElement('.x-menu-item-text', {text: 'Automatische Planung', visible: true});
};

// the dialog of the polls - the toolbar of the narrow left panel shows the button in its overflow menu
const openPollsDialog = async () => {
    await openOverflowMenu();
    const polls = await lib.getEditDialog('Umfragen', global.page, {selector: '.x-menu-item-text'});
    await setWindowSize(polls, 1920, 1080);
    await polls.waitForFunction(() => [...document.querySelectorAll('.x-grid3-row')]
        .some((row) => /Stagehand/.test(row.textContent)), {timeout: timeout()});
    return polls;
};

// the row of the open poll of a role in the dialog of the polls
const getPollRow = (polls, role) => polls.waitForFunction((role) => [...document.querySelectorAll('.x-grid3-row')]
    .find((row) => row.querySelector('.x-grid3-cell-inner')?.textContent.trim() === role
        && /nein/.test(row.textContent)) || null, {timeout: timeout()}, role);

// The period and the shown role columns are saved for the user, crew scheduling starts with them.
// test/CrewScheduling/crewScheduling.test.js changes both at the same time as the same user: without the columns of the
// demo data the tests below find no cell. So this client starts without them, and keeps its own ones to itself (crew
// scheduling saves the columns when it builds them): the other test would start with them.
const useOwnView = () => global.page.evaluate(() => {
    const provider = Ext.state.Manager.getProvider();
    delete provider.state['CrewScheduling-MainScreen-period'];
    delete provider.state['CrewScheduling-EventMembersGrid'];
    provider.set = async (name, value) => {
        provider.state[name] = value;
    };
});

beforeAll(async () => {
    await lib.getBrowser();
    await useOwnView();
    await lib.openAppMenu(global.page);
    await expectPuppeteer(global.page).toClick('div.application-menu-item__text', {text: 'Dienstplanung'});
    await lib.closeModalDialogs(global.page);
    await global.page.waitForFunction((grid, panel) => document.querySelectorAll(`${grid} .x-grid3-row`).length
        && document.querySelectorAll(`${panel} .cs-member-token`).length, {timeout: timeout()}, GRID, PANEL);
    await lib.waitForAppReady(global.page);
});

afterAll(async () => {
    await lib.closeBrowser();
});

describe('crew scheduling', () => {
    test('main screen', async () => {
        await lib.makeScreenshot(global.page, {path: `${DIR}/1_dienstplanung_overview.png`});
    });

    test('ranges of the period', async () => {
        // the list of the ranges - none is picked (the period is saved as a state of the user), a click on the trigger
        // again closes it
        await lib.clickOnElement(global.page, `${APP} .ux-pp-range .x-form-trigger`);
        await expectPuppeteer(global.page).toMatchElement('.x-combo-list-item', {text: 'Von - Bis', visible: true});
        await lib.makeScreenshot(global.page, {path: `${DIR}/7_dienstplanung_zeitraum.png`});
        await lib.clickOnElement(global.page, `${APP} .ux-pp-range .x-form-trigger`);
        await waitForHidden(global.page, '.x-combo-list-item', 'Von - Bis');
    });

    test('a selected cell: the members who can take it', async () => {
        const countTokens = () => global.page.evaluate((panel) => [...document.querySelectorAll(`${panel} .cs-member-token`)]
            .filter((token) => token.offsetParent).length, PANEL);
        const all = await countTokens();
        await (await getCellWithMembers('SEC')).asElement().click();
        // the members are filtered after the selection
        await global.page.waitForFunction((panel, all) => {
            const shown = [...document.querySelectorAll(`${panel} .cs-member-token`)].filter((token) => token.offsetParent);
            return shown.length && shown.length < all;
        }, {timeout: timeout()}, PANEL, all);
        await lib.makeScreenshot(global.page, {path: `${DIR}/2_dienstplanung_filter.png`});
    });

    test('a member dragged: the cells it can take', async () => {
        const token = await global.page.waitForSelector(`${PANEL} .cs-member-token`, {visible: true, timeout: timeout()});
        const from = await token.boundingBox();
        const grid = await (await global.page.$(GRID)).boundingBox();
        await global.page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
        await global.page.mouse.down();
        await global.page.mouse.move(grid.x + grid.width / 2, grid.y + grid.height / 2, {steps: 10});
        await global.page.waitForFunction((grid) => !!document.querySelector(`${grid} .cs-member-cell-disabled`),
            {timeout: timeout()}, GRID);
        await lib.makeScreenshot(global.page, {path: `${DIR}/13_dienstplanung_ziehen.png`});
        // dropped on the event, which takes no members: no change (dropped back on the members it would be removed from
        // the selected cells)
        const event = await (await getFirstEventCell()).asElement().boundingBox();
        await global.page.mouse.move(event.x + event.width / 2, event.y + event.height / 2, {steps: 10});
        await global.page.mouse.up();
        await global.page.waitForFunction((grid) => !document.querySelector(`${grid} .cs-member-cell-disabled`),
            {timeout: timeout()}, GRID);
        expect(await global.page.evaluate((app) => [...document.querySelectorAll(`${app} .x-btn`)]
            .find((btn) => btn.textContent.trim() === 'Ok')?.classList.contains('x-item-disabled'), APP)).toBe(true);
    });

    test('an event: its event types, site, the roles of its attendees and its configuration of crew scheduling', async () => {
        // a double click on the event opens it
        const cell = (await getFirstEventCell()).asElement();
        const popupPromise = lib.getNewWindow();
        await cell.click({count: 2});
        const dialog = await popupPromise;
        await setWindowSize(dialog, 1920, 1080);
        await dialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-row')]
            .some((row) => row.offsetParent && /Bar|Schichtleitung|Security|Technik/.test(row.textContent)), {timeout: timeout()});
        await lib.makeScreenshot(dialog, {path: `${DIR}/4_dienstplanung_terminarten.png`});
        // the tab of an event with an event type of crew scheduling: the configuration of the roles of its event types
        // (the rows of the tab shown before are hidden now)
        await lib.clickOnElementWithLabel(dialog, '.x-tab-strip-text', 'Dienstplanung');
        await dialog.waitForFunction((types) => [...document.querySelectorAll('.x-grid3-row')]
            .some((row) => row.offsetParent && types.some((type) => row.textContent.includes(type))),
        {timeout: timeout()}, EVENT_TYPES);
        await lib.makeScreenshot(dialog, {path: `${DIR}/5_dienstplanung_termineinstellungen_dienstplanungsreiter.png`});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');
    });

    test('export', async () => {
        await openMoreActions();
        await lib.clickOnElementWithLabel(global.page, '.x-menu-item-text', 'Export');
        await expectPuppeteer(global.page).toMatchElement('.x-window .x-form-cb-label, .x-window label', {text: 'Bar', visible: true});
        await lib.makeScreenshot(global.page, {path: `${DIR}/19_dienstplanung_export.png`});
        await lib.clickOnElementWithLabel(global.page, '.x-window .x-btn-text', 'Abbrechen');
    });
});

describe('polls', () => {
    let polls = null;

    afterAll(async () => {
        if (polls && !polls.isClosed()) {
            await polls.close();
        }
    });

    test('the polls of the roles', async () => {
        polls = await openPollsDialog();
        await lib.makeScreenshot(polls, {path: `${DIR}/14_dienstplanung_umfragen.png`});
    });

    test('the context menu of a poll', async () => {
        await (await getPollRow(polls, 'Stagehand')).asElement().click({button: 'right'});
        await expectPuppeteer(polls).toMatchElement('.x-menu-item-text', {text: 'In Dienstplanung anzeigen', visible: true});
        await lib.makeScreenshot(polls, {path: `${DIR}/17_dienstplanung_umfrage_kontextmenue.png`});
        // a click next to the menu closes it (below the rows of the grid)
        const body = await (await polls.$('.x-grid3-scroller')).boundingBox();
        await polls.mouse.click(body.x + body.width / 2, body.y + body.height - 10);
        await waitForHidden(polls, '.x-menu-item-text', 'In Dienstplanung anzeigen');
    });

    test('a new poll: with the period, sites and event types of crew scheduling or empty', async () => {
        await lib.clickOnElementWithLabel(polls, '.x-btn-text', 'Umfrage hinzufügen');
        await expectPuppeteer(polls).toMatchElement('.modal.bootstrap-scope .form-check-label', {text: 'Leere Umfrage beginnen', visible: true});
        await lib.makeScreenshot(polls, {path: `${DIR}/15_dienstplanung_umfrage_hinzufuegen.png`});
        // cancel: no poll
        await lib.clickOnElementWithLabel(polls, '.modal.bootstrap-scope button', 'Abbrechen');
        await waitForHidden(polls, '.modal.bootstrap-scope .form-check-label', 'Leere Umfrage beginnen');
    });

    test('a poll', async () => {
        await (await getPollRow(polls, 'Stagehand')).asElement().click();
        const dialog = await lib.getEditDialog('Umfrage bearbeiten', polls);
        await setWindowSize(dialog, 1920, 1080);
        await dialog.waitForFunction(() => [...document.querySelectorAll('.x-grid3-row')].filter((row) => row.offsetParent).length > 1,
            {timeout: timeout()});
        await lib.makeScreenshot(dialog, {path: `${DIR}/16_dienstplanung_umfrage.png`});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');
    });

    test('the poll page of a participant', async () => {
        // the personal link of a participant, opened without a session of tine (else it is the admin mode)
        const url = await global.page.evaluate(async () => {
            const result = await Tine.CrewScheduling.searchPolls([], {});
            const poll = result.results.find((p) => p.scheduling_role?.name === 'Stagehand' && !+p.is_closed);
            const recordClass = Tine.Tinebase.data.RecordMgr.get('CrewScheduling', 'Poll');
            return new recordClass(poll).getUrl(poll.participants[0].id);
        });
        const context = await global.browser.createBrowserContext();
        try {
            const pollPage = await context.newPage();
            await pollPage.setViewport(lib.getEnvJson('TEST_RESOLUTION'));
            // without a session the page takes the language (texts) and the locale (dates) of the browser
            await pollPage.setExtraHTTPHeaders({'Accept-Language': 'de'});
            const session = await pollPage.createCDPSession();
            await session.send('Emulation.setLocaleOverride', {locale: 'de-DE'});
            await pollPage.goto(url);
            await pollPage.waitForFunction(() => /Verfügbarkeitsumfrage/.test(document.body.innerText)
                && document.querySelectorAll('.poll-container td, .poll-container th').length > 4, {timeout: timeout()});
            // the page of a poll has no dark mode: the same picture for both
            for (const mode of ['light', 'dark']) {
                await lib.makeScreenshot(pollPage, {path: `${DIR}/18_dienstplanung_umfrageseite_${mode}.png`, onlySingleScreenshot: true});
            }
        } finally {
            await context.close();
        }
    });
});

describe('settings of crew scheduling', () => {
    // NOTE: the apps are opened via the app menu - main screens of apps opened before stay in the DOM
    const openApp = async (name) => {
        await lib.openAppMenu(global.page);
        await lib.clickOnElementWithLabel(global.page, '.application-menu-item__text', name);
    };

    // a node of the tree of CoreData, expanded if it has children
    const clickTreeNode = (text) => lib.clickOnElementWithLabel(global.page, '.t-app-coredata .x-tree-node a span', text);

    // a node of the tree of CoreData that shows a grid of records: a click right after its parent node expanded may
    // get lost (the tree is rendered again) - so click again until the grid shows the record
    // records: one name or several - then the first one of them the grid shows, the name is returned
    const openTreeGrid = async (text, records) => {
        const deadline = Date.now() + timeout();
        let record = null;
        while (!record && Date.now() < deadline) {
            await clickTreeNode(text);
            record = await global.page.waitForFunction((records) => {
                const shown = [...document.querySelectorAll('.t-app-coredata .x-grid3-row .x-grid3-cell-inner')]
                    .filter((el) => el.offsetParent).map((el) => el.textContent.trim());
                return records.find((name) => shown.includes(name)) || null;
            }, {timeout: 3000}, [].concat(records)).then((handle) => handle.jsonValue()).catch(() => null);
        }
        expect(record).not.toBeNull();
        return record;
    };

    test('a scheduling role', async () => {
        await openApp('Stammdaten');
        await clickTreeNode('Dienstplanung');
        await openTreeGrid('Dienstplanungs Rollen', 'Bar');
        const dialog = await lib.getEditDialog('Bar', global.page, {selector: '.t-app-coredata .x-grid3-row .x-grid3-cell-inner', clickCount: 2});
        await setWindowSize(dialog, 1920, 1080);
        await expectPuppeteer(dialog).toMatchElement('label', {text: 'Aktion bei Unterschreitung'});
        await lib.makeScreenshot(dialog, {path: `${DIR}/10_dienstplanung_rolle.png`});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');
    });

    test('an event type', async () => {
        await clickTreeNode('Kalender');
        // the event type "Konzert" of the demo data of crew scheduling: an app may have created an event type with that
        // name already (e.g. ChurchEdition its church event types, without these roles), then the demo data appends the
        // venue (CrewScheduling_Setup_DemoData::_getFreeEventTypeName)
        const eventType = await openTreeGrid('Terminarten', ['Konzert (Kulturhalle)', 'Konzert']);
        const dialog = await lib.getEditDialog(eventType, global.page, {selector: '.t-app-coredata .x-grid3-row .x-grid3-cell-inner', clickCount: 2});
        await setWindowSize(dialog, 1920, 1080);
        await expectPuppeteer(dialog).toMatchElement('.x-grid3-row', {text: 'Stagehand'});
        await lib.makeScreenshot(dialog, {path: `${DIR}/11_dienstplanung_terminart.png`});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');
    });

    test('a contact: favorite days and partners', async () => {
        await openApp('Adressbuch');
        // the app renders its main screen after the click - the quick filter is there only then
        await global.page.waitForFunction(() => [...document.querySelectorAll('.t-app-addressbook input.x-form-search-trigger')]
            .some((el) => { const rect = el.getBoundingClientRect(); return rect.width > 0 && rect.right > 0 && rect.bottom > 0; }),
        {timeout: timeout()});
        await lib.waitForAppReady(global.page);
        await lib.setQuickFilter(global.page, '.t-app-addressbook', 'Krüger');
        const dialog = await lib.getEditDialog('Krüger, Dennis', global.page, {selector: '.t-app-addressbook .x-grid3-row .x-grid3-cell-inner', clickCount: 2});
        await setWindowSize(dialog, 1920, 1080);
        await lib.clickOnElementWithLabel(dialog, '.x-tab-strip-text', 'Dienstplanung');
        await expectPuppeteer(dialog).toMatchElement('label', {text: 'Samstag', visible: true});
        await lib.makeScreenshot(dialog, {path: `${DIR}/12_dienstplanung_kontakt.png`});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');
    });
});
