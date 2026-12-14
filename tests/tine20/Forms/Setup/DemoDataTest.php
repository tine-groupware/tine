<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * test of Forms_Setup_DemoData: the forms in their folders, the responses (valid answers, places, files) and the grants
 *
 * @package     Forms
 * @subpackage  Test
 */
class Forms_Setup_DemoDataTest extends TestCase
{
    protected ?Closure $_restoreAcl = null;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        if ($this->_restoreAcl) {
            ($this->_restoreAcl)();
            $this->_restoreAcl = null;
        }
        parent::tearDown();
    }

    public function testCreateDemoData(): void
    {
        $this->assertFalse(Forms_Setup_DemoData::hasBeenRun(), 'needs an installation without the demo data of Forms');

        ob_start();
        try {
            $result = (new Forms_Setup_DemoData())->createDemoData(['locale' => 'en']);
        } finally {
            ob_end_clean();
        }
        $this->assertTrue($result);
        $this->assertTrue(Forms_Setup_DemoData::hasBeenRun());

        $this->_restoreAcl = Forms_Controller::setAclChecks(false);
        $nextYear = (int)Tinebase_DateTime::now()->format('Y') + 1;
        $events = Tinebase_Container::getInstance()->getContainerByName(
            Forms_Model_Form::class,
            'Events',
            Tinebase_Model_Container::TYPE_SHARED
        );
        $shared = Forms_Setup_Initialize::createSharedContainer();
        $sclever = $this->_personas['sclever'];

        // name => [folder, number of responses, open]
        $expected = [
            'Summer party ' . $nextYear                             => [$events->getId(), 9, true],
            'First aid course'                                      => [$events->getId(), 4, true],
            'Company outing ' . $nextYear                           => [$events->getId(), 0, false],
            'Employee survey ' . Tinebase_DateTime::now()->format('Y') => [$shared->getId(), 9, false],
            'Team breakfast'                                        => [null, 3, true],
        ];
        $forms = [];
        foreach ($expected as $name => [$folderId, $numResponses, $open]) {
            $form = Forms_Controller_Form::getInstance()->getAll()->find(Forms_Model_Form::FLD_NAME, $name);
            $this->assertNotNull($form, $name);
            $forms[$name] = $form;
            $containerId = $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID);
            if ($folderId) {
                $this->assertSame($folderId, $containerId, $name);
            } else {
                $container = Tinebase_Container::getInstance()->getContainerById($containerId);
                $this->assertSame(Tinebase_Model_Container::TYPE_PERSONAL, $container->type, $name);
                $this->assertSame($sclever->getId(), $container->owner_id, $name);
            }
            $this->assertCount($numResponses, $this->_getResponses($form), $name);
            $this->assertSame($open, $form->isOpen(), $name);
        }

        // sclever edits the forms of the events, the other personas only read them
        foreach (['sclever' => true, 'pwulf' => false, 'jsmith' => false] as $persona => $mayEdit) {
            $accountId = $this->_personas[$persona]->getId();
            $this->assertTrue(Tinebase_Container::getInstance()->hasGrant(
                $accountId,
                $events,
                Tinebase_Model_Grants::GRANT_READ
            ), $persona);
            $this->assertSame($mayEdit, Tinebase_Container::getInstance()->hasGrant(
                $accountId,
                $events,
                Tinebase_Model_Grants::GRANT_EDIT
            ), $persona);
        }

        $this->_assertSummerParty($forms['Summer party ' . $nextYear]);
        $this->_assertFirstAidCourse($forms['First aid course']);
    }

    protected function _assertSummerParty(Forms_Model_Form $form): void
    {
        $responses = $this->_getResponses($form);
        $anonymous = Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS);
        $this->assertCount(3, $responses->filter(
            fn(Forms_Model_FormResponse $response) => $response->getIdFromProperty('created_by') === $anonymous->getId()
        ));
        foreach (['pwulf', 'sclever', 'jsmith', 'jmcblack', 'rwright'] as $persona) {
            $this->assertCount(1, $responses->filter(
                fn(Forms_Model_FormResponse $response) => $response->getIdFromProperty('created_by')
                    === $this->_personas[$persona]->getId()
            ), $persona);
        }

        // the boat trip is booked out
        $form = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());
        $boat = null;
        foreach ($form->{Forms_Model_Form::FLD_ITEMS} as $item) {
            $boat ??= $item->{Forms_Model_FormItem::FLD_CHOICES}?->find(
                fn(Forms_Model_Choice $choice) => 'Boat trip' === Forms_Controller::getLocalizedText(
                    $choice->{Forms_Model_Choice::FLD_LABEL},
                    'en'
                ),
                null
            );
        }
        $this->assertNotNull($boat);
        $this->assertSame(4, (int)$boat->{Forms_Model_Choice::FLD_TOTAL_PLACES});
        $this->assertSame(4, (int)$boat->{Forms_Model_Choice::FLD_BOOKED_PLACES});
    }

    protected function _assertFirstAidCourse(Forms_Model_Form $form): void
    {
        // the file to acknowledge is stored with the form
        $form = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());
        $notes = $form->{Forms_Model_Form::FLD_ITEMS}->find(
            Forms_Model_FormItem::FLD_TYPE,
            Forms_Model_FormItem::TYPE_FILE_ACK
        );
        $nodeId = $notes->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID] ?? null;
        $this->assertNotEmpty($nodeId);
        $this->assertTrue(Forms_Controller_Form::getInstance()->referencesNode($form->getId(), $nodeId));

        // the certificate uploaded by jsmith (answered in English)
        $response = $this->_getResponses($form)->find(
            fn(Forms_Model_FormResponse $response) => $response->getIdFromProperty('created_by')
                === $this->_personas['jsmith']->getId(),
            null
        );
        $this->assertNotNull($response);
        $this->assertSame('en', $response->{Forms_Model_FormResponse::FLD_LANGUAGE});
        $upload = $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn(Forms_Model_Answer $answer) => !empty($answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID}),
            null
        );
        $this->assertNotNull($upload);
        $this->assertSame('First aid certificate John Smith.txt', $upload->{Forms_Model_Answer::FLD_VALUE_LABEL});
        $this->assertTrue(Forms_Controller_FormResponse::getInstance()->referencesNode(
            $response,
            $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID}
        ));
    }

    protected function _getResponses(Forms_Model_Form $form): Tinebase_Record_RecordSet
    {
        $responses = Forms_Controller_FormResponse::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                ['field' => Forms_Model_FormResponse::FLD_FORM_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ])
        );
        Tinebase_Record_Expander::expandRecords($responses);
        return $responses;
    }
}
