/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { translate } from './common'
import { openFormPage } from './FormEditDialog'

/**
 * the forms of the app (default grid of the model) with the actions "Fill in" (the page to fill in the selected form
 * in a new tab) and "Copy form"
 */
Tine.Forms.FormGridPanel = Ext.extend(Tine.widgets.grid.GridPanel, {
  // "Copy form": the edit dialog gets copies of the questions from the server (Tine.Forms.FormEditDialog)
  copyEditAction: true,

  /**
   * the action "Fill in" - created on first use: the action toolbar of the grid is built before initActions()
   */
  getFillInAction () {
    if (!this.action_fillIn) {
      this.action_fillIn = new Ext.Action({
        text: translate('Fill in'),
        tooltip: translate('Opens the page to fill in the form in a new tab'),
        iconCls: 'action_edit',
        disabled: true,
        scope: this,
        handler: () => {
          const record = this.grid.getSelectionModel().getSelected()
          if (record) {
            openFormPage(record.id)
          }
        },
        actionUpdater: (action, grants, records) => {
          action.setDisabled(!records || records.length !== 1)
        }
      })
      this.actionUpdater.addActions([this.action_fillIn])
    }
    return this.action_fillIn
  },

  getActionToolbarItems () {
    return [Ext.apply(new Ext.Button(this.getFillInAction()), {
      scale: 'medium',
      rowspan: 2,
      iconAlign: 'top'
    })]
  },

  getContextMenuItems () {
    return [...Tine.Forms.FormGridPanel.superclass.getContextMenuItems.call(this), '-', this.getFillInAction()]
  }
})
