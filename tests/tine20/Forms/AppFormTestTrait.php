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
 * forms of the app Forms (in a container) for the tests of the json and the public api
 *
 * items of the form (keys of $_ids):
 * - name: short text, required
 * - room: single choice (required) with the choices "single" and "double"
 * - car: short text, shown only if "double" is chosen
 * - upload: file upload (with files only)
 * - ack: file to acknowledge (with files only, a new temp file)
 *
 * @package     Forms
 * @subpackage  Test
 */
trait Forms_AppFormTestTrait
{
    /**
     * runs $fn as the owner of the forms / responses (the access check of Forms is off)
     */
    protected function _asOwner(callable $fn): mixed
    {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            return $fn();
        } finally {
            $restoreAcl();
        }
    }

    /**
     * @var array<string, string> key => id of the items / choices of the last form
     */
    protected array $_ids = [];

    /**
     * the data of a form of the app (as the client sends it)
     */
    protected function _getAppFormData(?string $containerId, array $data = [], bool $withFiles = false): array
    {
        foreach (['name', 'room', 'single', 'double', 'car', 'upload', 'ack'] as $key) {
            $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
        }
        $label = fn(string $de, string $en) => [
            ['language' => 'de', 'text' => $de],
            ['language' => 'en', 'text' => $en],
        ];

        $items = [[
            'id'                                    => $this->_ids['name'],
            Forms_Model_FormItem::FLD_SORTING       => 1,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL         => $label('Name', 'Name'),
            Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_YES,
        ], [
            'id'                                    => $this->_ids['room'],
            Forms_Model_FormItem::FLD_SORTING       => 2,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            Forms_Model_FormItem::FLD_LABEL         => $label('Zimmer', 'Room'),
            Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CHOICES       => [[
                'id'                                    => $this->_ids['single'],
                Forms_Model_Choice::FLD_SORTING         => 1,
                Forms_Model_Choice::FLD_LABEL           => $label('Einzelzimmer', 'Single room'),
            ], [
                'id'                                    => $this->_ids['double'],
                Forms_Model_Choice::FLD_SORTING         => 2,
                Forms_Model_Choice::FLD_LABEL           => $label('Doppelzimmer', 'Double room'),
            ]],
        ], [
            'id'                                    => $this->_ids['car'],
            Forms_Model_FormItem::FLD_SORTING       => 3,
            Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            Forms_Model_FormItem::FLD_LABEL         => $label('Kennzeichen', 'Licence plate'),
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => [[
                Forms_Model_Rule::FLD_ITEM_ID           => $this->_ids['room'],
                Forms_Model_Rule::FLD_CHOICE_ID         => $this->_ids['double'],
                Forms_Model_Rule::FLD_OPERATOR          => Forms_Model_Rule::OPERATOR_CHOSEN,
            ]],
        ]];
        if ($withFiles) {
            $items[] = [
                'id'                                    => $this->_ids['upload'],
                Forms_Model_FormItem::FLD_SORTING       => 4,
                Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_FILE_UPLOAD,
                Forms_Model_FormItem::FLD_LABEL         => $label('Ausweis', 'Passport'),
            ];
            $items[] = [
                'id'                                    => $this->_ids['ack'],
                Forms_Model_FormItem::FLD_SORTING       => 5,
                Forms_Model_FormItem::FLD_TYPE          => Forms_Model_FormItem::TYPE_FILE_ACK,
                Forms_Model_FormItem::FLD_LABEL         => $label('AGB gelesen', 'Terms read'),
                Forms_Model_FormItem::FLD_CONFIG        => [
                    Forms_ItemType_FileAck::CONFIG_NODE_ID  => $this->_createTempFileId('terms.pdf'),
                ],
            ];
        }

        return array_merge([
            Forms_Model_Form::FLD_CONTAINER_ID  => $containerId,
            Forms_Model_Form::FLD_NAME          => 'PHPUnit form ' . Tinebase_Record_Abstract::generateUID(8),
            Forms_Model_Form::FLD_DESCRIPTION   => 'a form of the test',
            Forms_Model_Form::FLD_ITEMS         => $items,
        ], $data);
    }

    /**
     * a form of the app, created with the controller (no acl)
     */
    protected function _createAppForm(
        ?string $containerId = null,
        array $data = [],
        bool $withFiles = false
    ): Forms_Model_Form {
        $containerId ??= $this->_getPersonalContainer(Forms_Model_Form::class)->getId();
        $form = Forms_Controller_Form::getInstance()->create(
            new Forms_Model_Form($this->_getAppFormData($containerId, $data, $withFiles))
        );
        return Forms_Controller_Form::getInstance()->getExpandedForm($form->getId());
    }

    /**
     * a form of an owner (no container), like the form of an event - the default owner model isn't available for the
     * acl delegation (see Forms_Model_Form): only trusted code gets its records
     */
    protected function _createOwnerForm(
        string $ownerModel = 'Forms_Test_Owner',
        string $ownerId = 'test-owner'
    ): Forms_Model_Form {
        $data = $this->_getAppFormData(null, [
            Forms_Model_Form::FLD_OWNER_MODEL   => $ownerModel,
            Forms_Model_Form::FLD_OWNER_ID      => $ownerId,
        ]);
        return $this->_asOwner(fn() => Forms_Controller_Form::getInstance()->create(new Forms_Model_Form($data)));
    }

    /**
     * a response of a form of the app, created with the controller (as owner: no acl)
     */
    protected function _createAppResponse(Forms_Model_Form $form, string $name = 'Anna'): Forms_Model_FormResponse
    {
        return $this->_asOwner(function () use ($form, $name) {
            $response = Forms_Controller_FormResponse::getInstance()->create(new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => Forms_Model_Form::class,
                Forms_Model_FormResponse::FLD_OWNER_ID      => $form->getId(),
                Forms_Model_FormResponse::FLD_LANGUAGE      => 'de',
                Forms_Model_FormResponse::FLD_ANSWERS       => $this->_getAnswersData($name),
            ]));
            return Forms_Controller_FormResponse::getInstance()->get($response->getId());
        });
    }

    protected function _getAnswersData(string $name = 'Anna', string $room = 'single', array $more = []): array
    {
        return array_merge([
            [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids['name'], Forms_Model_Answer::FLD_VALUE_TEXT => $name],
            [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids['room'],
                Forms_Model_Answer::FLD_VALUE_CHOICES => [$this->_ids[$room]]],
        ], $more);
    }

    protected function _createTempFileId(string $name): string
    {
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'content of ' . $name);
        return Tinebase_TempFile::getInstance()->createTempFile($path, $name)->getId();
    }

    /**
     * a shared form folder: the test user may do everything, the persona (or user) the given grants
     *
     * @param array<string, bool> $personaGrants
     */
    protected function _getSharedFormContainer(
        string|Tinebase_Model_User $persona,
        array $personaGrants
    ): Tinebase_Model_Container {
        $container = $this->_getTestContainer(Forms_Config::APP_NAME, Forms_Model_Form::class, true);
        $all = [
            Tinebase_Model_Grants::GRANT_READ   => true,
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_EDIT   => true,
            Tinebase_Model_Grants::GRANT_DELETE => true,
            Tinebase_Model_Grants::GRANT_ADMIN  => true,
        ];
        $grants = [['account_id' => Tinebase_Core::getUser()->getId(), 'account_type' => 'user'] + $all];
        if ($personaGrants) {
            $user = $persona instanceof Tinebase_Model_User ? $persona : $this->_personas[$persona];
            $grants[] = ['account_id' => $user->getId(), 'account_type' => 'user'] + $personaGrants;
        }
        Tinebase_Container::getInstance()->setGrants(
            $container,
            new Tinebase_Record_RecordSet($container->getGrantClass(), $grants),
            true
        );
        return $container;
    }

    protected function _getNodePath(string $nodeId): string
    {
        return Tinebase_FileSystem::getInstance()->getPathOfNode($nodeId, true);
    }

    /**
     * the folder of the attachments of a form / response (the files of a form of the app)
     */
    protected function _getAttachmentPath(Tinebase_Record_Interface $record): string
    {
        return Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachmentPath($record);
    }
}
