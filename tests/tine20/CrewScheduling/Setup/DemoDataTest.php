<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     CrewScheduling
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Jan Evers <j.evers@metaways.de>
 */

/**
 * Test class for CrewScheduling_Setup_DemoData
 */
class CrewScheduling_Setup_DemoDataTest extends TestCase
{
    public function testCreateDemoData(): void
    {
        $this->assertFalse(CrewScheduling_Setup_DemoData::hasBeenRun());

        ob_start();
        try {
            $result = CrewScheduling_Setup_DemoData::getInstance()->createDemoData(['locale' => 'en']);
        } finally {
            ob_end_clean();
            CrewScheduling_Setup_DemoData::getInstance()->unsetInstance();
        }
        $this->assertTrue($result);
        $this->assertTrue(CrewScheduling_Setup_DemoData::hasBeenRun());

        $roles = CrewScheduling_Controller_SchedulingRole::getInstance()->getAll();
        $this->assertSame(7, $roles->count());
        $this->assertNotNull($roles->find(CrewScheduling_Model_SchedulingRole::FLD_NAME, 'Shift Lead'));

        $calendar = Tinebase_Container::getInstance()->getContainerByName(Calendar_Model_Event::class,
            'Kulturhalle Program', Tinebase_Model_Container::TYPE_SHARED);
        $events = Calendar_Controller_Event::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Calendar_Model_Event::class, [
                ['field' => 'container_id', 'operator' => 'equals', 'value' => $calendar->getId()],
            ]));
        $this->assertGreaterThan(30, $events->count());
        Tinebase_Record_Expander::expandRecords($events);

        // events of the next days are fully staffed, with roles matching the role configs of the events
        $now = Tinebase_DateTime::now();
        $staffed = $events->filter(fn(Calendar_Model_Event $e) => $e->dtstart > $now && $e->dtstart < $now->getClone()->addDay(7)
            && $e->attendee->count() > 0);
        $this->assertGreaterThan(0, $staffed->count());
        foreach ($staffed as $event) {
            $required = 0;
            foreach (CrewScheduling_Model_EventRoleConfig::getFromEvent($event) as $roleConfig) {
                $required += $roleConfig->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE};
            }
            $this->assertSame($required, $event->attendee->count(), $event->summary);
            $this->assertSame(Calendar_Model_Event::STATUS_CONFIRMED, $event->status, $event->summary);
        }

        $polls = CrewScheduling_Controller_Poll::getInstance()->getAll();
        $this->assertGreaterThan(0, $polls->filter(CrewScheduling_Model_Poll::FLD_IS_CLOSED, true)->count());
        $this->assertGreaterThan(0, $polls->filter(CrewScheduling_Model_Poll::FLD_IS_CLOSED, false)->count());
        $replies = CrewScheduling_Controller_PollReply::getInstance()->getAll();
        $this->assertGreaterThan(100, $replies->count());
    }
}
