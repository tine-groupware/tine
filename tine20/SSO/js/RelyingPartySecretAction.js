/*
 * Tine 2.0
 *
 * @package     SSO
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

// the server never sends the secret of an OAuth2 relying party - an admin (right manage_sso) reveals it on purpose,
// every reveal is noted in the history of the relying party
Tine.Tinebase.appMgr.isInitialised('SSO').then(() => {
    const app = Tine.Tinebase.appMgr.get('SSO');

    const revealSecretAction = new Ext.Action({
        text: app.i18n._('Reveal Secret'),
        iconCls: 'action_preview',
        handler: function () {
            // NOTE: the context menu is created after the selection of the first right click - the action updater
            //       knows its items from then on only, so the selection comes from the grid itself
            const selections = this.parentMenu?.ownerCt?.grid?.getSelectionModel().getSelections()
                || _.get(this, 'initialConfig.selections', []);
            const relyingParty = selections.length === 1 ? selections[0] : null;
            if (!relyingParty || relyingParty.get('config_class') !== 'SSO_Model_OAuthOIdRPConfig') return;

            Ext.Msg.confirm(app.i18n._('Reveal Secret?'),
                app.i18n._('You are about to reveal the secret. This action will be logged. Proceed?'),
                async (button) => {
                    if (button !== 'yes') return;
                    const result = await Tine.Admin.revealSSORelyingPartySecret(relyingParty.id);
                    Ext.Msg.prompt(app.i18n._('Secret'),
                        Ext.util.Format.htmlEncode(relyingParty.getTitle()), Ext.emptyFn, null, false,
                        result.secret || '');
                });
        },
        actionUpdater: function(action, grants, records) {
            const enabled = records.length === 1
                && records[0].get('config_class') === 'SSO_Model_OAuthOIdRPConfig'
                && Tine.Tinebase.common.hasRight('manage_sso', 'Admin');

            action.setDisabled(!enabled);
            action.baseAction?.setDisabled(!enabled);
        }
    });

    Ext.ux.ItemRegistry.registerItem('SSO-RelyingParty-GridPanel-ContextMenu', revealSecretAction, 40);
});
