import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

/**
 * E2E tests for CrewScheduling (Dienstplanung)
 *
 * The tests create their own demo data (contacts, lists, scheduling roles, event type and events)
 * via API and remove it again afterwards. Data left over from aborted runs is removed before.
 *
 * Data:
 *   role A: Anna, Bert       role B: Bert, Cora
 *   event 1 + 2: event type requiring one attendee of role A and one of role B
 */

const PREFIX = 'E2E-CS';
const sfx = `${PREFIX}-${Math.round(Math.random() * 10000000)}`;

// NOTE: main screens of apps opened before stay in the DOM (hidden), so generic selectors must be scoped to the app
const APP = '.t-app-crewscheduling';
const GRID = `${APP} .cs-event-member-grid`;
const PANEL = `${APP} .cs-member-selection-panel`;
const FILTER_FIELD = `${APP} input.cs-member-filter`;
const BUTTON = `${APP} .x-btn-text`;
// the action of the dialog of the polls for a new poll like the selected one
const NEXT_PERIOD = 'Umfrage für Folgezeitraum erstellen';

// NOTE: the grid stores the visible roles (keys) when a role column is toggled - roles not in there are hidden, so
//       the roles of the next run (other keys) would be hidden if the state stayed
const GRID_STATE_ID = 'CrewScheduling-EventMembersGrid';
// NOTE: crew scheduling starts with the period chosen last - the events of the test are in the current month (the
//       period without a state)
const PERIOD_STATE_ID = 'CrewScheduling-MainScreen-period';
// NOTE: waits for the clear on the server - Ext.state.Manager.clear() doesn't return the promise of the provider in
//       all branches. The client reloads after it (beforeAll): a request still running then got no end in the CI,
//       the network of the page didn't get idle ("pending requests: Tinebase.clearState").
const clearGridState = () => global.page.evaluate((stateIds) => Promise.all(stateIds.map((stateId) =>
    Ext.state.Manager.getProvider().clear(stateId))), [GRID_STATE_ID, PERIOD_STATE_ID]);

let data = null;

/**
 * removes all demo data of this test (also from aborted runs)
 * NOTE: runs in page context
 */
const deleteDemoData = async (prefix) => {
    const ids = (response) => (response?.results || []).map((r) => r.id);
    const period = {from: `${new Date().getFullYear() - 1}-01-01 00:00:00`, until: `${new Date().getFullYear() + 2}-01-01 00:00:00`};

    const events = ids(await Tine.Calendar.searchEvents([
        {field: 'query', operator: 'contains', value: prefix},
        {field: 'period', operator: 'within', value: period}
    ], {}));
    if (events.length) await Tine.Calendar.deleteEvents(events);

    const types = ids(await Tine.Calendar.searchEventTypes([{field: 'name', operator: 'startswith', value: prefix}], {}));
    if (types.length) await Tine.Calendar.deleteEventTypes(types);

    const polls = ids(await Tine.CrewScheduling.searchPolls([{field: 'description', operator: 'startswith', value: prefix}], {}));
    if (polls.length) await Tine.CrewScheduling.deletePolls(polls);

    const roles = ids(await Tine.CrewScheduling.searchSchedulingRoles([{field: 'name', operator: 'startswith', value: prefix}], {}));
    if (roles.length) await Tine.CrewScheduling.deleteSchedulingRoles(roles);

    const lists = ids(await Tine.Addressbook.searchLists([{field: 'name', operator: 'startswith', value: prefix}], {}));
    if (lists.length) await Tine.Addressbook.deleteLists(lists);

    const contacts = ids(await Tine.Addressbook.searchContacts([{field: 'n_given', operator: 'startswith', value: prefix}], {}));
    if (contacts.length) await Tine.Addressbook.deleteContacts(contacts);
};

/**
 * creates demo data
 * NOTE: runs in page context
 */
const createDemoData = async (sfx) => {
    const addressbookId = Tine.Addressbook.registry.get('defaultAddressbook').id;
    const calendarId = Tine.Calendar.registry.get('defaultContainer').id;

    const saveContact = (name) => Tine.Addressbook.saveContact({n_given: sfx, n_family: name, container_id: addressbookId});
    const [anna, bert, cora] = await Promise.all([saveContact('Alpha Anna'), saveContact('Beta Bert'), saveContact('Gamma Cora')]);

    const saveList = (name, members) => Tine.Addressbook.saveList({name: `${sfx} ${name}`, type: 'list', members: members.map((c) => c.id), container_id: addressbookId});
    const listA = await saveList('Gruppe A', [anna, bert]);
    const listB = await saveList('Gruppe B', [bert, cora]);

    // NOTE: keys must be unique, column ids get matched against them
    const keyPrefix = String.fromCharCode(...[0, 0].map(() => 65 + Math.floor(Math.random() * 26)));
    const saveRole = (name, order, list) => Tine.CrewScheduling.saveSchedulingRole({
        key: `${keyPrefix}${name}`,
        name: `${sfx} Rolle ${name}`,
        order,
        role_attendee_required_groups: [{group: list.id}],
        role_attendee_required_groups_operator: 'OR'
    });
    const roleA = await saveRole('A', 1, listA);
    const roleB = await saveRole('B', 2, listB);

    const eventType = await Tine.Calendar.saveEventType({
        short_name: keyPrefix,
        name: `${sfx} Typ`,
        cs_role_configs: [roleA, roleB].map((role) => ({scheduling_role: role.id, num_required_role_attendee: 1}))
    });

    // NOTE: events must be in the current month (default period of crew scheduling)
    const saveEvent = (name, day) => {
        const dtstart = new Date();
        dtstart.setDate(day);
        dtstart.setHours(10, 0, 0, 0);
        const dtend = new Date(dtstart.getTime() + 3600000);
        return Tine.Calendar.saveEvent({
            summary: `${sfx} ${name}`,
            dtstart: dtstart.format('Y-m-d H:i:s'),
            dtend: dtend.format('Y-m-d H:i:s'),
            container_id: calendarId,
            event_types: [{event_type: eventType.id}]
        });
    };
    // NOTE: the quick search matches each word on its own (AND), so the names must differ in whole words
    //       (e.g. "Messe 2" would also match "E2E-CS-… Messe 1", as the prefix contains a "2")
    const event1 = await saveEvent('Frühmesse', 15);
    const event2 = await saveEvent('Abendmesse', 16);

    const contact = (c) => ({id: c.id, name: c.n_fileas});
    return {
        anna: contact(anna), bert: contact(bert), cora: contact(cora),
        roleA: {id: roleA.id, name: roleA.name}, roleB: {id: roleB.id, name: roleB.name},
        event1: {id: event1.id, summary: event1.summary}, event2: {id: event2.id, summary: event2.summary}
    };
};

/**
 * returns names of all member tokens shown in the member selection panel (only demo data)
 */
const getPanelMembers = async () => global.page.evaluate((panel, sfx) => {
    return Array.from(document.querySelectorAll(`${panel} table.cs-member-token`))
        .map((token) => token.querySelector('.cs-name').textContent.trim())
        .filter((name) => name.includes(sfx))
        .sort();
}, PANEL, sfx);

/**
 * waits until the member selection panel shows exactly the given members
 */
const waitForPanelMembers = async (members) => {
    const expected = members.map((m) => m.name).sort();
    try {
        await global.page.waitForFunction((panel, sfx, expected) => {
            const names = Array.from(document.querySelectorAll(`${panel} table.cs-member-token`))
                .map((token) => token.querySelector('.cs-name').textContent.trim())
                .filter((name) => name.includes(sfx))
                .sort();
            return JSON.stringify(names) === JSON.stringify(expected);
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, PANEL, sfx, expected);
    } catch (err) {
        const filter = await global.page.evaluate((sel) => document.querySelector(sel)?.value, FILTER_FIELD);
        throw new Error(`member panel shows [${await getPanelMembers()}], expected [${expected}] (name filter: "${filter}")`, {cause: err});
    }
};

/**
 * returns the counts shown in the member tokens of the member selection panel {name: count}
 */
const getPanelCounts = async () => global.page.evaluate((panel) => {
    return Object.fromEntries(Array.from(document.querySelectorAll(`${panel} table.cs-member-token`)).map((token) => [
        token.querySelector('.cs-name').textContent.trim(),
        token.querySelector('.cs-count').textContent.trim()
    ]));
}, PANEL);

const waitForPanelCount = async (member, count) => {
    try {
        await global.page.waitForFunction((panel, name, count) => {
            const token = Array.from(document.querySelectorAll(`${panel} table.cs-member-token`))
                .find((t) => t.querySelector('.cs-name').textContent.trim() === name);
            return token?.querySelector('.cs-count').textContent.trim() === count;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, PANEL, member.name, String(count));
    } catch (err) {
        const shown = (await getPanelCounts())[member.name];
        const state = JSON.stringify(await getCountState(member));
        throw new Error(`count of "${member.name}" is "${shown}", expected "${count}" - ${state}`, {cause: err});
    }
};

/**
 * what the count of a member in the panel is made of - reported when the panel shows another count (seldom in the CI,
 * not reproduced locally): the panel shows the count of the member record, which is updated from the member tokens in
 * the grid (EventMembersGrid.getMemberCount()) after the cells are rendered (async, a cell is a proxy until then)
 */
const getCountState = async (member) => global.page.evaluate((app, name) => {
    const mainScreen = Ext.getCmp(document.querySelector(app)?.id);
    const gridEl = mainScreen?.membersGrid?.getEl()?.dom;
    if (!gridEl) return {mainScreen: !!mainScreen};
    const record = (mainScreen.csMembersStore.snapshot?.items || mainScreen.csMembersStore.data.items)
        .find((r) => r.get('user_id')?.n_fileas === name);
    const panelEl = mainScreen.memberSelectionPanel.getEl().dom;
    const panelCounts = Array.from(panelEl.querySelectorAll('table.cs-member-token .cs-count'))
        .map((el) => el.textContent.trim());
    return {
        gridTokens: Array.from(gridEl.querySelectorAll('table.cs-member-token'))
            .filter((t) => t.querySelector('.cs-name')?.textContent.trim() === name).length,
        gridCellsRendering: gridEl.querySelectorAll('.html-proxy').length,
        recordCount: record ? record.get('user_id').count : 'no record',
        // NOTE: the token template prefers the count of the attendee over the one of its user_id
        recordOwnCount: record?.get('count'),
        // the panel once showed 0 for all members (also for those with tokens in the grid)
        panelZeros: `${panelCounts.filter((c) => c === '0').length} of ${panelCounts.length}`,
        panelBound: !!mainScreen.memberSelectionPanel.dataView.store,
        loads: {started: mainScreen.loadsStarted, finished: mainScreen.loadsFinished},
    };
}, APP, member.name);

/**
 * returns summaries of the demo events shown in the grid
 * NOTE: runs in page context
 */
const gridEvents = (grid, summaries) => {
    const rows = Array.from(document.querySelectorAll(`${grid} .x-grid3-row`)).filter((row) => row.offsetParent !== null);
    return summaries.filter((summary) => rows.some((row) => row.textContent.includes(summary))).sort();
};

const getGridEvents = async () => global.page.evaluate(gridEvents, GRID, [data.event1.summary, data.event2.summary]);

const waitForGridEvents = async (events) => {
    const expected = events.map((e) => e.summary).sort();
    try {
        await global.page.waitForFunction(`JSON.stringify((${gridEvents})(${JSON.stringify(GRID)}, ${JSON.stringify([data.event1.summary, data.event2.summary])})) === ${JSON.stringify(JSON.stringify(expected))}`,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
    } catch (err) {
        throw new Error(`grid shows [${await getGridEvents()}], expected [${expected}]`, {cause: err});
    }
};

/**
 * selector of the drop zone (members cell) of given event and role
 */
const cellSelector = (event, role) => `${GRID} [id="${event.id}:${role.id}"]`;

const panelTokenHandle = async (member) => {
    const handle = await global.page.waitForFunction((panel, name) => {
        return Array.from(document.querySelectorAll(`${panel} table.cs-member-token`))
            .find((t) => t.querySelector('.cs-name').textContent.trim() === name) || null;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, PANEL, member.name);
    return handle.asElement();
};

const cellTokenHandle = async (event, role) => {
    const selector = `${cellSelector(event, role)} table.cs-member-token`;
    await global.page.waitForSelector(selector, {visible: true});
    return global.page.$(selector);
};

/**
 * drags the element onto the target element like a user does (Ext.dd needs some mouse moves)
 * NOTE: the elements are looked up again until both are shown - member tokens get rerendered (e.g. after the
 *       selection changed), a handle looked up before can be detached already (no bounding box)
 * NOTE: the elements are scrolled into view and the points are hit tested - the grid shows all crew scheduling events
 *       of the month (e.g. the demo data of the customer branches) and scrolls back to the top when it is rerendered
 *       (e.g. after saving). A token in the hidden part of the grid has a bounding box too, but the mouse would press
 *       on the element above it and select text instead of dragging.
 *
 * @param {Function} getSource - async, returns the element handle to drag
 * @param {Function} getTarget - async, returns the element handle to drop onto
 */
const dragAndDrop = async (getSource, getTarget) => {
    const page = global.page;
    const timeout = lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    const deadline = Date.now() + timeout;
    // center of the element if it is shown there (not covered or scrolled away), null otherwise
    const getHitPoint = async (handle) => {
        if (!handle) return null;
        await handle.evaluate((el) => el.isConnected && el.scrollIntoView({block: 'nearest', inline: 'nearest'}));
        const box = await handle.boundingBox();
        if (!box) return null;
        const point = {x: box.x + box.width / 2, y: box.y + box.height / 2};
        const isHit = await handle.evaluate((el, x, y) => el.contains(document.elementFromPoint(x, y)), point.x, point.y);
        return isHit ? point : null;
    };
    let from = null;
    let to = null;
    for (;;) {
        const sourceHandle = await getSource();
        const targetHandle = await getTarget();
        // NOTE: scroll both into view first, scrolling one could move the other
        await getHitPoint(sourceHandle);
        to = await getHitPoint(targetHandle);
        from = await getHitPoint(sourceHandle);
        if (from && to) break;
        if (Date.now() > deadline) {
            throw new Error(`dragAndDrop: ${from ? 'target' : 'source'} not shown (or covered) after ${timeout}ms`);
        }
        await new Promise((resolve) => setTimeout(resolve, 100));
    }

    await page.mouse.move(from.x, from.y);
    await page.mouse.down();
    await page.mouse.move(from.x + 10, from.y + 10, {steps: 5});
    await page.mouse.move(to.x, to.y, {steps: 20});
    await page.mouse.up();
};

/**
 * waits until the drag operation is finished (drag proxy is hidden)
 * NOTE: drag proxies are rendered into the body (not into the app), so they can't be scoped to the app.
 *       waitForElement waits until *all* proxies are hidden, i.e. no drag operation is running anywhere.
 * NOTE: possible drop cells of members selected in the member panel stay masked after dropping
 */
const waitForDragFinished = async () => {
    await lib.waitForElement(global.page, '.x-dd-drag-proxy', {hidden: true});
};

/**
 * returns the load counters of the crew scheduling main screen ({started, finished}, 0 before it is rendered)
 */
const getLoadState = async () => global.page.evaluate((app) => {
    const mainScreen = Ext.getCmp(document.querySelector(app)?.id);
    return {started: mainScreen?.loadsStarted || 0, finished: mainScreen?.loadsFinished || 0};
}, APP);

/**
 * waits until crew scheduling data is (re)loaded: a load started after the given state is finished, and no other load
 * is running
 * NOTE: the network of the main window is no criterion - other requests run in the background, e.g. the version check
 *       loads a script from versioncheck.tine20.net on every load of the main window: if that server doesn't answer,
 *       the network doesn't get idle for minutes
 *
 * @param {Object} [before] - load state before the action that (re)loads the data, see getLoadState(). Not needed
 *                            after the main screen is rendered (again), e.g. after a reload of the browser
 */
const waitForCrewSchedulingLoaded = async (before = {started: 0, finished: 0}) => {
    try {
        await global.page.waitForFunction((app, startedBefore) => {
            const mainScreen = Ext.getCmp(document.querySelector(app)?.id);
            return !!mainScreen && mainScreen.loadsStarted > startedBefore && mainScreen.loadsFinished === mainScreen.loadsStarted;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, APP, before.started);
    } catch (err) {
        throw new Error(`crew scheduling data not loaded, loads: ${JSON.stringify(await getLoadState())}, before: ${JSON.stringify(before)}`, {cause: err});
    }
    // NOTE: the load mask is hidden deferred
    await lib.waitForElement(global.page, `${APP} .ext-el-mask`, {hidden: true});
    await global.page.waitForSelector(`${GRID} .x-grid3-row`, {visible: true, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
};

/**
 * the apply button is enabled when there are unsaved changes
 */
const isApplyButtonDisabled = async () => global.page.evaluate((app) => {
    const btn = Array.from(document.querySelectorAll(`${app} table.x-btn`))
        .find((b) => b.querySelector('.x-btn-text')?.textContent.trim() === 'Ok');
    return btn?.classList.contains('x-item-disabled');
}, APP);

/**
 * saves the changes via Ok button and waits until data is reloaded
 */
const applyChanges = async () => {
    expect(await isApplyButtonDisabled()).toBe(false);
    const loadState = await getLoadState();
    await lib.clickOnElementWithLabel(global.page, BUTTON, 'Ok');
    await global.page.waitForFunction((app) => {
        const btn = Array.from(document.querySelectorAll(`${app} table.x-btn`))
            .find((b) => b.querySelector('.x-btn-text')?.textContent.trim() === 'Ok');
        return btn?.classList.contains('x-item-disabled');
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, APP);
    await lib.waitForElement(global.page, '.modal.vue-message-box', {hidden: true});
    await waitForCrewSchedulingLoaded(loadState);
};

/**
 * returns contact ids of the event attendee with given role (from server)
 */
const getRoleAttendeeIds = async (event, role) => global.page.evaluate(async (eventId, roleId) => {
    const ev = await Tine.Calendar.getEvent(eventId);
    return (ev.attendee || [])
        .filter((a) => (a.crewscheduling_roles || []).some((r) => (r.role?.id || r.role) === roleId))
        .map((a) => a.user_id?.id || a.user_id);
}, event.id, role.id);

/**
 * clears a clearable text field via its clear trigger (x) like a user does
 * NOTE: selecting the text via triple click is not reliable on slow machines
 */
const clearField = async (page, wrapSelector) => {
    await lib.clickOnElement(page, `${wrapSelector} img.x-form-clear-trigger`);
    await page.waitForFunction((sel) => document.querySelector(`${sel} input`)?.value === '',
        {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, wrapSelector);
};

const clearMemberFilter = async () => clearField(global.page, `${APP} .x-form-field-trigger-wrap:has(input.cs-member-filter)`);

/**
 * toggles the visibility of a role column via column menu
 * NOTE: menus are rendered into the body (not into the app), so only visible menu items are considered
 */
const toggleRoleColumn = async (role) => {
    await lib.clickOnElement(global.page, `${GRID} .ext-ux-grid-gridviewmenuplugin-menuBtn`);
    const item = await global.page.waitForFunction((name) => {
        return Array.from(document.querySelectorAll('.x-menu-item'))
            .find((el) => el.offsetParent !== null && el.textContent.includes(name)) || null;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, role.name);
    await item.asElement().click();
    await global.page.keyboard.press('Escape');
    await lib.waitForElement(global.page, '.x-menu', {hidden: true});
};

const PERIOD_TEXT = `${APP} .ux-pp-period`;

/**
 * picks a range (e.g. 'Monat', 'Individuell') in the range combo of the period picker
 * NOTE: the combo list is rendered into the body (not into the app), so only visible items are considered
 */
const chooseRange = async (name) => {
    // NOTE: the combo is not editable, a click into it opens the list (the trigger is hidden)
    await lib.clickOnElement(global.page, `${APP} .ux-pp-range input`);
    const item = await global.page.waitForFunction((name) => {
        return Array.from(document.querySelectorAll('.x-combo-list-item'))
            .find((el) => el.offsetParent !== null && el.textContent.trim() === name) || null;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, name);
    await item.asElement().click();
};

/**
 * the date of a day of the current month as the period picker shows it, e.g. "16.12.26"
 */
const dateOfDay = (day) => {
    const date = new Date();
    date.setDate(day);
    return [date.getDate(), date.getMonth() + 1, date.getFullYear() % 100].map((n) => String(n).padStart(2, '0')).join('.');
};

/**
 * the date of a day of the current month (days after its end: in the next month) as the date fields of the poll
 * dialog show it, e.g. "16.12.2026"
 */
const fieldDateOfDay = (day) => {
    const date = new Date();
    date.setDate(day);
    return [date.getDate(), date.getMonth() + 1, date.getFullYear()].map((n) => String(n).padStart(2, '0')).join('.');
};

/**
 * waits until the poll dialog shows the dates (from, until, deadline - empty string: empty field), reports the dates
 * shown instead of a timeout
 */
const waitForPollDates = async (dialog, dates) => {
    const shown = () => dialog.evaluate((names) => names.map((name) => document.querySelector(`input[name="${name}"]`)?.value),
        Object.keys(dates));
    try {
        await dialog.waitForFunction((dates) => Object.entries(dates)
            .every(([name, value]) => document.querySelector(`input[name="${name}"]`)?.value === value),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, dates);
    } catch (err) {
        expect(await shown()).toEqual(Object.values(dates));
        throw err;
    }
};

/**
 * opens the dialog of the polls
 * NOTE: the toolbar of the narrow left panel may show the button in its overflow menu
 */
const openPollsDialog = async () => {
    const inToolbar = await global.page.evaluate((app) => Array.from(document.querySelectorAll(`${app} .x-btn-text`))
        .some((el) => el.offsetParent !== null && el.textContent.trim() === 'Umfragen'), APP);
    if (inToolbar) {
        return lib.getEditDialog('Umfragen', global.page, {selector: BUTTON});
    }
    await lib.clickOnElement(global.page, `${APP} .x-toolbar-more .x-btn-text`);
    return lib.getEditDialog('Umfragen', global.page, {selector: '.x-menu-item-text'});
};

/**
 * sets the outer size of a dialog window: the windows of headless Chrome are 640 x 402 px outside (whatever their
 * viewport), the grids take that for a small screen (isSmallLayout()) - a click on a row shows its details in the full
 * window instead of selecting it. The dialog of the polls opens with 1200 x 600 px.
 * NOTE: browsers without CDP (Firefox) keep their window
 */
const setWindowSize = async (popup, width, height) => {
    try {
        const session = await popup.createCDPSession();
        const {windowId} = await session.send('Browser.getWindowForTarget');
        await session.send('Browser.setWindowBounds', {windowId, bounds: {width, height}});
        await session.detach();
    } catch (err) {
        // no CDP
    }
};

/**
 * the row of the poll of a role in the dialog of the polls
 */
const waitForPollRow = async (popup, role) => (await popup.waitForFunction((name) => Array.from(document.querySelectorAll('.x-grid3-row'))
    .find((r) => r.offsetParent !== null && r.textContent.includes(name)) || null,
{timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, role.name)).asElement();

/**
 * waits until the button of the toolbar of a dialog with the text is disabled / enabled
 */
const waitForButtonDisabled = async (page, text, disabled) => page.waitForFunction((text, disabled) => {
    const btn = Array.from(document.querySelectorAll('.x-toolbar table.x-btn'))
        .find((b) => b.offsetParent !== null && b.querySelector('.x-btn-text')?.textContent.trim() === text);
    return btn && btn.classList.contains('x-item-disabled') === disabled;
}, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, text, disabled);

/**
 * "Umfrage hinzufügen" in the dialog of the polls opened from crew scheduling: chooses the option (the start of its
 * text) of the question whether the new poll takes the data of crew scheduling, returns the dialog of the new poll
 */
const addPoll = async (popup, option) => {
    await lib.clickOnElementWithLabel(popup, '.x-toolbar .x-btn-text', 'Umfrage hinzufügen');
    const label = await popup.waitForFunction((option) => Array.from(document.querySelectorAll('.modal.bootstrap-scope .form-check-label'))
        .find((el) => el.offsetParent !== null && el.textContent.trim().startsWith(option)) || null,
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, option);
    await label.asElement().click();
    return lib.getEditDialog('Ok', popup, {selector: '.modal.bootstrap-scope .modal-footer button.ok-button'});
};

const waitForPeriodText = async (text) => {
    try {
        await global.page.waitForFunction((sel, text) => document.querySelector(sel)?.textContent === text,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, PERIOD_TEXT, text);
    } catch (err) {
        const shown = await global.page.evaluate((sel) => document.querySelector(sel)?.textContent, PERIOD_TEXT);
        throw new Error(`period picker shows "${shown}", expected "${text}"`, {cause: err});
    }
};

/**
 * clicks a day of the current month in the first (0) or the second (1) date picker of the custom period menu
 */
const clickCustomPeriodDay = async (pickerIndex, day) => {
    const handle = await global.page.waitForFunction((idx, day) => {
        const picker = document.querySelectorAll('.ux-pp-custom-menu .x-date-picker')[idx];
        return Array.from(picker?.querySelectorAll('td.x-date-active a.x-date-date') || [])
            .find((a) => a.offsetParent !== null && a.textContent.trim() === String(day)) || null;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, pickerIndex, day);
    await handle.asElement().click();
};

const isRoleColumnVisible = async (role) => global.page.evaluate((grid, name) => {
    return Array.from(document.querySelectorAll(`${grid} .x-grid3-hd-inner`))
        .some((hd) => hd.offsetParent !== null && hd.textContent.includes(name));
}, GRID, role.name);

beforeAll(async () => {
    await lib.getBrowser();
    const page = global.page;

    await page.evaluate(deleteDemoData, PREFIX);
    data = await page.evaluate(createDemoData, sfx);
    await clearGridState();

    // reload client, so crew scheduling caches (roles, event types, lists) contain demo data
    await page.reload({waitUntil: 'domcontentloaded'});
    await lib.waitForPageHeader(page);
    await lib.closeModalDialogs(page);
    // NOTE: no wait for the network to get idle - requests of other apps run in the background after the start of the
    //       client, e.g. Felamimail.cleanupDrafts (after 5 seconds) took 16 seconds in the CI. The app menu waits until
    //       its button can be clicked, waitForCrewSchedulingLoaded() for the data of crew scheduling.
    await lib.waitForElement(page, '.tine-viewport-waitcycle', {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});

    await lib.openAppMenu(page);
    await expectPuppeteer(page).toClick('div.application-menu-item__text', {text: 'Dienstplanung'});
    await lib.closeModalDialogs(page);
    await waitForCrewSchedulingLoaded();
});

afterAll(async () => {
    try {
        if (global.page) {
            await global.page.evaluate(deleteDemoData, PREFIX);
            await clearGridState();
        }
    } finally {
        await lib.closeBrowser();
    }
});

describe('Crew scheduling', () => {
    test('shows events, roles and members', async () => {
        await waitForGridEvents([data.event1, data.event2]);
        expect(await isRoleColumnVisible(data.roleA)).toBe(true);
        expect(await isRoleColumnVisible(data.roleB)).toBe(true);
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
        await global.page.waitForSelector(cellSelector(data.event1, data.roleA), {visible: true});
    });

    test('members are shown after browser reload', async () => {
        await global.page.reload({waitUntil: 'domcontentloaded'});
        await lib.waitForPageHeader(global.page);
        await waitForCrewSchedulingLoaded();

        await waitForGridEvents([data.event1, data.event2]);
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
    });

    test('filter members by name', async () => {
        await lib.formFillInputField(global.page, {selector: FILTER_FIELD, value: 'Alpha'});
        await waitForPanelMembers([data.anna]);

        // search terms are or-ed
        await lib.formFillInputField(global.page, {selector: FILTER_FIELD, value: 'Alpha Gamma'});
        await waitForPanelMembers([data.anna, data.cora]);

        await clearMemberFilter();
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
    });

    test('selecting a cell filters members by capability', async () => {
        await lib.clickOnElement(global.page, cellSelector(data.event1, data.roleB));
        await waitForPanelMembers([data.bert, data.cora]);

        await lib.clickOnElement(global.page, cellSelector(data.event1, data.roleA));
        await waitForPanelMembers([data.anna, data.bert]);
    });

    test('click on event column header toggles select all/nothing and keeps utilization of tokens', async () => {
        const selectedCellsCount = () => global.page.evaluate((grid) => document.querySelectorAll(`${grid} td.x-grid3-cell-selected .cs-members-cell`).length, GRID);
        // NOTE: tokens are rendered white (invalid gradient) if utilization can't be computed
        const invalidTokenStyles = () => global.page.evaluate((panel) => {
            return Array.from(document.querySelectorAll(`${panel} table.cs-member-token`))
                .filter((token) => /NaN/.test(token.getAttribute('style')) || getComputedStyle(token).backgroundImage === 'none')
                .map((token) => token.querySelector('.cs-name').textContent.trim());
        }, PANEL);

        await lib.clickOnElementWithLabel(global.page, `${GRID} .x-grid3-hd-inner`, 'Termin');
        await global.page.waitForFunction((grid) => {
            const cells = document.querySelectorAll(`${grid} .cs-members-cell`);
            const selected = document.querySelectorAll(`${grid} td.x-grid3-cell-selected .cs-members-cell`);
            return cells.length > 0 && cells.length === selected.length;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, GRID);
        // event column itself is not selected
        expect(await global.page.$$(`${GRID} td.x-grid3-cell-selected.x-grid3-td-0`)).toHaveLength(0);
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
        expect(await invalidTokenStyles()).toEqual([]);

        await lib.clickOnElementWithLabel(global.page, `${GRID} .x-grid3-hd-inner`, 'Termin');
        await global.page.waitForFunction((grid) => document.querySelectorAll(`${grid} td.x-grid3-cell-selected`).length === 0,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, GRID);
        expect(await selectedCellsCount()).toBe(0);
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
        expect(await invalidTokenStyles()).toEqual([]);
    });

    test('drag member into a cell', async () => {
        await waitForPanelCount(data.anna, 0);

        await dragAndDrop(() => panelTokenHandle(data.anna), () => global.page.$(cellSelector(data.event1, data.roleA)));
        await waitForDragFinished();

        const cellToken = await cellTokenHandle(data.event1, data.roleA);
        expect(await cellToken.evaluate((el) => el.querySelector('.cs-name').textContent.trim())).toBe(data.anna.name);
        await waitForPanelCount(data.anna, 1);
        expect(await isApplyButtonDisabled()).toBe(false);
    });

    test('member counts survive rerendering of member tokens', async () => {
        // selecting a cell rerenders the member tokens
        await lib.clickOnElement(global.page, cellSelector(data.event2, data.roleA));
        await waitForPanelMembers([data.anna, data.bert]);
        await waitForPanelCount(data.anna, 1);

        await lib.clickOnElement(global.page, cellSelector(data.event2, data.roleB));
        await waitForPanelMembers([data.bert, data.cora]);

        // select all / nothing
        await lib.clickOnElementWithLabel(global.page, `${GRID} .x-grid3-hd-inner`, 'Termin');
        await lib.clickOnElementWithLabel(global.page, `${GRID} .x-grid3-hd-inner`, 'Termin');
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
        await waitForPanelCount(data.anna, 1);
        await waitForPanelCount(data.bert, 0);

        const counts = await getPanelCounts();
        expect(Object.values(counts).filter((count) => !/^\d+$/.test(count))).toEqual([]);
    });

    test('save changes', async () => {
        await applyChanges();

        expect(await getRoleAttendeeIds(data.event1, data.roleA)).toEqual([data.anna.id]);
        await cellTokenHandle(data.event1, data.roleA);
        await waitForPanelCount(data.anna, 1);
    });

    test('cancel removing a member by closing the confirm dialog', async () => {
        await dragAndDrop(() => cellTokenHandle(data.event1, data.roleA), () => global.page.$(PANEL));

        await global.page.waitForSelector('.modal.vue-message-box.show', {visible: true});
        await lib.clickOnElement(global.page, '.modal.vue-message-box.show .btn-close');
        await lib.waitForElement(global.page, '.modal.vue-message-box', {hidden: true});
        await lib.waitForElement(global.page, '.modal-backdrop', {hidden: true});

        // token is not stuck in the air but back in the cell
        await waitForDragFinished();
        await lib.waitForElement(global.page, `${GRID} .cs-member-cell-disabled`, {hidden: true});
        await cellTokenHandle(data.event1, data.roleA);
        await waitForPanelCount(data.anna, 1);
        expect(await isApplyButtonDisabled()).toBe(true);
    });

    test('remove a member by dragging it back', async () => {
        await dragAndDrop(() => cellTokenHandle(data.event1, data.roleA), () => global.page.$(PANEL));
        await lib.answerMessageBox(global.page, 'yes');
        await waitForDragFinished();

        await lib.waitForElement(global.page, `${cellSelector(data.event1, data.roleA)} table.cs-member-token`, {hidden: true});
        await waitForPanelCount(data.anna, 0);

        await applyChanges();
        expect(await getRoleAttendeeIds(data.event1, data.roleA)).toEqual([]);
    });

    test('hidden role columns filter members, also after reloading data', async () => {
        await toggleRoleColumn(data.roleB);
        expect(await isRoleColumnVisible(data.roleB)).toBe(false);
        // Cora is capable for role B only
        await waitForPanelMembers([data.anna, data.bert]);

        const loadState = await getLoadState();
        await lib.clickOnElementWithLabel(global.page, BUTTON, 'Neu laden');
        await waitForCrewSchedulingLoaded(loadState);
        await waitForGridEvents([data.event1, data.event2]);
        await waitForPanelMembers([data.anna, data.bert]);

        await toggleRoleColumn(data.roleB);
        expect(await isRoleColumnVisible(data.roleB)).toBe(true);
        await waitForPanelMembers([data.anna, data.bert, data.cora]);
    });

    test('filter events', async () => {
        let popup = await lib.getEditDialog('Filter', global.page, {selector: BUTTON});
        await lib.formFillInputField(popup, {selector: '.tw-ftb-frow-value input', value: 'Abendmesse'});
        let loadState = await getLoadState();
        await lib.clickOnElementWaitPageClosed(popup, '.x-btn-text', 'Ok');

        await waitForCrewSchedulingLoaded(loadState);
        await waitForGridEvents([data.event2]);
        await waitForPanelMembers([data.anna, data.bert, data.cora]);

        // filter button shows number of filters
        popup = await lib.getEditDialog('Filter 1', global.page, {selector: BUTTON});
        const valueField = '.tw-ftb-frow-value input';
        await popup.waitForFunction((sel, value) => document.querySelector(sel)?.value === value,
            {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, valueField, 'Abendmesse');
        await clearField(popup, '.tw-ftb-frow-value');
        loadState = await getLoadState();
        await lib.clickOnElementWaitPageClosed(popup, '.x-btn-text', 'Ok');

        await waitForCrewSchedulingLoaded(loadState);
        await waitForGridEvents([data.event1, data.event2]);
    });

    test('custom period from one day to another, moved by its number of days', async () => {
        // the events are on the 15th and on the 16th of the current month
        await chooseRange('Von - Bis');
        await global.page.waitForSelector('.ux-pp-custom-menu', {visible: true});
        await clickCustomPeriodDay(0, 16);
        await clickCustomPeriodDay(1, 20);
        let loadState = await getLoadState();
        await lib.clickOnElementWithLabel(global.page, '.ux-pp-custom-menu .x-btn-text', 'Ok');
        await waitForCrewSchedulingLoaded(loadState);
        await waitForPeriodText(`${dateOfDay(16)} - ${dateOfDay(20)}`);
        await waitForGridEvents([data.event2]);

        // five days back: the 11th to the 15th
        loadState = await getLoadState();
        await lib.clickOnElement(global.page, `${APP} .ux-pp-prev`);
        await waitForCrewSchedulingLoaded(loadState);
        await waitForPeriodText(`${dateOfDay(11)} - ${dateOfDay(15)}`);
        await waitForGridEvents([data.event1]);

        loadState = await getLoadState();
        await chooseRange('Monat');
        await waitForCrewSchedulingLoaded(loadState);
        await waitForGridEvents([data.event1, data.event2]);
    });

    test('show a poll in crew scheduling', async () => {
        // a poll of role A from the 11th to the 15th of the current month: event 1 only
        await global.page.evaluate(async (sfx, roleId) => {
            const day = (d) => {
                const date = new Date();
                date.setDate(d);
                return date.format('Y-m-d') + ' 00:00:00';
            };
            await Tine.CrewScheduling.savePoll({
                scheduling_role: roleId, from: day(11), until: day(15), deadline: day(28), description: `${sfx} Umfrage`
            });
        }, sfx, data.roleA.id);

        const popup = await openPollsDialog();
        const row = await waitForPollRow(popup, data.roleA);
        await row.click({button: 'right'});
        const loadState = await getLoadState();
        // the dialog closes, the crew scheduling behind it shows the poll
        await lib.clickOnElementWaitPageClosed(popup, '.x-menu-item-text', 'In Dienstplanung anzeigen');

        await waitForCrewSchedulingLoaded(loadState);
        await waitForPeriodText(`${dateOfDay(11)} - ${dateOfDay(15)}`);
        await waitForGridEvents([data.event1]);
        // only the column of the role of the poll
        expect(await isRoleColumnVisible(data.roleA)).toBe(true);
        expect(await isRoleColumnVisible(data.roleB)).toBe(false);
    });

    test('crew scheduling starts with the period shown last', async () => {
        await global.page.reload({waitUntil: 'domcontentloaded'});
        await lib.waitForPageHeader(global.page);
        await waitForCrewSchedulingLoaded();

        // the period of the poll shown in the test before
        await waitForPeriodText(`${dateOfDay(11)} - ${dateOfDay(15)}`);
        await waitForGridEvents([data.event1]);
    });

    test('new polls: with the period shown or empty, for the period after one poll', async () => {
        // a second poll (role B): "Umfrage für Folgezeitraum erstellen" is for one poll only
        await global.page.evaluate(async (sfx, roleId) => {
            const day = (d) => {
                const date = new Date();
                date.setDate(d);
                return date.format('Y-m-d') + ' 00:00:00';
            };
            await Tine.CrewScheduling.savePoll({
                scheduling_role: roleId, from: day(11), until: day(15), deadline: day(28), description: `${sfx} Umfrage 2`
            });
        }, sfx, data.roleB.id);

        const popup = await openPollsDialog();
        await setWindowSize(popup, 1200, 600);
        const rowA = await waitForPollRow(popup, data.roleA);
        const rowB = await waitForPollRow(popup, data.roleB);
        // "In Dienstplanung anzeigen" is in the context menu only, not in the toolbar (nor in its overflow menu)
        expect(await popup.evaluate(() => Array.from(document.querySelectorAll('.x-toolbar .x-btn-text'))
            .some((el) => el.textContent.trim() === 'In Dienstplanung anzeigen'))).toBe(false);

        await waitForButtonDisabled(popup, NEXT_PERIOD, true);
        await rowA.click();
        await waitForButtonDisabled(popup, NEXT_PERIOD, false);
        await popup.keyboard.down('Control');
        await rowB.click();
        await popup.keyboard.up('Control');
        await waitForButtonDisabled(popup, NEXT_PERIOD, true);

        // "Add Poll" asks: the period shown in crew scheduling (the 11th to the 15th since the test before) ...
        let dialog = await addPoll(popup, 'Zeitraum (');
        await waitForPollDates(dialog, {from: fieldDateOfDay(11), until: fieldDateOfDay(15)});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');

        // ... or an empty poll
        dialog = await addPoll(popup, 'Leere Umfrage beginnen');
        await waitForPollDates(dialog, {from: '', until: ''});
        await lib.clickOnElementWaitPageClosed(dialog, '.x-btn-text', 'Abbrechen');

        // the poll of the 11th to the 15th: the next five days, the deadline (the 28th) moved by five days too
        // NOTE: a click selects only the row (the right click keeps a selection of more rows)
        const row = await waitForPollRow(popup, data.roleA);
        await row.click();
        await row.click({button: 'right'});
        dialog = await lib.getEditDialog(NEXT_PERIOD, popup, {selector: '.x-menu-item-text'});
        await waitForPollDates(dialog, {from: fieldDateOfDay(16), until: fieldDateOfDay(20), deadline: fieldDateOfDay(33)});
        // the participants of the role (Anna and Bert) are loaded into the new poll - cancel asks "Seite verlassen?"
        await dialog.waitForFunction(() => Array.from(document.querySelectorAll('.x-grid3-row'))
            .filter((r) => r.offsetParent !== null).length === 2, {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
        await lib.clickOnElementWithLabel(dialog, '.x-btn-text', 'Abbrechen');
        await lib.answerMessageBox(dialog, 'ok', {title: 'Seite verlassen?', pageCloses: true});

        await popup.close();
    });
});
