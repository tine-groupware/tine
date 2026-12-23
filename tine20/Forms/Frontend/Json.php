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
 * The json api only knows the forms of the app: forms in a container, with the grants of the container (read: see
 * the form and its responses, edit: change the questions and the answers, delete, admin). Forms of owners (e.g. the
 * form of an event, no container) have the grants of their owner record (delegated acl, see Forms_Model_Form), but
 * they are read and written through their owner only: every method refuses them (_getAppForm()), also for a user
 * with the grants of the owner - the owner keeps its records consistent (e.g. an event and its form, a registration
 * and its response).
 *
 * All api methods of the model Form are defined here (no generic __call for them). The responses have no grants of
 * their own: they are read / written with the grants of their form.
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
        Forms_Model_NotificationRecipient::MODEL_NAME_PART,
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
            $this->_onlyAppForms($filter),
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
            $this->_onlyAppForms($filter),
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
        return $this->_recordToJson($this->_getAppForm((string)$id));
    }

    /**
     * @param array $recordData
     * @param bool $duplicateCheck
     * @return array
     */
    public function saveForm($recordData, $duplicateCheck = true)
    {
        // a form of the app has no owner - an update of the form of an owner is refused
        // (the controller keeps its owner)
        unset($recordData[Forms_Model_Form::FLD_OWNER_MODEL], $recordData[Forms_Model_Form::FLD_OWNER_ID]);
        $id = (string)($recordData['id'] ?? '');
        if ('' !== $id && Forms_Controller_Form::getInstance()->exists($id)) {
            $this->_getAppForm($id);
        }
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
        foreach ((array)$ids as $id) {
            $this->_getAppForm((string)$id);
        }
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
        // the responses of this form only (the filter of the client isn't used) - they have the grants of the form
        return $this->_search(
            [
                ['field' => Forms_Model_FormResponse::FLD_FORM_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ],
            $paging ?: ['sort' => 'creation_time', 'dir' => 'DESC'],
            Forms_Controller_FormResponse::getInstance(),
            Forms_Model_FormResponse::class
        );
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
        // the most frequent texts of a text question (the client shows an overview)
        return Forms_Controller_Evaluation::getInstance()->evaluate(
            $form,
            (string)$language,
            textLimit: Forms_Controller_Evaluation::TEXT_LIMIT
        );
    }

    /**
     * changes the answers of a response (edit grant of the form) - not validated, like admins in the owners' dialogs
     *
     * @param array $recordData
     * @return array
     */
    public function saveFormResponse($recordData)
    {
        $controller = Forms_Controller_FormResponse::getInstance();
        $stored = $controller->get((string)($recordData['id'] ?? ''));
        $form = $this->_getAppForm((string)$stored->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID));
        Forms_Controller_Form::getInstance()->checkFormGrant($form, Tinebase_Controller_Record_Abstract::ACTION_UPDATE);

        // form and owner of the response stay the stored ones (the controller keeps the owner, refuses another form)
        $response = new Forms_Model_FormResponse([], true);
        $response->setFromJsonInUsersTimezone($recordData);

        $old = $controller->doValidation(false);
        try {
            $response = $controller->update($response);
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
        $ids = array_values(array_unique(array_map('strval', (array)$ids)));
        // the responses the user may read - the controller checks the delete grant of their forms
        $responses = $controller->getMultiple($ids);
        if ($responses->count() !== count($ids)) {
            throw new Tinebase_Exception_AccessDenied('No permission for these responses');
        }
        // the responses of forms of the app only
        foreach (array_unique($responses->{Forms_Model_FormResponse::FLD_FORM_ID}) as $formId) {
            $this->_getAppForm((string)$formId);
        }
        $controller->delete($responses->getArrayOfIds());
        return ['success' => true];
    }

    // --- helpers ---

    /**
     * the users of the notification recipients of a form (the dialog shows their names) - the record keeps the ids:
     * the users are not expanded with the form, they would be in its modlog (Forms_Model_Form, JSON_EXPANDER)
     *
     * @param Tinebase_Record_Interface $_record
     * @return array
     */
    protected function _recordToJson($_record)
    {
        $result = parent::_recordToJson($_record);
        if (
            !$_record instanceof Forms_Model_Form
            || !is_array($result[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS] ?? null)
        ) {
            return $result;
        }

        $field = Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID;
        $recipients = $result[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS];
        $ids = array_filter(array_map(fn($recipient) => $recipient[$field] ?? null, $recipients), 'is_string');
        $users = Tinebase_User::getInstance()->getMultiple(array_values($ids), Tinebase_Model_User::class, true);
        foreach ($recipients as $key => $recipient) {
            $user = is_string($recipient[$field] ?? null) ? $users->getById($recipient[$field]) : false;
            if ($user) {
                $recipients[$key][$field] = $user->toArray();
            }
        }
        $result[Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS] = $recipients;
        return $result;
    }

    /**
     * a form of the app (in a container) the user may read - the form of an owner is not found here, also with the
     * grants of its owner record
     *
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _getAppForm(string $id): Forms_Model_Form
    {
        $form = Forms_Controller_Form::getInstance()->get($id);
        if (
            $form->{Forms_Model_Form::FLD_OWNER_MODEL}
            || !$form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)
        ) {
            throw new Tinebase_Exception_NotFound('Form not found');
        }
        return $form;
    }

    /**
     * the list of the forms of the app shows only forms of the app: the forms of owners (e.g. of events) are shown
     * and edited with their owner
     *
     * The filter goes next to the filter of the client, not around it: the root group is always AND
     * (Tinebase_Model_Filter_FilterGroup::setFromArray()), and the client finds its filter on the root level of the
     * filter of the result (the OR group of the filter panel, the folder selected in the tree).
     */
    protected function _onlyAppForms($filter): array
    {
        $filter = is_array($filter) ? $filter : [];
        $filter[] = ['field' => Forms_Model_Form::FLD_OWNER_MODEL, 'operator' => 'isnull', 'value' => true];
        return $filter;
    }
}
