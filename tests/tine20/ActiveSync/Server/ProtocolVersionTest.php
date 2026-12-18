<?php
/**
 * tine Groupware
 *
 * @package     ActiveSync
 * @subpackage  Server
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * server that keeps the headers instead of sending them
 *
 * @package     ActiveSync
 * @subpackage  Server
 */
class ActiveSync_Server_ProtocolVersionTestServer extends Syncroton_Server
{
    public $sentHeaders = [];

    public $sentStatus = [];

    protected function _sendHeaders(array $headers)
    {
        $this->sentHeaders = array_merge($this->sentHeaders, $headers);
    }

    protected function _sendStatus($status)
    {
        $this->sentStatus[] = $status;
    }
}

/**
 * tests of the protocol version negotiation per device (OPTIONS, refused versions, X-MS-RP) - Syncroton_Server with
 * the device table of tine
 *
 * @package     ActiveSync
 * @subpackage  Server
 */
class ActiveSync_Server_ProtocolVersionTest extends ActiveSync_TestCase
{
    protected $_server = [];

    /**
     * @var Syncroton_Model_IDevice
     */
    protected $_syncrotonDevice;

    protected $_userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->_server = $_SERVER;
        // the commands use the database / transactions of the registry
        Syncroton_Registry::setDatabase(Tinebase_Core::getDb());
        Syncroton_Registry::setTransactionManager(Tinebase_TransactionManager::getInstance());
        $this->_syncrotonDevice = $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE);
        $this->_userId = Tinebase_Core::getUser()->getId();
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->_server;

        if (Syncroton_Registry::isRegistered(Syncroton_Registry::MAX_PROTOCOL_VERSION)) {
            Syncroton_Registry::getInstance()->offsetUnset(Syncroton_Registry::MAX_PROTOCOL_VERSION);
        }
        ActiveSync_Config::getInstance()->delete(ActiveSync_Config::DEFAULT_MAX_PROTOCOL_VERSION);

        parent::tearDown();
    }

    /**
     * @param string $method
     * @param string $query
     * @param string|null $userId
     * @param string|null $protocolVersion
     * @return ActiveSync_Server_ProtocolVersionTestServer
     */
    protected function _handleRequest($method, $query, $userId = false, $protocolVersion = null)
    {
        if ($userId === false) {
            $userId = $this->_userId;
        }
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['HTTP_USER_AGENT'] = 'Apple-iPhone3C1/1101.465';
        if ($protocolVersion !== null) {
            $_SERVER['HTTP_MS_ASPROTOCOLVERSION'] = $protocolVersion;
        } else {
            unset($_SERVER['HTTP_MS_ASPROTOCOLVERSION']);
        }

        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <FolderSync xmlns="uri:FolderHierarchy"><SyncKey>0</SyncKey></FolderSync>'
        );

        $request = new Zend_Controller_Request_Http(
            Zend_Uri::factory('http://localhost/Microsoft-Server-ActiveSync?' . $query));

        $server = new ActiveSync_Server_ProtocolVersionTestServer($userId, $request, $doc);

        ob_start();
        $server->handle();
        ob_end_clean();

        return $server;
    }

    protected function _setMaxProtocolVersion($version)
    {
        // the server changes the device too (announced versions)
        $this->_syncrotonDevice = Syncroton_Registry::getDeviceBackend()->get($this->_syncrotonDevice->id);
        $this->_syncrotonDevice->maxProtocolVersion = $version;
        $this->_syncrotonDevice = Syncroton_Registry::getDeviceBackend()->update($this->_syncrotonDevice);
    }

    public function testOptionsWithoutDevice()
    {
        $this->_setMaxProtocolVersion('16.1');

        $server = $this->_handleRequest('OPTIONS', 'Cmd=Options');

        $this->assertSame(Syncroton_ProtocolVersion::LEGACY_VERSIONS, $server->sentHeaders['MS-ASProtocolVersions']);
        $this->assertSame('14.00.0536.000', $server->sentHeaders['MS-Server-ActiveSync']);
    }

    public function testOptionsOfDevice()
    {
        $this->_setMaxProtocolVersion('16.1');

        $server = $this->_handleRequest('OPTIONS', 'DeviceId=iphone-abcd&DeviceType=iPhone');

        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0,16.1', $server->sentHeaders['MS-ASProtocolVersions']);
        $this->assertSame('15.1', $server->sentHeaders['MS-Server-ActiveSync']);

        $device = Syncroton_Registry::getDeviceBackend()->get($this->_syncrotonDevice->id);
        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0,16.1', $device->announcedProtocolVersions,
            'the server remembers the versions the device got');
    }

    public function testOptionsOfDeviceWithoutUser()
    {
        $this->_setMaxProtocolVersion('16.1');

        $server = $this->_handleRequest('OPTIONS', 'DeviceId=iphone-abcd&DeviceType=iPhone', null);

        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0,16.1', $server->sentHeaders['MS-ASProtocolVersions'],
            'a request without a user finds the device by its DeviceId');
    }

    public function testOptionsOfUnknownDevice()
    {
        Syncroton_Registry::set(Syncroton_Registry::MAX_PROTOCOL_VERSION, '16.0');

        $server = $this->_handleRequest('OPTIONS', 'DeviceId=unknown-device&DeviceType=iPhone');

        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0', $server->sentHeaders['MS-ASProtocolVersions'],
            'unknown device: default of the registry');
    }

    public function testPostWithVersionAboveMaximumIsRefused()
    {
        $server = $this->_handleRequest('POST', 'DeviceId=iphone-abcd&DeviceType=iPhone&Cmd=FolderSync', false, '16.1');

        $this->assertSame(['HTTP/1.1 400 Bad Request'], $server->sentStatus);
        $this->assertSame(Syncroton_ProtocolVersion::LEGACY_VERSIONS, $server->sentHeaders['X-MS-RP']);
        $this->assertSame(Syncroton_ProtocolVersion::LEGACY_VERSIONS, $server->sentHeaders['MS-ASProtocolVersions']);

        $device = Syncroton_Registry::getDeviceBackend()->get($this->_syncrotonDevice->id);
        $this->assertSame('12.1', $device->acsversion, 'the refused version is not saved as the version of the device');
    }

    public function testPostWithAllowedVersion()
    {
        $this->_setMaxProtocolVersion('16.1');

        $server = $this->_handleRequest('POST', 'DeviceId=iphone-abcd&DeviceType=iPhone&Cmd=FolderSync', false, '16.1');
        $this->assertSame([], $server->sentStatus);

        $device = Syncroton_Registry::getDeviceBackend()->get($this->_syncrotonDevice->id);
        $this->assertSame('16.1', $device->acsversion);
    }

    public function testPostSendsXMsRpAfterTheVersionsChanged()
    {
        $server = $this->_handleRequest('POST', 'DeviceId=iphone-abcd&DeviceType=iPhone&Cmd=FolderSync', false, '14.1');
        $this->assertArrayNotHasKey('X-MS-RP', $server->sentHeaders,
            'nothing changed for the device - it knows the legacy versions');

        $this->_setMaxProtocolVersion('16.1');

        $server = $this->_handleRequest('POST', 'DeviceId=iphone-abcd&DeviceType=iPhone&Cmd=FolderSync', false, '14.1');
        $this->assertSame([], $server->sentStatus, '14.1 is still allowed');
        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0,16.1', $server->sentHeaders['X-MS-RP']);

        $server = $this->_handleRequest('POST', 'DeviceId=iphone-abcd&DeviceType=iPhone&Cmd=FolderSync', false, '14.1');
        $this->assertArrayNotHasKey('X-MS-RP', $server->sentHeaders, 'X-MS-RP is sent once');

        // back to 14.1: the device is told again
        $this->_setMaxProtocolVersion('14.1');
        $server = $this->_handleRequest('POST', 'DeviceId=iphone-abcd&DeviceType=iPhone&Cmd=FolderSync', false, '14.1');
        $this->assertSame(Syncroton_ProtocolVersion::LEGACY_VERSIONS, $server->sentHeaders['X-MS-RP']);
    }

    /**
     * the config defaultMaxProtocolVersion is the default of the devices without a version of their own
     */
    public function testConfigDefault()
    {
        ActiveSync_Config::getInstance()->set(ActiveSync_Config::DEFAULT_MAX_PROTOCOL_VERSION,
            ActiveSync_Config::PROTOCOL_VERSION_16_0);
        ActiveSync_Controller::initSyncrotonRegistry();

        $server = $this->_handleRequest('OPTIONS', 'DeviceId=iphone-abcd&DeviceType=iPhone');
        $this->assertSame('2.5,12.0,12.1,14.0,14.1,16.0', $server->sentHeaders['MS-ASProtocolVersions']);

        $this->_setMaxProtocolVersion(ActiveSync_Config::PROTOCOL_VERSION_14_1);
        $server = $this->_handleRequest('OPTIONS', 'DeviceId=iphone-abcd&DeviceType=iPhone');
        $this->assertSame(Syncroton_ProtocolVersion::LEGACY_VERSIONS, $server->sentHeaders['MS-ASProtocolVersions'],
            'a device can be held on 14.1');
    }
}
