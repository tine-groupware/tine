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
 * tests of the json api of Forms: forms of the app (container grants), never forms of owners
 *
 * @package     Forms
 * @subpackage  Test
 */
class Forms_Frontend_JsonTest extends TestCase
{
    use Forms_AppFormTestTrait;
    use GetProtectedMethodTrait;
    use Forms_OwnerModelTestTrait;

    protected Forms_Frontend_Json $_json;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::_setUpOwnerModels();
    }

    public static function tearDownAfterClass(): void
    {
        self::_tearDownOwnerModels();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $this->_json = new Forms_Frontend_Json();
        $this->_ids = [];
    }

    protected function tearDown(): void
    {
        $this->_resetOwnerModels();
        parent::tearDown();
    }

    public function testSaveAndGetFormInPersonalContainer(): void
    {
        $container = $this->_getPersonalContainer(Forms_Model_Form::class);
        $data = $this->_getAppFormData($container->getId(), [Forms_Model_Form::FLD_IS_PUBLIC => true]);

        $saved = $this->_json->saveForm($data);
        self::assertSame($data[Forms_Model_Form::FLD_NAME], $saved[Forms_Model_Form::FLD_NAME]);
        self::assertSame($container->getId(), $this->_getContainerId($saved));
        self::assertTrue((bool)$saved[Forms_Model_Form::FLD_IS_PUBLIC]);
        self::assertEmpty($saved[Forms_Model_Form::FLD_OWNER_MODEL] ?? null);

        $form = $this->_json->getForm($saved['id']);
        self::assertSame('a form of the test', $form[Forms_Model_Form::FLD_DESCRIPTION]);
        self::assertCount(3, $form[Forms_Model_Form::FLD_ITEMS]);
        $items = array_column($form[Forms_Model_Form::FLD_ITEMS], null, 'id');
        self::assertCount(2, $items[$this->_ids['room']][Forms_Model_FormItem::FLD_CHOICES]);
        $rule = $items[$this->_ids['car']][Forms_Model_FormItem::FLD_RULES][0];
        self::assertSame($this->_ids['room'], $rule[Forms_Model_Rule::FLD_ITEM_ID]);
        self::assertSame($this->_ids['double'], $rule[Forms_Model_Rule::FLD_CHOICE_ID]);
        self::assertContains(
            'Zimmer',
            array_column($items[$this->_ids['room']][Forms_Model_FormItem::FLD_LABEL], 'text')
        );

        // an owner sent by the client is ignored
        $form[Forms_Model_Form::FLD_OWNER_MODEL] = 'Forms_Test_Owner';
        $form[Forms_Model_Form::FLD_OWNER_ID] = 'test-owner';
        $form[Forms_Model_Form::FLD_NAME] = 'changed';
        $updated = $this->_json->saveForm($form);
        self::assertSame('changed', $updated[Forms_Model_Form::FLD_NAME]);
        self::assertEmpty($updated[Forms_Model_Form::FLD_OWNER_MODEL] ?? null);
        self::assertSame($container->getId(), $this->_getContainerId($updated));
    }

    /**
     * the users who get the emails on responses: the client sends them as it shows them (the users), stored are their
     * ids (each once), the dialog gets the users again
     */
    public function testNotificationRecipients(): void
    {
        $data = $this->_getAppFormData($this->_getPersonalContainer(Forms_Model_Form::class)->getId());
        $sclever = $this->_personas['sclever'];
        $pwulf = $this->_personas['pwulf'];
        $userId = Tinebase_Core::getUser()->getId();
        $field = Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID;
        // the user picker of the dialog picks the contact of the user: pwulf only so
        $pwulfContact = Addressbook_Controller_Contact::getInstance()->getContactByUserId($pwulf->getId(), true);
        $data[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS] = [
            [$field => $pwulfContact->toArray()],
            [$field => $sclever->getId()],
            [$field => Tinebase_Core::getUser()->toArray()],
            // twice: once
            [$field => $sclever->getId()],
            [$field => ''],
        ];

        $saved = $this->_json->saveForm($data);
        $recipients = $saved[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS];
        self::assertSame(
            [$pwulf->getId(), $sclever->getId(), $userId],
            array_map(fn(array $recipient) => $recipient[$field]['accountId'], $recipients)
        );
        self::assertSame($pwulf->accountDisplayName, $recipients[0][$field]['accountDisplayName']);

        // saved again as the dialog has it, without the test user (the questions are not sent: not changed)
        array_pop($saved[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS]);
        $saved[Forms_Model_Form::FLD_ITEMS] = null;
        $this->_json->saveForm($saved);
        $stored = Forms_Controller_Form::getInstance()->get($saved['id']);
        self::assertSame(
            [$pwulf->getId(), $sclever->getId()],
            $stored->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS}->{$field}
        );
        // the history names the removed user
        $notes = Tinebase_Notes::getInstance()->getNotesOfRecord(Forms_Model_Form::class, $saved['id'], 'Sql', false);
        self::assertStringContainsString(
            Tinebase_Core::getUser()->accountDisplayName,
            implode("\n", $notes->note),
            'notes: ' . print_r($notes->note, true)
        );

        // forms of owners have none: the owner notifies itself
        $ownerForm = new Forms_Model_Form([
            Forms_Model_Form::FLD_OWNER_MODEL               => 'Forms_Test_Owner',
            Forms_Model_Form::FLD_OWNER_ID                  => 'test-owner',
            Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS   => [
                [Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID => $sclever->getId()],
            ],
        ]);
        $controller = Forms_Controller_Form::getInstance();
        $this->getProtectedMethod($controller, '_prepareNotificationRecipients')->invoke($controller, $ownerForm);
        self::assertNull($ownerForm->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS});
    }

    /**
     * a recipient removed in the dialog stays removed when another save changed the form in the meantime: the
     * recipients have ids (the ids of the users), so the other save didn't change them and the merge of the saves keeps
     * the list of the dialog
     */
    public function testNotificationRecipientsOfConcurrentSaves(): void
    {
        $data = $this->_getAppFormData($this->_getPersonalContainer(Forms_Model_Form::class)->getId());
        $scleverId = $this->_personas['sclever']->getId();
        $userId = Tinebase_Core::getUser()->getId();
        $data[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS] = [
            [Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID => $scleverId],
            [Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID => $userId],
        ];
        // the dialog of the form
        $dialog = $this->_json->saveForm($data);
        self::assertSame(
            [$scleverId, $userId],
            array_column($dialog[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS], 'id')
        );

        // another save in the meantime: a new name
        $controller = Forms_Controller_Form::getInstance();
        $form = $controller->get($dialog['id']);
        $form->{Forms_Model_Form::FLD_NAME} = 'renamed in the meantime';
        $controller->update($form);

        // the dialog removes sclever
        array_shift($dialog[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS]);
        $dialog[Forms_Model_Form::FLD_ITEMS] = null;
        $this->_json->saveForm($dialog);

        $stored = $controller->get($dialog['id']);
        self::assertSame('renamed in the meantime', $stored->{Forms_Model_Form::FLD_NAME});
        $recipients = $stored->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS};
        self::assertSame([$userId], $recipients->{Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID});
    }

    /**
     * the recipients have no filter: the default one of a records field needs a controller of the recipients (the
     * grid would offer it, and the search would fail)
     */
    public function testNoFilterOfNotificationRecipients(): void
    {
        $filterModel = Forms_Model_Form::getConfiguration()->getFilterModel()['_filterModel'];
        self::assertArrayNotHasKey(Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS, $filterModel);
        self::assertArrayHasKey(Forms_Model_Form::FLD_NAME, $filterModel);
    }

    public function testSearchFindsAppFormsOnly(): void
    {
        $appForm = $this->_createAppForm();
        $ownerForm = $this->_createOwnerForm();
        // same name: the query matches both
        Tinebase_Core::getDb()->update(
            SQL_TABLE_PREFIX . Forms_Model_Form::TABLE_NAME,
            [Forms_Model_Form::FLD_NAME => $appForm->{Forms_Model_Form::FLD_NAME}],
            Tinebase_Core::getDb()->quoteInto('id = ?', $ownerForm->getId())
        );

        $filter = [['field' => 'query', 'operator' => 'contains', 'value' => $appForm->{Forms_Model_Form::FLD_NAME}]];
        $result = $this->_json->searchForms($filter, []);
        self::assertSame([$appForm->getId()], array_column($result['results'], 'id'));
        self::assertEquals(1, $result['totalcount']);
        $count = $this->_json->countForms($filter);
        self::assertEquals(1, is_array($count) ? ($count['totalcount'] ?? $count['count'] ?? null) : $count);

        // all forms: no owner form
        $result = $this->_json->searchForms([], []);
        $ids = array_column($result['results'], 'id');
        self::assertContains($appForm->getId(), $ids);
        self::assertNotContains($ownerForm->getId(), $ids);
    }

    /**
     * the client reads its filter from the result (the folder selected in the tree, the rows of the filter toolbar,
     * see Tine.widgets.grid.FilterPanel::setValue()): it gets its filter back on the root level - the restriction to
     * the forms of the app goes next to it, and applies to an OR group of the client as well
     */
    public function testSearchReturnsTheFilterOfTheClient(): void
    {
        $appForm = $this->_createAppForm();
        $sharedForm = $this->_createAppForm($this->_getSharedFormContainer('sclever', [])->getId());
        $ownerForm = $this->_createOwnerForm();
        $personalPath = '/personal/' . Tinebase_Core::getUser()->getId();

        // the filter of the grid: the OR group of the filter panel, the folder of the tree in its AND group
        $filter = [[
            'condition' => 'OR',
            'filters'   => [[
                'condition' => 'AND',
                'filters'   => [['field' => 'container_id', 'operator' => 'in', 'value' => [['path' => $personalPath]]]],
            ], [
                // an alternative of the client doesn't get forms of owners either
                'condition' => 'AND',
                'filters'   => [['field' => 'id', 'operator' => 'equals', 'value' => $ownerForm->getId()]],
            ]],
        ]];
        $result = $this->_json->searchForms($filter, []);

        $ids = array_column($result['results'], 'id');
        self::assertContains($appForm->getId(), $ids);
        self::assertNotContains($sharedForm->getId(), $ids);
        self::assertNotContains($ownerForm->getId(), $ids);

        // the tree and the filter toolbar find the OR group and the folder on the root level
        self::assertSame('OR', $result['filter'][0]['condition'] ?? null, print_r($result['filter'], true));
        $folderFilter = $result['filter'][0]['filters'][0]['filters'][0];
        self::assertSame('container_id', $folderFilter['field']);
        self::assertSame($personalPath, rtrim($folderFilter['value'][0]['path'], '/'));
    }

    /**
     * the forms of owners are read and written through their owner only: the json api refuses them - also for a user
     * with all grants of the owner record, whose grants the form has
     */
    public function testFormsOfOwnersAreDenied(): void
    {
        $ownerForm = $this->_createFormOfOwnerContact();
        // the delegated acl gives the form to the user (the grants of the owner record)
        self::assertSame($ownerForm->getId(), Forms_Controller_Form::getInstance()->get($ownerForm->getId())->getId());

        $calls = [
            'getForm'       => fn() => $this->_json->getForm($ownerForm->getId()),
            'saveForm'      => fn() => $this->_json->saveForm(
                ['name' => 'hijacked', 'container_id' => $this->_getPersonalContainer(Forms_Model_Form::class)->getId()]
                + $ownerForm->toArray()
            ),
            'deleteForms'   => fn() => $this->_json->deleteForms([$ownerForm->getId()]),
            'copyForm'      => fn() => $this->_json->copyForm($ownerForm->getId()),
            'searchFormResponses' => fn() => $this->_json->searchFormResponses($ownerForm->getId()),
            'getFormEvaluation'   => fn() => $this->_json->getFormEvaluation($ownerForm->getId()),
        ];
        foreach ($calls as $label => $call) {
            try {
                $call();
                self::fail($label . ': form of an owner accepted');
            } catch (Tinebase_Exception_NotFound $e) {
                // expected
            }
        }

        $stored = $this->_asOwner(fn() => Forms_Controller_Form::getInstance()->get($ownerForm->getId()));
        self::assertSame($ownerForm->{Forms_Model_Form::FLD_NAME}, $stored->{Forms_Model_Form::FLD_NAME});
        self::assertSame(Addressbook_Model_Contact::class, $stored->{Forms_Model_Form::FLD_OWNER_MODEL});
        self::assertEmpty($stored->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID));
    }

    public function testFormWithOwnerAndContainerIsRejected(): void
    {
        $data = $this->_getAppFormData($this->_getPersonalContainer(Forms_Model_Form::class)->getId(), [
            Forms_Model_Form::FLD_OWNER_MODEL   => 'Forms_Test_Owner',
            Forms_Model_Form::FLD_OWNER_ID      => 'test-owner',
        ]);
        try {
            // as owner: without the grants of the owner, the acl denies it already
            $this->_asOwner(fn() => Forms_Controller_Form::getInstance()->create(new Forms_Model_Form($data)));
            self::fail('form with owner and container accepted');
        } catch (Tinebase_Exception_Record_Validation $e) {
            self::assertStringContainsString('no container', $e->getMessage());
        }

        // an owner form can't be moved into a container
        $ownerForm = $this->_createOwnerForm();
        $ownerForm->{Forms_Model_Form::FLD_CONTAINER_ID} = $this->_getPersonalContainer(Forms_Model_Form::class)
            ->getId();
        try {
            $this->_asOwner(fn() => Forms_Controller_Form::getInstance()->update($ownerForm));
            self::fail('owner form moved into a container');
        } catch (Tinebase_Exception_Record_Validation $e) {
            self::assertStringContainsString('no container', $e->getMessage());
        }
    }

    public function testFormWithoutGrantIsDenied(): void
    {
        $form = $this->_createAppForm();
        $filter = [['field' => 'query', 'operator' => 'contains', 'value' => $form->{Forms_Model_Form::FLD_NAME}]];

        Tinebase_Core::setUser($this->_personas['sclever']);
        self::assertCount(0, $this->_json->searchForms($filter, [])['results']);
        foreach (
            [
                'getForm'       => fn() => $this->_json->getForm($form->getId()),
                'saveForm'      => fn() => $this->_json->saveForm(['name' => 'changed'] + $form->toArray()),
                'deleteForms'   => fn() => $this->_json->deleteForms([$form->getId()]),
                'copyForm'      => fn() => $this->_json->copyForm($form->getId()),
            ] as $label => $call
        ) {
            try {
                $call();
                self::fail($label . ': form without grant accepted');
            } catch (Tinebase_Exception_AccessDenied $e) {
                // expected
            }
        }
        Tinebase_Core::setUser($this->_originalTestUser);

        self::assertSame(
            $form->{Forms_Model_Form::FLD_NAME},
            Forms_Controller_Form::getInstance()->get($form->getId())->{Forms_Model_Form::FLD_NAME}
        );
    }

    public function testReadGrantOnly(): void
    {
        $container = $this->_getSharedFormContainer('sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        $form = $this->_createAppForm($container->getId());

        Tinebase_Core::setUser($this->_personas['sclever']);
        $filter = [['field' => 'query', 'operator' => 'contains', 'value' => $form->{Forms_Model_Form::FLD_NAME}]];
        self::assertSame([$form->getId()], array_column($this->_json->searchForms($filter, [])['results'], 'id'));
        $data = $this->_json->getForm($form->getId());
        self::assertSame($form->{Forms_Model_Form::FLD_NAME}, $data[Forms_Model_Form::FLD_NAME]);

        foreach (
            [
                'saveForm'      => fn() => $this->_json->saveForm(['name' => 'changed'] + $data),
                'deleteForms'   => fn() => $this->_json->deleteForms([$form->getId()]),
            ] as $label => $call
        ) {
            try {
                $call();
                self::fail($label . ': only read grant');
            } catch (Tinebase_Exception_AccessDenied $e) {
                // expected
            }
        }
    }

    /**
     * the responses (answers, uploaded files) are deleted with the form
     */
    public function testDeleteForm(): void
    {
        $form = $this->_createAppForm(null, [], true);
        $controller = Forms_Controller_FormResponse::getInstance();
        $response = $this->_asOwner(function () use ($controller, $form) {
            $response = $controller->create(new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => Forms_Model_Form::class,
                Forms_Model_FormResponse::FLD_OWNER_ID      => $form->getId(),
                Forms_Model_FormResponse::FLD_LANGUAGE      => 'de',
                Forms_Model_FormResponse::FLD_ANSWERS       => $this->_getAnswersData('Anna', 'single', [[
                    Forms_Model_Answer::FLD_ITEM_ID         => $this->_ids['upload'],
                    Forms_Model_Answer::FLD_VALUE_NODE_ID   => $this->_createTempFileId('passport.pdf'),
                ]]),
            ]));
            $response = $controller->get($response->getId());
            Tinebase_Record_Expander::expandRecord($response);
            return $response;
        });
        $nodeId = $response->{Forms_Model_FormResponse::FLD_ANSWERS}
            ->find(Forms_Model_Answer::FLD_ITEM_ID, $this->_ids['upload'])->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        self::assertNotEmpty($nodeId);
        Tinebase_FileSystem::getInstance()->get($nodeId);

        $this->_json->deleteForms([$form->getId()]);
        $gone = [
            'form'      => fn() => Forms_Controller_Form::getInstance()->get($form->getId()),
            'response'  => fn() => $this->_asOwner(fn() => $controller->get($response->getId())),
            'file'      => fn() => Tinebase_FileSystem::getInstance()->get($nodeId),
        ];
        foreach ($gone as $name => $get) {
            try {
                $get();
                self::fail($name . ' not deleted');
            } catch (Tinebase_Exception_NotFound $e) {
                // expected
            }
        }
    }

    public function testCopyForm(): void
    {
        $form = $this->_createAppForm();
        $copy = $this->_json->copyForm($form->getId());
        $this->_assertCopy($form, $copy);
        // not saved: a new form for the edit dialog
        self::assertEmpty($copy['id'] ?? null);
        self::assertSame(
            $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID),
            $this->_getContainerId($copy)
        );
        $filter = [['field' => 'query', 'operator' => 'contains', 'value' => $form->{Forms_Model_Form::FLD_NAME}]];
        self::assertCount(1, $this->_json->searchForms($filter, [])['results']);

        $copy = $this->_json->copyForm($form->getId(), true);
        $this->_assertCopy($form, $copy);
        $stored = Forms_Controller_Form::getInstance()->getExpandedForm($copy['id']);
        self::assertCount(3, $stored->{Forms_Model_Form::FLD_ITEMS});
        self::assertSame(
            $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID),
            $stored->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)
        );
        // the original is unchanged
        self::assertSame(
            [$this->_ids['name'], $this->_ids['room'], $this->_ids['car']],
            array_values(Forms_Controller_Form::getInstance()->getExpandedForm($form->getId())
                ->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds())
        );
    }

    protected function _assertCopy(Forms_Model_Form $form, array $copy): void
    {
        self::assertNotSame($form->getId(), $copy['id'] ?? null);
        self::assertSame($form->{Forms_Model_Form::FLD_NAME}, $copy[Forms_Model_Form::FLD_NAME]);
        $items = $copy[Forms_Model_Form::FLD_ITEMS];
        self::assertCount(3, $items);
        $oldIds = array_values($this->_ids);
        $byLabel = [];
        foreach ($items as $item) {
            self::assertNotContains($item['id'], $oldIds);
            $byLabel[Forms_Controller::getLocalizedText($item[Forms_Model_FormItem::FLD_LABEL], 'de')] = $item;
        }
        $room = $byLabel['Zimmer'];
        $choices = array_column(array_map(fn($choice) => [
            'id' => $choice['id'],
            'label' => Forms_Controller::getLocalizedText($choice[Forms_Model_Choice::FLD_LABEL], 'de'),
        ], $room[Forms_Model_FormItem::FLD_CHOICES]), 'id', 'label');
        self::assertNotContains($choices['Doppelzimmer'], $oldIds);
        $rule = $byLabel['Kennzeichen'][Forms_Model_FormItem::FLD_RULES][0];
        self::assertSame($room['id'], $rule[Forms_Model_Rule::FLD_ITEM_ID]);
        self::assertSame($choices['Doppelzimmer'], $rule[Forms_Model_Rule::FLD_CHOICE_ID]);
    }

    public function testResponsesWithGrants(): void
    {
        $form = $this->_createAppForm();
        $first = $this->_createAppResponse($form, 'Anna');
        $second = $this->_createAppResponse($form, 'Bob');

        $result = $this->_json->searchFormResponses($form->getId());
        self::assertEquals(2, $result['totalcount']);
        self::assertEqualsCanonicalizing(
            [$first->getId(), $second->getId()],
            array_column($result['results'], 'id')
        );

        // changing the answers is not validated (the required room may be removed)
        $data = array_column($result['results'], null, 'id')[$first->getId()];
        $data[Forms_Model_FormResponse::FLD_ANSWERS] = [[
            Forms_Model_Answer::FLD_ITEM_ID     => $this->_ids['name'],
            Forms_Model_Answer::FLD_VALUE_TEXT  => 'Anne',
        ]];
        $saved = $this->_json->saveFormResponse($data);
        self::assertCount(1, $saved[Forms_Model_FormResponse::FLD_ANSWERS]);
        self::assertSame('Anne', $saved[Forms_Model_FormResponse::FLD_ANSWERS][0][Forms_Model_Answer::FLD_VALUE_TEXT]);
        self::assertSame(Forms_Model_Form::class, $saved[Forms_Model_FormResponse::FLD_OWNER_MODEL]);
        self::assertTrue(Forms_Controller_FormResponse::getInstance()->doValidation(), 'validation is on again');

        $this->_json->deleteFormResponses([$second->getId()]);
        $result = $this->_json->searchFormResponses($form->getId());
        self::assertSame([$first->getId()], array_column($result['results'], 'id'));

        // the evaluation of the stored answers, in the language of the user (default: the language of the form)
        $evaluation = $this->_json->getFormEvaluation($form->getId(), 'en');
        self::assertSame(1, $evaluation['responses']);
        $items = array_column($evaluation['items'], null, 'item_id');
        self::assertSame('Room', $items[$this->_ids['room']]['label']);
        // the room was removed from the answers
        self::assertSame(0, $items[$this->_ids['room']]['answered']);
        self::assertSame([['label' => 'Anne', 'count' => 1, 'percent' => 100.0]], $items[$this->_ids['name']]['rows']);
        self::assertNotEmpty($this->_json->getFormEvaluation($form->getId())['language']);
    }

    /**
     * questions, options, their texts and answers never move to another form / question / response: Tinebase refuses
     * a dependent record with the id of a record of another form (e.g. of a public form) - "refId mismatch"
     */
    public function testRecordsOfOtherFormsAreNotTaken(): void
    {
        $other = $this->_createAppForm();
        $otherIds = $this->_ids;
        $otherResponse = $this->_createAppResponse($other);
        $otherLabelId = $other->{Forms_Model_Form::FLD_ITEMS}->getById($otherIds['name'])
            ->{Forms_Model_FormItem::FLD_LABEL}->getFirstRecord()->getId();
        $otherAnswerId = $otherResponse->{Forms_Model_FormResponse::FLD_ANSWERS}
            ->find(Forms_Model_Answer::FLD_ITEM_ID, $otherIds['name'])->getId();

        $containerId = $this->_getPersonalContainer(Forms_Model_Form::class)->getId();
        $own = $this->_json->saveForm($this->_getAppFormData($containerId));
        $ownIds = $this->_ids;
        $ownResponse = $this->_createAppResponse(Forms_Controller_Form::getInstance()->getExpandedForm($own['id']));
        $ownResponseData = $this->_json->searchFormResponses($own['id'])['results'][0];
        $label = [['language' => 'de', 'text' => 'Neu'], ['language' => 'en', 'text' => 'New']];

        $calls = [];
        // a question of the other form in a new form
        $data = $this->_getAppFormData($containerId);
        $data[Forms_Model_Form::FLD_ITEMS][0]['id'] = $otherIds['name'];
        $calls['question'] = fn() => $this->_json->saveForm($data);
        // an option of the other form in a question of the own form
        $calls['option'] = function () use ($own, $ownIds, $otherIds, $label) {
            $items = array_column($own[Forms_Model_Form::FLD_ITEMS], null, 'id');
            $items[$ownIds['room']][Forms_Model_FormItem::FLD_CHOICES][] = [
                'id'                            => $otherIds['double'],
                Forms_Model_Choice::FLD_SORTING => 3,
                Forms_Model_Choice::FLD_LABEL   => $label,
            ];
            $own[Forms_Model_Form::FLD_ITEMS] = array_values($items);
            return $this->_json->saveForm($own);
        };
        // a text of a question of the other form in a new question
        $calls['text'] = function () use ($own, $otherLabelId, $label) {
            $label[0]['id'] = $otherLabelId;
            $own[Forms_Model_Form::FLD_ITEMS][] = [
                Forms_Model_FormItem::FLD_SORTING   => 9,
                Forms_Model_FormItem::FLD_TYPE      => Forms_Model_FormItem::TYPE_SHORT_TEXT,
                Forms_Model_FormItem::FLD_LABEL     => $label,
            ];
            return $this->_json->saveForm($own);
        };
        // an answer of a response of the other form in a response of the own form (to a question without answer)
        $calls['answer'] = function () use ($ownResponseData, $ownIds, $otherAnswerId) {
            $ownResponseData[Forms_Model_FormResponse::FLD_ANSWERS] = [
                [Forms_Model_Answer::FLD_ITEM_ID => $ownIds['name'], Forms_Model_Answer::FLD_VALUE_TEXT => 'Bob'],
                [Forms_Model_Answer::FLD_ITEM_ID => $ownIds['room'],
                    Forms_Model_Answer::FLD_VALUE_CHOICES => [$ownIds['double']]],
                ['id' => $otherAnswerId, Forms_Model_Answer::FLD_ITEM_ID => $ownIds['car'],
                    Forms_Model_Answer::FLD_VALUE_TEXT => 'HH-AB 123'],
            ];
            return $this->_json->saveFormResponse($ownResponseData);
        };
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail($name . ' of the other form was taken');
            } catch (Tinebase_Exception_UnexpectedValue $e) {
                self::assertSame('refId mismatch', $e->getMessage(), $name);
            }
        }

        $stored = Forms_Controller_Form::getInstance()->getExpandedForm($other->getId());
        $items = $stored->{Forms_Model_Form::FLD_ITEMS};
        self::assertCount(3, $items);
        self::assertNotNull($items->getById($otherIds['name']));
        self::assertCount(2, $items->getById($otherIds['room'])->{Forms_Model_FormItem::FLD_CHOICES});
        self::assertCount(2, $items->getById($otherIds['name'])->{Forms_Model_FormItem::FLD_LABEL});
        $answers = $this->_asOwner(function () use ($otherResponse) {
            $response = Forms_Controller_FormResponse::getInstance()->get($otherResponse->getId());
            Tinebase_Record_Expander::expandRecord($response);
            return $response->{Forms_Model_FormResponse::FLD_ANSWERS};
        });
        self::assertNotNull($answers->getById($otherAnswerId));
        self::assertSame($ownResponse->getId(), $ownResponseData['id']);
    }

    public function testResponsesWithoutGrants(): void
    {
        $container = $this->_getSharedFormContainer('sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        $form = $this->_createAppForm($container->getId());
        $response = $this->_createAppResponse($form);
        $data = $this->_json->searchFormResponses($form->getId())['results'][0];

        // read grant: the responses and their evaluation can be read, not changed / deleted
        Tinebase_Core::setUser($this->_personas['sclever']);
        self::assertSame([$response->getId()], array_column(
            $this->_json->searchFormResponses($form->getId())['results'],
            'id'
        ));
        self::assertSame(1, $this->_json->getFormEvaluation($form->getId())['responses']);
        $this->_assertDenied([
            'saveFormResponse'      => fn() => $this->_json->saveFormResponse($data),
            'deleteFormResponses'   => fn() => $this->_json->deleteFormResponses([$response->getId()]),
        ]);

        // no grant at all
        Tinebase_Core::setUser($this->_personas['pwulf']);
        $this->_assertDenied([
            'searchFormResponses'   => fn() => $this->_json->searchFormResponses($form->getId()),
            'getFormEvaluation'     => fn() => $this->_json->getFormEvaluation($form->getId()),
            'saveFormResponse'      => fn() => $this->_json->saveFormResponse($data),
            'deleteFormResponses'   => fn() => $this->_json->deleteFormResponses([$response->getId()]),
        ]);
        Tinebase_Core::setUser($this->_originalTestUser);

        $stored = $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->get($response->getId()));
        Tinebase_Record_Expander::expandRecord($stored);
        self::assertCount(2, $stored->{Forms_Model_FormResponse::FLD_ANSWERS});
    }

    /**
     * read and edit grant of the folder (no admin): the answers of another user are changed - the response stays the
     * one of its sender, the change is logged with the user who made it; deleting needs the delete grant
     */
    public function testEditGrantChangesAnswersOfOthers(): void
    {
        $editor = $this->_createTestUser();
        $container = $this->_getSharedFormContainer($editor, [
            Tinebase_Model_Grants::GRANT_READ => true,
            Tinebase_Model_Grants::GRANT_EDIT => true,
        ]);
        $form = $this->_createAppForm($container->getId());
        $response = $this->_createAppResponse($form, 'Anna');

        Tinebase_Core::setUser($editor);
        try {
            $data = $this->_json->searchFormResponses($form->getId())['results'][0];
            $data[Forms_Model_FormResponse::FLD_ANSWERS] = $this->_getAnswersData('Anne');
            $saved = $this->_json->saveFormResponse($data);
            $this->_assertDenied([
                'deleteFormResponses'   => fn() => $this->_json->deleteFormResponses([$response->getId()]),
            ]);
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        $userId = fn($user) => is_array($user) ? $user['accountId'] : $user;
        $texts = array_column(
            $saved[Forms_Model_FormResponse::FLD_ANSWERS],
            Forms_Model_Answer::FLD_VALUE_TEXT,
            Forms_Model_Answer::FLD_ITEM_ID
        );
        self::assertSame('Anne', $texts[$this->_ids['name']] ?? null);
        self::assertSame($this->_originalTestUser->getId(), $userId($saved['created_by']));
        self::assertSame($editor->getId(), $userId($saved['last_modified_by']));
        self::assertNotNull($this->_asOwner(
            fn() => Forms_Controller_FormResponse::getInstance()->get($response->getId())
        ));
    }

    /**
     * the responses of the forms of owners are read and written through their owner only - also for a user with all
     * grants of the owner record
     */
    public function testResponsesOfOwnerFormsAreDenied(): void
    {
        $ownerForm = $this->_createFormOfOwnerContact();
        $response = $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->create(
            new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $ownerForm->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => 'Forms_Test_Owner',
                Forms_Model_FormResponse::FLD_OWNER_ID      => 'test-owner-response',
                Forms_Model_FormResponse::FLD_LANGUAGE      => 'de',
                Forms_Model_FormResponse::FLD_ANSWERS       => $this->_getAnswersData(),
            ])
        ));
        // the delegated acl gives the response to the user (the grants of the owner record)
        self::assertSame(1, Forms_Controller_FormResponse::getInstance()->getMultiple([$response->getId()])->count());
        foreach (
            [
                'saveFormResponse'      => fn() => $this->_json->saveFormResponse(['id' => $response->getId(),
                    Forms_Model_FormResponse::FLD_ANSWERS => []]),
                'deleteFormResponses'   => fn() => $this->_json->deleteFormResponses([$response->getId()]),
            ] as $label => $call
        ) {
            try {
                $call();
                self::fail($label . ': response of a form of an owner accepted');
            } catch (Tinebase_Exception_NotFound $e) {
                // expected
            }
        }
        self::assertNotNull($this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->get($response->getId())));
    }

    public function testRegistryData(): void
    {
        $registry = $this->_json->getRegistryData();
        self::assertArrayHasKey('itemTypes', $registry);
        self::assertSame(
            $this->_getPersonalContainer(Forms_Model_Form::class)->getId(),
            $registry['defaultFormContainer']['id'] ?? null
        );
    }

    public function testImportIsNotPossible(): void
    {
        $this->expectException(Tinebase_Exception_NotImplemented::class);
        $this->_json->importForms();
    }

    /**
     * @param array<string, callable> $calls
     */
    protected function _assertDenied(array $calls): void
    {
        foreach ($calls as $label => $call) {
            try {
                $call();
                self::fail($label . ': not denied');
            } catch (Tinebase_Exception_AccessDenied $e) {
                // expected
            }
        }
    }

    protected function _getContainerId(array $formData): ?string
    {
        $container = $formData[Forms_Model_Form::FLD_CONTAINER_ID] ?? null;
        return is_array($container) ? $container['id'] : $container;
    }
}
