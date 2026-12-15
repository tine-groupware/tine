<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Admin
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2008-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * abstract Test class for Tinebase_Admin frontend tests
 */
abstract class Admin_Frontend_TestCase extends TestCase
{
    /**
     * Backend
     *
     * @var Admin_Frontend_Json
     */
    protected $_json;

    protected $objects = [];

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();
        
        $this->_json = new Admin_Frontend_Json();

        $this->objects['role'] = new Tinebase_Model_Role(array(
            'name'                  => 'phpunit test role',
            'description'           => 'phpunit test role',
        ));
    }
    
    protected function tearDown(): void
    {
        parent::tearDown();
        Tinebase_Config::getInstance()->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, false);
    }

    protected function _getInternalAddressbook()
    {
        return Tinebase_Container::getInstance()->getContainerById(
            Addressbook_Controller::getDefaultInternalAddressbook());
    }

    /**
     * @return array
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    protected function _createGroup()
    {
        try {
            $group = Tinebase_Group::getInstance()->getGroupByName('tine20phpunitgroup');
            $groupArray = $this->_json->getGroup($group->getId());
        } catch (Tinebase_Exception_Record_NotDefined $ternd) {
            $group = new Tinebase_Model_Group(array(
                'name'          => 'tine20phpunitgroup',
                'description'   => 'initial group',
                'members'       => [],
            ));
            if (Tinebase_Application::getInstance()->isInstalled('Addressbook') === true) {
                $group->container_id = $this->_getInternalAddressbook()->getId();
            }
            $groupArray = $this->_json->saveGroup($group->toArray());
        }

        $this->_groupIdsToDelete[] = $groupArray['id'];
        return $groupArray;
    }

    protected function _getRole()
    {
        return new Tinebase_Model_Role(array(
            'name'                  => 'phpunit test role',
            'description'           => 'phpunit test role',
        ));
    }
}
