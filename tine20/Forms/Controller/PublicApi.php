<?php

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;

/**
 * the page to fill in a form of the app Forms (Forms/js/publicForm) and its api
 *
 * Two variants of each api route:
 * - public (/Forms/public/...): forms with a public link (is_public) - anyone, no login. Every response is new.
 * - user (/Forms/user/...): logged in users with read grant on the container of the form (or a public form). One
 *   response per user, it can be changed as long as the form is open.
 * The page tries the user variant first and falls back to the public one.
 *
 * Only forms of the app (in a container, no owner) can be filled in here, and only while they are open
 * (open from / until).
 *
 * The api checks the access itself (public form, read grant, own response): it reads and writes the forms and
 * responses as their owner (the access check of the Forms controllers is off).
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_PublicApi
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_PublicApi> */
    use Tinebase_Controller_SingletonTrait;

    protected function __construct()
    {
    }

    /**
     * the html of the page to fill in a form
     */
    public function publicApiMainScreen($id = null): ResponseInterface
    {
        $locale = Tinebase_Core::getLocale();
        return Tinebase_Frontend_Http_SinglePageApplication::getClientHTML(
            [
                "index.php?method=Tinebase.getJsTranslations&locale={$locale}&app=Forms",
                'Forms/js/publicForm/index.es6.js',
            ],
            Forms_Config::APP_NAME,
            context: [
                'lang'          => $locale,
                // without a session the page asks only the public link (no request as user)
                'initialData'   => ['hasSession' => Tinebase_Session::sessionExists()],
            ]
        );
    }

    // --- the form ---

    public function publicApiGetForm($id): ResponseInterface
    {
        return $this->_handle(fn() => $this->_getFormData((string)$id, false), true);
    }

    public function userApiGetForm($id): ResponseInterface
    {
        return $this->_handle(fn() => $this->_getFormData((string)$id, true), false);
    }

    // --- the response ---

    public function publicApiPostResponse($id): ResponseInterface
    {
        return $this->_handle(fn() => $this->_saveResponse((string)$id, false), true);
    }

    public function userApiPostResponse($id): ResponseInterface
    {
        return $this->_handle(function () use ($id) {
            $this->_assertNoCrossSiteRequest(true);
            return $this->_saveResponse((string)$id, true);
        }, false);
    }

    // --- files ---

    /**
     * uploads a file for a question (before the response is sent): the temp file id is the answer, Forms stores the
     * file when the response is saved
     */
    public function publicApiPostFile($id, $item_id): ResponseInterface
    {
        return $this->_handle(fn() => $this->_uploadFile((string)$id, (string)$item_id, false), true);
    }

    public function userApiPostFile($id, $item_id): ResponseInterface
    {
        return $this->_handle(function () use ($id, $item_id) {
            $this->_assertNoCrossSiteRequest(false);
            return $this->_uploadFile((string)$id, (string)$item_id, true);
        }, false);
    }

    /**
     * the file to acknowledge of a question - not of a closed form (its questions aren't sent either)
     */
    public function publicApiGetFile($id, $node_id): ResponseInterface
    {
        return $this->_handle(function () use ($id, $node_id) {
            $form = $this->_getFillableForm((string)$id, false);
            $this->_assertOpen($form);
            return $this->_fileResponse($form, (string)$node_id);
        }, true);
    }

    public function userApiGetFile($id, $node_id): ResponseInterface
    {
        return $this->_handle(function () use ($id, $node_id) {
            $form = $this->_getFillableForm((string)$id, true);
            $this->_assertOpen($form);
            return $this->_fileResponse($form, (string)$node_id);
        }, false);
    }

    /**
     * an uploaded file of a response - for users with read grant on the form (answers tab of the edit dialog)
     */
    public function userApiGetResponseFile($response_id, $node_id): ResponseInterface
    {
        return $this->_handle(function () use ($response_id, $node_id) {
            $response = Forms_Controller_FormResponse::getInstance()->get((string)$response_id);
            $form = $this->_getAppForm((string)$response->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID));
            Forms_Controller_Form::getInstance()
                ->checkFormGrant($form, Tinebase_Controller_Record_Abstract::ACTION_GET);
            if (!Forms_Controller_FormResponse::getInstance()->referencesNode($response->getId(), (string)$node_id)) {
                throw new Tinebase_Exception_AccessDenied('File does not belong to this response');
            }
            return $this->_nodeDownload((string)$node_id);
        }, false);
    }

    // --- implementation ---

    /**
     * runs the request, errors as json: 404 not found (form, or a file of the form / of an answer), 403 not allowed /
     * closed, 422 answers not accepted (with the errors per question), 400 bad request
     *
     * @param bool $public anonymous usage (public routes)
     */
    protected function _handle(callable $fn, bool $public): ResponseInterface
    {
        $restore = [];
        if ($public) {
            foreach ([Forms_Controller_Form::getInstance(), Forms_Controller_FormResponse::getInstance()] as $ctrl) {
                $restore[] = $ctrl->assertPublicUsage();
            }
        }
        $restore[] = Forms_Controller::setAclChecks(false);
        try {
            $result = $fn();
            if ($result instanceof ResponseInterface) {
                return $result;
            }
            return $this->_json($result);
        } catch (Forms_Exception_Validation $e) {
            return $this->_json(['error' => $e->getMessage(), 'errors' => $e->getErrors()], 422);
        } catch (Forms_Exception_FileNotFound $e) {
            // shown by the answers panel - not "Form not found" (e.g. a new file the virus scan hides)
            $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
            return $this->_json(['error' => $translate->_('The file could not be opened.')], 404);
        } catch (Tinebase_Exception_NotFound $e) {
            return $this->_json(['error' => 'Form not found'], 404);
        } catch (Tinebase_Exception_AccessDenied $e) {
            return $this->_json(['error' => $e->getMessage()], 403);
        } catch (Tinebase_Exception_SystemGeneric $e) {
            return $this->_json(['error' => $e->getMessage()], 422);
        } catch (Tinebase_Exception_Record_Validation | Tinebase_Exception_Record_NotAllowed $e) {
            Tinebase_Exception::log($e);
            return $this->_json(['error' => $e->getMessage()], 400);
        } catch (Throwable $t) {
            Tinebase_Exception::log($t);
            return $this->_json(['error' => 'Request failed'], 500);
        } finally {
            foreach (array_reverse($restore) as $fn) {
                $fn();
            }
        }
    }

    /**
     * the routes of logged in users are authenticated by the session cookie alone: requests of other sites (e.g. a
     * form of a foreign page, posted with the cookie of the user) are refused - the page to fill in a form has the
     * origin of tine (CSRF)
     * - the browser marks the requests of other sites (Sec-Fetch-Site)
     * - $json: the request must be json - another site can't send it without CORS (preflight), also in browsers
     *   without Sec-Fetch-Site
     *
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _assertNoCrossSiteRequest(bool $json): void
    {
        $request = Tinebase_Core::get(Tinebase_Core::REQUEST);
        $headerValue = function (string $name) use ($request): string {
            $header = $request instanceof \Laminas\Http\Request ? $request->getHeader($name) : false;
            return $header instanceof \Laminas\Http\Header\HeaderInterface
                ? strtolower(trim($header->getFieldValue()))
                : '';
        };

        if (in_array($headerValue('Sec-Fetch-Site'), ['cross-site', 'same-site'], true)) {
            throw new Tinebase_Exception_AccessDenied('Request of another site');
        }
        if ($json && !str_starts_with($headerValue('Content-Type'), 'application/json')) {
            throw new Tinebase_Exception_AccessDenied('Request without json');
        }
    }

    protected function _json($data, int $status = 200): ResponseInterface
    {
        return new \Laminas\Diactoros\Response\JsonResponse($data, $status);
    }

    /**
     * a form of the app (container, no owner) - forms of owners are not found here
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
     * a form that may be filled in: public (or read grant of the user)
     *
     * @param bool $asUser the logged in user (user routes) - otherwise anonymous (public routes)
     */
    protected function _getFillableForm(string $id, bool $asUser): Forms_Model_Form
    {
        $form = $this->_getAppForm($id);
        $allowed = $form->{Forms_Model_Form::FLD_IS_PUBLIC} || ($asUser && Forms_Controller_Form::getInstance()
            ->checkFormGrant($form, Tinebase_Controller_Record_Abstract::ACTION_GET, false));
        if (!$allowed) {
            throw new Tinebase_Exception_AccessDenied($asUser
                ? 'You are not allowed to fill in this form.'
                : 'This form is not public.');
        }
        return $form;
    }

    protected function _assertOpen(Forms_Model_Form $form): void
    {
        if (!$form->isOpen()) {
            $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
            throw new Tinebase_Exception_AccessDenied($translate->_('This form is closed.'));
        }
    }

    /**
     * the data of the page: the form (only what the page needs), the item types, and for users their response
     *
     * A closed form (open from in the future, open until passed) has neither questions nor answers: the page shows
     * only that it is closed - e.g. the questions of a form that opens next week aren't known before.
     */
    protected function _getFormData(string $id, bool $asUser): array
    {
        $form = $this->_getFillableForm($id, $asUser);
        $isOpen = $form->isOpen();
        $formData = $isOpen
            ? Forms_Controller_Form::getInstance()->getExpandedForm($form->getId())->toArray()
            : $form->toArray();

        $data = [
            'form'          => [
                'id'                                => $formData['id'],
                Forms_Model_Form::FLD_NAME          => $formData[Forms_Model_Form::FLD_NAME],
                Forms_Model_Form::FLD_DESCRIPTION   => $formData[Forms_Model_Form::FLD_DESCRIPTION],
                Forms_Model_Form::FLD_VALID_FROM    => $formData[Forms_Model_Form::FLD_VALID_FROM],
                Forms_Model_Form::FLD_VALID_UNTIL   => $formData[Forms_Model_Form::FLD_VALID_UNTIL],
                Forms_Model_Form::FLD_ITEMS         => $isOpen ? ($formData[Forms_Model_Form::FLD_ITEMS] ?? []) : [],
            ],
            'isOpen'        => $isOpen,
            'itemTypes'     => array_map(
                fn(Forms_ItemType_Abstract $type) => $type->toArray(),
                Forms_ItemType_Abstract::getAll()
            ),
            'defaultLanguage' => Forms_Controller::getDefaultLanguage(),
            'allowedFileTypes' => array_values(
                (array)Forms_Config::getInstance()->get(Forms_Config::ALLOWED_FILE_TYPES)
            ),
            'answers'       => [],
            'user'          => null,
        ];
        if ($asUser) {
            $user = Tinebase_Core::getUser();
            $data['user'] = ['name' => $user->accountDisplayName];
            $response = $isOpen ? $this->_findUserResponse($form, (string)$user->getId()) : null;
            if ($response) {
                $data['answers'] = $this->_answersToArray($response);
            }
        }
        return $data;
    }

    /**
     * the response of the user to the form (one per user)
     */
    protected function _findUserResponse(Forms_Model_Form $form, string $userId): ?Forms_Model_FormResponse
    {
        $response = Forms_Controller_FormResponse::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                ['field' => Forms_Model_FormResponse::FLD_OWNER_MODEL, 'operator' => 'equals',
                    'value' => Forms_Model_Form::class],
                ['field' => Forms_Model_FormResponse::FLD_OWNER_ID, 'operator' => 'equals', 'value' => $form->getId()],
                ['field' => 'created_by', 'operator' => 'equals', 'value' => $userId],
            ])
        )->getFirstRecord();
        if ($response) {
            Tinebase_Record_Expander::expandRecord($response);
        }
        return $response ?: null;
    }

    protected function _answersToArray(Forms_Model_FormResponse $response): array
    {
        $answers = [];
        foreach ($response->{Forms_Model_FormResponse::FLD_ANSWERS} ?? [] as $answer) {
            $answers[] = [
                Forms_Model_Answer::FLD_ITEM_ID         => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID),
                Forms_Model_Answer::FLD_VALUE_TEXT      => $answer->{Forms_Model_Answer::FLD_VALUE_TEXT},
                Forms_Model_Answer::FLD_VALUE_NUMBER    => $answer->{Forms_Model_Answer::FLD_VALUE_NUMBER},
                Forms_Model_Answer::FLD_VALUE_CHOICES   => $answer->{Forms_Model_Answer::FLD_VALUE_CHOICES},
                Forms_Model_Answer::FLD_VALUE_BOOL      => $answer->{Forms_Model_Answer::FLD_VALUE_BOOL},
                Forms_Model_Answer::FLD_VALUE_NODE_ID   => $answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID},
                Forms_Model_Answer::FLD_VALUE_LABEL     => $answer->{Forms_Model_Answer::FLD_VALUE_LABEL},
            ];
        }
        return $answers;
    }

    /**
     * the answers of the request: only the values (no ids, no copied texts) - Forms checks them
     */
    protected function _getAnswersOfRequest(array $request): array
    {
        $fields = array_flip([
            Forms_Model_Answer::FLD_ITEM_ID,
            Forms_Model_Answer::FLD_VALUE_TEXT,
            Forms_Model_Answer::FLD_VALUE_NUMBER,
            Forms_Model_Answer::FLD_VALUE_CHOICES,
            Forms_Model_Answer::FLD_VALUE_BOOL,
            Forms_Model_Answer::FLD_VALUE_NODE_ID,
        ]);
        $answers = [];
        foreach (is_array($request['answers'] ?? null) ? $request['answers'] : [] as $answer) {
            if (is_array($answer) && is_string($answer[Forms_Model_Answer::FLD_ITEM_ID] ?? null)) {
                $answers[] = array_intersect_key($answer, $fields);
            }
        }
        return $answers;
    }

    /**
     * saves the response: anonymous always a new one, users their one response (created or changed)
     */
    protected function _saveResponse(string $id, bool $asUser): array
    {
        $form = $this->_getFillableForm($id, $asUser);
        $this->_assertOpen($form);

        $request = json_decode((string)Tinebase_Core::get(Tinebase_Core::REQUEST)->getContent(), true) ?: [];
        $language = is_string($request['language'] ?? null) ? $request['language'] : null;

        $lockId = $asUser ? $this->_lockUserResponse($form) : null;
        try {
            // another send booking the same places at the same time: the database may roll back - once more
            return Forms_Controller::retryOnDbConflict(
                fn() => $this->_saveResponseOfRequest($form, $request, $language, $asUser)
            );
        } finally {
            if (null !== $lockId) {
                Tinebase_Core::releaseMultiServerLock($lockId);
            }
        }
    }

    /**
     * one response per user: a send of the user while another send of the user runs (e.g. two tabs) is refused, the
     * next send finds and updates the response of the first one (anonymous responses are always new)
     *
     * The lock doesn't wait: Tinebase_Lock refuses a lock another request holds at once (IS_FREE_LOCK).
     *
     * @return string the id of the lock (release it after the commit: Tinebase_Core::releaseMultiServerLock())
     * @throws Tinebase_Exception_SystemGeneric another send of the user runs
     */
    protected function _lockUserResponse(Forms_Model_Form $form): string
    {
        $lockId = 'Forms_userResponse_' . $form->getId() . '_' . Tinebase_Core::getUser()->getId();
        if (!Tinebase_Core::acquireMultiServerLock($lockId)) {
            $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
            throw new Tinebase_Exception_SystemGeneric(
                $translate->_('The response is being sent already, please try again later.')
            );
        }
        return $lockId;
    }

    /**
     * creates the response, or updates the one of the user - one try (see _saveResponse())
     */
    protected function _saveResponseOfRequest(
        Forms_Model_Form $form,
        array $request,
        ?string $language,
        bool $asUser
    ): array {
        $controller = Forms_Controller_FormResponse::getInstance();
        $existing = $asUser ? $this->_findUserResponse($form, (string)Tinebase_Core::getUser()->getId()) : null;
        // read before the transaction: the places are locked before the first read in it
        $expandedForm = Forms_Controller_Form::getInstance()->getCachedExpandedForm($form->getId());
        $answers = $this->_getAnswersOfRequest($request);

        $response = new Forms_Model_FormResponse([
            Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
            Forms_Model_FormResponse::FLD_OWNER_MODEL   => Forms_Model_Form::class,
            Forms_Model_FormResponse::FLD_OWNER_ID      => $form->getId(),
            Forms_Model_FormResponse::FLD_LANGUAGE      => Forms_Controller::getAvailableLanguage($language),
            Forms_Model_FormResponse::FLD_ANSWERS       => $answers,
        ], true);

        $transaction = Tinebase_RAII::getTransactionManagerRAII();
        // the first statement of the transaction: a send that books the same places waits here, not in the middle
        $controller->lockPlaces($expandedForm, $answers, $existing?->{Forms_Model_FormResponse::FLD_ANSWERS});
        if ($existing) {
            $response->setId($existing->getId());
            $response->seq = $existing->seq;
            $response->last_modified_time = $existing->last_modified_time;
            $response = $controller->update($response);
        } else {
            $response = $controller->create($response);
        }
        if (!$existing) {
            // the emails of the setting "Notify by email" of the form (new responses only) - sent after the commit
            Forms_Controller_ResponseNotification::getInstance()->queue($form, $response);
        }
        $transaction->release();

        return ['id' => $response->getId(), 'success' => true];
    }

    protected function _uploadFile(string $id, string $itemId, bool $asUser): array
    {
        $form = $this->_getFillableForm($id, $asUser);
        $this->_assertOpen($form);

        $item = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId())
            ->{Forms_Model_Form::FLD_ITEMS}->getById($itemId);
        if (!$item || Forms_Model_FormItem::TYPE_FILE_UPLOAD !== $item->{Forms_Model_FormItem::FLD_TYPE}) {
            throw new Tinebase_Exception_AccessDenied('This question does not accept uploads');
        }

        $file = $_FILES['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new Tinebase_Exception_Record_Validation('No valid file uploaded');
        }
        try {
            // the upload of Tinebase: virus scan, the type of the file is detected from its content (not the one the
            // client sends) - the page posts multipart/form-data (no X-Requested-With)
            $tempFile = Tinebase_TempFile::getInstance()->uploadTempFile();
        } catch (Tinebase_Exception_NotFound) {
            // not uploaded by http
            throw new Tinebase_Exception_Record_NotAllowed('Invalid upload');
        }
        if (!Forms_Controller_Form::getInstance()->isFormsFileAllowed($tempFile, $item)) {
            $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
            throw new Tinebase_Exception_SystemGeneric($translate->_('This type of file is not allowed.'));
        }

        return ['id' => $tempFile->getId(), 'name' => $tempFile->name, 'size' => $tempFile->size];
    }

    protected function _fileResponse(Forms_Model_Form $form, string $nodeId): ResponseInterface
    {
        if (!Forms_Controller_Form::getInstance()->referencesNode($form->getId(), $nodeId)) {
            throw new Tinebase_Exception_AccessDenied('File does not belong to this form');
        }
        return $this->_nodeDownload($nodeId);
    }

    /**
     * the messages of the virus scan - the texts (and translations) of Filemanager and Tinebase
     */
    protected const AV_SCAN_PENDING = 'The file is being scanned for viruses, please try again later.';
    protected const QUARANTINED = 'This file could potentially harm your computer.'
        . ' Therefore it has been quarantined and cannot be edited or downloaded.';

    /**
     * the file as download - never shown inline (name and type of uploads come from anonymous users)
     */
    protected function _nodeDownload(string $nodeId): ResponseInterface
    {
        $fs = Tinebase_FileSystem::getInstance();
        try {
            $node = $fs->get($nodeId);
        } catch (Tinebase_Exception_NotFound) {
            throw new Forms_Exception_FileNotFound('File not found');
        }
        $this->_assertNotBlockedByAvScan($node);
        $handle = $fs->fopen($fs->getPathOfNode($node, true), 'r', $node->revision);
        if (false === $handle) {
            throw new Forms_Exception_FileNotFound('Could not open file');
        }
        // streamed from the file system: the file is not read into memory
        return new \Laminas\Diactoros\Response(new \Laminas\Diactoros\Stream($handle), 200, [
            'Content-Type'              => $node->contenttype ?: 'application/octet-stream',
            'Content-Length'            => (string)(int)$node->size,
            'Content-Disposition'       => $this->_getContentDisposition((string)$node->name),
            'X-Content-Type-Options'    => 'nosniff',
        ]);
    }

    /**
     * the name of the download (RFC 6266): the real name (UTF-8) in filename*, an ASCII version in filename for
     * clients without filename* - a raw UTF-8 name in filename is read as ISO-8859-1 by fetch() (the answers panel
     * downloads the files with it), e.g. "Groß" became "GroÃ"
     */
    protected function _getContentDisposition(string $name): string
    {
        $name = str_replace(["\r", "\n"], '', $name);
        $ascii = str_replace(['"', '\\'], '', $name);
        $ascii = preg_replace('/[^\x20-\x7e]/u', '_', $ascii) ?? preg_replace('/[^\x20-\x7e]/', '_', $ascii);
        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }

    /**
     * the checks of the virus scan before a download, like the Filemanager (Filemanager_Controller_Node) and WebDAV:
     * a new file the scan hides (only its uploader sees it) is not found, a file whose scan is pending or a
     * quarantined file is refused
     *
     * @throws Forms_Exception_FileNotFound
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _assertNotBlockedByAvScan(Tinebase_Model_Tree_Node $node): void
    {
        if ($node->isHiddenByAvScan()) {
            throw new Forms_Exception_FileNotFound('File not found');
        }
        if ($node->isContentBlockedByAvScan()) {
            throw new Tinebase_Exception_AccessDenied(
                Tinebase_Translation::getTranslation('Filemanager')->_(self::AV_SCAN_PENDING)
            );
        }
        if ($node->is_quarantined) {
            throw new Tinebase_Exception_AccessDenied(
                Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME)->_(self::QUARANTINED)
            );
        }
    }
}
