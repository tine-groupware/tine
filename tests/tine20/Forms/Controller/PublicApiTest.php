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
 * tests of the page to fill in a form of the app: public (anonymous) and user api
 *
 * @package     Forms
 * @subpackage  Test
 */
class Forms_Controller_PublicApiTest extends TestCase
{
    use Forms_AppFormTestTrait;
    use Forms_ChoiceStatementsTestTrait;

    protected $_originalRequest = null;
    protected array $_oldFiles = [];

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
        // expected errors (validation, closed form) must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $this->_originalRequest = Tinebase_Core::isRegistered(Tinebase_Core::REQUEST)
            ? Tinebase_Core::get(Tinebase_Core::REQUEST)
            : null;
        $this->_oldFiles = $_FILES;
        $this->_ids = [];
    }

    protected function tearDown(): void
    {
        Tinebase_Core::setUser($this->_originalTestUser);
        Tinebase_Core::set(Tinebase_Core::REQUEST, $this->_originalRequest);
        $_FILES = $this->_oldFiles;
        parent::tearDown();
    }

    public function testPublicFormAnonymous(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);

        $this->_setAnonymous();
        [$status, $data] = $this->_call(fn($api) => $api->publicApiGetForm($form->getId()));
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($form->getId(), $data['form']['id']);
        self::assertSame($form->{Forms_Model_Form::FLD_NAME}, $data['form'][Forms_Model_Form::FLD_NAME]);
        self::assertSame('a form of the test', $data['form'][Forms_Model_Form::FLD_DESCRIPTION]);
        self::assertCount(3, $data['form'][Forms_Model_Form::FLD_ITEMS]);
        self::assertArrayNotHasKey(Forms_Model_Form::FLD_CONTAINER_ID, $data['form']);
        self::assertTrue($data['isOpen']);
        self::assertArrayHasKey(Forms_Model_FormItem::TYPE_SHORT_TEXT, $data['itemTypes']);
        self::assertNotEmpty($data['defaultLanguage']);
        // the file types the page accepts (config allowedFileTypes)
        self::assertSame(
            array_values((array)Forms_Config::getInstance()->get(Forms_Config::ALLOWED_FILE_TYPES)),
            $data['allowedFileTypes']
        );
        self::assertContains('.pdf', $data['allowedFileTypes']);
        self::assertSame([], $data['answers']);
        self::assertNull($data['user']);

        // unknown form
        [$status] = $this->_call(fn($api) => $api->publicApiGetForm(Tinebase_Record_Abstract::generateUID()));
        self::assertSame(404, $status);
    }

    public function testNotPublicForm(): void
    {
        $container = $this->_getSharedFormContainer('sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        $form = $this->_createAppForm($container->getId());

        // the test user (admin grant)
        [$status, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame(Tinebase_Core::getUser()->accountDisplayName, $data['user']['name']);

        // the public route is denied for everyone - also for users
        [$status, $data] = $this->_call(fn($api) => $api->publicApiGetForm($form->getId()));
        self::assertSame(403, $status, print_r($data, true));

        // a user with read grant
        Tinebase_Core::setUser($this->_personas['sclever']);
        [$status, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame(200, $status, print_r($data, true));
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Susan'), true);
        self::assertSame(200, $status);

        // a user without grant
        Tinebase_Core::setUser($this->_personas['pwulf']);
        [$status] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame(403, $status);
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Paul'), true);
        self::assertSame(403, $status);

        // anonymous
        $this->_setAnonymous();
        [$status] = $this->_call(fn($api) => $api->publicApiGetForm($form->getId()));
        self::assertSame(403, $status);
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anon'), false);
        self::assertSame(403, $status);

        self::assertCount(1, $this->_getResponses($form));
    }

    public function testPublicFormForUserWithoutGrant(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        Tinebase_Core::setUser($this->_personas['pwulf']);
        [$status, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame(200, $status, print_r($data, true));
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Paul'), true);
        self::assertSame(200, $status, print_r($data, true));
    }

    public function testFormsOfOwnersAreNotFound(): void
    {
        $form = $this->_createOwnerForm();
        foreach ([false, true] as $asUser) {
            [$status] = $this->_call(fn($api) => $asUser
                ? $api->userApiGetForm($form->getId())
                : $api->publicApiGetForm($form->getId()));
            self::assertSame(404, $status);
            [$status] = $this->_postResponse($form, $this->_getAnswersData(), $asUser);
            self::assertSame(404, $status);
        }
    }

    public function testAnonymousResponsesAreAlwaysNew(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);

        $this->_setAnonymous();
        [$status, $first] = $this->_postResponse($form, $this->_getAnswersData('Anna'), false);
        self::assertSame(200, $status, print_r($first, true));
        self::assertTrue($first['success']);
        [$status, $second] = $this->_postResponse($form, $this->_getAnswersData('Anna'), false);
        self::assertSame(200, $status, print_r($second, true));
        self::assertNotSame($first['id'], $second['id']);

        // no stored response for anonymous
        [, $data] = $this->_call(fn($api) => $api->publicApiGetForm($form->getId()));
        self::assertSame([], $data['answers']);
        Tinebase_Core::setUser($this->_originalTestUser);

        $responses = $this->_getResponses($form);
        self::assertEqualsCanonicalizing([$first['id'], $second['id']], $responses->getArrayOfIds());
        foreach ($responses as $response) {
            self::assertSame(Forms_Model_Form::class, $response->{Forms_Model_FormResponse::FLD_OWNER_MODEL});
            self::assertSame($form->getId(), $response->{Forms_Model_FormResponse::FLD_OWNER_ID});
            self::assertSame($form->getId(), $response->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID));
        }
    }

    public function testUnknownLanguageOfTheClient(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);

        // e.g. the language of the browser of a visitor: the response gets the default language of Forms
        $this->_setAnonymous();
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Anna'), false, 'xx');
        self::assertSame(200, $status, print_r($data, true));
        Tinebase_Core::setUser($this->_originalTestUser);

        $response = $this->_getResponses($form)->getFirstRecord();
        self::assertSame(Forms_Controller::getDefaultLanguage(), $response->{Forms_Model_FormResponse::FLD_LANGUAGE});

        self::assertSame('en', Forms_Controller::getAvailableLanguage('en'));
        self::assertSame(Forms_Controller::getDefaultLanguage(), Forms_Controller::getAvailableLanguage(null));
    }

    /**
     * the routes of logged in users refuse requests of other sites (CSRF): the session cookie is sent with them
     */
    public function testRequestsOfOtherSitesAreRefused(): void
    {
        $form = $this->_createAppForm();
        $refused = [
            'cross-site'    => ['Sec-Fetch-Site' => 'cross-site'],
            'same-site'     => ['Sec-Fetch-Site' => 'same-site'],
            'form post'     => ['Content-Type' => 'text/plain'],
            'no json'       => ['Content-Type' => 'application/x-www-form-urlencoded'],
        ];
        foreach ($refused as $name => $headers) {
            [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true, 'de', $headers);
            self::assertSame(403, $status, $name);
        }
        self::assertCount(0, $this->_getResponses($form));

        Tinebase_Core::set(Tinebase_Core::REQUEST, Tinebase_Http_Request::fromString(
            'POST /Forms/user/form/' . $form->getId() . '/file/' . $this->_ids['name'] . " HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "Sec-Fetch-Site: cross-site\r\n"
            . "\r\n"
        ));
        [$status, $data] = $this->_call(fn($api) => $api->userApiPostFile($form->getId(), $this->_ids['name']));
        self::assertSame(403, $status);
        self::assertSame('Request of another site', $data['error']);

        // the page of tine
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true, 'de', [
            'Sec-Fetch-Site'    => 'same-origin',
            'Content-Type'      => 'application/json; charset=utf-8',
        ]);
        self::assertSame(200, $status, print_r($data, true));
        self::assertCount(1, $this->_getResponses($form));
    }

    public function testUserHasOneResponse(): void
    {
        $form = $this->_createAppForm();

        [$status, $first] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true);
        self::assertSame(200, $status, print_r($first, true));
        [$status, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame(200, $status);
        self::assertSame('Anna', $this->_getAnswerValue($data['answers'], 'name'));

        // the second post changes the response of the user, the hidden answer is removed
        $statements = $this->_getChoiceStatements(function () use ($form, &$status, &$second) {
            [$status, $second] = $this->_postResponse($form, $this->_getAnswersData('Anne', 'double', [[
                Forms_Model_Answer::FLD_ITEM_ID     => $this->_ids['car'],
                Forms_Model_Answer::FLD_VALUE_TEXT  => 'HH-AB 123',
            ]]), true);
        });
        self::assertSame(200, $status, print_r($second, true));
        self::assertSame($first['id'], $second['id']);
        // the choices of the new and of the stored answer are locked first, then booked / released
        self::assertSame(array_merge(
            $this->_sortedStatements('LOCK', ['single', 'double']),
            $this->_sortedStatements('UPDATE', ['single', 'double'])
        ), $statements);
        // the lock of the sends of the user (find + create) is released after each send
        $lockName = sha1(Tinebase_Lock::preFixId('Forms_userResponse_' . $form->getId() . '_'
            . $this->_originalTestUser->getId() . '::' . Tinebase_Core::getTinebaseId()));
        $db = Tinebase_Core::getDb();
        $isFree = fn() => (int)$db->fetchOne('SELECT IS_FREE_LOCK(?)', [$lockName]);
        self::assertSame(1, $isFree());
        $lockId = (new ReflectionMethod(Forms_Controller_PublicApi::class, '_lockUserResponse'))
            ->invoke(Forms_Controller_PublicApi::getInstance(), $form);
        self::assertSame(0, $isFree());
        Tinebase_Core::releaseMultiServerLock($lockId);
        self::assertSame(1, $isFree());

        // a send while another send of the user holds the lock is refused, its answers are not saved
        self::assertSame(1, (int)$db->fetchOne('SELECT GET_LOCK(?, 0)', [$lockName]));
        try {
            [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Annika'), true);
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
        self::assertSame(422, $status, print_r($data, true));
        self::assertSame(Tinebase_Translation::getTranslation(Forms_Config::APP_NAME)
            ->_('The response is being sent already, please try again later.'), $data['error']);
        self::assertSame(1, $isFree());

        [, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame('Anne', $this->_getAnswerValue($data['answers'], 'name'));
        self::assertSame('HH-AB 123', $this->_getAnswerValue($data['answers'], 'car'));
        self::assertCount(1, $this->_getResponses($form));

        // another user has an own response
        $this->_setGrants($form, 'sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        Tinebase_Core::setUser($this->_personas['sclever']);
        [, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertSame([], $data['answers']);
        [$status, $other] = $this->_postResponse($form, $this->_getAnswersData('Susan'), true);
        self::assertSame(200, $status, print_r($other, true));
        self::assertNotSame($first['id'], $other['id']);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertCount(2, $this->_getResponses($form));
    }

    public function testRequiredAnswerMissing(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        $this->_setAnonymous();
        $answers = $this->_getAnswersData();
        array_shift($answers);
        [$status, $data] = $this->_postResponse($form, $answers, false);
        self::assertSame(422, $status, print_r($data, true));
        self::assertSame([$this->_ids['name']], array_keys($data['errors']));
        self::assertNotEmpty($data['error']);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertCount(0, $this->_getResponses($form));
    }

    /**
     * a closed form: no questions, no answers, no files to acknowledge - and nothing can be sent
     */
    public function testClosedForm(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true], true);
        $ackNodeId = $this->_getAckNodeId($form);
        // the user has a response, then the form closes
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData(), true);
        self::assertSame(200, $status, print_r($data, true));
        [$status, $data] = $this->_call(fn($api) => $api->userApiGetForm($form->getId()));
        self::assertNotEmpty($data['form'][Forms_Model_Form::FLD_ITEMS]);
        self::assertNotEmpty($data['answers']);
        $form = $this->_asOwner(function () use ($form) {
            $stored = Forms_Controller_Form::getInstance()->get($form->getId());
            $stored->{Forms_Model_Form::FLD_VALID_UNTIL} = Tinebase_DateTime::now()->subDay(1);
            return Forms_Controller_Form::getInstance()->update($stored);
        });
        self::assertFalse($form->isOpen());

        foreach ([false, true] as $asUser) {
            Tinebase_Core::setUser($this->_originalTestUser);
            [$status, $data] = $this->_call(fn($api) => $asUser
                ? $api->userApiGetForm($form->getId())
                : $api->publicApiGetForm($form->getId()));
            self::assertSame(200, $status, print_r($data, true));
            self::assertFalse($data['isOpen']);
            self::assertSame($form->{Forms_Model_Form::FLD_NAME}, $data['form'][Forms_Model_Form::FLD_NAME]);
            self::assertSame([], $data['form'][Forms_Model_Form::FLD_ITEMS]);
            self::assertSame([], $data['answers']);
            [$status] = $this->_call(fn($api) => $asUser
                ? $api->userApiGetFile($form->getId(), $ackNodeId)
                : $api->publicApiGetFile($form->getId(), $ackNodeId));
            self::assertSame(403, $status);
            [$status, $data] = $this->_postResponse($form, $this->_getAnswersData(), $asUser);
            self::assertSame(403, $status, print_r($data, true));
        }
        Tinebase_Core::setUser($this->_originalTestUser);

        // not open yet
        $form = $this->_createAppForm(null, [
            Forms_Model_Form::FLD_IS_PUBLIC     => true,
            Forms_Model_Form::FLD_VALID_FROM    => Tinebase_DateTime::now()->addDay(1),
        ]);
        [$status, $data] = $this->_call(fn($api) => $api->publicApiGetForm($form->getId()));
        self::assertFalse($data['isOpen']);
        self::assertSame([], $data['form'][Forms_Model_Form::FLD_ITEMS]);
        [$status] = $this->_postResponse($form, $this->_getAnswersData(), false);
        self::assertSame(403, $status);
        self::assertCount(0, $this->_getResponses($form));
    }

    /**
     * NOTE: is_uploaded_file() / move_uploaded_file() don't work in the cli - only the checks before are tested
     */
    public function testPostFileChecks(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true], true);
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'content');
        $file = ['name' => 'passport.pdf', 'type' => 'application/pdf', 'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK, 'size' => 7];

        $cases = [
            'not a file upload question'    => [$this->_ids['name'], $file, 403],
            'file to acknowledge'           => [$this->_ids['ack'], $file, 403],
            'unknown question'              => [Tinebase_Record_Abstract::generateUID(), $file, 403],
            'no file'                       => [$this->_ids['upload'], null, 400],
            'upload error'                  => [$this->_ids['upload'], ['error' => UPLOAD_ERR_PARTIAL] + $file, 400],
            'not an uploaded file'          => [$this->_ids['upload'], $file, 400],
        ];
        $this->_setAnonymous();
        try {
            foreach ($cases as $label => [$itemId, $caseFile, $expectedStatus]) {
                $_FILES = null === $caseFile ? [] : ['file' => $caseFile];
                [$status, $data] = $this->_call(fn($api) => $api->publicApiPostFile($form->getId(), $itemId));
                self::assertSame($expectedStatus, $status, $label . ': ' . print_r($data, true));
                self::assertArrayHasKey('error', $data ?? [], $label);
            }
        } finally {
            @unlink($path);
        }

        // not public: denied
        Tinebase_Core::setUser($this->_originalTestUser);
        $notPublic = $this->_createAppForm(null, [], true);
        $_FILES = ['file' => $file];
        $this->_setAnonymous();
        [$status] = $this->_call(fn($api) => $api->publicApiPostFile($notPublic->getId(), $this->_ids['upload']));
        self::assertSame(403, $status);
    }

    public function testUploadedFileIsStoredInTheFormsFolder(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true], true);
        $tempFileId = $this->_createTempFileId('passport.pdf');

        $this->_setAnonymous();
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Anna', 'single', [[
            Forms_Model_Answer::FLD_ITEM_ID         => $this->_ids['upload'],
            Forms_Model_Answer::FLD_VALUE_NODE_ID   => $tempFileId,
        ]]), false);
        self::assertSame(200, $status, print_r($data, true));
        Tinebase_Core::setUser($this->_originalTestUser);

        $response = $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->get($data['id']));
        Tinebase_Record_Expander::expandRecord($response);
        $upload = $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $this->_ids['upload'],
            null
        );
        $nodeId = $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        self::assertNotSame($tempFileId, $nodeId);
        // the files uploaded as answers are attachments of the response, the files to acknowledge attachments of the
        // form (not in the Filemanager, with the access rights of the record)
        self::assertSame($this->_getAttachmentPath($response) . '/passport.pdf', $this->_getNodePath($nodeId));
        self::assertSame(
            $this->_getAttachmentPath($form) . '/terms.pdf',
            $this->_getNodePath($this->_getAckNodeId($form))
        );

        // the file of the response: users with read grant
        $this->_setGrants($form, 'sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        foreach (
            [
                [$this->_originalTestUser, $nodeId, 200],
                [$this->_personas['sclever'], $nodeId, 200],
                [$this->_personas['pwulf'], $nodeId, 403],
                // not a file of the response
                [$this->_originalTestUser, $this->_getAckNodeId($form), 403],
            ] as [$user, $caseNodeId, $expectedStatus]
        ) {
            Tinebase_Core::setUser($user);
            $httpResponse = Forms_Controller_PublicApi::getInstance()->userApiGetResponseFile(
                $response->getId(),
                $caseNodeId
            );
            $httpResponse->getBody()->rewind();
            $body = $httpResponse->getBody()->getContents();
            self::assertSame($expectedStatus, $httpResponse->getStatusCode(), $user->accountLoginName . ': ' . $body);
            if (200 === $expectedStatus) {
                self::assertSame('content of passport.pdf', $body);
                self::assertStringStartsWith('attachment;', $httpResponse->getHeaderLine('Content-Disposition'));
            }
        }
    }

    /**
     * the checks of the virus scan before a download, like the Filemanager: a quarantined file and a file whose scan is
     * pending are refused, a new file hidden by the scan is not found (with the message of a file) - on the routes of
     * the files to acknowledge and of the files of answers (the users are not the uploaders of the files). A clean file
     * is downloaded with its name in filename* (UTF-8) and as ASCII in filename.
     */
    public function testFilesBlockedByTheVirusScanAreRefused(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true], true);
        $ackNodeId = $this->_getAckNodeId($form);
        $this->_setGrants($form, 'sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        // a name with umlauts: the download sends it in filename* (fetch() of the answers panel reads a raw UTF-8
        // name in filename as ISO-8859-1)
        $tempFileId = $this->_createTempFileId('Pass Jürgen Groß.pdf');
        $this->_setAnonymous();
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Anna', 'single', [[
            Forms_Model_Answer::FLD_ITEM_ID         => $this->_ids['upload'],
            Forms_Model_Answer::FLD_VALUE_NODE_ID   => $tempFileId,
        ]]), false);
        self::assertSame(200, $status, print_r($data, true));
        Tinebase_Core::setUser($this->_originalTestUser);
        $response = $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->get($data['id']));
        Tinebase_Record_Expander::expandRecord($response);
        $uploadNodeId = $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $this->_ids['upload'],
            null
        )->{Forms_Model_Answer::FLD_VALUE_NODE_ID};

        $ackDisposition = 'attachment; filename="terms.pdf"; filename*=UTF-8\'\'terms.pdf';
        $routes = [
            'public file to acknowledge'    => [$ackNodeId, null, $ackDisposition,
                fn($api) => $api->publicApiGetFile($form->getId(), $ackNodeId)],
            'user file to acknowledge'      => [$ackNodeId, $this->_personas['sclever'], $ackDisposition,
                fn($api) => $api->userApiGetFile($form->getId(), $ackNodeId)],
            'file of an answer'             => [$uploadNodeId, $this->_originalTestUser,
                'attachment; filename="Pass J_rgen Gro_.pdf"; filename*=UTF-8\'\'Pass%20J%C3%BCrgen%20Gro%C3%9F.pdf',
                fn($api) => $api->userApiGetResponseFile($response->getId(), $uploadNodeId)],
        ];
        $cases = [
            'clean'         => [[], 200],
            'quarantined'   => [['is_quarantined' => 1], 403],
            'scan pending'  => [['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_REVISION], 403],
            'new file hidden by the scan' => [
                ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE],
                404,
            ],
        ];
        foreach ($routes as $label => [$nodeId, $user, $disposition, $call]) {
            foreach ($cases as $case => [$flags, $expectedStatus]) {
                Tinebase_Core::setUser($this->_originalTestUser);
                $this->_setAvScanFlags($nodeId, $flags + ['is_quarantined' => 0, 'avscan_pending' => 0]);
                $user ? Tinebase_Core::setUser($user) : $this->_setAnonymous();
                $httpResponse = $call(Forms_Controller_PublicApi::getInstance());
                $httpResponse->getBody()->rewind();
                $body = $httpResponse->getBody()->getContents();
                self::assertSame($expectedStatus, $httpResponse->getStatusCode(), $label . ', ' . $case . ': ' . $body);
                if (200 === $expectedStatus) {
                    self::assertStringStartsWith('content of ', $body);
                    self::assertSame($disposition, $httpResponse->getHeaderLine('Content-Disposition'), $label);
                } else {
                    self::assertStringNotContainsString('content of ', $body);
                }
                if (404 === $expectedStatus) {
                    // the message of a file, not "Form not found" - the answers panel shows it
                    $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
                    self::assertSame(
                        $translate->_('The file could not be opened.'),
                        json_decode($body, true)['error'] ?? null,
                        $label . ', ' . $case
                    );
                }
            }
        }
        Tinebase_Core::setUser($this->_originalTestUser);
    }

    /**
     * the uploaded files are attachments of the response: a replaced file answer deletes the old file, deleting the
     * response deletes its files
     */
    public function testFilesOfResponseAreDeleted(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true], true);
        $this->_setAnonymous();
        [$status, $data] = $this->_postResponse($form, $this->_getAnswersData('Anna', 'single', [[
            Forms_Model_Answer::FLD_ITEM_ID         => $this->_ids['upload'],
            Forms_Model_Answer::FLD_VALUE_NODE_ID   => $this->_createTempFileId('passport.pdf'),
        ]]), false);
        self::assertSame(200, $status, print_r($data, true));
        Tinebase_Core::setUser($this->_originalTestUser);

        $controller = Forms_Controller_FormResponse::getInstance();
        $fs = Tinebase_FileSystem::getInstance();
        $getUploadNodeId = function () use ($controller, $data) {
            $response = $this->_asOwner(fn() => $controller->get($data['id']));
            Tinebase_Record_Expander::expandRecord($response);
            return [$response, $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
                fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $this->_ids['upload'],
                null
            )];
        };
        [$response, $upload] = $getUploadNodeId();
        $oldNodeId = $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID};

        // another file for the answer: the old one is deleted
        $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID} = $this->_createTempFileId('passport-new.pdf');
        $controller->doValidation(false);
        try {
            $this->_asOwner(fn() => $controller->update($response));
        } finally {
            $controller->doValidation(true);
        }
        [, $upload] = $getUploadNodeId();
        $newNodeId = $upload->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        self::assertNotSame($oldNodeId, $newNodeId);
        self::assertSame('passport-new.pdf', $fs->get($newNodeId)->name);
        try {
            $fs->get($oldNodeId);
            self::fail('the replaced file is deleted');
        } catch (Tinebase_Exception_NotFound) {
        }

        // the response is deleted: its file too
        $this->_asOwner(fn() => $controller->delete([$response->getId()]));
        try {
            $fs->get($newNodeId);
            self::fail('the file of the deleted response is deleted');
        } catch (Tinebase_Exception_NotFound) {
        }
    }

    /**
     * the id of any node in the answer of a question that is no file upload: the answer doesn't keep it, so the
     * download of the files of the response never serves that node
     */
    public function testForeignNodeInAnswerIsNotDownloadable(): void
    {
        $form = $this->_createAppForm();
        // a file in the Filemanager (of the test user - the access of a user to the node doesn't matter here)
        $path = $this->_getPersonalFilemanagerPath() . '/foreign-' . Tinebase_Record_Abstract::generateUID(8) . '.txt';
        $filemanager = new Filemanager_Frontend_Json();
        $filemanager->createNode($path, Tinebase_Model_Tree_FileObject::TYPE_FILE, [], false);
        $node = $filemanager->createNode(
            $path,
            Tinebase_Model_Tree_FileObject::TYPE_FILE,
            $this->_createTempFileId('foreign.txt'),
            true
        );

        $answers = $this->_getAnswersData('Anna');
        $answers[0][Forms_Model_Answer::FLD_VALUE_NODE_ID] = $node['id'];
        [$status, $data] = $this->_postResponse($form, $answers, true);
        self::assertSame(200, $status, print_r($data, true));

        [$status] = $this->_call(fn($api) => $api->userApiGetResponseFile($data['id'], $node['id']));
        self::assertSame(403, $status);
    }

    public function testFileToAcknowledge(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true], true);
        $ackNodeId = $this->_getAckNodeId($form);
        self::assertSame($this->_getAttachmentPath($form) . '/terms.pdf', $this->_getNodePath($ackNodeId));

        $this->_setAnonymous();
        $httpResponse = Forms_Controller_PublicApi::getInstance()->publicApiGetFile($form->getId(), $ackNodeId);
        $httpResponse->getBody()->rewind();
        self::assertSame(200, $httpResponse->getStatusCode());
        self::assertSame('content of terms.pdf', $httpResponse->getBody()->getContents());

        // another node is not a file of the form
        $folderId = Tinebase_FileSystem::getInstance()->stat(dirname(
            Tinebase_FileSystem::getInstance()->getPathOfNode($ackNodeId, true)
        ))->getId();
        [$status] = $this->_call(fn($api) => $api->publicApiGetFile($form->getId(), $folderId));
        self::assertSame(403, $status);

        // the file of a form that is not public
        Tinebase_Core::setUser($this->_originalTestUser);
        $notPublic = $this->_createAppForm(null, [], true);
        $notPublicAck = $this->_getAckNodeId($notPublic);
        self::assertSame(200, Forms_Controller_PublicApi::getInstance()
            ->userApiGetFile($notPublic->getId(), $notPublicAck)->getStatusCode());
        $this->_setAnonymous();
        [$status] = $this->_call(fn($api) => $api->publicApiGetFile($notPublic->getId(), $notPublicAck));
        self::assertSame(403, $status);
        // the file of the other form
        [$status] = $this->_call(fn($api) => $api->publicApiGetFile($form->getId(), $notPublicAck));
        self::assertSame(403, $status);
    }

    // --- helpers ---

    /**
     * sets the flags of the virus scan of the current revision of the node (as the scan does)
     *
     * @param array<string, int> $flags
     */
    protected function _setAvScanFlags(string $nodeId, array $flags): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        $node = $fs->get($nodeId);
        $db = Tinebase_Core::getDb();
        $db->update(
            SQL_TABLE_PREFIX . 'tree_filerevisions',
            $flags,
            $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $node->object_id) . ' AND '
                . $db->quoteInto($db->quoteIdentifier('revision') . ' = ?', (int)$node->revision)
        );
        $fs->clearStatCache();
    }

    protected function _setAnonymous(): void
    {
        Tinebase_Core::setUser(Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS));
    }

    /**
     * @return array [status, decoded json body]
     */
    protected function _call(callable $call): array
    {
        /** @var \Psr\Http\Message\ResponseInterface $response */
        $response = $call(Forms_Controller_PublicApi::getInstance());
        $response->getBody()->rewind();
        return [$response->getStatusCode(), json_decode($response->getBody()->getContents(), true)];
    }

    protected function _postResponse(
        Forms_Model_Form $form,
        array $answers,
        bool $asUser,
        string $language = 'de',
        array $headers = []
    ): array {
        $json = json_encode(['answers' => $answers, 'language' => $language]);
        $uri = '/Forms/' . ($asUser ? 'user' : 'public') . '/form/' . $form->getId() . '/response';
        $headers += ['Content-Type' => 'application/json'];
        Tinebase_Core::set(Tinebase_Core::REQUEST, Tinebase_Http_Request::fromString(
            "POST $uri HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . implode('', array_map(fn($name, $value) => "$name: $value\r\n", array_keys($headers), $headers))
            . 'Content-Length: ' . strlen($json) . "\r\n"
            . "\r\n"
            . $json
        ));
        return $this->_call(fn($api) => $asUser
            ? $api->userApiPostResponse($form->getId())
            : $api->publicApiPostResponse($form->getId()));
    }

    protected function _getResponses(Forms_Model_Form $form): Tinebase_Record_RecordSet
    {
        return Forms_Controller_FormResponse::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                ['field' => Forms_Model_FormResponse::FLD_FORM_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );
    }

    protected function _getAnswerValue(array $answers, string $key): mixed
    {
        foreach ($answers as $answer) {
            if ($answer[Forms_Model_Answer::FLD_ITEM_ID] === $this->_ids[$key]) {
                return $answer[Forms_Model_Answer::FLD_VALUE_TEXT];
            }
        }
        return null;
    }

    protected function _getAckNodeId(Forms_Model_Form $form): string
    {
        $ack = Forms_Controller_Form::getInstance()->getExpandedForm($form->getId())->{Forms_Model_Form::FLD_ITEMS}
            ->find(Forms_Model_FormItem::FLD_TYPE, Forms_Model_FormItem::TYPE_FILE_ACK);
        return $ack->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID];
    }

    /**
     * grants of the folder of the form: the test user all, the persona the given grants
     */
    protected function _setGrants(Forms_Model_Form $form, string $persona, array $personaGrants): void
    {
        $container = Tinebase_Container::getInstance()->getContainerById(
            $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)
        );
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($container, true);
        $grantClass = $container->getGrantClass();
        $grants->addRecord(new $grantClass(
            ['account_id' => $this->_personas[$persona]->getId(), 'account_type' => 'user'] + $personaGrants
        ));
        Tinebase_Container::getInstance()->setGrants($container, $grants, true);
    }
}
