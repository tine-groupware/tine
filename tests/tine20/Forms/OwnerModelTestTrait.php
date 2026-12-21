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
 * contact in an address book of its own as owner record, its model added to the owner models of the forms
 *
 * The test class calls _resetOwnerModels() in tearDown().
 *
 * @package     Forms
 * @subpackage  Test
 */
trait Forms_OwnerModelTestTrait
{
    /**
     * the model configuration of Forms_Model_Form before _addOwnerModel()
     */
    protected ?array $_formModelConfiguration = null;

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
     * adds $model to the owner models of the forms (AVAILABLE_MODELS of owner_model) - an owner app does that with
     * the model config hook of a system custom field, undone by _resetOwnerModels()
     */
    protected function _addOwnerModel(string $model): void
    {
        $property = new ReflectionProperty(Forms_Model_Form::class, '_modelConfiguration');
        $configuration = $property->getValue();
        $this->_formModelConfiguration ??= $configuration;
        $configuration[Tinebase_ModelConfiguration_Const::FIELDS][Forms_Model_Form::FLD_OWNER_MODEL]
            [Tinebase_ModelConfiguration_Const::CONFIG][Tinebase_ModelConfiguration_Const::AVAILABLE_MODELS][] = $model;
        $property->setValue(null, $configuration);
        Forms_Model_Form::resetConfiguration();
    }

    /**
     * the owner models of the forms as before _addOwnerModel()
     */
    protected function _resetOwnerModels(): void
    {
        if (null !== $this->_formModelConfiguration) {
            (new ReflectionProperty(Forms_Model_Form::class, '_modelConfiguration'))
                ->setValue(null, $this->_formModelConfiguration);
            $this->_formModelConfiguration = null;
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
