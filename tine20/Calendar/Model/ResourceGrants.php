<?php
/**
 * class to handle grants
 *
 * @package     Calendar
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2018-2018 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * defines Calendar Resource grants
 *
 * @package     Calendar
 * @subpackage  Model
 *
 */
class Calendar_Model_ResourceGrants extends Tinebase_Model_Grants
{
    const RESOURCE_INVITE   = 'resourceInviteGrant';
    const RESOURCE_STATUS   = 'resourceStatusGrant';
    const RESOURCE_NOTIFICATION    = 'resourceNotificationGrant';
    const RESOURCE_READ     = 'resourceReadGrant';
    const RESOURCE_EDIT     = 'resourceEditGrant';
    const RESOURCE_EXPORT   = 'resourceExportGrant';
    const RESOURCE_SYNC     = 'resourceSyncGrant';
    const RESOURCE_ADMIN    = 'resourceAdminGrant';
    const EVENTS_ADD        = 'eventsAddGrant';
    const EVENTS_READ       = 'eventsReadGrant';
    const EVENTS_EXPORT     = 'eventsExportGrant';
    const EVENTS_SYNC       = 'eventsSyncGrant';
    const EVENTS_FREEBUSY   = 'eventsFreebusyGrant';
    const EVENTS_EDIT       = 'eventsEditGrant';
    const EVENTS_DELETE     = 'eventsDeleteGrant';

    /**
     * application the record belongs to
     *
     * @var string
     */
    protected $_application = 'Calendar';

    /**
     * get all possible grants
     *
     * @return  array   all container grants
     */
    public static function getAllGrants()
    {
        return array_merge(parent::getAllGrants(), [
            self::RESOURCE_INVITE,
            self::RESOURCE_STATUS,
            self::RESOURCE_NOTIFICATION,
            self::RESOURCE_READ,
            self::RESOURCE_EDIT,
            self::RESOURCE_EXPORT,
            self::RESOURCE_SYNC,
            self::RESOURCE_ADMIN,
            self::EVENTS_ADD,
            self::EVENTS_READ,
            self::EVENTS_EXPORT,
            self::EVENTS_SYNC,
            self::EVENTS_FREEBUSY,
            self::EVENTS_EDIT,
            self::EVENTS_DELETE,
        ]);
    }

    public static function getAllGrantsMC(): array
    {
        return array_merge(parent::getAllGrantsMC(), [
            self::RESOURCE_INVITE => [
                self::LABEL         => 'Invite Resource', // _('Invite Resource')
                self::DESCRIPTION   => 'The permission to invite the resource to an event', // _('The permission to invite the resource to an event')
            ],
            self::RESOURCE_STATUS => [
                self::LABEL         => 'Resource status', // _('Resource status')
                self::DESCRIPTION   => 'The permission to set the resource attendee status', // _('The permission to set the resource attendee status')
            ],
            self::RESOURCE_NOTIFICATION => [
                self::LABEL         => 'Resource notification', // _('Resource notification')
                self::DESCRIPTION   => 'The permission to receive notifications for this resource', // _('The permission to receive notifications for this resource')
            ],
            self::RESOURCE_READ => [
                self::LABEL         => 'Read Resource', // _('Read Resource')
                self::DESCRIPTION   => 'The permission to read the resource itself', // _('The permission to read the resource itself')
            ],
            self::RESOURCE_EDIT => [
                self::LABEL         => 'Edit Resource', // _('Edit Resource')
                self::DESCRIPTION   => 'The permission to edit the resource itself', // _('The permission to edit the resource itself')
            ],
            self::RESOURCE_EXPORT => [
                self::LABEL         => 'Export Resource', // _('Export Resource')
                self::DESCRIPTION   => 'The permission to export the resource itself', // _('The permission to export the resource itself')
            ],
            self::RESOURCE_SYNC => [
                self::LABEL         => 'Sync Resource', // _('Sync Resource')
                self::DESCRIPTION   => 'The permission to synchronise the resource itself', // _('The permission to synchronise the resource itself')
            ],
            self::RESOURCE_ADMIN => [
                self::LABEL         => 'Resource Admin', // _('Resource Admin')
                self::DESCRIPTION   => 'The permission to administrate the resource itself', // _('The permission to administrate the resource itself')
            ],
            self::EVENTS_ADD => [
                self::LABEL         => 'Add Events', // _('Add Events')
                self::DESCRIPTION   => 'The permission to directly add events to this resource calendar', // _('The permission to directly add events to this resource calendar')
            ],
            self::EVENTS_READ => [
                self::LABEL         => 'Read Events', // _('Read Events')
                self::DESCRIPTION   => 'The permission to read events from this resource calendar', // _('The permission to read events from this resource calendar')
            ],
            self::EVENTS_EXPORT => [
                self::LABEL         => 'Export Events', // _('Export Events')
                self::DESCRIPTION   => 'The permission to export events from this resource calendar', // _('The permission to export events from this resource calendar')
            ],
            self::EVENTS_SYNC => [
                self::LABEL         => 'Sync Events', // _('Sync Events')
                self::DESCRIPTION   => 'The permission to synchronise events from this resource calendar. A Read Events grant is required.', // _('The permission to synchronise events from this resource calendar. A Read Events grant is required.')
            ],
            self::EVENTS_FREEBUSY => [
                self::LABEL         => 'Events Free/Busy', // _('Events Free/Busy')
                self::DESCRIPTION   => 'The permission to get free/busy information of events from this resource calendar', // _('The permission to get free/busy information of events from this resource calendar')
            ],
            self::EVENTS_EDIT => [
                self::LABEL         => 'Edit Events', // _('Edit Events')
                self::DESCRIPTION   => 'The permission to edit events directly saved in this resource calendar', // _('The permission to edit events directly saved in this resource calendar')
            ],
            self::EVENTS_DELETE => [
                self::LABEL         => 'Delete Events', // _('Delete Events')
                self::DESCRIPTION   => 'The permission to delete events directly stored in this resource calendar', // _('The permission to delete events directly stored in this resource calendar')
            ],
        ]);
    }

    /**
     * @return bool
     */
    public static function doSetGrantFailsafeCheck()
    {
        return false;
    }

    /**
     * @param Zend_Db_Select $_select
     * @param Tinebase_Model_Application $_application
     * @param string $_accountId
     * @param string|array $_grant
     */
    public static function addCustomGetSharedContainerSQL(Zend_Db_Select $_select,
        Tinebase_Model_Application $_application, $_accountId, $_grant)
    {
        $grants = is_array($_grant) ? $_grant : array($_grant);
        if (count($grants) > 1 || ($grants[0] !== Tinebase_Model_Grants::GRANT_READ
                && $grants[0] !== Tinebase_Model_Grants::GRANT_SYNC)) {
            if (count($grants) !== 2 || ($grants[0] !== Tinebase_Model_Grants::GRANT_SYNC && $grants[0] !== Tinebase_Model_Grants::GRANT_READ)
                    || ($grants[1] !== Tinebase_Model_Grants::GRANT_SYNC && $grants[1] !== Tinebase_Model_Grants::GRANT_READ)) {
                return;
            }
        }

        $db = $_select->getAdapter();
        $groupMemberships   = Tinebase_Group::getInstance()->getGroupMemberships($_accountId);
        $roleMemberships    = Tinebase_Acl_Roles::getInstance()->getRoleMemberships($_accountId);
        // enforce string for pgsql
        array_walk($roleMemberships, function(&$item) {$item = (string)$item;});
        $quotedActId   = $db->quoteIdentifier('container_acl.account_id');
        $quotedActType = $db->quoteIdentifier('container_acl.account_type');
        $anyoneSelect = '';
        if (! Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED)
                && ! Tinebase_User::isAnonymousUser($_accountId)) {
            $anyoneSelect = ' OR ' . $quotedActType . $db->quoteInto(' = ?', Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE);
        }

        $where = join(' ', $_select->getPart(Zend_Db_Select::WHERE));
        $_select->reset(Zend_Db_Select::WHERE);
        $_select->where($where);
        $_select->orWhere(
            $db->quoteInto($db->quoteIdentifier('container.application_id') .' = ?', $_application->getId()) . ' AND ' .
            $db->quoteInto($db->quoteIdentifier('container.type') . ' = ?', Tinebase_Model_Container::TYPE_SHARED) . ' AND ' .
            $db->quoteIdentifier('container.is_deleted') . ' = 0 AND ' .
            $db->quoteIdentifier('container.xprops') . $db->quoteInto(' LIKE ?', '%"Resource":{"resource_id":"%') . ' AND ((' .
            $db->quoteInto("{$quotedActId} = ? AND {$quotedActType} = " . $db->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_USER), $_accountId) . ' ) OR (' .
            $db->quoteInto("{$quotedActId} IN (?) AND {$quotedActType} = " . $db->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP), empty($groupMemberships) ? ' ' : $groupMemberships) . ' ) OR (' .
            $db->quoteInto("{$quotedActId} IN (?) AND {$quotedActType} = " . $db->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE), empty($roleMemberships) ? ' ' : $roleMemberships) . ' )' .
            $anyoneSelect . ' ) AND ' . $db->quoteIdentifier('container_acl.account_grant') . $db->quoteInto(' LIKE ?', Calendar_Model_ResourceGrants::EVENTS_FREEBUSY)
        );
    }

    public function setFromArray(array &$_data)
    {
        // unset all implicit only grants!
        // unset all default grants
        foreach (Tinebase_Model_Grants::getAllGrants() as $key) {
            $_data[$key] = false;
        }
        $_data[Calendar_Model_ResourceGrants::RESOURCE_SYNC] = false;

        // enforce implicit resource grants
        if ($_data[Calendar_Model_ResourceGrants::RESOURCE_ADMIN] ?? false) {
            $_data[Calendar_Model_ResourceGrants::RESOURCE_EDIT]      = true;
            $_data[Calendar_Model_ResourceGrants::RESOURCE_EXPORT]    = true;
            $_data[Calendar_Model_ResourceGrants::RESOURCE_INVITE]    = true;
            $_data[Calendar_Model_ResourceGrants::RESOURCE_READ]      = true;
            $_data[Calendar_Model_ResourceGrants::RESOURCE_SYNC]      = true;
        } else {
            if ($_data[Calendar_Model_ResourceGrants::RESOURCE_EDIT] ?? false) {
                $_data[Calendar_Model_ResourceGrants::RESOURCE_READ]      = true;
            }
            if ($_data[Calendar_Model_ResourceGrants::RESOURCE_STATUS] ?? false) {
                $_data[Calendar_Model_ResourceGrants::RESOURCE_INVITE]    = true;
                $_data[Calendar_Model_ResourceGrants::EVENTS_FREEBUSY]    = true;
            }
        }


        // apply event grants
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_ADD] ?? false) {
            $_data[Tinebase_Model_Grants::GRANT_ADD] = true;
        }
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_DELETE] ?? false) {
            $_data[Tinebase_Model_Grants::GRANT_DELETE] = true;
        }
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_EDIT] ?? false) {
            $_data[Tinebase_Model_Grants::GRANT_EDIT] = true;
        }
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_EXPORT] ?? false) {
            $_data[Tinebase_Model_Grants::GRANT_EXPORT] = true;
        }
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_FREEBUSY] ?? false) {
            $_data[Calendar_Model_EventPersonalGrants::GRANT_FREEBUSY] = true;
        }
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_READ] ?? false) {
            $_data[Tinebase_Model_Grants::GRANT_READ] = true;
        }
        if ($_data[Calendar_Model_ResourceGrants::EVENTS_SYNC] ?? false) {
            $_data[Tinebase_Model_Grants::GRANT_SYNC] = true;
            $_data[Calendar_Model_ResourceGrants::RESOURCE_SYNC] = true;
        }

        parent::setFromArray($_data);
    }

    protected static $_modelConfiguration = null;

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = NULL;

    public static function getRequiredWebDAVAccessGrants(): array
    {
        return [self::GRANT_SYNC];
    }
}
