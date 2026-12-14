/*
 * tine Groupware
 *
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * The account token of the public registration (JWT of the verified email address) is not kept in the address of
 * the page: people copied the address of the registration form and sent it to others, who then registered with the
 * verified email address of the sender. The token is taken out of the address (and the browser history) into the
 * sessionStorage of the tab - it survives a reload, but isn't part of a copied, shared or bookmarked address. Such an
 * address leads to the double opt-in again.
 *
 * The same goes for the consent token of the link for the guardian (?consent=...).
 *
 * The token 'preview' (registration preview of the admin client) stays in the address.
 */

export const PREVIEW_TOKEN = 'preview';

const TOKEN_KEY = 'EventManager.accountToken';
const CONSENT_KEY = 'EventManager.consentToken';

// paths with the token as last part: [path without token, token]
const TOKEN_PATHS = [
  /^(\/EventManager\/view\/event\/[^/]+\/registration)\/([^/]+)\/?$/,
  /^(\/EventManager\/view\/account)\/([^/]+)\/?$/,
];

const storage = () => {
  try {
    return window.sessionStorage;
  } catch (e) {
    return null; // e.g. storage disabled
  }
};

const setItem = (key, value) => {
  try {
    if (value) {
      storage()?.setItem(key, value);
    } else {
      storage()?.removeItem(key);
    }
  } catch (e) {
    // quota / disabled storage: the token is just not kept
  }
};

/**
 * splits the token off a URL - the preview token stays
 *
 * @return {{url: URL, token: string|null}}
 */
const splitToken = (url) => {
  for (const pattern of TOKEN_PATHS) {
    const match = url.pathname.match(pattern);
    if (match) {
      const token = decodeURIComponent(match[2]);
      if (token === PREVIEW_TOKEN) {
        return { url, token: null };
      }
      url.pathname = match[1];
      return { url, token };
    }
  }
  return { url, token: null };
};

/**
 * the account token of this tab (the preview token, if it is the preview)
 *
 * @param route current route (for the preview token)
 */
export function getToken(route = null) {
  if (route?.params?.token === PREVIEW_TOKEN) {
    return PREVIEW_TOKEN;
  }
  return storage()?.getItem(TOKEN_KEY) || null;
}

/**
 * the claims of a token (e.g. the verified email address) - not verified, only for the form: the server checks the
 * token itself
 *
 * @return {Object} empty for no / an invalid token (e.g. the preview token)
 */
export function getTokenClaims(token) {
  try {
    const payload = String(token || '').split('.')[1];
    if (!payload) {
      return {};
    }
    const base64 = payload.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - (payload.length % 4)) % 4);
    const bytes = Uint8Array.from(atob(base64), c => c.charCodeAt(0));
    const claims = JSON.parse(new TextDecoder().decode(bytes));
    return claims && typeof claims === 'object' ? claims : {};
  } catch (e) {
    return {};
  }
}

/**
 * the consent token of the guardian link of this tab
 */
export function getConsentToken() {
  return storage()?.getItem(CONSENT_KEY) || null;
}

export function clearConsentToken() {
  setItem(CONSENT_KEY, null);
}

/**
 * takes the tokens out of the address of the page into the tab - call it before the router reads the address
 */
export function hideTokenInAddress() {
  const { url, token } = splitToken(new URL(window.location.href));
  if (!token) {
    return;
  }

  setItem(TOKEN_KEY, token);
  // a link with a new token starts afresh: the consent token belongs to the guardian link only
  setItem(CONSENT_KEY, url.searchParams.get('consent'));
  url.searchParams.delete('consent');

  window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
}

/**
 * opens a link containing a token (e.g. the registration link for a user logged in to tine) - the token never shows
 * up in the address
 *
 * @param {string} link path (or URL) of the link
 */
export function openTokenLink(link) {
  const { url, token } = splitToken(new URL(link, window.location.origin));
  if (token) {
    setItem(TOKEN_KEY, token);
    setItem(CONSENT_KEY, null);
  }
  window.location.href = url.pathname + url.search + url.hash;
}
