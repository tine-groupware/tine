<?php

/**
 * Tine 2.0
 *
 * @package     Timetracker
 * @subpackage  Event
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * event fired before a timesheet is saved by the client: the other apps tell what the user has to confirm before the
 * timesheet is saved (e.g. HumanResources: the date is not a working day of the employee)
 *
 * see Timetracker_Controller_Timesheet::_validateRelations()
 *
 * @package     Timetracker
 * @subpackage  Event
 */
class Timetracker_Event_ConfirmTimesheet extends Tinebase_Event_Abstract
{
    /**
     * what the user has to confirm, one translated sentence each - added by the event handlers
     *
     * @var string[]
     */
    public array $confirmations = [];

    public function __construct(
        public readonly Timetracker_Model_Timesheet $timesheet,
        public readonly ?Timetracker_Model_Timesheet $oldTimesheet = null,
    ) {
        parent::__construct([]); // use default value to avoid calling default constructor in case of signature change
    }
}
