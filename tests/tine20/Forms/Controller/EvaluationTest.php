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
 * Test class for Forms_Controller_Evaluation
 */
class Forms_Controller_EvaluationTest extends TestCase
{
    use Forms_AppFormTestTrait;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
        $this->_ids = [];
    }

    protected function tearDown(): void
    {
        // the chunk size of the tests
        Forms_Controller_Evaluation::destroyInstance();
        parent::tearDown();
    }

    public function testEvaluationOfAllItemTypes(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);

        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'en');
        self::assertSame(3, $evaluation['responses']);
        self::assertSame('en', $evaluation['language']);
        $items = array_column($evaluation['items'], null, 'item_id');
        // the text without answer is not evaluated
        self::assertSame(
            [$this->_ids['section'], $this->_ids['name'], $this->_ids['room'], $this->_ids['extras'],
                $this->_ids['nights'], $this->_ids['arrival'], $this->_ids['terms'], $this->_ids['photos'],
                $this->_ids['upload'], $this->_ids['remarks']],
            array_column($evaluation['items'], 'item_id')
        );

        $section = $items[$this->_ids['section']];
        self::assertSame(Forms_Controller_Evaluation::KIND_SECTION, $section['kind']);
        self::assertSame('Personal', $section['label']);
        self::assertSame([], $section['rows']);

        // texts: the same text in other case / with spaces counts as one, the most frequent first
        $name = $items[$this->_ids['name']];
        self::assertSame(Forms_Controller_Evaluation::KIND_TEXTS, $name['kind']);
        self::assertSame(2, $name['indentation']);
        self::assertSame(3, $name['answered']);
        self::assertCount(2, $name['rows']);
        self::assertSame('anna', mb_strtolower($name['rows'][0]['label']));
        self::assertSame([2, 66.7], [$name['rows'][0]['count'], $name['rows'][0]['percent']]);
        self::assertSame(['Ben', 1, 33.3], array_values($name['rows'][1]));

        // all options in their order, also the ones nobody chose
        $room = $items[$this->_ids['room']];
        self::assertSame('Room', $room['label']);
        self::assertSame(3, $room['answered']);
        self::assertSame([
            ['label' => 'Single room', 'count' => 1, 'percent' => 33.3],
            ['label' => 'Double room', 'count' => 2, 'percent' => 66.7],
            ['label' => 'Suite', 'count' => 0, 'percent' => 0.0],
        ], $room['rows']);

        // several answers: the percentages of the answers of the question
        $extras = $items[$this->_ids['extras']];
        self::assertSame(2, $extras['answered']);
        self::assertSame([
            ['label' => 'Breakfast', 'count' => 2, 'percent' => 100.0],
            ['label' => 'Parking', 'count' => 1, 'percent' => 50.0],
        ], $extras['rows']);

        $nights = $items[$this->_ids['nights']];
        self::assertSame(Forms_Controller_Evaluation::KIND_NUMBER, $nights['kind']);
        self::assertSame(3, $nights['answered']);
        self::assertSame(
            ['Minimum' => 2, 'Maximum' => 5, 'Average' => 3.33, 'Median' => 3, 'Sum' => 10],
            array_column($nights['rows'], 'value', 'label')
        );
        self::assertSame('3.33', array_column($nights['rows'], 'text', 'label')['Average']);

        $arrival = $items[$this->_ids['arrival']];
        self::assertSame(2, $arrival['answered']);
        self::assertSame(
            ['Earliest' => '2026-06-15', 'Latest' => '2026-07-01'],
            array_column($arrival['rows'], 'value', 'label')
        );
        self::assertStringContainsString('2026', $arrival['rows'][0]['text']);

        // not ticked = no
        $terms = $items[$this->_ids['terms']];
        self::assertSame(Forms_Controller_Evaluation::KIND_YES_NO, $terms['kind']);
        self::assertSame(2, $terms['answered']);
        self::assertSame(3, $terms['shown']);
        self::assertSame([
            ['label' => 'Yes', 'count' => 2, 'percent' => 66.7],
            ['label' => 'No', 'count' => 1, 'percent' => 33.3],
        ], $terms['rows']);

        // yes / no: no is an answer, the percentages of the answers of the question
        $photos = $items[$this->_ids['photos']];
        self::assertSame(Forms_Controller_Evaluation::KIND_YES_NO, $photos['kind']);
        self::assertSame(2, $photos['answered']);
        // the base of the percent are its answers - nothing "shown"
        self::assertArrayNotHasKey('shown', $photos);
        self::assertSame([
            ['label' => 'Yes', 'count' => 1, 'percent' => 50.0],
            ['label' => 'No', 'count' => 1, 'percent' => 50.0],
        ], $photos['rows']);

        $upload = $items[$this->_ids['upload']];
        self::assertSame(Forms_Controller_Evaluation::KIND_FILES, $upload['kind']);
        self::assertSame(0, $upload['answered']);
        self::assertSame([], $upload['rows']);

        $remarks = $items[$this->_ids['remarks']];
        self::assertSame(2, $remarks['answered']);
        self::assertCount(1, $remarks['rows']);
        // the text of the first response (the order of responses of the same second is not defined)
        self::assertSame('quiet room', mb_strtolower($remarks['rows'][0]['label']));
        self::assertSame([2, 100.0], [$remarks['rows'][0]['count'], $remarks['rows'][0]['percent']]);
    }

    public function testEvaluationInTheLanguageOfTheForm(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);

        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'de');
        $items = array_column($evaluation['items'], null, 'item_id');
        self::assertSame('Zimmer', $items[$this->_ids['room']]['label']);
        self::assertSame(
            ['Einzelzimmer', 'Doppelzimmer', 'Suite'],
            array_column($items[$this->_ids['room']]['rows'], 'label')
        );
        // the average
        self::assertSame('3,33', $items[$this->_ids['nights']]['rows'][2]['text']);
        $tinebase = Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, new Zend_Locale('de'));
        self::assertSame(
            [$tinebase->_('Yes'), $tinebase->_('No')],
            array_column($items[$this->_ids['terms']]['rows'], 'label')
        );

        // a language the form has no texts in: the default language
        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'xx');
        self::assertSame(Forms_Controller::getDefaultLanguage(), $evaluation['language']);
    }

    /**
     * a single checkbox: "No" only of the responses that showed it - not of the responses in which a condition hid it
     * or that were sent before it existed (and not changed since)
     */
    public function testSingleCheckboxCountsTheResponsesThatShowedIt(): void
    {
        $form = $this->_createEvaluationForm();
        [, $ben] = $this->_createEvaluationResponses($form);

        // shown for a double room only
        $this->_ids['newsletter'] = Tinebase_Record_Abstract::generateUID();
        $form->{Forms_Model_Form::FLD_ITEMS}->addRecord(new Forms_Model_FormItem([
            'id'                                    => $this->_ids['newsletter'],
            Forms_Model_FormItem::FLD_SORTING       => 12,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_CONSENT,
            Forms_Model_FormItem::FLD_LABEL         => [['language' => 'en', 'text' => 'Newsletter']],
            Forms_Model_FormItem::FLD_CONFIG        => [Forms_ItemType_Consent::CONFIG_YES_NO => false],
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => [[
                Forms_Model_Rule::FLD_ITEM_ID   => $this->_ids['room'],
                Forms_Model_Rule::FLD_OPERATOR  => Forms_Model_Rule::OPERATOR_CHOSEN,
                Forms_Model_Rule::FLD_CHOICE_ID => $this->_ids['double'],
            ]],
        ], true));
        $form = Forms_Controller_Form::getInstance()->update($form);
        // the questions of the form two days ago, the three responses yesterday: before the checkbox existed
        $db = Tinebase_Core::getDb();
        $whereForm = fn(string $column) => $db->quoteInto($db->quoteIdentifier($column) . ' = ?', $form->getId());
        $db->update(
            SQL_TABLE_PREFIX . Forms_Model_FormItem::TABLE_NAME,
            ['creation_time' => Tinebase_DateTime::now()->subDay(2)->toString()],
            $whereForm(Forms_Model_FormItem::FLD_FORM_ID) . ' AND '
                . $db->quoteInto($db->quoteIdentifier('id') . ' != ?', $this->_ids['newsletter'])
        );
        $db->update(
            SQL_TABLE_PREFIX . Forms_Model_FormResponse::TABLE_NAME,
            ['creation_time' => Tinebase_DateTime::now()->subDay(1)->toString()],
            $whereForm(Forms_Model_FormResponse::FLD_FORM_ID)
        );
        // the response of Ben (a double room) was changed after the checkbox was added: shown, not ticked
        $db->update(
            SQL_TABLE_PREFIX . Forms_Model_FormResponse::TABLE_NAME,
            ['last_modified_time' => Tinebase_DateTime::now()->toString()],
            $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $ben->getId())
        );
        // the cached form of the evaluation is renewed by its seq only
        (new ReflectionProperty(Forms_Controller_Form::class, '_cachedForm'))
            ->setValue(Forms_Controller_Form::getInstance(), null);
        $form = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());

        // a single room: not shown - a double room: shown, not ticked / ticked
        $this->_createResponse($form, [$this->_choices('room', ['single'])]);
        $this->_createResponse($form, [$this->_choices('room', ['double'])]);
        $this->_createResponse($form, [
            $this->_choices('room', ['double']),
            $this->_answer('newsletter', true, Forms_Model_Answer::FLD_VALUE_BOOL),
        ]);

        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'en');
        self::assertSame(6, $evaluation['responses']);
        $items = array_column($evaluation['items'], null, 'item_id');
        // ticked in 1, not ticked in 2 (Ben's changed response and the new double room)
        self::assertSame(3, $items[$this->_ids['newsletter']]['shown']);
        self::assertSame([
            ['label' => 'Yes', 'count' => 1, 'percent' => 33.3],
            ['label' => 'No', 'count' => 2, 'percent' => 66.7],
        ], $items[$this->_ids['newsletter']]['rows']);
        // the checkbox shown in all responses: as before
        self::assertSame(6, $items[$this->_ids['terms']]['shown']);
        self::assertSame([2, 4], array_column($items[$this->_ids['terms']]['rows'], 'count'));
    }

    /**
     * one language for the generic words and the formats: the requested one - the texts of the form in a language it
     * has (here: French requested, the form has German and English texts)
     */
    public function testGenericWordsInTheRequestedLanguage(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);

        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'fr');
        self::assertSame(Forms_Controller::getDefaultLanguage(), $evaluation['language']);
        $items = array_column($evaluation['items'], null, 'item_id');
        $texts = Forms_Controller::getDefaultLanguage();
        self::assertSame(
            Forms_Controller::getLocalizedText($form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_ids['room'])
                ->{Forms_Model_FormItem::FLD_LABEL}, $texts),
            $items[$this->_ids['room']]['label']
        );
        $tinebase = Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, new Zend_Locale('fr'));
        self::assertSame(
            [$tinebase->_('Yes'), $tinebase->_('No')],
            array_column($items[$this->_ids['terms']]['rows'], 'label')
        );
        // a generic word of Forms and a date in the format of French (German: "Frühestes Datum", "15.06.2026") - the
        // numbers aren't checked, they are formatted the same in French and German here ("3,33")
        $forms = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, new Zend_Locale('fr'));
        self::assertSame(
            ['label' => $forms->_('Earliest'), 'value' => '2026-06-15', 'text' => '15 juin 2026'],
            $items[$this->_ids['arrival']]['rows'][0]
        );

        // the row of the other texts (with a limit, like the tab) too (German: "Weitere Antworten (1 Text)")
        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'fr', textLimit: 1);
        $nameRows = array_column($evaluation['items'], null, 'item_id')[$this->_ids['name']]['rows'];
        self::assertSame([
            'label'     => sprintf($forms->plural('Other answers (%d text)', 'Other answers (%d texts)', 1), 1),
            'count'     => 1,
            'percent'   => 33.3,
            'other'     => true,
        ], end($nameRows));
    }

    public function testAnswersOfADeletedOption(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);
        // the option of an answer that was deleted since (e.g. changed by an admin without validation)
        $db = Tinebase_Core::getDb();
        $db->update(
            SQL_TABLE_PREFIX . Forms_Model_Answer::TABLE_NAME,
            [Forms_Model_Answer::FLD_VALUE_CHOICES => json_encode([Tinebase_Record_Abstract::generateUID()])],
            $db->quoteInto($db->quoteIdentifier(Forms_Model_Answer::FLD_ITEM_ID) . ' = ?', $this->_ids['room'])
                . ' AND ' . $db->quoteInto(
                    $db->quoteIdentifier(Forms_Model_Answer::FLD_VALUE_CHOICES) . ' LIKE ?',
                    '%' . $this->_ids['single'] . '%'
                )
        );

        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'en');
        $room = array_column($evaluation['items'], null, 'item_id')[$this->_ids['room']];
        self::assertSame(
            ['Single room' => 0, 'Double room' => 2, 'Suite' => 0, 'Deleted option' => 1],
            array_column($room['rows'], 'count', 'label')
        );
    }

    public function testFormWithoutResponses(): void
    {
        // responses of another form don't count
        $this->_createEvaluationResponses($this->_createEvaluationForm());
        // the ids of the last form
        $form = $this->_createEvaluationForm();

        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, 'en');
        self::assertSame(0, $evaluation['responses']);
        $items = array_column($evaluation['items'], null, 'item_id');
        self::assertSame(0, $items[$this->_ids['room']]['answered']);
        self::assertSame([0, 0, 0], array_column($items[$this->_ids['room']]['rows'], 'count'));
        self::assertSame([0.0, 0.0], array_column($items[$this->_ids['terms']]['rows'], 'percent'));
        self::assertSame([], $items[$this->_ids['nights']]['rows']);
        self::assertSame([], $items[$this->_ids['name']]['rows']);
    }

    public function testResponsesWithTheirAnswers(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);
        // a deleted response doesn't count
        $deleted = $this->_createResponse($form, [$this->_answer('name', 'Deleted')]);
        $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->delete([$deleted->getId()]));

        // in chunks of 2: the answers of each response with it
        $this->_setChunkSize(2);
        $chunks = [];
        $names = [];
        $count = Forms_Controller_Evaluation::getInstance()->walkResponses(
            $form,
            function (Tinebase_Record_RecordSet $responses) use (&$chunks, &$names): void {
                $chunks[] = $responses->count();
                foreach ($responses as $response) {
                    $answers = $response->{Forms_Model_FormResponse::FLD_ANSWERS};
                    self::assertInstanceOf(Tinebase_Record_RecordSet::class, $answers);
                    $name = $answers->find(Forms_Model_Answer::FLD_ITEM_ID, $this->_ids['name']);
                    $names[] = trim(mb_strtolower((string)$name->{Forms_Model_Answer::FLD_VALUE_TEXT}));
                }
            }
        );
        self::assertSame(3, $count);
        self::assertSame([2, 1], $chunks);
        self::assertEqualsCanonicalizing(['anna', 'ben', 'anna'], $names);
    }

    public function testEvaluationInChunks(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);
        $controller = Forms_Controller_Evaluation::getInstance();
        $inOneChunk = $controller->evaluate($form, 'en');

        // the same evaluation when the responses are added up chunk by chunk, each chunk also for the caller
        $this->_setChunkSize(2);
        $chunks = [];
        $inChunks = $controller->evaluate(
            $form,
            'en',
            function (Tinebase_Record_RecordSet $responses) use (&$chunks): void {
                $chunks[] = $responses->count();
            }
        );
        self::assertSame([2, 1], $chunks);
        self::assertSame($inOneChunk, $inChunks);
        self::assertSame(3, $inChunks['responses']);
    }

    /**
     * the texts of a text question: with a limit the most frequent ones, the others in one row "other answers" - the
     * evaluation of the client (json api) has the limit, the exports have all texts
     */
    public function testTextsWithALimit(): void
    {
        $form = $this->_createEvaluationForm();
        $this->_createEvaluationResponses($form);
        foreach (['Carl', 'Dora', 'Emil'] as $name) {
            $this->_createResponse($form, [$this->_answer('name', $name)]);
        }
        $controller = Forms_Controller_Evaluation::getInstance();
        $nameRows = fn(array $evaluation) => array_column($evaluation['items'], 'rows', 'item_id')[$this->_ids['name']];

        // Anna twice (one with another case), Ben, Carl, Dora, Emil once
        self::assertCount(5, $nameRows($controller->evaluate($form, 'en')), 'all texts');

        $rows = $nameRows($controller->evaluate($form, 'en', textLimit: 2));
        self::assertCount(3, $rows, print_r($rows, true));
        self::assertSame(['anna', 2], [mb_strtolower($rows[0]['label']), $rows[0]['count']]);
        self::assertSame(['Ben', 1], [$rows[1]['label'], $rows[1]['count']]);
        self::assertTrue($rows[2]['other'] ?? false);
        self::assertSame(3, $rows[2]['count'], 'Carl, Dora and Emil');
        self::assertSame('Other answers (3 texts)', $rows[2]['label']);
        self::assertEquals(50.0, $rows[2]['percent'], '3 of the 6 answers');

        // one other text: singular
        $rows = $nameRows($controller->evaluate($form, 'en', textLimit: 4));
        self::assertSame('Other answers (1 text)', end($rows)['label']);
        $rows = $nameRows($controller->evaluate($form, 'de', textLimit: 4));
        self::assertSame('Weitere Antworten (1 Text)', end($rows)['label']);

        // the json api: the most frequent texts
        for ($i = 1; $i <= Forms_Controller_Evaluation::TEXT_LIMIT; $i++) {
            $this->_createResponse($form, [$this->_answer('name', sprintf('Person %02d', $i))]);
        }
        $rows = $nameRows((new Forms_Frontend_Json())->getFormEvaluation($form->getId(), 'en'));
        self::assertCount(Forms_Controller_Evaluation::TEXT_LIMIT + 1, $rows);
        self::assertTrue(end($rows)['other'] ?? false);
    }

    protected function _setChunkSize(int $size): void
    {
        $controller = Forms_Controller_Evaluation::getInstance();
        (new ReflectionProperty($controller, '_chunkSize'))->setValue($controller, $size);
    }

    /**
     * a form of the app with one question of each type (in a section)
     */
    protected function _createEvaluationForm(): Forms_Model_Form
    {
        foreach (['section', 'name', 'room', 'single', 'double', 'suite', 'extras', 'breakfast', 'parking', 'nights',
                'arrival', 'terms', 'photos', 'note', 'upload', 'remarks'] as $key) {
            $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $label = fn(string $de, string $en) => [
            ['language' => 'de', 'text' => $de],
            ['language' => 'en', 'text' => $en],
        ];
        $choices = fn(array $choices) => array_map(fn($key, $texts) => [
            'id'                            => $this->_ids[$key],
            Forms_Model_Choice::FLD_SORTING => array_search($key, array_keys($choices), true) + 1,
            Forms_Model_Choice::FLD_LABEL   => $label(...$texts),
        ], array_keys($choices), $choices);
        $item = fn(string $key, int $sorting, string $type, array $texts, array $data = []) => array_merge([
            'id'                                => $this->_ids[$key],
            Forms_Model_FormItem::FLD_SORTING   => $sorting,
            Forms_Model_FormItem::FLD_TYPE      => $type,
            Forms_Model_FormItem::FLD_LABEL     => $label(...$texts),
        ], $data);

        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_CONTAINER_ID  => $this->_getPersonalContainer(Forms_Model_Form::class)->getId(),
            Forms_Model_Form::FLD_NAME          => 'PHPUnit evaluation ' . Tinebase_Record_Abstract::generateUID(8),
            Forms_Model_Form::FLD_ITEMS         => [
                $item('section', 1, Forms_Model_FormItem::TYPE_SECTION, ['Persönliches', 'Personal']),
                $item('name', 2, Forms_Model_FormItem::TYPE_SHORT_TEXT, ['Name', 'Name'], [
                    Forms_Model_FormItem::FLD_INDENTATION => 2,
                ]),
                $item('room', 3, Forms_Model_FormItem::TYPE_SINGLE_CHOICE, ['Zimmer', 'Room'], [
                    Forms_Model_FormItem::FLD_CHOICES   => $choices([
                        'single'    => ['Einzelzimmer', 'Single room'],
                        'double'    => ['Doppelzimmer', 'Double room'],
                        'suite'     => ['Suite', 'Suite'],
                    ]),
                ]),
                $item('extras', 4, Forms_Model_FormItem::TYPE_MULTI_CHOICE, ['Extras', 'Extras'], [
                    Forms_Model_FormItem::FLD_CHOICES   => $choices([
                        'breakfast' => ['Frühstück', 'Breakfast'],
                        'parking'   => ['Parkplatz', 'Parking'],
                    ]),
                ]),
                $item('nights', 5, Forms_Model_FormItem::TYPE_NUMBER, ['Nächte', 'Nights']),
                $item('arrival', 6, Forms_Model_FormItem::TYPE_DATE, ['Anreise', 'Arrival']),
                // a single checkbox to tick
                $item('terms', 7, Forms_Model_FormItem::TYPE_CONSENT, ['AGB akzeptiert', 'Terms accepted'], [
                    Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => false],
                ]),
                // yes or no (the default)
                $item('photos', 8, Forms_Model_FormItem::TYPE_CONSENT, ['Fotos erlaubt', 'Photos allowed']),
                $item('note', 9, Forms_Model_FormItem::TYPE_TEXT, ['Hinweis', 'Note']),
                $item('upload', 10, Forms_Model_FormItem::TYPE_FILE_UPLOAD, ['Ausweis', 'Passport']),
                $item('remarks', 11, Forms_Model_FormItem::TYPE_LONG_TEXT, ['Bemerkungen', 'Remarks']),
            ],
        ]));
        return Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());
    }

    /**
     * Anna, Ben and "anna " (the same name in other case / with a space)
     *
     * @return Forms_Model_FormResponse[] in this order
     */
    protected function _createEvaluationResponses(Forms_Model_Form $form): array
    {
        $responses = [];
        $responses[] = $this->_createResponse($form, [
            $this->_answer('name', 'Anna'),
            $this->_choices('room', ['single']),
            $this->_choices('extras', ['breakfast', 'parking']),
            $this->_answer('nights', 2, Forms_Model_Answer::FLD_VALUE_NUMBER),
            $this->_answer('arrival', '2026-07-01'),
            $this->_answer('terms', true, Forms_Model_Answer::FLD_VALUE_BOOL),
            $this->_answer('photos', true, Forms_Model_Answer::FLD_VALUE_BOOL),
            $this->_answer('remarks', 'Quiet room'),
        ]);
        $responses[] = $this->_createResponse($form, [
            $this->_answer('name', 'Ben'),
            $this->_choices('room', ['double']),
            $this->_choices('extras', ['breakfast']),
            $this->_answer('nights', 5, Forms_Model_Answer::FLD_VALUE_NUMBER),
            $this->_answer('arrival', '2026-06-15'),
            $this->_answer('terms', true, Forms_Model_Answer::FLD_VALUE_BOOL),
            $this->_answer('photos', false, Forms_Model_Answer::FLD_VALUE_BOOL),
            $this->_answer('remarks', ' quiet ROOM '),
        ]);
        $responses[] = $this->_createResponse($form, [
            $this->_answer('name', 'anna '),
            $this->_choices('room', ['double']),
            $this->_answer('nights', 3, Forms_Model_Answer::FLD_VALUE_NUMBER),
        ]);
        return $responses;
    }

    protected function _createResponse(Forms_Model_Form $form, array $answers): Forms_Model_FormResponse
    {
        return $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->create(
            new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => Forms_Model_Form::class,
                Forms_Model_FormResponse::FLD_OWNER_ID      => $form->getId(),
                Forms_Model_FormResponse::FLD_LANGUAGE      => 'en',
                Forms_Model_FormResponse::FLD_ANSWERS       => $answers,
            ])
        ));
    }

    protected function _answer(string $key, mixed $value, string $field = Forms_Model_Answer::FLD_VALUE_TEXT): array
    {
        return [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids[$key], $field => $value];
    }

    protected function _choices(string $key, array $choiceKeys): array
    {
        return $this->_answer(
            $key,
            array_map(fn($choiceKey) => $this->_ids[$choiceKey], $choiceKeys),
            Forms_Model_Answer::FLD_VALUE_CHOICES
        );
    }
}
