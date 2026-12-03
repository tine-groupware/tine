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
 * Forms has no main screen: the forms are edited / filled in through their owner (e.g. the event dialog of
 * EventManager) with Tine.Forms.FormEditPanel and Tine.Forms.ResponsePanel
 */
Tine.Forms.Application = Ext.extend(Tine.Tinebase.Application, {
  hasMainScreen: false,

  getTitle () {
    return this.i18n._('Forms')
  }
})
