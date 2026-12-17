/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

Ext.ns('Tine.Forms')

/**
 * Forms: questionnaires in folders (grid + Tine.Forms.FormEditDialog), filled in on the page /Forms/view/form/{id}.
 * Owners (e.g. EventManager) use the editor (Tine.Forms.FormEditPanel) and the answers panel (Tine.Forms.ResponsePanel)
 * in their own dialogs - their forms don't show up here.
 */
Tine.Forms.Application = Ext.extend(Tine.Tinebase.Application, {
  routes: {
    // the link of the notification emails on responses (Forms_Controller_ResponseNotification::getAnswersUrl())
    'showAnswers/(.*)': 'showAnswers'
  },

  getTitle () {
    return this.i18n._('Forms')
  },

  /**
   * opens the edit dialog of a form on the tab "Answers", e.g. /#/Forms/showAnswers/<id of the form>
   *
   * Like the generic route /Forms/Form/<id> (Tine.Tinebase.Application.initRoutes()), which can't pass a config to
   * the dialog.
   *
   * @param {String} id
   */
  async showAnswers (id) {
    Tine.Tinebase.MainScreenPanel.show(this)
    try {
      const recordClass = Tine.Forms.Model.Form
      const record = Tine.Tinebase.data.Record.setFromJson(await Tine.Forms.getForm(id), recordClass)
      const cp = this.getMainScreen().getCenterPanel()
      cp.onEditInNewWindow({ actionType: 'edit' }, record, [], { showAnswers: true })
    } catch (e) {
      Ext.Msg.alert(this.i18n._('Form not found'),
        this.i18n._('The form was deleted in the meantime or you no longer have access rights to it.'))
    }
    // the link opens the dialog again when it is used again
    window.location.hash = '#/Forms'
  }
})
