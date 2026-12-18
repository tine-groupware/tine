import { expect as expectPuppeteer } from 'expect-puppeteer';
import lib from '../../lib/browser.js';

/**
 * state of the folder tree and the accounts of E-Mail, reported if the inbox doesn't show
 * NOTE: the inbox still was missing after 20s in a pipeline (the first mail access of the job): a failed folder request
 *       leaves its query pending, the tree doesn't load it again - this tells a slow mail server from a failed request
 */
const getFolderTreeState = () => page.evaluate(() => {
  const app = Tine.Tinebase.appMgr.get('Felamimail')
  const folderStore = app.getFolderStore()
  const isShown = (el) => el.offsetParent && el.getBoundingClientRect().right > 0
  return {
    accounts: app.getAccountStore().getRange().map((account) => ({
      name: account.get('name'),
      imap_status: account.get('imap_status'),
      lastIMAPException: account.getLastIMAPException?.()?.message,
    })),
    nodes: [...document.querySelectorAll('.t-app-felamimail .x-tree-node-el')].filter(isShown)
      .map((el) => el.textContent.trim() + (el.classList.contains('x-tree-node-loading') ? ' (loading)' : '')),
    folders: folderStore.getCount(),
    queriesPending: folderStore.queriesPending,
    queriesDone: folderStore.queriesDone,
    windows: [...document.querySelectorAll('.x-window')].filter(isShown)
      .map((el) => el.textContent.replace(/\s+/g, ' ').trim().slice(0, 300)),
  }
})

beforeAll(async () => {
  await lib.getBrowser('E-Mail')
  // the folders of the account come from the mail server after the app is opened - the inbox may take longer than
  // the default timeout of expect-puppeteer (e.g. the first mail access of a pipeline). NOTE: waitForSelector has no
  // text option, it doesn't wait for the inbox
  try {
    await lib.clickOnElementWithLabel(page, '.t-app-felamimail .x-tree-node a span', 'Posteingang',
        {timeout: lib.getEnvInt('TEST_TIMEOUT_CONTENT_READY')})
  } catch (e) {
    e.message += `, folder tree: ${JSON.stringify(await getFolderTreeState().catch((err) => err.message))}`
    throw e
  }
  await new Promise(r => setTimeout(r, 2000))
})

describe('test email rendering', () => {
  test ('import test emails', async () => {
    for (let i=1; i<=4; i++) {
      let fileToUpload = 'src/test/Felamimail/Test '+i+'.eml'

      await expectPuppeteer(page).toMatchElement('.t-app-felamimail .x-toolbar-left-row .x-btn-text', {text: 'Nachrichten importieren'});

      const selector = '.t-app-felamimail .x-toolbar-left-row input[type="file"]';
      await lib.uploadFile(page, fileToUpload, selector);

      try {
        // There might be a pop-up telling us that only .eml is allowed for no reason
        await page.waitForSelector('button.vue-button.ok-button', {timeout: 2000})
        await expectPuppeteer(page.toClick('button.vue-button.ok-button'))
      } catch (e) {}
      await waitForMessageInGrid('Test ' + i);
    }
    // up to 3 mail checks of TEST_TIMEOUT_GRID_UPDATED per message (waitForMessageInGrid) - more than the default test
    // timeout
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
      await lib.clickOnElementWithLabel(page, '.t-app-felamimail .x-grid3-col-subject', title);

      await waitForLoadmask(page)

      await lib.clickOnElementWithLabel(page, '.t-app-felamimail .x-btn-text', 'Löschen');

      await waitForLoadmask(page)
    }
  })
});

afterAll(async () => {
  await lib.closeBrowser();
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
  const maxChecks = 3;
  for (let check = 1; ; check++) {
    try {
      await page.waitForFunction(
        (text) => Array.from(document.querySelectorAll('.t-app-felamimail .x-grid3-col-subject'))
          .some((el) => el.textContent.replace(/\s+/g, ' ').trim() === text),
        {timeout: lib.getEnvInt('TEST_TIMEOUT_GRID_UPDATED')},
        subject
      );
      return;
    } catch (e) {
      if (check === maxChecks) {
        throw new Error(`message "${subject}" is not in the grid after ${maxChecks} mail checks`, {cause: e});
      }
    }
    await lib.clickOnElement(page, '.t-app-felamimail .x-btn-image.x-tbar-loading');
  }
}

async function openEmailPreview (title){
  await lib.clickOnElementWithLabel(page, '.t-app-felamimail .x-grid3-col-subject', title);

  await page.waitForSelector('.x-border-panel .x-panel:not(.x-hide-display) .email-stapled-container');

  await page.waitForSelector('div.preview-panel-felamimail-headers > div:nth-child(1) > div.preview-panel-felamimail-header-row-right', {text: title, timeout: 2000})
  await page.waitForSelector('.preview-panel-felamimail-body')
}

async function openEmailResponse (title, filename){
  await lib.clickOnElementWithLabel(page, '.t-app-felamimail .x-grid3-col-subject', title);
  let newPage = await lib.getEditDialog('Antworten')

  await waitForLoadmask(newPage)

  await newPage.waitForSelector('input[name="subject"]')
  await lib.makeScreenshot(newPage,{path: 'screenshots/Felamimail/'+filename})
  // TODO: Add wrapper function to helpers lib.
  await newPage.close();
  await page.bringToFront();
  await waitForLoadmask(page);
}

async function waitForLoadmask(p) {
  const maskSelectors = ['.tine-viewport-waitcycle', '.ext-el-mask', '.x-mask-loading'];
  const timeout = lib.getEnvInt('TEST_TIMEOUT_MASK');

  await p.waitForFunction(
    (masks) => {
      const isSelectorVisible = (sel) => {
        const el = document.querySelector(sel);
        if (!el) return false;
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') return false;
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
      };
      return masks.every((sel) => !isSelectorVisible(sel));
    },
    {timeout},
    maskSelectors,
    );
}
