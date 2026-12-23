/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import FormatMessage from 'format-message'
import { createBootstrap } from 'bootstrap-vue-next'
import FormFill from './vue/FormFill.vue'
import {
  getApp, translate, getItemTypes, getDefaultLanguage, uploadTempFile, getOriginalValue, getAllowedFileTypes
} from './common'
import { createAnswerState, toAnswers } from './vue/formFill'
import { downloadUrl, findAttachment } from './download'

Ext.ns('Tine.Forms')

// meta data of a stored answer: the server checks concurrent changes by seq / last_modified_time
const STORED_ANSWER_FIELDS = ['id', 'seq', 'created_by', 'creation_time', 'last_modified_by', 'last_modified_time']

const getItemId = (answer) => answer?.item_id?.id || answer?.item_id

/**
 * the answers of a response, shown as the form with its fields (e.g. in the registration dialog): the admin sees and
 * changes the answers, questions are shown / hidden by their rules. With preview: true it is the preview of the form
 * editor.
 *
 * The form is rendered by the Vue component FormFill - the same as the public form, without its checks before saving
 * (admins save answers without them, the server checks them).
 *
 * It is a field of the edit dialog of the owner (e.g. name 'form_response'): the form comes from the owner
 * (setForm()), getValue() / setValue() with the data of Forms_Model_FormResponse. The server checks the answers on
 * save, its errors per question are shown with markErrors().
 */
Tine.Forms.ResponsePanel = Ext.extend(Ext.Panel, {
  /**
   * @cfg {String} name of the field in the record of the dialog
   */
  name: 'form_response',

  /**
   * @cfg {Boolean} preview of the form editor (no response)
   */
  preview: false,

  /**
   * @cfg {String[]} allowedFileTypes the file extensions the owner of the form accepts for uploads (e.g. ['.pdf']) -
   * the server checks them with its list (e.g. EventManager_Controller::checkFileType()); default: the config
   * allowedFileTypes of Forms (forms of the app)
   */
  allowedFileTypes: null,

  /**
   * @cfg {Function} getFileUrl (response, fileAnswer) => download url of a stored file of an answer, used if the file
   *  can't be opened in the preview of the Filemanager (no grant)
   */
  getFileUrl: null,

  isFormField: true,
  border: false,
  autoScroll: true,
  bodyStyle: 'padding: 10px;',
  cls: 'forms-response-panel',

  /**
   * the panel is the field: the dialog's form must not collect anything inside it (Ext.FormPanel collects the fields
   * of every added container by these bubbling events)
   */
  bubbleEvents: [],

  initComponent () {
    this.form = null
    this.response = null
    // the answers shown: the ones of the response, then the ones of FormFill (update:modelValue)
    this.answers = []
    if (this.preview) {
      this.isFormField = false
    }
    // a file of an answer is uploaded (FormFill)
    this.uploading = false
    // the answers can't be changed (setReadOnly())
    this.readOnly = false
    this.addEvents(
      /**
       * @event answerchange
       * an answer was changed by the user
       * @param {Tine.Forms.ResponsePanel} this
       */
      'answerchange',
      /**
       * @event uploadingchange
       * an upload of a file started / all uploads ended - no saving while uploading (isUploading())
       * @param {Tine.Forms.ResponsePanel} this
       * @param {Boolean} uploading
       */
      'uploadingchange'
    )

    // shallow: FormFill gets the arrays it emitted back as they are (no proxies - else it loads them again)
    const { shallowReactive } = window.vue
    this.fillProps = shallowReactive({
      form: null,
      itemTypes: this.itemTypes = getItemTypes(),
      modelValue: [],
      language: getDefaultLanguage(),
      defaultLanguage: getDefaultLanguage(),
      errors: {},
      disabled: false,
      showBookedPlaces: !this.preview,
      uploadFile: (file) => uploadTempFile(file),
      acceptedFileTypes: (this.allowedFileTypes || getAllowedFileTypes()).join(','),
      downloadFile: (item) => this.openNode(item.config?.node_id, null),
      openFile: this.preview ? null : (fileAnswer) => this.openNode(fileAnswer.value_node_id, fileAnswer),
      priceFormatter: (price) => Ext.util.Format.money(price)
    })
    Tine.Forms.ResponsePanel.superclass.initComponent.call(this)
  },

  onRender () {
    Tine.Forms.ResponsePanel.superclass.onRender.apply(this, arguments)
    this.mountVueApp()
  },

  /**
   * FormFill in the body of the panel (bootstrap-scope: the bootstrap styles of the main screen are scoped)
   */
  mountVueApp () {
    const { createApp, h } = window.vue
    const app = getApp()
    const formatMessage = function (template, ...args) {
      return FormatMessage(app.i18n._hidden(template), ...args)
    }
    this.vueApp = createApp({
      render: () => {
        if (!this.fillProps.form) {
          return null
        }
        if (!(this.fillProps.form.items || []).length) {
          return h('div', { class: 'forms-response-empty' }, translate('The form has no questions yet.'))
        }
        return h(FormFill, {
          ...this.fillProps,
          'onUpdate:modelValue': (answers) => this.onAnswersChange(answers),
          onUploading: (uploading) => this.setUploading(uploading)
        })
      }
    })
    // the ids of the elements are unique per app: several forms on one page (e.g. the preview and an answer)
    this.vueApp.config.idPrefix = this.id
    this.vueApp.provide(Symbol.for('formatMessage'), { formatMessage, fmHidden: formatMessage })
    this.vueApp.use(createBootstrap())
    this.vueApp.mount(this.body.createChild({ cls: 'bootstrap-scope forms-response-fill' }).dom)
  },

  onDestroy () {
    this.vueApp?.unmount()
    this.vueApp = null
    Tine.Forms.ResponsePanel.superclass.onDestroy.apply(this, arguments)
  },

  getLang () {
    return this.lang || this.response?.language || getDefaultLanguage()
  },

  /**
   * @param {Object} form data of Forms_Model_Form with items and choices
   * @param {Object|null} response data of Forms_Model_FormResponse: its answers are shown (e.g. another response, the
   *  saved one with the stored files); null: keep the current one and the answers in the fields (e.g. the form changed)
   * @param {String|null} lang language of the texts (default: language of the response)
   */
  setForm (form, response, lang) {
    this.form = form
    if (response !== undefined && response !== null) {
      this.response = response
      this.answers = _.cloneDeep(response.answers || [])
      this.fillProps.modelValue = this.answers
      this.fillProps.errors = {}
      // FormFill drops the uploads of the answers before
      this.setUploading(false)
      // the loaded response: changes of the answers make the panel dirty (e.g. the list of the responses of a form)
      this.originalValue = JSON.stringify(this.response)
    }
    this.lang = lang || null
    this.fillProps.language = this.getLang()
    this.fillProps.form = form
  },

  /**
   * shows changed answers of the response of setForm() (e.g. kept while another response was shown) - the response
   * stays the original value, so the panel is dirty
   *
   * @param {Array} answers the answers of FormFill (update:modelValue)
   */
  setAnswers (answers) {
    // a new array: FormFill loads it (it skips the array it emitted last)
    this.answers = [...(answers || [])]
    this.fillProps.modelValue = this.answers
  },

  onAnswersChange (answers) {
    this.answers = answers
    this.fillProps.modelValue = answers
    this.fireEvent('answerchange', this)
  },

  setUploading (uploading) {
    if (this.uploading !== uploading) {
      this.uploading = uploading
      this.fireEvent('uploadingchange', this, uploading)
    }
  },

  /**
   * a file of an answer is uploaded: the answers must not be saved yet (the answer would be saved without the file)
   */
  isUploading () {
    return this.uploading
  },

  /**
   * the answers are shown, they can't be changed (e.g. no edit grant)
   */
  setReadOnly (readOnly) {
    this.readOnly = !!readOnly
    this.fillProps.disabled = this.readOnly
  },

  /**
   * opens a file (stored file of an answer, file to acknowledge) in the preview of the Filemanager (with download).
   * The files of the forms of the app are attachments of the response / the form: the preview gets their node from the
   * attachments (path of the record, opened with the grants of the record) - Filemanager.getNode() returns their path
   * in the file system, which the preview can't open. Other owners keep their files in the Filemanager (e.g.
   * EventManager). Without access to the file in the Filemanager: the download url of the owner (getFileUrl), e.g. with
   * the grants of the form
   *
   * @param {String} nodeId
   * @param {Object|null} fileAnswer the stored answer of the file
   */
  async openNode (nodeId, fileAnswer) {
    try {
      if (!nodeId || !Tine.Tinebase.appMgr.isEnabled('Filemanager')) {
        throw new Error('no Filemanager')
      }
      const nodeData = findAttachment([...(this.response?.attachments || []), ...(this.form?.attachments || [])], nodeId) ||
        await Tine.Filemanager.getNode(nodeId)
      Tine.Filemanager.QuickLookPanel.openWindow({
        record: Tine.Tinebase.data.Record.setFromJson(nodeData, Tine.Filemanager.Model.Node),
        initialApp: Tine.Tinebase.appMgr.get('Filemanager'),
        requiredGrant: false
      })
    } catch (e) {
      const url = fileAnswer ? this.getFileUrl?.(this.response, fileAnswer) : null
      if (url) {
        await this.downloadFromUrl(url)
      } else {
        Ext.Msg.alert(translate('Open file'), translate('The file could not be opened.'))
      }
    }
  },

  /**
   * downloads the file of the url - a file the server refuses (e.g. quarantined by the virus scan, scan pending): its
   * message instead of the file. Masked meanwhile: the whole file is fetched before the browser saves it.
   *
   * @param {String} url
   */
  async downloadFromUrl (url) {
    const mask = this.rendered ? new Ext.LoadMask(this.getEl(), { msg: translate('Loading ...') }) : null
    mask?.show()
    try {
      await downloadUrl(url, translate('The file could not be opened.'))
    } catch (e) {
      Ext.Msg.alert(translate('Open file'), Ext.util.Format.htmlEncode(e.message))
    } finally {
      mask?.hide()
    }
  },

  /**
   * shows the errors of the server (Forms_Exception_Validation: item id => message)
   */
  markErrors (errors) {
    this.fillProps.errors = errors || {}
    const first = Object.keys(errors || {})[0]
    if (first) {
      _.defer(() => this.body?.dom.querySelector('.forms-fill-invalid')?.scrollIntoView({ block: 'center' }))
    }
  },

  // --- field interface for the edit dialog ---

  getName () {
    return this.name
  },

  setValue (value) {
    this.response = value && typeof value === 'object' ? _.cloneDeep(value) : null
    this.answers = _.cloneDeep(this.response?.answers || [])
    this.fillProps.modelValue = this.answers
    this.fillProps.errors = {}
    this.fillProps.language = this.getLang()
    this.originalValue = JSON.stringify(this.response)
    this.setUploading(false)
    return this
  },

  /**
   * the response with the answers of the shown questions (FormFill: only the visible ones with an answer), with the
   * meta data of the stored answers
   */
  getValue () {
    if (!this.form) {
      return this.response
    }
    const stored = _.keyBy((this.response?.answers || []).filter((answer) => answer.id), getItemId)
    const answers = this.getShownAnswers(this.answers).map((answer) => {
      const itemId = getItemId(answer)
      return {
        ...(stored[itemId] ? _.pick(stored[itemId], STORED_ANSWER_FIELDS) : {}),
        ..._.omit(answer, STORED_ANSWER_FIELDS),
        item_id: itemId
      }
    })
    return {
      ...(this.response || {}),
      form_id: this.form.id || this.response?.form_id,
      language: this.response?.language || this.getLang(),
      answers
    }
  },

  /**
   * the answers of the shown questions with an answer, in the form of FormFill (stored answers and answers of FormFill
   * compare equal)
   */
  getShownAnswers (answers) {
    if (!this.form) {
      return answers || []
    }
    return toAnswers(this.form, createAnswerState(this.form, answers || [], this.itemTypes), this.itemTypes)
  },

  getRawValue () {
    return this.getValue()
  },

  isDirty () {
    // the preview of the editor has nothing to save (it must not make the dialog dirty)
    if (this.preview) {
      return false
    }
    // the original value: the response of setValue() (as JSON), or the value of the dialog's form (trackResetOnLoad)
    return JSON.stringify(this.getShownAnswers(getOriginalValue(this)?.answers)) !==
      JSON.stringify(this.getShownAnswers(this.answers))
  },

  reset () {
    this.setValue(getOriginalValue(this))
  },

  // the answers are checked by the server - only an upload that is still running stops saving
  isValid () {
    return !this.uploading
  },

  validate () {
    return !this.uploading
  },

  markInvalid: Ext.emptyFn,

  clearInvalid () {
    this.markErrors({})
  }
})

Ext.reg('forms.responsepanel', Tine.Forms.ResponsePanel)

export default Tine.Forms.ResponsePanel
