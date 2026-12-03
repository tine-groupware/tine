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
     * manage_costcenters was checked nowhere (cost centers are evaluation dimensions) and is removed
     */
    public function testNoCostCenterRight(): void
    {
        $this->assertNotContains('manage_costcenters', Sales_Acl_Rights::getInstance()->getAllApplicationRights());
        $this->assertArrayNotHasKey('manage_costcenters', Sales_Acl_Rights::getTranslatedRightDescriptions());
    }
}
