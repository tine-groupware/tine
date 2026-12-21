<?php declare(strict_types=1);
/**
 * tine Groupware
 *
 * Test class for Admin_Controller_SchedulerTask
 *
 * @package     Admin
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2022-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */
class Admin_Controller_SchedulerTaskTest extends TestCase
{
    protected static int $_taskRuns = 0;

    public function testCreateSchedulerTask()
    {
        $createdTask = $this->_getTestTask();

        $this->assertTrue($this->_runSchedulerWithOnlyTask($createdTask->getId()));
        $runTask = Admin_Controller_SchedulerTask::getInstance()->get($createdTask->getId());
        $this->assertNotNull($runTask->last_run, 'task did not run: '
            . print_r($runTask->toArray(), true));
        $this->assertEquals('0', $runTask->failure_count);
    }

    /**
     * A minutely task is due again after every minute. In a scheduler run longer than a minute (slow tasks), it came by
     * again and again: the third and fourth time it was skipped, the fifth time the run stopped with false - and
     * triggerAsyncEvents failed with exit code 1, although no task had failed. The backend below keeps the next run of
     * the test task in the past, like the one of a minutely task in such a long run.
     */
    public function testRunWithTaskDueAgainAndAgain(): void
    {
        $scheduler = Tinebase_Scheduler::getInstance();
        $task = $scheduler->create(new Tinebase_Model_SchedulerTask([
            'name' => 'unittest task due again and again',
            'config' => new Tinebase_Scheduler_Task([
                'cron' => Tinebase_Scheduler_Task::TASK_TYPE_MINUTELY,
                'callables' => [[
                    Tinebase_Scheduler_Task::CLASS_NAME => self::class,
                    Tinebase_Scheduler_Task::METHOD_NAME => 'countTaskRun',
                ]],
            ]),
            'next_run' => Tinebase_DateTime::now()->subDay(1),
            Tinebase_Model_SchedulerTask::FLD_APPLICATION_ID =>
                Tinebase_Application::getInstance()->getApplicationByName(Admin_Config::APP_NAME)->getId(),
        ]));
        self::$_taskRuns = 0;

        $backendProperty = new ReflectionProperty(Tinebase_Scheduler::class, '_backend');
        $backend = $backendProperty->getValue($scheduler);
        $backendProperty->setValue($scheduler, new class ($task->getId()) extends Tinebase_Backend_Scheduler {
            public function __construct(protected string $_dueAgainTaskId)
            {
                parent::__construct();
            }

            public function update(Tinebase_Record_Interface $_record)
            {
                if ($_record->getId() === $this->_dueAgainTaskId) {
                    $_record->next_run = Tinebase_DateTime::now()->subDay(1);
                }
                return parent::update($_record);
            }
        });
        try {
            $this->assertTrue($this->_runSchedulerWithOnlyTask($task->getId()), 'scheduler run failed');
        } finally {
            $backendProperty->setValue($scheduler, $backend);
        }
        // twice in one run is fine for a minutely task, the next run takes it again
        $this->assertSame(2, self::$_taskRuns, 'the task should run twice');
    }

    /**
     * the callable of the task of testRunWithTaskDueAgainAndAgain
     */
    public static function countTaskRun(): bool
    {
        ++self::$_taskRuns;
        return true;
    }

    /**
     * runs the scheduler with the given task as the only active one
     */
    protected function _runSchedulerWithOnlyTask(string $taskId): bool
    {
        // we disable other tasks to make sure they do not interfere with our test
        $schedulerBackend = Tinebase_Scheduler::getInstance()->getBackend();
        $activeTasks = $schedulerBackend->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Admin_Model_SchedulerTask::class,
            [
                ['field' => 'active', 'operator' => 'equals', 'value' => 1],
                ['field' => 'id', 'operator' => 'not', 'value' => $taskId],
            ]
        ));
        foreach ($activeTasks as $task) {
            $task->active = 0;
            $schedulerBackend->update($task);
        }

        try {
            return Tinebase_Scheduler::getInstance()->run();
        } finally {
            foreach ($activeTasks as $task) {
                $task->active = 1;
                $schedulerBackend->update($task);
            }
        }
    }

    public function testSearchSchedulerTask()
    {
        $result = Admin_Controller_SchedulerTask::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Admin_Model_SchedulerTask::class, [
            ['field' => 'query', 'operator' => 'contains', 'value' => 'task']
        ]), new Tinebase_Model_Pagination(['sort' => 'name', 'dir' => 'desc']));
        $this->assertNotNull($result);
    }

    public function testUpdateSchedulerTaskWithoutTaskConfigs()
    {
        $createdTask = $this->_getTestTask();
        $createdTask['next_run'] = Tinebase_DateTime::now();
        $updatedTask = Admin_Controller_SchedulerTask::getInstance()->update($createdTask);
        $this->assertNotNull($updatedTask);
    }

    protected function _getTestTask(array $data = []): Admin_Model_SchedulerTask
    {
        $task = new Admin_Model_SchedulerTask(array_merge([
            Admin_Model_SchedulerTask::FLD_NAME => 'unittest import scheduled task',
            Admin_Model_SchedulerTask::FLD_CONFIG_CLASS => Admin_Model_SchedulerTask_Import::class,
            Admin_Model_SchedulerTask::FLD_CONFIG       => [
                Admin_Model_SchedulerTask_Import::FLD_PLUGIN_CLASS      => Calendar_Import_Ical::class,
                Admin_Model_SchedulerTask_Import::FLD_OPTIONS           => [
                    'container_id' => $this->_getTestContainer('Calendar', Calendar_Model_Event::class, true)->getId(),
                    'url' => dirname(dirname(__DIR__)) . '/Calendar/Import/files/gotomeeting.ics',
                ],
            ],
            Admin_Model_SchedulerTask::FLD_CRON         => '* * * * *',
            Admin_Model_SchedulerTask::FLD_EMAILS       => Tinebase_Core::getUser()->accountEmailAddress,
            Admin_Model_SchedulerTask::FLD_APPLICATION_ID   =>  Tinebase_Application::getInstance()->getApplicationByName(Calendar_Config::APP_NAME)->getId()
        ], $data));
        /** @var Admin_Model_SchedulerTask $createdTask */
        $createdTask = Admin_Controller_SchedulerTask::getInstance()->create($task);

        $this->assertSame($task->{Admin_Model_SchedulerTask::FLD_CRON}, $createdTask->{Admin_Model_SchedulerTask::FLD_CRON});
        $this->assertSame($task->{Admin_Model_SchedulerTask::FLD_CONFIG_CLASS}, $createdTask->{Admin_Model_SchedulerTask::FLD_CONFIG_CLASS});
        $this->assertSame($createdTask->getId(), $createdTask->{Admin_Model_SchedulerTask::FLD_CONFIG}->{Admin_Model_SchedulerTask_Abstract::FLD_PARENT_ID});
        $this->assertSame($task->{Admin_Model_SchedulerTask::FLD_EMAILS}, $createdTask->{Admin_Model_SchedulerTask::FLD_EMAILS});

        $this->assertNull($createdTask->last_run);
        $this->assertEquals('0', $createdTask->failure_count);

        return $createdTask;
    }

    public function testTaskNotification()
    {
        $recipient = $this->_getPersona('sclever');

        self::flushMailer();

        try {
            $scheduler = Tinebase_Core::getScheduler();
            $task = $scheduler->getBackend()->getByProperty('Tinebase_Alarm');
            $adminTask = Admin_Controller_SchedulerTask::getInstance()->get($task->getId());
            $adminTask->{Admin_Model_SchedulerTask::FLD_CONFIG_CLASS} = Admin_Model_SchedulerTask_Import::class;
            $config = $adminTask->{Admin_Model_SchedulerTask::FLD_CONFIG};
            $config['emails'] = $recipient->accountEmailAddress;
            $adminTask->{Admin_Model_SchedulerTask::FLD_CONFIG} = $config;

            $adminTask = $scheduler->update($adminTask);
            $adminTask->config->run();
        } catch (Exception $e) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' Something strange happened and the async jobs did not complete ... maybe the test system is not configured correctly for this: ' . $e);
            static::fail($e->getMessage());
        }


        // TODO make this work again: we need to send an alarm here - because the NOTICE is only logged if sentAlarms > 0
//        $messages = self::getMessages();
//        $mailsForPersona = array();
//        $personaEmail = $this->_getPersona(trim('sclever'))->accountEmailAddress;
//
//        foreach ($messages as $message) {
//            if (Tinebase_Helper::array_value(0, $message->getRecipients()) == $personaEmail) {
//                array_push($mailsForPersona, $message);
//            }
//        }
//        $bodyPart = $mailsForPersona[0]->getBodyText(FALSE);
//        $s = fopen('php://temp','r+');
//        fputs($s, $bodyPart->getContent());
//        rewind($s);
//        $bodyPartStream = new Zend_Mime_Part($s);
//        $bodyPartStream->encoding = $bodyPart->encoding;
//        $bodyText = $bodyPartStream->getDecodedContent();
//        $this->assertStringContainsString('0 alarms sent (limit: 100).', $bodyText);
//        $this->assertStringNotContainsString('Tinebase_Alarm::sendPendingAlarms::157', $bodyText, 'regex should remove method and line in notification');
//        $this->assertStringNotContainsString('NOTICE', $bodyText, 'custom formatter should not include notice');
    }
}
