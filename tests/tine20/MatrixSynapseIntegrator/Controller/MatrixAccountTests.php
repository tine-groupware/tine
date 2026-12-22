<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     MatrixSynapseIntegrator
 * @subpackage  Test
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

class MatrixSynapseIntegrator_Controller_MatrixAccountTests extends TestCase
{
    public function setUp(): void
    {
        self::_skipIfLDAPBackend();

        parent::setUp();

        MatrixSynapseIntegrator_Config::getInstance()->set(
            MatrixSynapseIntegrator_Config::CORPORAL_SHARED_AUTH_TOKEN,
            'SynapseSharedSecretAuthenticatorTineSharedSecret');
        MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->setCorporalBackend(
            new MatrixSynapseIntegrator_Backend_CorporalMock()
        );
    }

    public function tearDown(): void
    {
        parent::tearDown();

        MatrixSynapseIntegrator_Controller_MatrixAccount::destroyInstance();
    }

    public function testCreateUser(): Tinebase_Model_FullUser
    {
        $user = $this->_createTestUser();
        $matrixAccount = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->create(
            new MatrixSynapseIntegrator_Model_MatrixAccount(
                MatrixSynapseIntegrator_ControllerTests::getMatrixAccountData($user)
            )
        );

        self::assertNotNull($matrixAccount->getPasswordFromProperty(
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_SESSION_KEY
        ));
        self::assertEquals(
            32,
            strlen(base64_decode($matrixAccount->getPasswordFromProperty(
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_SESSION_KEY
            )))
        );

        $this->_assertContactMatrixId($matrixAccount);
        return $user;
    }

    public function _assertUserInPolicy($matrixAccount, $numOfAccountsInPolicy = 1)
    {
        $found = false;
        $backend = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->getCorporalBackend();
        $policy = $backend->getPushedPolicy();
        self::assertArrayHasKey('users', $policy);
        self::assertCount($numOfAccountsInPolicy, $policy['users']);
        foreach ($policy['users'] as $policyUser) {
            if ($matrixAccount->{MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_ID} === $policyUser['id']) {
                $found = true;
                $user = Tinebase_User::getInstance()->getFullUserById(
                    $matrixAccount->{MatrixSynapseIntegrator_Model_MatrixAccount::FLD_ACCOUNT_ID});
                self::assertEquals($user->accountDisplayName, $policyUser['displayName']);
                self::assertArrayHasKey('authType', $policyUser);
                self::assertEquals('sha1', $policyUser['authType']);
            }
        }

        self::assertTrue($found, 'could not find user in policy: '
            . $matrixAccount->{MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_ID});
    }

    public function testCreateUserDefaults()
    {
        $userWithRecoveryKey = $this->_createTestUser();
        $matrixAccountWithRecoveryKey = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->create(
            new MatrixSynapseIntegrator_Model_MatrixAccount([
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_ACCOUNT_ID => $userWithRecoveryKey->getId(),
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_ID => '@' . $userWithRecoveryKey->getId() . ':matrix.domain',
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_KEY => 'somekey',
            ])
        );

        self::assertNotNull($matrixAccountWithRecoveryKey->getPasswordFromProperty(
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_KEY
        ));

        self::assertEquals('somekey', $matrixAccountWithRecoveryKey->getPasswordFromProperty(
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_KEY
        ));

        self::assertNull($matrixAccountWithRecoveryKey->getPasswordFromProperty(
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_PASSWORD
        ));

        $userWithoutRecoveryData  = $this->_createTestUser();
        $matrixAccountWithoutRecoveryData = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->create(
            new MatrixSynapseIntegrator_Model_MatrixAccount([
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_ACCOUNT_ID => $userWithoutRecoveryData->getId(),
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_ID => '@' . $userWithoutRecoveryData->getId() . ':matrix.domain',
            ])
        );

        self::assertNull($matrixAccountWithoutRecoveryData->getPasswordFromProperty(
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_KEY
        ));

        self::assertNotNull($matrixAccountWithoutRecoveryData->getPasswordFromProperty(
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_PASSWORD
        ));

        // Generated password format itself is not important. It should be secure.
        self::assertGreaterThan(
            31,
            strlen($matrixAccountWithoutRecoveryData->getPasswordFromProperty(
                MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_RECOVERY_PASSWORD
            ))
        );
    }

    public function testUpdateUser()
    {
        $user = $this->testCreateUser();
        $matrixAccount = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->getMatrixAccountForUser($user);
        MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->delete([$matrixAccount->getId()]);
        $this->_assertInactiveUserInPolicy();
    }

    protected function _assertInactiveUserInPolicy()
    {
        $backend = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->getCorporalBackend();
        $policy = $backend->getPushedPolicy();
        self::assertArrayHasKey('users', $policy);
        self::assertCount(1, $policy['users']);
        self::assertArrayHasKey('active', $policy['users'][0]);
        self::assertFalse($policy['users'][0]['active']);
    }

    public function testDeleteUser()
    {
        $user = $this->testCreateUser();
        // user deletion need the confirmation header
        Admin_Controller_User::getInstance()->setRequestContext(['confirm' => true]);
        Admin_Controller_User::getInstance()->delete([$user->getId()]);
        $this->_assertInactiveUserInPolicy();
    }

    public function testCorporalPolicyWithAllUsers(): void
    {
        $user1 = $this->testCreateUser();
        $this->_assertUserInPolicy(
            MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->getMatrixAccountForUser($user1)
        );
        $user2 = $this->testCreateUser();
        $this->_assertUserInPolicy(
            MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->getMatrixAccountForUser($user2),
            2
        );
    }

    public function testSetMatrixIdInContacts()
    {
        // create MatrixAccount
        $user = $this->testCreateUser();
        $matrixAccount = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->getMatrixAccountForUser($user);
        // unset contact cf
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByUserId(
            $matrixAccount->{MatrixSynapseIntegrator_Model_MatrixAccount::FLD_ACCOUNT_ID});
        $contact->{MatrixSynapseIntegrator_Config::ADDRESSBOOK_CF_NAME_MATRIX_ID} = '';
        Addressbook_Controller_Contact::getInstance()->update($contact);

        // run function
        MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->setMatrixIdInContacts();

        // check contact cf
        $this->_assertContactMatrixId($matrixAccount);
    }

    /**
     * a matrix account without a contact (e.g. a user hidden from the addressbook) - the acl of the contact controller
     * (a singleton) is on again afterwards
     */
    public function testSetContactMatrixIdWithoutContactRestoresAcl(): void
    {
        $contactController = Addressbook_Controller_Contact::getInstance();
        $this->_addCleanup(fn() => $contactController->doContainerACLChecks(true));
        $matrixAccount = new MatrixSynapseIntegrator_Model_MatrixAccount([
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_ACCOUNT_ID => Tinebase_Record_Abstract::generateUID(),
            MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_ID => '@nocontact:matrix.domain',
        ], true);

        MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance()->setContactMatrixId($matrixAccount);

        self::assertTrue($contactController->doContainerACLChecks(), 'contact acl is still off');
    }

    /**
     * a failed update of the own matrix account - the right checks of the controller are on again afterwards
     */
    public function testSaveOwnMatrixAccountFailedUpdateRestoresRightChecks(): void
    {
        $matrixAccountController = MatrixSynapseIntegrator_Controller_MatrixAccount::getInstance();
        $this->_addCleanup(fn() => $matrixAccountController->doRightChecks(true));
        $matrixAccount = $matrixAccountController->create(new MatrixSynapseIntegrator_Model_MatrixAccount(
            MatrixSynapseIntegrator_ControllerTests::getMatrixAccountData()
        ));
        // the update fails: no matrix account with this id
        $matrixAccount->setId(Tinebase_Record_Abstract::generateUID());

        try {
            $matrixAccountController->saveOwnMatrixAccount($matrixAccount);
            self::fail('the update of an unknown matrix account should fail');
        } catch (Tinebase_Exception_NotFound) {
        }

        self::assertTrue($matrixAccountController->doRightChecks(), 'right checks are still off');
    }

    protected function _assertContactMatrixId(MatrixSynapseIntegrator_Model_MatrixAccount $matrixAccount)
    {
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByUserId(
            $matrixAccount->{MatrixSynapseIntegrator_Model_MatrixAccount::FLD_ACCOUNT_ID});

        self::assertEquals($matrixAccount->{MatrixSynapseIntegrator_Model_MatrixAccount::FLD_MATRIX_ID},
            $contact->{MatrixSynapseIntegrator_Config::ADDRESSBOOK_CF_NAME_MATRIX_ID},
            'contact matrix id mismatch');
    }
}
