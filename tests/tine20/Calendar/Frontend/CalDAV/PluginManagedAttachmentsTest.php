<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Calendar
 * @subpackage  CalDAV
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2013-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test helper
 */

/**
 * Test class for Calendar_Frontend_CalDAV_PluginManagedAttachments
 */
class Calendar_Frontend_CalDAV_PluginManagedAttachmentsTest extends TestCase
{
    /**
     * 
     * @var \Sabre\DAV\Server
     */
    protected $server;

    protected $calDAVTests;

    protected $response;
    protected $originalHostname;
    protected $plugin;
    protected ?Tinebase_RAII $_hostnameRaii = null;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    public function setUp(): void
{
        $this->calDAVTests = new Calendar_Frontend_WebDAV_EventTest('setUp');
        $this->calDAVTests->setup();
        
        parent::setUp();

        $this->originalHostname = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : null;
        $_SERVER['HTTP_HOST'] = 'tine.example.com';
        
        $this->server = new \Sabre\DAV\Server(new Tinebase_WebDav_ObjectTree(new Tinebase_WebDav_Root()), new Tinebase_WebDav_Sabre_SapiMock());
        
        $this->plugin = new Calendar_Frontend_CalDAV_PluginManagedAttachments();
        
        $this->server->addPlugin($this->plugin);

        $this->server->httpResponse = $this->response = new Tinebase_WebDav_Sabre_ResponseMock();
    }

    public function tearDown(): void
{
        if ($this->originalHostname) {
            $_SERVER['HTTP_HOST'] = $this->originalHostname;
        }
        // restores the hostname
        $this->_hostnameRaii = null;
        $this->calDAVTests->tearDown();
    }
    
    /**
     * test getPluginName method
     */
    public function testGetPluginName()
    {
        $pluginName = $this->plugin->getPluginName();
        
        $this->assertEquals('calendarManagedAttachments', $pluginName);
    }
    
    public function testGetProperties()
    {
        $body = '<?xml version="1.0" encoding="UTF-8"?>
             <A:propfind xmlns:A="DAV:">
               <A:prop>
                 <B:dropbox-home-URL xmlns:B="http://calendarserver.org/ns/"/>
               </A:prop>
             </A:propfind>';
    
        $request = new Sabre\HTTP\Request('PROPFIND', '/' . Tinebase_WebDav_PrincipalBackend::PREFIX_USERS . '/' . Tinebase_Core::getUser()->contact_id);
        $request->setBody($body);
    
        $this->server->httpRequest = $request;
        $this->server->exec();
        
        $responseDoc = new DOMDocument();
        $responseDoc->loadXML($this->response->body);
        //$responseDoc->formatOutput = true; echo $responseDoc->saveXML();
        $xpath = new DomXPath($responseDoc);
        $xpath->registerNamespace('cal', 'urn:ietf:params:xml:ns:caldav');
        $xpath->registerNamespace('cs',  'http://calendarserver.org/ns/');
        
        $nodes = $xpath->query('//d:multistatus/d:response/d:propstat/d:prop/cs:dropbox-home-URL/d:href');
        $dropboxUrl = $nodes->item(0)->nodeValue;
        $this->assertTrue(!! strstr($dropboxUrl, 'dropbox'), $dropboxUrl);
    }
    
    /**
     * test testAddAttachment 
     */
    public function testAddAttachment($disposition = 'attachment;filename="agenda.txt"', $filename = 'agenda.txt')
    {
        $event = $this->calDAVTests->testCreateRepeatingEventAndPutExdate();
        
        $request = new Sabre\HTTP\Request('POST', '/calendars/' .
            Tinebase_Core::getUser()->contact_id . '/'.
            $event->getRecord()->container_id . '/' .
            $event->getRecord()->uid . '.ics?action=attachment-add', [
                'CONTENT-TYPE' => 'text/plain',
                'CONTENT-DISPOSITION' => $disposition,
                'DEPTH'     => '0',
            ]);
        
        $agenda = 'HELLO WORLD';
        $request->setBody($agenda);

        $vcalendar = $this->_execAndGetVCalendarFromRequest($request);
        
        $baseAttachments = Tinebase_FileSystem_RecordAttachments::getInstance()
            ->getRecordAttachments($event->getRecord());
        $exdateAttachments = Tinebase_FileSystem_RecordAttachments::getInstance()
            ->getRecordAttachments($event->getRecord()->exdate[0]);
        
        $this->assertSame(201, $this->response->status);
        $this->assertStringContainsString('ATTACH;MANAGED-ID='. sha1($agenda), $vcalendar, $vcalendar);
        $this->assertEquals(1, $baseAttachments->count());
        $this->assertEquals($filename, $baseAttachments[0]->name);
        $this->assertEquals(1, $exdateAttachments->count());
        $this->assertEquals($filename, $exdateAttachments[0]->name);
    }

    /**
     * gitlabci: iconv(): Detected an illegal character in input string
     */
    #[\PHPUnit\Framework\Attributes\Group('nogitlabci')]
    public function testAddAttachmentWithUmlauts()
    {
        //$filename = 'Reservierungsbestätigung : OTTER.txt';
        $disposition = "filename=\"Reservierungsbesta?tigung _ OTTER.txt\";filename*=utf-8''Reservierungsbesta%CC%88tigung%20_%20OTTER.txt";
        $this->testAddAttachment($disposition, 'Reservierungsbestätigung _ OTTER.txt');
    }
    
    /**
     * test testOverwriteAttachment
     * 
     * NOTE: current iCal can not update, but re-adds/overwrides if
     *       you drag and drop an attachment twice
     */
    public function testOverwriteAttachment()
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; U; Linux i686; en-US; rv:1.9.2.21) Gecko/20110831 Lightning/1.0b2 Thunderbird/3.1.13';

        $event = $this->calDAVTests->createEventWithAttachment();
        
        $request = new Sabre\HTTP\Request('POST', '/calendars/' .
            Tinebase_Core::getUser()->contact_id . '/'.
            $event->getRecord()->container_id . '/' .
            $event->getRecord()->uid . '.ics?action=attachment-add', [
                'CONTENT-TYPE' => 'text/plain',
                'CONTENT-DISPOSITION' => 'attachment;filename="agenda.html"',
                'DEPTH'     => '0',
        ]);
        
        $agenda = 'GODDBYE WORLD';
        $request->setBody($agenda);

        $vcalendar = $this->_execAndGetVCalendarFromRequest($request);
        
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()
        ->getRecordAttachments($event->getRecord());
        
        $this->assertSame(201, $this->response->status);
        $this->assertStringContainsString('ATTACH;MANAGED-ID='. sha1($agenda), $vcalendar, $vcalendar);
        $this->assertEquals(1, $attachments->count());
        $this->assertEquals('agenda.html', $attachments[0]->name);
    }
    
    public function testUpdateAttachment()
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; U; Linux i686; en-US; rv:1.9.2.21) Gecko/20110831 Lightning/1.0b2 Thunderbird/3.1.13';

        $event = $this->calDAVTests->createEventWithAttachment();
        $attachmentNode = $event->getRecord()->attachments->getFirstRecord();

        $request = new Sabre\HTTP\Request('POST', '/calendars/' .
            Tinebase_Core::getUser()->contact_id . '/'.
            $event->getRecord()->container_id . '/' .
            $event->getRecord()->uid . '.ics?action=attachment-update&managed-id='.$attachmentNode->hash, [
            'CONTENT-TYPE' => 'text/plain',
            'CONTENT-DISPOSITION' => 'attachment;filename=agenda.txt',
            'DEPTH'     => '0',
        ]);

        $agenda = 'GODDBYE WORLD';
        $request->setBody($agenda);

        $vcalendar = $this->_execAndGetVCalendarFromRequest($request);
        $this->assertStringContainsString('ATTACH;MANAGED-ID='. sha1($agenda), $vcalendar, $vcalendar);
         $this->assertStringNotContainsString($attachmentNode->hash, $vcalendar, 'old managed-id');
        //@TODO assert URI
        //@TODO /fetch attachment & assert contents
    }
    
    public function testRemoveAttachment()
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; U; Linux i686; en-US; rv:1.9.2.21) Gecko/20110831 Lightning/1.0b2 Thunderbird/3.1.13';

        $event = $this->calDAVTests->createEventWithAttachment();
        $attachmentNode = $event->getRecord()->attachments->getFirstRecord();
        
        $request = new Sabre\HTTP\Request('POST', '/calendars/' .
            Tinebase_Core::getUser()->contact_id . '/'.
            $event->getRecord()->container_id . '/' .
            $event->getRecord()->uid . '.ics?action=attachment-remove&managed-id='.$attachmentNode->hash, [
                'CONTENT-TYPE' => 'text/plain',
                'CONTENT-DISPOSITION' => 'attachment;filename=agenda.txt',
                'DEPTH'     => '0',
        ]);
        
        $vcalendar = $this->_execAndGetVCalendarFromRequest($request);
        $this->assertStringNotContainsString('ATTACH;MANAGED-ID=', $vcalendar, $vcalendar);
        
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($event->getRecord());
        $this->assertEquals(0, $attachments->count());
    }

    /**
     * exec request and get vcalendar
     *
     * @param Sabre\HTTP\Request $request
     * @return string
     */
    protected function _execAndGetVCalendarFromRequest($request)
    {
        $this->server->httpRequest = $request;
        $this->server->exec();

        $this->assertTrue(is_resource($this->response->body), 'expecting a resource, got: ' . $this->response->body);
        $vcalendar = stream_get_contents($this->response->body);

//         echo $vcalendar;

        return $vcalendar;
    }
    
    public function testCreateRecurringExceptionWithManagedBaseAttachment()
    {
        $_SERVER['HTTP_USER_AGENT'] = 'CalendarStore/5.0 (1127); iCal/5.0 (1535); Mac OS X/10.7.1 (11B26)';
        
        $event = $this->calDAVTests->createEventWithAttachment();
        
        // assemble vcalendar with exception
        $eventWithExdate = clone $event;
        $exception = clone $eventWithExdate->getRecord();
        $eventWithExdate->getRecord()->exdate->addRecord($exception);
        $exception->exdate = NULL;
        $exception->rrule = NULL;
        $exception->dtstart->addDay(5)->addHour(1);
        $exception->dtend->addDay(5)->addHour(1);
        $exception->setRecurId($event->getRecord()->getId());

        $event->put($eventWithExdate->get());
        
        $createdException = $event->getRecord()->exdate
            ->filter('recurid', '9d28b78f-aa6d-44fc-92f6-5ab98d35d692-2011-10-09 09:00:00')
            ->getFirstRecord();
        
        $this->assertEquals(1, $createdException->attachments->count());
        
        $attachment = $createdException->attachments->getFirstRecord();
        $this->assertEquals('agenda.html', $attachment->name);
    }

    public static function hostnameProvider(): array
    {
        return [
            'configured hostname' => [null],
            // e.g. cli without tine20URL config and without HTTP_HOST
            'no hostname' => ['http://'],
        ];
    }

    protected function _setHostname(?string $hostname): void
    {
        if (null !== $hostname) {
            $oldHostname = Tinebase_Core::set('HOSTNAME', $hostname, true);
            $this->_hostnameRaii = new Tinebase_RAII(fn() => Tinebase_Core::set('HOSTNAME', $oldHostname));
        }
    }

    /**
     * iCal copies an event with its managed attachments: the copy references the attachments by their urls on this
     * server. They are read with the grants of the current user, urls of other servers are never fetched
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('hostnameProvider')]
    public function testCopyEventWithManagedAttachments(?string $hostname)
    {
        $this->_setHostname($hostname);
        $_SERVER['HTTP_USER_AGENT'] = 'CalendarStore/5.0 (1127); iCal/5.0 (1535); Mac OS X/10.7.1 (11B26)';
        $event = $this->calDAVTests->createEventWithAttachment();
        $vcalendar = stream_get_contents($event->get());
        $this->assertStringContainsString('ATTACH;MANAGED-ID=', $vcalendar);

        $copyUid = Tinebase_Record_Abstract::generateUID();
        $copy = preg_replace('/^UID:.*$/m', 'UID:' . $copyUid, $vcalendar);
        $foreignAttachments = "ATTACH;MANAGED-ID=4d5e6f;FILENAME=evil.txt:https://evil.example.org/steal\r\n"
            . "ATTACH;VALUE=URI:https://evil.example.org/image.png\r\n";
        $copy = preg_replace('/END:VEVENT/', $foreignAttachments . 'END:VEVENT', $copy, 1);

        $copiedEvent = Calendar_Frontend_WebDAV_Event::create($event->getContainer(), $copyUid . '.ics', $copy);

        $this->assertNotSame($event->getRecord()->getId(), $copiedEvent->getRecord()->getId());
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()
            ->getRecordAttachments($copiedEvent->getRecord());
        $this->assertSame(['agenda.html'], array_values($attachments->name));
        $contents = Tinebase_FileSystem::getInstance()->getNodeContents($attachments->getFirstRecord());
        $this->assertSame('HELLO WORLD', $contents);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('hostnameProvider')]
    public function testFetchAttachmentOfThisServer(?string $hostname)
    {
        $this->_setHostname($hostname);
        $event = $this->calDAVTests->createEventWithAttachment();
        $eventId = $event->getRecord()->getId();
        $baseUrl = Tinebase_Core::getHostname() . '/webdav/Calendar/records/Calendar_Model_Event/';
        $url = $baseUrl . $eventId . '/agenda.html';

        $stream = Calendar_Frontend_WebDAV_Event::fetchAttachmentOfThisServer($url);
        $this->assertSame('HELLO WORLD', stream_get_contents($stream));

        $otherUrls = [
            'https://evil.example.org/webdav/Calendar/records/Calendar_Model_Event/' . $eventId . '/agenda.html',
            $baseUrl . $eventId . '/notexisting.html',
            $baseUrl . 'notexisting/agenda.html',
            $baseUrl . $eventId . '/..',
            $baseUrl . $eventId . '/..%2F..%2Fagenda.html',
            $baseUrl . $eventId . '/agenda.html?x=1',
            Tinebase_Core::getHostname() . '/webdav/Filemanager/folders/shared/agenda.html',
        ];
        foreach ($otherUrls as $otherUrl) {
            $this->assertNull(Calendar_Frontend_WebDAV_Event::fetchAttachmentOfThisServer($otherUrl), $otherUrl);
        }

        // attachments of events the current user may not read are not fetched
        $this->_setUser($this->_personas['sclever']);
        $this->assertNull(Calendar_Frontend_WebDAV_Event::fetchAttachmentOfThisServer($url));
    }

    public function testDropBoxMKCol()
    {
        $event = $this->calDAVTests->testCreateEventWithInternalOrganizer();
        
        $body = '';
        $request = new Sabre\HTTP\Request('MKCOL', '/calendars/' . Tinebase_Core::getUser()->contact_id . '/dropbox/' .
                    $event->getRecord()->getId() . '.dropbox'
        );
        $request->setBody($body);
        
        $this->server->httpRequest = $request;
        $this->server->exec();
        
        // attachment folder is managed by tine20 itself
        $this->assertSame(405, $this->response->status);
    }
    
    public function testDropBoxPut()
    {
        $event = $this->calDAVTests->testCreateEventWithInternalOrganizer();
    
        $request = new Sabre\HTTP\Request('PUT', '/calendars/' . Tinebase_Core::getUser()->contact_id . '/dropbox/' .
                $event->getRecord()->getId() . '.dropbox/agenda.txt'
        );
        
        $agenda = 'HELLO WORLD';
        $request->setBody($agenda);
    
        $this->server->httpRequest = $request;
        $this->server->exec();
        
//         echo $this->response->body;
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()
        ->getRecordAttachments($event->getRecord());
        
        $this->assertEquals(1, $attachments->count());
        $this->assertEquals('agenda.txt', $attachments[0]->name);
    }
}
