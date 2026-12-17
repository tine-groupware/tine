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

    // --- notifications ---

    public function testNoNotificationWithoutRecipients(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);

        self::flushMailer();
        $this->_setAnonymous();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), false);
        self::assertSame(200, $status);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertSame([], self::getMessages());
    }

    public function testNotificationOnNewResponse(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        // sclever may not read the form (personal folder of the test user): no email for her
        $this->_setRecipients($form, [$this->_originalTestUser->getId(), $this->_personas['sclever']->getId()]);

        self::flushMailer();
        $this->_setAnonymous();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna Answer'), false);
        self::assertSame(200, $status);
        Tinebase_Core::setUser($this->_originalTestUser);

        $translate = $this->_getTranslationOfUser($this->_originalTestUser);
        [$subject, $body] = $this->_getNotification($this->_originalTestUser);
        self::assertSame(
            sprintf($translate->_('New response to the form "%s"'), $form->{Forms_Model_Form::FLD_NAME}),
            $subject
        );
        self::assertStringContainsString($translate->_('anonymous (public link)'), $body);
        self::assertStringContainsString(
            Forms_Controller_ResponseNotification::getAnswersUrl($form->getId()),
            $body
        );
        self::assertStringContainsString('/#/Forms/showAnswers/' . $form->getId(), $body);
        // no answers in the email
        self::assertStringNotContainsString('Anna Answer', $body);

        // a response of a logged in user: with the name
        self::flushMailer();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true);
        self::assertSame(200, $status);
        [, $body] = $this->_getNotification($this->_originalTestUser);
        self::assertStringContainsString($this->_originalTestUser->accountDisplayName, $body);
    }

    public function testNotificationInTheLanguageOfTheRecipient(): void
    {
        $form = $this->_createAppForm();
        $this->_setGrants($form, 'sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        $this->_setGrants($form, 'pwulf', [Tinebase_Model_Grants::GRANT_READ => true]);
        $scleverId = $this->_personas['sclever']->getId();
        $pwulfId = $this->_personas['pwulf']->getId();
        $this->_setRecipients($form, [$scleverId, $pwulfId]);
        $preferences = Tinebase_Core::getPreference();
        try {
            $preferences->setValueForUser(Tinebase_Preference::LOCALE, 'de', $scleverId, true);
            $preferences->setValueForUser(Tinebase_Preference::LOCALE, 'en', $pwulfId, true);

            self::flushMailer();
            [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true);
            self::assertSame(200, $status);

            // (a text without quotes: the po files of a development setup don't translate texts with quotes)
            [, $body] = $this->_getNotification($this->_personas['sclever']);
            self::assertStringContainsString('Gesendet am: ', $body);
            [, $body] = $this->_getNotification($this->_personas['pwulf']);
            self::assertStringContainsString('Sent on: ', $body);
        } finally {
            // the rollback of the test doesn't reset the preferences cached in the process (the next tests)
            $preferences->resetAppPrefsCache();
        }
    }

    /**
     * only new responses are notified: not a response changed by the user who sent it, nor the answers changed in the
     * edit dialog of the form
     */
    public function testNoNotificationOnChangedResponse(): void
    {
        $form = $this->_createAppForm();
        $this->_setRecipients($form, [$this->_originalTestUser->getId()]);

        self::flushMailer();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true);
        self::assertSame(200, $status);
        self::assertCount(1, self::getMessages());

        // changed by the user who sent it
        self::flushMailer();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anne'), true);
        self::assertSame(200, $status);
        self::assertCount(1, $this->_getResponses($form));
        self::assertSame([], self::getMessages());

        // changed in the edit dialog of the form
        self::flushMailer();
        $response = $this->_getResponses($form)->getFirstRecord();
        Tinebase_Record_Expander::expandRecord($response);
        $responseData = $response->toArray();
        (new Forms_Frontend_Json())->saveFormResponse($responseData);
        self::assertSame([], self::getMessages());
    }

    public function testNotificationOfDeletedResponse(): void
    {
        $form = $this->_createAppForm();
        $this->_setRecipients($form, [$this->_originalTestUser->getId()]);
        $response = $this->_createAppResponse($form);
        $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->delete([$response->getId()]));

        self::flushMailer();
        self::assertSame(0, Forms_Controller_ResponseNotification::getInstance()->send($response->getId()));
        self::assertSame([], self::getMessages());
    }

    /**
     * the emails are queued in the transaction of the response and sent after its commit - none for a response that
     * is rolled back (e.g. the first try of Forms_Controller::retryOnDbConflict())
     */
    public function testNotificationAfterTheCommit(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        $this->_setRecipients($form, [$this->_originalTestUser->getId()]);
        $openTransactions = count(Tinebase_TransactionManager::getInstance()->getOpenTransactionIds());
        $notification = new class extends Forms_Controller_ResponseNotification {
            /** @var array<int> the open transactions on each call of queue() */
            public array $openTransactions = [];

            public function __construct()
            {
            }

            public function queue(Forms_Model_Form $form, Forms_Model_FormResponse $response): void
            {
                $this->openTransactions[] = count(Tinebase_TransactionManager::getInstance()->getOpenTransactionIds());
                parent::queue($form, $response);
            }
        };
        (new ReflectionProperty(Forms_Controller_ResponseNotification::class, '_instance'))
            ->setValue(null, $notification);
        $actionQueue = Tinebase_ActionQueue::getInstance();
        // the test helper sends the actions at once
        $waitForTransactionManager = Tinebase_ActionQueue::$waitForTransactionManager;
        Tinebase_ActionQueue::$waitForTransactionManager = true;
        try {
            self::flushMailer();
            $this->_setAnonymous();
            [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), false);
            Tinebase_Core::setUser($this->_originalTestUser);
            self::assertSame(200, $status);
            // in the transaction of the response (one more than the one of the test)
            self::assertSame([$openTransactions + 1], $notification->openTransactions);
            self::assertSame([], self::getMessages(), 'not before the commit');
            // what the commit of the transaction runs
            $actionQueue->transactionCommit();
            self::assertCount(1, $this->_getMessagesTo($this->_originalTestUser));

            // rolled back: what the rollback of the transaction runs
            self::flushMailer();
            $this->_setAnonymous();
            [$status] = $this->_postResponse($form, $this->_getAnswersData('Anne'), false);
            Tinebase_Core::setUser($this->_originalTestUser);
            self::assertSame(200, $status);
            $actionQueue->transactionRollback();
            $actionQueue->transactionCommit();
            self::assertSame([], self::getMessages());
        } finally {
            Tinebase_ActionQueue::$waitForTransactionManager = $waitForTransactionManager;
            $actionQueue->transactionRollback();
            Forms_Controller_ResponseNotification::destroyInstance();
            Tinebase_Core::setUser($this->_originalTestUser);
        }
    }

    /**
     * the email names the user who sent the response - also when the user is deleted until the email is sent
     */
    public function testNotificationNamesADeletedSender(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        $this->_setRecipients($form, [$this->_originalTestUser->getId()]);
        $sender = $this->_createTestUser();
        $actionQueue = Tinebase_ActionQueue::getInstance();
        // sent after the commit, not at once (the test helper)
        $waitForTransactionManager = Tinebase_ActionQueue::$waitForTransactionManager;
        Tinebase_ActionQueue::$waitForTransactionManager = true;
        try {
            self::flushMailer();
            Tinebase_Core::setUser($sender);
            [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), true);
            Tinebase_Core::setUser($this->_originalTestUser);
            self::assertSame(200, $status);
            Tinebase_User::getInstance()->deleteUser($sender->getId());
            // what the commit of the transaction runs
            $actionQueue->transactionCommit();
        } finally {
            Tinebase_ActionQueue::$waitForTransactionManager = $waitForTransactionManager;
            $actionQueue->transactionRollback();
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        [, $body] = $this->_getNotification($this->_originalTestUser);
        self::assertStringContainsString(': ' . $sender->accountDisplayName . "\n", $body);
    }

    /**
     * the public link must not flood the mailboxes of the recipients: at most LIMIT_PER_HOUR responses to a form within
     * an hour are notified, the email of the last one says so
     */
    public function testNotificationLimitPerHour(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        $this->_setRecipients($form, [$this->_originalTestUser->getId()]);
        // responses of the last hour, not sent with the page (no emails) - they count
        for ($i = 1; $i < Forms_Controller_ResponseNotification::LIMIT_PER_HOUR; $i++) {
            $this->_createAppResponse($form, 'Anna ' . $i);
        }
        $translate = $this->_getTranslationOfUser($this->_originalTestUser);
        $limitText = $translate->_('Many responses at the moment: the next responses are not notified by email.');

        // the last one notified
        [, $body] = $this->_postAnonymousResponseAndGetNotification($form);
        self::assertStringContainsString($limitText, $body);
        self::assertStringContainsString(
            sprintf(
                $translate->_('Emails are sent again when there are fewer than %d responses within an hour.'),
                Forms_Controller_ResponseNotification::LIMIT_PER_HOUR
            ),
            $body
        );

        // the next one: saved, no email
        self::flushMailer();
        $this->_setAnonymous();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anne'), false);
        self::assertSame(200, $status);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertSame([], self::getMessages());
        self::assertCount(Forms_Controller_ResponseNotification::LIMIT_PER_HOUR + 1, $this->_getResponses($form));

        // an hour later they don't count any more
        $db = Tinebase_Core::getDb();
        $db->update(SQL_TABLE_PREFIX . Forms_Model_FormResponse::TABLE_NAME, [
            'creation_time' => Tinebase_DateTime::now()->subHour(2)->format(Tinebase_Record_Abstract::ISO8601LONG),
        ], $db->quoteInto($db->quoteIdentifier(Forms_Model_FormResponse::FLD_OWNER_ID) . ' = ?', $form->getId()));
        [, $body] = $this->_postAnonymousResponseAndGetNotification($form);
        self::assertStringNotContainsString($limitText, $body);
    }

    /**
     * an error with one recipient (also an Error, e.g. a TypeError of strict types) doesn't stop the emails of the
     * others
     */
    public function testNotificationErrorOfOneRecipient(): void
    {
        $form = $this->_createAppForm();
        $sclever = $this->_personas['sclever'];
        $this->_setGrants($form, 'sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        $this->_setRecipients($form, [$this->_originalTestUser->getId(), $sclever->getId()]);
        $response = $this->_createAppResponse($form);

        $notification = new class ($this->_originalTestUser->getId()) extends Forms_Controller_ResponseNotification {
            public function __construct(protected string $failingAccountId)
            {
            }

            protected function _sendTo(
                string $accountId,
                Forms_Model_Form $form,
                ?string $senderName,
                ?Tinebase_DateTime $time,
                bool $limitReached = false
            ): bool {
                if ($accountId === $this->failingAccountId) {
                    throw new TypeError('test error of the first recipient');
                }
                return parent::_sendTo($accountId, $form, $senderName, $time, $limitReached);
            }
        };

        self::flushMailer();
        self::assertSame(1, $notification->send($response->getId()));
        self::assertCount(1, $this->_getMessagesTo($sclever));
    }

    /**
     * only users who may log in and read the form get the email: the run right of Forms and the read or admin grant of
     * its folder (the admin grant includes the others) - deleted and expired users get none, the others get theirs
     *
     * The users who get one are the users who may open the link: the check of Forms itself, as each user
     * (Forms_Controller_Form::checkFormGrant()) - the emails don't check it so (see
     * Forms_Controller_ResponseNotification::_mayReadForm()).
     */
    public function testNotificationOnlyToUsersWhoMayReadTheForm(): void
    {
        $form = $this->_createAppForm(null, [Forms_Model_Form::FLD_IS_PUBLIC => true]);
        $sclever = $this->_personas['sclever'];
        $jsmith = $this->_personas['jsmith'];
        $pwulf = $this->_personas['pwulf'];
        $rwright = $this->_personas['rwright'];
        $this->_setGrants($form, $sclever, [Tinebase_Model_Grants::GRANT_ADMIN => true]);
        $this->_setGrants($form, $jsmith, [Tinebase_Model_Grants::GRANT_READ => true]);
        $this->_setGrants($form, $pwulf, [Tinebase_Model_Grants::GRANT_READ => true]);
        // the read grant, but not the run right of Forms: a user in a group without roles (the roles of the other
        // users stay as they are)
        $noRunRight = $this->_createTestUser(['accountPrimaryGroup' => Admin_Controller_Group::getInstance()->create(
            new Tinebase_Model_Group(['name' => 'phpunit_' . Tinebase_Record_Abstract::generateUID(8)])
        )->getId()] + $this->_getUserData());
        self::assertFalse($noRunRight->hasRight(Forms_Config::APP_NAME, Tinebase_Acl_Rights::RUN));
        $this->_setGrants($form, $noRunRight, [Tinebase_Model_Grants::GRANT_READ => true]);
        $deleted = $this->_createTestUser();
        // the deleted user first: the others still get theirs
        $this->_setRecipients($form, [$deleted->getId(), $sclever->getId(), $jsmith->getId(), $pwulf->getId(),
            $rwright->getId(), $noRunRight->getId()]);
        Tinebase_User::getInstance()->deleteUser($deleted->getId());
        // expired since yesterday (the status compares the day of the expiry date, see Tinebase_User_Sql)
        Tinebase_User::getInstance()->setExpiryDate($pwulf->getId(), Tinebase_DateTime::now()->subDay(1));
        self::assertSame(
            Tinebase_Model_User::ACCOUNT_STATUS_EXPIRED,
            Tinebase_User::getInstance()->getFullUserById($pwulf->getId())->accountStatus
        );

        self::flushMailer();
        $this->_setAnonymous();
        [$status] = $this->_postResponse($form, $this->_getAnswersData('Anna'), false);
        self::assertSame(200, $status);
        Tinebase_Core::setUser($this->_originalTestUser);
        self::assertCount(1, $this->_getMessagesTo($sclever), 'the admin grant only');
        self::assertCount(1, $this->_getMessagesTo($jsmith), 'the read grant');
        self::assertCount(0, $this->_getMessagesTo($pwulf), 'expired');
        self::assertCount(0, $this->_getMessagesTo($rwright), 'no grant');
        self::assertCount(0, $this->_getMessagesTo($noRunRight), 'no run right: couldn\'t open the link');
        self::assertCount(2, self::getMessages(), 'none to the deleted user');

        foreach ([$sclever, $jsmith, $pwulf, $rwright, $noRunRight] as $user) {
            self::assertSame(
                $this->_mayOpenForm($user, $form),
                1 === count($this->_getMessagesTo($user)),
                'the email to ' . $user->accountLoginName . ' and whether the user may open the form'
            );
        }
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

    /**
     * the users who get the emails of the form (ids)
     */
    protected function _setRecipients(Forms_Model_Form $form, array $accountIds): void
    {
        $controller = Forms_Controller_Form::getInstance();
        $form = $controller->get($form->getId());
        $form->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS} = array_map(
            fn(string $id) => [Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID => $id],
            $accountIds
        );
        $controller->update($form);
    }

    /**
     * whether the user may open the form of the link of the emails: log in (enabled), the run right of Forms and the
     * check of Forms itself (as the user)
     */
    protected function _mayOpenForm(Tinebase_Model_User $user, Forms_Model_Form $form): bool
    {
        $fullUser = Tinebase_User::getInstance()->getFullUserById($user->getId());
        if (
            Tinebase_Model_User::ACCOUNT_STATUS_ENABLED !== $fullUser->accountStatus
            || !$fullUser->hasRight(Forms_Config::APP_NAME, Tinebase_Acl_Rights::RUN)
        ) {
            return false;
        }
        Tinebase_Core::setUser($fullUser);
        try {
            return Forms_Controller_Form::getInstance()->checkFormGrant(
                $form,
                Tinebase_Controller_Record_Abstract::ACTION_GET,
                false
            );
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
    }

    /**
     * a new anonymous response, and the one email of it to the test user: [subject, body]
     */
    protected function _postAnonymousResponseAndGetNotification(Forms_Model_Form $form): array
    {
        self::flushMailer();
        $this->_setAnonymous();
        try {
            [$status] = $this->_postResponse($form, $this->_getAnswersData('Anonymous'), false);
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
        self::assertSame(200, $status);
        return $this->_getNotification($this->_originalTestUser);
    }

    protected function _getTranslationOfUser(Tinebase_Model_User $user): Zend_Translate
    {
        return Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, Tinebase_Translation::getLocale(
            Tinebase_Core::getPreference()->getValueForUser(Tinebase_Preference::LOCALE, $user->getId())
        ));
    }

    /**
     * the one email to the user: [subject, body]
     */
    protected function _getNotification(Tinebase_Model_User $user): array
    {
        $messages = $this->_getMessagesTo($user);
        self::assertCount(1, $messages, 'emails to ' . $user->accountLoginName . ': ' . count($messages));
        return [
            iconv_mime_decode($messages[0]->getSubject(), 0, 'UTF-8'),
            quoted_printable_decode($messages[0]->getBodyText()->getRawContent()),
        ];
    }

    /**
     * @return array<Zend_Mail> the emails sent to the user
     */
    protected function _getMessagesTo(Tinebase_Model_User $user): array
    {
        $email = Tinebase_User::getInstance()->getFullUserById($user->getId())->accountEmailAddress;
        return array_values(array_filter(
            self::getMessages(),
            fn(Zend_Mail $message) => in_array($email, $message->getRecipients(), true)
        ));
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
    /**
     * @param string|Tinebase_Model_User $persona the login name of a persona, or a user
     */
    protected function _setGrants(
        Forms_Model_Form $form,
        string|Tinebase_Model_User $persona,
        array $personaGrants
    ): void {
        $container = Tinebase_Container::getInstance()->getContainerById(
            $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)
        );
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($container, true);
        $grantClass = $container->getGrantClass();
        $user = $persona instanceof Tinebase_Model_User ? $persona : $this->_personas[$persona];
        $grants->addRecord(new $grantClass(
            ['account_id' => $user->getId(), 'account_type' => 'user'] + $personaGrants
        ));
        Tinebase_Container::getInstance()->setGrants($container, $grants, true);
    }
}
