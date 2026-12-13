import lib from '../../lib/browser.js';

// the picker of a subject in the grants of a container (Tine.widgets.form.SubjectPicker in the toolbar of
// Tine.widgets.account.PickerGridPanel): its type button chooses what the search combo searches (user, group, role)
// or adds anyone, a subject chosen is a new row of the grants and the picker is empty again for the next one.
// The container is opened in Admin → Container, its dialog has the grants grid; it is not saved.
const suffix = Math.round(Math.random() * 10000000);
const NAME = `E2E Subject Picker ${suffix}`;
const APP = '.t-app-admin';

let container = null;
let dialog = null;
// names of the subjects (data of the install): a group, a role, a user other than the current one (if there is one)
let subjects = null;

// the names in the rows of the grants grid
const getRowNames = () => dialog.evaluate(() => [...document.querySelectorAll('.x-grid3-row')]
    .filter((row) => row.offsetParent).map((row) => row.querySelector('.x-grid3-col-name')?.textContent.trim()));

// a row of the grants with the name
const waitForRow = (name) => dialog.waitForFunction(
    (n) => [...document.querySelectorAll('.x-grid3-row .x-grid3-col-name')].some((el) => el.textContent.trim() === n),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')}, name);

// the type button of the picker: its menu
const openTypeMenu = async () => {
    await lib.clickOnElement(dialog, '.tw-subjectpicker .x-btn button');
    await dialog.waitForSelector('.x-menu-list .x-menu-item-text', {visible: true});
    return dialog.evaluate(() => [...document.querySelectorAll('.x-menu-list .x-menu-item-text')]
        .filter((el) => el.offsetParent).map((el) => el.textContent.trim()));
};

const chooseType = async (text) => {
    await openTypeMenu();
    await lib.clickOnElementWithLabel(dialog, '.x-menu-item-text', text);
};

// the search combo of the type, the item of the subject - the picker is cleared after the choice
const chooseSubject = async (type, name, emptyText) => {
    await lib.formFillComboField(dialog, {
        selector: `.tw-subjectpicker-${type}`,
        inputValue: name.slice(0, 5),
        itemValue: name,
        expectedValue: ['', emptyText],
    });
};

beforeAll(async () => {
    await lib.getBrowser('Admin', 'Container');
    ({container, subjects} = await global.page.evaluate(async (name) => {
        const currentAccountId = Tine.Tinebase.registry.get('currentAccount').accountId;
        const group = (await Tine.Addressbook.searchLists([{field: 'type', operator: 'equals', value: 'group'}], {}))
            .results.find((list) => /Users/.test(list.name));
        const role = (await Tine.Tinebase.searchRoles([], {})).results.find((r) => r.name === 'user role');
        const users = [{field: 'type', operator: 'equals', value: 'user'}];
        const user = (await Tine.Addressbook.searchContacts(users, {limit: 50}))
            .results.find((contact) => contact.account_id && contact.account_id !== currentAccountId);
        return {
            container: await Tine.Tinebase_Container.addContainer('Addressbook', name, 'shared',
                'Addressbook_Model_Contact'),
            subjects: {
                group: group?.name,
                role: role?.name,
                user: user?.n_fileas,
                currentUser: Tine.Tinebase.registry.get('currentAccount').accountDisplayName,
                anyoneDisabled: !!Tine.Tinebase.configManager.get('anyoneAccountDisabled'),
            },
        };
    }, NAME));
    await lib.setQuickFilter(global.page, APP, NAME);
    dialog = await lib.getEditDialog(NAME, null,
        {selector: `${APP} .x-grid3-cell-inner`, clickCount: 2, timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    await dialog.waitForSelector('.tw-subjectpicker-group', {visible: true});
});

afterAll(async () => {
    // not saved
    await dialog?.close();
    await global.page.evaluate((id) => id && Tine.Tinebase_Container.deleteContainer(id), container?.id);
    await lib.setQuickFilter(global.page, APP, '');
    await lib.closeBrowser();
});

describe('Picker of a subject in the grants of a container', () => {
    test('the type button offers users, groups, roles and anyone, groups are searched first', async () => {
        const items = await openTypeMenu();
        expect(items).toEqual(expect.arrayContaining(['Benutzer*innensuche', 'Gruppensuche', 'Suche Rolle']));
        expect(items.includes("'Jeder' hinzufügen")).toBe(!subjects.anyoneDisabled);
        await dialog.keyboard.press('Escape');
        // the grants of containers start with groups
        expect(await dialog.$eval('.tw-subjectpicker-group', (el) => !!el.offsetParent)).toBe(true);
    });

    test('a group is a new row, the picker is empty again', async () => {
        expect(subjects.group).toBeTruthy();
        await chooseSubject('group', subjects.group, 'Suche nach Gruppen...');
        await waitForRow(subjects.group);
    });

    test('a role is a new row', async () => {
        expect(subjects.role).toBeTruthy();
        await chooseType('Suche Rolle');
        await chooseSubject('role', subjects.role, 'Suche nach Rollen...');
        await waitForRow(subjects.role);
    });

    test('a user is a new row, not twice', async () => {
        await chooseType('Benutzer*innensuche');
        const name = subjects.user || subjects.currentUser;
        await chooseSubject('user', name, 'Suche nach Benutzer*innen...');
        await waitForRow(name);
        const rows = (await getRowNames()).length;
        await chooseSubject('user', name, 'Suche nach Benutzer*innen...');
        expect((await getRowNames()).length).toBe(rows);
    });

    test('anyone is a new row', async () => {
        if (subjects.anyoneDisabled) return;
        await chooseType("'Jeder' hinzufügen");
        await waitForRow('Jeder');
    });
});
