import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';
import dotenv from 'dotenv';
dotenv.config();

beforeAll(async () => {
    //expect.setDefaultOptions({timeout: 1000});
    await lib.getBrowser('Kalender');
    await expectPuppeteer(page).toClick('.t-app-calendar .tine-mainscreen-centerpanel-west button', {text:'Heute'}); //need for init setup!
});

let appointmentHasConflict = false;

// Clicks a button of the calendar toolbar. If the window is too narrow for all buttons, the button is an item of the
// overflow menu (») instead. Ext renders menus into the body, so the item can't be scoped to .t-app-calendar.
const clickToolbarButton = async (text) => {
    try {
        await expectPuppeteer(page).toClick('.t-app-calendar button', {text});
    } catch (e) {
        await expectPuppeteer(page).toClick('.t-app-calendar .x-btn-image.x-toolbar-more-icon', {visible: true});
        await expectPuppeteer(page).toClick('.x-menu.x-menu-floating:not(.x-hide-offsets) .x-menu-item-text', {text, visible: true});
    }
};

describe('MainScreen', () => {
    test('favorite', async () => {
        await new Promise(r => setTimeout(r, 2000));
        await clickToolbarButton('Blatt');
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page
            , {path: 'screenshots/Kalender/2_kalender_favoriten_ausschnit.png', clipTo: '.t-app-calendar .tine-mainscreen-centerpanel-west-treecards'}
        );
    });

    test('filter', async () => {
        await lib.makeScreenshot(page, {path: 'screenshots/StandardBedienhinweise/2_standardbedienhinweise_kalender_filterliste.png'});
    });

    test('months', async () => {
        await expectPuppeteer(page).toClick('.t-app-calendar button', {text: 'Woche'});
        await lib.makeScreenshot(
            page, {path: 'screenshots/Kalender/14_kalender_ansicht.png',
            // the buttons of the views (Tag, Woche, Monat) at the right of the toolbar of the calendar
            clipTo: '.t-app-calendar .tine-mainscreen-centerpanel-center .x-toolbar-right-row', clipPadding: 40}
        );
        await expectPuppeteer(page).toClick('.t-app-calendar button', {text: 'Monat'});
        await new Promise(r => setTimeout(r, 2000));
        await lib.makeScreenshot(page, {path: 'screenshots/Kalender/1_kalender_monatsuebersicht.png'});
        await new Promise(r => setTimeout(r, 2000));
    });

    test('details panel', async () => {
        try {
            await expectPuppeteer(page).toClick('.t-app-calendar .cal-daysviewpanel-event-body', {text: 'Test Event'});
            await new Promise(r => setTimeout(r, 1000));
            await lib.makeScreenshot(page, {path: 'screenshots/Kalender/13_kalender_termin_info.png'});
        } catch (e) {
            console.log('No Test Event found!')
        }
    });

    test('mini calendar', async () => {
        await lib.makeScreenshot(
            page, {path: 'screenshots/Kalender/4_kalender_minikalender.png',
                clipTo: '.t-app-calendar .tine-mainscreen-centerpanel-west .x-date-picker'}
        );
    });

    test('add attendee', async () => {
        await expectPuppeteer(page).toClick('.t-app-calendar .x-grid3-cell-inner.x-grid3-col-user_id', {text: 'Teilnehmende hinzufügen'});
        await new Promise(r => setTimeout(r, 1000));
        await page.click('.x-cal-attendee-filter-grid .x-form-trigger.x-form-arrow-trigger');
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(
            page, {path: 'screenshots/Kalender/Kalender_teilnehmer_hinzu.png',
            // the attendee filter with the list of the attendee types
            clipTo: ['.t-app-calendar .x-cal-attendee-filter-grid', '.x-combo-list']}
        );
    });

    test('time beam', async () => {
        await clickToolbarButton('Zeitstrahl');
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Kalender/5_kalender_termine_listenansicht.png'});
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(page).toClick('.t-app-calendar .tine-mainscreen-centerpanel-west button', {text:'Heute', visible: true});
    });
});

describe('editDialog', () => {

    let newPage;
    test('new event', async () => {
        await new Promise(r => setTimeout(r, 3000));
        newPage = await lib.getEditDialog('Termin hinzufügen');
        await new Promise(r => setTimeout(r, 5000));
        await newPage.type('input[name=summary]', 'Test Event');
        await lib.makeScreenshot(newPage, {path: 'screenshots/Kalender/6_kalender_neuer_termin.png'});
        await newPage.click('[id^=CalendarEditDialogContainerSelectorext]');
        await new Promise(r => setTimeout(r, 1000));
        await expectPuppeteer(newPage).toClick('.x-layer.x-combo-list .x-combo-list-item', {text: 'Andere Kalender wählen...'});
        await new Promise(r => setTimeout(r, 2000));
        let collapseTree = await newPage.$$('.x-tree-node-el.x-unselectable.x-tree-node-collapsed');
        for (let i = 0; i < collapseTree.length; i++) {
            await collapseTree[i].click();
            await new Promise(r => setTimeout(r, 500));
        }
        await newPage.mouse.move(0, 0);
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(newPage, {path: 'screenshots/Kalender/7_kalender_neuer_termin_kalenderauswahl.png'});
        await expectPuppeteer(newPage).toClick('.x-window.x-window-plain.x-resizable-pinned button', {text: 'Abbrechen'});
    });

    test('add attendees', async () => {
        let viewport = await newPage.viewport();
        await lib.makeScreenshot(
            newPage, {path: 'screenshots/Kalender/8_kalender_teilnehmer_hinzu.png',
            clip: {x: 0, y: viewport.height * 1 / 3, width: viewport.width, height: viewport.height * 2 / 3}}
        );
        await newPage.waitForSelector('.x-grid3-row.x-cal-add-attendee-row.x-grid3-row-last .x-grid3-cell-inner.x-grid3-col-user_type');
        await newPage.click('.x-grid3-row.x-cal-add-attendee-row.x-grid3-row-last .x-grid3-cell-inner.x-grid3-col-user_type');
        await newPage.waitForSelector('.x-combo-list-item ');
        await lib.makeScreenshot(
            newPage, {path: 'screenshots/Kalender/9_kalender_termin_teilnehmertyp.png',
            clip: {x: 0, y: viewport.height * 1 / 3, width: viewport.width, height: viewport.height * 2 / 3}}
        );
        await newPage.click('.x-grid3-row.x-cal-add-attendee-row.x-grid3-row-last .x-grid3-cell-inner.x-grid3-col-user_id');
        await new Promise(r => setTimeout(r, 2000));
        await newPage.click('.x-form-field-wrap.x-form-field-trigger-wrap.x-trigger-wrap-focus .x-form-trigger.x-form-arrow-trigger');
        await newPage.waitForSelector('.cal-attendee-picker-combo-list-item');
        let atttendee = await newPage.$$('.cal-attendee-picker-combo-list-item');
        await atttendee[1].click();
        await new Promise(r => setTimeout(r, 2000));
    });

    test('user view', async () => {
        // First, change view to "Admin, tine ® (Teilnehmer*in)", then back to "Organisator*in".
        const currentUser = await lib.getCurrentUser(newPage);
        const attendeeText = `${currentUser.accountDisplayName} (Teilnehmer*in)`;
        await newPage.click('.x-form-trigger.x-form-arrow-trigger:has(+ input[name=perspective])');
        await expectPuppeteer(newPage).toMatchElement('.x-combo-list-item', {text: attendeeText});
        await expectPuppeteer(newPage).toClick('.x-combo-list-item', {text: attendeeText});
        await new Promise(r => setTimeout(r, 1000));
        await newPage.click('.x-form-trigger.x-form-arrow-trigger:has(+ input[name=perspective])');
        await expectPuppeteer(newPage).toMatchElement('.x-combo-list-item', {text:'Organisator*in'})
        await expectPuppeteer(newPage).toClick('.x-combo-list-item', {text:'Organisator*in'})
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(newPage, {path: 'screenshots/Kalender/10_kalender_termin_anderer_organisator.png'});
    });

    test('save event', async () => {
        // TODO: Get rid of this pause.
        await new Promise(r => setTimeout(r, 1000));
        await lib.clickOnElementWaitPageClosed(newPage, 'button', 'Ok');
        appointmentHasConflict = await checkForAppointmentConflict(page);
        if (appointmentHasConflict) throw new Error('Appointment "Test Event" already exists !!');
    });
});

// clicks a button that shows another period and waits until its events are loaded
// NOTE: the calendar loads 200 ms after the click and removes the events meanwhile. Without waiting for this load, the
//       test finds the event of the load before, and a right click after the 200 ms meets the empty grid: its context
//       menu has a disabled "Termin löschen".
const clickAndWaitForEvents = async (click) => {
    await Promise.all([
        page.waitForRequest((request) => (request.postData() || '').includes('"Calendar.searchEvents"'),
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}),
        click(),
    ]);
    await lib.waitForNetworkIdle(page, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
};

// the week of the test event: "Heute" shows the week of today in the time zone of the browser, the event is created
// today in the time zone of the user (Europe/Berlin) - on Sunday between 23:00 and 24:00 UTC the browser (UTC) is still
// in the week before (the event is on Monday): then the next week is shown
const showWeekOfTestEvent = async () => {
    await clickAndWaitForEvents(() => expectPuppeteer(page)
        .toClick('.t-app-calendar .tine-mainscreen-centerpanel-west button', {text: 'Heute'}));
    const shown = await page.waitForFunction(() => [...document.querySelectorAll('.t-app-calendar .cal-daysviewpanel-event-body')]
        .some((el) => el.textContent.trim() === 'Test Event' && el.getBoundingClientRect().width > 0),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}).catch(() => null);
    if (!shown) {
        const next = await page.waitForFunction(() => [...document.querySelectorAll('.t-app-calendar .x-tbar-page-next')]
            .find((el) => el.getBoundingClientRect().width > 0) || null, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await clickAndWaitForEvents(() => next.asElement().click());
    }
};

describe('context menu', () => {
    test('email', async () => {
        if (appointmentHasConflict) throw new Error('appointment conflict, skipping this test');
        await clickToolbarButton('Blatt');
        await new Promise(r => setTimeout(r, 2000));
        await expectPuppeteer(page).toClick('.t-app-calendar button', {text: 'Woche'});
        await new Promise(r => setTimeout(r, 2000));
        await showWeekOfTestEvent();
        await lib.clickOnElementWithLabel(page, '.t-app-calendar .cal-daysviewpanel-event-body', 'Test Event', {button: 'right'});

        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Kalender/11_kalender_termin_kontextmenue.png'});
    });

    test('set answer', async () => {
        if (appointmentHasConflict) throw new Error('appointment conflict, skipping this test');
        let answer = await expectPuppeteer(page).toMatchElement('.x-menu.x-menu-floating:not(.x-hide-offsets) .x-menu-item-text', {text: 'Meine Antwort setzen'});
        await answer.hover();
        answer = await expectPuppeteer(page).toMatchElement('.x-menu.x-menu-floating:not(.x-hide-offsets) .x-menu-item-text', {text: 'Keine Antwort'});
        await answer.hover();
        await new Promise(r => setTimeout(r, 1000));
        await lib.makeScreenshot(page, {path: 'screenshots/Kalender/12_kalender_termin_antworten.png'});
    });

    test('delete event', async () => {
        if (appointmentHasConflict) throw new Error('appointment conflict, skipping this test');
        await clickToolbarButton('Blatt');
        await page.waitForSelector('.ext-el-mask', {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await expectPuppeteer(page).toClick('.t-app-calendar button', {text: 'Woche'});
        await page.waitForSelector('.ext-el-mask', {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await showWeekOfTestEvent();
        await page.waitForSelector('.ext-el-mask', {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});

        // Wait for the event, right-click it, then select "Termin löschen".
        await lib.clickOnElementWithLabel(page, '.t-app-calendar .cal-daysviewpanel-event-body', 'Test Event', {button: 'right'});
        const menuSelector = '.x-menu.x-menu-floating:not(.x-hide-offsets)';
        await page.waitForSelector(menuSelector, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await expectPuppeteer(page).toClick(`${menuSelector} .x-menu-item-text`, {text: 'Termin löschen'});
        // Confirm deletion.
        await page.waitForSelector('.modal.vue-message-box.show', {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
        await expectPuppeteer(page).toClick('.modal-dialog .modal-footer button', {text: 'Ja'});
        // Wait until the dialog is closed.
        await page.waitForSelector('.modal.vue-message-box:not(.show)', {timeout: lib.getEnvInt('TEST_TIMEOUT_MASK')});
    });
});

describe('poll client', () => {
    test.skip('main page', async () => {
        await page.mouse.move(0, 0);
        await page.goto(process.env.TEST_URL+ '/Calendar/view/poll/1ecd9fe7e338a794166e8ccb3849d43b45814fa2', {waitUntil: 'domcontentloaded'}); //@todo need other event_ID!
        await page.waitForSelector('.container');
        await page.mouse.move(0, 0);
        await new Promise(r => setTimeout(r, 500));
        await lib.makeScreenshot(page, {path: 'screenshots/Kalender/15_kalender_umfrage_link.png'})
    })
});

async function checkForAppointmentConflict(page) {
    try {
        await page.waitForSelector('.modal.vue-message-box.show', {
            timeout: lib.getEnvInt('TEST_TIMEOUT_MODAL_DIALOG'),
        });
        return true;
    } catch {
        return false;
    }
}

afterAll(async () => {
    await lib.closeBrowser();
});