/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { getText as getLocalizedText } from './localized'
import { findAttachment } from './download'

export const getApp = () => Tine.Tinebase.appMgr.get('Forms')

/**
 * translation of Forms
 */
// named like a keyword of langHelper (xgettext) - the texts are extracted for the translations
export const translate = (msgid) => getApp().i18n._(msgid)

/**
 * the item types of the server (type id => {expectsAnswer, hasChoices, valueField, config})
 */
export const getItemTypes = () => getApp().getRegistry().get('itemTypes') || {}

/**
 * the translated text of a keyfield value of Forms (e.g. itemType, ruleOperator) as html - the keyfield renderer of
 * Tinebase (its store is created only once)
 */
export const renderKeyfield = (keyfieldName, id) => {
  return Tine.Tinebase.widgets.keyfield.Renderer.get('Forms', keyfieldName, 'text')(id)
}

/**
 * the translated text of a keyfield value of Forms as plain text (combo boxes, menus)
 */
export const getKeyfieldText = (keyfieldName, id) => Ext.util.Format.htmlDecode(renderKeyfield(keyfieldName, id))

/**
 * the names of the item types (keyfield itemType of Forms - like the type combo of the question), in the order of the
 * keyfield (= order of the add menu)
 */
export const getTypeNames = () => {
  const store = Tine.Tinebase.widgets.keyfield.StoreMgr.get('Forms', 'itemType')
  return _.fromPairs(store.getRange().map((r) => [r.get('id'), r.get('i18nValue') || r.get('value')]))
}

export const getTypeName = (type) => getKeyfieldText('itemType', type) || type

/**
 * the default language of the texts of forms (config languagesAvailable of Forms)
 */
export const getDefaultLanguage = () => {
  return Tine.Tinebase.widgets.keyfield.getDefinition('Forms', 'languagesAvailable')?.default || 'de'
}

/**
 * the text of a localized property in the language (fallback: default language, first text)
 */
export const getText = (localizations, language) => getLocalizedText(localizations, language, getDefaultLanguage())

/**
 * sets the text of the language in a localized property, returns the new array
 */
export const setText = (localizations, language, text) => {
  text = text ?? ''
  const result = _.map(localizations || [], (localization) => ({ ...localization }))
  const localization = _.find(result, { language })
  if (localization) {
    localization.text = text
  } else if (text !== '') {
    result.push({ language, text })
  }
  return result
}

/**
 * uploads a file of the browser as temp file
 *
 * @return {Promise<Object>} the temp file (id, name, size, type)
 */
export const uploadTempFile = (file) => new Promise((resolve, reject) => {
  const upload = new Ext.ux.file.Upload({
    file,
    id: Tine.Tinebase.uploadManager.generateUploadId(),
    isFolder: false
  })
  upload.on('uploadstart', Tine.Tinebase.uploadManager.onUploadStart, this)
  upload.on('uploadcomplete', (upload, fileRecord) => {
    Tine.Tinebase.uploadManager.onUploadComplete()
    resolve(fileRecord.get('tempFile'))
  })
  upload.on('uploadfailure', () => {
    Tine.Tinebase.uploadManager.onUploadComplete()
    reject(new Error('upload failed'))
  })
  upload.upload()
})

/**
 * opens a stored file of a form (the file of an answer, a file to acknowledge) in the preview of the Filemanager (with
 * download). The files of the forms of the app are attachments of the response / the form: the preview gets their node
 * from the attachments (path of the record, opened with the grants of the record) - Filemanager.getNode() returns their
 * path in the file system, which the preview can't open. Other owners keep their files in the Filemanager (e.g.
 * EventManager).
 *
 * @param {String} nodeId
 * @param {Object[]} attachments of the response / the form (json)
 * @return {Promise<void>} rejected if the file can't be opened (no Filemanager, no access to the file)
 */
export const openFilePreview = async (nodeId, attachments) => {
  if (!nodeId || !Tine.Tinebase.appMgr.isEnabled('Filemanager')) {
    throw new Error('no Filemanager')
  }
  const nodeData = findAttachment(attachments, nodeId) || await Tine.Filemanager.getNode(nodeId)
  Tine.Filemanager.QuickLookPanel.openWindow({
    record: Tine.Tinebase.data.Record.setFromJson(nodeData, Tine.Filemanager.Model.Node),
    initialApp: Tine.Tinebase.appMgr.get('Filemanager'),
    requiredGrant: false
  })
}

/**
 * the file extensions that may be uploaded to a form (config allowedFileTypes of Forms, e.g. ['.pdf', '.png'])
 */
export const getAllowedFileTypes = () => Tine.Tinebase.configManager.get('allowedFileTypes', 'Forms') || []

/**
 * the original value of a form field of Forms (Tine.Forms.FormEditPanel, Tine.Forms.ResponsePanel) as JSON: setValue()
 * keeps it as JSON, Ext.form.BasicForm (trackResetOnLoad) sets the value itself
 */
export const getOriginalJson = (field) => {
  if (typeof field.originalValue === 'string') {
    return field.originalValue
  }
  // also without an original value (e.g. a panel that is no field of a dialog): null
  if (!field.originalJson || field.originalJson.value !== field.originalValue) {
    field.originalJson = { value: field.originalValue, json: JSON.stringify(field.originalValue ?? null) }
  }
  return field.originalJson.json
}

export const getOriginalValue = (field) => JSON.parse(getOriginalJson(field))
