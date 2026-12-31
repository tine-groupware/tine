<?php

/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Projects
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2011-2021 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

/**
 * Test class for Tinebase_Group
 */
class Projects_JsonTest extends TestCase
{
    /**
     * @var Projects_Frontend_Json
     */
    protected $_json;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->_json = new Projects_Frontend_Json();
    }

    public function testAddProjectTaskWithDependencyWithId()
    {
        $project = $this->_getProjectData();
        $id1 = Tinebase_Record_Abstract::generateUID();
        $id2 = Tinebase_Record_Abstract::generateUID();

        $project[Projects_Model_Project::FLD_TASKS] = [
            ['id' => $id1, 'summary' => 'task1', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1',
                Tasks_Model_Task::FLD_DEPENDENT_TASKS => [[
                    Tasks_Model_TaskDependency::FLD_TASK_ID => ['id' => $id2, 'summary' => 'task2', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                        'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                        'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                        'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                        'rrule' => '', 'geo' => '1'],
                ]]
            ],
        ];
        $projectData = $this->_json->saveProject($project);

        $this->assertCount(1, $projectData[Projects_Model_Project::FLD_TASKS]);
        $this->assertSame($id1, $projectData[Projects_Model_Project::FLD_TASKS][0]['id']);
        $this->assertSame($id2, $projectData[Projects_Model_Project::FLD_TASKS][0][Tasks_Model_Task::FLD_DEPENDENT_TASKS][0][Tasks_Model_TaskDependency::FLD_TASK_ID]);

        $task = (new Tasks_Frontend_Json())->getTask($id2);
        $task['summary'] = 'task3';

        $projectData[Projects_Model_Project::FLD_TASKS][0][Tasks_Model_Task::FLD_DEPENDENT_TASKS][0][Tasks_Model_TaskDependency::FLD_TASK_ID] = $task;
        $this->_json->saveProject($projectData);

        $notUpdatedTask = (new Tasks_Frontend_Json())->getTask($id2);
        $this->assertNotSame($task['summary'], $notUpdatedTask['summary']);
    }

    public function testAddProjectTaskWithDependencyWithOutId()
    {
        $project = $this->_getProjectData();
        $id1 = Tinebase_Record_Abstract::generateUID();

        $project[Projects_Model_Project::FLD_TASKS] = [
            ['id' => $id1, 'summary' => 'task1', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1',
                Tasks_Model_Task::FLD_DEPENDENT_TASKS => [[
                    Tasks_Model_TaskDependency::FLD_TASK_ID => ['summary' => 'task2', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                        'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                        'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                        'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                        'rrule' => '', 'geo' => '1'],
                ]]
            ],
        ];
        $projectData = $this->_json->saveProject($project);

        $this->assertCount(1, $projectData[Projects_Model_Project::FLD_TASKS]);
        $this->assertSame($id1, $projectData[Projects_Model_Project::FLD_TASKS][0]['id']);
        $this->assertSame('task1', $projectData[Projects_Model_Project::FLD_TASKS][0]['summary']);
        $this->assertCount(1, $projectData[Projects_Model_Project::FLD_TASKS][0][Tasks_Model_Task::FLD_DEPENDENT_TASKS]);
        $task = (new Tasks_Frontend_Json())->getTask($projectData[Projects_Model_Project::FLD_TASKS][0][Tasks_Model_Task::FLD_DEPENDENT_TASKS][0]['task_id']);
        $this->assertSame('task2', $task['summary']);
    }

    public function testAddProjectTasksDependingOnEach()
    {
        $project = $this->_getProjectData();
        $id1 = Tinebase_Record_Abstract::generateUID();
        $id2 = Tinebase_Record_Abstract::generateUID();
        $id3 = Tinebase_Record_Abstract::generateUID();
        $project[Projects_Model_Project::FLD_TASKS] = [
            ['id' => $id1, 'summary' => 'task1', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1',
                Tasks_Model_Task::FLD_DEPENDENS_ON => [[
                    Tasks_Model_TaskDependency::FLD_DEPENDS_ON => $id2,
                ]],
                Tasks_Model_Task::FLD_DEPENDENT_TASKS => [[
                    Tasks_Model_TaskDependency::FLD_TASK_ID => $id3,
                ]]
            ],
            ['id' => $id2, 'summary' => 'task2', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1'],
            ['id' => $id3, 'summary' => 'task3', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1'],
        ];
        $projectData = $this->_json->saveProject($project);

        $this->assertCount(3, $projectData[Projects_Model_Project::FLD_TASKS]);
        foreach ($projectData[Projects_Model_Project::FLD_TASKS] as $task) {
            switch($task['id']) {
                case $id1:
                    $this->assertSame($id2, $task[Tasks_Model_Task::FLD_DEPENDENS_ON][0][Tasks_Model_TaskDependency::FLD_DEPENDS_ON]['id']);
                    $this->assertSame($id3, $task[Tasks_Model_Task::FLD_DEPENDENT_TASKS][0][Tasks_Model_TaskDependency::FLD_TASK_ID]);
                    break;
                case $id2:
                    $this->assertSame($id1, $task[Tasks_Model_Task::FLD_DEPENDENT_TASKS][0][Tasks_Model_TaskDependency::FLD_TASK_ID]);
                    break;
                case $id3:
                    $this->assertSame($id1, $task[Tasks_Model_Task::FLD_DEPENDENS_ON][0][Tasks_Model_TaskDependency::FLD_DEPENDS_ON]['id']);
                    break;
                default:
                    $this->fail('unexpected task id');
            }
        }
    }

    /**
     * try to add a Project
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testAddProject()
    {
        $project = $this->_getProjectData();
        $project[Projects_Model_Project::FLD_TASKS] = [
            ['summary' => 'task1', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1'],
            ['summary' => 'task2', 'completed' => '1970-01-01 00:00:00', 'due' => '1970-01-01 00:00:00',
                'description' => '', 'location' => '', 'status' => 'a', 'url' => '', 'etag' => '', 'attach' => '',
                'attendee' => '', 'comment' => '', 'contact' => '', 'related' => '', 'resources' => '', 'rstatus' => '',
                'dtstart' => '1970-01-01 00:00:00', 'duration' => '', 'recurid' => '', 'exdate' => '1970-01-01 00:00:00', 'exrule' => '', 'rdate' => '1970-01-01 00:00:00',
                'rrule' => '', 'geo' => '1'],
        ];
        $projectData = $this->_json->saveProject($project);
        
        // checks
        $this->assertEquals($project['description'], $projectData['description']);
        
        // created by should be resolved
        $this->assertTrue(is_array($projectData['created_by']), 'Created by has not been resolved.');
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $projectData['created_by']['accountId']);

        $this->assertCount(2, $projectData[Projects_Model_Project::FLD_TASKS]);
        $this->assertStringStartsWith('task', $projectData[Projects_Model_Project::FLD_TASKS][0]['summary']);

        $task = ($tasksFE = new Tasks_Frontend_Json())
            ->getTask($projectData[Projects_Model_Project::FLD_TASKS][0]['id']);
        $this->assertSame(Projects_Model_Project::class, $task['source_model']);
        $this->assertIsArray($task['source']);
        $this->assertSame($projectData['id'], $task['source']['id']);

        $searchResult = $this->_json->searchProjects([
            ['field' => Projects_Model_Project::FLD_TASKS, 'operator' => 'definedBy', 'value' => [
                ['field' => 'summary', 'operator' => 'equals', 'value' => 'task1'],
            ]],
        ], null);
        $this->assertSame(1, $searchResult['totalcount']);
        $this->assertSame($projectData['id'], $searchResult['results'][0]['id']);

        $searchResult = $this->_json->searchProjects([
            ['field' => Projects_Model_Project::FLD_TASKS, 'operator' => 'definedBy', 'value' => [
                ['field' => 'summary', 'operator' => 'equals', 'value' => 'task3'],
            ]],
        ], null);
        $this->assertSame(0, $searchResult['totalcount']);

        $searchResult = $tasksFE->searchTasks([
            ['field' => 'source~Projects_Model_Project', 'operator' => 'definedBy', 'value' => [
                ['field' => 'title', 'operator' => 'equals', 'value' => $projectData['title']],
            ]],
        ], null);
        $this->assertSame(2, $searchResult['totalcount']);
        $this->assertSame($projectData['id'], $searchResult['results'][0]['source']['id']);
        $this->assertTrue(in_array($searchResult['results'][0]['id'], [
            $projectData['tasks'][0]['id'],
            $projectData['tasks'][1]['id']
        ]));
        $this->assertTrue(in_array($searchResult['results'][1]['id'], [
            $projectData['tasks'][0]['id'],
            $projectData['tasks'][1]['id']
        ]));

        $searchResult = $tasksFE->searchTasks([
            ['field' => 'source~Projects_Model_Project', 'operator' => 'definedBy', 'value' => [
                ['field' => 'title', 'operator' => 'equals', 'value' => 'titleFOOO'],
            ]],
        ], null);
        $this->assertSame(0, $searchResult['totalcount']);
        
        // cleanup
        $this->_json->deleteProjects($projectData['id']);

        try {
            Tasks_Controller_Task::getInstance()->get($projectData[Projects_Model_Project::FLD_TASKS][0]['id']);
            $this->fail('dependend tasks not deleted');
        } catch (Tinebase_Exception_NotFound $tenf) {}
        try {
            Tasks_Controller_Task::getInstance()->get($projectData[Projects_Model_Project::FLD_TASKS][1]['id']);
            $this->fail('dependend tasks not deleted');
        } catch (Tinebase_Exception_NotFound $tenf) {}

        // check if it got deleted
        $this->expectException('Tinebase_Exception_NotFound');
        Projects_Controller_Project::getInstance()->get($projectData['id']);
    }
    
    /**
     * try to get a Project
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testGetProject()
    {
        $project = $this->_getProjectData();
        $projectData = $this->_json->saveProject($project);
        $projectData = $this->_json->getProject($projectData['id']);
        
        // checks
        $this->assertEquals($project['description'], $projectData['description']);
        
        // created by should be resolved
        $this->assertTrue(is_array($projectData['created_by']), 'Created by has not been resolved.');
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $projectData['created_by']['accountId']);
    }

    /**
     * try to update a Project
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testUpdateProject()
    {
        $project = $this->_getProjectData();
        $projectData = $this->_json->saveProject($project);
        
        // update Project
        $projectData['description'] = "blubbblubb";
        $projectUpdated = $this->_json->saveProject($projectData);
        
        // check
        $this->assertEquals($projectData['id'], $projectUpdated['id']);
        $this->assertEquals($projectData['description'], $projectUpdated['description']);
        
        // last modified by should be resolved
        $this->assertTrue(is_array($projectUpdated['last_modified_by']), 'Last modified by has not been resolved.');
        $this->assertEquals(Tinebase_Core::getUser()->getId(), $projectUpdated['last_modified_by']['accountId']);
    }
    
    /**
     * try to search a Project
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testSearchProjects()
    {
        // create
        $project = $this->_getProjectData();
        $projectData = $this->_json->saveProject($project);
        
        // search & check
        $search = $this->_json->searchProjects($this->_getProjectFilter($projectData['title']), $this->_getPaging());
        $this->assertEquals($project['description'], $search['results'][0]['description']);
        $this->assertEquals(1, $search['totalcount']);
    }
    
    /**
     * testSearchProjectsWithMultipleFilters / taken from a bugreport
     */
    public function testSearchProjectsWithMultipleFilters()
    {
        $filter = '[
            {
                "condition": "OR",
                "filters": [
                    {
                        "condition": "AND",
                        "filters": [
                            {
                                "field": "status",
                                "operator": "notin",
                                "value": [
                                    "COMPLETED",
                                    "CANCELLED"
                                ],
                                "id": "ext-record-347"
                            },
                            {
                                "field": "contact",
                                "operator": "AND",
                                "value": [
                                    {
                                        "field": "list",
                                        "operator": "equals",
                                        "value": null,
                                        "id": "ext-record-1073"
                                    },
                                    {
                                        "field": ":relation_type",
                                        "operator": "in",
                                        "value": [
                                            "COWORKER",
                                            "RESPONSIBLE"
                                        ],
                                        "id": "ext-record-395"
                                    }
                                ],
                                "id": "ext-record-379"
                            }
                        ],
                        "id": "ext-comp-1330",
                        "label": "Projekte"
                    }
                ]}]';
        $search = $this->_json->searchProjects(Zend_Json::decode($filter), $this->_getPaging());
        $this->assertGreaterThanOrEqual(0, $search['totalcount']);
    }

    /**
     * try to search projects with contact relation
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testSearchProjectsWithContactRelation()
    {
        $projectData = $this->_createProjectWithContactRelation();
        
        // search & check
        $filter = $this->_getProjectFilter($projectData['title']);
        $filter[] = array('field' => 'contact', 'operator' => 'AND', 'value' => array(
            array('field' => ':relation_type', 'operator' => 'in', 'value' => array('COWORKER')),
            array('field' => 'id', 'operator' => 'equals', 'value' => 'currentContact'),
        ));
        $filter[] = array('field' => 'container_id', 'operator' => 'equals', 'value' => array('path' => '/'));
        $search = $this->_json->searchProjects($filter, $this->_getPaging());
        $this->assertEquals($projectData['description'], $search['results'][0]['description']);
        $this->assertEquals(1, $search['totalcount']);
        // NOTE: this assertion is strange because the results vary between 3 and 4
        // maybe dependent on Addressbook_Controller_Contact::getInstance()->doContainerACLChecks()
        $filterValues = $search['filter'][1]['value'];
        $this->assertCount(2, $filterValues, 'filter values: ' . print_r($filterValues, true));
        $this->assertEquals(':relation_type', $search['filter'][1]['value'][0]['field']);
        $this->assertEquals(Tinebase_Core::getUser()->contact_id, 
            $search['filter'][1]['value'][1]['value']['id'], 'currentContact not resolved');
        $this->assertTrue(! isset($search['filter'][2]['implicit']), 'implicit flag should not be set in container filter');
    }

    /**
     * testPersistentRelationFilter
     */
    public function testPersistentRelationFilter()
    {
        $favoriteId = Tinebase_PersistentFilter::getInstance()->getPreferenceValues('Projects', NULL, 'All my projects');
        $favorite = Tinebase_PersistentFilter::getInstance()->getFilterById($favoriteId);
        
        $this->assertTrue($favorite instanceof Tinebase_Model_Filter_FilterGroup);
        $closedStatus = Projects_Config::getInstance()->get(Projects_Config::PROJECT_STATUS)->records->filter('is_open', 0);
        $this->assertEquals(array(
            array(
                'field'     => 'contact',
                'operator'  => 'AND',
                'value'     => array(array(
                    'field'     => ':relation_type',
                    'operator'  => 'in',
                    'value'     => Projects_Config::getInstance()->get(Projects_Config::PROJECT_ATTENDEE_ROLE)->records->id
                ), array(
                    'field'     => ':id',
                    'operator'  => 'equals',
                    'value'     => Addressbook_Model_Contact::CURRENTCONTACT,
                )
            )),
            array('field' => 'status',    'operator' => 'notin',  'value' => $closedStatus->getId()),
        ), $favorite->toArray());
    }

    /**
     * testUpdatePersistentFilterIdsAndLabel
     * -> id should not be saved, label must be saved
     */
    public function testUpdatePersistentFilterIdsAndLabel()
    {
        $favoriteId = Tinebase_PersistentFilter::getInstance()->getPreferenceValues('Projects', NULL, 'All my projects');
        $favorite = Tinebase_PersistentFilter::getInstance()->get($favoriteId);
        
        $this->assertTrue($favorite->filters instanceof Tinebase_Model_Filter_FilterGroup);
        
        $favorite->name = 'testfilter';
        unset($favorite->id);
        
        // add filter with id and label
        $favorite->filters->addFilter(new Tinebase_Model_Filter_Text(array(
            'field'     => 'title',
            'operator'  => 'equals',
            'value'     => 'lala',
            'id'        => 'somenonpersistentid',
            'label'     => 'somepersistentlabel',
        )));
        $updatedFilter = Tinebase_PersistentFilter::getInstance()->create($favorite);
        $filterArray = $updatedFilter->filters->toArray();
        $this->assertEquals('somepersistentlabel', $filterArray[2]['label']);
        $this->assertTrue(! isset($filterArray[2]['id']));
    }
        
    /**
     * testFilterIds
     */
    public function testFilterIdsAndLabel()
    {
        $filterJson = '[{"condition":"OR","filters":'
            . '[{"condition":"AND","filters":[{"field":"contact","operator":"AND","value":'
                . '[{"field":"relation_type","operator":"in","value":["COWORKER","RESPONSIBLE"],"id":"ext-record-62"}]'
                . ',"id":"ext-record-23"},'
                . '{"field":"status","operator":"notin","value":["COMPLETED","CANCELLED"],"id":"ext-record-78","label":"statusfilter"}],"id":"ext-comp-1088","label":"filter1"}'
            . ',{"condition":"AND","filters":[{"field":"query","operator":"contains","value":"","id":"ext-record-94"}],"id":"ext-comp-1209","label":"filter2"}]}]';
        $result = $this->_json->searchProjects(Zend_Json::decode($filterJson), array());
        
        $this->assertEquals("ext-comp-1088", $result['filter'][0]['filters'][0]['id']);
        $this->assertEquals("ext-comp-1209", $result['filter'][0]['filters'][1]['id']);
        $this->assertEquals("filter1", $result['filter'][0]['filters'][0]['label']);
        $this->assertEquals("filter2", $result['filter'][0]['filters'][1]['label']);
        $this->assertEquals("statusfilter", $result['filter'][0]['filters'][0]['filters'][1]['label']);
    }
    
    /**
     * get Project
     *
     * @return array
     */
    protected function _getProjectData()
    {
        return array(
            'title'         => Tinebase_Record_Abstract::generateUID(),
            'description'   => 'blabla',
            'status'        => 'IN-PROCESS',
        );
    }
    
    /**
     * get paging
     *
     * @return array
     */
    protected function _getPaging()
    {
        return array(
            'start' => 0,
            'limit' => 50,
            'sort' => 'creation_time',
            'dir' => 'ASC',
        );
    }

    /**
     * get Project filter
     *
     * @return array
     */
    protected function _getProjectFilter($_projectName)
    {
        return array(
            array(
                'field' => 'title', 
                'operator' => 'contains', 
                'value' => $_projectName
            ),     
        );
    }

    /**
     * createProjectWithContactRelation
     * 
     * @return array
     */
    protected function _createProjectWithContactRelation()
    {
        $project = $this->_getProjectData();
        $project['relations'] = array(
            array(
                'own_model'              => 'Projects_Model_Project',
                'own_backend'            => 'Sql',
                'own_id'                 => 0,
                'related_degree'         => Tinebase_Model_Relation::DEGREE_SIBLING,
                'type'                   => 'COWORKER',
                'related_backend'        => 'Sql',
                'related_id'             => Tinebase_Core::getUser()->contact_id,
                'related_model'          => 'Addressbook_Model_Contact',
                'remark'                 => NULL,
            )
        );
        $projectData = $this->_json->saveProject($project);
        
        return $projectData;
    }
    
    /**
     * testPersonalContainers
     * 
     * @see 0007098: personal containers of other users are shown below personal container node
     */
    public function testPersonalContainers()
    {
        $containerJson = new Tinebase_Frontend_Json_Container();
        $personalContainers = $containerJson->getContainer(Projects_Model_Project::class, 'personal', Tinebase_Core::getUser()->getId());
        $this->assertEquals(1, count($personalContainers), 'this should only return 1 personal container: ' . print_r($personalContainers, TRUE));
    }

    /**
     * testAddRecordAttachments
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testAddRecordAttachments()
    {
        $project = new Projects_Model_Project($this->_getProjectData(), true);
        $this->_addRecordAttachment($project);
        $newproject1 = $this->_json->saveProject($project->toArray());
        self::assertEquals(1, count($newproject1['attachments']));

        $project = new Projects_Model_Project($this->_getProjectData(), true);
        $this->_addRecordAttachment($project);
        $newproject2 = $this->_json->saveProject($project->toArray());
        self::assertEquals(1, count($newproject2['attachments']));
    }

    public function testProjectTasks()
    {
        $task = Tasks_Controller_Task::getInstance()->create(new Tasks_Model_Task([
            'status' => 'NEEDS-ACTION',
            'summary' => 'sfvsdv',
        ]));
        $projectData = $this->_getProjectData();
        $projectData[Projects_Model_Project::FLD_TASKS] = [
            $task->toArray()
        ];
        $savedProjectData = $this->_json->saveProject($projectData);

        self::assertIsArray($savedProjectData[Projects_Model_Project::FLD_TASKS], print_r($savedProjectData, true));
        self::assertCount(1, $savedProjectData[Projects_Model_Project::FLD_TASKS], print_r($savedProjectData, true));

        $filter = [[
            'field' => 'tasks',
            'operator' => 'definedBy',
            'value' => [
                ['field' => 'query', 'operator' => 'contains', 'value' => 'sfvsdv']
            ],
        ]];

        $searchResult = $this->_json->searchProjects($filter, []);
        self::assertEquals(1, $searchResult['totalcount']);
    }

    /**
     * a task without a parent can be attached to an existing project - a task of another project moves there
     * (allowParentChange), the user may edit the other project
     */
    public function testAttachExistingTaskToProject(): void
    {
        $projectData = $this->_json->saveProject($this->_getProjectData());
        $task = Tasks_Controller_Task::getInstance()->create(new Tasks_Model_Task([
            'status' => 'NEEDS-ACTION',
            'summary' => 'standalone task',
        ]));

        $projectData[Projects_Model_Project::FLD_TASKS] = [$task->toArray()];
        $projectData = $this->_json->saveProject($projectData);
        self::assertSame(
            [$task->getId()],
            array_column($projectData[Projects_Model_Project::FLD_TASKS], 'id'),
            'the task without a parent is attached'
        );

        $otherProjectData = $this->_json->saveProject($this->_getProjectData());
        $otherProjectData[Projects_Model_Project::FLD_TASKS] = $projectData[Projects_Model_Project::FLD_TASKS];
        $otherProjectData = $this->_json->saveProject($otherProjectData);
        self::assertSame(
            [$task->getId()],
            array_column($otherProjectData[Projects_Model_Project::FLD_TASKS], 'id'),
            'the task of the other project moves here'
        );
        self::assertSame(
            [],
            array_column($this->_json->getProject($projectData['id'])[Projects_Model_Project::FLD_TASKS] ?? [], 'id'),
            'the old project loses the task'
        );
        $task = Tasks_Controller_Task::getInstance()->get($task->getId());
        self::assertSame($otherProjectData['id'], $task->getIdFromProperty('source'));
        self::assertSame(Projects_Model_Project::class, $task->source_model);
    }

    /**
     * a task of another project moves only if the user may edit that project
     */
    public function testMoveTaskWithoutEditGrantOnOldProject(): void
    {
        // the refused update must not roll back the test transaction (the projects are checked afterwards)
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $container = $this->_getTestContainer(Projects_Config::APP_NAME, Projects_Model_Project::class, true);
        $projectData = $this->_getProjectData();
        $projectData['container_id'] = $container->getId();
        $projectData[Projects_Model_Project::FLD_TASKS] = [Tasks_Controller_Task::getInstance()->create(
            new Tasks_Model_Task([
                'status' => 'NEEDS-ACTION',
                'summary' => 'task of a read only project',
            ])
        )->toArray()];
        $projectData = $this->_json->saveProject($projectData);
        $taskIds = array_column($projectData[Projects_Model_Project::FLD_TASKS], 'id');
        self::assertCount(1, $taskIds);

        // the user may only read the old project
        Tinebase_Container::getInstance()->setGrants($container, new Tinebase_Record_RecordSet(
            $container->getGrantClass(),
            [[
                'account_id' => Tinebase_Core::getUser()->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                Tinebase_Model_Grants::GRANT_READ => true,
            ]]
        ), true, false);

        $otherProjectData = $this->_getProjectData();
        $otherProjectData[Projects_Model_Project::FLD_TASKS] = $projectData[Projects_Model_Project::FLD_TASKS];
        try {
            $this->_json->saveProject($otherProjectData);
            self::fail('the task of a project the user may not edit was taken over');
        } catch (Tinebase_Exception_AccessDenied) {
            // expected
        }
        self::assertSame(
            $taskIds,
            array_column($this->_json->getProject($projectData['id'])[Projects_Model_Project::FLD_TASKS], 'id'),
            'the task stays in its project'
        );
    }

    /**
     * a failed save of a project must not leave the tasks controller delaying the dependent records of later tasks
     */
    public function testTaskDependentRecordsAfterFailedProjectSave(): void
    {
        // the failed save must not roll back the test transaction (tasks are saved afterwards)
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $task = Tasks_Controller_Task::getInstance()->create(new Tasks_Model_Task([
            'summary' => 'a task',
            'status' => 'NEEDS-ACTION',
        ]));

        // the task of the project has no summary (required): its create fails while the project saves its tasks
        $projectData = $this->_getProjectData();
        $projectData[Projects_Model_Project::FLD_TASKS] = [['status' => 'NEEDS-ACTION']];
        try {
            $this->_json->saveProject($projectData);
            self::fail('a task without summary was saved');
        } catch (Tinebase_Exception_Record_Validation) {
        }

        $taskData = (new Tasks_Frontend_Json())->saveTask([
            'summary' => 'task with a dependency',
            'status' => 'NEEDS-ACTION',
            Tasks_Model_Task::FLD_DEPENDENS_ON => [[
                Tasks_Model_TaskDependency::FLD_DEPENDS_ON => $task->getId(),
            ]],
        ]);
        self::assertCount(1, $taskData[Tasks_Model_Task::FLD_DEPENDENS_ON], 'the dependency of the task is not saved');
    }
}
