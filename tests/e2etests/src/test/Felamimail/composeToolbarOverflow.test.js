import lib from '../../lib/browser.js';

// The toolbar of the compose dialog has two button groups with a table layout (columns). When the window is too
// narrow, the buttons of such a group go into the overflow menu ("»") one by one - before, the whole group went into
// it at once. The menu lists them in the order of the toolbar.
const POPUP_HEIGHT = 700;

let dialog = null;

// the toolbar with the send button: the buttons of its second group (shown or hidden by the layout), the right edge of
// the first group and the width of the second one
const getToolbarState = () => dialog.evaluate(() => {
    const toolbarEl = [...document.querySelectorAll('.x-toolbar')]
        .find((el) => el.offsetParent && el.querySelector('.x-btn-text')?.textContent.includes('Senden'));
    const groups = Ext.getCmp(toolbarEl.id).items.items.filter((item) => item.isXType?.('buttongroup'));
    // NOTE: buttons hidden by the app (e.g. encryption) are not in the toolbar
    const buttons = groups[1].items.items.filter((button) => !button.hidden || button.xtbHidden);
    return {
        firstGroupRight: Math.round(groups[0].el.dom.getBoundingClientRect().right),
        secondGroupWidth: Math.round(groups[1].el.dom.getBoundingClientRect().width),
        shown: buttons.filter((button) => !button.xtbHidden && button.el.dom.offsetParent).map((button) => button.text),
        hidden: buttons.filter((button) => button.xtbHidden).map((button) => button.text),
        all: buttons.map((button) => button.text),
    };
});

beforeAll(async () => {
    await lib.getBrowser('E-Mail');
});

afterAll(async () => {
    await dialog?.close();
    await lib.closeBrowser();
});

test('the buttons of a group go into the overflow menu one by one, in the order of the toolbar', async () => {
    dialog = await lib.getEditDialog('Verfassen');
    await dialog.setViewport({width: 1600, height: POPUP_HEIGHT});
    await dialog.waitForFunction(() => [...document.querySelectorAll('.x-btn-text')]
        .some((el) => el.offsetParent && el.textContent.includes('Lesebestätigung')), {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
    const wide = await getToolbarState();
    expect(wide.hidden).toEqual([]);

    // room for about half of the second group
    await dialog.setViewport({width: wide.firstGroupRight + Math.round(wide.secondGroupWidth / 2) + 40, height: POPUP_HEIGHT});
    await dialog.waitForFunction(() => document.querySelector('.x-toolbar-more')?.offsetParent,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')});
    const narrow = await getToolbarState();
    expect(narrow.shown.length).toBeGreaterThan(0);
    expect(narrow.hidden.length).toBeGreaterThan(0);
    // the first buttons stay, the last ones go first
    expect(narrow.shown).toEqual(narrow.all.slice(0, narrow.shown.length));

    // the overflow menu lists the hidden ones in the order of the toolbar
    await lib.clickOnElement(dialog, '.x-toolbar-more button');
    try {
        await dialog.waitForFunction((expected) => JSON.stringify([...document.querySelectorAll('.x-menu')]
            .filter((menu) => getComputedStyle(menu).visibility !== 'hidden' && menu.getBoundingClientRect().right > 0)
            .flatMap((menu) => [...menu.querySelectorAll('.x-menu-item-text')].map((el) => el.textContent.trim())))
            === JSON.stringify(expected), {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, narrow.hidden);
    } catch (e) {
        // report the menu instead of a timeout
        expect(await dialog.evaluate(() => [...document.querySelectorAll('.x-menu')]
            .filter((menu) => getComputedStyle(menu).visibility !== 'hidden' && menu.getBoundingClientRect().right > 0)
            .flatMap((menu) => [...menu.querySelectorAll('.x-menu-item-text')].map((el) => el.textContent.trim()))))
            .toEqual(narrow.hidden);
    }
});
