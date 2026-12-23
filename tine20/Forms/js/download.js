/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the name of a download from its Content-Disposition header (RFC 6266): filename* (UTF-8, percent-encoded) first,
 * then filename - fetch() reads the bytes of a header as ISO-8859-1, so a raw UTF-8 name in filename would be garbled
 * (the server sends the real name in filename*, Forms_Controller_PublicApi::_getContentDisposition())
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
 * the message of a refused download: the error of the json the server sends (Forms_Controller_PublicApi::_handle())
 *
 * @param {Response|null} response null: no response (e.g. no connection)
 * @return {Promise<String|null>} null if the server sends no message
 */
export const getErrorMessage = async (response) => {
  try {
    const error = (await response?.json())?.error
    return typeof error === 'string' && error ? error : null
  } catch (e) {
    // no json
    return null
  }
}

/**
 * the node of a file of a form among the attachments of its record (json) - the files of the forms of the app are record
 * attachments: of the response (uploaded files), of the form (files to acknowledge), see
 * Forms_Controller_Form::getFormsFileFolder(). There the node has the path of the record
 * ("/records/<model>/<id>/<name>"), which the preview of the Filemanager opens with the grants of the record. The files
 * of other owners (e.g. EventManager) are in the Filemanager: null
 *
 * @param {Object[]|null} attachments of the record
 * @param {String|null} nodeId
 * @return {Object|null}
 */
export const findAttachment = (attachments, nodeId) => (nodeId &&
  (attachments || []).find((attachment) => attachment?.id === nodeId)) || null

/**
 * downloads the file of the url without leaving the page: fetched, then saved by the browser. Navigating to the url
 * would replace the page with the json of a refused file (e.g. quarantined by the virus scan, scan pending) - the page
 * to fill in a form would lose the answers not sent yet.
 *
 * @param {String} url
 * @param {String} fallbackMessage the message if the server sends none (e.g. no connection)
 * @return {Promise<void>} rejected with an Error with the message of the server if the file is refused
 */
export const downloadUrl = async (url, fallbackMessage) => {
  let response = null
  try {
    response = await fetch(url, { credentials: 'same-origin' })
  } catch (e) {
    // no connection: the fallback message
  }
  if (!response?.ok) {
    throw new Error(await getErrorMessage(response) || fallbackMessage)
  }
  let blob
  try {
    blob = await response.blob()
  } catch (e) {
    throw new Error(fallbackMessage)
  }
  const objectUrl = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = objectUrl
  link.download = getDownloadName(response.headers.get('Content-Disposition'))
  document.body.appendChild(link)
  link.click()
  link.remove()
  // the browser reads the blob after the click
  setTimeout(() => URL.revokeObjectURL(objectUrl), 10000)
}
