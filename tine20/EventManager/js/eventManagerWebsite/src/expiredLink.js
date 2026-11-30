/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import { escape as escapeHtml } from 'lodash';
import { openTokenLink } from './publicToken';

/**
 * email address of an (expired) account token - the payload of a JWT is readable without the key
 */
export function getEmailFromToken (token) {
  try {
    const payload = String(token || '').split('.')[1];
    const json = atob(payload.replace(/-/g, '+').replace(/_/g, '/'));
    return JSON.parse(decodeURIComponent(escape(json))).email || '';
  } catch (e) {
    return '';
  }
}

/**
 * same request as the email dialog of the event page (double opt-in): sends a new link to the email address
 */
async function requestNewLink (eventId, email) {
  const resp = await fetch(`/EventManager/registration/doubleOptIn/${eventId || 'null'}`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ eventId: eventId || null, email })
  });
  if (!resp.ok) {
    throw new Error('Request failed');
  }
  return resp.json();
}

/**
 * the link (account token) has expired: offer to send a new one
 */
export function handleExpiredLink ({ token, eventId, showModal, formatMessage }) {
  const email = getEmailFromToken(token);
  if (!email) {
    showModal({
      title: formatMessage('Link expired'),
      message: formatMessage('This link has expired. Please start again on the event page.'),
      type: 'error'
    });
    return;
  }

  showModal({
    title: formatMessage('Link expired'),
    message: formatMessage('This link has expired. Shall we send you a new link to {email}?', {
      email: `<strong>${escapeHtml(email)}</strong>`
    }),
    type: 'confirm',
    okOnly: false,
    okText: formatMessage('Send a new link'),
    onConfirm: async () => {
      try {
        const data = await requestNewLink(eventId, email);
        if (Array.isArray(data) && data[0]) {
          // logged in: the server returns the link directly
          openTokenLink(data[0]);
          return;
        }
        showModal({
          title: formatMessage('Email sent'),
          message: formatMessage('We have sent you a new link. Please check your emails.'),
          type: 'success'
        });
      } catch (e) {
        showModal({
          title: formatMessage('Error'),
          message: formatMessage('Could not send a new link. Please try again.'),
          type: 'error'
        });
      }
    }
  });
}
