// CI only: creates the bookmarks of MONITOR_BOOKMARKS_JSON for the test user via the JSON API
// (name + url = urlStartsWith), so the monitor test finds them. Existing bookmarks with the same
// name are left untouched. Locally, create the bookmarks manually (see monitor.md).
//
//     node src/monitor/sync-bookmarks.mjs
//
// Uses TEST_URL, TEST_USERNAME, TEST_PASSWORD and MONITOR_BOOKMARKS_JSON
// (precedence as in the monitor tests: env vars > .env.monitor > .env).

import path from 'path';
import {fileURLToPath} from 'url';
import dotenv from 'dotenv';

const e2eDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
dotenv.config({path: path.join(e2eDir, '.env.monitor'), quiet: true});
dotenv.config({path: path.join(e2eDir, '.env'), quiet: true});

const url = `${process.env.TEST_URL.replace(/\/$/, '')}/index.php`;
let cookie = '';
let jsonKey = '';

async function call(method, params) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Tine20-Request-Type': 'JSON',
            'X-Tine20-JsonKey': jsonKey,
            Cookie: cookie,
        },
        body: JSON.stringify({jsonrpc: '2.0', id: 1, method, params}),
    });
    const setCookies = response.headers.getSetCookie().map(c => c.split(';')[0]);
    if (setCookies.length) {
        cookie = setCookies.join('; ');
    }
    const body = await response.json();
    if (body.error) {
        throw new Error(`${method}: ${JSON.stringify(body.error)}`);
    }
    return body.result;
}

const {targets} = JSON.parse(process.env.MONITOR_BOOKMARKS_JSON || '{}');
if (!Array.isArray(targets)) {
    throw new Error('MONITOR_BOOKMARKS_JSON is missing or has no targets array');
}

const login = await call('Tinebase.login', {username: process.env.TEST_USERNAME, password: process.env.TEST_PASSWORD});
if (!login.success) {
    throw new Error(`login failed for ${process.env.TEST_USERNAME}`);
}
jsonKey = login.jsonKey;

for (const target of targets) {
    const found = await call('Bookmarks.searchBookmarks', {
        filter: [{field: 'name', operator: 'equals', value: target.name}],
        paging: {},
    });
    if (found.totalcount > 0) {
        console.log(`[exists] ${target.name}`);
        continue;
    }
    if (!target.urlStartsWith) {
        throw new Error(`${target.name}: no urlStartsWith, cannot create the bookmark`);
    }
    await call('Bookmarks.saveBookmark', {recordData: {name: target.name, url: target.urlStartsWith}});
    console.log(`[created] ${target.name} -> ${target.urlStartsWith}`);
}
