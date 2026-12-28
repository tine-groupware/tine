/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { translate } from './common'
import './FormEditPanel'
import './ResponsesPanel'
import './EvaluationPanel'

/**
 * the url of the page to fill in a form (Forms_Controller_PublicApi)
 */
export const getFormUrl = (formId) => Tine.Tinebase.common.getUrl().replace(/\/+$/, '') +
  '/Forms/view/form/' + encodeURIComponent(formId)

/**
 * opens the page to fill in a form in a new tab of the browser (like the website actions of EventManager)
 */
export const openFormPage = (formId) => {
  window.open(getFormUrl(formId), '_blank')
}

/**
 * edit dialog of a form of the app Forms: the default dialog of the model (record form: name, public link, open from
 * / until; description in the east panel) with the tabs "Questions" (Tine.Forms.FormEditPanel), "Answers"
 * (Tine.Forms.ResponsesPanel) and "Evaluation" (Tine.Forms.EvaluationPanel), and the actions "Fill in" /
 * "Copy link" for the page to fill in the form
 */
Tine.Forms.FormEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {
  appName: 'Forms',
  modelName: 'Form',
  windowWidth: 1100,
  windowHeight: 750,
  // the attachments of a form are its files to acknowledge (tab "Questions"), not managed in the dialog
  hideAttachmentsPanel: true,
  /**
   * @cfg {Boolean} showAnswers
   * opens the dialog on the tab "Answers" (the link of the notification emails, Tine.Forms.Application.showAnswers())
   */
  showAnswers: false,

  initComponent () {
    this.app = Tine.Tinebase.appMgr.get('Forms')
    this.formEditPanel = new Tine.Forms.FormEditPanel({ isFormField: false })
    // the form as stored on the server and the grants of the user on it (onAfterRecordLoad())
    this.storedForm = null
    this.storedGrants = null
    this.responsesPanel = new Tine.Forms.ResponsesPanel({
      // the answers belong to the stored questions - the server checks them against these, not against unsaved
      // changes of the editor (a deleted / hidden question would delete its answer)
      getForm: () => this.storedForm,
      // the grants of the folder of the stored form (onAfterRecordLoad()): the answers are changed with the edit grant,
      // deleted with the delete grant
      getGrants: () => this.storedGrants,
      // the booked places of the options changed (answers saved, a response deleted)
      onPlacesChanged: () => this.reloadBookedPlaces()
    })
    // the evaluation of the stored responses (not of unsaved changes of the answers)
    this.evaluationPanel = new Tine.Forms.EvaluationPanel()
    Tine.Forms.FormEditDialog.superclass.initComponent.call(this)
  },

  /**
   * the changed answers of the responses (tab "Answers") are not in the record of the form: closing the dialog asks
   * before they are lost
   */
  onBeforeClose () {
    if (this.checkUnsavedChanges && this.window.confirmLeavSite && this.responsesPanel.isDirty()) {
      // ext windows only ask to leave if vetoed due to unsaved changes
      this.window.hasUnsavedChanges = true
      return false
    }
    return Tine.Forms.FormEditDialog.superclass.onBeforeClose.apply(this, arguments)
  },

  /**
   * the changed answers of the responses (tab "Answers") are saved before the form - after a warning if answers of
   * someone else were changed: "No" discards them when the dialog is closed (else they stay changed), "Cancel" keeps
   * the dialog open. One save at a time: while the answers are saved the whole dialog is masked - a second "Ok" would
   * save them twice (the second one fails: "saved by someone else in the meantime").
   *
   * @param {Boolean} closeWindow
   */
  async onApplyChanges (closeWindow) {
    if (this.saving || this.savingAnswers) {
      return
    }
    if (!this.readOnly && this.responsesPanel.isDirty()) {
      this.savingAnswers = true
      try {
        const answer = await this.responsesPanel.confirmSave(closeWindow)
        if (answer === 'cancel') {
          return
        }
        if (answer === 'yes') {
          this.showLoadMask()
          let saved
          try {
            saved = await this.responsesPanel.saveChanges()
          } finally {
            await this.hideLoadMask()
          }
          // not saved (e.g. an error of the server, shown at the answers): the dialog stays open
          if (!saved) {
            return
          }
        } else if (closeWindow) {
          this.responsesPanel.discardChanges()
        }
      } finally {
        this.savingAnswers = false
      }
    }
    return Tine.Forms.FormEditDialog.superclass.onApplyChanges.call(this, closeWindow)
  },

  /**
   * the booked places of the options of the stored form after answers were saved or a response was deleted: the
   * answers show the fully booked options of the server (also of the other responses)
   */
  async reloadBookedPlaces () {
    const formId = this.storedForm?.id
    if (!formId) {
      return
    }
    let form
    try {
      form = await Tine.Forms.getForm(formId)
    } catch (e) {
      // the places are checked by the server anyway
      return
    }
    // e.g. closed with "Ok" meanwhile
    if (this.isDestroyed || this.storedForm?.id !== formId) {
      return
    }
    const booked = {}
    for (const item of form.items || []) {
      for (const choice of item.choices || []) {
        booked[choice.id] = choice.booked_places
      }
    }
    // a new object, not changed in place: the answers (shallowReactive props) render again only for another form object
    this.storedForm = {
      ...this.storedForm,
      items: (this.storedForm.items || []).map((item) => item.choices
        ? {
            ...item,
            choices: item.choices.map((choice) => choice.id in booked
              ? { ...choice, booked_places: booked[choice.id] }
              : choice)
          }
        : item)
    }
    this.responsesPanel.refreshForm()
  },

  /**
   * without the edit grant the dialog only shows the form: nothing can be changed - neither the form with its
   * questions nor the answers ("Close" instead of "Cancel", no "Ok"). The default dialog sets its fields read only in
   * onAfterRecordLoad() if readOnly is set.
   *
   * @param {Boolean} editable
   */
  setEditable (editable) {
    const readOnly = !!this.initialConfig?.readOnly || !editable
    if (readOnly !== !!this.readOnly) {
      this.readOnly = readOnly
      this.action_saveAndClose.setHidden(readOnly)
      // the texts of the default dialog (Tinebase)
      this.action_cancel.setText(readOnly ? window.i18n._hidden('Close') : window.i18n._hidden('Cancel'))
    }
  },

  /**
   * a copy of a form: the copied questions come from the server (new ids, rules point to the copied questions)
   */
  doCopyRecord () {
    const sourceId = this.record.id
    Tine.Forms.FormEditDialog.superclass.doCopyRecord.call(this)
    this.on('load', (dialog, record, ticketFn) => {
      const ticket = ticketFn()
      Tine.Forms.copyForm(sourceId, false)
        .then((copy) => record.set('items', copy.items))
        .catch(() => {
          record.set('items', [])
          Ext.MessageBox.alert(translate('Failed'), translate('The questions could not be copied.'))
        })
        .finally(ticket)
    }, this, { single: true })
  },

  initActions () {
    Tine.Forms.FormEditDialog.superclass.initActions.apply(this, arguments)
    this.action_fillIn = new Ext.Action({
      text: translate('Fill in'),
      tooltip: translate('Opens the page to fill in the form in a new tab'),
      iconCls: 'action_edit',
      disabled: true,
      handler: () => openFormPage(this.record.id)
    })
    this.action_copyLink = new Ext.Action({
      text: translate('Copy link'),
      tooltip: translate('Copies the link of the page to fill in the form'),
      iconCls: 'action_copy',
      disabled: true,
      handler: () => this.copyLink()
    })
    // before the language picker (right) of the default toolbar
    this.tbarItems = [this.action_fillIn, this.action_copyLink, ...(this.tbarItems || [])]
  },

  async copyLink () {
    const url = getFormUrl(this.record.id)
    try {
      await navigator.clipboard.writeText(url)
      // short notice without icon (an alert with its warning icon would look like an error)
      Ext.ux.MessageBox.msg(translate('Copy link'), translate('The link was copied.'))
    } catch (e) {
      // no clipboard (e.g. not https): the link to copy it by hand
      Ext.MessageBox.prompt(translate('Copy link'), translate('Link to fill in the form'), Ext.emptyFn, this, false, url)
    }
  },

  onAfterRecordLoad () {
    const saved = !!this.record.id && !this.record.phantom
    // the grants of the loaded form: the server checks them on the stored form, and the record keeps only the id of
    // the folder once the form of the dialog updated it
    this.storedGrants = _.get(this.record, this.recordClass.getMeta('grantsPath')) ||
      this.containerSelectCombo?.selectedContainer?.account_grants || null
    // before the default dialog sets its fields: the answers are changed with the edit grant - without it the form and
    // its questions can't be changed either (a new form: the grants of a new record)
    this.setEditable(!saved || !!(this.storedGrants?.editGrant || this.storedGrants?.adminGrant))
    Tine.Forms.FormEditDialog.superclass.onAfterRecordLoad.apply(this, arguments)
    this.action_fillIn.setDisabled(!saved)
    this.action_copyLink.setDisabled(!saved)
    this.formEditPanel.setValue(this.record.data)
    this.formEditPanel.setReadOnly(this.readOnly)
    // a copy: the editor and the record change, this one stays as loaded
    this.storedForm = _.cloneDeep(this.record.data)
    // the responses are loaded when the tab "Answers" is opened
    this.responsesPanel.setFormId(saved ? this.record.id : null)
    this.responsesPanel.updateActions()
    // e.g. saved with "Apply": the selected response with the stored questions, its changed answers stay
    this.responsesPanel.refreshForm()
    if (this.responsesPanel.isVisible()) {
      this.responsesPanel.loadIfNeeded()
    }
    // e.g. saved with "Apply": the texts of the changed questions
    this.evaluationPanel.setFormId(saved ? this.record.id : null)
    if (this.evaluationPanel.isVisible()) {
      this.evaluationPanel.load()
    }
  },

  onRecordUpdate () {
    Tine.Forms.FormEditDialog.superclass.onRecordUpdate.apply(this, arguments)
    this.record.set('items', this.formEditPanel.getValue().items)
  },

  /**
   * the default tabs of the model (record form, history) plus "Questions", "Answers" and "Evaluation" after the first
   * one
   */
  getFormItems () {
    const formItems = Tine.Forms.FormEditDialog.superclass.getFormItems.call(this)
    formItems.items.splice(1, 0, {
      title: translate('Questions'),
      border: false,
      frame: true,
      layout: 'fit',
      items: [this.formEditPanel]
    }, {
      title: translate('Answers'),
      // the tab of showAnswers, by its id - not by its position (more tabs, e.g. of plugins, may come before it)
      itemId: 'answers',
      border: false,
      frame: true,
      layout: 'fit',
      items: [this.responsesPanel],
      listeners: {
        // the answers are shown with the stored questions (not the unsaved changes of the editor)
        activate: () => this.responsesPanel.loadIfNeeded()
      }
    }, {
      title: translate('Evaluation'),
      border: false,
      frame: true,
      layout: 'fit',
      items: [this.evaluationPanel],
      listeners: {
        // all responses as stored now (also the answers changed or deleted in the tab "Answers")
        activate: () => this.evaluationPanel.load()
      }
    })
    if (this.showAnswers) {
      // the answers are loaded with the record (onAfterRecordLoad())
      formItems.activeTab = 'answers'
    }
    return formItems
  }
})
