import lib from '../../lib/browser.js';

// Responsive layout levels of the positions grid (quickadd + grouping grid) in the delivery dialog:
// - levels follow the popup size (see UI_CONFIG in Sales/Model/DocumentPosition/Delivery.php)
// - levels can be chosen manually in the grid's column menu and are remembered

// NOTE: columns not available in every installation (e.g. evaluation dimensions) are ignored
// NOTE: tags column (tags menu) is shown in all levels
// NOTE: the product is shy, so it is shown in large only (the linked product is an icon at the title before)
const levelColumns = {
    small: ['tags', 'title', 'quantity', 'unit'],
    medium: ['tags', 'pos_number', 'type', 'title', 'quantity', 'unit'],
    big: ['tags', 'pos_number', 'type', 'title', 'quantity', 'unit'],
};
// popup widths resulting in the given level (the dialog's side panel takes some space)
const levelWidths = {small: 500, medium: 800, big: 1500, large: 2300};
const popupHeight = 900;

const gridSelector = '.x-grid-panel.x-grid3-quickadd';
const menuButtonSelector = `${gridSelector} .ext-ux-grid-gridviewmenuplugin-menuBtn`;

beforeAll(async () => {
    await lib.getBrowser('Sales', 'Lieferungen');
});

/**
 * returns responsive mode and visible columns (from the rendered header) of the positions grid
 */
const getGridState = (page) => page.evaluate((gridSelector) => {
    const gridEl = document.querySelector(gridSelector);
    const grid = Ext.getCmp(gridEl.id);
    const view = grid.getView();
    const visibleColumns = Array.from(view.mainHd.dom.querySelectorAll('.x-grid3-hd-row td'))
        .filter((td) => getComputedStyle(td).display !== 'none')
        .map((td) => (Array.from(td.classList).find((cls) => cls.startsWith('x-grid3-td-')) || '').replace('x-grid3-td-', ''))
        .filter(Boolean);
    return {
        mode: view.getResponsiveMode().name,
        manualMode: view.responsiveMode,
        allColumns: grid.getColumnModel().config.map((col) => col.id),
        visibleColumns,
    };
}, gridSelector);

const waitForMode = async (page, mode) => {
    try {
        await page.waitForFunction((gridSelector, mode) => {
            const gridEl = document.querySelector(gridSelector);
            return gridEl && Ext.getCmp(gridEl.id)?.getView().getResponsiveMode().name === mode;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, gridSelector, mode);
    } catch (err) {
        const state = await getGridState(page).catch(() => null);
        const error = new Error(`waitForMode: grid did not switch to "${mode}" (state: ${JSON.stringify(state)})`);
        error.cause = err;
        throw error;
    }
};

/**
 * waits until the layout of the dialog settled: the grid is ready and its width, the position of the menu button and
 * the viewport did not change for quietMs
 * NOTE: a freshly opened or resized dialog may still lay out after the grid is visible (the manual level is reported at
 *       once, waitForMode doesn't wait for it) - a menu shown meanwhile may get moved / rebuilt
 */
const waitForStableLayout = async (page, quietMs = 300) => {
    try {
        await page.waitForFunction((gridSelector, menuButtonSelector, quietMs) => {
            const gridEl = document.querySelector(gridSelector);
            const grid = gridEl && Ext.getCmp(gridEl.id);
            const button = document.querySelector(menuButtonSelector);
            if (!grid?.viewReady || !button) return false;
            const rect = button.getBoundingClientRect();
            if (!rect.width || !rect.height) return false;

            const signature = [gridEl.id, grid.getWidth(), rect.left, rect.top, window.innerWidth, window.innerHeight].join();
            const now = Date.now();
            if (window.e2eLayoutSignature !== signature) {
                window.e2eLayoutSignature = signature;
                window.e2eLayoutSince = now;
                return false;
            }
            return now - window.e2eLayoutSince >= quietMs;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE'), polling: 50}, gridSelector, menuButtonSelector, quietMs);
    } catch (err) {
        const state = await getGridState(page).catch(() => null);
        const error = new Error(`waitForStableLayout: layout did not settle (state: ${JSON.stringify(state)})`);
        error.cause = err;
        throw error;
    }
};

const resizePopup = async (page, width) => {
    await page.setViewport({width, height: popupHeight});
};

/**
 * expected visible columns of a level, restricted to the columns the grid actually has
 */
const expectedColumns = (state, level) => levelColumns[level].filter((col) => state.allColumns.includes(col)).sort();

// leading columns in this order (as far as visible)
const leadingColumns = ['pos_number', 'type', 'tags'];

const expectLevelColumns = (state, level) => {
    expect(state.visibleColumns.slice().sort()).toEqual(expectedColumns(state, level));
    const leading = leadingColumns.filter((col) => state.visibleColumns.includes(col));
    expect(state.visibleColumns.slice(0, leading.length)).toEqual(leading);
};

/**
 * labels of the items in the shown menus
 * NOTE: hidden ext menus stay in the dom and are moved out of the viewport (x-hide-offsets)
 */
const shownMenuItems = (checkedOnly) => Array.from(document.querySelectorAll('.x-menu'))
    .filter((menu) => {
        const style = getComputedStyle(menu);
        const rect = menu.getBoundingClientRect();
        return style.visibility !== 'hidden' && style.display !== 'none' && rect.width > 0 && rect.right > 0 && rect.bottom > 0;
    })
    .flatMap((menu) => Array.from(menu.querySelectorAll(checkedOnly ? '.x-menu-item-checked .x-menu-item-text' : '.x-menu-item-text')))
    .map((el) => el.textContent.replace(/\s+/g, ' ').trim());

const getShownMenuItems = (page, {checkedOnly = false} = {}) => page.evaluate(
    `(${shownMenuItems.toString()})(${JSON.stringify(checkedOnly)})`
);

const waitForMenu = async (page, shown, timeout = lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')) => {
    try {
        await page.waitForFunction(
            `(${shownMenuItems.toString()})(false).length > 0 === ${JSON.stringify(shown)}`,
            {timeout}
        );
    } catch (err) {
        const error = new Error(`waitForMenu: menu not ${shown ? 'shown' : 'hidden'}`);
        error.cause = err;
        throw error;
    }
};

const openMenu = async (page) => {
    await waitForStableLayout(page);
    // NOTE: the menu button ignores clicks shortly (500ms) after the menu got hidden -> click again
    const deadline = Date.now() + lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE');
    while (true) {
        await lib.clickOnElement(page, menuButtonSelector);
        try {
            await waitForMenu(page, true, 1000);
            return;
        } catch (err) {
            if (Date.now() > deadline) throw err;
        }
    }
};

const closeMenu = async (page) => {
    await page.evaluate(() => Ext.menu.MenuMgr.hideAll());
    await waitForMenu(page, false);
};

/**
 * chooses a level (e.g. 'auto', 'small') in the column menu
 * NOTE: the item is found by its itemId, not by its label: the label of the "Auto" item contains the current level,
 *       which is checked in "Column menu offers the levels"
 */
const findLevelItem = async (page, mode) => {
    try {
        const item = await page.waitForFunction((mode) => Array.from(document.querySelectorAll('.x-menu'))
            .map((menuEl) => Ext.getCmp(menuEl.id))
            .filter((menu) => menu?.isVisible())
            .map((menu) => menu.items?.get(`responsivemode-${mode}`)?.el?.dom)
            .find(Boolean) || null,
        {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, mode);
        return item.asElement();
    } catch (err) {
        const error = new Error(`chooseLevel: no menu item for level "${mode}" (shown items: ${
            JSON.stringify(await getShownMenuItems(page).catch(() => null))}, state: ${
            JSON.stringify(await getGridState(page).catch(() => null))})`);
        error.cause = err;
        throw error;
    }
};

/**
 * state of a menu item and its menu, reported if the item can't be clicked
 */
const describeItem = (page, item) => page.evaluate((itemEl) => {
    const menuEl = itemEl.closest('.x-menu');
    const box = (el) => {
        if (!el) return null;
        const rect = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        return {
            left: rect.left, top: rect.top, width: rect.width, height: rect.height,
            display: style.display, visibility: style.visibility,
        };
    };
    return {
        connected: itemEl.isConnected,
        item: box(itemEl),
        menu: box(menuEl),
        menuVisible: menuEl ? Ext.getCmp(menuEl.id)?.isVisible() : null,
        viewport: {width: window.innerWidth, height: window.innerHeight},
    };
}, item).catch((err) => `item not readable: ${err.message}`);

const chooseLevel = async (page, mode) => {
    for (let attempt = 1; ; attempt++) {
        await openMenu(page);
        const item = await findLevelItem(page, mode);
        try {
            await item.click();
            break;
        } catch (err) {
            const info = JSON.stringify({
                error: err.message,
                item: await describeItem(page, item),
                state: await getGridState(page).catch(() => null),
            });
            if (attempt >= 2) {
                const error = new Error(`chooseLevel: menu item for level "${mode}" not clickable (${info})`);
                error.cause = err;
                throw error;
            }
            // NOTE: reported to find the cause of a random fail in the CI
            console.warn(`chooseLevel: menu item for level "${mode}" not clickable, trying again (${info})`);
            await closeMenu(page).catch(() => {});
        }
    }
    await waitForMenu(page, false);
};

/**
 * the chosen level is remembered for the user -> make sure tests start in auto mode
 */
const resetToAuto = async (page) => {
    const state = await getGridState(page);
    if (state.manualMode && state.manualMode !== 'auto') {
        await chooseLevel(page, 'auto');
        await page.waitForFunction((gridSelector) => {
            const gridEl = document.querySelector(gridSelector);
            return Ext.getCmp(gridEl.id).getView().responsiveMode === 'auto';
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_ACTIONABLE')}, gridSelector);
    }
};

/**
 * labels of the levels in the column menu, translated like in the menu (GridViewMenuPlugin)
 * NOTE: not every installation has German translations of the levels (e.g. "Large" or "Extra groß")
 */
const getLevelLabels = (page) => page.evaluate(() => {
    const translate = (name) => Ext.util.Format.capitalize(window.i18n._(name));
    const labels = Object.fromEntries(['small', 'medium', 'big', 'large'].map((name) => [name, translate(name)]));
    return {...labels, oneColumn: translate('one column'), autoLarge: `${translate('auto')} (${labels.large})`};
});

// NOTE: columns are check items too -> only consider the level items
const getCheckedLevel = async (page) => {
    const levelLabels = Object.values(await getLevelLabels(page));
    return (await getShownMenuItems(page, {checkedOnly: true})).filter((label) => levelLabels.includes(label));
};

let popupWindow = null;

describe('Delivery positions grid responsive levels', () => {
    test('Open dialog', async () => {
        popupWindow = await lib.getEditDialog('Lieferung hinzufügen');
        await lib.waitForElement(popupWindow, gridSelector, {visible: true});
        await resetToAuto(popupWindow);
    });

    test('Levels follow the popup size', async () => {
        for (const level of ['small', 'medium', 'big', 'large', 'medium', 'small']) {
            await resizePopup(popupWindow, levelWidths[level]);
            await waitForMode(popupWindow, level);

            const state = await getGridState(popupWindow);
            if (level === 'large') {
                // large shows all remaining columns
                expect(state.visibleColumns).toEqual(expect.arrayContaining(expectedColumns(state, 'big')));
                expect(state.visibleColumns.length).toBeGreaterThan(expectedColumns(state, 'big').length);
            } else {
                expectLevelColumns(state, level);
            }
            // technical / generic columns are never shown automatically
            expect(state.visibleColumns).toEqual(expect.not.arrayContaining(['grouping', 'sorting', 'created_by', 'last_modified_time']));
        }
    });

    test('Column menu offers the levels', async () => {
        await resizePopup(popupWindow, levelWidths.large);
        await waitForMode(popupWindow, 'large');
        await openMenu(popupWindow);

        const labels = await getShownMenuItems(popupWindow);
        const {autoLarge, small, medium, big, large, oneColumn} = await getLevelLabels(popupWindow);
        expect(labels).toEqual(expect.arrayContaining([autoLarge, small, medium, big, large]));
        // editing is not possible in one column mode -> not offered for quickadd grids
        expect(labels).toEqual(expect.not.arrayContaining([oneColumn]));
        expect(await getCheckedLevel(popupWindow)).toEqual([autoLarge]);

        await closeMenu(popupWindow);
    });

    test('Manually chosen level overrides the popup size', async () => {
        await chooseLevel(popupWindow, 'small');
        await waitForMode(popupWindow, 'small');
        expectLevelColumns(await getGridState(popupWindow), 'small');

        // resizing keeps the manual level
        await resizePopup(popupWindow, levelWidths.big);
        await waitForMode(popupWindow, 'small');
        expectLevelColumns(await getGridState(popupWindow), 'small');

        await openMenu(popupWindow);
        expect(await getCheckedLevel(popupWindow)).toEqual([(await getLevelLabels(popupWindow)).small]);
        await closeMenu(popupWindow);

        await chooseLevel(popupWindow, 'medium');
        await waitForMode(popupWindow, 'medium');
        expectLevelColumns(await getGridState(popupWindow), 'medium');
    });

    test('Manually chosen level is remembered', async () => {
        await popupWindow.close();
        popupWindow = await lib.getEditDialog('Lieferung hinzufügen');
        await lib.waitForElement(popupWindow, gridSelector, {visible: true});
        await resizePopup(popupWindow, levelWidths.large);

        await waitForMode(popupWindow, 'medium');
        const state = await getGridState(popupWindow);
        expect(state.manualMode).toEqual('medium');
        expectLevelColumns(state, 'medium');
    });

    test('Auto follows the popup size again', async () => {
        await chooseLevel(popupWindow, 'auto');
        await waitForMode(popupWindow, 'large');

        await resizePopup(popupWindow, levelWidths.small);
        await waitForMode(popupWindow, 'small');
        expectLevelColumns(await getGridState(popupWindow), 'small');
    });
});

afterAll(async () => {
    // don't leave a manually chosen level for the test user
    if (popupWindow && !popupWindow.isClosed()) {
        await resetToAuto(popupWindow).catch(() => {});
    }
    await lib.closeBrowser();
});
