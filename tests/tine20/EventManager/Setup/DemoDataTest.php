<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * test of EventManager_Setup_DemoData: the events with their forms, the registrations (status, registrant, answers,
 * places, uploads) and the evaluation of the answers
 *
 * @package     EventManager
 * @subpackage  Test
 */
class EventManager_Setup_DemoDataTest extends TestCase
{
    protected ?Closure $_restoreAcl = null;
    protected ?Closure $_restoreFormsAcl = null;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(EventManager_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        foreach (['_restoreFormsAcl', '_restoreAcl'] as $restore) {
            if ($this->{$restore}) {
                ($this->{$restore})();
                $this->{$restore} = null;
            }
        }
        parent::tearDown();
    }

    public function testCreateDemoData(): void
    {
        $this->_restoreAcl = EventManager_Controller::setAclChecks(false);
        $existing = EventManager_Controller_Event::getInstance()->search();
        Tinebase_Record_Expander::expandRecords($existing);
        foreach ($existing as $event) {
            if ('Family weekend at the lake' === $this->_getText($event->{EventManager_Model_Event::FLD_NAME}, 'en')) {
                // the names of the events are unique
                self::markTestSkipped('needs an installation without the demo data of EventManager');
            }
        }

        $start = Tinebase_DateTime::now()->subSecond(1);
        ob_start();
        try {
            $result = (new EventManager_Setup_DemoData())->createDemoData(['locale' => 'en']);
        } finally {
            ob_end_clean();
        }
        $this->assertTrue($result);
        $this->assertTrue(EventManager_Setup_DemoData::hasBeenRun());

        $this->_restoreFormsAcl = Forms_Controller::setAclChecks(false);
        // the events of this run (the installation may have the demo data already)
        $events = [];
        $created = EventManager_Controller_Event::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
                ['field' => 'creation_time', 'operator' => 'after_or_equals', 'value' => $start],
                ['field' => EventManager_Model_Event::FLD_IS_TEMPLATE, 'operator' => 'equals', 'value' => false],
            ])
        );
        Tinebase_Record_Expander::expandRecords($created);
        foreach ($created as $event) {
            $events[$this->_getText($event->{EventManager_Model_Event::FLD_NAME}, 'en')] = $event;
        }
        $summerCamp = 'Summer camp for teenagers ' . ((int)Tinebase_DateTime::now()->format('Y') + 1);
        $this->assertEqualsCanonicalizing([
            'Family weekend at the lake',
            'Calligraphy for beginners',
            'First aid for children',
            'Climate protection in everyday life',
            $summerCamp,
        ], array_keys($events));

        // name => [confirmed, waiting list, deregistered, responses of the evaluation (null: no form)]
        $expected = [
            'Family weekend at the lake'            => [12, 0, 0, 12],
            'Calligraphy for beginners'             => [8, 2, 1, 10],
            'First aid for children'                => [6, 0, 0, 6],
            'Climate protection in everyday life'   => [10, 0, 0, 9],
            $summerCamp                             => [0, 0, 0, null],
        ];
        $json = new EventManager_Frontend_Json();
        foreach ($expected as $name => [$confirmed, $waiting, $deregistered, $responses]) {
            $statuses = array_count_values(array_map(
                'strval',
                $this->_getRegistrations($events[$name])->{EventManager_Model_Registration::FLD_STATUS}
            ));
            $this->assertSame(
                ['1' => $confirmed, '2' => $waiting, '3' => $deregistered],
                [
                    '1' => $statuses['1'] ?? 0,
                    '2' => $statuses['2'] ?? 0,
                    '3' => $statuses['3'] ?? 0,
                ],
                $name
            );
            $evaluation = $json->getEventEvaluation($events[$name]->getId());
            $this->assertSame($responses, $evaluation['responses'] ?? null, $name);
        }

        $this->assertTrue($events['Family weekend at the lake']->{EventManager_Model_Event::FLD_START}
            ->isLater(Tinebase_DateTime::now()));
        $this->assertTrue(Tinebase_DateTime::now()
            ->isLater($events['Climate protection in everyday life']->{EventManager_Model_Event::FLD_START}));
        $this->assertTrue((bool)$events[$summerCamp]->{EventManager_Model_Event::FLD_UNLIMITED_PLACES});

        $this->_assertFamilyWeekend($events['Family weekend at the lake']);
        $this->_assertCalligraphyWorkshop($events['Calligraphy for beginners']);
        $this->_assertFirstAidCourse($events['First aid for children']);
    }

    /**
     * the parents register their children: one registrant for the registrations of a family
     */
    protected function _assertFamilyWeekend(EventManager_Model_Event $event): void
    {
        $byParticipant = $this->_getRegistrationsByParticipant($event);
        $anna = $byParticipant['Anna Becker'];
        $this->assertFalse((bool)$anna->{EventManager_Model_Registration::FLD_HAS_REGISTRANT});
        foreach (['Jonas Becker', 'Mia Becker'] as $child) {
            $registration = $byParticipant[$child];
            $this->assertTrue((bool)$registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT}, $child);
            $this->assertTrue(
                (bool)$registration->{EventManager_Model_Registration::FLD_REGISTRANT_IS_LEGAL_GUARDIAN},
                $child
            );
            $this->assertSame(
                $anna->getIdFromProperty(EventManager_Model_Registration::FLD_REGISTRANT),
                $registration->getIdFromProperty(EventManager_Model_Registration::FLD_REGISTRANT),
                $child
            );
        }
        // the participants are linked to their contacts, without e-mail address (no e-mails sent)
        $participant = $anna->{EventManager_Model_Registration::FLD_PARTICIPANT};
        $this->assertNotEmpty($participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
        $this->assertEmpty($participant->email);
        $this->assertSame(
            'en',
            $byParticipant['Oliver Clarke']->{EventManager_Model_Registration::FLD_FORM_RESPONSE}
                ->{Forms_Model_FormResponse::FLD_LANGUAGE}
        );
    }

    /**
     * the pen holders (4 places) are booked out, the place of the deregistered participant is free again
     */
    protected function _assertCalligraphyWorkshop(EventManager_Model_Event $event): void
    {
        $form = Forms_Controller_Form::getInstance()->getExpandedForm(
            $event->getIdFromProperty(EventManager_Model_Event::FLD_FORM)
        );
        $pens = null;
        foreach ($form->{Forms_Model_Form::FLD_ITEMS} as $item) {
            $pens ??= $item->{Forms_Model_FormItem::FLD_CHOICES}?->find(
                fn(Forms_Model_Choice $choice) => 'Pen holder with nibs'
                    === $this->_getText($choice->{Forms_Model_Choice::FLD_LABEL}, 'en'),
                null
            );
        }
        $this->assertNotNull($pens);
        $this->assertSame(4, (int)$pens->{Forms_Model_Choice::FLD_TOTAL_PLACES});
        $this->assertSame(4, (int)$pens->{Forms_Model_Choice::FLD_BOOKED_PLACES});

        $sophie = $this->_getRegistrationsByParticipant($event)['Sophie Wolf'];
        $this->assertSame('3', (string)$sophie->{EventManager_Model_Registration::FLD_STATUS});
        $this->assertCount(0, $sophie->{EventManager_Model_Registration::FLD_FORM_RESPONSE}
            ?->{Forms_Model_FormResponse::FLD_ANSWERS} ?? []);
    }

    /**
     * two appointments, the uploaded confirmations are stored with the registrations
     */
    protected function _assertFirstAidCourse(EventManager_Model_Event $event): void
    {
        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        Tinebase_Record_Expander::expandRecord($event);
        $this->assertCount(2, $event->{EventManager_Model_Event::FLD_APPOINTMENTS});

        $uploads = 0;
        foreach ($this->_getRegistrations($event) as $registration) {
            $response = $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE};
            foreach ($response->{Forms_Model_FormResponse::FLD_ANSWERS} as $answer) {
                if (empty($answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID})) {
                    continue;
                }
                $uploads++;
                $path = Tinebase_FileSystem::getInstance()->getPathOfNode(
                    $answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID},
                    true
                );
                $this->assertStringContainsString('/folders/', $path);
                $this->assertStringEndsWith('.txt', $path);
            }
        }
        $this->assertSame(2, $uploads);
    }

    protected function _getRegistrations(EventManager_Model_Event $event): Tinebase_Record_RecordSet
    {
        $registrations = EventManager_Controller_Registration::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                [
                    'field' => EventManager_Model_Registration::FLD_EVENT_ID,
                    'operator' => 'equals',
                    'value' => $event->getId(),
                ],
            ])
        );
        Tinebase_Record_Expander::expandRecords($registrations);
        return $registrations;
    }

    /**
     * @return array<string, EventManager_Model_Registration> full name of the participant => registration
     */
    protected function _getRegistrationsByParticipant(EventManager_Model_Event $event): array
    {
        $result = [];
        foreach ($this->_getRegistrations($event) as $registration) {
            $participant = $registration->{EventManager_Model_Registration::FLD_PARTICIPANT};
            $result[$participant->n_given . ' ' . $participant->n_family] = $registration;
        }
        return $result;
    }

    /**
     * the text of a localized property in the language
     */
    protected function _getText($localizations, string $language): ?string
    {
        foreach ($localizations ?? [] as $localization) {
            $localization = $localization instanceof Tinebase_Record_Interface
                ? $localization->toArray()
                : $localization;
            if ($language === ($localization[Tinebase_Record_PropertyLocalization::FLD_LANGUAGE] ?? null)) {
                return $localization[Tinebase_Record_PropertyLocalization::FLD_TEXT] ?? null;
            }
        }
        return null;
    }
}
