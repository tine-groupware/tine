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
 * tests of the services of forms: validation, rules, places, answer list, files, copy
 *
 * @package     Forms
 * @subpackage  Test
 */
class Forms_Controller_FormResponseTest extends TestCase
{
    use Forms_ChoiceStatementsTestTrait;

    protected array $_ids = [];

    /** @var string[] owner models with a file owner of the test */
    protected array $_ownerModels = [];

    /** restores the access check of Forms (the tests use the services without an owner) */
    protected ?Closure $_restoreAcl = null;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
        // expected validation errors must not roll back the test transaction (the form of the test)
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $this->_ids = [];
        $this->_restoreAcl = Forms_Controller::setAclChecks(false);
        Forms_Controller_FormResponse::getInstance()->doValidation(true);
    }

    protected function tearDown(): void
    {
        if ($this->_restoreAcl) {
            ($this->_restoreAcl)();
            $this->_restoreAcl = null;
        }
        Forms_Controller_FormResponse::getInstance()->doValidation(true);
        foreach ($this->_ownerModels as $ownerModel) {
            Forms_Controller::setFileOwner($ownerModel, null);
        }
        $this->_ownerModels = [];
        parent::tearDown();
    }

    public function testValidationOfTheItemTypes(): void
    {
        $form = $this->_createForm();

        $errors = $this->_getValidationErrors($form, [
            'name'      => [Forms_Model_Answer::FLD_VALUE_TEXT => 'much too long'],
            'nights'    => [Forms_Model_Answer::FLD_VALUE_NUMBER => 2.5],
            'room'      => [Forms_Model_Answer::FLD_VALUE_CHOICES => ['unknown-choice']],
            'extras'    => [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['breakfast'], $this->_ids['dinner']]],
            'consent'   => [Forms_Model_Answer::FLD_VALUE_BOOL => false],
        ]);
        self::assertEqualsCanonicalizing(
            ['name', 'nights', 'room', 'extras', 'consent'],
            array_map(fn($id) => array_search($id, $this->_ids), array_keys($errors)),
            print_r($errors, true)
        );

        // number out of range, required single choice missing, unknown item
        $errors = $this->_getValidationErrors($form, [
            'name'      => [Forms_Model_Answer::FLD_VALUE_TEXT => 'Anna'],
            'nights'    => [Forms_Model_Answer::FLD_VALUE_NUMBER => 11],
            'consent'   => [Forms_Model_Answer::FLD_VALUE_BOOL => true],
            'unknown'   => [Forms_Model_Answer::FLD_VALUE_TEXT => 'x'],
        ]);
        self::assertArrayHasKey($this->_ids['nights'], $errors);
        self::assertArrayHasKey($this->_ids['room'], $errors);
        self::assertArrayHasKey('unknown-item', $errors);
        self::assertCount(3, $errors);

        $response = $this->_createResponse($form, $this->_getValidAnswers());
        $answers = $response->{Forms_Model_FormResponse::FLD_ANSWERS};
        self::assertCount(5, $answers);

        // copies of question and answer text in the language of the response
        $room = $this->_getAnswer($response, 'room');
        self::assertSame('Zimmer', $room->{Forms_Model_Answer::FLD_ITEM_LABEL});
        self::assertSame('Einzelzimmer', $room->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame('3', $this->_getAnswer($response, 'nights')->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame('Ja', $this->_getAnswer($response, 'consent')->{Forms_Model_Answer::FLD_VALUE_LABEL});
    }

    public function testRules(): void
    {
        $form = $this->_createForm();

        // "car" is shown only for a double room (and then required), "parking" required if "car" is answered
        $answers = $this->_getValidAnswers();
        $answers['car'] = [Forms_Model_Answer::FLD_VALUE_TEXT => 'HH-AB 123'];
        $response = $this->_createResponse($form, $answers);
        self::assertNull($this->_findAnswer($response, 'car'), 'answer of a hidden item is removed');

        $answers['room'] = [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['double']]];
        unset($answers['car']);
        $errors = $this->_getValidationErrors($form, $answers);
        self::assertSame([$this->_ids['car']], array_keys($errors), 'shown item is required');

        $answers['car'] = [Forms_Model_Answer::FLD_VALUE_TEXT => 'HH-AB 123'];
        $errors = $this->_getValidationErrors($form, $answers);
        self::assertSame([$this->_ids['parking']], array_keys($errors), 'required if');

        $answers['parking'] = [Forms_Model_Answer::FLD_VALUE_NUMBER => 1];
        $response = $this->_createResponse($form, $answers);
        self::assertSame('HH-AB 123', $this->_getAnswer($response, 'car')->{Forms_Model_Answer::FLD_VALUE_TEXT});
    }

    /**
     * a consent answered with yes or no (the default, e.g. for the GDPR): no is an answer, but only yes is chosen and
     * gives a required consent
     */
    public function testConsentWithYesOrNo(): void
    {
        foreach (['photos', 'newsletter', 'names'] as $key) {
            $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $label = fn(string $de) => [['language' => 'de', 'text' => $de]];
        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_OWNER_MODEL => 'Forms_Test_Owner',
            Forms_Model_Form::FLD_OWNER_ID    => 'test-owner',
            Forms_Model_Form::FLD_ITEMS       => [[
                'id' => $this->_ids['photos'], Forms_Model_FormItem::FLD_SORTING => 1,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_CONSENT,
                Forms_Model_FormItem::FLD_LABEL => $label('Fotos dürfen veröffentlicht werden'),
                Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
            ], [
                'id' => $this->_ids['newsletter'], Forms_Model_FormItem::FLD_SORTING => 2,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_CONSENT,
                Forms_Model_FormItem::FLD_LABEL => $label('Newsletter'),
            ], [
                'id' => $this->_ids['names'], Forms_Model_FormItem::FLD_SORTING => 3,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_SHORT_TEXT,
                Forms_Model_FormItem::FLD_LABEL => $label('Namen auf den Fotos'),
                Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_VISIBILITY => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES => [[
                    Forms_Model_Rule::FLD_ITEM_ID => $this->_ids['photos'],
                    Forms_Model_Rule::FLD_OPERATOR => Forms_Model_Rule::OPERATOR_CHOSEN,
                ]],
            ]],
        ]));
        $form = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());
        /** @var Forms_ItemType_Consent $type */
        $type = Forms_ItemType_Abstract::getInstance(Forms_Model_FormItem::TYPE_CONSENT);
        self::assertTrue($type->isYesNo($form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['photos'])));
        self::assertSame(
            ['type' => 'bool', 'default' => true],
            $type->toArray()['config'][Forms_ItemType_Consent::CONFIG_YES_NO],
            'the default for the editor and the page to fill in'
        );

        // neither yes nor no: not answered
        $notAnswered = $this->_getValidationErrors($form, []);
        self::assertSame([$this->_ids['photos']], array_keys($notAnswered));
        self::assertSame([$this->_ids['photos']], array_keys($this->_getValidationErrors($form, [
            'photos' => [Forms_Model_Answer::FLD_VALUE_BOOL => null],
        ])));

        // no is an answer, but a required consent is given with yes only
        $errors = $this->_getValidationErrors($form, ['photos' => [Forms_Model_Answer::FLD_VALUE_BOOL => '0']]);
        self::assertSame([$this->_ids['photos']], array_keys($errors));
        self::assertNotSame($notAnswered[$this->_ids['photos']], $errors[$this->_ids['photos']]);

        // yes shows the question with its rule ("chosen"), no of the optional consent is an answer
        self::assertSame([$this->_ids['names']], array_keys($this->_getValidationErrors($form, [
            'photos' => [Forms_Model_Answer::FLD_VALUE_BOOL => true],
        ])));
        $response = $this->_createResponse($form, [
            'photos'     => [Forms_Model_Answer::FLD_VALUE_BOOL => true],
            'newsletter' => [Forms_Model_Answer::FLD_VALUE_BOOL => '0'],
            'names'      => [Forms_Model_Answer::FLD_VALUE_TEXT => 'Anna, Ben'],
        ]);
        self::assertSame('Ja', $this->_getAnswer($response, 'photos')->{Forms_Model_Answer::FLD_VALUE_LABEL});
        $newsletter = $this->_getAnswer($response, 'newsletter');
        self::assertFalse((bool)$newsletter->{Forms_Model_Answer::FLD_VALUE_BOOL});
        self::assertNotNull($newsletter->{Forms_Model_Answer::FLD_VALUE_BOOL});
        self::assertSame('Nein', $newsletter->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame(
            ['Ja', 'Nein', 'Anna, Ben'],
            array_column(Forms_Controller_FormResponse::getInstance()->getAnswerList($response), 'value')
        );
    }

    public function testPlaces(): void
    {
        $form = $this->_createForm();
        $responseController = Forms_Controller_FormResponse::getInstance();

        $first = $this->_createResponse($form, $this->_getValidAnswers());
        self::assertSame(1, $this->_getBookedPlaces('single'));
        self::assertSame(1, $this->_getBookedPlaces('breakfast'), 'choices without limit are counted too');

        // changing the answer releases the place
        $this->_setAnswer($first, 'room', [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['double']]]);
        $this->_setAnswer($first, 'car', [Forms_Model_Answer::FLD_VALUE_TEXT => 'HH-AB 123']);
        $this->_setAnswer($first, 'parking', [Forms_Model_Answer::FLD_VALUE_NUMBER => 0]);
        $first = $responseController->update($first);
        self::assertSame(0, $this->_getBookedPlaces('single'));
        self::assertSame(1, $this->_getBookedPlaces('double'));

        // the single room is free again
        $second = $this->_createResponse($form, $this->_getValidAnswers());
        self::assertSame(1, $this->_getBookedPlaces('single'));

        // without validation (e.g. an admin) a full choice is booked anyway
        $responseController->doValidation(false);
        $third = $this->_createResponse($form, $this->_getValidAnswers());
        $responseController->doValidation(true);
        self::assertSame(2, $this->_getBookedPlaces('single'));

        // deleting releases the places
        $responseController->delete([$third->getId()]);
        self::assertSame(1, $this->_getBookedPlaces('single'));
        self::assertSame(2, $this->_getBookedPlaces('breakfast'));

        // recount
        self::assertSame([], Forms_Controller_Choice::getInstance()->recountPlaces($form->getId()));
        Tinebase_Core::getDb()->update(
            SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME,
            [Forms_Model_Choice::FLD_BOOKED_PLACES => 5],
            Tinebase_Core::getDb()->quoteInto('id = ?', $this->_ids['single'])
        );
        self::assertSame(
            [$this->_ids['single'] => [5, 1]],
            Forms_Controller_Choice::getInstance()->recountPlaces($form->getId())
        );

        // full: no response, the error is at the item
        $errors = [];
        try {
            $this->_createResponse($form, $this->_getValidAnswers());
            self::fail('full choice was booked');
        } catch (Forms_Exception_Validation $e) {
            $errors = $e->getErrors();
            self::assertArrayHasKey('errors', $e->toArray());
        }
        self::assertSame([$this->_ids['room']], array_keys($errors));
        self::assertStringContainsString('Einzelzimmer', $errors[$this->_ids['room']]);
    }

    /**
     * numbers are taken like on the page (parseNumber() of Forms/js/rules.js, same values in rules.test.js): decimal
     * with sign, decimal point, exponent and blanks around - no hex, no decimal comma
     */
    public function testNumbersAreParsedLikeOnThePage(): void
    {
        $item = new Forms_Model_FormItem([
            Forms_Model_FormItem::FLD_TYPE      => Forms_Model_FormItem::TYPE_NUMBER,
            Forms_Model_FormItem::FLD_CONFIG    => [],
        ], true);
        $values = ['-3' => true, ' 12 ' => true, '1e3' => true, '.5' => true, '0x10' => false, '12,5' => false,
            'Infinity' => false, '' => false];
        foreach ($values as $value => $valid) {
            $error = $item->getItemType()->validate($item, new Forms_Model_Answer([
                Forms_Model_Answer::FLD_VALUE_NUMBER => (string)$value,
            ], true));
            self::assertSame($valid, null === $error, var_export($value, true) . ': ' . $error);
        }
    }

    /**
     * the places are booked and released in one pass in the order of the ids, also when a response changes its choices
     * (the same row lock order for all responses: no deadlock) - lockPlaces() locks the chosen choices of the form in
     * this order before
     */
    public function testPlacesAreBookedInTheOrderOfTheIds(): void
    {
        $form = $this->_createForm();
        $responseController = Forms_Controller_FormResponse::getInstance();
        $response = $this->_createResponse($form, $this->_getValidAnswers());

        // single -> double, breakfast -> dinner: two places released, two booked
        $this->_setAnswer($response, 'room', [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['double']]]);
        $this->_setAnswer($response, 'extras', [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['dinner']]]);
        $this->_setAnswer($response, 'car', [Forms_Model_Answer::FLD_VALUE_TEXT => 'HH-AB 123']);
        $this->_setAnswer($response, 'parking', [Forms_Model_Answer::FLD_VALUE_NUMBER => 0]);
        $statements = $this->_getChoiceStatements(function () use (&$response, $responseController) {
            $response = $responseController->update($response);
        });
        self::assertSame($this->_sortedStatements('UPDATE', ['single', 'double', 'breakfast', 'dinner']), $statements);
        self::assertSame(0, $this->_getBookedPlaces('single'));
        self::assertSame(1, $this->_getBookedPlaces('double'));
        self::assertSame(0, $this->_getBookedPlaces('breakfast'));
        self::assertSame(1, $this->_getBookedPlaces('dinner'));

        // the choices to save and the stored ones, each once - not the choices of other forms or unknown ones
        $expandedForm = Forms_Controller_Form::getInstance()->getCachedExpandedForm($form->getId());
        $statements = $this->_getChoiceStatements(fn() => $responseController->lockPlaces($expandedForm, [
            [
                Forms_Model_Answer::FLD_ITEM_ID         => $this->_ids['room'],
                Forms_Model_Answer::FLD_VALUE_CHOICES   => [$this->_ids['single'], 'unknown-choice'],
            ],
            [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids['name'], Forms_Model_Answer::FLD_VALUE_TEXT => 'Anna'],
            new Forms_Model_Answer([
                Forms_Model_Answer::FLD_ITEM_ID         => $this->_ids['extras'],
                Forms_Model_Answer::FLD_VALUE_CHOICES   => [$this->_ids['dinner']],
            ], true),
        ], $response->{Forms_Model_FormResponse::FLD_ANSWERS}));
        self::assertSame($this->_sortedStatements('LOCK', ['single', 'double', 'dinner']), $statements);

        // a choice to book and to release stays as it is, each choice is booked / released once
        $choiceController = Forms_Controller_Choice::getInstance();
        self::assertSame([], $choiceController->bookPlaces([$this->_ids['double']], [$this->_ids['double']]));
        self::assertSame(1, $this->_getBookedPlaces('double'));
        $ids = [$this->_ids['dinner'], $this->_ids['breakfast'], $this->_ids['dinner']];
        self::assertSame([], $choiceController->reservePlaces($ids));
        self::assertSame(1, $this->_getBookedPlaces('breakfast'));
        self::assertSame(2, $this->_getBookedPlaces('dinner'));
        $choiceController->releasePlaces($ids);
        self::assertSame(0, $this->_getBookedPlaces('breakfast'));
        self::assertSame(1, $this->_getBookedPlaces('dinner'));
    }

    /**
     * form and owner of a response never change on update: another form is refused, another owner is ignored (the
     * stored one is kept) - the answers are checked and booked against the stored form
     */
    public function testFormAndOwnerOfAResponseNeverChange(): void
    {
        $controller = Forms_Controller_FormResponse::getInstance();
        $otherForm = $this->_createForm();
        $form = $this->_createForm();
        $response = $this->_createResponse($form, $this->_getValidAnswers());
        self::assertSame(1, $this->_getBookedPlaces('single'));
        $owner = [
            $response->{Forms_Model_FormResponse::FLD_OWNER_MODEL},
            $response->{Forms_Model_FormResponse::FLD_OWNER_ID},
        ];
        $changeOwner = function (Forms_Model_FormResponse $response): void {
            $response->{Forms_Model_FormResponse::FLD_OWNER_MODEL} = 'Other_Model_Owner';
            $response->{Forms_Model_FormResponse::FLD_OWNER_ID} = 'other-owner';
        };
        $assertNotMoved = function (Forms_Model_FormResponse $updated) use ($form, $owner): void {
            self::assertSame($form->getId(), $updated->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID));
            self::assertSame($owner, [
                $updated->{Forms_Model_FormResponse::FLD_OWNER_MODEL},
                $updated->{Forms_Model_FormResponse::FLD_OWNER_ID},
            ]);
        };
        $answers = function (Forms_Model_FormResponse $response): void {
            $this->_setAnswer($response, 'room', [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['double']]]);
            $this->_setAnswer($response, 'car', [Forms_Model_Answer::FLD_VALUE_TEXT => 'HH-AB 123']);
            $this->_setAnswer($response, 'parking', [Forms_Model_Answer::FLD_VALUE_NUMBER => 0]);
        };

        // another form: refused, with and without answers (not loaded)
        foreach (['with answers' => true, 'without answers' => false] as $label => $withAnswers) {
            $moved = $controller->get($response->getId());
            Tinebase_Record_Expander::expandRecord($moved);
            if ($withAnswers) {
                $answers($moved);
            } else {
                $moved->{Forms_Model_FormResponse::FLD_ANSWERS} = null;
            }
            $moved->{Forms_Model_FormResponse::FLD_FORM_ID} = $otherForm->getId();
            try {
                $controller->update($moved);
                self::fail($label . ': the response was moved to another form');
            } catch (Tinebase_Exception_AccessDenied $e) {
                // expected
            }
            $assertNotMoved($controller->get($response->getId()));
            self::assertSame(1, $this->_getBookedPlaces('single'), $label);
            self::assertSame(0, $this->_getBookedPlaces('double'), $label);
        }

        // another owner, with answers: the owner is kept, the answers are checked and booked against the stored form
        $changeOwner($response);
        $answers($response);
        $updated = $controller->update($response);
        $assertNotMoved($updated);
        self::assertSame(0, $this->_getBookedPlaces('single'));
        self::assertSame(1, $this->_getBookedPlaces('double'));

        // another owner, without answers (not loaded): the owner is kept, the answers stay
        $stored = $controller->get($response->getId());
        Tinebase_Record_Expander::expandRecord($stored);
        $answerIds = $stored->{Forms_Model_FormResponse::FLD_ANSWERS}->getArrayOfIds();
        $stored->{Forms_Model_FormResponse::FLD_ANSWERS} = null;
        $changeOwner($stored);
        $assertNotMoved($controller->update($stored));
        $stored = $controller->get($response->getId());
        Tinebase_Record_Expander::expandRecord($stored);
        self::assertEqualsCanonicalizing($answerIds, $stored->{Forms_Model_FormResponse::FLD_ANSWERS}->getArrayOfIds());

        // nothing booked in the other form
        $otherItemIds = Forms_Controller_FormItem::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormItem::class, [
                ['field' => Forms_Model_FormItem::FLD_FORM_ID, 'operator' => 'equals', 'value' => $otherForm->getId()],
            ]),
            _onlyIds: true
        );
        $otherChoices = Forms_Controller_Choice::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Choice::class, [
                ['field' => Forms_Model_Choice::FLD_ITEM_ID, 'operator' => 'in', 'value' => $otherItemIds],
            ])
        );
        self::assertNotEmpty($otherChoices->getArrayOfIds());
        self::assertSame(0, (int)array_sum($otherChoices->{Forms_Model_Choice::FLD_BOOKED_PLACES}));
    }

    /**
     * an update without answers (null: not loaded, e.g. an owner changes other fields) keeps the answers, their
     * places and files - also without validation
     */
    public function testUpdateWithoutAnswersKeepsThem(): void
    {
        $form = $this->_createForm();
        $controller = Forms_Controller_FormResponse::getInstance();
        $response = $this->_createResponse($form, $this->_getValidAnswers());
        self::assertSame(1, $this->_getBookedPlaces('single'));

        foreach ([true, false] as $validation) {
            $response->{Forms_Model_FormResponse::FLD_ANSWERS} = null;
            $controller->doValidation($validation);
            try {
                $controller->update($response);
            } finally {
                $controller->doValidation(true);
            }
            $response = $controller->get($response->getId());
            self::assertCount(
                count($this->_getValidAnswers()),
                $response->{Forms_Model_FormResponse::FLD_ANSWERS},
                'validation ' . var_export($validation, true)
            );
            self::assertSame(1, $this->_getBookedPlaces('single'));
        }
    }

    /**
     * an answer has only the value field of the type of its question: a node id or chosen options in another field
     * would be trusted by referencesNode() (downloads) and the booking of places
     */
    public function testAnswerHasOnlyTheValueOfItsType(): void
    {
        $form = $this->_createForm();
        $responseController = Forms_Controller_FormResponse::getInstance();
        // a node that doesn't belong to the response
        $foreignNodeId = $this->_getPersonalContainerNode()->getId();
        $foreignValues = [
            Forms_Model_Answer::FLD_VALUE_NODE_ID   => $foreignNodeId,
            Forms_Model_Answer::FLD_VALUE_CHOICES   => [$this->_ids['double']],
        ];

        $answers = $this->_getValidAnswers();
        $answers['name'] += $foreignValues;
        $answers['nights'] += [Forms_Model_Answer::FLD_VALUE_TEXT => 'three'];
        $response = $this->_createResponse($form, $answers);

        $name = $this->_getAnswer($response, 'name');
        self::assertSame('Anna', $name->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertNull($name->{Forms_Model_Answer::FLD_VALUE_NODE_ID});
        self::assertEmpty($name->{Forms_Model_Answer::FLD_VALUE_CHOICES});
        $nights = $this->_getAnswer($response, 'nights');
        self::assertEquals(3, $nights->{Forms_Model_Answer::FLD_VALUE_NUMBER});
        self::assertEmpty($nights->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertFalse($responseController->referencesNode($response->getId(), $foreignNodeId));
        self::assertSame(0, $this->_getBookedPlaces('double'), 'options in the answer of a text are not booked');
        self::assertSame(1, $this->_getBookedPlaces('single'));

        // the same on update
        $this->_setAnswer($response, 'name', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Anne'] + $foreignValues);
        $responseController->update($response);
        $response = $responseController->get($response->getId());
        $name = $this->_getAnswer($response, 'name');
        self::assertSame('Anne', $name->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertNull($name->{Forms_Model_Answer::FLD_VALUE_NODE_ID});
        self::assertFalse($responseController->referencesNode($response->getId(), $foreignNodeId));
        self::assertSame(0, $this->_getBookedPlaces('double'));
    }

    public function testAnswerList(): void
    {
        $form = $this->_createForm();
        $response = $this->_createResponse($form, $this->_getValidAnswers());

        $list = Forms_Controller_FormResponse::getInstance()->getAnswerList($response);
        self::assertSame(
            ['Name' => 'Anna', 'Nächte' => '3', 'Zimmer' => 'Einzelzimmer', 'Extras' => 'Frühstück',
                'Einverstanden' => 'Ja'],
            array_column($list, 'value', 'label')
        );

        // other language: current texts of the form
        $list = Forms_Controller_FormResponse::getInstance()->getAnswerList($response, 'en');
        self::assertSame('Single room', array_column($list, 'value', 'label')['Room']);

        // with the items without answer
        $list = Forms_Controller_FormResponse::getInstance()->getAnswerList($response, null, true);
        self::assertCount(7, $list);
        self::assertSame('', array_column($list, 'value', 'item_id')[$this->_ids['car']]);
    }

    /**
     * many responses of one form (export, migration, saving the registrations of an event): the form is expanded once,
     * not once or twice per response - and a changed form is seen by the next response
     */
    public function testFormIsExpandedOnceForManyResponses(): void
    {
        $form = $this->_createForm();
        $formController = Forms_Controller_Form::getInstance();
        $responseController = Forms_Controller_FormResponse::getInstance();
        $answers = ['room' => [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['double']]],
            'car' => [Forms_Model_Answer::FLD_VALUE_TEXT => 'HH 1'],
            'parking' => [Forms_Model_Answer::FLD_VALUE_NUMBER => 1]] + $this->_getValidAnswers();

        self::assertSame(1, $this->_countItemQueries(fn() => $formController->getExpandedForm($form->getId())));

        $responses = [];
        $queries = $this->_countItemQueries(function () use ($form, $answers, $responseController, &$responses) {
            for ($i = 0; $i < 5; $i++) {
                $responses[] = $responseController->create($this->_getResponse($form, $answers));
            }
        });
        self::assertLessThanOrEqual(1, $queries, 'saving 5 responses');

        $queries = $this->_countItemQueries(function () use ($responses, $responseController) {
            foreach ($responses as $response) {
                $responseController->getAnswerList($response);
            }
        });
        self::assertLessThanOrEqual(1, $queries, 'the answer lists of 5 responses');

        $expandedForm = $formController->getExpandedForm($form->getId());
        self::assertSame(0, $this->_countItemQueries(
            fn() => $responseController->getAnswerList($responses[0], null, false, $expandedForm)
        ), 'with the form of the caller');

        // a new question: the next response knows it
        $newItemId = Tinebase_Record_Abstract::generateUID();
        $expandedForm->{Forms_Model_Form::FLD_ITEMS}->addRecord(new Forms_Model_FormItem([
            'id' => $newItemId, Forms_Model_FormItem::FLD_FORM_ID => $form->getId(),
            Forms_Model_FormItem::FLD_SORTING => 20,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL => [['language' => 'de', 'text' => 'Neu']],
        ]));
        $formController->update($expandedForm);
        $this->_ids['new'] = $newItemId;
        $response = $responseController->create($this->_getResponse(
            $form,
            $answers + ['new' => [Forms_Model_Answer::FLD_VALUE_TEXT => 'neu']]
        ));
        self::assertSame('neu', array_column($responseController->getAnswerList($response), 'value', 'label')['Neu']);
    }

    /**
     * the number of queries on the items of forms while $fn runs
     */
    protected function _countItemQueries(callable $fn): int
    {
        $profiler = Tinebase_Core::getDb()->getProfiler();
        $wasEnabled = $profiler->getEnabled();
        $profiler->setEnabled(true);
        $profiler->clear();
        try {
            $fn();
            $table = '`' . SQL_TABLE_PREFIX . Forms_Model_FormItem::TABLE_NAME . '`';
            return count(array_filter(
                $profiler->getQueryProfiles(Zend_Db_Profiler::SELECT) ?: [],
                fn(Zend_Db_Profiler_Query $query) => str_contains($query->getQuery(), $table)
            ));
        } finally {
            $profiler->clear();
            $profiler->setEnabled($wasEnabled);
        }
    }

    public function testFileUpload(): void
    {
        $form = $this->_createForm(withFileItems: true);
        $responseController = Forms_Controller_FormResponse::getInstance();
        $answers = $this->_getValidAnswers();
        $answers['upload'] = [Forms_Model_Answer::FLD_VALUE_NODE_ID => $this->_createTempFile('passport.pdf')];

        // without an owner that stores the files no upload is possible
        try {
            $responseController->create($this->_getResponse($form, $answers));
            self::fail('upload without owner accepted');
        } catch (Forms_Exception_Validation $e) {
            self::assertSame([$this->_ids['upload']], array_keys($e->getErrors()));
        }

        // the file is stored on save
        $owner = $this->_getFileOwner();
        $response = $responseController->create($this->_getResponse($form, $answers));
        $upload = $this->_getAnswer($response, 'upload');
        $nodeId = $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        self::assertSame('passport.pdf', $upload->{Forms_Model_Answer::FLD_VALUE_LABEL});
        $fs = Tinebase_FileSystem::getInstance();
        self::assertSame($owner->folder . '/passport.pdf', $fs->getPathOfNode($nodeId, true));
        self::assertTrue($responseController->referencesNode($response->getId(), $nodeId));
        self::assertFalse($responseController->referencesNode($response->getId(), $fs->stat($owner->folder)->getId()));

        // the same name again gets a new name (without validation: the single room is full)
        $responseController->doValidation(false);
        $second = $responseController->create($this->_getResponse($form, ['upload' => [
            Forms_Model_Answer::FLD_VALUE_NODE_ID => $this->_createTempFile('passport.pdf'),
        ]] + $this->_getValidAnswers()));
        self::assertSame(
            'passport (2).pdf',
            $this->_getAnswer($second, 'upload')->{Forms_Model_Answer::FLD_VALUE_LABEL}
        );

        $responseController->doValidation(true);

        // not allowed file, nothing is stored if the response has errors
        $filesBefore = count($fs->scanDir($owner->folder));
        foreach (
            [
                ['upload' => [Forms_Model_Answer::FLD_VALUE_NODE_ID => $this->_createTempFile('virus.exe')]]
                    + $this->_getValidAnswers(),
                ['upload' => [Forms_Model_Answer::FLD_VALUE_NODE_ID => $this->_createTempFile('other.pdf')]]
                    + array_diff_key($this->_getValidAnswers(), ['name' => true]),
            ] as $answers
        ) {
            try {
                $responseController->create($this->_getResponse($form, $answers));
                self::fail('invalid response accepted');
            } catch (Forms_Exception_Validation $e) {
                self::assertCount(1, $e->getErrors());
            }
        }
        self::assertCount($filesBefore, $fs->scanDir($owner->folder));

        // an unchanged file stays (with the name given by the server), another node of the filesystem is not accepted
        $this->_getAnswer($response, 'upload')->{Forms_Model_Answer::FLD_VALUE_LABEL} = 'fake.pdf';
        $response = $responseController->update($response);
        $upload = $this->_getAnswer($response, 'upload');
        self::assertSame($nodeId, $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID});
        self::assertSame('passport.pdf', $upload->{Forms_Model_Answer::FLD_VALUE_LABEL});
        $this->_setAnswer($response, 'upload', [
            Forms_Model_Answer::FLD_VALUE_NODE_ID => $fs->stat($owner->folder)->getId(),
        ]);
        try {
            $responseController->update($response);
            self::fail('foreign node accepted');
        } catch (Forms_Exception_Validation $e) {
            self::assertSame([$this->_ids['upload']], array_keys($e->getErrors()));
        }
    }

    public function testFileToAcknowledgeAndCopyForm(): void
    {
        $owner = $this->_getFileOwner();
        $formController = Forms_Controller_Form::getInstance();
        $form = $formController->getExpandedForm($this->_createForm(withFileItems: true)->getId());

        // the uploaded file is stored on save
        $ackItem = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['ack']);
        $ackItem->{Forms_Model_FormItem::FLD_CONFIG} = [
            Forms_ItemType_FileAck::CONFIG_NODE_ID => $this->_createTempFile('terms.pdf'),
        ];
        $form = $formController->update($form);
        $nodeId = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['ack'])
            ->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID];
        $fs = Tinebase_FileSystem::getInstance();
        self::assertSame($owner->folder . '/terms.pdf', $fs->getPathOfNode($nodeId, true));
        self::assertTrue($formController->referencesNode($form->getId(), $nodeId));
        self::assertSame('terms.pdf', $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['ack'])
            ->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_FILE_NAME]);

        // saved again: the file is in the folder already
        $form = $formController->update($formController->getExpandedForm($form->getId()));
        self::assertSame($nodeId, $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['ack'])
            ->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID]);
        self::assertCount(1, $fs->scanDir($owner->folder));

        // copy: new ids, rules point to the copies, no booked places, own copy of the file
        $this->_createResponse($form, $this->_getValidAnswers());
        $copyOwner = $this->_getFileOwner('Forms_Test_CopyOwner');
        $copy = $formController->getExpandedForm(
            $formController->copyForm($form, 'Forms_Test_CopyOwner', 'copy-owner')->getId()
        );
        self::assertSame('copy-owner', $copy->{Forms_Model_Form::FLD_OWNER_ID});
        $items = $copy->{Forms_Model_Form::FLD_ITEMS};
        self::assertCount($form->{Forms_Model_Form::FLD_ITEMS}->count(), $items);
        self::assertCount(0, array_intersect(
            $items->getArrayOfIds(),
            $form->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds()
        ));

        $roomCopy = $items->find(fn($item) => Forms_Controller::getLocalizedText(
            $item->{Forms_Model_FormItem::FLD_LABEL},
            'de'
        ) === 'Zimmer', null);
        $carCopy = $items->find(fn($item) => Forms_Controller::getLocalizedText(
            $item->{Forms_Model_FormItem::FLD_LABEL},
            'de'
        ) === 'Kennzeichen', null);
        $doubleCopy = $roomCopy->{Forms_Model_FormItem::FLD_CHOICES}->find(
            fn($choice) => 'Doppelzimmer'
                === Forms_Controller::getLocalizedText($choice->{Forms_Model_Choice::FLD_LABEL}, 'de'),
            null
        );
        $rule = $carCopy->{Forms_Model_FormItem::FLD_RULES}->getFirstRecord();
        self::assertSame($roomCopy->getId(), $rule->{Forms_Model_Rule::FLD_ITEM_ID});
        self::assertSame($doubleCopy->getId(), $rule->{Forms_Model_Rule::FLD_CHOICE_ID});
        self::assertSame(
            'Double room',
            Forms_Controller::getLocalizedText($doubleCopy->{Forms_Model_Choice::FLD_LABEL}, 'en')
        );
        foreach ($roomCopy->{Forms_Model_FormItem::FLD_CHOICES} as $choice) {
            self::assertEquals(0, $choice->{Forms_Model_Choice::FLD_BOOKED_PLACES});
        }

        $ackCopy = $items->find(Forms_Model_FormItem::FLD_TYPE, Forms_Model_FormItem::TYPE_FILE_ACK);
        $copyNodeId = $ackCopy->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID];
        self::assertNotSame($nodeId, $copyNodeId);
        self::assertSame($copyOwner->folder . '/terms.pdf', $fs->getPathOfNode($copyNodeId, true));
    }

    public function testItemsAndChoicesWithAnswersCannotBeDeleted(): void
    {
        $formController = Forms_Controller_Form::getInstance();
        $form = $formController->getExpandedForm($this->_createForm()->getId());
        $this->_createResponse($form, $this->_getValidAnswers());

        // changing texts and adding choices is allowed
        $form = $formController->getExpandedForm($form->getId());
        $room = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['room']);
        $room->{Forms_Model_FormItem::FLD_CHOICES}->addRecord(new Forms_Model_Choice([
            Forms_Model_Choice::FLD_LABEL   => [['language' => 'de', 'text' => 'Suite']],
            Forms_Model_Choice::FLD_SORTING => 3,
        ], true));
        $form = $formController->update($form);

        // a choice without answers can be deleted - with the conditions to it (like the editor does it), a condition to a
        // removed choice doesn't fit any more
        $form = $formController->getExpandedForm($form->getId());
        $room = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['room']);
        $room->{Forms_Model_FormItem::FLD_CHOICES}->removeById($this->_ids['double']);
        try {
            $formController->update($form);
            self::fail('a condition to a removed choice was kept');
        } catch (Tinebase_Exception_SystemGeneric $e) {
            self::assertStringContainsString('does not fit', $e->getMessage());
        }
        $car = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['car']);
        $rules = $car->{Forms_Model_FormItem::FLD_RULES};
        $car->{Forms_Model_FormItem::FLD_RULES} = array_values(array_filter(
            $rules instanceof Tinebase_Record_RecordSet ? $rules->toArray() : (array)$rules,
            fn(array $rule) => $rule[Forms_Model_Rule::FLD_CHOICE_ID] !== $this->_ids['double']
        ));
        $car->{Forms_Model_FormItem::FLD_VISIBILITY} = Forms_Model_FormItem::VISIBILITY_ALWAYS;
        $form = $formController->update($form);

        foreach (['single' => 'room', 'room' => null, 'car' => null] as $remove => $parent) {
            $form = $formController->getExpandedForm($form->getId());
            if ($parent) {
                $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids[$parent])
                    ->{Forms_Model_FormItem::FLD_CHOICES}->removeById($this->_ids[$remove]);
            } else {
                $form->{Forms_Model_Form::FLD_ITEMS}->removeById($this->_ids[$remove]);
            }
            if ('car' === $remove) {
                // no answer - the conditions of other questions to it are removed with it (like the editor does it)
                $parking = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['parking']);
                $parking->{Forms_Model_FormItem::FLD_RULES} = [];
                $parking->{Forms_Model_FormItem::FLD_REQUIRED} = Forms_Model_FormItem::REQUIRED_NO;
                $form = $formController->update($form);
                self::assertFalse((bool)$form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['car']));
                continue;
            }
            try {
                $formController->update($form);
                self::fail($remove . ' with answers was deleted');
            } catch (Tinebase_Exception_SystemGeneric $e) {
                self::assertStringContainsString('cannot be deleted', $e->getMessage());
            }
        }
    }

    public function testRegistryContainsItemTypes(): void
    {
        $registry = (new Forms_Frontend_Json())->getRegistryData();
        self::assertSame(array_keys(Forms_ItemType_Abstract::TYPES), array_keys($registry['itemTypes']));
        self::assertFalse($registry['itemTypes'][Forms_Model_FormItem::TYPE_SECTION]['expectsAnswer']);
        self::assertTrue($registry['itemTypes'][Forms_Model_FormItem::TYPE_DROPDOWN]['hasChoices']);
        self::assertSame(
            Forms_Model_Answer::FLD_VALUE_NODE_ID,
            $registry['itemTypes'][Forms_Model_FormItem::TYPE_FILE_UPLOAD]['valueField']
        );
        self::assertArrayHasKey('max_length', $registry['itemTypes'][Forms_Model_FormItem::TYPE_SHORT_TEXT]['config']);
    }

    public function testDateQuestions(): void
    {
        $this->_ids['day'] = Tinebase_Record_Abstract::generateUID();
        $this->_ids['start'] = Tinebase_Record_Abstract::generateUID();
        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_OWNER_MODEL   => 'Forms_Test_Owner',
            Forms_Model_Form::FLD_OWNER_ID      => Tinebase_Record_Abstract::generateUID(),
            Forms_Model_Form::FLD_ITEMS         => [[
                'id' => $this->_ids['day'], Forms_Model_FormItem::FLD_SORTING => 1,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_DATE,
                Forms_Model_FormItem::FLD_LABEL => [['language' => 'de', 'text' => 'Tag']],
                Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
            ], [
                'id' => $this->_ids['start'], Forms_Model_FormItem::FLD_SORTING => 2,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_DATE,
                Forms_Model_FormItem::FLD_LABEL => [['language' => 'de', 'text' => 'Beginn']],
                Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Date::CONFIG_WITH_TIME => true],
            ]],
        ]));

        $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        self::assertSame([$this->_ids['day'] => $translate->_('Please answer this question.')],
            $this->_getValidationErrors($form, []));
        self::assertSame([
            $this->_ids['day'] => $translate->_('Please enter a date.'),
            $this->_ids['start'] => $translate->_('Please enter a date and a time.'),
        ], $this->_getValidationErrors($form, [
            'day' => [Forms_Model_Answer::FLD_VALUE_TEXT => '2026-02-30'],
            'start' => [Forms_Model_Answer::FLD_VALUE_TEXT => '2026-12-24'],
        ]));

        // stored normalized, the text in the language of the response
        $response = $this->_createResponse($form, [
            'day' => [Forms_Model_Answer::FLD_VALUE_TEXT => '2026-12-24'],
            'start' => [Forms_Model_Answer::FLD_VALUE_TEXT => '2026-12-24T18:30:00'],
        ]);
        self::assertSame('2026-12-24 18:30', $this->_getAnswer($response, 'start')->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertSame('24.12.2026', $this->_getAnswer($response, 'day')->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame(
            '24.12.2026 18:30',
            $this->_getAnswer($response, 'start')->{Forms_Model_Answer::FLD_VALUE_LABEL}
        );
        // in another language: the date / short time format of the language
        $list = Forms_Controller_FormResponse::getInstance()->getAnswerList($response, 'en');
        self::assertSame(['Dec 24, 2026', 'Dec 24, 2026 6:30 PM'], array_column($list, 'value'));
    }

    /**
     * an app that owns forms is uninstalled: its forms and responses are deleted with their questions, options, texts
     * and answers - the forms and responses of other owners stay
     */
    public function testFormsOfAnUninstalledOwnerAreDeleted(): void
    {
        $db = Tinebase_Core::getDb();
        $table = fn(string $model) => SQL_TABLE_PREFIX . $model::getConfiguration()->getTableName();
        $count = fn(string $model, string $column, array $ids) => (int)$db->fetchOne($db->select()
            ->from($table($model), [new Zend_Db_Expr('COUNT(*)')])
            ->where($db->quoteIdentifier($column) . ' IN (?)', $ids ?: ['-']));
        $countModlog = fn(string $model, array $ids) => (int)$db->fetchOne($db->select()
            ->from(SQL_TABLE_PREFIX . 'timemachine_modlog', [new Zend_Db_Expr('COUNT(*)')])
            ->where($db->quoteIdentifier('record_type') . ' = ?', $model)
            ->where($db->quoteIdentifier('record_id') . ' IN (?)', $ids ?: ['-']));
        // changes of the form and the response: modlog with the old values
        $change = function (Forms_Model_Form $form, Forms_Model_FormResponse $response): void {
            $stored = Forms_Controller_Form::getInstance()->get($form->getId());
            $stored->{Forms_Model_Form::FLD_NAME} = 'renamed';
            Forms_Controller_Form::getInstance()->update($stored);
            $this->_setAnswer($response, 'name', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Berta']);
            Forms_Controller_FormResponse::getInstance()->update($response);
        };

        // a form and a response of another owner
        $otherForm = $this->_createForm();
        $otherResponse = $this->_createResponse($otherForm, $this->_getValidAnswers());
        $change($otherForm, $otherResponse);
        $otherRecords = [Forms_Model_Form::class => $otherForm, Forms_Model_FormResponse::class => $otherResponse];
        foreach ($otherRecords as $model => $record) {
            $db->update(
                $table($model),
                [$model::FLD_OWNER_MODEL => 'OtherApp_Model_Owner'],
                $db->quoteInto('id = ?', $record->getId())
            );
        }

        // the form and the response of the owner of the test (Forms_Test_Owner)
        $form = $this->_createForm();
        $response = $this->_createResponse($form, $this->_getValidAnswers());
        $itemIds = $form->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds();
        $choiceIds = [$this->_ids['single'], $this->_ids['double'], $this->_ids['breakfast'], $this->_ids['dinner']];
        self::assertSame(4, $count(Forms_Model_Choice::class, 'id', $choiceIds));
        self::assertGreaterThan(0, $count(Forms_Model_ChoiceLocalization::class, 'record_id', $choiceIds));
        self::assertGreaterThan(0, $count(Forms_Model_Answer::class, Forms_Model_Answer::FLD_RESPONSE_ID, [
            $response->getId()
        ]));
        $change($form, $response);
        self::assertGreaterThan(0, $countModlog(Forms_Model_Form::class, [$form->getId()]));
        self::assertGreaterThan(0, $countModlog(Forms_Model_FormResponse::class, [$response->getId()]));
        // a record attachment of the response (e.g. the file of an answer to a form of the app)
        $fs = Tinebase_FileSystem::getInstance();
        $attachmentPath = Tinebase_FileSystem_RecordAttachments::getInstance()
            ->getRecordAttachmentPath($response, true) . '/answer.txt';
        $handle = $fs->fopen($attachmentPath, 'w');
        fwrite($handle, 'answer');
        $fs->fclose($handle);
        self::assertTrue($fs->fileExists($attachmentPath));

        $uninstalledApp = new Tinebase_Model_Application(['name' => 'Forms_Test'], true);
        Forms_Setup_Uninitialize::applicationUninstalled($uninstalledApp);

        self::assertSame(0, $count(Forms_Model_Form::class, 'id', [$form->getId()]));
        self::assertSame(0, $count(Forms_Model_FormItem::class, 'id', $itemIds));
        self::assertSame(0, $count(Forms_Model_FormItemLocalization::class, 'record_id', $itemIds));
        self::assertSame(0, $count(Forms_Model_Choice::class, 'id', $choiceIds));
        self::assertSame(0, $count(Forms_Model_ChoiceLocalization::class, 'record_id', $choiceIds));
        self::assertSame(0, $count(Forms_Model_FormResponse::class, 'id', [$response->getId()]));
        self::assertSame(0, $count(Forms_Model_Answer::class, Forms_Model_Answer::FLD_RESPONSE_ID, [
            $response->getId()
        ]));
        // no modlog and no attachments of the deleted records
        foreach (
            [
                Forms_Model_Form::class         => [$form->getId()],
                Forms_Model_FormItem::class     => $itemIds,
                Forms_Model_Choice::class       => $choiceIds,
                Forms_Model_FormResponse::class => [$response->getId()],
            ] as $model => $ids
        ) {
            self::assertSame(0, $countModlog($model, $ids), $model);
        }
        $fs->clearStatCache();
        self::assertFalse($fs->fileExists($attachmentPath));

        // the other owner keeps its form and response
        self::assertSame(1, $count(Forms_Model_Form::class, 'id', [$otherForm->getId()]));
        self::assertSame(
            $otherForm->{Forms_Model_Form::FLD_ITEMS}->count(),
            $count(Forms_Model_FormItem::class, Forms_Model_FormItem::FLD_FORM_ID, [$otherForm->getId()])
        );
        self::assertSame(1, $count(Forms_Model_FormResponse::class, 'id', [$otherResponse->getId()]));
        self::assertGreaterThan(0, $countModlog(Forms_Model_Form::class, [$otherForm->getId()]));
        self::assertGreaterThan(0, $countModlog(Forms_Model_FormResponse::class, [$otherResponse->getId()]));
        self::assertSame(
            $otherResponse->{Forms_Model_FormResponse::FLD_ANSWERS}->count(),
            $count(Forms_Model_Answer::class, Forms_Model_Answer::FLD_RESPONSE_ID, [$otherResponse->getId()])
        );
    }

    /**
     * items: name (required, max 5), nights (number 1-10, integer), room (single choice, required: single with 1
     * place, double), extras (multi choice, max 1: breakfast, dinner), car (shown / required if double room),
     * parking (number, required if car answered), consent (required)
     */
    protected function _createForm(bool $withFileItems = false): Forms_Model_Form
    {
        $keys = ['name', 'nights', 'room', 'single', 'double', 'extras', 'breakfast', 'dinner', 'car', 'parking',
            'consent', 'upload', 'ack'];
        foreach ($keys as $key) {
            $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $this->_ids['unknown'] = 'unknown-item';

        $label = fn(string $de, ?string $en = null) => array_values(array_filter([
            ['language' => 'de', 'text' => $de],
            $en ? ['language' => 'en', 'text' => $en] : null,
        ]));
        $items = [[
            'id' => $this->_ids['name'], Forms_Model_FormItem::FLD_SORTING => 1,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL => $label('Name', 'Name'),
            Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_ShortText::CONFIG_MAX_LENGTH => 5],
        ], [
            'id' => $this->_ids['nights'], Forms_Model_FormItem::FLD_SORTING => 2,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_NUMBER,
            Forms_Model_FormItem::FLD_LABEL => $label('Nächte', 'Nights'),
            Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Number::CONFIG_MIN => 1,
                Forms_ItemType_Number::CONFIG_MAX => 10, Forms_ItemType_Number::CONFIG_INTEGER => true],
        ], [
            'id' => $this->_ids['room'], Forms_Model_FormItem::FLD_SORTING => 3,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            Forms_Model_FormItem::FLD_LABEL => $label('Zimmer', 'Room'),
            Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CHOICES => [[
                'id' => $this->_ids['single'], Forms_Model_Choice::FLD_SORTING => 1,
                Forms_Model_Choice::FLD_LABEL => $label('Einzelzimmer', 'Single room'),
                Forms_Model_Choice::FLD_TOTAL_PLACES => 1,
            ], [
                'id' => $this->_ids['double'], Forms_Model_Choice::FLD_SORTING => 2,
                Forms_Model_Choice::FLD_LABEL => $label('Doppelzimmer', 'Double room'),
            ]],
        ], [
            'id' => $this->_ids['extras'], Forms_Model_FormItem::FLD_SORTING => 4,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_MULTI_CHOICE,
            Forms_Model_FormItem::FLD_LABEL => $label('Extras', 'Extras'),
            Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_MultiChoice::CONFIG_MAX_CHOICES => 1],
            Forms_Model_FormItem::FLD_CHOICES => [[
                'id' => $this->_ids['breakfast'], Forms_Model_Choice::FLD_SORTING => 1,
                Forms_Model_Choice::FLD_LABEL => $label('Frühstück', 'Breakfast'),
            ], [
                'id' => $this->_ids['dinner'], Forms_Model_Choice::FLD_SORTING => 2,
                Forms_Model_Choice::FLD_LABEL => $label('Abendessen', 'Dinner'),
            ]],
        ], [
            'id' => $this->_ids['car'], Forms_Model_FormItem::FLD_SORTING => 5,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL => $label('Kennzeichen', 'Licence plate'),
            Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_VISIBILITY => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES => [[
                Forms_Model_Rule::FLD_ITEM_ID => $this->_ids['room'],
                Forms_Model_Rule::FLD_CHOICE_ID => $this->_ids['double'],
                Forms_Model_Rule::FLD_OPERATOR => Forms_Model_Rule::OPERATOR_CHOSEN,
            ]],
        ], [
            'id' => $this->_ids['parking'], Forms_Model_FormItem::FLD_SORTING => 6,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_NUMBER,
            Forms_Model_FormItem::FLD_LABEL => $label('Parkplätze', 'Parking spaces'),
            Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_IF,
            Forms_Model_FormItem::FLD_RULES => [[
                Forms_Model_Rule::FLD_ITEM_ID => $this->_ids['car'],
                Forms_Model_Rule::FLD_OPERATOR => Forms_Model_Rule::OPERATOR_ANSWERED,
            ]],
        ], [
            'id' => Tinebase_Record_Abstract::generateUID(), Forms_Model_FormItem::FLD_SORTING => 7,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_SECTION,
            Forms_Model_FormItem::FLD_LABEL => $label('Rechtliches', 'Legal'),
        ], [
            'id' => $this->_ids['consent'], Forms_Model_FormItem::FLD_SORTING => 8,
            Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_CONSENT,
            Forms_Model_FormItem::FLD_LABEL => $label('Einverstanden', 'Agreed'),
            Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES,
            // a single checkbox that has to be ticked (terms)
            Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => false],
        ]];
        if ($withFileItems) {
            $items[] = [
                'id' => $this->_ids['upload'], Forms_Model_FormItem::FLD_SORTING => 9,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_FILE_UPLOAD,
                Forms_Model_FormItem::FLD_LABEL => $label('Ausweis', 'Passport'),
            ];
            $items[] = [
                'id' => $this->_ids['ack'], Forms_Model_FormItem::FLD_SORTING => 10,
                Forms_Model_FormItem::FLD_TYPE => Forms_Model_FormItem::TYPE_FILE_ACK,
                Forms_Model_FormItem::FLD_LABEL => $label('AGB gelesen', 'Terms read'),
            ];
        }

        return Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_OWNER_MODEL => 'Forms_Test_Owner',
            Forms_Model_Form::FLD_OWNER_ID    => 'test-owner',
            Forms_Model_Form::FLD_ITEMS       => $items,
        ]));
    }

    protected function _getValidAnswers(): array
    {
        return [
            'name'      => [Forms_Model_Answer::FLD_VALUE_TEXT => 'Anna'],
            'nights'    => [Forms_Model_Answer::FLD_VALUE_NUMBER => 3],
            'room'      => [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['single']]],
            'extras'    => [Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids['breakfast']]],
            'consent'   => [Forms_Model_Answer::FLD_VALUE_BOOL => true],
        ];
    }

    protected function _getResponse(Forms_Model_Form $form, array $answers): Forms_Model_FormResponse
    {
        $answerData = [];
        foreach ($answers as $key => $value) {
            $answerData[] = [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids[$key]] + $value;
        }
        return new Forms_Model_FormResponse([
            Forms_Model_FormResponse::FLD_FORM_ID     => $form->getId(),
            Forms_Model_FormResponse::FLD_OWNER_MODEL => 'Forms_Test_Owner',
            Forms_Model_FormResponse::FLD_OWNER_ID    => Tinebase_Record_Abstract::generateUID(),
            Forms_Model_FormResponse::FLD_LANGUAGE    => 'de',
            Forms_Model_FormResponse::FLD_ANSWERS     => $answerData,
        ]);
    }

    protected function _createResponse(Forms_Model_Form $form, array $answers): Forms_Model_FormResponse
    {
        $response = Forms_Controller_FormResponse::getInstance()->create($this->_getResponse($form, $answers));
        return Forms_Controller_FormResponse::getInstance()->get($response->getId());
    }

    /**
     * @return array<string, string>
     */
    protected function _getValidationErrors(Forms_Model_Form $form, array $answers): array
    {
        try {
            Forms_Controller_FormResponse::getInstance()->validate($this->_getResponse($form, $answers));
        } catch (Forms_Exception_Validation $e) {
            return $e->getErrors();
        }
        return [];
    }

    protected function _findAnswer(Forms_Model_FormResponse $response, string $key): ?Forms_Model_Answer
    {
        return $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $this->_ids[$key],
            null
        );
    }

    protected function _getAnswer(Forms_Model_FormResponse $response, string $key): Forms_Model_Answer
    {
        $answer = $this->_findAnswer($response, $key);
        self::assertInstanceOf(Forms_Model_Answer::class, $answer, 'no answer for ' . $key);
        return $answer;
    }

    protected function _setAnswer(Forms_Model_FormResponse $response, string $key, array $value): void
    {
        if ($answer = $this->_findAnswer($response, $key)) {
            $response->{Forms_Model_FormResponse::FLD_ANSWERS}->removeRecord($answer);
        }
        $response->{Forms_Model_FormResponse::FLD_ANSWERS}->addRecord(new Forms_Model_Answer(
            [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids[$key]] + $value,
            true
        ));
    }

    protected function _getBookedPlaces(string $key): int
    {
        return (int)Forms_Controller_Choice::getInstance()->get($this->_ids[$key])
            ->{Forms_Model_Choice::FLD_BOOKED_PLACES};
    }

    protected function _createTempFile(string $name): string
    {
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'content of ' . $name);
        return Tinebase_TempFile::getInstance()->createTempFile($path, $name)->getId();
    }

    /**
     * an owner for the files of the forms / responses of the owner model, with an own folder
     */
    protected function _getFileOwner(string $ownerModel = 'Forms_Test_Owner'): Forms_Controller_FileOwnerInterface
    {
        $fs = Tinebase_FileSystem::getInstance();
        $folder = $fs->getApplicationBasePath(Filemanager_Config::APP_NAME, Tinebase_FileSystem::FOLDER_TYPE_SHARED)
            . '/formsTest' . Tinebase_Record_Abstract::generateUID(8);
        $fs->mkdir($folder);

        $owner = new class ($folder) implements Forms_Controller_FileOwnerInterface {
            public function __construct(public string $folder)
            {
            }

            public function getFormsFileFolder(
                Forms_Model_Form|Forms_Model_FormResponse $record,
                Forms_Model_FormItem $item
            ): string {
                return $this->folder;
            }

            public function isFormsFileAllowed(Tinebase_Model_TempFile $tempFile, Forms_Model_FormItem $item): bool
            {
                return str_ends_with((string)$tempFile->name, '.pdf');
            }
        };
        Forms_Controller::setFileOwner($ownerModel, $owner);
        $this->_ownerModels[] = $ownerModel;
        return $owner;
    }
}
