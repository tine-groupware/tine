<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * forms of an owner with the grants of their owner record, like the forms of an owner app (e.g. EventManager): a
 * contact in an address book of its own as owner record, its model added to the owner models of the forms like an owner
 * app does it: with the model config hook of a system custom field of Forms_Model_Form
 *
 * The test class calls _setUpOwnerModels() in setUpBeforeClass(), _tearDownOwnerModels() in tearDownAfterClass() and
 * _resetOwnerModels() in tearDown().
 *
 * @package     Forms
 * @subpackage  Test
 */
trait Forms_OwnerModelTestTrait
{
    /**
     * the models the system custom field of _setUpOwnerModels() adds to the owner models (ownerModelHook())
     *
     * @var string[]
     */
    protected static array $_hookOwnerModels = [];

    /**
     * the system custom field with the hook ownerModelHook()
     */
    protected static ?Tinebase_Model_CustomField_Config $_ownerModelCustomField = null;

    /**
     * creates the system custom field with the hook ownerModelHook() - once for the class, in setUpBeforeClass():
     * creating / deleting a system custom field updates the schema of the model, which must not run inside the
     * transaction of a test (it waits for the metadata lock of the transaction forever)
     */
    protected static function _setUpOwnerModels(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            return;
        }
        self::$_ownerModelCustomField = Tinebase_CustomField::getInstance()->addCustomField(
            new Tinebase_Model_CustomField_Config([
                'application_id'    => Tinebase_Application::getInstance()
                    ->getApplicationByName(Forms_Config::APP_NAME)->getId(),
                'model'             => Forms_Model_Form::class,
                'is_system'         => true,
                'name'              => 'PHPUnitFormsOwner' . Tinebase_Record_Abstract::generateUID(8),
                'definition'        => [
                    Tinebase_Model_CustomField_Config::DEF_HOOK => [[self::class, 'ownerModelHook']],
                ],
            ])
        );
    }

    /**
     * deletes the system custom field of _setUpOwnerModels(), in tearDownAfterClass()
     */
    protected static function _tearDownOwnerModels(): void
    {
        if (null !== self::$_ownerModelCustomField) {
            Tinebase_CustomField::getInstance()->deleteCustomField(self::$_ownerModelCustomField);
            self::$_ownerModelCustomField = null;
            Forms_Model_Form::resetConfiguration();
        }
    }

    /**
     * model config hook of the system custom field of _setUpOwnerModels()
     */
    public static function ownerModelHook(array &$fields, Tinebase_ModelConfiguration $mc): void
    {
        $config = &$fields[Forms_Model_Form::FLD_OWNER_MODEL][Tinebase_ModelConfiguration_Const::CONFIG];
        foreach (self::$_hookOwnerModels as $model) {
            if (!in_array($model, $config[Tinebase_ModelConfiguration_Const::AVAILABLE_MODELS])) {
                $config[Tinebase_ModelConfiguration_Const::AVAILABLE_MODELS][] = $model;
            }
        }
    }

    /**
     * a contact as owner record of forms, in an address book of its own: the test user has all grants, the users the
     * given ones
     *
     * @param array<int, array{0: Tinebase_Model_User, 1: array<string, bool>}> $userGrants
     */
    protected function _createOwnerContact(array $userGrants = []): Addressbook_Model_Contact
    {
        $container = $this->_getTestContainer(
            Addressbook_Config::APP_NAME,
            Addressbook_Model_Contact::class,
            true,
            'PHPUnit forms owner ' . Tinebase_Record_Abstract::generateUID(8)
        );
        $grants = [[
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Grants::GRANT_READ   => true,
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_EDIT   => true,
            Tinebase_Model_Grants::GRANT_DELETE => true,
            Tinebase_Model_Grants::GRANT_EXPORT => true,
            Tinebase_Model_Grants::GRANT_ADMIN  => true,
        ]];
        foreach ($userGrants as [$user, $userGrant]) {
            $grants[] = [
                'account_id'    => $user->getId(),
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            ] + $userGrant;
        }
        Tinebase_Container::getInstance()->setGrants(
            $container,
            new Tinebase_Record_RecordSet($container->getGrantClass(), $grants),
            true
        );
        return Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family'      => 'Forms owner ' . Tinebase_Record_Abstract::generateUID(8),
            'container_id'  => $container->getId(),
        ]));
    }

    /**
     * adds $model to the owner models of the forms (AVAILABLE_MODELS of owner_model) like an owner app: with the model
     * config hook of the system custom field of _setUpOwnerModels() (see the class comment of Forms_Model_Form),
     * undone by _resetOwnerModels()
     */
    protected function _addOwnerModel(string $model): void
    {
        self::$_hookOwnerModels[] = $model;
        Forms_Model_Form::resetConfiguration();
        self::assertContains(
            $model,
            Forms_Model_Form::getConfiguration()->getDelegateAclAvailableModels(),
            'the hook of the system custom field adds the owner model'
        );
    }

    /**
     * the owner models of the forms as before _addOwnerModel()
     */
    protected function _resetOwnerModels(): void
    {
        if (count(self::$_hookOwnerModels) > 0) {
            self::$_hookOwnerModels = [];
            Forms_Model_Form::resetConfiguration();
        }
    }

    /**
     * a form of a contact as owner (the owner model available, the test user has all grants of the contact)
     */
    protected function _createFormOfOwnerContact(): Forms_Model_Form
    {
        $this->_addOwnerModel(Addressbook_Model_Contact::class);
        return $this->_createOwnerForm(Addressbook_Model_Contact::class, $this->_createOwnerContact()->getId());
    }
}
