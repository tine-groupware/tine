<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Sales
 * @subpackage  Acl
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test class for Sales_Acl_Rights
 */
class Sales_Acl_RightsTest extends TestCase
{
    /**
     * every right shown in the role dialog has a text and a description
     */
    public function testAllRightsHaveTextAndDescription(): void
    {
        $descriptions = Sales_Acl_Rights::getTranslatedRightDescriptions();

        foreach (Sales_Acl_Rights::getInstance()->getAllApplicationRights() as $right) {
            $this->assertArrayHasKey($right, $descriptions, 'no description for right ' . $right);
            $this->assertNotEmpty($descriptions[$right]['text'], 'no text for right ' . $right);
            $this->assertNotEmpty($descriptions[$right]['description'], 'no description for right ' . $right);
        }
    }

    /**
     * the texts say what the rights do: products can be seen by all, the right guards create / edit / delete
     */
    public function testRightTexts(): void
    {
        $descriptions = Sales_Acl_Rights::getTranslatedRightDescriptions();
        $translate = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME);

        $this->assertSame($translate->_('Create, edit and delete products'),
            $descriptions[Sales_Acl_Rights::MANAGE_PRODUCTS]['text']);
        $this->assertSame($translate->_('Show module offers'), $descriptions[Sales_Acl_Rights::MANAGE_OFFERS]['text']);
    }

    /**
     * manage_costcenters was checked nowhere (cost centers are evaluation dimensions) and is removed
     */
    public function testNoCostCenterRight(): void
    {
        $this->assertNotContains('manage_costcenters', Sales_Acl_Rights::getInstance()->getAllApplicationRights());
        $this->assertArrayNotHasKey('manage_costcenters', Sales_Acl_Rights::getTranslatedRightDescriptions());
    }
}
