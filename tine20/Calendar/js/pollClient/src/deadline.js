/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * A poll deadline is a date (without time): answers are possible until the end of that day.
 * Returns the end of the deadline day (= start of the following day, local time) or null.
 *
 * @param {String|Date} deadline e.g. '2026-12-05 00:00:00'
 * @return {Date|null}
 */
export function getDeadlineEnd (deadline) {
  if (!deadline) {
    return null
  }

  const match = String(deadline).match(/^(\d{4})-(\d{2})-(\d{2})/)
  const date = match ? new Date(+match[1], +match[2] - 1, +match[3]) : new Date(deadline)
  if (isNaN(date.getTime())) {
    return null
  }

  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + 1)
}

/**
 * @param {String|Date} deadline
 * @param {Date} [now]
 * @return {Boolean}
 */
export function isDeadlinePassed (deadline, now = new Date()) {
  const end = getDeadlineEnd(deadline)
  return end !== null && end <= now
}
