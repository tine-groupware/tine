import lib from '../../lib/browser.js';

// "Full Name" (n_fn) of a new contact is suggested from the name fields while the user types / tabs. The template
// falls back to n_fn itself (contacts without name parts), so a suggestion fed back into the next suggestion added
// the salutation again with every keyup: "Frau Frau Frau ..."

let popup = null;

beforeAll(async () => {
    await lib.getBrowser('Adressbuch', 'Kontakte');
});

afterAll(async () => {
    if (popup && !popup.isClosed()) {
        await popup.close();
    }
    await lib.closeBrowser();
});

const getFieldValue = (name) => popup.$eval(`input[name="${name}"]`, (el) => el.value);

/**
 * tabs through the form and returns the "Full Name" after each tab (the suggestion is rendered async on keyup)
 */
const tabAndReadFullName = async (count) => {
    const values = [];
    for (let i = 0; i < count; i++) {
        const before = await getFieldValue('n_fn');
        await popup.keyboard.press('Tab');
        // a changed suggestion shows up right after the keyup - wait for it, an unchanged one needs no waiting
        await popup.waitForFunction((before) => document.querySelector('input[name="n_fn"]').value !== before,
            {timeout: 500}, before).catch(() => {});
        values.push(await getFieldValue('n_fn'));
    }
    return values;
};

const selectSalutation = async (text) => {
    await popup.focus('input[name="salutation"]');
    await popup.keyboard.press('ArrowDown');
    await popup.waitForFunction((text) => Array.from(document.querySelectorAll('.x-combo-list-item'))
        .some((el) => el.offsetParent && el.textContent.trim() === text),
    {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, text);
    const item = await popup.evaluateHandle((text) => Array.from(document.querySelectorAll('.x-combo-list-item'))
        .find((el) => el.offsetParent && el.textContent.trim() === text), text);
    await item.click();
    await popup.waitForFunction((text) => document.querySelector('input[name="salutation"]').value === text,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}, text);
};

describe('full name suggestion of a new contact', () => {
    test('the salutation is not repeated when tabbing through the form', async () => {
        popup = await lib.getEditDialog('Kontakt hinzufügen');
        await popup.waitForSelector('input[name="salutation"]', {visible: true});

        await selectSalutation('Frau');
        const suggested = await getFieldValue('n_fn');
        expect(suggested.trim()).toEqual('Frau');

        const values = await tabAndReadFullName(6);
        expect(values).toEqual(Array(6).fill(suggested));
    }, 60000);

    test('the suggestion follows the name fields', async () => {
        await popup.focus('input[name="n_given"]');
        await popup.keyboard.type('Anna');
        await popup.focus('input[name="n_family"]');
        await popup.keyboard.type('Muster');

        const values = await tabAndReadFullName(3);
        expect(values).toEqual(Array(3).fill('Frau Anna Muster'));
    }, 60000);

    test('a full name entered by the user is kept', async () => {
        await popup.focus('input[name="n_fn"]');
        await popup.keyboard.down('Control');
        await popup.keyboard.press('KeyA');
        await popup.keyboard.up('Control');
        await popup.keyboard.type('Dr. Anna M.');

        await popup.focus('input[name="n_given"]');
        await popup.keyboard.type('x');

        const values = await tabAndReadFullName(3);
        expect(values).toEqual(Array(3).fill('Dr. Anna M.'));
    }, 60000);
});
