/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { translate } from './common'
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
 * (also the answers of others, after a warning), with delete grant delete them (checked by the server as well)
 */
Tine.Forms.ResponsesPanel = Ext.extend(Ext.Panel, {
  layout: 'border',
  border: false,

  /**
   * @cfg {Function} getForm () => data of the stored form (with the questions) - the answers are checked against it
   */
  getForm: null,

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
        // reload, another page: changed answers of the selected response are discarded only after asking
        beforeload: (store, options) => {
          if (!this.confirmDiscard(() => store.load(options))) {
            return false
          }
          store.removeAll()
          this.responsePanel.setForm(null, {})
          this.updateActions()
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
      columns: [column('creation_time', { header: translate('Received'), width: 120 }), {
        ...createdBy,
        header: translate('From'),
        // responses of the public link: the anonymous system user
        renderer: (value, ...args) => getSender(value)
          ? createdBy.renderer(value, ...args)
          : Ext.util.Format.htmlEncode(translate('anonymous'))
      }]
    })
    const selectionModel = this.responsesGrid.getSelectionModel()
    // another response: changed answers of the selected one are discarded only after asking
    selectionModel.on('beforerowselect', (sm, rowIndex) => this.confirmDiscard(() => sm.selectRow(rowIndex)))
    // buffered: selecting another row fires selectionchange for the deselect and the select - render only once
    selectionModel.on('selectionchange', this.onSelectionChange, this, { buffer: 10 })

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
      this.store.removeAll()
      this.responsePanel.setForm(null, {})
      this.updateActions()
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
      this.responsePanel.setForm(null, {})
      this.updateActions()
    }
  },

  onSelectionChange () {
    const record = this.getSelected()
    this.responsePanel.setForm(record ? this.getForm() : null, record ? { ...record.data } : {})
    this.updateActions()
  },

  /**
   * the stored form changed (e.g. saved with "Apply"): the selected response is shown with it, its changed answers
   * stay
   */
  refreshForm () {
    if (this.getSelected()) {
      this.responsePanel.setForm(this.getForm(), null)
    }
  },

  /**
   * the answers of the selected response were changed and not saved yet
   */
  isDirty () {
    return !!this.getSelected() && this.responsePanel.isDirty()
  },

  /**
   * asks before changed answers of the selected response are discarded
   *
   * @param {Function} onDiscard called after the user agreed to discard them (they are reset before)
   * @return {Boolean} true: nothing changed, go on - false: asked, onDiscard is called if the user agrees
   */
  confirmDiscard (onDiscard) {
    if (!this.isDirty()) {
      return true
    }
    Ext.MessageBox.confirm(
      translate('Unsaved answers'),
      translate('The changed answers have not been saved yet. Do you want to discard them?'),
      (btn) => {
        if (btn === 'yes') {
          this.responsePanel.reset()
          onDiscard()
        }
      }
    )
    return false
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
    const selected = !!this.getSelected()
    const canEdit = this.hasGrant('editGrant')
    this.actionSave.setDisabled(!selected || !canEdit || this.responsePanel.isUploading())
    this.actionDelete.setDisabled(!selected || !this.hasGrant('deleteGrant'))
    this.responsePanel.setReadOnly(!canEdit)
  },

  /**
   * the warning that the selected response was sent by someone else (another user, anonymous with the public link) -
   * null for the own response
   */
  getOthersWarning () {
    const createdBy = this.getSelected()?.get('created_by')
    const sender = getSender(createdBy)
    if (!sender) {
      return translate('These answers were sent anonymously.')
    }
    if (sender.accountId === Tine.Tinebase.registry.get('currentAccount').accountId) {
      return null
    }
    return String.format(translate('These are the answers of {0}.'), Ext.util.Format.htmlEncode(
      sender.accountDisplayName || sender.accountFullName || sender.accountLoginName
    ))
  },

  /**
   * asks before the changed answers of the selected response are saved: the answers of someone else only after a
   * warning
   *
   * @param {Boolean} closing the dialog is closed: also the own answers are saved only after asking, "No" discards
   *  the changes, "Cancel" keeps the dialog open
   * @return {Promise<String>} 'yes': save them - 'no', 'cancel'
   */
  confirmSave (closing) {
    const warning = this.getOthersWarning()
    if (!warning && !closing) {
      return Promise.resolve('yes')
    }
    return new Promise((resolve) => {
      Ext.MessageBox.show({
        title: warning ? translate('Answers of someone else') : translate('Unsaved answers'),
        msg: (warning ? warning + ' ' : '') + translate('Do you want to save the changed answers?'),
        buttons: closing ? Ext.MessageBox.YESNOCANCEL : Ext.MessageBox.YESNO,
        icon: warning ? Ext.MessageBox.WARNING : Ext.MessageBox.QUESTION,
        // closed with the close button of the box: 'cancel'
        fn: (btn) => resolve(btn === 'yes' || btn === 'no' ? btn : 'cancel')
      })
    })
  },

  async onSave () {
    if (!this.getSelected() || this.responsePanel.isUploading()) {
      return
    }
    if (await this.confirmSave(false) === 'yes') {
      await this.saveAnswers()
    }
  },

  /**
   * saves the answers of the selected response (without asking)
   *
   * @return {Promise<Boolean>} saved
   */
  async saveAnswers () {
    const record = this.getSelected()
    if (!record || this.responsePanel.isUploading()) {
      return false
    }
    const mask = new Ext.LoadMask(this.getEl(), { msg: translate('Saving ...') })
    mask.show()
    try {
      const saved = await Tine.Forms.saveFormResponse(this.responsePanel.getValue())
      record.data = { ...record.data, ...saved }
      record.commit()
      this.responsePanel.setForm(this.getForm(), { ...record.data })
      return true
    } catch (e) {
      if (e?.data?.errors) {
        this.responsePanel.markErrors(e.data.errors)
      }
      Tine.Tinebase.ExceptionHandler.handleRequestException(e)
      return false
    } finally {
      mask.hide()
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
        this.store.remove(record)
        this.responsePanel.setForm(null, {})
        this.updateActions()
      } catch (e) {
        Tine.Tinebase.ExceptionHandler.handleRequestException(e)
      }
    })
  }
})
