<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schuele <p.schuele@metaways.de>
 * 
 */

/**
 * Test helper
 */
require_once dirname(dirname(dirname(__FILE__))) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Tinebase_Acl_Roles
 */
class Tinebase_Acl_RightsTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var array test objects
     */
    protected $objects = array();
    
    /**
     * Runs the test methods of this class.
     *
     * @access public
     * @static
     */
    public static function main()
    {
        $suite  = new \PHPUnit\Framework\TestSuite('Tinebase_Acl_RightsTest');
        PHPUnit_TextUI_TestRunner::run($suite);
    }

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        return;
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
    }

    /**
     * try to check getting application rights
     *
     */   
    public function testGetAllApplicationRights()
    {
        $rights = Tinebase_Acl_Rights::getInstance()->getAllApplicationRights('Tinebase');
        
        //print_r($rights);
        
        $this->assertGreaterThan(0, count($rights));
    } 
    
    /**
     * try to check getting application rights
     *
     */   
    public function testGetTranslatedRightDescriptions()
    {
        $all = Admin_Acl_Rights::getTranslatedRightDescriptions();
        $text = $all[Admin_Acl_Rights::ADMIN];
        
        $this->assertNotEquals('', $text['text']);
        $this->assertNotEquals('', $text['description']);
        $this->assertNotEquals(Admin_Acl_Rights::ADMIN . ' right', $text['description']);
    }

    /**
     * every right of every installed application has a text and a description (translated - an empty msgstr in
     * the po file of the locale gives an empty text, too)
     */
    public function testAllRightsHaveTextAndDescription(): void
    {
        $missing = [];
        $appCtrl = Tinebase_Application::getInstance();
        foreach ($appCtrl->getApplications() as $application) {
            $descriptions = $appCtrl->getAllRightDescriptions($application->getId());
            foreach ($appCtrl->getAllRights($application->getId()) as $right) {
                $name = $application->name . ' right ' . $right;
                if (empty($descriptions[$right]['text'])) {
                    $missing[] = $name . ' has no text';
                }
                if (empty($descriptions[$right]['description'])) {
                    $missing[] = $name . ' has no description';
                }
            }
        }
        $this->assertSame([], $missing, 'locale ' . Tinebase_Core::getLocale());
    }

    /**
     * every grant of every grants model has a label and a description (getAllGrantsMC()) - the grants models also
     * put them into their model configuration, so that the client shows them
     */
    public function testAllGrantsHaveLabelAndDescription(): void
    {
        // not found by getAllApplicationGrantModels() (file names)
        $grantModels = [
            Tinebase_Model_Grants::class,
            Tinebase_Model_PersistentFilterGrant::class,
            Tinebase_Model_TagRight::class,
            Tinebase_Model_CustomField_Grant::class,
        ];
        $appCtrl = Tinebase_Application::getInstance();
        foreach ($appCtrl->getApplications() as $application) {
            $grantModels = array_merge($grantModels, $appCtrl->getAllApplicationGrantModels($application->getId()));
        }

        $missing = [];
        foreach (array_unique($grantModels) as $grantModel) {
            $grantsMC = $grantModel::getAllGrantsMC();
            $fields = null;
            if (is_a($grantModel, Tinebase_Model_Grants::class, true)) {
                // the model configuration is created by the first instance
                new $grantModel(null, true);
                $fields = $grantModel::getConfiguration()->getFields();
            }
            foreach ($grantModel::getAllGrants() as $grant) {
                $name = $grantModel . ' grant ' . $grant;
                $label = $grantsMC[$grant][Tinebase_ModelConfiguration_Const::LABEL] ?? null;
                if (empty($label)) {
                    $missing[] = $name . ' has no label';
                }
                if (empty($grantsMC[$grant][Tinebase_ModelConfiguration_Const::DESCRIPTION])) {
                    $missing[] = $name . ' has no description';
                }
                if (null !== $fields && $label !== ($fields[$grant][Tinebase_ModelConfiguration_Const::LABEL] ?? null)) {
                    $missing[] = $name . ': label not in the model configuration';
                }
            }
        }
        $this->assertSame([], $missing);
    }
}
