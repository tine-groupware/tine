<?php declare(strict_types=1);
/**
 * RelyingParty controller for SSO application
 *
 * @package     SSO
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2021-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * RelyingParty controller class for SSO application
 *
 * @package     SSO
 * @subpackage  Controller
 *
 * @extends Tinebase_Controller_Record_Abstract<SSO_Model_RelyingParty>
 */
class SSO_Controller_RelyingParty extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<SSO_Controller_RelyingParty> */
    use Tinebase_Controller_SingletonTrait;
    use SSO_Controller_ManageSsoRightTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = SSO_Config::APP_NAME;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql_Abstract::MODEL_NAME => SSO_Model_RelyingParty::class,
            Tinebase_Backend_Sql_Abstract::TABLE_NAME => SSO_Model_RelyingParty::TABLE_NAME,
            Tinebase_Backend_Sql_Abstract::MODLOG_ACTIVE => true,
        ]);
        $this->_modelName = SSO_Model_RelyingParty::class;
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
    }

    /**
     * reveal the secret of a relying party - needs the right manage_sso, every reveal is noted in the history of
     * the relying party
     */
    public function revealSecret(string $id): ?string
    {
        $rp = $this->get($id);
        $config = $rp->{SSO_Model_RelyingParty::FLD_CONFIG};
        if (! $config instanceof SSO_Model_OAuthOIdRPConfig) {
            throw new Tinebase_Exception_InvalidArgument('relying party has no secret');
        }

        Tinebase_Notes::getInstance()->addSystemNote(
            $rp,
            Tinebase_Core::getUser(),
            Tinebase_Model_Note::SYSTEM_NOTE_REVEAL_PASSWORD
        );

        return $config->getSecret();
    }

    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        $this->_inspectSecret($_record, null);
        if ($_record->{SSO_Model_RelyingParty::FLD_CONFIG} instanceof SSO_RPConfigInterface) {
            $_record->{SSO_Model_RelyingParty::FLD_CONFIG}->beforeCreateUpdateHook();
        }
        parent::_inspectBeforeCreate($_record);
    }

    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        $_record->runConvertToRecord();
        $this->_inspectSecret($_record, $_oldRecord);
        if ($_record->{SSO_Model_RelyingParty::FLD_CONFIG} instanceof SSO_RPConfigInterface) {
            $_record->{SSO_Model_RelyingParty::FLD_CONFIG}->beforeCreateUpdateHook();
        }
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
    }

    /**
     * the secret of an OAuth2 relying party is stored in the shared credential cache when the record is persisted
     * (Tinebase_Model_Converter_Password). The reference to it comes from the stored record only, never from the
     * client. An update without a secret keeps the secret. A public relying party (is_confidential false) needs no
     * secret - it authenticates with its client_id only.
     */
    protected function _inspectSecret(SSO_Model_RelyingParty $record, ?SSO_Model_RelyingParty $oldRecord): void
    {
        $config = $record->{SSO_Model_RelyingParty::FLD_CONFIG};
        if (! $config instanceof SSO_Model_OAuthOIdRPConfig) {
            return;
        }

        $oldConfig = $oldRecord?->{SSO_Model_RelyingParty::FLD_CONFIG};
        $config->{SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID} = $oldConfig instanceof SSO_Model_OAuthOIdRPConfig ?
            $oldConfig->{SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID} : null;

        if (
            $config->{SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL}
            && ! $config->{SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID}
            && '' === (string) $config->{SSO_Model_OAuthOIdRPConfig::FLD_SECRET}
        ) {
            throw new Tinebase_Exception_Record_Validation('The secret of the relying party is required');
        }
    }
}
