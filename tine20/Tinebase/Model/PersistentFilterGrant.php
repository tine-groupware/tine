<?php
/**
 * Tine 2.0
 * 
 * @package     Tinebase
 * @subpackage  PersistentFilter
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2014 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * class Tinebase_Model_PersistentFilterGrant
 * 
 * @package     Tinebase
 * @subpackage  PersistentFilter
 */
class Tinebase_Model_PersistentFilterGrant extends Tinebase_Model_Grants 
{
    /**
     * get all possible grants
     *
     * @return  array   all container grants
     */
    public static function getAllGrants()
    {
        $allGrants = array(
            self::GRANT_READ,
            self::GRANT_EDIT,
            self::GRANT_DELETE,
        );

        return $allGrants;
    }

    public static function getAllGrantsMC(): array
    {
        return array_merge(parent::getAllGrantsMC(), [
            self::GRANT_READ    => [
                self::LABEL         => 'Read', // _('Read')
                self::DESCRIPTION   => 'The grant to see and use this filter', // _('The grant to see and use this filter')
            ],
            self::GRANT_EDIT    => [
                self::LABEL         => 'Edit', // _('Edit')
                self::DESCRIPTION   => 'The grant to edit this filter', // _('The grant to edit this filter')
            ],
            self::GRANT_DELETE  => [
                self::LABEL         => 'Delete', // _('Delete')
                self::DESCRIPTION   => 'The grant to delete this filter', // _('The grant to delete this filter')
            ],
        ]);
    }

    protected static $_modelConfiguration = null;

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = NULL;
}
