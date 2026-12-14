<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * json frontend of Forms
 *
 * The json api only knows the forms of the app: forms in a container, with the container grants (read: see the form
 * and its responses, edit: change the questions and the answers, delete, admin). Forms of owners (e.g. the form of
 * an event, no container) are read / written through their owner only - they are never found / returned here.
 *
 * All api methods of the model Form are defined here (no generic __call for them): each one switches the container
 * acl of the controller on. The responses have no grants of their own: they are read / written with the grants of
 * their form.
 *
 * @package     Forms
 * @subpackage  Frontend
 */
class Forms_Frontend_Json extends Tinebase_Frontend_Json_Abstract
{
    protected $_configuredModels = [
        Forms_Model_Form::MODEL_NAME_PART,
        Forms_Model_FormItem::MODEL_NAME_PART,
        Forms_Model_FormItemLocalization::MODEL_NAME_PART,
        Forms_Model_Choice::MODEL_NAME_PART,
        Forms_Model_ChoiceLocalization::MODEL_NAME_PART,
        Forms_Model_Rule::MODEL_NAME_PART,
        Forms_Model_FormResponse::MODEL_NAME_PART,
        Forms_Model_Answer::MODEL_NAME_PART,
    ];

    public function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
    }

    public function getRegistryData()
    {
        $registryData = parent::getRegistryData();
        $registryData['itemTypes'] = array_map(
            fn(Forms_ItemType_Abstract $type) => $type->toArray(),
            Forms_ItemType_Abstract::getAll()
        );
        // new forms of the app go into the personal folder (if no folder is selected in the tree)
        try {
            $registryData['defaultFormContainer'] = Tinebase_Container::getInstance()
                ->getDefaultContainer(Forms_Model_Form::class)->toArray();
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        }
        return $registryData;
    }

    // --- forms of the app ---

    /**
     * @param array $filter
     * @param array $paging
     * @return array
     */
    public function searchForms($filter, $paging)
    {
        return $this->_search(
            $filter,
            $paging,
            Forms_Controller_Form::getInstance(),
            Forms_Model_Form::class
        );
    }

    /**
     * @param array $filter
     * @return array
     */
    public function countForms($filter)
    {
        return $this->_count(
            $filter,
            Forms_Controller_Form::getInstance(),
            Forms_Model_Form::class
        );
    }

    /**
     * @param string $id
     * @return array
     */
    public function getForm($id)
    {
        // the container acl of the controller: forms of owners are denied
        return $this->_get($id, Forms_Controller_Form::getInstance());
    }

    /**
     * @param array $recordData
     * @param bool $duplicateCheck
     * @return array
     */
    public function saveForm($recordData, $duplicateCheck = true)
    {
        // a form of the app has no owner (the container acl of the controller denies changing the forms of owners)
        unset($recordData[Forms_Model_Form::FLD_OWNER_MODEL], $recordData[Forms_Model_Form::FLD_OWNER_ID]);
        return $this->_save($recordData, Forms_Controller_Form::getInstance(), Forms_Model_Form::MODEL_NAME_PART);
    }

    /**
     * a copy of the form (not saved unless $persist): new ids, rules pointing to the copied questions
     *
     * @param string $id
     * @param bool $persist
     * @return array
     */
    public function copyForm($id, $persist = false)
    {
        $form = $this->_getAppForm((string)$id);
        $controller = Forms_Controller_Form::getInstance();
        // the Tinebase copy (Forms_Model_Form::prepareForCopy()): all fields of the form, in its folder
        /** @var Forms_Model_Form $copy */
        $copy = $controller->copy($form->getId(), false);
        if ($persist) {
            $copy = $controller->create($copy);
            return $this->_recordToJson($copy);
        }
        // not saved: the json converter (expander) would load the items of the form from the database (none)
        $items = $copy->{Forms_Model_Form::FLD_ITEMS};
        $copy->{Forms_Model_Form::FLD_ITEMS} = null;
        $result = $this->_recordToJson($copy);
        $result[Forms_Model_Form::FLD_ITEMS] = $items->toArray();
        return $result;
    }

    /**
     * @param array $ids
     * @return array
     */
    public function deleteForms($ids)
    {
        return $this->_delete($ids, Forms_Controller_Form::getInstance());
    }

    public function importForms()
    {
        throw new Tinebase_Exception_NotImplemented('Forms can not be imported');
    }

    // --- responses of a form of the app ---

    /**
     * the responses of a form (read grant of the form), newest first - with paging
     *
     * @param string $formId
     * @param array $paging
     * @return array
     */
    public function searchFormResponses($formId, $paging = null)
    {
        $form = $this->_getAppForm((string)$formId);
        // the responses of this form only (the filter of the client isn't used): Forms checks no access for responses
        return $this->_asOwnerOfResponses(fn() => $this->_search(
            [
                ['field' => Forms_Model_FormResponse::FLD_OWNER_MODEL, 'operator' => 'equals',
                    'value' => Forms_Model_Form::class],
                ['field' => Forms_Model_FormResponse::FLD_OWNER_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ],
            $paging ?: ['sort' => 'creation_time', 'dir' => 'DESC'],
            Forms_Controller_FormResponse::getInstance(),
            Forms_Model_FormResponse::class
        ));
    }

    /**
     * the evaluation of the answers of all responses of a form (read grant of the form): per question the count of
     * each option, the numbers, dates and texts (Forms_Controller_Evaluation::evaluate())
     *
     * @param string $formId
     * @param string $language of the texts of the form, default: the language of the user
     * @return array
     */
    public function getFormEvaluation($formId, $language = null)
    {
        $form = $this->_getAppForm((string)$formId);
        $language = $language ?: Tinebase_Core::getLocale()->getLanguage();
        // Forms checks no access for responses
        return $this->_asOwnerOfResponses(
            fn() => Forms_Controller_Evaluation::getInstance()->evaluate($form, (string)$language)
        );
    }

    /**
     * changes the answers of a response (edit grant of the form) - not checked, like admins in the owners' dialogs
     *
     * @param array $recordData
     * @return array
     */
    public function saveFormResponse($recordData)
    {
        $controller = Forms_Controller_FormResponse::getInstance();
        $form = $this->_getFormOfResponse((string)($recordData['id'] ?? ''));
        Forms_Controller_Form::getInstance()->checkFormGrant($form, Tinebase_Controller_Record_Abstract::ACTION_UPDATE);

        $response = new Forms_Model_FormResponse([], true);
        $response->setFromJsonInUsersTimezone($recordData);
        $response->{Forms_Model_FormResponse::FLD_FORM_ID} = $form->getId();
        $response->{Forms_Model_FormResponse::FLD_OWNER_MODEL} = Forms_Model_Form::class;
        $response->{Forms_Model_FormResponse::FLD_OWNER_ID} = $form->getId();

        $old = $controller->doValidation(false);
        try {
            $response = $this->_asOwnerOfResponses(fn() => $controller->update($response));
        } finally {
            $controller->doValidation($old);
        }
        // _recordToJson() expands it (JSON_EXPANDER)
        return $this->_recordToJson($response);
    }

    /**
     * @param array $ids
     * @return array
     */
    public function deleteFormResponses($ids)
    {
        $controller = Forms_Controller_FormResponse::getInstance();
        $responses = $this->_asOwnerOfResponses(fn() => $controller->getMultiple((array)$ids));
        // the delete grant of each form once
        foreach (array_unique($responses->{Forms_Model_FormResponse::FLD_FORM_ID}) as $formId) {
            Forms_Controller_Form::getInstance()->checkFormGrant(
                $this->_getAppForm((string)$formId),
                Tinebase_Controller_Record_Abstract::ACTION_DELETE
            );
        }
        $this->_asOwnerOfResponses(fn() => $controller->delete($responses->getArrayOfIds()));
        return ['success' => true];
    }

    // --- helpers ---

    /**
     * a form of the app the user may read (the container acl of the controller: forms of owners are denied)
     *
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _getAppForm(string $id): Forms_Model_Form
    {
        return Forms_Controller_Form::getInstance()->get($id);
    }

    /**
     * the form of the app of a response (read grant) - the responses belong to their form, they have no own grants
     */
    protected function _getFormOfResponse(string $responseId): Forms_Model_Form
    {
        $response = $this->_asOwnerOfResponses(fn() => Forms_Controller_FormResponse::getInstance()->get($responseId));
        return $this->_getAppForm((string)$response->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID));
    }

    /**
     * runs $fn as the owner of the responses of the forms of the app (Forms checks no access for them) - only after
     * the check of the grant of the form
     */
    protected function _asOwnerOfResponses(callable $fn): mixed
    {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            return $fn();
        } finally {
            $restoreAcl();
        }
    }
}
