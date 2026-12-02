import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

beforeAll(async () => {
    await lib.getBrowser('Human Resources');
});

const popupCloseOptions = {closeTimeout: lib.getEnvInt('TEST_TIMEOUT_POPUP_CLOSE') * 4};

describe('employee', () => {
    describe('employee grid', () => {
        test('show grid', async () => {
            await expectPuppeteer(page).toClick('.x-tree-node span', {text: 'Mitarbeitende', visible: true});
            await expectPuppeteer(page).toMatchElement('.x-grid3-hd-account_id');
        });

        test('select employee', async () => {
            await expectPuppeteer(page).toClick('.x-grid3-col-account_id', {text: 'James McBlack'});
        });
    });
    
    describe('edit dialog', () => {
        let employeeEditDialog
        test('open dialog', async () => {
            employeeEditDialog = await lib.getEditDialog('Mitarbeitende bearbeiten');
        });
    
        describe('vacation (freetime)', () => {
            const testString = 'test vacation ' + Math.round(Math.random() * 10000000);
            test('vacation grid', async () => {
                await expectPuppeteer(employeeEditDialog).toClick('.x-tab-strip-text', {text: 'Urlaub'});
            });
    
            describe('add vacation', () => {
                let freetimeEditDialog;
                test('open dialog', async() => {
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    freetimeEditDialog = await lib.getEditDialog('Urlaubstage hinzufügen', employeeEditDialog);
                    await new Promise(r => setTimeout(r, 2000));
                    try {
                        await freetimeEditDialog.waitForFunction(() => document.querySelector('.ext-el-mask-msg.x-mask-loading div')?.textContent === 'Übertrage Abwesenheit...');
                    } catch {}

                    await freetimeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading div'));
                    await expectPuppeteer(freetimeEditDialog).toFill('textarea[name=description]', testString);

                    const inputValue = await freetimeEditDialog.evaluate(() => document.querySelector('input[name=employee_id]').value);
                    const namePart = inputValue.split(' ').slice(1).join(' ');
                    expect(namePart).toEqual('James McBlack');
                    expect(await freetimeEditDialog.evaluate(() => document.querySelector('input[name=type]').value)).toEqual('[U] Urlaub');
                },300000);

                test('exclude days (a sunday) are loaded and applied', async () => {
                        await freetimeEditDialog.waitForSelector('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(8).x-date-disabled');
                });
                
                test('dates can be selected', async () => {
                    let remainingDays = await freetimeEditDialog.evaluate(() => +document.querySelector('input[name=scheduled_remaining_vacation_days]').value);
                    await expectPuppeteer(freetimeEditDialog).toClick('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(2) > a > em > span');
                    await expectPuppeteer(freetimeEditDialog).toClick('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(4) > a > em > span');
                    await freetimeEditDialog.waitForFunction(
                        (prev) => +document.querySelector('input[name=scheduled_remaining_vacation_days]').value === prev - 2,
                        {},
                        remainingDays
                    );
                    
                    if (remainingDays-2 !== await freetimeEditDialog.evaluate(() => +document.querySelector('input[name=scheduled_remaining_vacation_days]').value)) {
                        throw new Error('remaining days do not decrease');
                    }
                });

                test('dates can be deselected', async () => {
                    let remainingDays = await freetimeEditDialog.evaluate(() => +document.querySelector('input[name=scheduled_remaining_vacation_days]').value);

                    await expectPuppeteer(freetimeEditDialog).toClick('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(2) > a > em > span');
                    await freetimeEditDialog.waitForFunction(
                        (prev) => +document.querySelector('input[name=scheduled_remaining_vacation_days]').value === prev + 1,
                        {},
                        remainingDays
                    );
                    
                    if (remainingDays+1 !== await freetimeEditDialog.evaluate(() => +document.querySelector('input[name=scheduled_remaining_vacation_days]').value)) {
                        throw new Error('remaining days do not increase');
                    }
                });
                
                test('vacation is saved', async () => {
                    // Saving vacation takes very long, so give it some more time.
                    await lib.clickOnElementWaitPageClosed(freetimeEditDialog, '.x-toolbar-right-row button', 'Ok', popupCloseOptions);

                    // wait for loading starts and ends
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await employeeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading'));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');

                    await new Promise(r => setTimeout(r, 1000));

                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-grid3-cell-inner.x-grid3-col-type', {text: '[U] Urlaub'});
                });
            });

            describe('updated vacation', () => {
                let freetimeEditDialog;
                test('load vacation', async () => {
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    freetimeEditDialog = await lib.getEditDialog('Urlaubstage bearbeiten', employeeEditDialog);
                    await new Promise(r => setTimeout(r, 1000));
                    try {
                        await freetimeEditDialog.waitForFunction(() => document.querySelector('.ext-el-mask-msg.x-mask-loading div')?.textContent === 'Übertrage Abwesenheit...');
                    } catch {}
                    await freetimeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading div'));
                    await freetimeEditDialog.waitForSelector('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(4).x-date-selected');
                });

                test('vacation can be updated', async () => {
                    // feastAndFreeDays loaded/applied
                    await freetimeEditDialog.waitForSelector('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(7).x-date-disabled');
                    
                    await expectPuppeteer(freetimeEditDialog).toClick('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(2) > a > em > span');
                    await expectPuppeteer(freetimeEditDialog).toFill('textarea[name=description]', testString + ' update');

                    await lib.clickOnElementWaitPageClosed(freetimeEditDialog, '.x-toolbar-right-row button', 'Ok', popupCloseOptions);

                    // wait for loading starts and ends
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await employeeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading'));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');


                    await new Promise(r => setTimeout(r, 2000)); // wait till view is updated

                    const days = await employeeEditDialog.$eval('.tine-hr-freetimegrid-type-VACATION .x-grid3-cell-inner.x-grid3-col-days_count', el=> el.textContent);
                    
                    if (days !='2') {
                        throw new Error('days count mismatch' + days);
                    }
                });
            });

            describe('delete vacation', () => {
                test('confirm dialog is shown', async () => {
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-grid3-col-type', {text: '[U] Urlaub'});
                    await expectPuppeteer(employeeEditDialog).toClick('button', {text: 'Urlaubstage löschen'});
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.btn.btn-primary.mx-1.x-tool-close.vue-button.yes-button');
                    await expectPuppeteer(employeeEditDialog).toClick('.btn.btn-primary.mx-1.x-tool-close.vue-button.yes-button');
                    await new Promise(r => setTimeout(r, 2000));
                });
                
                test('vacation is deleted', async () => {
                    // wait for loading starts and ends
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await employeeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading'));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await new Promise(r => setTimeout(r, 2000));
                    await expectPuppeteer(employeeEditDialog).not.toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-grid3-col-type', {text: '[U] Urlaub'});
                });
            });
        });

        describe('sickness (freetime)', () => {
            const testString = 'test sickness ' + Math.round(Math.random() * 10000000);
            test('sickness grid', async () => {
                await expectPuppeteer(employeeEditDialog).toClick('.x-tab-strip-text', {text: 'Krankheit'});
                await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-SICKNESS .x-ux-pagingtb-refresh-disabled');
            });

            describe('add sickness', () => {
                let freetimeEditDialog;
                test('open dialog', async() => {
                    freetimeEditDialog = await lib.getEditDialog('Krankheitstage hinzufügen', employeeEditDialog);
                    await new Promise(r => setTimeout(r, 1000));
                    await expectPuppeteer(freetimeEditDialog).toFill('textarea[name=description]', testString);
                });

                test('type is resolved', async () => {
                    if ('[K] Krankheit' !== await freetimeEditDialog.evaluate(() => document.querySelector('input[name=type]').value)) {
                        return Promise.reject('type not resolved');
                    }
                });

                test('exclude days (a sunday) are loaded and applied', async () => {
                    await freetimeEditDialog.waitForSelector('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(3) > td:nth-child(7).x-date-disabled');
                });

                test('status can be set', async () => {
                    await expectPuppeteer(freetimeEditDialog).toClick('input[name=type_status]');
                    // the list stays in the DOM while it is collapsed (hidden and moved out of the window), a click on
                    // its item then selects nothing - click the item only when the list is shown
                    await expectPuppeteer(freetimeEditDialog).toClick('.x-combo-list-item', {text: 'Unentschuldigt', visible: true});
                    // a click that didn't select the item fails here and not only when saving
                    await freetimeEditDialog.waitForFunction(
                        () => document.querySelector('input[name=type_status]').value === 'Unentschuldigt',
                        {timeout: lib.getEnvInt('TEST_TIMEOUT_FORM_VALUE_CHANGED')}
                    ).catch(async () => {
                        const value = await freetimeEditDialog.$eval('input[name=type_status]', el => el.value);
                        throw new Error(`status not set, the field shows "${value}"`);
                    });
                });
                
                test('dates can be selected', async () => {
                    await expectPuppeteer(freetimeEditDialog).toClick('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(2) > td:nth-child(2) > a > em > span');
                });
                
                test('sickness is saved', async () => {
                    await lib.clickOnElementWaitPageClosed(freetimeEditDialog, '.x-toolbar-right-row button', 'Ok', popupCloseOptions);

                    // wait for loading starts and ends
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-SICKNESS .x-ux-pagingtb-refresh-disabled');
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-SICKNESS .x-ux-pagingtb-refresh-disabled');
                    await employeeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading'));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-SICKNESS .x-ux-pagingtb-refresh-disabled');

                    await new Promise(r => setTimeout(r, 5000));

                    await employeeEditDialog.waitForSelector('.tine-hr-freetimegrid-type-SICKNESS .x-grid3-cell-inner.x-grid3-col-type_status');

                    const status = await employeeEditDialog.$eval('.tine-hr-freetimegrid-type-SICKNESS .x-grid3-cell-inner.x-grid3-col-type_status', el=> el.textContent);

                    if (status !='Unentschuldigt') {
                        throw new Error('days count mismatch');
                    }

                    await lib.makeScreenshot(employeeEditDialog,{path: 'screenshots/HumanResources/13_humanresources_mitarbeiter_krankheit.png'});

                }, 300000);
            });

            describe('book sickness as vacation', () => {
                test('can book sickness as vacation', async () => {
                    await new Promise(r => setTimeout(r, 2000));
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-SICKNESS .x-grid3-cell-inner.x-grid3-col-type_status', {button: 'right'});
                    await new Promise(r => setTimeout(r, 2000));
                    await expectPuppeteer(employeeEditDialog).toClick('.x-menu-item-text', {text: 'Als Urlaub buchen'});
                    await new Promise(r => setTimeout(r, 2000));
                });
                test('sickness got vacation', async () => {
                    await expectPuppeteer(employeeEditDialog).toClick('.x-tab-strip-text', {text: 'Urlaub'});
                    await new Promise(r => setTimeout(r, 2000));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled', {timeout: 10000});
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await employeeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading'));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await new Promise(r => setTimeout(r, 2000));
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-grid3-cell-inner.x-grid3-col-type', {text: '[U] Urlaub'});
                    await new Promise(r => setTimeout(r, 2000));
                });
            });
            
            describe('delete vacation (was sickness)', () => {
                test('confirm dialog is shown', async () => {
                    await new Promise(r => setTimeout(r, 2000));
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-grid3-cell-inner.x-grid3-col-type', {text: '[U] Urlaub'});
                    await expectPuppeteer(employeeEditDialog).toClick('button', {text: 'Urlaubstage löschen'});
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.btn.btn-primary.mx-1.x-tool-close.vue-button.yes-button');
                    await expectPuppeteer(employeeEditDialog).toClick('.btn.btn-primary.mx-1.x-tool-close.vue-button.yes-button');

                });

                test('vacation is deleted', async () => {
                    // wait for loading starts and ends
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await expectPuppeteer(employeeEditDialog).toClick('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');
                    await employeeEditDialog.waitForFunction(() => !document.querySelector('.ext-el-mask-msg.x-mask-loading'));
                    await expectPuppeteer(employeeEditDialog).toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-ux-pagingtb-refresh-disabled');

                    await expectPuppeteer(employeeEditDialog).not.toMatchElement('.tine-hr-freetimegrid-type-VACATION .x-grid3-cell-inner.x-grid3-col-type', {text: '[U] Urlaub'});
                    await lib.clickOnElementWaitPageClosed(employeeEditDialog, 'button', 'Ok', popupCloseOptions);
                });
            });
        });
    });
    describe('edit contract', () => {
        let employeeEditDialog, contractEditDialog, isMobile;
        test('edit dialog', async () => {
            // lib: page.waitForNetworkIdle() doesn't resolve in Firefox
            await lib.waitForNetworkIdle(page, {timeout: 30000});
            await page.waitForFunction(() => {
                return [...document.querySelectorAll('.x-grid3-col-account_id')]
                    .some(el => el.innerText.includes('test'));
            });

            await page.evaluate(() => {
                const el = [...document.querySelectorAll('.x-grid3-col-account_id')]
                    .find(el => el.innerText.includes('test'));

                el.click();
            });
            await new Promise(r => setTimeout(r, 1000));
            employeeEditDialog = await lib.getEditDialog('Mitarbeitende bearbeiten');
            await new Promise(r => setTimeout(r, 3000));
            await expectPuppeteer(employeeEditDialog).toClick('.x-tab-strip-text', {text: 'Verträge', visible:true});
        }, 120000);
        test('open contract', async () => {
            if (!employeeEditDialog) throw new Error('employeeEditDialog missing - "edit dialog" failed');
            await new Promise(r => setTimeout(r, 5000))
            contractEditDialog = await lib.getEditDialog('Vertrag hinzufügen', employeeEditDialog);
            await new Promise(r => setTimeout(r, 2000));
        }, 180000);
        test('edit contract', async () => {
            if (!contractEditDialog) throw new Error('contractEditDialog missing - "open contract" failed');
            await contractEditDialog.click('input[name=start_date]');
            await contractEditDialog.click('.x-form-field-wrap.x-form-field-trigger-wrap.x-form-invalid.x-trigger-wrap-focus .x-form-trigger');
            await expectPuppeteer(contractEditDialog).toClick('.x-date-picker table > tbody > tr:nth-child(2) > td > table > tbody > tr:nth-child(2) > td:nth-child(1) > a > em > span');
            await new Promise(r => setTimeout(r, 1000));
            await contractEditDialog.type('input[name=feast_calendar_id]', 'Feast');
            await expectPuppeteer(contractEditDialog).toClick('.x-combo-list-item', {text: 'Feast Calendar'});
            await new Promise(r => setTimeout(r, 2000));
            await expectPuppeteer(contractEditDialog).toFill('input[name=weekdays_0]', '06:00', {delay: 50});
            await new Promise(r => setTimeout(r, 200));
            await expectPuppeteer(contractEditDialog).toFill('input[name=weekdays_1]', '08:00', {delay: 50});
            await new Promise(r => setTimeout(r, 200));
            await expectPuppeteer(contractEditDialog).toFill('input[name=weekdays_2]', '03:00', {delay: 50});
            await new Promise(r => setTimeout(r, 200));
            await expectPuppeteer(contractEditDialog).toFill('input[name=weekdays_3]', '00:00', {delay: 50});
            await new Promise(r => setTimeout(r, 200));
            await expectPuppeteer(contractEditDialog).toFill('input[name=weekdays_4]', '04:00', {delay: 50});
            await new Promise(r => setTimeout(r, 200));
        }, 180000);
        test('edit breaktime configs', async () => {
            if (!contractEditDialog) throw new Error('contractEditDialog missing - "open contract" failed');
            await contractEditDialog.click('[class=new-row] input');
            let breaktime = lib.getNewWindow();
            await new Promise(r => setTimeout(r, 1000));
            await expectPuppeteer(contractEditDialog).toMatchElement('.x-combo-list-item', {
                text: 'Pausenzeit',
                visible: true
            });
            await expectPuppeteer(contractEditDialog).toClick('.x-combo-list-item', {
                text: 'Pausenzeit',
                visible: true
            });
            breaktime = await breaktime;
            await new Promise(r => setTimeout(r, 2000));
            await expectPuppeteer(breaktime).toClick('input[name=time_worked]');
            await lib.makeScreenshot(breaktime,{path: 'screenshots/Error/test1.png'});
            await expectPuppeteer(breaktime).toFill('input[name=time_worked]', '06:00:00', {delay: 50});
            await lib.makeScreenshot(breaktime,{path: 'screenshots/Error/test2.png'});
            await expectPuppeteer(breaktime).toClick('input[name=time_worked]');
            await expectPuppeteer(breaktime).toFill('input[name=break_time]', '01:00:00', {delay: 50});
            await expectPuppeteer(breaktime).toClick('button', {text: 'Ok'});
            await new Promise(r => setTimeout(r, 5000));
            await lib.makeScreenshot(contractEditDialog,{path: 'screenshots/Error/test3.png'});
        }, 180000);

        test('edit workingtimeschema', async () => {
            if (!contractEditDialog) throw new Error('contractEditDialog missing - "open contract" failed');
            await contractEditDialog.type('[class=new-row] input', 'Arbeitszeitlimitierung');
            await new Promise(r => setTimeout(r, 1000));
            let workingtimeschema = lib.getNewWindow();
            await contractEditDialog.keyboard.press('Enter')
            workingtimeschema = await workingtimeschema;
            await new Promise(r => setTimeout(r, 1000));
            await expectPuppeteer(workingtimeschema).toFill('input[name=start_time]', '06:00', {delay: 50});
            await expectPuppeteer(workingtimeschema).toFill('input[name=end_time]', '20:00', {delay: 50});
            await expectPuppeteer(workingtimeschema).toClick('button', {text: 'Ok'});
            await new Promise(r => setTimeout(r, 1000));
            await expectPuppeteer(contractEditDialog).toClick('button', {text: 'Ok'});
            await new Promise(r => setTimeout(r, 2000));
            await lib.clickOnElementWaitPageClosed(employeeEditDialog, 'button', 'Ok', popupCloseOptions);
        }, 180000);

        test('check contract', async () => {
            await new Promise(r => setTimeout(r, 2000));
            await expectPuppeteer(page).toClick('.x-grid3-col-account_id', {text: 'test'});
            await new Promise(r => setTimeout(r, 2000));
            employeeEditDialog = await lib.getEditDialog('Mitarbeitende bearbeiten');
            await expectPuppeteer(employeeEditDialog).toClick('.x-tab-strip-text', {text: 'Verträge'});
            await new Promise(r => setTimeout(r, 5000))
            await employeeEditDialog.waitForSelector('.x-grid3-cell-first .x-grid3-cell-inner.x-grid3-col-start_date');
            await expectPuppeteer(employeeEditDialog).toClick('.x-grid3-cell-first .x-grid3-cell-inner.x-grid3-col-start_date', {timeout: 10000});

            // Now we need to distinguish between mobile view edit form and regular view edit form (entirely different DOM locations).
            isMobile = await employeeEditDialog.evaluate(() => !!document.querySelector('.tw-editdialog.x-hide-display'));
            let buttonSelector = '.x-tab-panel-body .x-panel:not(.x-hide-offsets) .x-panel-bbar .x-toolbar-left td:nth-child(2) table.x-btn:not(.x-item-disabled) button';
            let buttonLabel = 'Vertrag bearbeiten';
            if (isMobile) {
                buttonSelector = 'body > div > div.x-panel:not(.tw-editdialog) .x-toolbar-right button';
                buttonLabel = 'Bearbeiten';
            }

            await employeeEditDialog.waitForSelector(buttonSelector);
            contractEditDialog = await getContractEditDialog(employeeEditDialog, buttonLabel, buttonSelector);

            await contractEditDialog.waitForSelector('.tine-viewport-waitcycle', {hidden: true, timeout: lib.getEnvInt('TEST_TIMEOUT_MASK')});
            await contractEditDialog.waitForNetworkIdle({timeout: lib.getEnvInt('TEST_TIMEOUT_NETWORK_TIMEOUT'), idleTime: lib.getEnvInt('TEST_TIMEOUT_NETWORK_IDLE')});

            expect(await contractEditDialog.evaluate(() => document.querySelector('input[name=weekdays_0]').value)).toEqual('06:00');
            expect(await contractEditDialog.evaluate(() => document.querySelector('input[name=weekdays_1]').value)).toEqual('08:00');
            expect(await contractEditDialog.evaluate(() => document.querySelector('input[name=weekdays_2]').value)).toEqual('03:00');
            expect(await contractEditDialog.evaluate(() => document.querySelector('input[name=weekdays_3]').value)).toEqual('00:00');
            expect(await contractEditDialog.evaluate(() => document.querySelector('input[name=weekdays_4]').value)).toEqual('04:00');
            expect(await contractEditDialog.evaluate(() => document.querySelector('.x-grid3-body div:nth-child(1) .x-grid3-col-configRecord').textContent))
                .toEqual(' Wenn 06:00 Arbeitszeit überschritten sind, werden 01:00 Pausenzeit automatisch abgezogen. (Pausenzeit)');
            expect(await contractEditDialog.evaluate(() => document.querySelector('.x-grid3-body div:nth-child(2) .x-grid3-col-configRecord').textContent))
                .toEqual(' Die Arbeitszeit wird von 06:00 bis 20:00 ausgewertet. (Arbeitszeitlimitierung)');
            await lib.clickOnElementWaitPageClosed(contractEditDialog, 'button.x-btn-text', 'Abbrechen', popupCloseOptions);
        }, 180000);

        test('delete contract via context menu', async () => {
            if (isMobile) {
                const backButtonSelector = 'body > div > div.x-panel:not(.tw-editdialog) .x-toolbar-left button';
                await employeeEditDialog.waitForSelector(backButtonSelector);
                await expectPuppeteer(employeeEditDialog).toClick(backButtonSelector, {text: 'Zurück',timeout: 5000});
            }

            // Attention: This does not work in mobile view!
            // Click on entry, wait for bottom action buttons and click on "Vertrag löschen".
            //await expectPuppeteer(employeeEditDialog).toClick('.x-grid3-cell-first .x-grid3-cell-inner.x-grid3-col-start_date', {timeout: 5000});
            //await expectPuppeteer(employeeEditDialog).toMatchElement('button.x-btn-text', {text: 'Vertrag löschen', visible: true, timeout: 5000});
            //await expectPuppeteer(employeeEditDialog).toClick('button.x-btn-text', {text: 'Vertrag löschen', timeout: 5000});

            // Use context menu instead, it works for both:
            await expectPuppeteer(employeeEditDialog).toClick('.x-grid3-cell-first .x-grid3-cell-inner.x-grid3-col-start_date', {button: 'right', timeout: 5000});
            await employeeEditDialog.waitForSelector('.x-menu-floating .x-menu-list-item:not(.x-item-disabled) a img.x-menu-item-icon.action_delete');
            await expectPuppeteer(employeeEditDialog).toClick('.x-menu-floating .x-menu-list-item:not(.x-item-disabled) a span', {text: 'Vertrag löschen', timeout: 5000});

            // Confirm and wait for confirm dialog to be gone.
            await lib.answerMessageBox(employeeEditDialog, 'yes');
            // Save and wait until the action is completed (give it some extra time so CI doesn't complain).
            await lib.clickOnElementWaitPageClosed(employeeEditDialog, 'button', 'Ok', popupCloseOptions);
        }, 180000);
    });
});

async function getContractEditDialog(page, btnText, btnSelector) {
    const popupPromise = lib.getNewWindow();
    await expectPuppeteer(page).toClick(btnSelector, {text: btnText});
    const popupWindow = await popupPromise;
    await lib.proxyConsole(popupWindow);

    return popupWindow;
}

afterAll(async () => {
    await lib.closeBrowser();
});
