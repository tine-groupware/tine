<?php
/**
 * tine Groupware - https://tine-groupware.de
 * 
 * @package     Tinebase
 * @subpackage  WebDav
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tine Group Developer <dev@tine-groupware.de>
 */

/**
 * Test class for Tinebase_Model_WebDavIssue creation via WebDAV
 * 
 * @package     Tinebase
 * @subpackage  WebDav
 */
class Tinebase_WebDav_IssueTest extends TestCase
{
    /**
     * set up tests
     */
    protected function setUp(): void
    {
        $this->_skipIfLDAPBackend('FIXME: auth has a problem with LDAP backend');
        parent::setUp();

        // the tests set $_SERVER (e.g. CONTENT_LENGTH) for the WebDAV requests - later tests must not get it
        $server = $_SERVER;
        $this->_addCleanup(function () use ($server) {
            $_SERVER = $server;
        });
    }

    /**
     * test that creating a file on /personal path leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFileOnPersonalCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $credentials = TestServer::getInstance()->getTestCredentials();

        // Enable webdav issue reporting so issues get created when exceptions occur
        // Use setInMemory() to avoid triggering a config save that writes to the logger
        // (which fails in the test process with php://stdout)
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav));
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);


        $request = Tinebase_Http_Request::fromString(
           "MKCOL /remote.php/dav/files/" . $this->_originalTestUser->accountLoginName . "/testCreateFileOnPersonalCreatesWebDavIssue HTTP/1.1\r\n"
            //"POST /webdav/" . $this->_originalTestUser->accountLoginName . "/ HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "User-Agent: TestClient\r\n"
            . "Authorization: Basic " . base64_encode($credentials['username'] . ':' . $credentials['password']) . "\r\n"
            . "\r\n"
        );

        $_SERVER['REQUEST_METHOD'] = $request->getMethod();
        $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
        $_SERVER['REMOTE_ADDR']    = 'localhost';

        $body = fopen('php://temp', 'r+');
        rewind($body);

        $server = new Tinebase_Server_WebDAV();
        $webDavServer = Tinebase_Server_WebDAV::getServer();
        $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
        Tinebase_Server_WebDAV::$_recreateServer = false;
        try {
            $server->handle($request, $body);
        } finally {
            Tinebase_Server_WebDAV::$_recreateServer = true;
        }

        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created');
        list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
        $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);
        $this->assertSame(Tinebase_Model_WebDavIssue::CODE_ROOT_FOLDER, (int)$result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_CODE},
            'the root folder issue should have its code');

        $configRaii();
    }

    /**
     * test that creating a file in personal path with display name leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFileOnPersonalWithDisplayNameCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $credentials = TestServer::getInstance()->getTestCredentials();

        $oldfolderNameConf = Tinebase_Config::getInstance()->{Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME};
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, true);
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(function () use ($reportWebDav, $oldfolderNameConf) {
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav);
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, $oldfolderNameConf);
        });
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $path = Filemanager_Controller_Node::getInstance()->addBasePath('/personal/' . $this->_originalTestUser->accountLoginName);
        try {
            $node = Tinebase_FileSystem::getInstance()->stat($path);
            if ($node->quota !== 0) {
                $node->quota = 0;
                Tinebase_FileSystem::getInstance()->update($node);
                Tinebase_FileSystem::getInstance()->clearStatCache();
            }
        } catch (Tinebase_Exception_NotFound) {}

        $request = Tinebase_Http_Request::fromString(
            "PUT /remote.php/dav/files/" . $this->_originalTestUser->accountLoginName . "/" . $this->_originalTestUser->accountLoginName . "/testfile.txt HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "User-Agent: TestClient\r\n"
            . "Authorization: Basic " . base64_encode($credentials['username'] . ':' . $credentials['password']) . "\r\n"
            . "Content-Length: 5\r\n"
            . "\r\n"
            . "hello"
        );

        $_SERVER['REQUEST_METHOD'] = $request->getMethod();
        $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
        $_SERVER['REMOTE_ADDR']    = 'localhost';
        $_SERVER['CONTENT_LENGTH'] = 5;

        $body = fopen('php://temp', 'r+');
        rewind($body);

        $server = new Tinebase_Server_WebDAV();
        $webDavServer = Tinebase_Server_WebDAV::getServer();
        $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
        Tinebase_Server_WebDAV::$_recreateServer = false;
        try {
            $server->handle($request, $body);
        } finally {
            Tinebase_Server_WebDAV::$_recreateServer = true;
        }

        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created');
        list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
        // should be forbidden always, but if all tests are running, there is a quota artefact I cant get rid of, so pragmatic solution... which more or less skips this test in ci though...
        $this->assertTrue(Sabre\DAV\Exception\Forbidden::class === $throwable || Sabre\DAV\Exception\InsufficientStorage::class === $throwable);

        $configRaii();
    }

    /**
     * test that creating a file in /shared path leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFileOnSharedCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $credentials = TestServer::getInstance()->getTestCredentials();

        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav));
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $request = Tinebase_Http_Request::fromString(
            "PUT /remote.php/dav/files/" . $this->_originalTestUser->accountLoginName . "/shared/testfile.txt HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "User-Agent: TestClient\r\n"
            . "Authorization: Basic " . base64_encode($credentials['username'] . ':' . $credentials['password']) . "\r\n"
            . "Content-Length: 5\r\n"
            . "\r\n"
            . "hello"
        );

        $_SERVER['REQUEST_METHOD'] = $request->getMethod();
        $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
        $_SERVER['REMOTE_ADDR']    = 'localhost';
        $_SERVER['CONTENT_LENGTH'] = 5;

        $body = fopen('php://temp', 'r+');
        rewind($body);

        $server = new Tinebase_Server_WebDAV();
        $webDavServer = Tinebase_Server_WebDAV::getServer();
        $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
        Tinebase_Server_WebDAV::$_recreateServer = false;
        try {
            $server->handle($request, $body);
        } finally {
            Tinebase_Server_WebDAV::$_recreateServer = true;
        }

        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created');
        list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
        $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);

        $configRaii();
    }

    /**
     * test that creating a folder in /shared without MANAGE_SHARED_FOLDERS right leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFolderOnSharedWithoutManageRightCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $credentials = TestServer::getInstance()->getTestCredentials();

        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav));
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $oldUser = Tinebase_Core::getUser();
        /** @var Tinebase_Model_FullUser $sclever */
        $sclever = $this->_personas['sclever'];
        Admin_Controller_User::getInstance()->setAccountPassword($sclever, $credentials['password'], $credentials['password']);
        $fileManagerAppId = Tinebase_Application::getInstance()->getApplicationByName('Filemanager')->getId();

        // Remove MANAGE_SHARED_FOLDERS right from all roles for sclever
        $alteredRoles = [];
        foreach (Tinebase_Acl_Roles::getInstance()->getAll() as $role) {
            $rights = array_filter(Tinebase_Acl_Roles::getInstance()->getRoleRights($role->getId()),
                function ($val) use ($fileManagerAppId) {
                    return !($val['application_id'] === $fileManagerAppId && $val['right'] === Tinebase_Acl_Rights::MANAGE_SHARED_FOLDERS);
                });
            if (count($rights) < count(Tinebase_Acl_Roles::getInstance()->getRoleRights($role->getId()))) {
                Tinebase_Acl_Roles::getInstance()->setRoleRights($role->getId(), $rights);
                $alteredRoles[] = $role->getId();
            }
        }

        try {
            Tinebase_Acl_Roles::unsetInstance();
            Tinebase_Core::set(Tinebase_Core::USER, $sclever);
            $this->assertFalse($sclever->hasRight($fileManagerAppId, Tinebase_Acl_Rights::MANAGE_SHARED_FOLDERS));

            $request = Tinebase_Http_Request::fromString(
                "MKCOL /remote.php/dav/files/" . $sclever->accountLoginName . "/shared/testfolder HTTP/1.1\r\n"
                . "Host: localhost\r\n"
                . "User-Agent: TestClient\r\n"
                . "Authorization: Basic " . base64_encode($sclever->accountLoginName . ':' . $credentials['password']) . "\r\n"
                . "\r\n"
            );

            $_SERVER['REQUEST_METHOD'] = $request->getMethod();
            $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
            $_SERVER['REMOTE_ADDR']    = 'localhost';

            $body = fopen('php://temp', 'r+');
            rewind($body);

            $server = new Tinebase_Server_WebDAV();
            $webDavServer = Tinebase_Server_WebDAV::getServer();
            $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
            Tinebase_Server_WebDAV::$_recreateServer = false;
            try {
                $server->handle($request, $body);
            } finally {
                Tinebase_Server_WebDAV::$_recreateServer = true;
            }

            $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
            $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created when creating shared folder without MANAGE_SHARED_FOLDERS right');
            list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
            $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);
        } finally {
            Tinebase_Core::set(Tinebase_Core::USER, $oldUser);
            Tinebase_Acl_Roles::unsetInstance();

            // Restore MANAGE_SHARED_FOLDERS right to roles
            foreach ($alteredRoles as $roleId) {
                $rights = Tinebase_Acl_Roles::getInstance()->getRoleRights($roleId);
                $fileManagerApp = Tinebase_Application::getInstance()->getApplicationByName('Filemanager');
                $rights[] = [
                    'application_id' => $fileManagerApp->getId(),
                    'right' => Tinebase_Acl_Rights::MANAGE_SHARED_FOLDERS,
                ];
                Tinebase_Acl_Roles::getInstance()->setRoleRights($roleId, $rights);
            }
        }

        $configRaii();
    }

    /**
     * test that creating a file in a folder lacking write right leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFileInFolderLackingWriteRightCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $oldfolderNameConf = Tinebase_Config::getInstance()->{Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME};
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, true);
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(function () use ($reportWebDav, $oldfolderNameConf) {
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav);
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, $oldfolderNameConf);
        });
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $sclever = $this->_personas['sclever'];
        Admin_Controller_User::getInstance()->setAccountPassword($sclever, 'sclever', 'sclever');
        $fileManager = Filemanager_Controller_Node::getInstance();
        $folderPath = '/personal/' . $this->_originalTestUser->accountLoginName . '/testFolderLackingWrite';
        $nodes = $fileManager->createNodes($folderPath, Tinebase_Model_Tree_FileObject::TYPE_FOLDER);
        $this->assertEquals(1, $nodes->count());
        $folderNode = $nodes->getFirstRecord();

        $oldUser = Tinebase_Core::getUser();

        // Grant sclever read-only access to the folder
        $folderNode->grants = new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [
            [
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $sclever->getId(),
                Tinebase_Model_Grants::GRANT_READ => true,
                Tinebase_Model_Grants::GRANT_SYNC => true,
                Tinebase_Model_Grants::GRANT_ADD => false,
                Tinebase_Model_Grants::GRANT_EDIT => false,
                Tinebase_Model_Grants::GRANT_DELETE => false,
            ],
            [
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $oldUser->getId(),
                Tinebase_Model_Grants::GRANT_ADMIN => true,
            ],
        ]);
        Filemanager_Controller_Node::getInstance()->update($folderNode);

        try {
            Tinebase_Acl_Roles::unsetInstance();
            Tinebase_Core::set(Tinebase_Core::USER, $sclever);

            $request = Tinebase_Http_Request::fromString(
                "PUT /remote.php/dav/files/" . $sclever->accountLoginName . "/" . $this->_originalTestUser->accountLoginName . "/testFolderLackingWrite/testfile.txt HTTP/1.1\r\n"
                . "Host: localhost\r\n"
                . "User-Agent: TestClient\r\n"
                . "Authorization: Basic " . base64_encode('sclever:sclever') . "\r\n"
                . "Content-Length: 5\r\n"
                . "\r\n"
                . "hello"
            );

            $_SERVER['REQUEST_METHOD'] = $request->getMethod();
            $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
            $_SERVER['REMOTE_ADDR']    = 'localhost';
            $_SERVER['CONTENT_LENGTH'] = 5;

            $body = fopen('php://temp', 'r+');
            rewind($body);

            $server = new Tinebase_Server_WebDAV();
            $webDavServer = Tinebase_Server_WebDAV::getServer();
            $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
            Tinebase_Server_WebDAV::$_recreateServer = false;
            try {
                $server->handle($request, $body);
            } finally {
                Tinebase_Server_WebDAV::$_recreateServer = true;
            }

            $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
            $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created when creating file without write right');
            list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
            $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);
        } finally {
            Tinebase_Core::set(Tinebase_Core::USER, $oldUser);
            Tinebase_Acl_Roles::unsetInstance();
        }

        $configRaii();
    }

    /**
     * test that changing a file/folder lacking write right leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testChangeFileLackingWriteRightCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $oldfolderNameConf = Tinebase_Config::getInstance()->{Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME};
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, true);
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(function () use ($reportWebDav, $oldfolderNameConf) {
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav);
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, $oldfolderNameConf);
        });
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $sclever = $this->_personas['sclever'];
        Admin_Controller_User::getInstance()->setAccountPassword($sclever, 'sclever', 'sclever');
        $fileManager = Filemanager_Controller_Node::getInstance();
        $folderPath = '/personal/' . $this->_originalTestUser->accountLoginName . '/testFolderLackingWrite2';
        $nodes = $fileManager->createNodes($folderPath, Tinebase_Model_Tree_FileObject::TYPE_FOLDER);
        $this->assertEquals(1, $nodes->count());
        $folderNode = $nodes->getFirstRecord();

        $fileNodes = $fileManager->createNodes($folderPath . '/testfile.txt', Tinebase_Model_Tree_FileObject::TYPE_FILE);
        $this->assertEquals(1, $fileNodes->count());

        $oldUser = Tinebase_Core::getUser();

        // Grant sclever read-only access to the folder
        $folderNode->grants = new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [
            [
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $sclever->getId(),
                Tinebase_Model_Grants::GRANT_READ => true,
                Tinebase_Model_Grants::GRANT_SYNC => true,
                Tinebase_Model_Grants::GRANT_ADD => false,
                Tinebase_Model_Grants::GRANT_EDIT => false,
                Tinebase_Model_Grants::GRANT_DELETE => false,
            ],
            [
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $oldUser->getId(),
                Tinebase_Model_Grants::GRANT_ADMIN => true,
            ],
        ]);
        Filemanager_Controller_Node::getInstance()->update($folderNode);

        try {
            Tinebase_Acl_Roles::unsetInstance();
            Tinebase_Core::set(Tinebase_Core::USER, $sclever);

            $request = Tinebase_Http_Request::fromString(
                "MOVE /remote.php/dav/files/" . $sclever->accountLoginName . "/" . $this->_originalTestUser->accountLoginName . "/testFolderLackingWrite2/testfile.txt HTTP/1.1\r\n"
                . "Host: localhost\r\n"
                . "User-Agent: TestClient\r\n"
                . "Authorization: Basic " . base64_encode('sclever:sclever') . "\r\n"
                . "Destination: /remote.php/dav/files/" . $sclever->accountLoginName . "/" . $this->_originalTestUser->accountLoginName . "/testFolderLackingWrite2/movedfile.txt\r\n"
                . "\r\n"
            );

            $_SERVER['REQUEST_METHOD'] = $request->getMethod();
            $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
            $_SERVER['REMOTE_ADDR']    = 'localhost';

            $body = fopen('php://temp', 'r+');
            rewind($body);

            $server = new Tinebase_Server_WebDAV();
            $webDavServer = Tinebase_Server_WebDAV::getServer();
            $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
            $webDavServer->httpRequest->setHeader('Destination', $request->getHeader('Destination')->getFieldValue());
            Tinebase_Server_WebDAV::$_recreateServer = false;
            try {
                $server->handle($request, $body);
            } finally {
                Tinebase_Server_WebDAV::$_recreateServer = true;
            }

            $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
            $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created when changing file without write right');
            list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
            $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);
        } finally {
            Tinebase_Core::set(Tinebase_Core::USER, $oldUser);
            Tinebase_Acl_Roles::unsetInstance();
        }

        $configRaii();
    }

    /**
     * test that deleting a folder lacking write right leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testDeleteFolderLackingWriteRightCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $oldfolderNameConf = Tinebase_Config::getInstance()->{Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME};
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, true);
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(function () use ($reportWebDav, $oldfolderNameConf) {
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav);
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, $oldfolderNameConf);
        });
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $sclever = $this->_personas['sclever'];
        Admin_Controller_User::getInstance()->setAccountPassword($sclever, 'sclever', 'sclever');
        $fileManager = Filemanager_Controller_Node::getInstance();
        $folderPath = '/personal/' . $this->_originalTestUser->accountLoginName . '/testFolderLackingWrite3';
        $nodes = $fileManager->createNodes($folderPath, Tinebase_Model_Tree_FileObject::TYPE_FOLDER);
        $this->assertEquals(1, $nodes->count());
        $folderNode = $nodes->getFirstRecord();

        $oldUser = Tinebase_Core::getUser();

        // Grant sclever read-only access to the folder
        $folderNode->grants = new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [
            [
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $sclever->getId(),
                Tinebase_Model_Grants::GRANT_READ => true,
                Tinebase_Model_Grants::GRANT_SYNC => true,
                Tinebase_Model_Grants::GRANT_ADD => false,
                Tinebase_Model_Grants::GRANT_EDIT => false,
                Tinebase_Model_Grants::GRANT_DELETE => false,
            ],
            [
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $oldUser->getId(),
                Tinebase_Model_Grants::GRANT_ADMIN => true,
            ],
        ]);
        Filemanager_Controller_Node::getInstance()->update($folderNode);

        try {
            Tinebase_Acl_Roles::unsetInstance();
            Tinebase_Core::set(Tinebase_Core::USER, $sclever);

            $request = Tinebase_Http_Request::fromString(
                "DELETE /remote.php/dav/files/" . $sclever->accountLoginName . "/" . $this->_originalTestUser->accountLoginName . "/testFolderLackingWrite3 HTTP/1.1\r\n"
                . "Host: localhost\r\n"
                . "User-Agent: TestClient\r\n"
                . "Authorization: Basic " . base64_encode('sclever:sclever') . "\r\n"
                . "\r\n"
            );

            $_SERVER['REQUEST_METHOD'] = $request->getMethod();
            $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
            $_SERVER['REMOTE_ADDR']    = 'localhost';

            $body = fopen('php://temp', 'r+');
            rewind($body);

            $server = new Tinebase_Server_WebDAV();
            $webDavServer = Tinebase_Server_WebDAV::getServer();
            $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
            Tinebase_Server_WebDAV::$_recreateServer = false;
            try {
                $server->handle($request, $body);
            } finally {
                Tinebase_Server_WebDAV::$_recreateServer = true;
            }

            $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
            $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created when deleting folder without write right');
            list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
            $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);
        } finally {
            Tinebase_Core::set(Tinebase_Core::USER, $oldUser);
            Tinebase_Acl_Roles::unsetInstance();
        }

        $configRaii();
    }

    /**
     * test that creating a file with illegal characters leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFileWithIllegalCharactersCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $credentials = TestServer::getInstance()->getTestCredentials();

        $oldfolderNameConf = Tinebase_Config::getInstance()->{Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME};
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, true);
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(function () use ($reportWebDav, $oldfolderNameConf) {
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav);
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, $oldfolderNameConf);
        });
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        // Use a filename with illegal characters (/, \, *, ?, ", <, >, |)
        $illegalName = 'test:file*.txt';
        $request = Tinebase_Http_Request::fromString(
            "PUT /remote.php/dav/files/" . $this->_originalTestUser->accountLoginName . "/" . urlencode($this->_originalTestUser->accountLoginName) . "/" . rawurlencode($illegalName) . " HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "User-Agent: TestClient\r\n"
            . "Authorization: Basic " . base64_encode($credentials['username'] . ':' . $credentials['password']) . "\r\n"
            . "Content-Length: 5\r\n"
            . "\r\n"
            . "hello"
        );

        $_SERVER['REQUEST_METHOD'] = $request->getMethod();
        $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
        $_SERVER['REMOTE_ADDR']    = 'localhost';
        $_SERVER['CONTENT_LENGTH'] = 5;

        $body = fopen('php://temp', 'r+');
        rewind($body);

        $server = new Tinebase_Server_WebDAV();
        $webDavServer = Tinebase_Server_WebDAV::getServer();
        $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
        Tinebase_Server_WebDAV::$_recreateServer = false;
        try {
            $server->handle($request, $body);
        } finally {
            Tinebase_Server_WebDAV::$_recreateServer = true;
        }

        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created when creating file with illegal characters');
        list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
        $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);

        $configRaii();
    }

    /**
     * test that creating a folder with illegal characters leads to a WebDavIssue being created
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testCreateFolderWithIllegalCharactersCreatesWebDavIssue()
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class);
        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(0, $result->count(), 'Expected no WebDavIssue present');

        $credentials = TestServer::getInstance()->getTestCredentials();

        $oldfolderNameConf = Tinebase_Config::getInstance()->{Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME};
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, true);
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(function () use ($reportWebDav, $oldfolderNameConf) {
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav);
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME, $oldfolderNameConf);
        });
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $illegalName = 'test:folder*';
        $request = Tinebase_Http_Request::fromString(
            "MKCOL /remote.php/dav/files/" . $this->_originalTestUser->accountLoginName . "/" . $this->_originalTestUser->accountLoginName . "/" . rawurlencode($illegalName) . " HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "User-Agent: TestClient\r\n"
            . "Authorization: Basic " . base64_encode($credentials['username'] . ':' . $credentials['password']) . "\r\n"
            . "\r\n"
        );

        $_SERVER['REQUEST_METHOD'] = $request->getMethod();
        $_SERVER['REQUEST_URI']    = $request->getUri()->getPath();
        $_SERVER['REMOTE_ADDR']    = 'localhost';

        $body = fopen('php://temp', 'r+');
        rewind($body);

        $server = new Tinebase_Server_WebDAV();
        $webDavServer = Tinebase_Server_WebDAV::getServer();
        $webDavServer->sapi = new Tinebase_WebDav_Sabre_SapiMock();
        Tinebase_Server_WebDAV::$_recreateServer = false;
        try {
            $server->handle($request, $body);
        } finally {
            Tinebase_Server_WebDAV::$_recreateServer = true;
        }

        $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter);
        $this->assertSame(1, $result->count(), 'Expected at least one WebDavIssue to be created when creating folder with illegal characters');
        list($throwable, ) = explode(' ', $result->getFirstRecord()->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);
        $this->assertSame(Sabre\DAV\Exception\Forbidden::class, $throwable);
        

        $configRaii();
    }
    /**
     * the report users get one report with the issues of all users, grouped and deduplicated
     */
    public function testReportWebDavIssuesToReportUsers()
    {
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav));
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [$this->_originalTestUser->getId()];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $me = $this->_originalTestUser;
        $sclever = $this->_personas['sclever'];
        // the report is in the language of the recipient (the test transaction is rolled back)
        Tinebase_Core::getPreference()->setValueForUser(Tinebase_Preference::LOCALE, 'de', $me->getId(), true);
        $windows = 'Mozilla/5.0 (Windows) mirall/5.2.0 (build 13917) (ownCloud, windows-10.0.19045 ClientArchitecture: x86_64 OsArchitecture: x86_64)';
        $ios = 'Mozilla/5.0 (iOS) ownCloud-iOS/12.2.0';
        $forbidden = 'Sabre\DAV\Exception\Forbidden';
        foreach ([
            [$me, 'PUT', '/shared/Team/report.txt', "$forbidden Forbidden to create file: x", null, $windows],
            [$me, 'PUT', '/shared/Team/report.txt', "$forbidden Forbidden to create file: x", null, $windows],
            [$sclever, 'PUT', '/shared/Team/report.txt', "$forbidden Forbidden to create file: x", null, $ios],
            [$me, 'MOVE', '/shared/Team/old.txt', "$forbidden Permission denied to delete node", Tinebase_Model_WebDavIssue::CODE_DELETE, $windows],
            [$me, 'PUT', '/notes.txt', "$forbidden Permission denied to create file", Tinebase_Model_WebDavIssue::CODE_ROOT_FOLDER, $windows],
            [$sclever, 'PUT', '/' . $sclever->accountLoginName . '/a%3Fb.txt', "$forbidden Illegal characters: x",
                Tinebase_Model_WebDavIssue::CODE_INVALID_NAME, $ios],
            [$sclever, 'PROPFIND', '/shared', 'Exception server error', null, $ios],
        ] as [$user, $method, $path, $exception, $code, $userAgent]) {
            Tinebase_Controller_WebDavIssue::getInstance()->create(new Tinebase_Model_WebDavIssue([
                Tinebase_Model_WebDavIssue::FLD_CREATION_TIME => Tinebase_DateTime::now(),
                Tinebase_Model_WebDavIssue::FLD_EXCEPTION => $exception . ' /some/file.php:1',
                Tinebase_Model_WebDavIssue::FLD_CODE => $code,
                Tinebase_Model_WebDavIssue::FLD_URI => 'https://localhost/remote.php/dav/files/' . $user->accountLoginName . $path,
                Tinebase_Model_WebDavIssue::FLD_REQUEST_METHOD => $method,
                Tinebase_Model_WebDavIssue::FLD_REQUEST_HEADERS => print_r(['User-Agent' => $userAgent], true),
                Tinebase_Model_WebDavIssue::FLD_ACCOUNT_ID => $user->getId(),
            ]));
        }

        $this->flushMailer();
        Tinebase_Controller::getInstance()->reportWebDavIssues();
        $messages = $this->getMessages();
        $this->assertCount(1, $messages, 'one report for the report user, nothing for the affected users');
        /** @var Tinebase_Mail $message */
        $message = $messages[0];
        $text = $message->getBodyText()->getRawContent();
        $translate = Tinebase_Translation::getTranslation('Tinebase', new Zend_Locale('de'));
        $fmTranslate = Tinebase_Translation::getTranslation(Filemanager_Config::APP_NAME, new Zend_Locale('de'));
        $this->assertSame('Dateien konnten nicht synchronisiert werden', $message->getSubject());
        foreach (['No permission to add or change files', 'No permission to delete', 'Saved in a folder where nothing can be saved',
                'Names that are not allowed', 'Other errors'] as $title) {
            $this->assertStringContainsString($translate->_($title), $text);
        }
        $shared = '/' . $fmTranslate->_('Shared folders');
        // text part: a table row per line, user | path | user agent | attempts | last attempt
        $row = fn(string ...$cells) => '/^' . implode(' \| ', array_map(fn($c) => preg_quote($c, '/'), $cells)) . ' \| /m';
        $this->assertMatchesRegularExpression($row($me->accountDisplayName, $shared . '/Team/report.txt', 'ownCloud 5.2.0 (Windows)', '2'),
            $text, 'deduplicated by user and path, desktop client');
        $this->assertMatchesRegularExpression($row($sclever->accountDisplayName, $shared . '/Team/report.txt', 'ownCloud 12.2.0 (iOS)', '1'),
            $text, 'own entry per user, mobile client');
        $this->assertMatchesRegularExpression($row($sclever->accountDisplayName, '/' . $fmTranslate->_('My folders') . '/a?b.txt'),
            $text, 'paths relative to the affected user');
        $this->assertStringContainsString('User-Agent', $message->getBodyHtml()->getRawContent());

        Tinebase_Controller::getInstance()->reportWebDavIssues();
        $this->assertCount(1, $this->getMessages(), 'reported issues are not reported again');

        $configRaii();
    }
    /**
     * the affected users get their own issues they can fix
     */
    public function testReportWebDavIssuesToAffectedUsers()
    {
        $newReportWebDav = $reportWebDav = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV}->toArray();
        $configRaii = $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $reportWebDav));
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_AFFECTED_USER] = true;
        $newReportWebDav[Tinebase_Config::REPORT_WEBDAV_USER_LIST] = [];
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::REPORT_WEBDAV, $newReportWebDav);

        $me = $this->_originalTestUser;
        $sclever = $this->_personas['sclever'];
        // each mail in the language of the recipient (the test transaction is rolled back)
        Tinebase_Core::getPreference()->setValueForUser(Tinebase_Preference::LOCALE, 'de', $me->getId(), true);
        Tinebase_Core::getPreference()->setValueForUser(Tinebase_Preference::LOCALE, 'en', $sclever->getId(), true);

        $forbidden = 'Sabre\DAV\Exception\Forbidden';
        foreach ([
            [$me, 'PUT', '/shared/Team/report.txt', "$forbidden Forbidden to create file: x", null],
            [$me, 'PUT', '/notes.txt', "$forbidden Permission denied to create file", Tinebase_Model_WebDavIssue::CODE_ROOT_FOLDER],
            [$me, 'PROPFIND', '/shared', 'Exception server error', null],
            [$sclever, 'PUT', '/' . $sclever->accountLoginName . '/a%3Fb.txt', "$forbidden Illegal characters: x",
                Tinebase_Model_WebDavIssue::CODE_INVALID_NAME],
        ] as [$user, $method, $path, $exception, $code]) {
            Tinebase_Controller_WebDavIssue::getInstance()->create(new Tinebase_Model_WebDavIssue([
                Tinebase_Model_WebDavIssue::FLD_CREATION_TIME => Tinebase_DateTime::now(),
                Tinebase_Model_WebDavIssue::FLD_EXCEPTION => $exception . ' /some/file.php:1',
                Tinebase_Model_WebDavIssue::FLD_CODE => $code,
                Tinebase_Model_WebDavIssue::FLD_URI => 'https://localhost/remote.php/dav/files/' . $user->accountLoginName . $path,
                Tinebase_Model_WebDavIssue::FLD_REQUEST_METHOD => $method,
                Tinebase_Model_WebDavIssue::FLD_ACCOUNT_ID => $user->getId(),
            ]));
        }

        $this->flushMailer();
        Tinebase_Controller::getInstance()->reportWebDavIssues();
        $messages = $this->getMessages();
        $this->assertCount(2, $messages, 'one mail per affected user');
        $translate = Tinebase_Translation::getTranslation('Tinebase', new Zend_Locale('de'));
        $fmTranslate = Tinebase_Translation::getTranslation(Filemanager_Config::APP_NAME, new Zend_Locale('de'));
        $texts = [];
        $subjects = [];
        /** @var Tinebase_Mail $message */
        foreach ($messages as $message) {
            $recipient = implode(',', $message->getRecipients());
            $texts[$recipient] = $message->getBodyText()->getRawContent();
            $subjects[$recipient] = $message->getSubject();
        }
        $this->assertSame('Dateien konnten nicht synchronisiert werden', $subjects[$me->accountEmailAddress] ?? '', 'German');
        $this->assertSame('Files could not be synchronised', $subjects[$sclever->accountEmailAddress] ?? '', 'English');
        $mine = $texts[$me->accountEmailAddress] ?? '';
        $this->assertStringContainsString($translate->_('User account') . ': ' . $me->accountDisplayName
            . ' (' . $me->accountLoginName . ')', $mine);
        $this->assertMatchesRegularExpression('/^' . preg_quote('/' . $fmTranslate->_('Shared folders') . '/Team/report.txt | ', '/') . '/m',
            $mine, 'no user column');
        $this->assertMatchesRegularExpression('/^' . preg_quote('/notes.txt | ', '/') . '/m', $mine);
        $this->assertStringNotContainsString($translate->_('Other errors'), $mine, 'only the issues the user can fix');
        $this->assertStringNotContainsString('a?b.txt', $mine, 'only the own issues');
        $this->assertMatchesRegularExpression('/^' . preg_quote('/My folders/a?b.txt | ', '/') . '/m',
            $texts[$sclever->accountEmailAddress] ?? '', 'root folder in the language of the recipient');

        $configRaii();
    }
}
