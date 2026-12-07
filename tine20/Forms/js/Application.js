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
  getTitle () {
    return this.i18n._('Forms')
  }
})
