/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { getText, translate } from './common'
import './ResponsePanel'

// login name of the system user of the responses sent with the public link (Tinebase_User::SYSTEM_USER_ANONYMOUS)
const ANONYMOUS_LOGIN_NAME = 'anonymoususer'

/**
 * the user who sent the response (created_by), null for an anonymous response (public link)
 */
const getSender = (createdBy) => {
  // not expanded: the id of the user
  const user = typeof createdBy === 'string' ? { accountId: createdBy } : createdBy
  return user?.accountId && user.accountLoginName !== ANONYMOUS_LOGIN_NAME ? user : null
}

/**
 * the responses of a form of the app (tab "Answers" of Tine.Forms.FormEditDialog): the list of the responses on the
 * left, the answers of the selected one on the right (Tine.Forms.ResponsePanel) - users with edit grant change them
 * (also the answers of others, after a warning), with delete grant delete them (checked by the server as well).
 *
 * The changed answers of several responses are kept (marked in the list) until they are saved - with "Save answers" or
 * with the dialog (saveChanges()) - or discarded with the dialog.
 */
Tine.Forms.ResponsesPanel = Ext.extend(Ext.Panel, {
  layout: 'border',
  border: false,

  /**
   * @cfg {Function} getForm () => data of the stored form (with the questions) - the answers are checked against it
   */
  getForm: null,

  /**
   * @cfg {Function} onPlacesChanged () => called when the booked places of the options may have changed: answers were
   * saved or a response was deleted
   */
  onPlacesChanged: null,

  /**
   * @cfg {Function} getGrants () => grants of the user on the form (account_grants of its folder)
   */
  getGrants: null,

  /**
   * @cfg {Number} pageSize responses per page
   */
  pageSize: 50,

  initComponent () {
    this.formId = null
    this.loadedFormId = null
    // the changed answers not saved yet: response id => { record, answers (of FormFill), value (to save) }
    this.changes = new Map()
    // the response shown in the answers panel
    this.shownRecord = null
    // the responses of the form page by page (Forms.searchFormResponses with paging), newest first
    const panel = this
    const ResponsesProxy = Ext.extend(Ext.data.DataProxy, {
      doRequest (action, rs, params, reader, callback, scope, arg) {
        Tine.Forms.searchFormResponses(panel.formId, { start: params.start || 0, limit: params.limit || panel.pageSize, sort: 'creation_time', dir: 'DESC' })
          .then((result) => callback.call(scope, reader.readRecords(result), arg, true))
          .catch((e) => {
            callback.call(scope, null, arg, false)
            Tine.Tinebase.ExceptionHandler.handleRequestException(e)
          })
      }
    })
    this.store = new Ext.data.Store({
      proxy: new ResponsesProxy({ api: { read: true } }),
      // the fields of the model FormResponse
      reader: new Ext.data.JsonReader({ root: 'results', totalProperty: 'totalcount', idProperty: 'id' },
        Tine.Tinebase.data.RecordMgr.get('Forms', 'FormResponse')),
      listeners: {
        // reload, another page: the changed answers of the shown response are kept as well
        beforeload: (store) => {
          this.keepChanges()
          store.removeAll()
          this.showResponse(null)
          return true
        }
      }
    })
    this.pagingToolbar = new Ext.PagingToolbar({ pageSize: this.pageSize, store: this.store, displayInfo: false })
    // the columns (renderers) of the model
    const column = (name, config) => ({
      ...Tine.widgets.grid.ColumnManager.get('Forms', 'FormResponse', name, 'mainScreen'),
      id: name,
      dataIndex: name,
      ...config
    })
    const received = column('creation_time')
    const createdBy = column('created_by')

    this.responsesGrid = new Ext.grid.GridPanel({
      region: 'west',
      width: 300,
      split: true,
      store: this.store,
      disableOneColumnLayout: true,
      enableHdMenu: false,
      autoExpandColumn: 'created_by',
      sm: new Ext.grid.RowSelectionModel({ singleSelect: true }),
      bbar: this.pagingToolbar,
      viewConfig: {
        emptyText: translate('No responses yet.'),
        deferEmptyText: false
      },
      columns: [{
        ...received,
        header: translate('Received'),
        width: 120,
        renderer: (value, metaData, record, ...args) => {
          const text = received.renderer ? received.renderer(value, metaData, record, ...args) : Ext.util.Format.htmlEncode(value)
          // changed answers not saved yet: the marker of changed cells (after the renderer, it sets the css)
          if (this.changes.has(record.id)) {
            metaData.css = (metaData.css || '') + ' x-grid3-dirty-cell'
          }
          return text
        }
      }, {
        ...createdBy,
        header: translate('From'),
        // responses of the public link: the anonymous system user
        renderer: (value, ...args) => getSender(value)
          ? createdBy.renderer(value, ...args)
          : Ext.util.Format.htmlEncode(translate('anonymous'))
      }]
    })
    // buffered: selecting another row fires selectionchange for the deselect and the select - render only once
    this.responsesGrid.getSelectionModel().on('selectionchange', this.onSelectionChange, this, { buffer: 10 })

    this.responsePanel = new Tine.Forms.ResponsePanel({
      region: 'center',
      isFormField: false,
      // users without grants in the Filemanager: the files of the answers with the grants of the form
      // (Forms_Controller_PublicApi::userApiGetResponseFile)
      getFileUrl: (response, fileAnswer) => response?.id
        ? Tine.Tinebase.common.getUrl().replace(/\/+$/, '') + '/Forms/user/response/' +
          encodeURIComponent(response.id) + '/file/' + encodeURIComponent(fileAnswer.value_node_id)
        : null
    })
    // no saving while a file is uploaded (the answer would be saved without it)
    this.responsePanel.on('uploadingchange', this.updateActions, this)
    this.responsePanel.on('answerchange', this.keepChanges, this)

    this.actionSave = new Ext.Action({
      text: translate('Save answers'),
      iconCls: 'action_saveAndClose',
      disabled: true,
      handler: this.onSave,
      scope: this
    })
    this.actionDelete = new Ext.Action({
      text: translate('Delete response'),
      iconCls: 'action_delete',
      disabled: true,
      handler: this.onDelete,
      scope: this
    })
    this.actionReload = new Ext.Action({
      text: translate('Reload'),
      iconCls: 'x-tbar-loading',
      handler: () => this.loadResponses(),
      scope: this
    })
    this.tbar = [this.actionSave, this.actionDelete, '->', this.actionReload]
    this.items = [this.responsesGrid, this.responsePanel]

    Tine.Forms.ResponsesPanel.superclass.initComponent.call(this)
  },

  /**
   * the form of the responses - they are loaded when they are shown (loadIfNeeded())
   *
   * @param {String|null} formId the saved form (no responses for a new one)
   */
  setFormId (formId) {
    if (formId !== this.formId) {
      this.formId = formId
      this.loadedFormId = null
      this.changes.clear()
      this.store.removeAll()
      this.showResponse(null)
    }
  },

  loadIfNeeded () {
    if (this.formId && this.loadedFormId !== this.formId) {
      this.loadResponses()
    }
  },

  /**
   * the first page of the responses of the form (again)
   */
  loadResponses () {
    this.loadedFormId = this.formId
    if (this.formId) {
      // beforeload clears the list and the answers
      this.store.load({ params: { start: 0, limit: this.pageSize } })
    } else {
      this.store.removeAll()
      this.showResponse(null)
    }
  },

  onSelectionChange () {
    const record = this.getSelected() || null
    if (record !== this.shownRecord) {
      this.keepChanges()
      this.showResponse(record)
    }
  },

  /**
   * shows the answers of a response - with its changed answers if they were kept
   *
   * @param {Ext.data.Record|null} record
   */
  showResponse (record) {
    this.shownRecord = record || null
    this.responsePanel.setForm(record ? this.getForm() : null, record ? { ...record.data } : {})
    const kept = record ? this.changes.get(record.id) : null
    if (kept) {
      this.responsePanel.setAnswers(kept.answers)
    }
    this.updateActions()
  },

  /**
   * keeps the changed answers of the shown response (or forgets them if they are the stored ones again)
   */
  keepChanges () {
    const record = this.shownRecord
    if (!record) {
      return
    }
    const wasChanged = this.changes.has(record.id)
    if (this.responsePanel.isDirty()) {
      this.changes.set(record.id, {
        record,
        answers: this.responsePanel.answers,
        value: this.responsePanel.getValue()
      })
    } else {
      this.changes.delete(record.id)
    }
    if (wasChanged !== this.changes.has(record.id)) {
      this.refreshRow(record.id)
      this.updateActions()
    }
  },

  refreshRow (responseId) {
    const row = this.store.indexOfId(responseId)
    if (row >= 0 && this.responsesGrid.rendered) {
      this.responsesGrid.getView().refreshRow(row)
    }
  },

  /**
   * the stored form changed (e.g. saved with "Apply"): the shown response is shown with it, its changed answers stay
   */
  refreshForm () {
    if (this.shownRecord) {
      this.responsePanel.setForm(this.getForm(), null)
    }
  },

  /**
   * answers of responses were changed and not saved yet
   */
  isDirty () {
    this.keepChanges()
    return this.changes.size > 0
  },

  /**
   * discards the changed answers of all responses
   */
  discardChanges () {
    this.changes.clear()
    if (this.shownRecord) {
      this.responsePanel.reset()
    }
    if (this.responsesGrid.rendered) {
      this.responsesGrid.getView().refresh()
    }
    this.updateActions()
  },

  getSelected () {
    return this.responsesGrid.getSelectionModel().getSelected()
  },

  /**
   * the grant of the user on the form (the admin grant includes all)
   */
  hasGrant (grant) {
    const grants = this.getGrants?.() || {}
    return !!(grants[grant] || grants.adminGrant)
  },

  updateActions () {
    const canEdit = this.hasGrant('editGrant')
    this.actionSave.setDisabled(!canEdit || !this.changes.size || this.responsePanel.isUploading())
    this.actionDelete.setDisabled(!this.getSelected() || !this.hasGrant('deleteGrant'))
    this.responsePanel.setReadOnly(!canEdit)
  },

  /**
   * the warning that changed answers were sent by someone else (other users, anonymous with the public link) - null if
   * only the own answers were changed
   */
  getOthersWarning () {
    const currentAccountId = Tine.Tinebase.registry.get('currentAccount').accountId
    const names = []
    let anonymous = 0
    for (const { record } of this.changes.values()) {
      const sender = getSender(record.get('created_by'))
      if (!sender) {
        anonymous++
      } else if (sender.accountId !== currentAccountId) {
        names.push(sender.accountDisplayName || sender.accountFullName || sender.accountLoginName)
      }
    }
    if (anonymous) {
      names.push(translate('anonymous') + (anonymous > 1 ? ' (' + anonymous + ')' : ''))
    }
    return names.length
      ? String.format(translate('You changed the answers of: {0}.'), Ext.util.Format.htmlEncode(_.uniq(names).join(', ')))
      : null
  },

  /**
   * asks before the changed answers are saved: the answers of someone else only after a warning
   *
   * @param {Boolean} closing the dialog is closed: "No" discards the changes, "Cancel" keeps the dialog open
   * @return {Promise<String>} 'yes': save them - 'no', 'cancel'
   */
  confirmSave (closing) {
    const warning = this.getOthersWarning()
    if (!warning) {
      return Promise.resolve('yes')
    }
    return new Promise((resolve) => {
      Ext.MessageBox.show({
        title: translate('Answers of someone else'),
        msg: warning + ' ' + translate('Do you want to save the changed answers?'),
        buttons: closing ? Ext.MessageBox.YESNOCANCEL : Ext.MessageBox.YESNO,
        icon: Ext.MessageBox.WARNING,
        // closed with the close button of the box: 'cancel'
        fn: (btn) => resolve(btn === 'yes' || btn === 'no' ? btn : 'cancel')
      })
    })
  },

  async onSave () {
    if (!this.isDirty() || this.responsePanel.isUploading()) {
      return
    }
    if (await this.confirmSave(false) === 'yes') {
      await this.saveChanges()
    }
  },

  /**
   * saves the changed answers of all responses (without asking), one response after the other - one save at a time: a
   * second call while it runs gets the running one (it would save the same answers again)
   *
   * @return {Promise<Boolean>} all saved - else saving stopped at the response that was not saved (onSaveFailed())
   */
  saveChanges () {
    if (!this.savePromise) {
      this.savePromise = this.doSaveChanges().finally(() => {
        this.savePromise = null
      })
    }
    return this.savePromise
  },

  async doSaveChanges () {
    if (!this.isDirty()) {
      return true
    }
    if (this.responsePanel.isUploading()) {
      return false
    }
    const mask = new Ext.LoadMask(this.getEl(), { msg: translate('Saving ...') })
    mask.show()
    let savedAny = false
    try {
      for (const [responseId, change] of [...this.changes]) {
        let saved
        try {
          saved = await Tine.Forms.saveFormResponse(change.value)
        } catch (e) {
          this.onSaveFailed(responseId, change, e)
          return false
        }
        this.changes.delete(responseId)
        savedAny = true
        const record = this.store.getById(responseId)
        if (record) {
          record.data = { ...record.data, ...saved }
          record.commit()
          if (record === this.shownRecord) {
            this.responsePanel.setForm(this.getForm(), { ...record.data })
          }
          this.refreshRow(responseId)
        }
      }
      return true
    } finally {
      mask.hide()
      this.updateActions()
      if (savedAny) {
        this.onPlacesChanged?.()
      }
    }
  },

  /**
   * a response that was not saved:
   * - deleted (404) or saved by someone else (409) in the meantime: its changes are discarded - saving them would fail
   *   every time (the stored seq is older) - with a message whose answers they were
   * - on the shown page of the list: shown with the errors of the server per question
   * - on another page: the message says whose answers they are (they stay changed, marked on their page) and what is
   *   wrong
   *
   * @param {String} responseId
   * @param {Object} change of this.changes
   * @param {Object} e the exception of the server (data: code, message, errors - item id => message)
   */
  onSaveFailed (responseId, change, e) {
    const record = this.store.getById(responseId)
    const name = Ext.util.Format.htmlEncode(this.getResponseName(change.record))
    const code = e?.data?.code
    if (code === 404 || code === 409) {
      this.changes.delete(responseId)
      if (this.shownRecord?.id === responseId) {
        this.showResponse(null)
      }
      if (record && code === 404) {
        this.store.remove(record)
      } else if (record) {
        // the answers saved by someone else (the changes of the other responses stay)
        this.store.reload()
      }
      Ext.MessageBox.show({
        title: code === 404 ? translate('Response deleted') : translate('Answers changed in the meantime'),
        msg: String.format(code === 404
          ? translate('The response of {0} has been deleted in the meantime. Your changes to its answers have been discarded.')
          : translate('Someone else has saved the answers of {0} in the meantime. Your changes to them have been discarded - please make them again.'),
        name),
        buttons: Ext.MessageBox.OK,
        icon: Ext.MessageBox.WARNING
      })
      return
    }
    if (!record) {
      const errors = _.map(e?.data?.errors || {}, (message, itemId) => {
        const item = _.find(this.getForm()?.items || [], { id: itemId })
        const question = item ? getText(item.label, change.value?.language) : ''
        return Ext.util.Format.htmlEncode((question ? question + ': ' : '') + message)
      })
      Ext.MessageBox.show({
        title: translate('Answers not saved'),
        msg: String.format(translate(
          'The answers of {0} could not be saved. The response is on another page of the list, marked as changed.'
        ), name) + (errors.length ? '<br><br>' + errors.join('<br>') : ''),
        buttons: Ext.MessageBox.OK,
        icon: Ext.MessageBox.WARNING,
        // other errors (no answers of questions): the message of the server after this one
        fn: errors.length ? undefined : () => Tine.Tinebase.ExceptionHandler.handleRequestException(e)
      })
      return
    }
    this.showFailedResponse(record, e)
    Tine.Tinebase.ExceptionHandler.handleRequestException(e)
  },

  /**
   * who sent the response and when, e.g. "Paul Smith (received 14.12.2026 10:15)"
   */
  getResponseName (record) {
    const sender = getSender(record?.get('created_by'))
    const name = sender
      ? sender.accountDisplayName || sender.accountFullName || sender.accountLoginName || ''
      : translate('anonymous')
    const received = record?.get('creation_time')
    return received
      ? String.format(translate('{0} (received {1})'), name, Tine.Tinebase.common.dateTimeRenderer(received))
      : name
  },

  /**
   * a response of the shown page that was not saved: shown with the errors of the server per question
   */
  showFailedResponse (record, e) {
    // the tab "Answers" of the dialog
    const tabPanel = this.findParentByType('tabpanel')
    let tab = this
    while (tab.ownerCt && tab.ownerCt !== tabPanel) {
      tab = tab.ownerCt
    }
    tabPanel?.setActiveTab(tab)
    this.responsesGrid.getSelectionModel().selectRecords([record])
    // now, not buffered: the errors are shown with the answers of this response
    this.onSelectionChange()
    if (e?.data?.errors) {
      this.responsePanel.markErrors(e.data.errors)
    }
  },

  onDelete () {
    const record = this.getSelected()
    if (!record) {
      return
    }
    Ext.MessageBox.confirm(translate('Delete response'), translate('Do you really want to delete this response?'), async (btn) => {
      if (btn !== 'yes') {
        return
      }
      try {
        await Tine.Forms.deleteFormResponses([record.id])
        this.changes.delete(record.id)
        this.store.remove(record)
        this.showResponse(null)
        // the places of its choices are free again
        this.onPlacesChanged?.()
      } catch (e) {
        Tine.Tinebase.ExceptionHandler.handleRequestException(e)
      }
    })
  }
})
