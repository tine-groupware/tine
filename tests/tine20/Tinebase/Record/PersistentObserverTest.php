<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @subpackage  Record
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

class Tinebase_Record_PersistentObserverTest extends TestCase
{
    public function testPersistentObserverRecordValidation(): void
    {
        $observer = new Tinebase_Model_PersistentObserver([
            'observable_model'      => Timetracker_Model_Timesheet::class,
            'observer_model'        => Timetracker_Controller_Timeaccount::class,
            'observer_identifier'   => 'calculateBudgetUpdate',
            'observed_event'        => Tinebase_Event_Record_Update::class,
        ]);
        $this->assertSame('', $observer->observable_identifier);

        $observer = new Tinebase_Model_PersistentObserver([
            'observable_model'      => Timetracker_Model_Timesheet::class,
            'observable_identifier' => null,
            'observer_model'        => Timetracker_Controller_Timeaccount::class,
            'observer_identifier'   => 'calculateBudgetUpdate',
            'observed_event'        => Tinebase_Event_Record_Update::class,
        ]);
        $this->assertSame('', $observer->observable_identifier);
    }

    /**
     * Tinebase_Event_Record_Created / _Updated / _Deleted: after the commit, for every record of an observed model
     */
    public function testGenericRecordEvents(): void
    {
        $observers = Tinebase_Record_PersistentObserver::getInstance();
        $transactionManager = Tinebase_TransactionManager::getInstance();
        $controller = ExampleApplication_Controller_ExampleRecord::getInstance();
        $recorder = Tinebase_Record_PersistentObserverTestObserver::getInstance();
        $recorder->events = [];
        $model = ExampleApplication_Model_ExampleRecord::class;
        $events = [
            Tinebase_Event_Record_Created::class,
            Tinebase_Event_Record_Updated::class,
            Tinebase_Event_Record_Deleted::class,
        ];

        // no observer: no event
        foreach ($events as $event) {
            $this->assertFalse($observers->hasObservers($model, $event), $event);
        }
        $controller->create(new ExampleApplication_Model_ExampleRecord(['name' => 'not observed']));
        $transactionManager->unitTestExecCallBacks();
        $this->assertSame([], $recorder->events);

        try {
            foreach ($events as $event) {
                $observers->addObserver(new Tinebase_Model_PersistentObserver([
                    'observable_model'      => $model,
                    'observer_model'        => Tinebase_Record_PersistentObserverTestObserver::class,
                    'observer_identifier'   => 'testGenericRecordEvents',
                    'observed_event'        => $event,
                ]));
                $this->assertTrue($observers->hasObservers($model, $event), $event);
            }
            $this->assertFalse($observers->hasObservers(Tinebase_Model_Tree_Node::class, $events[0]));

            $record = $controller->create(new ExampleApplication_Model_ExampleRecord(['name' => 'generic events']));
            $record->name = 'generic events changed';
            $record = $controller->update($record);
            // nothing changed: no event
            $record = $controller->update($record);
            $controller->delete([$record->getId()]);

            // after the commit
            $this->assertSame([], $recorder->events);
            $transactionManager->unitTestExecCallBacks();
            $this->assertSame($events, array_map(fn($event) => $event::class, $recorder->events));
            foreach ($recorder->events as $event) {
                $this->assertSame($record->getId(), $event->observable->getId());
            }
            $this->assertSame('generic events changed', $recorder->events[1]->observable->name);
            $this->assertSame('generic events', $recorder->events[1]->oldRecord->name);
        } finally {
            // else the cache keeps the observers of the transaction rolled back after the test
            $observers->removeObserverByIdentifier('testGenericRecordEvents');
        }
        foreach ($events as $event) {
            $this->assertFalse($observers->hasObservers($model, $event), $event);
        }
    }
}
