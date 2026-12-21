<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     SSO
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2023-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * SSO Admin JsonApi tests
 *
 * @package     SSO
 * @method Tinebase_Frontend_Json_Generic _getUit()
 */
class SSO_JsonTest extends TestCase
{
    public function __construct($name = null, array $data = [], $dataName = '')
    {
        parent::__construct($name, $data, $dataName);
        $this->_uit = new Tinebase_Frontend_Json_Generic(SSO_Config::APP_NAME);
    }

    public function testExternalIdp()
    {
        $this->_skipIfLDAPBackend('Tinebase_Exception_Record_NotDefined: Group not found (name = Users)');

        $savedExtIdp = $this->_getUit()->saveExternalIdp($data = [
            SSO_Model_ExternalIdp::FLD_NAME => 'unittest',
            SSO_Model_ExternalIdp::FLD_CONFIG_CLASS => SSO_Model_ExIdp_OIdConfig::class,
            SSO_Model_ExternalIdp::FLD_CONFIG => [
                SSO_Model_ExIdp_OIdConfig::FLD_PROVIDER_URL => 'provider_url',
                SSO_Model_ExIdp_OIdConfig::FLD_ISSUER => 'issuer',
                SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_ID => 'client_id',
                SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_SECRET => 'secret',
            ],
            SSO_Model_ExternalIdp::FLD_DOMAINS => [
                [SSO_Model_ExIdpDomain::FLD_DOMAIN => 'unittest1'],
                [SSO_Model_ExIdpDomain::FLD_DOMAIN => 'unittest2'],
            ],
            SSO_Model_ExternalIdp::FLD_PRIMARY_GROUP_NEW_ACCOUNT => ($userGroup = Tinebase_Group::getInstance()->getGroupByName(Tinebase_Group::DEFAULT_USER_GROUP))->toArray(),
            SSO_Model_ExternalIdp::FLD_DENY_GROUPS => [($anonymousGroup = Tinebase_Group::getInstance()->getGroupByName(Tinebase_Group::DEFAULT_ANONYMOUS_GROUP))->toArray()],
            SSO_Model_ExternalIdp::FLD_DENY_ROLES => [($repRole = Tinebase_Role::getInstance()->getRoleByName('replication role'))->toArray()],
        ]);

        $this->assertNull($savedExtIdp[SSO_Model_ExternalIdp::FLD_CONFIG][SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_SECRET]);
        $this->assertNotNull($savedExtIdp[SSO_Model_ExternalIdp::FLD_CONFIG][SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_SECRET_CCID]);
        $this->assertCount(2, $savedExtIdp[SSO_Model_ExternalIdp::FLD_DOMAINS]);
        $this->assertSame($userGroup->getId(), $savedExtIdp[SSO_Model_ExternalIdp::FLD_PRIMARY_GROUP_NEW_ACCOUNT]['id']);
        $this->assertSame($anonymousGroup->getId(), $savedExtIdp[SSO_Model_ExternalIdp::FLD_DENY_GROUPS][0]['id']);
        $this->assertSame($repRole->getId(), $savedExtIdp[SSO_Model_ExternalIdp::FLD_DENY_ROLES][0]['id']);

        /** @var SSO_Model_ExternalIdp $extIdp */
        $extIdp = SSO_Controller_ExternalIdp::getInstance()->get($savedExtIdp['id']);
        $this->assertSame($data[SSO_Model_ExternalIdp::FLD_CONFIG][SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_SECRET],
            $extIdp->{SSO_Model_ExternalIdp::FLD_CONFIG}->getClientSecret());

        $this->assertSame($extIdp->getId(), SSO_Controller_ExternalIdp::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(SSO_Model_ExternalIdp::class, [
                [TMFA::FIELD => SSO_Model_ExternalIdp::FLD_DOMAINS, TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                    [TMFA::FIELD => SSO_Model_ExIdpDomain::FLD_DOMAIN, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => 'unittest1'],
                ]],
            ]))->getFirstRecord()->getId());
    }

    /**
     * the token and device code records are internal records of the SSO server: every access needs the right
     * manage_sso, also via the generic apis of Tinebase
     */
    public function testInternalRecordsNeedManageSsoRight(): void
    {
        $smdMethods = array_keys(Tinebase_Server_Json::getServiceMap()->toArray()['methods']);
        $this->assertContains('SSO.searchRelyingPartys', $smdMethods);
        $this->assertNotContains('SSO.searchTokens', $smdMethods);

        $rp = SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET => 'unittest',
                SSO_Model_OAuthOIdRPConfig::FLD_OAUTH2_GRANTS => new Tinebase_Record_RecordSet(
                    SSO_Model_OAuthGrant::class,
                    [[SSO_Model_OAuthGrant::FLD_GRANT => SSO_Config::OAUTH2_GRANTS_DEVICE_CODE]]
                ),
            ]),
        ]));
        /** @var SSO_Model_Token $token */
        $token = SSO_Controller_Token::getInstance()->createWithoutRightCheck(new SSO_Model_Token([
            SSO_Model_Token::FLD_TOKEN => Tinebase_Record_Abstract::generateUID(),
            SSO_Model_Token::FLD_TYPE => SSO_Model_Token::TYPE_AUTH,
            SSO_Model_Token::FLD_TTL => Tinebase_DateTime::now()->addMinute(10),
        ]));
        /** @var SSO_Model_OAuthDeviceCode $deviceCode */
        $deviceCode = SSO_Controller_OAuthDeviceCode::getInstance()->createWithoutRightCheck(
            new SSO_Model_OAuthDeviceCode([
                SSO_Model_OAuthDeviceCode::FLD_RELYING_PARTY_ID => $rp->getId(),
                SSO_Model_OAuthDeviceCode::FLD_VALID_UNTIL => Tinebase_DateTime::now()->addMinute(16),
                SSO_Model_OAuthDeviceCode::FLD_USER_CODE => 'UNITT-ESTCD',
            ])
        );

        $sclever = $this->_getPersona('sclever');
        $this->assertTrue($sclever->hasRight(SSO_Config::APP_NAME, Tinebase_Acl_Rights::RUN));
        $this->assertFalse($sclever->hasRight(Admin_Config::APP_NAME, Admin_Acl_Rights::MANAGE_SSO));
        $this->_setUser($sclever);

        $tinebaseJson = new Tinebase_Frontend_Json();
        foreach ([
            'search tokens' => fn() => $this->_getUit()->searchTokens([], []),
            'get token' => fn() => $this->_getUit()->getToken($token->getId()),
            'save token' => fn() => $this->_getUit()->saveToken([
                SSO_Model_Token::FLD_TOKEN => Tinebase_Record_Abstract::generateUID(),
                SSO_Model_Token::FLD_TYPE => SSO_Model_Token::TYPE_AUTH,
            ]),
            'autocomplete tokens' => fn() => $tinebaseJson->autoComplete(SSO_Config::APP_NAME,
                SSO_Model_Token::MODEL_NAME_PART, SSO_Model_Token::FLD_TOKEN, ''),
            'autocomplete device codes' => fn() => $tinebaseJson->autoComplete(SSO_Config::APP_NAME,
                SSO_Model_OAuthDeviceCode::MODEL_NAME_PART, SSO_Model_OAuthDeviceCode::FLD_USER_CODE, ''),
            // what Tinebase.updateMultipleRecords calls - the json method itself closes the session
            'approve device code for another user' => fn() => SSO_Controller_OAuthDeviceCode::getInstance()
                ->updateMultiple(
                    Tinebase_Model_Filter_FilterGroup::getFilterForModel(SSO_Model_OAuthDeviceCode::class, [
                        [TMFA::FIELD => 'id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $deviceCode->getId()],
                    ]),
                    [SSO_Model_OAuthDeviceCode::FLD_APPROVED_BY => $this->_originalTestUser->getId()]
                ),
        ] as $case => $fn) {
            try {
                $fn();
                $this->fail($case . ' must need the right manage_sso');
            } catch (Tinebase_Exception_AccessDenied) {
            }
        }

        $this->assertNull(SSO_Controller_OAuthDeviceCode::getInstance()->getWithoutRightCheck($deviceCode->getId())
            ->{SSO_Model_OAuthDeviceCode::FLD_APPROVED_BY});
        $this->assertSame($token->getId(),
            SSO_Controller_Token::getInstance()->getWithoutRightCheck($token->getId())->getId());
    }
}