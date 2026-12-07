<?php

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.wulff@metaways.de>
 */

/**
 * the form (Forms app) of the test events and helpers for the answers of the registrations
 *
 * items of the form (keys of $_formIds):
 * - extras: multi choice with the choice "breakfast" (10 places by default) - like the old checkbox option
 * - arrival: short text - like the old text input option
 * - diet: short text, shown only if "breakfast" is chosen
 * - upload: file upload (with files only)
 * - ack: file to acknowledge (with files only), a new temp file
 */
trait EventManager_FormTestTrait
{
    /**
     * @var array<string, string> key => id of the items / choices of the form of the last created test event
     */
    protected array $_formIds = [];

    /**
     * data of the form of an event (EventManager_Model_Event::FLD_FORM)
     */
    protected function _getFormData(
        bool $withFiles = false,
        ?int $breakfastPlaces = 10,
        bool $arrivalRequired = false
    ): Forms_Model_Form {
        foreach (['extras', 'breakfast', 'arrival', 'diet', 'upload', 'ack'] as $key) {
            $this->_formIds[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $label = fn(string $text) => [['language' => 'de', 'text' => $text]];

        $items = [[
            'id'                                    => $this->_formIds['extras'],
            Forms_Model_FormItem::FLD_SORTING       => 1,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_MULTI_CHOICE,
            Forms_Model_FormItem::FLD_LABEL         => $label('Extras'),
            Forms_Model_FormItem::FLD_CHOICES       => [[
                'id'                                    => $this->_formIds['breakfast'],
                Forms_Model_Choice::FLD_SORTING         => 1,
                Forms_Model_Choice::FLD_LABEL           => $label('Frühstück'),
                Forms_Model_Choice::FLD_PRICE           => 5,
                Forms_Model_Choice::FLD_TOTAL_PLACES    => $breakfastPlaces,
            ]],
        ], [
            'id'                                    => $this->_formIds['arrival'],
            Forms_Model_FormItem::FLD_SORTING       => 2,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL         => $label('Anreise'),
            Forms_Model_FormItem::FLD_REQUIRED      => $arrivalRequired
                ? Forms_Model_FormItem::REQUIRED_YES
                : Forms_Model_FormItem::REQUIRED_NO,
            Forms_Model_FormItem::FLD_CONFIG        => [Forms_ItemType_ShortText::CONFIG_MAX_LENGTH => 100],
        ], [
            'id'                                    => $this->_formIds['diet'],
            Forms_Model_FormItem::FLD_SORTING       => 3,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL         => $label('Ernährung'),
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => [[
                Forms_Model_Rule::FLD_ITEM_ID           => $this->_formIds['extras'],
                Forms_Model_Rule::FLD_CHOICE_ID         => $this->_formIds['breakfast'],
                Forms_Model_Rule::FLD_OPERATOR          => Forms_Model_Rule::OPERATOR_CHOSEN,
            ]],
        ]];
        if ($withFiles) {
            $items[] = [
                'id'                                    => $this->_formIds['upload'],
                Forms_Model_FormItem::FLD_SORTING       => 4,
                Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_FILE_UPLOAD,
                Forms_Model_FormItem::FLD_LABEL         => $label('Nachweis'),
            ];
            $items[] = [
                'id'                                    => $this->_formIds['ack'],
                Forms_Model_FormItem::FLD_SORTING       => 5,
                Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_FILE_ACK,
                Forms_Model_FormItem::FLD_LABEL         => $label('Bedingungen gelesen'),
                Forms_Model_FormItem::FLD_CONFIG        => [
                    Forms_ItemType_FileAck::CONFIG_NODE_ID  => $this->_getTempFile(null, 'conditions.txt')->getId(),
                ],
            ];
        }

        return new Forms_Model_Form([
            Forms_Model_Form::FLD_NAME  => 'phpunit form',
            Forms_Model_Form::FLD_ITEMS => $items,
        ]);
    }

    /**
     * an answer of the public registration form / of a registration
     */
    protected function _answer(string $key, array $value): array
    {
        return [Forms_Model_Answer::FLD_ITEM_ID => $this->_formIds[$key]] + $value;
    }

    protected function _breakfastAnswer(bool $chosen = true): array
    {
        return $this->_answer('extras', [
            Forms_Model_Answer::FLD_VALUE_CHOICES => $chosen ? [$this->_formIds['breakfast']] : [],
        ]);
    }

    protected function _uploadAnswer(?string $nodeId = null): array
    {
        return $this->_answer('upload', [
            Forms_Model_Answer::FLD_VALUE_NODE_ID => $nodeId ?? $this->_getTempFile()->getId(),
        ]);
    }

    protected function _getBookedPlaces(string $choiceKey = 'breakfast'): int
    {
        return (int) $this->_getChoice($choiceKey)->{Forms_Model_Choice::FLD_BOOKED_PLACES};
    }

    /**
     * the choice as stored (Forms gives its records only to the owner)
     */
    protected function _getChoice(string $choiceKey = 'breakfast'): Forms_Model_Choice
    {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            return Forms_Controller_Choice::getInstance()->get($this->_formIds[$choiceKey]);
        } finally {
            $restoreAcl();
        }
    }

    protected function _getFormResponse(string $registrationId): ?Forms_Model_FormResponse
    {
        return EventManager_Controller_Registration::getInstance()->getFormResponse($registrationId);
    }

    protected function _findAnswer(string $registrationId, string $key): ?Forms_Model_Answer
    {
        return $this->_getFormResponse($registrationId)?->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $this->_formIds[$key],
            null
        );
    }

    /**
     * the node of the uploaded file of the registration
     */
    protected function _getUploadedNodeId(string $registrationId): string
    {
        $nodeId = $this->_findAnswer($registrationId, 'upload')?->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        self::assertNotEmpty($nodeId, 'registration ' . $registrationId . ' has no uploaded file');
        return (string) $nodeId;
    }

    /**
     * the node of the file to acknowledge of the form of the event
     */
    protected function _getAckNodeId(string $eventId): string
    {
        $form = EventManager_Controller_Event::getInstance()->getForm($eventId);
        self::assertNotNull($form, 'event without form');
        $item = $form->{Forms_Model_Form::FLD_ITEMS}->find(
            Forms_Model_FormItem::FLD_TYPE,
            Forms_Model_FormItem::TYPE_FILE_ACK
        );
        self::assertNotNull($item, 'form without file to acknowledge');
        $nodeId = $item->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID] ?? null;
        self::assertNotEmpty($nodeId);
        return (string) $nodeId;
    }

    protected function _getNodePath(string $nodeId): string
    {
        return Tinebase_FileSystem::getInstance()->getPathOfNode($nodeId, true);
    }

    /**
     * path of a sub folder of the folder of the event (in the shared folders of the Filemanager)
     */
    protected function _getEventSubFolderPath(string $eventName, string ...$subFolders): string
    {
        $translation = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
        return Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager') . '/folders/'
            . EventManager_Controller_Event::getInstance()->getEventFolderPath($eventName)
            . implode('', array_map(fn($folder) => '/' . $translation->_($folder), $subFolders));
    }
}
