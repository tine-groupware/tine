import lib from '../../lib/browser.js';

// screenshots of the HumanResources chapter of the user manual (docs/users/manual/ka_HumanResources.md)
// test data (employee with a cleared month, shared working time scheme with a version) is created via API
// and removed afterwards

const SHOT = 'screenshots/HumanResources/';
const uid = Date.now().toString(36);
const EMPLOYEE_NAME = 'Beispiel ' + uid;
const SHARED_WTS_TITLE = 'Gemeinsam 38,5 Stunden ' + uid;
let testData = {};

const moduleSelector = '.t-app-humanresources .tine-mainscreen-centerpanel-west-modules a span';
const toolbarSelector = '.t-app-humanresources .tine-mainscreen-centerpanel-north .x-btn-text';
const gridRows = (contentType) => `.t-app-humanresources .t-contenttype-${contentType} .x-grid3-row`;

async function openModule(module, contentType) {
    await lib.clickOnElementWithLabel(global.page, moduleSelector, module);
    await visibleRow(global.page, gridRows(contentType));
    await lib.waitForAppReady(global.page);
}

// the (first) visible grid row containing the text
async function visibleRow(page, rowSelector, text = '') {
    const row = await page.waitForFunction((sel, txt) => Array.from(document.querySelectorAll(sel)).find((el) => {
        // hidden tabs are moved out of the view (hideMode offsets)
        const r = el.getBoundingClientRect();
        return r.width > 0 && r.height > 0 && r.right > 0 && r.bottom > 0 && el.textContent.includes(txt);
    }) || null, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, rowSelector, text);
    return row.asElement();
}

// searches with the quick filter of the shown grid ('': resets it) and waits for the result
async function quickFilter(page, text) {
    const input = (await page.waitForFunction(() => Array.from(document.querySelectorAll('input.x-form-search-trigger'))
        .find((el) => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && r.right > 0 && r.bottom > 0;
        }) || null, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')})).asElement();
    await input.click();
    await input.evaluate((el) => el.select());
    await page.keyboard.press('Backspace');
    if (text) {
        await page.keyboard.type(text);
    }
    await page.keyboard.press('Enter');
    await lib.waitForAppReady(page);
}

// double click on the (first) grid row containing the text, returns the opened edit dialog
// the record is not necessarily on the first page of the grid (e.g. builds with more users have more employees and
// accounts): the grid is filtered by the text with its quick filter, and reset afterwards (screenshots of the lists
// are taken before)
async function openRow(page, rowSelector, text = '') {
    if (text) {
        await quickFilter(page, text);
    }
    try {
        const row = await visibleRow(page, rowSelector, text);
        const popup = lib.getNewWindow();
        await row.click({count: 2});
        const editDialog = await popup;
        await lib.waitForAppReady(editDialog);
        return editDialog;
    } finally {
        if (text) {
            await quickFilter(page, '');
        }
    }
}

// waits until an element matching the selector is shown (hidden: until none is shown)
async function waitShown(page, selector, hidden = false) {
    await page.waitForFunction((sel, hide) => {
        const shown = Array.from(document.querySelectorAll(sel)).some((el) => {
            const r = el.getBoundingClientRect();
            return r.width > 0 && r.height > 0 && r.right > 0 && r.bottom > 0;
        });
        return hide ? !shown : shown;
    }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')}, selector, hidden);
}

async function clickTab(page, tab) {
    await lib.clickOnElementWithLabel(page, '.x-tab-panel-header .x-tab-strip-text', tab);
    await lib.waitForAppReady(page);
}

async function switchApp(name) {
    await lib.openAppMenu(global.page);
    await lib.clickOnElementWithLabel(global.page, 'div.application-menu-item__text', name);
    await lib.waitForAppReady(global.page);
}

beforeAll(async () => {
    await lib.getBrowser('Human Resources');
    await lib.makeScreenshot(global.page, {
        path: SHOT + '1_humanresources_module.png',
        clipTo: '.t-app-humanresources .tine-mainscreen-centerpanel-west-modules'
    });

    testData = await global.page.evaluate(async (uid, employeeName, sharedWtsTitle) => {
        const HR = Tine.HumanResources;
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        const month = (offset) => {
            const d = new Date(now.getFullYear(), now.getMonth() + offset, 1);
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-01`;
        };
        const calendar = await Tine.Tinebase.saveBankHolidayCalendar({name: 'Feiertage ' + uid});
        const division = (await HR.searchDivisions([], {})).results[0];
        const template = (await HR.searchWorkingTimeSchemes([{field: 'type', operator: 'equals', value: 'template'}], {})).results[0];
        const shared = await HR.saveWorkingTimeScheme(Object.assign({}, template, {
            id: null, title: sharedWtsTitle, type: 'shared',
            versions: [{valid_from: month(1) + ' 00:00:00', json: {days: [27720, 27720, 27720, 27720, 27720, 0, 0]}, blpipe: template.blpipe}],
        }));
        const employee = await HR.saveEmployee({
            n_given: 'Doku', n_family: employeeName, n_fn: 'Doku ' + employeeName,
            number: 90000 + Math.floor(Math.random() * 9999), division_id: division.id,
            employment_begin: month(-2) + ' 00:00:00',
            contracts: [{id: 'e2econtract', vacation_days: 30, vacation_entitlement_base: 30, feast_calendar_id: calendar.id,
                start_date: month(-2) + ' 00:00:00',
                working_time_scheme: Object.assign({}, template, {id: null})}],
        });
        await HR.recalculateEmployeesWTReports(employee.id, true);
        const monthly = (await HR.searchMonthlyWTReports([{field: 'employee_id', operator: 'equals', value: employee.id}],
            {sort: 'month', dir: 'ASC'})).results[0];
        const report = await HR.getMonthlyWTReport(monthly.id);
        report.is_cleared = 1;
        await HR.saveMonthlyWTReport(report);

        // absences: sickness on the two working days before today, vacation on the two working days after today
        const workingDays = (start, step) => {
            const days = [];
            const d = new Date(start);
            while (days.length < 2) {
                d.setDate(d.getDate() + step);
                if (d.getDay() !== 0 && d.getDay() !== 6) {
                    days.push(`${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} 00:00:00`);
                }
            }
            return days.sort();
        };
        const account = (await HR.searchAccounts([{field: 'employee_id', operator: 'equals', value: employee.id},
            {field: 'year', operator: 'equals', value: now.getFullYear()}], {})).results[0];
        const freeTimeIds = [];
        for (const [type, days, status] of [['sickness', workingDays(now, -1), {type_status: 'EXCUSED'}],
            ['vacation', workingDays(now, 1), {}]]) {
            const freeTime = await HR.saveFreeTime(Object.assign({
                employee_id: employee.id, account_id: account.id, type, process_status: 'ACCEPTED',
                firstday_date: days[0], freedays: days.map((date) => ({duration: 1, date})),
            }, status));
            freeTimeIds.push(freeTime.id);
        }

        // attendance recorder of the current user (needs an employee with a working time device)
        const currentEmployee = (await HR.searchEmployees([{field: 'account_id', operator: 'equals',
            value: Tine.Tinebase.registry.get('currentAccount').accountId}], {})).results[0];
        const currentEmployeeWtDevice = currentEmployee?.ar_wt_device_id?.id || currentEmployee?.ar_wt_device_id || null;
        if (currentEmployee) {
            // the attendance recorder needs a working time device, the device is part of the registry (reload below)
            const current = await HR.getEmployee(currentEmployee.id);
            current.ar_wt_device_id = 'wt00000000000000000000000000000000000000';
            await HR.saveEmployee(current);
        }
        return {calendarId: calendar.id, sharedWtsId: shared.id, employeeId: employee.id, freeTimeIds,
            currentEmployeeId: currentEmployee?.id, currentEmployeeWtDevice};
    }, uid, EMPLOYEE_NAME, SHARED_WTS_TITLE);
    await global.page.reload({waitUntil: 'domcontentloaded'});
    await lib.waitForAppReady(global.page);
    await lib.waitForElement(global.page, '.t-app-humanresources .tine-mainscreen-centerpanel-west-modules', {visible: true});
});

describe('master data', () => {
    let editDialog;
    test('core data of HumanResources', async () => {
        await switchApp('Stammdaten');
        // expand the node of the application (the tree is stateful, it might be expanded already)
        const expander = await global.page.waitForFunction(() => {
            const find = (label) => Array.from(document.querySelectorAll('.t-app-coredata .x-tree-node a span'))
                .find((el) => el.textContent.trim() === label && el.getBoundingClientRect().width > 0);
            if (find('Lohnarten')) {
                return 'expanded';
            }
            const node = find('HumanResources');
            return node ? node.closest('.x-tree-node-el').querySelector('.x-tree-ec-icon') : null;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')});
        if (expander.asElement()) {
            await expander.asElement().click();
        }
        // wait until the expand animation is done - a click during the animation hits another node
        await global.page.waitForFunction(() => {
            const el = Array.from(document.querySelectorAll('.t-app-coredata .x-tree-node a span'))
                .find((e) => e.textContent.trim() === 'Arbeitszeitschemata');
            const r = el ? el.getBoundingClientRect() : null;
            const pos = r && r.width > 0 ? `${r.top},${r.left}` : null;
            const stable = pos !== null && window.hrDocsLastPos === pos;
            window.hrDocsLastPos = pos;
            return stable;
        }, {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY'), polling: 300});

        for (const [node, file] of [
            ['Lohnarten', '2_humanresources_stammdaten_lohnarten.png'],
            ['Abwesenheitsgründe', '3_humanresources_stammdaten_abwesenheitsarten.png'],
            ['Arbeitszeitschemata', '4_humanresources_stammdaten_arbeitsschemata_liste.png'],
        ]) {
            await lib.clickOnElementWithLabel(global.page, '.t-app-coredata .x-tree-node a span', node);
            await visibleRow(global.page, '.t-app-coredata .x-grid3-row');
            await lib.waitForAppReady(global.page);
            await lib.makeScreenshot(global.page, {path: SHOT + file});
        }
    });

    test('working time scheme dialog', async () => {
        editDialog = await lib.getEditDialog('Arbeitszeitschema hinzufügen', global.page,
            {selector: '.t-app-coredata .x-btn-text'});
        await lib.makeScreenshot(editDialog, {path: SHOT + '5_humanresources_stammdaten_arbeitsschemata_dialog.png'});
        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });

    test('versions of a shared working time scheme', async () => {
        editDialog = await openRow(global.page, '.t-app-coredata .x-grid3-row', SHARED_WTS_TITLE);
        await editDialog.waitForSelector('input[name=weekdays_0]', {visible: true});
        await lib.makeScreenshot(editDialog, {path: SHOT + '24_humanresources_arbeitsschema_versionen.png'});
        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });

    afterAll(async () => {
        await switchApp('Human Resources');
    });
});

describe('divisions', () => {
    test('grants of a division', async () => {
        await openModule('Abteilungen', 'division');
        const editDialog = await lib.getEditDialog('Abteilung hinzufügen', global.page, {selector: toolbarSelector});
        await clickTab(editDialog, 'Zugriffsrechte');
        await lib.makeScreenshot(editDialog, {path: SHOT + '25_humanresources_abteilung_rechte.png'});
        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });
});

describe('employee', () => {
    test('new employee', async () => {
        await openModule('Mitarbeitende', 'employee');
        const editDialog = await lib.getEditDialog('Mitarbeitende hinzufügen', global.page, {selector: toolbarSelector});
        await lib.makeScreenshot(editDialog, {path: 'screenshots/StandardBedienhinweise/16_standardbedienhinweise_hr_eingabemaske_neu.png'});
        await lib.makeScreenshot(editDialog, {path: SHOT + '6_humanresources_mitarbeiter_dialog.png'});

        // the magic wand applying the contact data of the user account
        await editDialog.hover('.applyContactData');
        // the upper third of the dialog
        const viewport = editDialog.viewport() || lib.getEnvJson('TEST_RESOLUTION');
        await lib.makeScreenshot(editDialog, {
            path: SHOT + '7_humanresources_mitarbeiter_kontaktdaten_zauberstab.png',
            clip: {x: 0, y: 0, width: viewport.width, height: viewport.height / 3}
        });

        await clickTab(editDialog, 'Auswertungsdimensionen');
        await lib.makeScreenshot(editDialog, {path: SHOT + '8_humanresources_mitarbeiter_kostenstellen.png'});

        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });

    describe('employee with a cleared month', () => {
        let editDialog;
        test('contracts', async () => {
            editDialog = await openRow(global.page, gridRows('employee'), EMPLOYEE_NAME);
            await clickTab(editDialog, 'Verträge');
            await visibleRow(editDialog, '.x-grid3-row');
            await lib.makeScreenshot(editDialog, {path: SHOT + '9_humanresources_mitarbeiter_vertraege.png'});

            const contractDialog = await lib.getEditDialog('Vertrag hinzufügen', editDialog);
            await contractDialog.waitForSelector('input[name=weekdays_0]', {visible: true});
            await lib.makeScreenshot(contractDialog, {path: SHOT + '10_humanresources_mitarbeiter_vertragsdialog.png'});
            await lib.clickOnElementWaitPageClosed(contractDialog, 'button', 'Abbrechen');
        });

        test('locked contract and new contract', async () => {
            await (await visibleRow(editDialog, '.x-grid3-row')).click();
            // a click on the contract opens its details, edit from there
            const contractDialog = await lib.getEditDialog('Bearbeiten', editDialog);
            await contractDialog.waitForSelector('input[name=weekdays_0]', {visible: true});
            await lib.makeScreenshot(contractDialog, {path: SHOT + '26_humanresources_vertragsdialog_gesperrt.png'});

            // the contract can't end before its cleared working time reports (the first day is in the cleared month)
            const startDate = await contractDialog.$eval('input[name=start_date]', (el) => el.value);
            const endDateInvalid = async (value) => {
                await contractDialog.click('input[name=end_date]', {clickCount: 3});
                await contractDialog.keyboard.press('Backspace');
                if (value) {
                    await contractDialog.type('input[name=end_date]', value);
                }
                await contractDialog.keyboard.press('Tab');
                return contractDialog.$eval('input[name=end_date]', (el) => el.classList.contains('x-form-invalid'));
            };
            expect(await endDateInvalid(startDate)).toBe(true);
            expect(await endDateInvalid('')).toBe(false);

            // changes of the dialog are applied to the contract before the new contract is created - the vacation days
            // are calculated from the vacation days of a 5-day week and the weekly working days of the scheme
            await contractDialog.$eval('input[name=vacation_entitlement_base]', (el) => { el.focus(); el.select(); });
            await contractDialog.type('input[name=vacation_entitlement_base]', '31');
            const weeklyDays = +await contractDialog.$eval('input[name=vacation_entitlement_days]', (el) => el.value);
            const vacationDays = String(Math.round(31 * weeklyDays / 5));

            // the contract dialog closes, the employee dialog asks for the start date of the new contract
            const contractClosed = new Promise((resolve) => contractDialog.once('close', resolve));
            await lib.clickOnElementWithLabel(contractDialog, 'button', 'Neuer Vertrag ab ...');
            await contractClosed;
            await waitShown(editDialog, '.x-window .x-form-field-wrap');
            await lib.makeScreenshot(editDialog, {path: SHOT + '27_humanresources_neuer_vertrag.png'});
            await lib.clickOnElementWithLabel(editDialog, '.x-window button', 'Abbrechen');
            await waitShown(editDialog, '.x-window .x-form-field-wrap', true);
            // back from the details of the contract (if still shown)
            if (await editDialog.evaluate(() => Array.from(document.querySelectorAll('.x-btn-text'))
                .some((el) => el.textContent.trim() === 'Zurück' && el.getBoundingClientRect().width > 0))) {
                await lib.clickOnElementWithLabel(editDialog, '.x-btn-text', 'Zurück');
            }

            // the changed vacation days were applied to the contract
            await (await visibleRow(editDialog, '.x-grid3-row')).click();
            const changedDialog = await lib.getEditDialog('Bearbeiten', editDialog);
            await changedDialog.waitForSelector('input[name=weekdays_0]', {visible: true});
            expect(await changedDialog.$eval('input[name=vacation_entitlement_base]', (el) => el.value)).toBe('31');
            expect(await changedDialog.$eval('input[name=vacation_days]', (el) => el.value)).toBe(vacationDays);
            await lib.clickOnElementWaitPageClosed(changedDialog, 'button', 'Abbrechen');
            if (await editDialog.evaluate(() => Array.from(document.querySelectorAll('.x-btn-text'))
                .some((el) => el.textContent.trim() === 'Zurück' && el.getBoundingClientRect().width > 0))) {
                await lib.clickOnElementWithLabel(editDialog, '.x-btn-text', 'Zurück');
            }
        });

        test('vacation', async () => {
            await clickTab(editDialog, 'Urlaub');
            const freeTimeDialog = await lib.getEditDialog('Urlaubstage hinzufügen', editDialog);
            await lib.makeScreenshot(freeTimeDialog, {path: SHOT + '12_humanresources_mitarbeiter_urlaub.png'});
            // cancel might ask whether to discard the changes - nothing is saved here
            await freeTimeDialog.close();
            await editDialog.close();
        });
    });
});

describe('accounts', () => {
    test('account dialog', async () => {
        await openModule('Personalkonten', 'account');
        const editDialog = await openRow(global.page, gridRows('account'), EMPLOYEE_NAME);
        await lib.makeScreenshot(editDialog, {path: SHOT + '14_humanresources_personalkonten_dialog.png'});
        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });
});

describe('working time reports', () => {
    test('daily working time reports', async () => {
        await openModule('Tägliche Arbeitszeitberichte', 'dailywtreport');
        await lib.makeScreenshot(global.page, {path: SHOT + '17_humanresources_tagesarbeitszeitberichte_liste.png'});
        const editDialog = await openRow(global.page, gridRows('dailywtreport'), EMPLOYEE_NAME);
        await lib.makeScreenshot(editDialog, {path: SHOT + '18_humanresources_tagesarbeitszeitberichte_dialog.png'});
        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });

    test('monthly working time reports', async () => {
        await openModule('Monatliche Arbeitszeitberichte', 'monthlywtreport');
        await lib.makeScreenshot(global.page, {path: SHOT + '19_humanresources_montasarbeitszeitberichte_liste.png'});
        const editDialog = await openRow(global.page, gridRows('monthlywtreport'), EMPLOYEE_NAME);
        await lib.makeScreenshot(editDialog, {path: SHOT + '20_humanresources_montasarbeitszeitberichte_dialog.png'});
        await lib.clickOnElementWaitPageClosed(editDialog, 'button', 'Abbrechen');
    });
});

describe('absences', () => {
    test('absences', async () => {
        await openModule('Abwesenheiten', 'freetime');
        await lib.makeScreenshot(global.page, {path: SHOT + '28_humanresources_abwesenheiten_liste.png'});
    });

    test('absence planning', async () => {
        await lib.clickOnElementWithLabel(global.page, moduleSelector, 'Abwesenheitsplanung');
        await visibleRow(global.page, '.t-app-humanresources .t-contenttype-freetimeplanning .x-grid3-row');
        await lib.waitForAppReady(global.page);
        await lib.makeScreenshot(global.page, {path: SHOT + '22_humanresources_free_time_planning_matrix.png'});
        const editDialog = await lib.getEditDialog('Abwesenheit hinzufügen', global.page, {selector: toolbarSelector});
        await lib.makeScreenshot(editDialog, {path: SHOT + '23_humanresources_free_time_planning_dialog.png'});
        await editDialog.close();
    });
});

describe('attendance recorder', () => {
    test('attendance recorder of the main menu', async () => {
        if (!testData.currentEmployeeId) {
            console.warn('attendance recorder: the current user is no employee - no screenshot');
            return;
        }
        await openModule('Mitarbeitende', 'employee');
        await global.page.waitForSelector('.attendance-clock-menu-button', {visible: true});
        await global.page.click('.attendance-clock-menu-button');
        await waitShown(global.page, '.x-menu');
        await lib.makeScreenshot(global.page, {path: SHOT + '29_humanresources_stempeluhr.png'});
        // close the menu (not with ESC: ESC selects the first row of the grid)
        await global.page.click('.attendance-clock-menu-button');
    });
});

afterAll(async () => {
    if (global.page && testData.employeeId) {
        await global.page.evaluate(async (data) => {
            const HR = Tine.HumanResources;
            const months = (await HR.searchMonthlyWTReports([{field: 'employee_id', operator: 'equals', value: data.employeeId}],
                {sort: 'month', dir: 'DESC'})).results.filter((m) => m.is_cleared);
            for (const m of months) {
                const report = await HR.getMonthlyWTReport(m.id);
                report.is_cleared = 0;
                await HR.saveMonthlyWTReport(report);
            }
            await HR.deleteFreeTimes(data.freeTimeIds);
            await HR.deleteEmployees([data.employeeId]);
            await HR.deleteWorkingTimeSchemes([data.sharedWtsId]);
            await Tine.Tinebase.deleteBankHolidayCalendars([data.calendarId]);
            if (data.currentEmployeeId) {
                const employee = await HR.getEmployee(data.currentEmployeeId);
                employee.ar_wt_device_id = data.currentEmployeeWtDevice;
                await HR.saveEmployee(employee);
            }
        }, testData);
    }
    await lib.closeBrowser();
});
