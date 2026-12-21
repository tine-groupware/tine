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

    /**
     * the relying parties - with their secrets - need the right manage_sso, also for reading
     */
    public function testRelyingPartiesNeedManageSsoRight(): void
    {
        $rp = $this->_createRelyingParty('unittest', 'unittest' . Tinebase_Record_Abstract::generateUID());

        $sclever = $this->_getPersona('sclever');
        $this->assertTrue($sclever->hasRight(SSO_Config::APP_NAME, Tinebase_Acl_Rights::RUN));
        $this->assertFalse($sclever->hasRight(Admin_Config::APP_NAME, Admin_Acl_Rights::MANAGE_SSO));
        $this->_setUser($sclever);

        $tinebaseJson = new Tinebase_Frontend_Json();
        foreach ([
            'search relying parties' => fn() => $this->_getUit()->searchRelyingPartys([], []),
            'get relying party' => fn() => $this->_getUit()->getRelyingParty($rp->getId()),
            'autocomplete relying parties' => fn() => $tinebaseJson->autoComplete(SSO_Config::APP_NAME,
                SSO_Model_RelyingParty::MODEL_NAME_PART, SSO_Model_RelyingParty::FLD_NAME, ''),
            'reveal secret' => fn() => SSO_Controller_RelyingParty::getInstance()->revealSecret($rp->getId()),
        ] as $case => $fn) {
            try {
                $fn();
                $this->fail($case . ' must need the right manage_sso');
            } catch (Tinebase_Exception_AccessDenied) {
            }
        }
    }

    /**
     * the secret of a relying party is stored encrypted in the shared credential cache: the json api never returns
     * it, neither the record nor its modlog and notes keep it, an update without a secret keeps it, the reference to
     * the credential cache never comes from the client, a reveal is noted in the history
     */
    public function testRelyingPartySecret(): void
    {
        $secret = 'unittest' . Tinebase_Record_Abstract::generateUID();
        $saved = $this->_getUit()->saveRelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => [
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $secret,
            ],
        ]);
        $this->_assertNotContainsSecret($secret, [
            'save' => $saved,
            'get' => $this->_getUit()->getRelyingParty($saved['id']),
            'search' => $this->_getUit()->searchRelyingPartys([
                [TMFA::FIELD => 'id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $saved['id']],
            ], []),
        ]);
        $ccId = $saved[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID] ?? null;
        $this->assertNotEmpty($ccId);
        $this->assertTrue($this->_getRelyingParty($saved['id'])->validateSecret($secret));
        $this->assertFalse($this->_getRelyingParty($saved['id'])->validateSecret('wrong' . $secret));
        $this->assertFalse($this->_getRelyingParty($saved['id'])->validateSecret(''));

        // without a secret: the secret stays - also with the reference to another credential of the client
        $otherCcId = $this->_createSharedCredential('other' . $secret);
        $saved[SSO_Model_RelyingParty::FLD_DESCRIPTION] = 'unittest update';
        $saved[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET] = '';
        $saved[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID] = $otherCcId;
        $updated = $this->_getUit()->saveRelyingParty($saved);
        $this->assertSame('unittest update', $updated[SSO_Model_RelyingParty::FLD_DESCRIPTION]);
        $this->assertSame($ccId,
            $updated[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID]);
        $this->assertTrue($this->_getRelyingParty($saved['id'])->validateSecret($secret));
        $this->assertFalse($this->_getRelyingParty($saved['id'])->validateSecret('other' . $secret));

        // a new secret replaces the old one
        $newSecret = 'unittest' . Tinebase_Record_Abstract::generateUID();
        $updated[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET] = $newSecret;
        $updated = $this->_getUit()->saveRelyingParty($updated);
        $this->_assertNotContainsSecret($newSecret, ['update' => $updated]);
        $this->assertNotSame($ccId,
            $updated[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID]);
        $this->assertTrue($this->_getRelyingParty($saved['id'])->validateSecret($newSecret));
        $this->assertFalse($this->_getRelyingParty($saved['id'])->validateSecret($secret));
        try {
            Tinebase_Auth_CredentialCache::getInstance()->get($ccId);
            $this->fail('the credential of the old secret has to be deleted');
        } catch (Tinebase_Exception_NotFound) {
        }

        $this->_assertNotContainsSecret($secret, $this->_getStoredRelyingPartyData($saved['id']));
        $this->_assertNotContainsSecret($newSecret, $this->_getStoredRelyingPartyData($saved['id']));

        // reveal, noted in the history
        $this->assertSame(['secret' => $newSecret],
            (new Admin_Frontend_Json())->revealSSORelyingPartySecret($saved['id']));
        $revealNotes = Tinebase_Notes::getInstance()->getNotesOfRecord(SSO_Model_RelyingParty::class, $saved['id'],
            'Sql', false)->filter('note_type_id', Tinebase_Model_Note::SYSTEM_NOTE_REVEAL_PASSWORD);
        $this->assertCount(1, $revealNotes);
        $this->assertSame(Tinebase_Core::getUser()->getId(), $revealNotes->getFirstRecord()->created_by);
    }

    /**
     * a relying party is confidential unless is_confidential is false - a public one needs no secret
     */
    public function testPublicRelyingParty(): void
    {
        $config = [SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri']];
        $confidential = $this->_getUit()->saveRelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittestconfidential',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => $config + [SSO_Model_OAuthOIdRPConfig::FLD_SECRET => 'unittest'],
        ]);
        $this->assertTrue($confidential[SSO_Model_RelyingParty::FLD_CONFIG]
            [SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL]);

        $createPublic = fn(string $name) => $this->_getUit()->saveRelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => $name,
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => $config + [SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => false],
        ]);
        $public = $createPublic('unittestpublic');
        $this->assertFalse($public[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL]);
        $this->assertEmpty($public[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID]);
        $this->assertFalse((new SSO_Facade_OAuth2_ClientRepository())->getClientEntity('unittestpublic')
            ->isConfidential());

        // confidential again, with a secret
        $public[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL] = true;
        $public[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_SECRET] = 'unittest';
        $updated = $this->_getUit()->saveRelyingParty($public);
        $this->assertTrue($updated[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL]);
        $this->assertTrue($this->_getRelyingParty($updated['id'])->validateSecret('unittest'));

        // confidential without a secret: refused - also without is_confidential (the default applies before the
        // check). Last: a failed save rolls back the transaction of the test, the second one fails before it writes.
        $public = $createPublic('unittestpublic2');
        $public[SSO_Model_RelyingParty::FLD_CONFIG][SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL] = true;
        foreach ([
            'switched to confidential' => $public,
            'without is_confidential' => [
                SSO_Model_RelyingParty::FLD_NAME => 'unittestconfidential2',
                SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
                SSO_Model_RelyingParty::FLD_CONFIG => $config,
            ],
        ] as $case => $rp) {
            try {
                $this->_getUit()->saveRelyingParty($rp);
                $this->fail($case . ': a confidential relying party needs a secret');
            } catch (Tinebase_Exception_Record_Validation) {
            }
        }
    }

    /**
     * update 18.10 moves the secrets of the relying parties into the shared credential cache and removes them from
     * the modlog and the system notes
     */
    public function testUpdateMovesRelyingPartySecrets(): void
    {
        $secret = 'unittest' . Tinebase_Record_Abstract::generateUID();
        $oldSecret = 'unittest' . Tinebase_Record_Abstract::generateUID();
        $rp = $this->_createRelyingParty('unittest', 'unittest' . Tinebase_Record_Abstract::generateUID());

        // the data as stored before: the secret in the record, in the modlog and in the system notes
        $db = Tinebase_Core::getDb();
        $rpTable = SQL_TABLE_PREFIX . SSO_Model_RelyingParty::TABLE_NAME;
        $config = json_decode($db->select()->from($rpTable, ['config'])->where('id = ?', $rp->getId())
            ->query()->fetchColumn(), true);
        unset($config[SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID]);
        $config[SSO_Model_OAuthOIdRPConfig::FLD_SECRET] = $secret;
        $db->update($rpTable, ['config' => json_encode($config)], $db->quoteInto('id = ?', $rp->getId()));
        $modlogTable = SQL_TABLE_PREFIX . 'timemachine_modlog';
        $modlogIds = $db->select()->from($modlogTable, ['id'])->where('record_id = ?', $rp->getId())
            ->query()->fetchAll(Zend_Db::FETCH_COLUMN);
        $this->assertNotEmpty($modlogIds);
        $db->update($modlogTable, [
            'old_value' => json_encode([SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $oldSecret]),
            'new_value' => json_encode([
                'diff' => [SSO_Model_RelyingParty::FLD_CONFIG => [
                    'model' => SSO_Model_OAuthOIdRPConfig::class,
                    'diff' => [SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $secret],
                    'oldData' => [SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $oldSecret],
                ]],
                'oldData' => [SSO_Model_RelyingParty::FLD_CONFIG => [
                    SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri'],
                    SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $oldSecret,
                ]],
            ]),
        ], $db->quoteInto('id IN (?)', $modlogIds));
        $notesTable = SQL_TABLE_PREFIX . 'notes';
        $noteIds = $db->select()->from($notesTable, ['id'])->where('record_id = ?', $rp->getId())
            ->query()->fetchAll(Zend_Db::FETCH_COLUMN);
        $this->assertNotEmpty($noteIds);
        $db->update($notesTable, [
            'note' => 'changed by unittest | Changed fields:  config ( redirect_urls: Array' . "\n(\n" .
                '    [0] => https://unittest.test/uri' . "\n)\n" . ' secret: ' . $oldSecret . ' is_confidential: 1 ->'
                . '  id:  model: SSO_Model_OAuthOIdRPConfig diff: Array' . "\n(\n" . '    [secret] => ' . $secret
                . "\n)\n" . ' oldData: Array' . "\n(\n" . '    [secret] => ' . $oldSecret . "\n)\n) seq (1 -> 2)",
        ], $db->quoteInto('id IN (?)', $noteIds));
        $this->assertTrue($this->_getRelyingParty($rp->getId())->validateSecret($secret));

        (new SSO_Setup_Update_18(Setup_Backend_Factory::factory()))->update010();

        $stored = $this->_getStoredRelyingPartyData($rp->getId());
        $this->_assertNotContainsSecret($secret, $stored);
        $this->_assertNotContainsSecret($oldSecret, $stored);
        $this->assertTrue($this->_getRelyingParty($rp->getId())->validateSecret($secret));
        $this->assertNotEmpty($this->_getRelyingParty($rp->getId())->{SSO_Model_RelyingParty::FLD_CONFIG}
            ->{SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID});
    }

    protected function _createRelyingParty(string $name, string $secret): SSO_Model_RelyingParty
    {
        return SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => $name,
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $secret,
            ]),
        ]));
    }

    protected function _getRelyingParty(string $id): SSO_Model_RelyingParty
    {
        return SSO_Controller_RelyingParty::getInstance()->getWithoutRightCheck($id);
    }

    protected function _createSharedCredential(string $password): string
    {
        $cc = Tinebase_Auth_CredentialCache::getInstance();
        $adapter = explode('_', $cc->getCacheAdapter()::class);
        $adapter = end($adapter);
        try {
            $cc->setCacheAdapter('Shared');
            return $cc->cacheCredentials(null, $password, null, true, Tinebase_DateTime::now()->addDay(1))->getId();
        } finally {
            $cc->setCacheAdapter($adapter);
        }
    }

    /**
     * the stored record, its modlog and its notes (the system notes list the changed fields)
     */
    protected function _getStoredRelyingPartyData(string $id): array
    {
        $db = Tinebase_Core::getDb();
        $data = [
            'record' => $db->select()->from(SQL_TABLE_PREFIX . SSO_Model_RelyingParty::TABLE_NAME)
                ->where('id = ?', $id)->query()->fetchAll(Zend_Db::FETCH_ASSOC),
            'modlog' => $db->select()->from(SQL_TABLE_PREFIX . 'timemachine_modlog')
                ->where('record_id = ?', $id)->query()->fetchAll(Zend_Db::FETCH_ASSOC),
            'notes' => $db->select()->from(SQL_TABLE_PREFIX . 'notes')
                ->where('record_id = ?', $id)->query()->fetchAll(Zend_Db::FETCH_ASSOC),
        ];
        $this->assertNotEmpty($data['modlog']);
        $this->assertNotEmpty($data['notes']);
        return $data;
    }

    protected function _assertNotContainsSecret(string $secret, array $data): void
    {
        foreach ($data as $case => $value) {
            $this->assertStringNotContainsString($secret, json_encode($value), $case . ' must not contain the secret');
        }
    }
}
