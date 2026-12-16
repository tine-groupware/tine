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
 * the delegated acl of the models of Forms (delegated acl of Tinebase, see Forms_Controller_AclTrait): every record
 * has the grants of its form - of its folder (forms of the app) or of its owner record, on every access path
 *
 * @package     Forms
 * @subpackage  Test
 */
class Forms_Controller_AclTest extends TestCase
{
    use Forms_AppFormTestTrait;
    use Forms_OwnerModelTestTrait;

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
        $this->_ids = [];
    }

    protected function tearDown(): void
    {
        $this->_resetOwnerModels();
        Tinebase_Core::setUser($this->_originalTestUser);
        parent::tearDown();
    }

    /**
     * no grant: nothing via search, getMultiple, get, autoComplete, updateMultipleRecords - the read grant reads, the
     * edit grant changes, the delete grant deletes
     */
    public function testRecordsOfAFormOfTheAppHaveTheGrantsOfItsFolder(): void
    {
        $nobody = $this->_createTestUser();
        $reader = $this->_createTestUser();
        $editor = $this->_createTestUser();
        $container = $this->_getSharedFormContainer($reader, [Tinebase_Model_Grants::GRANT_READ => true]);
        $this->_addGrants($container, $editor, [
            Tinebase_Model_Grants::GRANT_READ => true,
            Tinebase_Model_Grants::GRANT_EDIT => true,
        ]);
        $name = 'acl-' . Tinebase_Record_Abstract::generateUID(8);
        $form = $this->_createAppForm($container->getId(), [Forms_Model_Form::FLD_NAME => $name]);
        $response = $this->_createAppResponse($form, $name);
        $ids = $this->_getRecordIds($form, $response);

        Tinebase_Core::setUser($nobody);
        $this->_assertAccess($ids, false, 'no grant');
        self::assertSame(0, $this->_autoComplete('Form', Forms_Model_Form::FLD_NAME, $name));
        self::assertSame(0, $this->_autoComplete('Answer', Forms_Model_Answer::FLD_VALUE_TEXT, $name));
        $this->_updateAnswerTexts($ids, 'changed by nobody');

        Tinebase_Core::setUser($reader);
        $this->_assertAccess($ids, true, 'read grant');
        self::assertSame(1, $this->_autoComplete('Form', Forms_Model_Form::FLD_NAME, $name));
        self::assertSame(1, $this->_autoComplete('Answer', Forms_Model_Answer::FLD_VALUE_TEXT, $name));
        $this->_updateAnswerTexts($ids, 'changed by reader');
        $this->_assertDenied([
            'update response'   => fn() => $this->_changeLanguage($response->getId()),
            'delete response'   => fn() => Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]),
            'update item'       => fn() => $this->_updateFirst(Forms_Model_FormItem::class, $ids),
        ]);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertSame([$name], $this->_getAnswerTexts($response->getId()));

        Tinebase_Core::setUser($editor);
        $this->_updateAnswerTexts($ids, 'changed by editor');
        $this->_changeLanguage($response->getId());
        $this->_assertDenied([
            'delete response'   => fn() => Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]),
        ]);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertSame(['changed by editor'], $this->_getAnswerTexts($response->getId()));

        // the test user has all grants of the folder
        Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]);
        self::assertSame(0, Forms_Controller_FormResponse::getInstance()->getMultiple([$response->getId()])->count());
    }

    /**
     * the forms of an owner, their questions, options, responses and answers have the grants of the owner record (a
     * contact in an address book here) - nobody gets them while the owner model isn't available (no owner app added
     * it to the owner models of the forms)
     */
    public function testRecordsOfAFormOfAnOwnerHaveTheGrantsOfTheOwner(): void
    {
        $nobody = $this->_createTestUser();
        $reader = $this->_createTestUser();
        $editor = $this->_createTestUser();
        $readGrants = [Tinebase_Model_Grants::GRANT_READ => true];
        $editGrants = $readGrants + [Tinebase_Model_Grants::GRANT_EDIT => true];
        $allGrants = $editGrants + [
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_DELETE => true,
        ];
        $owner = $this->_createOwnerContact([[$reader, $readGrants], [$editor, $editGrants]]);
        // all grants of another owner record: nothing of this form
        $otherOwner = $this->_createOwnerContact([[$nobody, $allGrants], [$reader, $allGrants], [$editor, $allGrants]]);

        $form = $this->_createOwnerForm(Addressbook_Model_Contact::class, $owner->getId());
        $response = $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->create(
            new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => 'Forms_Test_Owner',
                Forms_Model_FormResponse::FLD_OWNER_ID      => 'test-owner-response',
                Forms_Model_FormResponse::FLD_LANGUAGE      => 'de',
                Forms_Model_FormResponse::FLD_ANSWERS       => $this->_getAnswersData('Anna'),
            ])
        ));
        $form = $this->_asOwner(fn() => Forms_Controller_Form::getInstance()->getExpandedForm($form->getId()));
        $response = $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->get($response->getId()));
        $ids = $this->_getRecordIds($form, $response);

        Tinebase_Core::setUser($reader);
        $this->_assertAccess($ids, false, 'owner model not available');

        $this->_addOwnerModel(Addressbook_Model_Contact::class);
        Tinebase_Core::setUser($nobody);
        $this->_assertAccess($ids, false, 'grant of another owner record only');
        $this->_updateAnswerTexts($ids, 'changed by nobody');

        Tinebase_Core::setUser($reader);
        $this->_assertAccess($ids, true, 'read grant of the owner record');
        $this->_updateAnswerTexts($ids, 'changed by reader');
        $this->_assertDenied([
            'update response'   => fn() => $this->_changeLanguage($response->getId()),
            'update form'       => fn() => $this->_updateFirst(Forms_Model_Form::class, $ids),
            'delete response'   => fn() => Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]),
            // the owner never changes: a client can't move the form to an owner whose grants it has
            'move form'         => fn() => $this->_moveForm($form->getId(), $otherOwner->getId()),
        ]);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertSame(['Anna'], $this->_getAnswerTexts($response->getId()));

        Tinebase_Core::setUser($editor);
        $this->_updateAnswerTexts($ids, 'changed by editor');
        $this->_changeLanguage($response->getId());
        $this->_updateFirst(Forms_Model_Form::class, $ids);
        $this->_moveForm($form->getId(), $otherOwner->getId());
        $this->_assertDenied([
            'delete response'   => fn() => Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]),
        ]);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertSame(['changed by editor'], $this->_getAnswerTexts($response->getId()));
        $stored = $this->_asOwner(fn() => Forms_Controller_Form::getInstance()->get($form->getId()));
        self::assertSame($owner->getId(), $stored->getIdFromProperty(Forms_Model_Form::FLD_OWNER_ID));
        self::assertSame(Addressbook_Model_Contact::class, $stored->{Forms_Model_Form::FLD_OWNER_MODEL});

        // the test user has all grants of the address book
        Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]);
        self::assertSame(0, Forms_Controller_FormResponse::getInstance()->getMultiple([$response->getId()])->count());
    }

    /**
     * copy() has the grants of the user: the read grant of the form (folder or owner record), the add grant of the
     * folder to save the copy - the owners copy their forms with copyForm() (they checked the access), copy() never
     * saves a copy of the form of an owner
     */
    public function testCopyHasTheGrantsOfTheUser(): void
    {
        $nobody = $this->_createTestUser();
        $reader = $this->_createTestUser();
        $readGrants = [Tinebase_Model_Grants::GRANT_READ => true];
        $container = $this->_getSharedFormContainer($reader, $readGrants);
        $name = 'copy-' . Tinebase_Record_Abstract::generateUID(8);
        $form = $this->_createAppForm($container->getId(), [Forms_Model_Form::FLD_NAME => $name]);
        $controller = Forms_Controller_Form::getInstance();

        Tinebase_Core::setUser($nobody);
        $this->_assertDenied([
            'copy without the read grant' => fn() => $controller->copy($form->getId(), false),
        ]);

        Tinebase_Core::setUser($reader);
        /** @var Forms_Model_Form $copy */
        $copy = $controller->copy($form->getId(), false);
        self::assertSame($name, $copy->{Forms_Model_Form::FLD_NAME});
        self::assertCount(
            $form->{Forms_Model_Form::FLD_ITEMS}->count(),
            $copy->{Forms_Model_Form::FLD_ITEMS},
            'the copy has the questions'
        );
        $this->_assertDenied([
            'save the copy without the add grant' => fn() => $controller->copy($form->getId(), true),
        ]);

        // the form of an owner: the read grant of the owner record - the owner copies it without the grants of the user
        Tinebase_Core::setUser($this->_originalTestUser);
        $owner = $this->_createOwnerContact([[$reader, $readGrants]]);
        $ownerForm = $this->_createOwnerForm(Addressbook_Model_Contact::class, $owner->getId());
        $this->_addOwnerModel(Addressbook_Model_Contact::class);

        Tinebase_Core::setUser($nobody);
        $this->_assertDenied([
            'copy of the form of an owner without its grant' => fn() => $controller->copy($ownerForm->getId(), false),
        ]);
        $ownerCopy = $controller->copyForm($ownerForm->getId(), Addressbook_Model_Contact::class, $owner->getId());
        self::assertNotSame($ownerForm->getId(), $ownerCopy->getId());
        self::assertSame($owner->getId(), $ownerCopy->getIdFromProperty(Forms_Model_Form::FLD_OWNER_ID));

        Tinebase_Core::setUser($reader);
        self::assertCount(
            $form->{Forms_Model_Form::FLD_ITEMS}->count(),
            $controller->copy($ownerForm->getId(), false)->{Forms_Model_Form::FLD_ITEMS},
            'read grant of the owner record'
        );

        // a saved copy would be a second form of the same owner - also with all grants of the owner record
        Tinebase_Core::setUser($this->_originalTestUser);
        $this->_assertDenied([
            'save a copy of the form of an owner' => fn() => $controller->copy($ownerForm->getId(), true),
        ]);
    }

    /**
     * the filter option ignoreAcl and the access checks switched off find everything (trusted code)
     */
    public function testTrustedCodeFindsEverything(): void
    {
        $form = $this->_createOwnerForm();
        $search = fn(array $options = []) => Forms_Controller_FormItem::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormItem::class, [
                ['field' => Forms_Model_FormItem::FLD_FORM_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ], _options: $options),
            _onlyIds: true
        );

        $all = $search([Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true]);
        self::assertNotEmpty($all);
        self::assertCount(0, $search());
        self::assertEqualsCanonicalizing($all, $this->_asOwner(fn() => $search()));
    }

    /**
     * a record never moves to another form, question, option or response - not even for a user with all grants of
     * both forms, neither via updateMultipleRecords nor via an update of its controller: the refId guard of Tinebase
     * refuses it for the isParent fields, Forms_Controller_FormResponse for the form of a response
     */
    public function testRecordsNeverMoveToAnotherParent(): void
    {
        $container = $this->_getSharedFormContainer(Tinebase_Core::getUser(), []);
        $form = $this->_createAppForm($container->getId());
        $ids = $this->_getRecordIds($form, $this->_createAppResponse($form));
        $otherForm = $this->_createAppForm($container->getId());
        $otherIds = $this->_getRecordIds($otherForm, $this->_createAppResponse($otherForm));

        $parents = [
            Forms_Model_FormItem::class             => [Forms_Model_FormItem::FLD_FORM_ID, Forms_Model_Form::class],
            Forms_Model_Choice::class               => [Forms_Model_Choice::FLD_ITEM_ID, Forms_Model_FormItem::class],
            Forms_Model_FormItemLocalization::class => [
                Tinebase_Record_PropertyLocalization::FLD_RECORD_ID,
                Forms_Model_FormItem::class,
            ],
            Forms_Model_ChoiceLocalization::class   => [
                Tinebase_Record_PropertyLocalization::FLD_RECORD_ID,
                Forms_Model_Choice::class,
            ],
            Forms_Model_FormResponse::class         => [
                Forms_Model_FormResponse::FLD_FORM_ID,
                Forms_Model_Form::class,
            ],
            Forms_Model_Answer::class               => [
                Forms_Model_Answer::FLD_RESPONSE_ID,
                Forms_Model_FormResponse::class,
            ],
        ];
        foreach ($parents as $model => [$field, $parentModel]) {
            $id = $ids[$model][0];
            $otherParentId = $otherIds[$parentModel][0];
            $controller = Tinebase_Core::getApplicationInstance($model, '', true);
            $parentId = $controller->get($id)->getIdFromProperty($field);
            $calls = [
                'updateMultipleRecords ' . $model => fn() => (new Tinebase_Frontend_Json())->updateMultipleRecords(
                    Forms_Config::APP_NAME,
                    $model::MODEL_NAME_PART,
                    [['name' => $field, 'value' => $otherParentId]],
                    [['field' => 'id', 'operator' => 'equals', 'value' => $id]]
                ),
                'update ' . $model => function () use ($controller, $id, $field, $otherParentId) {
                    $record = $controller->get($id);
                    $record->{$field} = $otherParentId;
                    $controller->update($record);
                },
            ];

            foreach ($calls as $label => $call) {
                try {
                    $call();
                    self::fail($label . ': moved to another parent');
                } catch (Tinebase_Exception_AccessDenied $e) {
                    // the form of a response (not a dependent record of the form)
                    self::assertSame(Forms_Model_FormResponse::class, $model, $label . ': ' . $e->getMessage());
                } catch (Tinebase_Exception_UnexpectedValue $e) {
                    // the refId guard of Tinebase (isParent)
                    self::assertSame('refId mismatch', $e->getMessage(), $label);
                }
            }
            self::assertSame($parentId, $controller->get($id)->getIdFromProperty($field), $model);
        }
    }

    /**
     * ids of all records of the form and the response per model
     *
     * @return array<string, string[]>
     */
    protected function _getRecordIds(Forms_Model_Form $form, Forms_Model_FormResponse $response): array
    {
        $itemIds = $form->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds();
        $choiceIds = [];
        foreach ($form->{Forms_Model_Form::FLD_ITEMS} as $item) {
            foreach ($item->{Forms_Model_FormItem::FLD_CHOICES} ?? [] as $choice) {
                $choiceIds[] = $choice->getId();
            }
        }
        $localizationIds = fn(string $model, array $recordIds) => $this->_asOwner(
            fn() => Tinebase_Core::getApplicationInstance($model, '', true)->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel($model, [
                    ['field' => Tinebase_Record_PropertyLocalization::FLD_RECORD_ID, 'operator' => 'in',
                        'value' => $recordIds],
                ]),
                _onlyIds: true
            )
        );
        Tinebase_Record_Expander::expandRecord($response);
        $answers = $response->{Forms_Model_FormResponse::FLD_ANSWERS};

        return [
            Forms_Model_Form::class                 => [$form->getId()],
            Forms_Model_FormItem::class             => $itemIds,
            Forms_Model_FormItemLocalization::class => $localizationIds(
                Forms_Model_FormItemLocalization::class,
                $itemIds
            ),
            Forms_Model_Choice::class               => $choiceIds,
            Forms_Model_ChoiceLocalization::class   => $localizationIds(
                Forms_Model_ChoiceLocalization::class,
                $choiceIds
            ),
            Forms_Model_FormResponse::class         => [$response->getId()],
            Forms_Model_Answer::class               => $answers->getArrayOfIds(),
        ];
    }

    /**
     * @param array<string, string[]> $idsByModel
     */
    protected function _assertAccess(array $idsByModel, bool $expected, string $who): void
    {
        foreach ($idsByModel as $model => $ids) {
            self::assertNotEmpty($ids, $model);
            $controller = Tinebase_Core::getApplicationInstance($model, '', true);
            $found = $controller->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel($model, [
                    ['field' => 'id', 'operator' => 'in', 'value' => $ids],
                ]),
                _onlyIds: true
            );
            self::assertCount($expected ? count($ids) : 0, $found, $who . ': search ' . $model);
            self::assertCount($expected ? count($ids) : 0, $controller->getMultiple($ids), $who . ': getMultiple '
                . $model);
            try {
                $controller->get($ids[0]);
                self::assertTrue($expected, $who . ': get ' . $model);
            } catch (Tinebase_Exception_AccessDenied | Tinebase_Exception_NotFound $e) {
                self::assertFalse($expected, $who . ': get ' . $model . ': ' . $e->getMessage());
            }
        }
    }

    protected function _autoComplete(string $modelPart, string $property, string $startsWith): int
    {
        return (int)(new Tinebase_Frontend_Json())->autoComplete(
            Forms_Config::APP_NAME,
            $modelPart,
            $property,
            $startsWith
        )['totalcount'];
    }

    /**
     * the generic updateMultipleRecords of the client: the answers with text get $text (if the user may change them -
     * records the user may only read are refused)
     *
     * @param array<string, string[]> $ids
     */
    protected function _updateAnswerTexts(array $ids, string $text): void
    {
        try {
            $this->_updateMultipleAnswers($ids, $text);
        } catch (Tinebase_Exception_AccessDenied $e) {
            // read grant only
        }
    }

    /**
     * @param array<string, string[]> $ids
     */
    protected function _updateMultipleAnswers(array $ids, string $text): void
    {
        (new Tinebase_Frontend_Json())->updateMultipleRecords(
            Forms_Config::APP_NAME,
            'Answer',
            [['name' => Forms_Model_Answer::FLD_VALUE_TEXT, 'value' => $text]],
            [
                ['field' => 'id', 'operator' => 'in', 'value' => $ids[Forms_Model_Answer::class]],
                ['field' => Forms_Model_Answer::FLD_VALUE_TEXT, 'operator' => 'notnull', 'value' => true],
            ]
        );
    }

    /**
     * @return string[] the texts of the answers of the response
     */
    protected function _getAnswerTexts(string $responseId): array
    {
        return array_values(array_filter($this->_asOwner(fn() => Forms_Controller_Answer::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [
                ['field' => Forms_Model_Answer::FLD_RESPONSE_ID, 'operator' => 'equals', 'value' => $responseId],
            ])
        ))->{Forms_Model_Answer::FLD_VALUE_TEXT}));
    }

    protected function _changeLanguage(string $responseId): void
    {
        $controller = Forms_Controller_FormResponse::getInstance();
        $response = $controller->get($responseId);
        $response->{Forms_Model_FormResponse::FLD_LANGUAGE} =
            'de' === $response->{Forms_Model_FormResponse::FLD_LANGUAGE} ? 'en' : 'de';
        $controller->update($response);
    }

    /**
     * updates the first record of the model with the controller (no changes)
     *
     * @param array<string, string[]> $ids
     */
    protected function _updateFirst(string $model, array $ids): void
    {
        $controller = Tinebase_Core::getApplicationInstance($model, '', true);
        $record = $controller->get($ids[$model][0]);
        $controller->update($record);
    }

    /**
     * @param array<string, bool> $grants
     */
    protected function _addGrants(Tinebase_Model_Container $container, Tinebase_Model_User $user, array $grants): void
    {
        $current = Tinebase_Container::getInstance()->getGrantsOfContainer($container, true);
        $grantClass = $container->getGrantClass();
        $current->addRecord(new $grantClass(['account_id' => $user->getId(), 'account_type' => 'user'] + $grants));
        Tinebase_Container::getInstance()->setGrants($container, $current, true);
    }

    /**
     * tries to move the form to another owner record (the owner is kept, see Forms_Controller_Form::_updateACLCheck())
     */
    protected function _moveForm(string $formId, string $ownerId): void
    {
        $form = Forms_Controller_Form::getInstance()->get($formId);
        $form->{Forms_Model_Form::FLD_OWNER_ID} = $ownerId;
        Forms_Controller_Form::getInstance()->update($form);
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
}
