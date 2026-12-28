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
 * tests of the models / controllers of forms and responses
 *
 * @package     Forms
 * @subpackage  Test
 */
class Forms_Controller_FormTest extends TestCase
{
    /** restores the access check of Forms (the tests use the services without an owner) */
    protected ?Closure $_restoreAcl = null;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
        $this->_restoreAcl = Forms_Controller::setAclChecks(false);
    }

    protected function tearDown(): void
    {
        if ($this->_restoreAcl) {
            ($this->_restoreAcl)();
            $this->_restoreAcl = null;
        }
        parent::tearDown();
    }

    public function testCreateFormWithLocalizedItemsAndChoices(): void
    {
        $form = $this->_createForm();

        $form = $this->_getExpandedForm($form->getId());
        self::assertSame('test-owner', $form->{Forms_Model_Form::FLD_OWNER_ID});
        self::assertCount(3, $form->{Forms_Model_Form::FLD_ITEMS});

        // items are sorted
        $items = $form->{Forms_Model_Form::FLD_ITEMS};
        self::assertSame(
            [Forms_Model_FormItem::TYPE_SECTION, Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
                Forms_Model_FormItem::TYPE_SHORT_TEXT],
            array_values($items->{Forms_Model_FormItem::FLD_TYPE})
        );

        $choiceItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SINGLE_CHOICE);
        self::assertTrue($choiceItem->hasChoices());
        self::assertTrue($choiceItem->expectsAnswer());
        self::assertFalse($this->_getItemByType($form, Forms_Model_FormItem::TYPE_SECTION)->expectsAnswer());

        // localized question
        $labels = $choiceItem->{Forms_Model_FormItem::FLD_LABEL};
        self::assertInstanceOf(Tinebase_Record_RecordSet::class, $labels);
        self::assertSame('Übernachtung?', $this->_getText($labels, 'de'));
        self::assertSame('Overnight stay?', $this->_getText($labels, 'en'));

        // choices with localized labels, sorted, price and places
        $choices = $choiceItem->{Forms_Model_FormItem::FLD_CHOICES};
        self::assertCount(2, $choices);
        $yes = $choices->getFirstRecord();
        self::assertSame('Ja', $this->_getText($yes->{Forms_Model_Choice::FLD_LABEL}, 'de'));
        self::assertEquals(25.5, $yes->{Forms_Model_Choice::FLD_PRICE});
        self::assertEquals(10, $yes->{Forms_Model_Choice::FLD_TOTAL_PLACES});
        self::assertSame(10, $yes->getAvailablePlaces());
        self::assertNull($choices->getLastRecord()->getAvailablePlaces(), 'no total places = unlimited');

        // rules (json)
        $textItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SHORT_TEXT);
        self::assertSame(Forms_Model_FormItem::VISIBILITY_IF, $textItem->{Forms_Model_FormItem::FLD_VISIBILITY});
        $rule = $textItem->{Forms_Model_FormItem::FLD_RULES}->getFirstRecord();
        self::assertInstanceOf(Forms_Model_Rule::class, $rule);
        self::assertSame($choiceItem->getId(), $rule->{Forms_Model_Rule::FLD_ITEM_ID});
        self::assertSame($yes->getId(), $rule->{Forms_Model_Rule::FLD_CHOICE_ID});
        self::assertSame(['max_length' => 100], $textItem->{Forms_Model_FormItem::FLD_CONFIG});
    }

    /**
     * the type of a saved question never changes (its answers belong to the type), like in the editor - new questions
     * and copies get any type
     */
    public function testTypeOfASavedQuestionCannotBeChanged(): void
    {
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $controller = Forms_Controller_Form::getInstance();
        $form = $this->_getExpandedForm($this->_createForm()->getId());
        $itemId = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SHORT_TEXT)->getId();

        // in the form
        $form->{Forms_Model_Form::FLD_ITEMS}->getById($itemId)->{Forms_Model_FormItem::FLD_TYPE} =
            Forms_Model_FormItem::TYPE_NUMBER;
        try {
            $controller->update($form);
            self::fail('type of a saved question changed');
        } catch (Tinebase_Exception_Record_Validation $e) {
            self::assertStringContainsString('type of a question', $e->getMessage());
        }
        // the question alone
        $item = Forms_Controller_FormItem::getInstance()->get($itemId);
        $item->{Forms_Model_FormItem::FLD_TYPE} = Forms_Model_FormItem::TYPE_SINGLE_CHOICE;
        try {
            Forms_Controller_FormItem::getInstance()->update($item);
            self::fail('type of a saved question changed');
        } catch (Tinebase_Exception_Record_Validation $e) {
            self::assertStringContainsString('type of a question', $e->getMessage());
        }
        self::assertSame(
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Controller_FormItem::getInstance()->get($itemId)->{Forms_Model_FormItem::FLD_TYPE}
        );

        // other changes and new questions of any type
        $form = $this->_getExpandedForm($form->getId());
        $form->{Forms_Model_Form::FLD_ITEMS}->getById($itemId)->{Forms_Model_FormItem::FLD_SORTING} = 7;
        $form->{Forms_Model_Form::FLD_ITEMS}->addRecord(new Forms_Model_FormItem([
            Forms_Model_FormItem::FLD_TYPE      => Forms_Model_FormItem::TYPE_NUMBER,
            Forms_Model_FormItem::FLD_SORTING   => 9,
            Forms_Model_FormItem::FLD_LABEL     => [['language' => 'de', 'text' => 'Anzahl']],
        ], true));
        $controller->update($form);
        $form = $this->_getExpandedForm($form->getId());
        $item = $form->{Forms_Model_Form::FLD_ITEMS}->getById($itemId);
        self::assertSame(7, (int)$item->{Forms_Model_FormItem::FLD_SORTING});
        self::assertNotNull($this->_getItemByType($form, Forms_Model_FormItem::TYPE_NUMBER));

        // a copy for another owner: new questions
        $copy = $this->_getExpandedForm(
            $controller->copyForm($form->getId(), 'Forms_Test_Owner', 'test-owner-copy')->getId()
        );
        self::assertSame(
            $form->{Forms_Model_Form::FLD_ITEMS}->{Forms_Model_FormItem::FLD_TYPE},
            $copy->{Forms_Model_Form::FLD_ITEMS}->{Forms_Model_FormItem::FLD_TYPE}
        );
    }

    /**
     * a condition refers to a question of the same form that expects an answer, with an operator of its type, one of
     * its options and a number for "at least" / "less than" - otherwise the form isn't saved (the question would be
     * hidden or shown always)
     */
    public function testConditionsMustFitTheQuestionTheyReferTo(): void
    {
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $controller = Forms_Controller_Form::getInstance();
        $form = $this->_getExpandedForm($this->_createForm()->getId());
        $form->{Forms_Model_Form::FLD_ITEMS}->addRecord(new Forms_Model_FormItem([
            Forms_Model_FormItem::FLD_TYPE      => Forms_Model_FormItem::TYPE_NUMBER,
            Forms_Model_FormItem::FLD_SORTING   => 9,
            Forms_Model_FormItem::FLD_LABEL     => [['language' => 'de', 'text' => 'Anzahl']],
        ], true));
        $form = $this->_getExpandedForm($controller->update($form)->getId());
        $choiceItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SINGLE_CHOICE);
        $numberItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_NUMBER);
        $sectionItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SECTION);
        $textItemId = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SHORT_TEXT)->getId();
        $yesId = $choiceItem->{Forms_Model_FormItem::FLD_CHOICES}->getFirstRecord()->getId();

        $saveWithRule = function (array $rule, bool $sendChoices = true) use ($controller, $form, $textItemId) {
            $form = $this->_getExpandedForm($form->getId());
            $items = $form->{Forms_Model_Form::FLD_ITEMS};
            $items->getById($textItemId)->{Forms_Model_FormItem::FLD_RULES} = [$rule];
            if (!$sendChoices) {
                // the options of the questions are not changed
                foreach ($items as $item) {
                    $item->{Forms_Model_FormItem::FLD_CHOICES} = null;
                }
            }
            return $controller->update($form);
        };

        $notFitting = [
            'unknown question'      => ['item_id' => Tinebase_Record_Abstract::generateUID(), 'operator' => 'chosen'],
            'section'               => ['item_id' => $sectionItem->getId(), 'operator' => 'answered'],
            'operator of a text'    => ['item_id' => $choiceItem->getId(), 'operator' => 'equals', 'value' => 'Ja'],
            'option of another one' => ['item_id' => $choiceItem->getId(), 'operator' => 'chosen',
                'choice_id' => Tinebase_Record_Abstract::generateUID()],
            'option of a number'    => ['item_id' => $numberItem->getId(), 'operator' => 'equals',
                'choice_id' => $yesId],
            'not a number'          => ['item_id' => $numberItem->getId(), 'operator' => 'less', 'value' => 'ten'],
            'chosen of a number'    => ['item_id' => $numberItem->getId(), 'operator' => 'chosen'],
        ];
        foreach ($notFitting as $label => $rule) {
            try {
                $saveWithRule($rule);
                self::fail($label . ': condition accepted');
            } catch (Tinebase_Exception_SystemGeneric $e) {
                self::assertStringContainsString('Essenswünsche', $e->getMessage(), $label);
            }
        }

        // fitting conditions - also to an option that is not sent (the options are not changed)
        $saveWithRule(['item_id' => $numberItem->getId(), 'operator' => 'greater_or_equal', 'value' => '3']);
        $saveWithRule(['item_id' => $choiceItem->getId(), 'operator' => 'chosen', 'choice_id' => $yesId], false);
        $rule = $this->_getExpandedForm($form->getId())->{Forms_Model_Form::FLD_ITEMS}->getById($textItemId)
            ->{Forms_Model_FormItem::FLD_RULES}->getFirstRecord();
        self::assertSame($yesId, $rule->{Forms_Model_Rule::FLD_CHOICE_ID});
    }

    public function testUpdateFormItemsAndChoices(): void
    {
        $form = $this->_getExpandedForm($this->_createForm()->getId());

        $choiceItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SINGLE_CHOICE);
        $choices = $choiceItem->{Forms_Model_FormItem::FLD_CHOICES};
        $choices->removeRecord($choices->getLastRecord());
        $choices->addRecord(new Forms_Model_Choice([
            Forms_Model_Choice::FLD_LABEL   => [['language' => 'de', 'text' => 'Vielleicht']],
            Forms_Model_Choice::FLD_SORTING => 3,
        ], true));
        $form->{Forms_Model_Form::FLD_ITEMS}->removeRecord(
            $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SECTION)
        );

        Forms_Controller_Form::getInstance()->update($form);

        $form = $this->_getExpandedForm($form->getId());
        self::assertCount(2, $form->{Forms_Model_Form::FLD_ITEMS});
        $choices = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SINGLE_CHOICE)
            ->{Forms_Model_FormItem::FLD_CHOICES};
        self::assertSame(['Ja', 'Vielleicht'], array_map(
            fn($choice) => $this->_getText($choice->{Forms_Model_Choice::FLD_LABEL}, 'de'),
            $choices->asArray()
        ));
    }

    public function testBookedPlacesAreNotTakenFromTheClient(): void
    {
        $form = $this->_getExpandedForm($this->_createForm(10)->getId());
        $choice = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SINGLE_CHOICE)
            ->{Forms_Model_FormItem::FLD_CHOICES}->getFirstRecord();
        self::assertEquals(0, $choice->{Forms_Model_Choice::FLD_BOOKED_PLACES});

        $choice->{Forms_Model_Choice::FLD_BOOKED_PLACES} = 7;
        Forms_Controller_Form::getInstance()->update($form);

        $choice = Forms_Controller_Choice::getInstance()->get($choice->getId());
        self::assertEquals(0, $choice->{Forms_Model_Choice::FLD_BOOKED_PLACES});
    }

    public function testResponseHasOneAnswerPerItem(): void
    {
        $form = $this->_getExpandedForm($this->_createForm()->getId());
        $choiceItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SINGLE_CHOICE);
        $textItem = $this->_getItemByType($form, Forms_Model_FormItem::TYPE_SHORT_TEXT);
        $yesId = $choiceItem->{Forms_Model_FormItem::FLD_CHOICES}->getFirstRecord()->getId();

        $response = Forms_Controller_FormResponse::getInstance()->create(new Forms_Model_FormResponse([
            Forms_Model_FormResponse::FLD_FORM_ID     => $form->getId(),
            Forms_Model_FormResponse::FLD_OWNER_MODEL => 'Forms_Test_Owner',
            Forms_Model_FormResponse::FLD_OWNER_ID    => 'test-response-owner',
            Forms_Model_FormResponse::FLD_LANGUAGE    => 'de',
            Forms_Model_FormResponse::FLD_ANSWERS     => [[
                Forms_Model_Answer::FLD_ITEM_ID       => $choiceItem->getId(),
                Forms_Model_Answer::FLD_VALUE_CHOICES => [$yesId],
                Forms_Model_Answer::FLD_ITEM_LABEL    => 'Übernachtung?',
                Forms_Model_Answer::FLD_VALUE_LABEL   => 'Ja',
            ], [
                Forms_Model_Answer::FLD_ITEM_ID       => $textItem->getId(),
                Forms_Model_Answer::FLD_VALUE_TEXT    => 'vegetarisch',
            ]],
        ]));

        $response = Forms_Controller_FormResponse::getInstance()->get($response->getId());
        self::assertCount(2, $response->{Forms_Model_FormResponse::FLD_ANSWERS});
        $choiceAnswer = $this->_getAnswer($response, $choiceItem->getId());
        self::assertSame([$yesId], $choiceAnswer->{Forms_Model_Answer::FLD_VALUE_CHOICES});
        self::assertSame('Ja', $choiceAnswer->{Forms_Model_Answer::FLD_VALUE_LABEL});

        // a new answer (without id) for an item that already has one replaces it
        $response->{Forms_Model_FormResponse::FLD_ANSWERS}->removeRecord($choiceAnswer);
        $response->{Forms_Model_FormResponse::FLD_ANSWERS}->addRecord(new Forms_Model_Answer([
            Forms_Model_Answer::FLD_ITEM_ID       => $choiceItem->getId(),
            Forms_Model_Answer::FLD_VALUE_CHOICES => [$yesId],
        ], true));
        $textAnswer = $this->_getAnswer($response, $textItem->getId());
        $response->{Forms_Model_FormResponse::FLD_ANSWERS}->removeRecord($textAnswer);
        $response->{Forms_Model_FormResponse::FLD_ANSWERS}->addRecord(new Forms_Model_Answer([
            Forms_Model_Answer::FLD_ITEM_ID       => $textItem->getId(),
            Forms_Model_Answer::FLD_VALUE_TEXT    => 'vegan',
        ], true));
        Forms_Controller_FormResponse::getInstance()->update($response);

        $response = Forms_Controller_FormResponse::getInstance()->get($response->getId());
        self::assertCount(2, $response->{Forms_Model_FormResponse::FLD_ANSWERS});
        self::assertSame('vegan', $this->_getAnswer($response, $textItem->getId())
            ->{Forms_Model_Answer::FLD_VALUE_TEXT});
        $choiceAnswer = $this->_getAnswer($response, $choiceItem->getId());
        self::assertSame([$yesId], $choiceAnswer->{Forms_Model_Answer::FLD_VALUE_CHOICES});

        // answers go with their response
        Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]);
        self::assertCount(0, Forms_Controller_Answer::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [
                ['field' => Forms_Model_Answer::FLD_RESPONSE_ID, 'operator' => 'equals', 'value' => $response->getId()],
            ])
        ));
    }

    public function testKeyfieldValuesAreValidated(): void
    {
        $item = [
            Forms_Model_FormItem::FLD_FORM_ID   => 'form-id',
            Forms_Model_FormItem::FLD_TYPE      => Forms_Model_FormItem::TYPE_SHORT_TEXT,
        ];
        $rule = [Forms_Model_Rule::FLD_ITEM_ID => 'item-id'];
        $response = [
            Forms_Model_FormResponse::FLD_FORM_ID       => 'form-id',
            Forms_Model_FormResponse::FLD_OWNER_MODEL   => 'test-owner-model',
            Forms_Model_FormResponse::FLD_OWNER_ID      => 'test-owner',
        ];

        // values that are no records of the keyfields of Forms
        $invalid = [
            [Forms_Model_FormItem::class, $item, Forms_Model_FormItem::FLD_TYPE, 'bogus'],
            [Forms_Model_FormItem::class, $item, Forms_Model_FormItem::FLD_REQUIRED, 'maybe'],
            [Forms_Model_FormItem::class, $item, Forms_Model_FormItem::FLD_VISIBILITY, 'sometimes'],
            [Forms_Model_FormItem::class, $item, Forms_Model_FormItem::FLD_RULE_MATCH, 'some'],
            [Forms_Model_Rule::class, $rule, Forms_Model_Rule::FLD_OPERATOR, 'like'],
            [Forms_Model_FormResponse::class, $response, Forms_Model_FormResponse::FLD_LANGUAGE, 'xx'],
        ];
        foreach ($invalid as [$model, $data, $field, $value]) {
            self::assertTrue((new $model($data, true))->isValid(), $model);
            self::assertFalse((new $model(array_merge($data, [$field => $value]), true))->isValid(), "$model $field");
        }

        // the defaults are the ones of the keyfields - a question has no default type
        $record = new Forms_Model_FormItem($item, true);
        self::assertTrue($record->isValid());
        self::assertSame(Forms_Model_FormItem::REQUIRED_NO, $record->{Forms_Model_FormItem::FLD_REQUIRED});
        self::assertSame(Forms_Model_FormItem::VISIBILITY_ALWAYS, $record->{Forms_Model_FormItem::FLD_VISIBILITY});
        self::assertSame(Forms_Model_FormItem::RULE_MATCH_ANY, $record->{Forms_Model_FormItem::FLD_RULE_MATCH});
        unset($item[Forms_Model_FormItem::FLD_TYPE]);
        self::assertFalse((new Forms_Model_FormItem($item, true))->isValid());
        $record = new Forms_Model_Rule($rule, true);
        self::assertTrue($record->isValid());
        self::assertSame(Forms_Model_Rule::OPERATOR_CHOSEN, $record->{Forms_Model_Rule::FLD_OPERATOR});
    }

    public function testNoGenericJsonApi(): void
    {
        // the forms of the app have an own json api (Forms_Frontend_Json, container grants), the other models none
        self::assertTrue((bool)Forms_Model_Form::getConfiguration()->exposeJsonApi);
        $models = [Forms_Model_FormItem::class, Forms_Model_Choice::class, Forms_Model_FormResponse::class,
            Forms_Model_Answer::class];
        foreach ($models as $model) {
            self::assertFalse((bool)$model::getConfiguration()->exposeJsonApi, $model);
        }
        $smd = Tinebase_Server_Json::getServiceMap()->toArray();
        self::assertArrayHasKey('Forms.saveForm', $smd['services']);
        self::assertArrayHasKey('Forms.searchFormResponses', $smd['services']);
        self::assertArrayHasKey('Forms.getFormEvaluation', $smd['services']);
        self::assertArrayNotHasKey('Forms.saveFormItem', $smd['services']);
        self::assertArrayNotHasKey('Forms.searchAnswers', $smd['services']);

        // the models are delivered to the client
        $clientModels = (new Forms_Frontend_Json())->getModelsConfiguration();
        self::assertArrayHasKey(Forms_Model_FormItem::MODEL_NAME_PART, $clientModels);
        self::assertArrayHasKey(Forms_Model_Answer::MODEL_NAME_PART, $clientModels);
    }

    protected function _createForm(?int $totalPlaces = 10): Forms_Model_Form
    {
        $choiceItemId = Tinebase_Record_Abstract::generateUID();
        $yesId = Tinebase_Record_Abstract::generateUID();

        return Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_OWNER_MODEL => 'Forms_Test_Owner',
            Forms_Model_Form::FLD_OWNER_ID    => 'test-owner',
            Forms_Model_Form::FLD_ITEMS       => [[
                Forms_Model_FormItem::FLD_TYPE        => Forms_Model_FormItem::TYPE_SHORT_TEXT,
                Forms_Model_FormItem::FLD_SORTING     => 3,
                Forms_Model_FormItem::FLD_LABEL       => [['language' => 'de', 'text' => 'Essenswünsche']],
                Forms_Model_FormItem::FLD_VISIBILITY  => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES       => [[
                    Forms_Model_Rule::FLD_ITEM_ID         => $choiceItemId,
                    Forms_Model_Rule::FLD_CHOICE_ID       => $yesId,
                    Forms_Model_Rule::FLD_OPERATOR        => Forms_Model_Rule::OPERATOR_CHOSEN,
                ]],
                Forms_Model_FormItem::FLD_CONFIG      => ['max_length' => 100],
            ], [
                'id'                                  => $choiceItemId,
                Forms_Model_FormItem::FLD_TYPE        => Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
                Forms_Model_FormItem::FLD_SORTING     => 2,
                Forms_Model_FormItem::FLD_REQUIRED    => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_LABEL       => [
                    ['language' => 'de', 'text' => 'Übernachtung?'],
                    ['language' => 'en', 'text' => 'Overnight stay?'],
                ],
                Forms_Model_FormItem::FLD_CHOICES     => [[
                    Forms_Model_Choice::FLD_LABEL         => [['language' => 'en', 'text' => 'No'],
                        ['language' => 'de', 'text' => 'Nein']],
                    Forms_Model_Choice::FLD_SORTING       => 2,
                ], [
                    'id'                                  => $yesId,
                    Forms_Model_Choice::FLD_LABEL         => [['language' => 'de', 'text' => 'Ja'],
                        ['language' => 'en', 'text' => 'Yes']],
                    Forms_Model_Choice::FLD_SORTING       => 1,
                    Forms_Model_Choice::FLD_PRICE         => 25.5,
                    Forms_Model_Choice::FLD_TOTAL_PLACES  => $totalPlaces,
                ]],
            ], [
                Forms_Model_FormItem::FLD_TYPE        => Forms_Model_FormItem::TYPE_SECTION,
                Forms_Model_FormItem::FLD_SORTING     => 1,
                Forms_Model_FormItem::FLD_LABEL       => [['language' => 'de', 'text' => 'Unterkunft']],
            ]],
        ]));
    }

    protected function _getExpandedForm(string $id): Forms_Model_Form
    {
        $form = Forms_Controller_Form::getInstance()->get($id);
        Tinebase_Record_Expander::expandRecord($form);
        return $form;
    }

    protected function _getItemByType(Forms_Model_Form $form, string $type): Forms_Model_FormItem
    {
        $item = $form->{Forms_Model_Form::FLD_ITEMS}->find(Forms_Model_FormItem::FLD_TYPE, $type);
        self::assertInstanceOf(Forms_Model_FormItem::class, $item, 'no item of type ' . $type);
        return $item;
    }

    protected function _getText(Tinebase_Record_RecordSet $localizations, string $language): ?string
    {
        return $localizations->find(Tinebase_Record_PropertyLocalization::FLD_LANGUAGE, $language)
            ?->{Tinebase_Record_PropertyLocalization::FLD_TEXT};
    }

    protected function _getAnswer(Forms_Model_FormResponse $response, string $itemId): Forms_Model_Answer
    {
        $answer = $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $itemId,
            null
        );
        self::assertInstanceOf(Forms_Model_Answer::class, $answer, 'no answer for item ' . $itemId);
        return $answer;
    }
}
