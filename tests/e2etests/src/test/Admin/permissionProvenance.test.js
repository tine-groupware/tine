import lib from '../../lib/browser.js';

// The origin of rights and grants: the user, group and container dialogs of Admin show where a permission comes from,
// one chip per path, e.g. "direkt", "Gruppe „Users“" or "Rolle „user role“ über Gruppe „Users“".
// The user and group views use the demo data (user sclever, group Users with the role "user role"), the container
// view uses a container of the test: the group Users may read it, the test user administrates it.
const APP = '.t-app-admin';
const CONTAINER_NAME = `e2e provenance ${Math.random().toString(36).slice(2, 8)}`;
let containerId = null;

const timeout = () => lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY');

// the texts of the shown chips of a path type (source), e.g. 'group_role'
const chipTexts = (page, source) => page.$$eval(`.tine-provenance-chip-${source}`, (chips) => chips
    .filter((chip) => chip.offsetParent !== null)
    .map((chip) => chip.textContent.replace(/\s+/g, ' ').trim()));

// the shown rows of the tree (first column), e.g. 'Gruppe: Users'
const rowTexts = (page) => page.$$eval('.tine-provenance-tree .x-tree-node-anchor span', (spans) => spans
    .filter((span) => span.offsetParent !== null)
    .map((span) => span.textContent.replace(/\s+/g, ' ').trim()));

// the search of the view expands the tree to the matching permissions, so their chips are shown
// NOTE: the view builds its tree anew shortly after the last key press. The chips of the tree before may match already,
//       and a node opened before the new tree is collapsed again -> wait for the tree of the last key press
const search = async (page, value, source) => {
    await page.waitForSelector('input.tine-provenance-search', {visible: true, timeout: timeout()});
    await page.evaluate((value) => {
        const input = document.querySelector('input.tine-provenance-search');
        const root = Ext.getCmp(document.querySelector('.tine-provenance-tree').id).getRootNode();
        window.e2eTreeSearched = false;
        if (!input.e2eWatched) {
            input.e2eWatched = true;
            input.addEventListener('keyup', () => { window.e2eTreeSearched = false; });
            // a new tree appends its nodes to the root
            root.on('append', () => { window.e2eTreeSearched = input.value === window.e2eTreeSearch; });
        }
        window.e2eTreeSearch = value;
    }, value);
    await lib.formFillInputField(page, {selector: 'input.tine-provenance-search', value});
    await page.waitForFunction(() => window.e2eTreeSearched === true, {timeout: timeout()});
    await page.waitForSelector(`.tine-provenance-chip-${source}`, {visible: true, timeout: timeout()});
};

const openAdminModule = async (module) => {
    await lib.clickOnElementWithLabel(global.page, `${APP} .x-tree-node span`, module);
    await lib.waitForAppReady(global.page);
};

// The groups grid sorts the groups by id and shows one page, so on an installation with many groups the group Users
// may not be on it. It is not a generic grid of tine (lib.setQuickFilter does not find it) and has a search field of
// its own, which loads the grid when the field loses the focus (formFillInputField leaves it with tab) or on enter.
const filterGroups = async (value) => {
    // listen before the search starts, so its load is not missed
    await global.page.evaluate((v) => {
        const store = Tine.Admin.Groups.Main.gridPanel.getStore();
        window.e2eGroupsSearched = false;
        // the search field sets the filter of each load (beforeload), the load event passes these options
        const onLoad = (s, records, options) => {
            if (options?.params?.filter === v) {
                window.e2eGroupsSearched = true;
                store.un('load', onLoad);
            }
        };
        store.on('load', onLoad);
    }, value);
    await lib.formFillInputField(global.page, {selector: '#GroupsAdminQuickSearchField', value});
    await global.page.waitForFunction(() => window.e2eGroupsSearched === true,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')});
};

beforeAll(async () => {
    await lib.getBrowser('Admin');
    containerId = await global.page.evaluate(async (name) => {
        const groups = await Tine.Admin.getGroups('Users', 'name', 'ASC', 0, 50);
        const users = groups.results.find((group) => group.name === 'Users');
        const account = Tine.Tinebase.registry.get('currentAccount');
        const container = await Tine.Admin.saveContainer({
            name: name,
            type: 'shared',
            backend: 'Sql',
            application_id: Tine.Tinebase.appMgr.get('Addressbook').id,
            model: 'Addressbook_Model_Contact',
            account_grants: [
                {account_type: 'group', account_id: users.id, readGrant: true},
                {account_type: 'user', account_id: account.accountId, readGrant: true, adminGrant: true}
            ]
        });
        return container.id;
    }, CONTAINER_NAME);
});

afterAll(async () => {
    if (containerId) {
        await global.page.evaluate((id) => Tine.Admin.deleteContainers([id]), containerId);
    }
    await lib.closeBrowser();
});

describe('effective permissions of a user', () => {
    test('the tab of sclever shows direct, group and role via group paths', async () => {
        await openAdminModule('Benutzer*innen');
        await lib.setQuickFilter(global.page, APP, 'sclever');
        const dialog = await lib.getEditDialog('sclever', null,
            {selector: `${APP} .x-grid3-col-accountLoginName`, clickCount: 2, timeout: timeout()});
        await lib.clickOnElementWithLabel(dialog, '.x-tab-strip-text', 'Effektive Berechtigungen');
        await dialog.waitForSelector('.tine-provenance-tree .x-tree-node', {visible: true, timeout: timeout()});

        // the grants on her personal containers are grant rows of her own
        await search(dialog, 'direkt', 'direct');

        // the rights of the role "user role", which the group Users has
        await search(dialog, 'user role', 'group_role');
        expect(await chipTexts(dialog, 'group_role')).toContain('Rolle „user role“ über Gruppe „Users“');

        // the container of the test grants read to the group Users
        await search(dialog, CONTAINER_NAME, 'group');
        expect(await chipTexts(dialog, 'group')).toContain('Gruppe „Users“');
        await dialog.close();
    });
});

describe('effect of a membership', () => {
    test('the tab of the group Users shows the paths and what is new for a user', async () => {
        await openAdminModule('Gruppen');
        await filterGroups('Users');
        const dialog = await lib.getEditDialog('Users', null,
            {selector: `${APP} .x-grid3-col-name`, clickCount: 2, timeout: timeout()});
        await lib.clickOnElementWithLabel(dialog, '.x-tab-strip-text', 'Auswirkung einer Mitgliedschaft');
        await dialog.waitForSelector('.tine-provenance-tree .x-tree-node', {visible: true, timeout: timeout()});

        await search(dialog, 'user role', 'group_role');
        expect(await chipTexts(dialog, 'group_role')).toContain('Rolle „user role“ über Gruppe „Users“');

        // pwulf (a member of Users) gets read on the container of the test only through the group: new
        await lib.formFillComboField(dialog, {selector: 'input.tine-provenance-user-picker', inputValue: 'Wulf',
            itemValue: 'Paul Wulf', expectedValue: 'Paul Wulf'});
        await search(dialog, CONTAINER_NAME, 'group');
        expect(await chipTexts(dialog, 'group')).toContain('Gruppe „Users“');
        await dialog.waitForSelector('.tine-provenance-new', {visible: true, timeout: timeout()});
        await dialog.close();
    });
});

describe('who has access to a container', () => {
    test('the grants dialog of the container of the test shows the recipients, their paths and members', async () => {
        await openAdminModule('Container');
        await lib.setQuickFilter(global.page, APP, CONTAINER_NAME);
        const dialog = await lib.getEditDialog(CONTAINER_NAME, null,
            {selector: `${APP} .x-grid3-col-name`, clickCount: 2, timeout: timeout()});
        await lib.clickOnElementWithLabel(dialog, '.x-btn-text', 'Wer hat Zugriff, und warum');
        await dialog.waitForSelector('.tine-provenance-tree .x-tree-node', {visible: true, timeout: timeout()});

        // three groups: the recipients of the grants; the people who can give themselves grants (the Admin right to
        // manage containers - the test user has it through the admin role); the rules that depend on the single
        // contact as a hint line
        await dialog.waitForFunction(() => Array.from(
            document.querySelectorAll('.tine-provenance-tree .x-tree-node-anchor span')
        ).some((span) => span.textContent.trim() === 'Kann sich Zugriff verschaffen'), {timeout: timeout()});
        const groupRows = await rowTexts(dialog);
        expect(groupRows).toContain('Hat Zugriff');
        expect(groupRows.some((text) => text.startsWith('Außerdem, abhängig vom einzelnen Datensatz:'))).toBe(true);

        // both recipients have grant rows of their own; the admin grant of the test user implies the other grants
        await search(dialog, 'Users', 'direct');
        expect(await rowTexts(dialog)).toContain('Gruppe: Users');
        await search(dialog, 'enthalten', 'implied');

        // "Mitglieder zeigen" adds the members of the group Users as a collapsed node ("Mitglieder*innen (6)")
        await lib.clickOnElementWithLabel(dialog, '.x-btn-text', 'Mitglieder zeigen');
        await search(dialog, 'Users', 'direct');
        const membersRow = (await dialog.waitForFunction(() => Array.from(
            document.querySelectorAll('.tine-provenance-tree .x-tree-node-el')
        ).find((row) => {
            const span = row.querySelector('.x-tree-node-anchor span');
            return span && span.textContent.trim().startsWith('Mitglieder');
        }), {timeout: timeout()})).asElement();
        await (await membersRow.$('.x-tree-ec-icon')).click();
        await dialog.waitForFunction(() => Array.from(
            document.querySelectorAll('.tine-provenance-tree .x-tree-node-anchor span')
        ).some((span) => span.offsetParent !== null && span.textContent.trim() === 'Susan Clever'), {timeout: timeout()});
        await dialog.close();
    });
});
