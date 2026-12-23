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
 * test of EventManager_Setup_EventTemplates: the templates with their forms in German and English, the files to
 * acknowledge and the conditions of the questions
 *
 * @package     EventManager
 * @subpackage  Test
 */
class EventManager_Setup_EventTemplatesTest extends TestCase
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
        EventManager_Setup_EventTemplates::getInstance()->unsetInstance();
        parent::tearDown();
    }

    public function testCreateTemplates(): void
    {
        $this->_restoreAcl = EventManager_Controller::setAclChecks(false);
        $this->_restoreFormsAcl = Forms_Controller::setAclChecks(false);
        $controller = EventManager_Controller_Event::getInstance();
        // the templates of the installation (the names of the events are unique), restored by the rollback
        $controller->delete($controller->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
                ['field' => EventManager_Model_Event::FLD_IS_TEMPLATE, 'operator' => 'equals', 'value' => true],
            ]),
            null,
            false,
            true
        ));
        $this->assertFalse(EventManager_Setup_EventTemplates::hasBeenRun());
        $secret = EventManager_Config::getInstance()->get(EventManager_Config::JWT_SECRET);

        EventManager_Setup_EventTemplates::getInstance()->createTemplates();

        $this->assertTrue(EventManager_Setup_EventTemplates::hasBeenRun());
        $this->assertSame($secret, EventManager_Config::getInstance()->get(EventManager_Config::JWT_SECRET));

        $templates = $controller->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
                ['field' => EventManager_Model_Event::FLD_IS_TEMPLATE, 'operator' => 'equals', 'value' => true],
            ])
        );
        Tinebase_Record_Expander::expandRecords($templates);
        $forms = [];
        foreach ($templates as $template) {
            $name = $this->_getText($template->{EventManager_Model_Event::FLD_NAME}, 'en');
            $this->assertNotEmpty($this->_getText($template->{EventManager_Model_Event::FLD_NAME}, 'de'), $name);
            $this->assertNotEmpty(
                $this->_getText($template->{EventManager_Model_Event::FLD_DESCRIPTION}, 'en'),
                $name
            );
            $forms[$name] = Forms_Controller_Form::getInstance()->getExpandedForm(
                $template->getIdFromProperty(EventManager_Model_Event::FLD_FORM)
            );
        }
        // name => number of items, files to acknowledge
        $expected = [
            'First Communion'       => [13, 1],
            "Children's Bible Day"  => [5, 0],
            'Tent camp'             => [27, 2],
        ];
        $this->assertEqualsCanonicalizing(array_keys($expected), array_keys($forms));

        foreach ($expected as $name => [$itemCount, $fileAckCount]) {
            $items = $forms[$name]->{Forms_Model_Form::FLD_ITEMS};
            $this->assertCount($itemCount, $items, $name);
            $fileAcks = 0;
            foreach ($items as $item) {
                $label = $this->_getText($item->{Forms_Model_FormItem::FLD_LABEL}, 'de');
                $this->assertNotEmpty($label, $name);
                $this->assertNotEmpty($this->_getText($item->{Forms_Model_FormItem::FLD_LABEL}, 'en'), $label);
                foreach ($item->{Forms_Model_FormItem::FLD_CHOICES} ?? [] as $choice) {
                    $this->assertNotEmpty($this->_getText($choice->{Forms_Model_Choice::FLD_LABEL}, 'en'), $label);
                }
                if (Forms_Model_FormItem::TYPE_FILE_ACK === $item->{Forms_Model_FormItem::FLD_TYPE}) {
                    $fileAcks++;
                    // a placeholder to replace, stored with the template
                    $nodeId = $item->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID];
                    $node = Tinebase_FileSystem::getInstance()->get($nodeId);
                    $this->assertStringEndsWith('.txt', $node->name, $label);
                    $this->assertNotSame('test.txt', $node->name, $label);
                    $this->assertStringContainsString(
                        'Platzhalter',
                        (string)file_get_contents(
                            'tine20://' . Tinebase_FileSystem::getInstance()->getPathOfNode($node, true)
                        ),
                        $label
                    );
                }
            }
            $this->assertSame($fileAckCount, $fileAcks, $name);
        }

        // the swimming badge is asked for swimmers only
        $items = [];
        foreach ($forms['Tent camp']->{Forms_Model_Form::FLD_ITEMS} as $item) {
            $items[$this->_getText($item->{Forms_Model_FormItem::FLD_LABEL}, 'en')] = $item;
        }
        $swimmer = $items["The child's swimming skills"]->{Forms_Model_FormItem::FLD_CHOICES}->find(
            fn(Forms_Model_Choice $choice) => 'My child can swim'
                === $this->_getText($choice->{Forms_Model_Choice::FLD_LABEL}, 'en'),
            null
        );
        $rule = $items['My child has the following swimming badge']->{Forms_Model_FormItem::FLD_RULES}
            ->getFirstRecord();
        $this->assertSame($items["The child's swimming skills"]->getId(), $rule->{Forms_Model_Rule::FLD_ITEM_ID});
        $this->assertSame($swimmer->getId(), $rule->{Forms_Model_Rule::FLD_CHOICE_ID});
        // vegetarian is one of the meals
        $this->assertCount(2, $items['Meals']->{Forms_Model_FormItem::FLD_CHOICES});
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
