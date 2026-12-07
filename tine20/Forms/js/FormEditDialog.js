/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { t } from './common'
import './FormEditPanel'
import './ResponsesPanel'

/**
 * edit dialog of a form of the app Forms: tab "Form" (name, description, public link, open from / until), tab
 * "Questions" (Tine.Forms.FormEditPanel) and tab "Answers" (Tine.Forms.ResponsesPanel)
 */
Tine.Forms.FormEditDialog = Ext.extend(Tine.widgets.dialog.EditDialog, {
  appName: 'Forms',
  modelName: 'Form',
  windowWidth: 1100,
  windowHeight: 750,

  initComponent () {
    this.app = Tine.Tinebase.appMgr.get('Forms')
    // the form as stored on the server (onAfterRecordLoad())
    this.storedForm = null
    Tine.Forms.FormEditDialog.superclass.initComponent.call(this)
  },

  /**
   * changed answers of a response (tab "Answers") are saved there, not with the form: closing the dialog asks before
   * they are lost
   */
  onBeforeClose () {
    if (this.checkUnsavedChanges && this.window.confirmLeavSite && this.responsesPanel.isDirty()) {
      // ext windows only ask to leave if vetoed due to unsaved changes
      this.window.hasUnsavedChanges = true
      return false
    }
    return Tine.Forms.FormEditDialog.superclass.onBeforeClose.apply(this, arguments)
  },

  onSaveAndClose () {
    const saveAndClose = () => Tine.Forms.FormEditDialog.superclass.onSaveAndClose.call(this)
    if (this.responsesPanel.confirmDiscard(saveAndClose)) {
      saveAndClose()
    }
  },

  /**
   * the link of the page to fill in the form
   */
  getFormUrl () {
    return this.record?.id && !this.record.phantom
      ? Tine.Tinebase.common.getUrl().replace(/\/+$/, '') + '/Forms/view/form/' + this.record.id
      : null
  },

  onAfterRecordLoad () {
    Tine.Forms.FormEditDialog.superclass.onAfterRecordLoad.apply(this, arguments)
    this.formEditPanel.setValue(this.record.data)
    // a copy: the editor and the record change, this one stays as loaded
    this.storedForm = _.cloneDeep(this.record.data)
    this.updateLink()
    // the responses are loaded when the tab "Answers" is opened
    this.responsesPanel.setFormId(this.record.phantom ? null : this.record.id)
    // e.g. saved with "Apply": the selected response with the stored questions, its changed answers stay
    this.responsesPanel.refreshForm()
    if (this.responsesPanel.isVisible()) {
      this.responsesPanel.loadIfNeeded()
    }
  },

  onRecordUpdate () {
    Tine.Forms.FormEditDialog.superclass.onRecordUpdate.apply(this, arguments)
    this.record.set('items', this.formEditPanel.getValue().items)
  },

  updateLink () {
    const url = this.getFormUrl()
    const encode = Ext.util.Format.htmlEncode
    this.linkBox.setValue(url
      ? '<a href="' + encode(url) + '" target="_blank" rel="noopener">' + encode(url) + '</a>'
      : encode(t('The link is available after the form is saved.')))
  },

  getFormItems () {
    const fieldManager = _.bind(
      Tine.widgets.form.FieldManager.get,
      Tine.widgets.form.FieldManager,
      this.appName,
      this.modelName,
      _,
      Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG
    )

    this.linkBox = new Ext.form.DisplayField({ fieldLabel: t('Link to fill in the form'), htmlEncode: false })
    this.formEditPanel = new Tine.Forms.FormEditPanel({ isFormField: false })
    this.responsesPanel = new Tine.Forms.ResponsesPanel({
      // the answers belong to the stored questions - the server checks them against these, not against unsaved
      // changes of the editor (a deleted / hidden question would delete its answer)
      getForm: () => this.storedForm
    })

    return {
      xtype: 'tabpanel',
      border: false,
      plain: true,
      activeTab: 0,
      plugins: [{
        ptype: 'ux.tabpanelkeyplugin'
      }, {
        ptype: 'ux.itemregistry',
        key: [this.app.appName, this.recordClass.getMeta('modelName'), 'EditDialog-TabPanel'].join('-')
      }],
      items: [{
        title: t('Form'),
        border: false,
        frame: true,
        layout: 'form',
        autoScroll: true,
        labelAlign: 'top',
        defaults: { anchor: '100%' },
        items: [
          fieldManager('name', { allowBlank: false }),
          fieldManager('description', { height: 120 }),
          {
            xtype: 'fieldset',
            title: t('Filling in'),
            autoHeight: true,
            defaults: { anchor: '100%' },
            items: [
              fieldManager('is_public', {
                boxLabel: t('Anyone with the link may fill in the form (without login)'),
                hideLabel: true
              }),
              {
                xtype: 'box',
                cls: 'forms-hint',
                html: Ext.util.Format.htmlEncode(t('Without the public link only users who may read the form ' +
                  'fill it in (logged in, one response per user).'))
              },
              this.linkBox,
              fieldManager('valid_from', { anchor: '' }),
              fieldManager('valid_until', { anchor: '' })
            ]
          },
          fieldManager('is_template', {
            boxLabel: t('Template (can be copied, not filled in)'),
            hideLabel: true
          })
        ]
      }, {
        title: t('Questions'),
        border: false,
        frame: true,
        layout: 'fit',
        items: [this.formEditPanel]
      }, {
        title: t('Answers'),
        border: false,
        frame: true,
        layout: 'fit',
        items: [this.responsesPanel],
        listeners: {
          // the answers are shown with the stored questions (not the unsaved changes of the editor)
          activate: () => this.responsesPanel.loadIfNeeded()
        }
      }, new Tine.widgets.activities.ActivitiesTabPanel({
        app: this.appName,
        record_id: this.record.id,
        record_model: this.appName + '_Model_' + this.recordClass.getMeta('modelName')
      })]
    }
  }
})
