<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the records of an event (registrations, appointments, images, texts) have the grants of their event: the delegated
 * acl of Tinebase (DELEGATED_ACL_FIELD of their model)
 *
 * The grant check of a record gets its event without the related data: the delegated acl of Tinebase would get() the
 * event with all its dependent records (the registrations with their answers, the appointments, the texts) - for each
 * record, e.g. for each appointment of an event that is saved.
 *
 * @package     EventManager
 * @subpackage  Controller
 */
trait EventManager_Controller_EventGrantsTrait
{
    protected function _checkGrant($_record, $_action, $_throw = true, $_errorMessage = null, $_oldRecord = null)
    {
        if ($this->_doContainerACLChecks) {
            $_record = $this->_withEventOfGrants($_record);
            if ($_oldRecord instanceof Tinebase_Record_Interface) {
                $_oldRecord = $this->_withEventOfGrants($_oldRecord);
            }
        }
        return parent::_checkGrant($_record, $_action, $_throw, $_errorMessage, $_oldRecord);
    }

    /**
     * a copy of the record with its event (the delegate of its grants) as stored, read without its related data - also
     * if the record has the event as data: a client may send it with the folder of another event (Tinebase checks the
     * grants of the event it gets)
     */
    protected function _withEventOfGrants(Tinebase_Record_Interface $record): Tinebase_Record_Interface
    {
        $field = $record::getConfiguration()->delegateAclField;
        $eventId = $record->getIdFromProperty($field);
        if (empty($eventId)) {
            return $record;
        }
        $record = clone $record;
        $record->{$field} = EventManager_Controller_Event::getInstance()->getBackend()->get((string) $eventId);
        return $record;
    }
}
