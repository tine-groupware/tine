const expect = require('expect-puppeteer')
const lib = require('../../lib/browser')
require('dotenv').config()
let subject

beforeAll(async () => {
  await lib.getBrowser('E-Mail')
  // the folders of the account come from the mail server after the app is opened - the inbox may take longer than
  // the default timeout of expect-puppeteer (e.g. the first mail access of a pipeline). NOTE: page.waitForSelector has
  // no text option - it matched any folder, not the inbox
  await expect(page).toClick('.t-app-felamimail .x-tree-node a span', {text: 'Posteingang', timeout: 20000})
  await page.waitForTimeout(2000)
})

describe('test email rendering', () => {
  test ('import test emails', async () => {
    for (let i=1; i<=4; i++) {
      let fileToUpload = 'src/test/Felamimail/Test '+i+'.eml'

      await expect(page).toMatchElement('.x-btn-text', {text: 'Nachrichten importieren'});
      await page.waitForTimeout(100); // wait for btn to get active
      await expect(page).toClick('.x-btn-text', {text: 'Nachrichten importieren'});

      let elementHandle = await page.$("input[type=file]");
      await elementHandle.uploadFile(fileToUpload);

      try {
        // There might be a pop-up telling us that only .eml is allowed for no reason
        await page.waitForSelector('button.vue-button.ok-button', {timeout: 2000})
        await expect(page.toClick('button.vue-button.ok-button'))
      } catch (e) {}
      await waitForMessageInGrid('Test ' + i)
    }
    // up to 3 mail checks of 10 s per message (waitForMessageInGrid) - more than the default test timeout
  }, 180000)

  for (let i=1; i<=4; i++) {
    test('light/dark mode email '+i, async () => {
      await openEmailPreview('Test '+i)
      await lib.makeScreenshot(page,{path: 'screenshots/Felamimail/preview-'+i+'.png'})
    })
  }

  for (let i=1; i<=4; i++) {
    test('light/dark mode email '+i+' response', async () => {
      await openEmailResponse('Test '+i, 'response-'+i+'.png')
    })
  }

  test('delete emails', async  () => {
    for (let i=1; i<=4; i++) {
      let title = 'Test ' + i
      await clickMessageInGrid(title)

      await waitForLoadmask(page)

      await expect(page).toClick('.t-app-felamimail .x-btn-text', {text: 'Löschen', timeout: 10000});

      await waitForLoadmask(page)
    }
  })
});

afterAll(async () => {
  browser.close()
});

/**
 * Waits until the grid shows the message with the given subject. If it doesn't, the refresh button checks the mails
 * again.
 *
 * The import reloads the grid only if the mail check after it finds the new message. The other test files run at the
 * same time with the same user, and their browsers check the mails of the same INBOX in the background. If one of them
 * updates the message cache of the INBOX at that moment, the INBOX is locked: the mail check after the import returns
 * without the new message (the INBOX comes back with cache_status "updating"), and the next check is only after the
 * update interval of the user (5 minutes).
 */
async function waitForMessageInGrid (subject) {
  const maxChecks = 3
  for (let check = 1; ; check++) {
    try {
      await page.waitForFunction(
        (text) => Array.from(document.querySelectorAll('.t-app-felamimail .x-grid3-col-subject'))
          .some((el) => el.textContent.replace(/\s+/g, ' ').trim() === text),
        {timeout: 10000},
        subject
      )
      return
    } catch (e) {
      if (check === maxChecks) {
        throw new Error(`message "${subject}" is not in the grid after ${maxChecks} mail checks: ${e.message}`)
      }
    }
    await expect(page).toClick('.t-app-felamimail .x-btn-image.x-tbar-loading')
  }
}

/**
 * clicks the message with the given subject in the grid - after deleting a message the grid reloads, so the click waits
 * for the message (the clicks of the test weren't awaited before)
 */
async function clickMessageInGrid (subject) {
  await expect(page).toClick('.t-app-felamimail .x-grid3-col-subject', {text: subject, timeout: 10000})
}

async function openEmailPreview (title){
  await clickMessageInGrid(title)

  await waitForLoadmask(page)

  await page.waitForSelector('div.preview-panel-felamimail-headers > div:nth-child(1) > div.preview-panel-felamimail-header-row-right', {text: title, timeout: 2000})
  await page.waitForSelector('.preview-panel-felamimail-body')
}

async function openEmailResponse (title, filename){
  await clickMessageInGrid(title)
  let newPage = await lib.getEditDialog('Antworten')

  await waitForLoadmask(newPage)

  await newPage.waitForSelector('input[name="subject"]')
  await lib.makeScreenshot(newPage,{path: 'screenshots/Felamimail/'+filename})
  await newPage.close()
}

async function waitForLoadmask (p){
  try {
    await p.waitForSelector('.ext-el-mask', {timeout: 2000})
  } catch {}
  await p.waitForFunction(() => !document.querySelector('.ext-el-mask'))
}
