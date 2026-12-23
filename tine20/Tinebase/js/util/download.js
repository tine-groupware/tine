/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * downloads of files without leaving the page (fetch() instead of navigating / an iframe): the page can show the
 * message of a refused file (e.g. quarantined by the virus scan, scan pending) - e.g. the public pages of the apps,
 * which would lose what was filled in
 */

/**
 * the name of a download from its Content-Disposition header (RFC 6266): filename* (UTF-8, percent-encoded) first,
 * then filename - fetch() reads the bytes of a header as ISO-8859-1, so a raw UTF-8 name in filename would be garbled
 * (the server sends the real name in filename*, Tinebase_Helper::getContentDisposition())
 *
 * @param {String|null} contentDisposition
 * @param {String} fallback the name if the header has none
 * @return {String}
 */
export const getDownloadName = (contentDisposition, fallback = 'file') => {
  const header = contentDisposition || ''
  const extended = /filename\*\s*=\s*UTF-8''([^;\s]+)/i.exec(header)
  if (extended) {
    try {
      return decodeURIComponent(extended[1])
    } catch (e) {
      // not valid percent-encoding: the plain name
    }
  }
  return /filename\s*=\s*"([^"]*)"/i.exec(header)?.[1] || /filename\s*=\s*([^;\s]+)/i.exec(header)?.[1] || fallback
}

/**
 * the json of a response, null if it has none
 *
 * @param {Response|null} response null: no response (e.g. no connection)
 * @return {Promise<*>}
 */
export const readJson = async (response) => {
  try {
    return (await response?.json()) ?? null
  } catch (e) {
    return null
  }
}

/**
 * the message of a refused download in the json of the server: the string itself, its "error" or its "message"
 *
 * @param {*} data the json of the response
 * @return {String|null} null if the server sends no message
 */
export const getErrorMessage = (data) => {
  const message = typeof data === 'string' ? data : (data?.error ?? data?.message)
  return typeof message === 'string' && message ? message : null
}

/**
 * lets the browser save the blob under the name
 *
 * @param {Blob} blob
 * @param {String} name
 */
export const saveBlob = (blob, name) => {
  const objectUrl = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = objectUrl
  link.download = name
  document.body.appendChild(link)
  link.click()
  link.remove()
  // the browser reads the blob after the click
  setTimeout(() => URL.revokeObjectURL(objectUrl), 10000)
}

/**
 * downloads the file of the url without leaving the page: fetched, then saved by the browser under the name of the
 * Content-Disposition header. Navigating to the url would replace the page with the json of a refused file.
 *
 * @param {String} url
 * @param {String} fallbackMessage the message if the server sends none (e.g. no connection)
 * @param {Object} [options]
 * @param {String} [options.fallbackName] the name if the server sends none
 * @param {Function} [options.getMessage] (json, response) => the message of a refused download, null: the fallback
 *        message - default: getErrorMessage()
 * @return {Promise<void>} rejected with an Error with the message if the file is refused - its "status" (0: no
 *         response) and "data" (the json of the server)
 */
export const downloadUrl = async (url, fallbackMessage, { fallbackName = 'file', getMessage = getErrorMessage } = {}) => {
  let response = null
  try {
    response = await fetch(url, { credentials: 'same-origin' })
  } catch (e) {
    // no connection: the fallback message
  }
  if (!response?.ok) {
    const data = await readJson(response)
    throw Object.assign(new Error(getMessage(data, response) || fallbackMessage), {
      status: response?.status ?? 0,
      data
    })
  }
  let blob
  try {
    blob = await response.blob()
  } catch (e) {
    throw Object.assign(new Error(fallbackMessage), { status: response.status, data: null })
  }
  saveBlob(blob, getDownloadName(response.headers.get('Content-Disposition'), fallbackName))
}
