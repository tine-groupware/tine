<?php

/**
 * Tine 2.0
 *
 * @package     EventManager
 * @subpackage  Scheduler
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * scheduler tasks of the EventManager
 *
 * @package     EventManager
 * @subpackage  Scheduler
 */
class EventManager_Scheduler_Task extends Tinebase_Scheduler_Task
{
    /**
     * deletes registrations that awaited the parent consent for too long
     *
     * @param Tinebase_Scheduler $scheduler
     */
    public static function addDeleteExpiredParentConsentsTask(Tinebase_Scheduler $scheduler): void
    {
        self::_addTaskIfItDoesNotExist(
            EventManager_Controller_Registration::class,
            'deleteExpiredParentConsents',
            self::TASK_TYPE_DAILY,
            $scheduler,
        );
    }
}
