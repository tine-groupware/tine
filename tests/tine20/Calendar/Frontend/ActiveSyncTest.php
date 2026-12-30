<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 * 
 * @package     Calendar
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2010-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test class for Calendar_Frontend_ActiveSync
 * 
 * @package     Calendar
 */
class Calendar_Frontend_ActiveSyncTest extends ActiveSync_Controller_ControllerTest
{
    /**
     * name of the application
     * 
     * @var string
     */
    protected $_applicationName = 'Calendar';
    
    protected $_controllerName = 'Calendar_Frontend_ActiveSync';
    
    protected $_class = Syncroton_Data_Factory::CLASS_CALENDAR;
    
    /**
     * @var array test objects
     */
    protected $objects = array();
    
    protected $_testXMLInput;
    
    protected $_testXMLInput_palmPreV12 = '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
        <Collections>
            <Collection>
                <Class>Calendar</Class>
                <SyncKey>345</SyncKey>
                <CollectionId>calendar-root</CollectionId>
                <DeletesAsMoves/>
                <GetChanges/>
                <WindowSize>50</WindowSize>
                <Options>
                    <FilterType>4</FilterType><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type></AirSyncBase:BodyPreference>
                </Options>
                <Commands>
                    <Change>
                        <ServerId>3452c1dd3f21d1c12589e517f0c6a928137113a4</ServerId>
                        <ApplicationData>
                            <AirSyncBase:Body>
                                <AirSyncBase:Type>1</AirSyncBase:Type>
                                <AirSyncBase:Data>test beschreibung zeile 1&#13;
Zeile 2&#13;
Zeile 3</AirSyncBase:Data>
                            </AirSyncBase:Body>
                            <Calendar:Timezone>xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Calendar:Timezone>
                            <Calendar:UID>3452c1dd3f21d1c12589e517f0c6a928137113a4</Calendar:UID>
                            <Calendar:DtStamp>20101104T070652Z</Calendar:DtStamp>
                            <Calendar:Subject>GM straussberg2</Calendar:Subject>
                            <Calendar:MeetingStatus>1</Calendar:MeetingStatus>
                            <Calendar:OrganizerName>Nadine Blau</Calendar:OrganizerName>
                            <Calendar:OrganizerEmail>meine@mail.com</Calendar:OrganizerEmail>
                            <Calendar:Attendees><Calendar:Attendee><Calendar:Name>Nadine Blau</Calendar:Name><Calendar:Email>meine@mail.com</Calendar:Email></Calendar:Attendee></Calendar:Attendees>
                            <Calendar:BusyStatus>0</Calendar:BusyStatus>
                            <Calendar:AllDayEvent>1</Calendar:AllDayEvent>
                            <Calendar:StartTime>20101103T230000Z</Calendar:StartTime>
                            <Calendar:EndTime>20101106T230000Z</Calendar:EndTime>
                            <Calendar:Sensitivity>0</Calendar:Sensitivity>
                        </ApplicationData>
                    </Change>
                </Commands>
            </Collection>
        </Collections>
    </Sync>';
    
    protected $_testXMLInput_DailyRepeatingEvent = '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
        <Collections>
            <Collection>
                <Class>Calendar</Class>
                <SyncKey>8</SyncKey>
                <CollectionId>calendar-root</CollectionId>
                <DeletesAsMoves/><GetChanges/>
                <WindowSize>100</WindowSize>
                <Options><FilterType>4</FilterType><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><AirSyncBase:BodyPreference><AirSyncBase:Type>3</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize><AirSyncBase:AllOrNone>1</AirSyncBase:AllOrNone></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options>
                <Commands>
                    <Add>
                        <ClientId>1073741902</ClientId>
                        <ApplicationData><Calendar:Timezone>xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Calendar:Timezone>
                            <Calendar:AllDayEvent>0</Calendar:AllDayEvent>
                            <Calendar:BusyStatus>2</Calendar:BusyStatus>
                            <Calendar:DtStamp>20101224T082738Z</Calendar:DtStamp>
                            <Calendar:EndTime>20101220T100000Z</Calendar:EndTime>
                            <Calendar:MeetingStatus>0</Calendar:MeetingStatus>
                            <Calendar:Reminder>15</Calendar:Reminder>
                            <Calendar:Sensitivity>0</Calendar:Sensitivity>
                            <Calendar:Subject>Tdfffdd</Calendar:Subject>
                            <Calendar:StartTime>20101220T090000Z</Calendar:StartTime>
                            <Calendar:UID>040000008200E00074C5B7101A82E00800000000DCA959CF1C69F280D15448CF43450B301000000019B5FB15984956377D4EBEFE125A8EF6</Calendar:UID>
                            <Calendar:Recurrence>
                                <Calendar:Until>20101222T230000Z</Calendar:Until>
                                <Calendar:Interval>1</Calendar:Interval>
                                <Calendar:Type>0</Calendar:Type>
                            </Calendar:Recurrence>
                        </ApplicationData>
                    </Add>
                </Commands>
            </Collection>
        </Collections>
    </Sync>';

    protected $_testXMLInput_SamsungGalaxyStatus = '<?xml version="1.0" encoding="utf-8"?><!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
        <Collections>
            <Collection>
                <Class>Calendar</Class>
                <SyncKey>20</SyncKey>
                <CollectionId>calendar-root</CollectionId>
                <DeletesAsMoves/>
                <GetChanges/>
                <WindowSize>5</WindowSize>
                <Options><FilterType>4</FilterType><BodyPreference xmlns="uri:AirSyncBase"><Type>1</Type><TruncationSize>400000</TruncationSize></BodyPreference></Options>
                <Commands>
                    <Change>
                        <ServerId>b2b0593bc21c89e5d07edb7b5caa56ff7e243e92</ServerId>
                        <ApplicationData>
                            <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAEAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Timezone>
                            <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
                            <StartTime xmlns="uri:Calendar">20120229T120000Z</StartTime>
                            <EndTime xmlns="uri:Calendar">20120229T140000Z</EndTime>
                            <DtStamp xmlns="uri:Calendar">20120228T093153Z</DtStamp>
                            <Subject xmlns="uri:Calendar">testtermin</Subject>
                            <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
                            <OrganizerEmail xmlns="uri:Calendar">user2@example.com</OrganizerEmail>
                            <Reminder xmlns="uri:Calendar">30</Reminder>
                            <UID xmlns="uri:Calendar">2b4a047d3f71b4d47d2d3907f4a27d70f650cd30</UID>
                            <Attendees xmlns="uri:Calendar">
                                <Attendee><Name>user1@example.com</Name><Email>user1@example.com</Email><AttendeeType>1</AttendeeType></Attendee>
                                <Attendee><Name>user2@example.com</Name><Email>user2@example.com</Email><AttendeeType>1</AttendeeType></Attendee>
                                <Attendee><Name>user3@example.com</Name><Email>user3@example.com</Email><AttendeeType>1</AttendeeType></Attendee>
                            </Attendees>
                            <BusyStatus xmlns="uri:Calendar">0</BusyStatus>
                            <MeetingStatus xmlns="uri:Calendar">3</MeetingStatus>
                        </ApplicationData>
                    </Change>
                </Commands>
            </Collection>
        </Collections>
    </Sync>';
    
    protected $_testXMLInputOutlook13 = '<?xml version="1.0" encoding="utf-8"?>
    <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
      <Collections>
        <Collection>
          <SyncKey>5</SyncKey>
          <CollectionId>calendar-root</CollectionId>
          <DeletesAsMoves>0</DeletesAsMoves>
          <GetChanges>0</GetChanges>
          <WindowSize>512</WindowSize>
          <Options>
            <FilterType>0</FilterType>
            <BodyPreference xmlns="uri:AirSyncBase">
              <Type>2</Type>
              <AllOrNone>1</AllOrNone>
            </BodyPreference>
          </Options>
          <Commands>
            <Change>
              <ServerId>d8a9cecb073736aa78c95a249f383123cc03365b</ServerId>
              <ApplicationData>
                <Timezone xmlns="uri:Calendar">xP///1cALgAgAEUAdQByAG8AcABlACAAUwB0AGEAbgBkAGEAcgBkACAAVABpAG0AZQAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAMAAAAAAAAAAAAAAFcALgAgAEUAdQByAG8AcABlACAARABhAHkAbABpAGcAaAB0ACAAVABpAG0AZQAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Timezone>
                <DtStamp xmlns="uri:Calendar">20120914T125503Z</DtStamp>
                <StartTime xmlns="uri:Calendar">20120914T140000Z</StartTime>
                <Subject xmlns="uri:Calendar">TEST9</Subject>
                <UID xmlns="uri:Calendar">fd4b68a5871aa0082284e9bc5664a35da207b75b</UID>
                <OrganizerName xmlns="uri:Calendar">unittest@tine20.org</OrganizerName>
                <OrganizerEmail xmlns="uri:Calendar">unittest@tine20.org</OrganizerEmail>
                <Attendees xmlns="uri:Calendar">
                  <Attendee>
                    <Email>unittest@tine20.org</Email>
                    <Name>Admin Account, Tine 2.0</Name>
                    <AttendeeStatus>3</AttendeeStatus>
                    <AttendeeType>1</AttendeeType>
                  </Attendee>
                  <Attendee>
                    <Email>pwulf@tine20.org</Email>
                    <Name>Wulf, Paul</Name>
                    <AttendeeStatus>0</AttendeeStatus>
                    <AttendeeType>1</AttendeeType>
                  </Attendee>
                </Attendees>
                <EndTime xmlns="uri:Calendar">20120914T143000Z</EndTime>
                <Recurrence xmlns="uri:Calendar">
                  <Type>0</Type>
                  <Interval>1</Interval>
                  <Occurrences>3</Occurrences>
                </Recurrence>
                <Exceptions xmlns="uri:Calendar">
                  <Exception>
                    <ExceptionStartTime>20120916T140000Z</ExceptionStartTime>
                    <StartTime>20120916T140000Z</StartTime>
                    <DtStamp>20120914T125503Z</DtStamp>
                    <EndTime>20120916T143000Z</EndTime>
                    <Sensitivity>0</Sensitivity>
                    <BusyStatus>2</BusyStatus>
                    <Attendees>
                      <Attendee>
                        <Email>unittest@tine20.org</Email>
                        <Name>Admin Account, Tine 2.0</Name>
                        <AttendeeStatus>0</AttendeeStatus>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                      <Attendee>
                        <Email>unittest@tine20.org</Email>
                        <Name>Admin Account, Tine 2.0</Name>
                        <AttendeeStatus>3</AttendeeStatus>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                      <Attendee>
                        <Email>pwulf@tine20.org</Email>
                        <Name>Wulf, Paul</Name>
                        <AttendeeStatus>4</AttendeeStatus>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                    </Attendees>
                  </Exception>
                </Exceptions>
                <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
                <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
                <MeetingStatus xmlns="uri:Calendar">1</MeetingStatus>
                <ResponseRequested xmlns="uri:Calendar">1</ResponseRequested>
              </ApplicationData>
            </Change>
          </Commands>
        </Collection>
      </Collections>
    </Sync>';
    
    protected $_testXMLMeetingResponse = '<?xml version="1.0" encoding="utf-8"?>
    <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <MeetingResponse xmlns="uri:MeetingResponse" xmlns:Search="uri:Search">
        <Request>
            <UserResponse>2</UserResponse>
            <CollectionId>17</CollectionId>
            <RequestId>f0c79775b6b44be446f91187e24566aa1c5d06ab</RequestId>
            <InstanceId>20121125T130000Z</InstanceId>
        </Request>
    </MeetingResponse>';

    protected $_testConcurrentUpdate = '<?xml version="1.0" encoding="utf-8"?>
    <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
      <Collections>
        <Collection>
          <SyncKey>26</SyncKey>
          <CollectionId>calendar-root</CollectionId>
          <GetChanges/>
          <WindowSize>25</WindowSize>
          <Options>
            <FilterType>4</FilterType>
            <BodyPreference xmlns="uri:AirSyncBase">
              <Type>1</Type>
              <TruncationSize>32768</TruncationSize>
            </BodyPreference>
          </Options>
          <Commands>
            <Change>
              <ServerId>b2cb312482f641185b205591f40f78a47ea9f667</ServerId>
              <ApplicationData>
                <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAMAAAAAAAAAxP///w==</Timezone>
                <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
                <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
                <DtStamp xmlns="uri:Calendar">20131106T072501Z</DtStamp>
                <EndTime xmlns="uri:Calendar">20140113T140000Z</EndTime>
                <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
                <Subject xmlns="uri:Calendar">Mittagspause</Subject>
                <StartTime xmlns="uri:Calendar">20140113T120000Z</StartTime>
                <UID xmlns="uri:Calendar">1a5010a3d46316a2709cda40683911f95a856665</UID>
                <MeetingStatus xmlns="uri:Calendar">1</MeetingStatus>
                <Attendees xmlns="uri:Calendar">
                  <Attendee>
                    <Name>Unittest, Tine</Name>
                    <Email>unittest@tine20.org</Email>
                    <AttendeeType>1</AttendeeType>
                  </Attendee>
                </Attendees>
                <Recurrence xmlns="uri:Calendar">
                  <Type>1</Type>
                  <Interval>1</Interval>
                  <DayOfWeek>62</DayOfWeek>
                  <FirstDayOfWeek>1</FirstDayOfWeek>
                </Recurrence>
                <Exceptions xmlns="uri:Calendar">
                  <Exception>
                    <Body xmlns="uri:AirSyncBase">
                      <Type>1</Type>
                      <Data/>
                    </Body>
                    <Deleted>0</Deleted>
                    <ExceptionStartTime>20141203T120000Z</ExceptionStartTime>
                    <StartTime>20141203T140000Z</StartTime>
                    <EndTime>20141203T153000Z</EndTime>
                    <Subject>Mittagspause</Subject>
                    <BusyStatus>2</BusyStatus>
                    <AllDayEvent>0</AllDayEvent>
                    <Attendees>
                      <Attendee>
                        <Name>Unittest, Tine</Name>
                        <Email>unittest@tine20.org</Email>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                    </Attendees>
                  </Exception>
                  <Exception>
                    <Body xmlns="uri:AirSyncBase">
                      <Type>1</Type>
                      <Data/>
                    </Body>
                    <Deleted>0</Deleted>
                    <ExceptionStartTime>20140625T110000Z</ExceptionStartTime>
                    <StartTime>20140625T130000Z</StartTime>
                    <EndTime>20140625T150000Z</EndTime>
                    <Subject>Mittagspause</Subject>
                    <BusyStatus>2</BusyStatus>
                    <AllDayEvent>0</AllDayEvent>
                    <Attendees>
                      <Attendee>
                        <Name>Unittest, Tine</Name>
                        <Email>unittest@tine20.org</Email>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                    </Attendees>
                  </Exception>
                </Exceptions>
              </ApplicationData>
            </Change>
          </Commands>
        </Collection>
      </Collections>
    </Sync>';

    protected $_testConcurrentUpdateUpdate = '<?xml version="1.0" encoding="utf-8"?>
    <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
    <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
      <Collections>
        <Collection>
          <SyncKey>26</SyncKey>
          <CollectionId>calendar-root</CollectionId>
          <GetChanges/>
          <WindowSize>25</WindowSize>
          <Options>
            <FilterType>4</FilterType>
            <BodyPreference xmlns="uri:AirSyncBase">
              <Type>1</Type>
              <TruncationSize>32768</TruncationSize>
            </BodyPreference>
          </Options>
          <Commands>
            <Change>
              <ServerId>b2cb312482f641185b205591f40f78a47ea9f667</ServerId>
              <ApplicationData>
                <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAMAAAAAAAAAxP///w==</Timezone>
                <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
                <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
                <DtStamp xmlns="uri:Calendar">20131106T072501Z</DtStamp>
                <EndTime xmlns="uri:Calendar">20140113T140000Z</EndTime>
                <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
                <Subject xmlns="uri:Calendar">Mittagspause</Subject>
                <StartTime xmlns="uri:Calendar">20140113T120000Z</StartTime>
                <UID xmlns="uri:Calendar">1a5010a3d46316a2709cda40683911f95a856665</UID>
                <MeetingStatus xmlns="uri:Calendar">1</MeetingStatus>
                <Attendees xmlns="uri:Calendar">
                  <Attendee>
                    <Name>Unittest, Tine</Name>
                    <Email>unittest@tine20.org</Email>
                    <AttendeeType>1</AttendeeType>
                  </Attendee>
                </Attendees>
                <Recurrence xmlns="uri:Calendar">
                  <Type>1</Type>
                  <Interval>1</Interval>
                  <DayOfWeek>62</DayOfWeek>
                  <FirstDayOfWeek>1</FirstDayOfWeek>
                </Recurrence>
                <Exceptions xmlns="uri:Calendar">
                  <Exception>
                    <Body xmlns="uri:AirSyncBase">
                      <Type>1</Type>
                      <Data/>
                    </Body>
                    <Deleted>0</Deleted>
                    <ExceptionStartTime>20141203T120000Z</ExceptionStartTime>
                    <StartTime>20141203T140000Z</StartTime>
                    <EndTime>20141203T153000Z</EndTime>
                    <Subject>Mittagspause</Subject>
                    <BusyStatus>2</BusyStatus>
                    <AllDayEvent>0</AllDayEvent>
                    <Attendees>
                      <Attendee>
                        <Name>Unittest, Tine</Name>
                        <Email>unittest@tine20.org</Email>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                    </Attendees>
                  </Exception>
                  <Exception>
                    <Body xmlns="uri:AirSyncBase">
                      <Type>1</Type>
                      <Data/>
                    </Body>
                    <Deleted>0</Deleted>
                    <ExceptionStartTime>20140625T110000Z</ExceptionStartTime>
                    <StartTime>20140625T130000Z</StartTime>
                    <EndTime>20140625T150000Z</EndTime>
                    <Subject>Abendessen</Subject>
                    <BusyStatus>2</BusyStatus>
                    <AllDayEvent>0</AllDayEvent>
                    <Attendees>
                      <Attendee>
                        <Name>Unittest, Tine</Name>
                        <Email>unittest@tine20.org</Email>
                        <AttendeeType>1</AttendeeType>
                      </Attendee>
                    </Attendees>
                  </Exception>
                </Exceptions>
              </ApplicationData>
            </Change>
          </Commands>
        </Collection>
      </Collections>
    </Sync>';

    /**
     * (non-PHPdoc)
     * @see ActiveSync/ActiveSync_TestCase::setUp()
     */
    protected function setUp(): void
{
        parent::setUp();
        
        Calendar_Controller_Event::getInstance()->doContainerACLChecks(true);

        $this->_testXMLInput = $this->_loadFile('event_with_attendee.xml');
    }

    protected function _loadFile($filename)
    {
        $xml = file_get_contents(__DIR__ . '/files/' . $filename);

        // replace email to make current user organizer and attendee
        $email = $this->_getEmailAddress();

        $xml = str_replace(array(
            'lars@kneschke.de',
            'unittest@tine20.org',
        ), $email, $xml);

        return $xml;
    }

    /**
     * @param null|Syncroton_Model_Folder $syncrotonFolder
     * @param null|string $xmlInput
     * @param string $assertSubject
     * @return array
     */
    public function testCreateEntry($syncrotonFolder = null, $xmlInput = null, $assertSubject = 'Repeat')
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_WEBOS), Tinebase_DateTime::now());
        
        $now = Tinebase_DateTime::now();
        $thisYear = $now->format('Y');
        $xmlString = $xmlInput ? $xmlInput : $this->_testXMLInput;
        $xmlString = preg_replace('/2012/', $thisYear, $xmlString);
        $xml = new SimpleXMLElement($xmlString);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);

        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        $this->assertEquals(0,         $syncrotonEvent->allDayEvent, 'alldayEvent');
        $this->assertEquals(2,         $syncrotonEvent->busyStatus);
        $this->assertEquals($assertSubject,     $syncrotonEvent->subject);
        $this->assertEquals(15,        $syncrotonEvent->reminder);
        $this->assertEquals(2,         $syncrotonEvent->sensitivity);
        $this->assertTrue($syncrotonEvent->endTime instanceof DateTime);
        $this->assertTrue($syncrotonEvent->startTime instanceof DateTime);
        $this->assertEquals($thisYear . '1123T160000Z', $syncrotonEvent->endTime->format('Ymd\THis\Z'));
        $this->assertEquals($thisYear . '1123T130000Z', $syncrotonEvent->startTime->format('Ymd\THis\Z'));
        $this->assertEquals(1, count($syncrotonEvent->attendees), 'event: ' . var_export($syncrotonEvent->attendees, TRUE));
        $this->assertEquals(Tinebase_Core::getUser()->accountEmailAddress, $syncrotonEvent->attendees[0]->email, 'event: ' . var_export($syncrotonEvent, TRUE));
        
        //Body
        $this->assertTrue($syncrotonEvent->body instanceof Syncroton_Model_EmailBody);
        $this->assertEquals('Hello', $syncrotonEvent->body->data);
        
        // Recurrence
        $this->assertTrue($syncrotonEvent->recurrence instanceof Syncroton_Model_EventRecurrence);
        $this->assertEquals(Syncroton_Model_EventRecurrence::TYPE_DAILY, $syncrotonEvent->recurrence->type);
        $this->assertEquals(1, $syncrotonEvent->recurrence->interval);
        $this->assertTrue($syncrotonEvent->recurrence->until instanceof DateTime);
        $this->assertEquals($thisYear . '1128T225959Z', $syncrotonEvent->recurrence->until->format('Ymd\THis\Z'));
        
        // Exceptions
        $this->assertEquals(2, count($syncrotonEvent->exceptions));
        $this->assertTrue($syncrotonEvent->exceptions[0] instanceof Syncroton_Model_EventException);
        $this->assertFalse(isset($syncrotonEvent->exceptions[0]->deleted), 'exception deleted with value of 0 should not be set');
        $this->assertEquals($assertSubject . ' mal anders', $syncrotonEvent->exceptions[0]->subject);
        $this->assertEquals($thisYear . '1125T130000Z', $syncrotonEvent->exceptions[0]->exceptionStartTime->format('Ymd\THis\Z'));
        $this->assertEquals($thisYear . '1125T170000Z', $syncrotonEvent->exceptions[0]->endTime->format('Ymd\THis\Z'));
        $this->assertEquals($thisYear . '1125T140000Z', $syncrotonEvent->exceptions[0]->startTime->format('Ymd\THis\Z'));
        
        $this->assertEquals(1, $syncrotonEvent->exceptions[1]->deleted);
        $this->assertEquals($thisYear . '1124T130000Z', $syncrotonEvent->exceptions[1]->exceptionStartTime->format('Ymd\THis\Z'));
        
        return array($serverId, $syncrotonEvent);
    }

    public function testCreateEntryWithEmojiSubject()
    {
        $subject = "\xF0\x9F\xA5\xB0";
        $xmlString = str_replace('Repeat', $subject, $this->_testXMLInput);
        $this->testCreateEntry(null, $xmlString, $subject);
    }
    
    public function testCreateEntryPalmPreV12($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
    
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
    
        $xml = new SimpleXMLElement($this->_testXMLInput_palmPreV12);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
    
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);
    
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
    
        #echo '----------------' . PHP_EOL; foreach ($syncrotonEvent as $key => $value) {echo "$key => "; var_dump($value);}
        
        $this->assertEquals(1,         $syncrotonEvent->allDayEvent);
        $this->assertTrue($syncrotonEvent->endTime instanceof DateTime);
        $this->assertTrue($syncrotonEvent->startTime instanceof DateTime);
        $this->assertEquals('20101106T230000Z', $syncrotonEvent->endTime->format('Ymd\THis\Z'));
        $this->assertEquals('20101103T230000Z', $syncrotonEvent->startTime->format('Ymd\THis\Z'));
    
        return array($serverId, $syncrotonEvent);
    }
    
    public function testCreateEntryDailyRepeating($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
    
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
    
        $xml = new SimpleXMLElement($this->_testXMLInput_DailyRepeatingEvent);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Add[0]->ApplicationData);
    
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);
    
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
    
        #echo '----------------' . PHP_EOL; foreach ($syncrotonEvent as $key => $value) {echo "$key => "; var_dump($value);}
        
        $this->assertEquals(0, $syncrotonEvent->allDayEvent);
        $this->assertEquals(0, $syncrotonEvent->sensitivity);
        $this->assertTrue($syncrotonEvent->endTime instanceof DateTime);
        $this->assertTrue($syncrotonEvent->startTime instanceof DateTime);
        $this->assertEquals('20101220T100000Z', $syncrotonEvent->endTime->format('Ymd\THis\Z'));
        $this->assertEquals('20101220T090000Z', $syncrotonEvent->startTime->format('Ymd\THis\Z'));
    
        // Recurrence
        $this->assertTrue($syncrotonEvent->recurrence instanceof Syncroton_Model_EventRecurrence);
        $this->assertEquals(Syncroton_Model_EventRecurrence::TYPE_DAILY, $syncrotonEvent->recurrence->type);
        $this->assertEquals(1, $syncrotonEvent->recurrence->interval);
        $this->assertTrue($syncrotonEvent->recurrence->until instanceof DateTime);
        $this->assertEquals('20101222T230000Z', $syncrotonEvent->recurrence->until->format('Ymd\THis\Z'));
        
        return array($serverId, $syncrotonEvent);
    }
    
    public function testCreateEntrySamsungGalaxyStatus($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
    
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_SMASUNGGALAXYS2), Tinebase_DateTime::now());
    
        $xml = new SimpleXMLElement($this->_testXMLInput_SamsungGalaxyStatus);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
    
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);
    
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
    
        #echo '----------------' . PHP_EOL; foreach ($syncrotonEvent as $key => $value) {echo "$key => "; var_dump($value);}
        
        $this->assertEquals(Syncroton_Model_Event::BUSY_STATUS_BUSY, $syncrotonEvent->busyStatus);
        
        return array($serverId, $syncrotonEvent);
    }
    
    public function testConcurrentUpdate($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        
        $xml = new SimpleXMLElement($this->_testConcurrentUpdate);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);
        
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        
        // change exception #2
        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        foreach ($exceptions as $exception) {
            if ($exception->dtstart->toString() == '2014-06-25 13:00:00') {
                $exception->summary = 'Fruehstueck';
                Calendar_Controller_Event::getInstance()->update($exceptions[1]);
            }
        }
        
        $xmlUpdate = new SimpleXMLElement($this->_testConcurrentUpdateUpdate);
        $syncrotonEvent = new Syncroton_Model_Event($xmlUpdate->Collections->Collection->Commands->Change[0]->ApplicationData);

        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->last_modified_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);
        
        // update exception - should not throw concurrency exception
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEvent);
        
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        
        foreach ($exceptions as $exception) {
            if ($exception->dtstart->toString() == '2014-06-25 13:00:00') {
                $this->assertEquals('Abendessen', $exception->summary, print_r($exceptions[1]->toArray(), true));
            } else {
                $this->assertEquals('Mittagspause', $exception->summary, print_r($exceptions[1]->toArray(), true));
            }
        }
    }

    public function testCreateEntryOutlook13($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $this->testCreateFolder();
        }
    
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_WEBOS), Tinebase_DateTime::now());
    
        $xml = new SimpleXMLElement($this->_testXMLInputOutlook13);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
    
        $tine20Event = $controller->toTineModel($syncrotonEvent);

        $this->assertFalse(!!$tine20Event->exdate[0]->is_deleted);
    }
    
    public function testUpdateEntry($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
    
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
    
        list($serverId, $syncrotonEvent) = $this->testCreateEntry($syncrotonFolder);
    
        unset($syncrotonEvent->recurrence);
        unset($syncrotonEvent->exceptions);
        
        // need to create new controller to set new sync timestamp for concurrency handling
        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->last_modified_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEvent);
        
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
    
        $this->assertFalse($syncrotonEvent->recurrence instanceof Syncroton_Model_EventRecurrence);
    
        return array($serverId, $syncrotonEvent);
    }

    public function testUpdateEntryConcurrentFail()
    {
        $syncrotonFolder = $this->testCreateFolder();
        Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());

        list($serverId, $syncrotonEvent) = $this->testCreateEntry($syncrotonFolder);

        unset($syncrotonEvent->recurrence);
        unset($syncrotonEvent->exceptions);
        $syncrotonEvent->subject = 'conflict data';

        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $event->summary = 'new data';
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $syncTimestamp = $event->last_modified_time->getClone()->subMinute(2);
        // need to create new controller to set new sync timestamp for concurrency handling
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);

        $this->expectException(Syncroton_Exception_AccessDenied::class);
        $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEvent);
    }

    /**
     * testUpdateExdate
     * 
     * @see 0010417: Exdate update does not update seq of base event
     */
    public function testUpdateExdate()
    {
        list($serverId, $syncrotonEvent) = $this->testCreateEntry();
        
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $container = Tinebase_Container::getInstance()->get($event->container_id);
        
        $exception = Calendar_Controller_Event::getInstance()->getRecurExceptions($event)->getFirstRecord();
        $exception->dtstart->subHour(1);
        Calendar_Controller_Event::getInstance()->update($exception);
        
        $baseEventAfterExdateUpdate = Calendar_Controller_Event::getInstance()->get($serverId);
        $containerAfterExdateUpdate = Tinebase_Container::getInstance()->get($event->container_id);
        $this->assertEquals($event->seq + 1, $baseEventAfterExdateUpdate->seq, 'base sequence should be updated');
        $this->assertEquals($container->content_seq + 2, $containerAfterExdateUpdate->content_seq, 'container sequence should be updated');
    }

    /**
     * testDeleteExdate
     *
     * @see : Exdate delete does not update seq of base event
     */
    public function testDeleteExdate()
    {
        list($serverId, $syncrotonEvent) = $this->testCreateEntry();

        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $container = Tinebase_Container::getInstance()->get($event->container_id);

        $exception = Calendar_Controller_Event::getInstance()->getRecurExceptions($event)->getFirstRecord();
        Calendar_Controller_Event::getInstance()->delete($exception);

        $baseEventAfterExdateDelete = Calendar_Controller_Event::getInstance()->get($serverId);
        $containerAfterExdateDelete = Tinebase_Container::getInstance()->get($event->container_id);
        $this->assertGreaterThan($event->seq, $baseEventAfterExdateDelete->seq, 'base sequence should be updated');
        $this->assertGreaterThan($container->content_seq, $containerAfterExdateDelete->content_seq, 'container sequence should be updated');
    }

    public function testRecurEventExceptionFilters($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        
        list($serverId, $syncrotonEvent) = $this->testCreateEntry($syncrotonFolder);
        
        // remove testuser as attendee
        $eventBackend = new Calendar_Backend_Sql();
        $exception = $eventBackend->getByProperty($syncrotonEvent->uID . '-' . $syncrotonEvent->exceptions[0]->exceptionStartTime->format(Tinebase_Record_Abstract::ISO8601LONG), 'recurid');
        $ownAttendee = Calendar_Model_Attender::getOwnAttender($exception->attendee);
        $eventBackend->deleteAttendee(array($ownAttendee->getId()));
        
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        // assert fallout by filter
        $this->assertTrue((bool) $syncrotonEvent->exceptions[0]->deleted);
        $this->assertTrue((bool) $syncrotonEvent->exceptions[1]->deleted);
    }

    public function testRecurEventFirstInstanceException($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }

        $xmlString = $this->_loadFile('repeating_with_first_instance_exception.xml');
        $xml = new SimpleXMLElement($xmlString);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Add[0]->ApplicationData);

        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());

        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);

        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);

        $this->assertEquals('First Instance Exception', $syncrotonEvent->exceptions[0]->subject);
        $this->assertCount(1, $syncrotonEvent->exceptions);

        return array($serverId, $syncrotonEvent);
    }

    public function testStatusUpdate($syncrotonFolder = null)
    {
        if (Tinebase_User::getConfiguredBackend() === Tinebase_User::ACTIVEDIRECTORY) {
            $this->markTestSkipped('only working in non-AD setups');
        }

        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        
        list($serverId, $syncrotonEvent) = $this->testCreateEntry($syncrotonFolder);
        
        // transfer event to other user
        $rwright = Tinebase_Helper::array_value('rwright', $this->_personas = Zend_Registry::get('personas'));
        $eventBackend = new Calendar_Backend_Sql();
        $eventBackend->updateMultiple($eventBackend->getMultipleByProperty($syncrotonEvent->uID, 'uid')->id, array(
            'container_id'  => Tinebase_Core::getPreference('Calendar')->getValueForUser(Calendar_Preference::DEFAULTCALENDAR, $rwright->getId()),
            'organizer'     => $rwright->contact_id
        ));
        
        $syncrotonEvent->exceptions[0]->busyStatus = 1;
        $syncrotonEvent->exceptions[0]->subject = 'do not update';
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEvent);
        
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        $event = Calendar_Controller_MSEventFacade::getInstance()->get($serverId);
        $attendee = $event->exdate->getFirstRecord()->attendee->getFirstRecord();

        $this->assertEquals(Calendar_Model_Attender::STATUS_TENTATIVE, $attendee->status);
        $this->assertNotEquals('do not update', $event->summary);
    }
    
    public function testMeetingResponse($syncrotonFolder = null, $serverId = null, $event = null, $instanceId = null)
    {
        if (null === $syncrotonFolder) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        if (null === $serverId) {
            list($serverId, $event) = $this->testCreateEntry($syncrotonFolder);
        }
        if (null === $instanceId) {
            $instanceId = $event->startTime;
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        
        $XMLMeetingResponse = $this->_testXMLMeetingResponse;
        
        $XMLMeetingResponse = str_replace('<CollectionId>17</CollectionId>', '<CollectionId>' . $syncrotonFolder->serverId . '</CollectionId>', $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<RequestId>f0c79775b6b44be446f91187e24566aa1c5d06ab</RequestId>', '<RequestId>' . $serverId . '</RequestId>', $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<InstanceId>20121125T130000Z</InstanceId>', '<InstanceId>' . $instanceId . '</InstanceId>', $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<UserResponse>2</UserResponse>', '<UserResponse>1</UserResponse>', $XMLMeetingResponse);

        
        $xml = new SimpleXMLElement($XMLMeetingResponse);
        
        $meetingResponse = new Syncroton_Model_MeetingResponse($xml->Request[0]);
        
        $controller->setAttendeeStatus($meetingResponse);
        
        $tevent = Calendar_Controller_Event::getInstance()->get($serverId);
        $ownAttendee = Calendar_Model_Attender::getOwnAttender($tevent->attendee);
        
        $this->assertEquals(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttendee->status);

        return [$syncrotonFolder, $serverId, $event];
    }

    public function testMeetingResponseTwice()
    {
        list($syncrotonFolder, $serverId, $syncrotonEvent) = $this->testMeetingResponse();
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $this->assertSame(1, $event->alarms->count());
        $event = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertSame(2, $event->count());
        $event->sort(function($a, $b) { return $a->dtstart->compare($b->dtstart); });
        $event = $event->getFirstRecord();
        $event->alarms = Tinebase_Alarm::getInstance()->getAlarmsOfRecord(Calendar_Model_Event::class, $event);
        $this->assertSame(1, $event->alarms->count());

        $this->testMeetingResponse($syncrotonFolder, $serverId, $syncrotonEvent);
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $event = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertSame(2, $event->count());
        $event->sort(function($a, $b) { return $a->dtstart->compare($b->dtstart); });
        $event = $event->getFirstRecord();
        $event->alarms = Tinebase_Alarm::getInstance()->getAlarmsOfRecord(Calendar_Model_Event::class, $event);
        $this->assertSame(1, $event->alarms->count());

        $syncrotonEvent->startTime->add(new DateInterval('P2D'));
        $this->testMeetingResponse($syncrotonFolder, $serverId, $syncrotonEvent);
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $event = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertSame(2, $event->count());
        $event->sort(function($a, $b) { return $a->dtstart->compare($b->dtstart); });
        $event = $event->getLastRecord();
        $event->alarms = Tinebase_Alarm::getInstance()->getAlarmsOfRecord(Calendar_Model_Event::class, $event);
        $this->assertSame(1, $event->alarms->count());

        $syncrotonEvent->startTime->add(new DateInterval('P1D'));
        $this->testMeetingResponse($syncrotonFolder, $serverId, $syncrotonEvent);
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $event = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertSame(3, $event->count());
        $event->sort(function($a, $b) { return $a->dtstart->compare($b->dtstart); });
        $event = $event->getLastRecord();
        $event->alarms = Tinebase_Alarm::getInstance()->getAlarmsOfRecord(Calendar_Model_Event::class, $event);
        $this->assertSame(1, $event->alarms->count());

        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $event->alarms->addRecord(new Tinebase_Model_Alarm([
            'minutes_before' => 30
        ], true));
        Calendar_Controller_Event::getInstance()->update($event);

        $syncrotonEvent->startTime->add(new DateInterval('P1D'));
        $this->testMeetingResponse($syncrotonFolder, $serverId, $syncrotonEvent);
        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $events = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertSame(4, $events->count());
        $events->sort(function($a, $b) { return $a->dtstart->compare($b->dtstart); });
        $event = $events->getLastRecord();
        $event->alarms = Tinebase_Alarm::getInstance()->getAlarmsOfRecord(Calendar_Model_Event::class, $event);
        $this->assertSame(2, $event->alarms->count());

        $event = $events->getFirstRecord();
        $event->alarms = Tinebase_Alarm::getInstance()->getAlarmsOfRecord(Calendar_Model_Event::class, $event);
        $this->assertSame(1, $event->alarms->count());

        $syncrotonEvent->startTime->add(new DateInterval('PT1H'));
        $this->expectException(Syncroton_Exception_Status_MeetingResponse::class);
        $this->expectExceptionMessage('event instance not found');
        $this->testMeetingResponse($syncrotonFolder, $serverId, $syncrotonEvent);
    }
    
    public function testMeetingResponseWithExistingInstanceId()
    {
        $syncrotonFolder = $this->testCreateFolder();
        
        list($serverId, $event) = $this->testCreateEntry($syncrotonFolder);
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        
        $meetingResponse = $this->_getMeetingResponse($syncrotonFolder->serverId, $serverId);
        $controller->setAttendeeStatus($meetingResponse);
        
        $event = Calendar_Controller_MSEventFacade::getInstance()->get($serverId);
        $instance = $event->exdate->filter('is_deleted', 0)->getFirstRecord();
        $ownAttendee = Calendar_Model_Attender::getOwnAttender($instance->attendee);
        
        $this->assertEquals(Calendar_Model_Attender::STATUS_TENTATIVE, $ownAttendee->status);
    }

    /**
     * returns TENTATIVE meeting response to update with setAttendeeStatus
     *
     * @param string $collectionId
     * @param string $serverId
     * @param bool $removeInstanceId
     * @return Syncroton_Model_MeetingResponse
     * @throws Exception
     */
    protected function _getMeetingResponse(string $collectionId, string $serverId, bool $removeInstanceId = false): Syncroton_Model_MeetingResponse
    {
        $XMLMeetingResponse = $this->_testXMLMeetingResponse;

        $thisYear = Tinebase_DateTime::now()->format('Y');
        if ($removeInstanceId) {
            $XMLMeetingResponse = str_replace('<InstanceId>20121125T130000Z</InstanceId>', '', $XMLMeetingResponse);
        }
        $XMLMeetingResponse = str_replace('2012', $thisYear, $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<CollectionId>17</CollectionId>', '<CollectionId>' . $collectionId . '</CollectionId>', $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<RequestId>f0c79775b6b44be446f91187e24566aa1c5d06ab</RequestId>', '<RequestId>' . $serverId . '</RequestId>', $XMLMeetingResponse);

        $xml = new SimpleXMLElement($XMLMeetingResponse);

        return new Syncroton_Model_MeetingResponse($xml->Request[0]);
    }
    
    public function testMeetingResponseWithNewInstanceId()
    {
        $syncrotonFolder = $this->testCreateFolder();
        
        list($serverId, $event) = $this->testCreateEntry($syncrotonFolder);
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        
        $XMLMeetingResponse = $this->_testXMLMeetingResponse;
        
        $thisYear = Tinebase_DateTime::now()->format('Y');
        $XMLMeetingResponse = str_replace('2012', $thisYear, $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<CollectionId>17</CollectionId>', '<CollectionId>' . $syncrotonFolder->serverId . '</CollectionId>', $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<RequestId>f0c79775b6b44be446f91187e24566aa1c5d06ab</RequestId>', '<RequestId>' . $serverId . '</RequestId>', $XMLMeetingResponse);
        $XMLMeetingResponse = str_replace('<InstanceId>20121125T130000Z</InstanceId>', '<InstanceId>20121126T130000Z</InstanceId>', $XMLMeetingResponse);
        
        $xml = new SimpleXMLElement($XMLMeetingResponse);
        
        $meetingResponse = new Syncroton_Model_MeetingResponse($xml->Request[0]);
        
        $controller->setAttendeeStatus($meetingResponse);
        
        $event = Calendar_Controller_MSEventFacade::getInstance()->get($serverId);
        $event->exdate->sort('dtstart', 'DESC');
        $instance = $event->exdate->filter('is_deleted', 0)->getFirstRecord();
        $ownAttendee = Calendar_Model_Attender::getOwnAttender($instance->attendee);
        
        $this->assertEquals(Calendar_Model_Attender::STATUS_TENTATIVE, $ownAttendee->status);
    }
    
    /**
     * test search events (unsyncable)
     * 
     * TODO finish this -> assertion fails atm because the event is found even if it is in an unsyncable folder and has no attendees (but 1 exdate)
     */
    public function _testUnsyncableSearch()
    {
        $this->markTestSkipped();
        
        $controller = $this->_getController($this->_getDevice(Syncroton_Model_Device::TYPE_WEBOS));

        $xml = simplexml_import_dom($this->_getInputDOMDocument());
        
        $record = $controller->createEntry($this->_getContainerWithoutSyncGrant()->getId(), $xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        $record->exdate = new Tinebase_Record_RecordSet('Calendar_Model_Event');
        $record->attendee = NULL;

        $this->objects['events'][] = Calendar_Controller_MSEventFacade::getInstance()->update($record);
        
        $events = $controller->search($this->_specialFolderName, $xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        
        $this->assertEquals(0, count($events));
    }
    
    /**
     * testEventWithTags
     * 
     * @see 0007346: events with tags are not synced
     */
    public function testEventWithTags()
    {
        $event = ActiveSync_TestCase::getTestEvent();
        $event->tags = array(array(
            'name' => 'test tag',
            'type' => Tinebase_Model_Tag::TYPE_PERSONAL
        ));
        $event = Calendar_Controller_Event::getInstance()->create($event);
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $syncrotonEvent = $controller->toSyncrotonModel($event);
        
        $this->assertTrue(is_array($syncrotonEvent->categories));
        $this->assertTrue(in_array('test tag', $syncrotonEvent->categories), 'tag not found in categories: ' . print_r($syncrotonEvent->categories, TRUE));
    }

    /**
     * testEventTimezone
     *
     * @see 0007346: events with tags are not synced
     */
    public function testEventTimezone()
    {
        $event = ActiveSync_TestCase::getTestEvent();
        $event->originator_tz =  'Europe/Moscow';
        $event = Calendar_Controller_Event::getInstance()->create($event);

        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $syncrotonEvent = $controller->toSyncrotonModel($event);

        $this->assertEquals($syncrotonEvent->timezone, 'TP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA==');

    }
    
    /**
     * testEventWithAlarmToSyncrotonModel
     */
    public function testEventWithAlarmToSyncrotonModel()
    {
        $event = ActiveSync_TestCase::getTestEvent();
        $event->alarms = new Tinebase_Record_RecordSet('Tinebase_Model_Alarm', array(array(
            'minutes_before' => 15,
            'alarm_time'     => $event->dtstart->getClone()->subMinute(15),
            'model'          => 'Calendar_Model_Event'
        )));
        
        $event = Calendar_Controller_Event::getInstance()->create($event);
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $syncrotonEvent = $controller->toSyncrotonModel($event);
        
        $this->assertEquals(15, $syncrotonEvent->reminder);
    }
    
    /**
     * @see 0007346 - organizer perspective for alarms
     */
    public function testEventWithAlarmToTine20Model()
    {
        $syncrotonFolder = $this->testCreateFolder();
        list($serverId, $event) = $this->testCreateEntry($syncrotonFolder);
        
        $alarm = Calendar_Controller_Event::getInstance()->get($serverId)->alarms->getFirstRecord();
        $this->assertFalse(!!$alarm->getOption('attendee'));
    }
    
    /**
     * calendar has different grant handling
     * @see 0007450: shared calendars of other users (iOS)
     */
    public function testGetAllFoldersWithContainerSyncFilter()
    {
        $device = $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE);
        $controller = Syncroton_Data_Factory::factory($this->_class, $device, new Tinebase_DateTime(null, null, 'de_DE'));
    
        $folderA = $this->testCreateFolder(); // personal of test user
        
        $sclever = Tinebase_Helper::array_value('sclever', Zend_Registry::get('personas'));
        /** @var Tinebase_Model_Container $folderB */
        $folderB = Tinebase_Core::getPreference('Calendar')->getValueForUser(Calendar_Preference::DEFAULTCALENDAR, $sclever->getId());
        $folderBContainer = Tinebase_Container::getInstance()->getContainerById($folderB);

        // have syncGerant for sclever
        Tinebase_Container::getInstance()->setGrants($folderBContainer, new Tinebase_Record_RecordSet($folderBContainer->getGrantClass(), array(
            array(
                'account_id'    => $sclever->getId(),
                'account_type'  => 'user',
                Tinebase_Model_Grants::GRANT_ADMIN    => true,
            ),
            array(
                'account_id'    => Tinebase_Core::getUser()->getId(),
                'account_type'  => 'user',
                Tinebase_Model_Grants::GRANT_READ     => true,
                Tinebase_Model_Grants::GRANT_SYNC     => true,
        ))), TRUE);
        
        $syncFilter = new Calendar_Model_EventFilter(array(
            array('field' => 'container_id', 'operator' => 'in', 'value' => array(
                $folderA->serverId,
                $folderB,
            ))
        ));
        
        $syncFavorite = Tinebase_PersistentFilter::getInstance()->create(new Tinebase_Model_PersistentFilter(array(
            'application_id'        => Tinebase_Application::getInstance()->getApplicationByName('Calendar')->getId(),
            'account_id'            => Tinebase_Core::getUser()->getId(),
            'model'                 => 'Calendar_Model_EventFilter',
            'filters'               => $syncFilter,
            'name'                  => 'testSyncFilter',
            'description'           => 'test two folders'
        )));
        
        $device->calendarfilterId = $syncFavorite->getId();

        $allSyncrotonFolders = $controller->getAllFolders();
        
        $defaultFolderId = Tinebase_Core::getPreference('Calendar')->{Calendar_Preference::DEFAULTCALENDAR};
        
        foreach ($allSyncrotonFolders as $syncrotonFolder) {
            $this->assertTrue($syncrotonFolder->serverId == $defaultFolderId 
                ? $syncrotonFolder->type === Syncroton_Command_FolderSync::FOLDERTYPE_CALENDAR
                : $syncrotonFolder->type === Syncroton_Command_FolderSync::FOLDERTYPE_CALENDAR_USER_CREATED
            );
        }
        
        $this->assertEquals(2, count($allSyncrotonFolders));
        $this->assertArrayHasKey($folderA->serverId, $allSyncrotonFolders);
        $this->assertArrayHasKey($folderB, $allSyncrotonFolders);
    }
    
    /**
     * validate that current is not removed from the event after creating and updating event from phone 
     * 
     * @link https://forge.tine20.org/mantisbt/view.php?id=7606
     */
    public function testUpdateAfterCreate()
    {
        $syncrotonFolder = $this->testCreateFolder();
    
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_SMASUNGGALAXYS2), Tinebase_DateTime::now());
    
        $xml = new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
              <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAEAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Timezone>
              <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
              <StartTime xmlns="uri:Calendar">20130124T070000Z</StartTime>
              <EndTime xmlns="uri:Calendar">20130124T080000Z</EndTime>
              <DtStamp xmlns="uri:Calendar">20121228T001432Z</DtStamp>
              <Subject xmlns="uri:Calendar">Neues Ereignis</Subject>
              <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
              <Body xmlns="uri:AirSyncBase">
                <Type>1</Type>
                <Data></Data>
              </Body>
              <OrganizerEmail xmlns="uri:Calendar">rep@tine.de</OrganizerEmail>
              <UID xmlns="uri:Calendar">24f59962-7243-4938-8b8c-a81fda46977e</UID>
              <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
              <MeetingStatus xmlns="uri:Calendar">0</MeetingStatus>
            </ApplicationData>
        ');
        $syncrotonEvent = new Syncroton_Model_Event($xml);
    
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);
    
        #var_dump(Calendar_Controller_Event::getInstance()->get($serverId)->toArray());
        $this->assertEquals(1, count(Calendar_Controller_Event::getInstance()->get($serverId)->attendee), 'count after create');
        
        $xml = new SimpleXMLElement('
            <ApplicationData xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
                <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAEAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Timezone>
                <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
                <StartTime xmlns="uri:Calendar">20130124T070000Z</StartTime>
                <EndTime xmlns="uri:Calendar">20130124T080000Z</EndTime>
                <DtStamp xmlns="uri:Calendar">20121228T001526Z</DtStamp>
                <Subject xmlns="uri:Calendar">Neues Ereignis geändert</Subject>
                <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
                <Body xmlns="uri:AirSyncBase">
                  <Type>1</Type>
                  <Data></Data>
                </Body>
                <OrganizerEmail xmlns="uri:Calendar">rep@tine.de</OrganizerEmail>
                <UID xmlns="uri:Calendar">24f59962-7243-4938-8b8c-a81fda46977e</UID>
                <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
                <MeetingStatus xmlns="uri:Calendar">0</MeetingStatus>
            </ApplicationData>
        ');
        $syncrotonEvent = new Syncroton_Model_Event($xml);
        
        // need to creaate new controller to set new sync timestamp for concurrency handling
        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->creation_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_SMASUNGGALAXYS2), $syncTimestamp);
        
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEvent);
        
        #var_dump(Calendar_Controller_Event::getInstance()->get($serverId)->toArray());
        $this->assertEquals(1, count(Calendar_Controller_Event::getInstance()->get($serverId)->attendee), 'count after update');
    }

    /**
     * testAddAlarm
     * 
     * @see 0008230: added alarm to event on iOS 6.1 -> description removed
     */
    public function testAddAlarm()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createEvent();

        $xml = new SimpleXMLElement('
          <ApplicationData>
            <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA
AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAMAAAAAAAAAxP///w==</Timezone>
            <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
            <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
            <DtStamp xmlns="uri:Calendar">20131021T142015Z</DtStamp>
            <EndTime xmlns="uri:Calendar">20131022T170000Z</EndTime>
            <Reminder xmlns="uri:Calendar">60</Reminder>
            <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
            <Subject xmlns="uri:Calendar">testtermin</Subject>
            <StartTime xmlns="uri:Calendar">20131022T160000Z</StartTime>
            <UID xmlns="uri:Calendar">' . $event->uid . '</UID>
            <MeetingStatus xmlns="uri:Calendar">1</MeetingStatus>
            <Attendees xmlns="uri:Calendar">
              <Attendee>
                <Name>' . Tinebase_Core::getUser()->accountDisplayName . '</Name>
                <Email>' . Tinebase_Core::getUser()->accountEmailAddress . '</Email>
                <AttendeeType>1</AttendeeType>
              </Attendee>
            </Attendees>
          </ApplicationData>
        ');
        $syncrotonEvent = new Syncroton_Model_Event($xml);
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $event->creation_time);
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $syncrotonEvent);
        
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($serverId);
        
        $this->assertEquals(1, count($updatedEvent->alarms));
        $this->assertEquals($event->description, $updatedEvent->description, 'description mismatch: ' . print_r($updatedEvent->toArray(), true));
    }

    /**
     * @param string $attendeeStatus
     * @param boolean $addScleverAttendee
     * @return Tinebase_Record_Interface
     */
    protected function _createEvent($attendeeStatus = Calendar_Model_Attender::STATUS_ACCEPTED, $addScleverAttendee = false)
    {
        $event = ActiveSync_TestCase::getTestEvent(null, $attendeeStatus, $addScleverAttendee);
        $event->summary = 'testtermin';
        $event->description = 'some text';
        $event->dtstart = new Tinebase_DateTime('2013-10-22 16:00:00');
        $event->dtend = new Tinebase_DateTime('2013-10-22 17:00:00');
        return Calendar_Controller_Event::getInstance()->create($event);
    }

    public function testGetEntriesIPhone()
    {
        $syncrotonFolder = $this->testCreateFolder();
        
        $syncrotonFolder2 = $this->testCreateFolder('testfolder2');
        
        //make $syncrotonFolder2 the default
        Tinebase_Core::getPreference('Calendar')->setValue(Calendar_Preference::DEFAULTCALENDAR, $syncrotonFolder2->serverId);
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        
        $now = Tinebase_DateTime::now();
        $thisYear = $now->format('Y');
        $xmlString = preg_replace('/2012/', $thisYear, $this->_testXMLInput);
        $xml = new SimpleXMLElement($xmlString);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);
        
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        $this->assertEmpty($syncrotonEvent->attendees, 'Events attendees found in folder which is not the default calendar');
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        
        $now = Tinebase_DateTime::now();
        $thisYear = $now->format('Y');
        $xmlString = preg_replace('/2012/', $thisYear, $this->_testXMLInput);
        $xml = new SimpleXMLElement($xmlString);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        
        $serverId = $controller->createEntry($syncrotonFolder2->serverId, $syncrotonEvent);
        
        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder2->serverId)), $serverId);
        
        $this->assertNotEmpty($syncrotonEvent->attendees, 'Events attendees not found in default calendar');
    }

    public function testUpdateEntriesIPhone($syncrotonFolder = null)
    {
        // ensure folder is default
        $syncrotonFolder = $syncrotonFolder ? $syncrotonFolder : $this->testCreateFolder();
        Tinebase_Core::getPreference('Calendar')->setValue(Calendar_Preference::DEFAULTCALENDAR, $syncrotonFolder->serverId);

        // create event with external attendee in default calendar
        $xml = new SimpleXMLElement(file_get_contents(__DIR__ . '/files/event_with_attendee.xml'));
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);

        // assert external attendee is present
        $syncrotonEventtoUpdate = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->assertEquals(2, count($syncrotonEventtoUpdate->attendees), 'event: ' . var_export($syncrotonEventtoUpdate->attendees, TRUE));

        // update event in non default folder
        $syncrotonEventtoUpdate->exceptions[0]->subject = 'update';
        $syncrotonEventtoUpdate->exceptions[0]->startTime->addHour(1);
        $syncrotonEventtoUpdate->exceptions[0]->endTime->addHour(1);
        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->last_modified_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEventtoUpdate);

        // assert update in default folder
        $updatedSyncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->assertEquals('update', $updatedSyncrotonEvent->exceptions[0]->subject);
        $this->assertEquals('2012-11-25 15:00:00', $updatedSyncrotonEvent->exceptions[0]->startTime->toString());
        $this->assertEquals(2, count($updatedSyncrotonEvent->attendees), 'event: ' . var_export($updatedSyncrotonEvent->attendees, TRUE));

        return array($serverId, $updatedSyncrotonEvent);
    }

    public function testCreateEntriesIPhone5thWeek($syncrotonFolder = null)
    {
        // ensure folder is default
        $syncrotonFolder = $syncrotonFolder ? $syncrotonFolder : $this->testCreateFolder();
        Tinebase_Core::getPreference('Calendar')->setValue(Calendar_Preference::DEFAULTCALENDAR, $syncrotonFolder->serverId);

        // create event with external attendee in default calendar
        $xml = new SimpleXMLElement(file_get_contents(__DIR__ . '/files/event_with_attendee_5th_week.xml'));
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);

        // assert external attendee is present
        $syncrotonEventtoUpdate = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->assertEquals(2, count($syncrotonEventtoUpdate->attendees), 'event: ' . var_export($syncrotonEventtoUpdate->attendees, TRUE));
    }

    /**
     * testUpdateEntriesIPhoneNonDefaultFolder
     *
     * for iOS devices we need to suppress attendee during sync for non default folder (see foldertype in foldersync)
     * iOS can only have one default folder
     */
    public function testUpdateEntriesIPhoneNonDefaultFolder()
    {
        // create event in default folder
        $syncrotonFolder = $this->testCreateFolder();
        list($serverId, $syncrotonEvent) = $this->testUpdateEntriesIPhone($syncrotonFolder);

        // create new default folder2
        $syncrotonFolder2 = $this->testCreateFolder('testFolder2');
        Tinebase_Core::getPreference('Calendar')->setValue(Calendar_Preference::DEFAULTCALENDAR, $syncrotonFolder2->serverId);

        // load event in non default folder
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $syncrotonEventtoUpdate = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->assertEmpty($syncrotonEventtoUpdate->attendees, 'attendee in non default folders must be removed for ios');

        // update event in non default folder
        $syncrotonEventtoUpdate->exceptions[0]->subject = 'update2';
        $syncrotonEventtoUpdate->exceptions[0]->startTime->addHour(1);
        $syncrotonEventtoUpdate->exceptions[0]->endTime->addHour(1);

        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->last_modified_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEventtoUpdate);

        // assert update from default folder
        $updatedSyncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder2->serverId)), $serverId);
        $this->assertEquals('update2', $updatedSyncrotonEvent->exceptions[0]->subject);
        $this->assertNotEquals($syncrotonEvent->exceptions[0]->startTime->toString(), $updatedSyncrotonEvent->exceptions[0]->startTime->toString());
        $this->assertEquals($syncrotonEventtoUpdate->exceptions[0]->startTime->toString(), $updatedSyncrotonEvent->exceptions[0]->startTime->toString());
        $this->assertEquals(2, count($updatedSyncrotonEvent->attendees), 'event: ' . var_export($updatedSyncrotonEvent->attendees, TRUE));
    }

    public function testCreateUpdateGroupEvents()
    {
        if (Tinebase_User::getConfiguredBackend() === Tinebase_User::ACTIVEDIRECTORY) {
            $this->markTestSkipped('only working in non-AD setups');
        }

        $syncrotonFolder = $this->testCreateFolder();
        Tinebase_Core::getPreference('Calendar')->setValue(
            Calendar_Preference::DEFAULTCALENDAR, $syncrotonFolder->serverId);

        $defaultUserGroup = Tinebase_Group::getInstance()->getDefaultGroup();
        $defaultUserGroupMembers = Tinebase_Group::getInstance()->getGroupMembers($defaultUserGroup->getId());

        // create event with default user group (without explicit groupmembers)
        $xml = new SimpleXMLElement(str_replace(array(
            'usersgroupid',
        ), $defaultUserGroup->list_id, file_get_contents(__DIR__ . '/files/event_with_group_attendee.xml')));
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Change[0]->ApplicationData);
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(
            Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);

        // assert created group & groupmembers
        $syncrotonEventtoUpdate = $controller->getEntry(new Syncroton_Model_SyncCollection(
            array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->_assertAttendee($syncrotonEventtoUpdate, $defaultUserGroupMembers);

        // update event
        $syncrotonEventtoUpdate->exceptions[0]->subject = 'update';
        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->last_modified_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(
            Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEventtoUpdate);

        // assert updated group & groupmembers
        $updatedSyncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->_assertAttendee($updatedSyncrotonEvent, $defaultUserGroupMembers);
    }

    /**
     * @param Syncroton_Model_Event $event
     * @param array $defaultUserGroupMembers
     * @return void
     */
    protected function _assertAttendee(Syncroton_Model_Event $event, array $defaultUserGroupMembers): void
    {
        self::assertGreaterThanOrEqual(count($defaultUserGroupMembers) + 1, count($event->attendees),
            'groupmembers not resolved: ' . print_r($event->attendees, true));
        self::assertGreaterThanOrEqual(count($defaultUserGroupMembers) + 1, count($event->exceptions[0]->attendees),
            'groupmembers not resolved');
    }

    public function testUpdateEventWithoutDtstartAndEnd()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createEvent();

        $xml = new SimpleXMLElement('
          <ApplicationData>
            <Timezone xmlns="uri:Calendar">xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAIAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA
AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAMAAAAAAAAAxP///w==</Timezone>
            <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
            <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
            <DtStamp xmlns="uri:Calendar">20131021T142015Z</DtStamp>
            <Sensitivity xmlns="uri:Calendar">0</Sensitivity>
            <Subject xmlns="uri:Calendar">testtermin updated</Subject>
            <UID xmlns="uri:Calendar">' . $event->uid . '</UID>
            <MeetingStatus xmlns="uri:Calendar">1</MeetingStatus>
            <Attendees xmlns="uri:Calendar">
              <Attendee>
                <Name>' . Tinebase_Core::getUser()->accountDisplayName . '</Name>
                <Email>' . Tinebase_Core::getUser()->accountEmailAddress . '</Email>
                <AttendeeType>1</AttendeeType>
              </Attendee>
            </Attendees>
          </ApplicationData>
        ');
        $syncrotonEvent = new Syncroton_Model_Event($xml);

        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $event->creation_time);
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $syncrotonEvent);

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($serverId);
        self::assertEquals('testtermin updated', $updatedEvent->summary);
        self::assertEquals('2013-10-22 16:00:00', $updatedEvent->dtstart->toString());
    }

    public function testUpdateEventAddRecurException()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createEvent();
        $event->attendee->addRecord(new Calendar_Model_Attender([
            'user_id' => $this->_personas['sclever']->contact_id,
            'user_type' => Calendar_Model_Attender::USERTYPE_USER,
        ]));
        $event->rrule = new Calendar_Model_Rrule('FREQ=WEEKLY;INTERVAL=1;WKST=MO;BYDAY=TU,FR');
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $event->attendee->find('user_id', $this->_personas['sclever']->contact_id)->status =
            Calendar_Model_Attender::STATUS_ACCEPTED;
        $event = Calendar_Controller_Event::getInstance()->update($event);

        $controller = Syncroton_Data_Factory::factory($this->_class,
            $this->_getDevice(ActiveSync_TestCase::TYPE_IOS_11), $event->last_modified_time);

        $syncrotonEventtoUpdate = $controller->getEntry(new Syncroton_Model_SyncCollection(
            ['collectionId' => $syncrotonFolder->serverId]), $event->getId());
        self::assertNotNull($syncrotonEventtoUpdate->attendees, 'attendee should not be null');

        // 20180703T160000Z is a Tuesday
        $xml = new SimpleXMLElement('<Exception>
                <Body xmlns="uri:AirSyncBase">
                  <Type>1</Type>
                  <Data/>
                </Body>
                <Deleted xmlns="uri:Calendar">0</Deleted>
                <ExceptionStartTime xmlns="uri:Calendar">20180703T160000Z</ExceptionStartTime>
                <StartTime xmlns="uri:Calendar">20180703T160000Z</StartTime>
                <EndTime xmlns="uri:Calendar">20180703T170000Z</EndTime>
                <Subject xmlns="uri:Calendar">TEST-EXCEPTION-FROM-IOS yeah</Subject>
                <BusyStatus xmlns="uri:Calendar">2</BusyStatus>
                <AllDayEvent xmlns="uri:Calendar">0</AllDayEvent>
              </Exception>');
        $exception = new Syncroton_Model_EventException($xml);
        $syncrotonEventtoUpdate->exceptions = [$exception];
        $attendees = [];
        /** @var Syncroton_Model_EventAttendee $attendee */
        foreach ($syncrotonEventtoUpdate->attendees as $attendee) {
            //unset($attendee->attendeeStatus);
            $attendees[] = clone $attendee;
        }
        $exception->attendees = $attendees;

        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $syncrotonEventtoUpdate);

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($serverId);
        static::assertEquals(1, count($updatedEvent->exdate), 'exdates count not right');
        static::assertEquals('2018-07-03 16:00:00', $updatedEvent->exdate[0]);

        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($updatedEvent);
        static::assertEquals(1, $exceptions->count(), 'exdates count not right');
        /** @var Calendar_Model_Event $exception */
        $exception = $exceptions->getFirstRecord();
        static::assertEquals(2, $exception->attendee->count(), 'attendee count is wrong');
        static::assertEquals(2, $exception->attendee->filter('status', Calendar_Model_Attender::STATUS_ACCEPTED)
            ->count(), 'expected both attendees have accepted');
    }

    public function testUpdate5thWeekMonthlyEvent()
    {
        $event = $this->_createEvent();
        $event->rrule = new Calendar_Model_Rrule('FREQ=MONTHLY;INTERVAL=1;BYDAY=5TU');
        $event->dtstart = new Tinebase_DateTime('2013-04-22 16:00:00');
        $event->dtend = new Tinebase_DateTime('2013-04-22 17:00:00');
        $event = Calendar_Controller_Event::getInstance()->update($event);

        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $syncrotonEvent = $controller->toSyncrotonModel($event);
        static::assertEquals(15, count($syncrotonEvent->exceptions), 'exception count is wrong');
        static::assertEquals('2013-05-28 16:00:00', $syncrotonEvent->exceptions[0]->exceptionStartTime->get(Tinebase_Record_Abstract::ISO8601LONG), 'exception time is wrong');

        $tine20Event = $controller->toTineModel($syncrotonEvent);
        static::assertEquals(0, count($tine20Event->exdate), 'should not have exceptions');
    }

    public function testPreserveDataOnCreateRecurException()
    {
        $cfCfg = $this->_createCustomField(Tinebase_Record_Abstract::generateUID(), Calendar_Model_Event::class);

        // create event in default folder
        $syncrotonFolder = $this->testCreateFolder();

        $event = $this->_createEvent();
        $event->rrule = 'FREQ=DAILY;INTERVAL=2';
        $event->xprops('customfields')[$cfCfg->name] = __METHOD__;
        $event = Calendar_Controller_Event::getInstance()->update($event);
        static::assertTrue(isset($event->customfields[$cfCfg->name]), 'saving customfield didnt work');
        static::assertEquals(__METHOD__, $event->customfields[$cfCfg->name], 'saving customfield didnt work');

        $exception = clone $event;
        $exception->dtstart->addDay(1)->addHour(1);
        $exception->dtend->addDay(1)->addHour(1);
        $exception->summary = 'exception';
        $exception->setRecurId($event->getId());
        $exception->setId('fakeid_lalalala');
        $exception = Calendar_Controller_Event::getInstance()->createRecurException($exception);
        static::assertTrue(isset($exception->customfields[$cfCfg->name]), 'copying customfield didnt work');
        static::assertEquals(__METHOD__, $exception->customfields[$cfCfg->name], 'copying customfield didnt work');

        $event = Calendar_Controller_Event::getInstance()->get($event->getId());
        static::assertEquals(1, count($event->exdate), 'no exception created');

        $serverId = $event->getId();

        // load event
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());
        $syncrotonEventtoUpdate = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);

        // update event in non default folder
        $data = [];
        foreach ($syncrotonEventtoUpdate->exceptions[0] as $key => $val) {
            if (is_object($val)) {
                $val = clone $val;
            }
            $data[$key] = $val;
        }
        $syncrotonEventtoUpdate->exceptions[1] = new Syncroton_Model_EventException($data);
        $syncrotonEventtoUpdate->exceptions[1]->subject = 'exception1';
        $syncrotonEventtoUpdate->exceptions[1]->endTime->addDay(1)->addHour(1);
        $syncrotonEventtoUpdate->exceptions[1]->exceptionStartTime->addDay(1)->addHour(1);
        $syncrotonEventtoUpdate->exceptions[1]->startTime->addDay(1)->addHour(1);

        $syncTimestamp = Calendar_Controller_Event::getInstance()->get($serverId)->last_modified_time;
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), $syncTimestamp);
        $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEventtoUpdate);

        $event = Calendar_Controller_Event::getInstance()->get($event->getId());
        static::assertEquals(2, count($event->exdate), 'no exception created');
        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        static::assertEquals(2, count($exceptions), 'no exception created');

        $exception = $exceptions->find('summary', 'exception1');
        static::assertNotNull($exception, 'no exception created');
        $exception = Calendar_Controller_Event::getInstance()->get($exception->getId());
        static::assertNotNull($exception, 'no exception created');
        static::assertTrue(isset($exception->customfields[$cfCfg->name]), 'copying customfield didnt work');
        static::assertEquals(__METHOD__, $exception->customfields[$cfCfg->name], 'copying customfield didnt work');

        $exception = $exceptions->find('summary', 'exception');
        static::assertNotNull($exception, 'no exception created');
        $exception = Calendar_Controller_Event::getInstance()->get($exception->getId());
        static::assertNotNull($exception, 'we lost an exception');
        static::assertTrue(isset($exception->customfields[$cfCfg->name]), 'we lost a customfield');
        static::assertEquals(__METHOD__, $exception->customfields[$cfCfg->name], 'we lost a customfield');
    }

    public function testAndroidNonOrganizerAttenderMeetingStatus()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createEvent(Calendar_Model_Attender::STATUS_ACCEPTED, true);
        $serverId = $event->getId();

        $scleverAttendee = $event->attendee
            ->filter('status', Calendar_Model_Attender::STATUS_NEEDSACTION)
            ->getFirstRecord();
        $scleverAttendee->status = Calendar_Model_Attender::STATUS_ACCEPTED;
        Calendar_Controller_Event::getInstance()->attenderStatusUpdate($event, $scleverAttendee, $scleverAttendee->status_authkey);

        // non-organizer view
        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_ANDROID), $event->creation_time);

        $syncrotonEventtoCreate = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        self::assertEquals(3, $syncrotonEventtoCreate->meetingStatus, 'meetingStatus should be 3 - '
            . 'This event is a meeting, and the user is not the meeting organizer; the meeting was received from someone else.');
        self::assertEquals(3, $syncrotonEventtoCreate->responseType, 'responseType should be 3 - '
            . 'Accepted. The user has accepted the meeting request.');
        self::assertEquals(0, $syncrotonEventtoCreate->responseRequested);
    }

    /**
     * @return void
     * 1. Termin im Browser erstellt. (Mit Terminort + Teilnehmer).
     * 2. Termin warten bis geladen im Handy.
     * 3. Termin im Browser anpassen (Terminort + Teilnehmer ändern).
     * 4. Termin im Handy anpassen(Summary etc.).
     */
    public function testConcurrentUpdateV2($testMeetingResponse = false)
    {
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now()->subDay(1));
        $syncrotonFolder = $this->testCreateFolder();

        $container = Tinebase_Container::getInstance()->getContainerById($syncrotonFolder->serverId);

        $event = ActiveSync_TestCase::getTestEvent($container, addScleverAttendee: true);
        $event = Calendar_Controller_Event::getInstance()->create($event);

        $serverId = $event->getId();

        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);

        $event->location = 'Test location';

        $updatedEvent = Calendar_Controller_Event::getInstance()->update($event);

        self::assertEquals($event->location, $updatedEvent->location);

        if ($testMeetingResponse) {
            $meetingResponse = $this->_getMeetingResponse($syncrotonFolder->serverId, $serverId, removeInstanceId: true);
            $controller->setAttendeeStatus($meetingResponse);
        } else {
            /* @var Syncroton_Model_Event $syncrotonEvent */
            $syncrotonEvent->subject = 'update on device';
            $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonEvent);
        }

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        self::assertEquals($event->location, $updatedEvent->location);

        if ($testMeetingResponse) {
            $attender = $updatedEvent->attendee->filter('user_id', Tinebase_Core::getUser()->contact_id)->getFirstRecord();
            self::assertEquals(Calendar_Model_Attender::STATUS_TENTATIVE, $attender->status,
                print_r($updatedEvent->toArray(), true));
        } else {
            self::assertEquals('update on device', $updatedEvent->summary);
        }
    }

    public function testConcurrentUpdateMeetingResponse()
    {
        $this->testConcurrentUpdateV2(true);
    }

    /**
     * Test creating an event without an end date (EndTime element missing from XML).
     * This simulates what some ActiveSync clients send for events without a defined end.
     */
    public function testCreateEventWithoutEndTime(): void
    {
        $syncrotonFolder = $this->testCreateFolder();

        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), Tinebase_DateTime::now());

        $now = Tinebase_DateTime::now();
        $thisYear = $now->format('Y');
        $xmlString = '<?xml version="1.0" encoding="utf-8"?>
        <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
        <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">
            <Collections>
                <Collection>
                    <Class>Calendar</Class>
                    <SyncKey>1</SyncKey>
                    <CollectionId>calendar-root</CollectionId>
                    <DeletesAsMoves/>
                    <GetChanges/>
                    <WindowSize>50</WindowSize>
                    <Options>
                        <FilterType>4</FilterType>
                        <AirSyncBase:BodyPreference>
                            <AirSyncBase:Type>1</AirSyncBase:Type>
                        </AirSyncBase:BodyPreference>
                    </Options>
                    <Commands>
                        <Add>
                            <ClientId>1073741901</ClientId>
                            <ApplicationData>
                                <Calendar:Timezone>xP///wAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAoAAAAFAAMAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAMAAAAFAAIAAAAAAAAAxP///w==</Calendar:Timezone>
                                <Calendar:AllDayEvent>0</Calendar:AllDayEvent>
                                <Calendar:BusyStatus>2</Calendar:BusyStatus>
                                <Calendar:DtStamp>' . $now->format('Ymd\THis\Z') . '</Calendar:DtStamp>
                                <Calendar:Subject>No End Time Event</Calendar:Subject>
                                <Calendar:MeetingStatus>0</Calendar:MeetingStatus>
                                <Calendar:OrganizerName>' . Tinebase_Core::getUser()->accountDisplayName . '</Calendar:OrganizerName>
                                <Calendar:OrganizerEmail>' . Tinebase_Core::getUser()->accountEmailAddress . '</Calendar:OrganizerEmail>
                                <Calendar:BusyStatus>2</Calendar:BusyStatus>
                                <Calendar:StartTime>' . $now->format('Ymd') . 'T090000Z</Calendar:StartTime>
                                <Calendar:UID>' . Tinebase_Record_Abstract::generateUID() . '</Calendar:UID>
                                <Calendar:Sensitivity>0</Calendar:Sensitivity>
                                <Body xmlns="uri:AirSyncBase">
                                    <Type>1</Type>
                                    <Data>Event without end time</Data>
                                </Body>
                            </ApplicationData>
                        </Add>
                    </Commands>
                </Collection>
            </Collections>
        </Sync>';

        $xml = new SimpleXMLElement($xmlString);
        $syncrotonEvent = new Syncroton_Model_Event($xml->Collections->Collection->Commands->Add[0]->ApplicationData);

        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonEvent);

        $syncrotonEvent = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);

        $this->assertEquals('No End Time Event', $syncrotonEvent->subject);
        $this->assertTrue($syncrotonEvent->startTime instanceof DateTime);
        $this->assertTrue($syncrotonEvent->endTime instanceof DateTime, 'Event without EndTime should have a valid end time');
    }

    /**
     * a device of protocol version 16.1
     *
     * @return Syncroton_Model_IDevice
     */
    protected function _getDevice161()
    {
        if (! isset($this->objects['devices']['eas161'])) {
            $device = ActiveSync_TestCase::getTestDevice('windowsoutlook15');
            $device->acsversion = '16.1';
            $this->objects['devices']['eas161'] = Syncroton_Registry::getDeviceBackend()->create($device);
        }

        return $this->objects['devices']['eas161'];
    }

    /**
     * @return Calendar_Frontend_ActiveSync
     */
    protected function _getController161()
    {
        return Syncroton_Data_Factory::factory($this->_class, $this->_getDevice161(), Tinebase_DateTime::now());
    }

    protected function _getApplicationData161(string $children): Syncroton_Model_Event
    {
        return new Syncroton_Model_Event(new SimpleXMLElement('<ApplicationData xmlns="uri:AirSync"'
            . ' xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">' . $children . '</ApplicationData>'));
    }

    /**
     * 16.1: Add with ClientUid (UID of the event, no duplicate if the client adds it again), an empty Reminder (no
     * reminder) and the location as airsyncbase:Location
     */
    public function testCreateEntry161()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $controller = $this->_getController161();
        $clientUid = Tinebase_Record_Abstract::generateUID();
        $dtstart = Tinebase_DateTime::now()->addWeek(1)->setTime(10, 0);

        $add = $this->_getApplicationData161('
            <Calendar:ClientUid>' . $clientUid . '</Calendar:ClientUid>
            <Calendar:Subject>eas 16.1</Calendar:Subject>
            <Calendar:StartTime>' . $dtstart->format('Ymd\THis\Z') . '</Calendar:StartTime>
            <Calendar:EndTime>' . $dtstart->getClone()->addHour(1)->format('Ymd\THis\Z') . '</Calendar:EndTime>
            <Calendar:Reminder/>
            <AirSyncBase:Location>
                <AirSyncBase:DisplayName>Room 1</AirSyncBase:DisplayName>
                <AirSyncBase:Latitude>53.5444</AirSyncBase:Latitude>
                <AirSyncBase:Longitude>9.9926</AirSyncBase:Longitude>
            </AirSyncBase:Location>
        ');
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $add);

        $event = Calendar_Controller_Event::getInstance()->get($serverId);
        $this->assertSame($clientUid, $event->uid, 'the ClientUid is the UID of the new event');
        $this->assertSame('Room 1', $event->location);
        $this->assertCount(0, $event->alarms, 'an empty Reminder element: no reminder');
        $this->assertSame($clientUid, $controller->getAddResponseData($syncrotonFolder->serverId, $serverId)->uID,
            'the UID in the response to the Add');

        // the client adds the event again, e.g. it didn't get the response of the Add
        $this->assertSame($serverId, $controller->createEntry($syncrotonFolder->serverId, $add));
        $this->assertCount(1, Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'uid', 'operator' => 'equals', 'value' => $clientUid],
        ])), 'no duplicate');

        // the same ClientUid in another folder: a new event with an own UID
        $otherFolder = $this->testCreateFolder('other folder');
        $otherServerId = $controller->createEntry($otherFolder->serverId, $add);
        $this->assertNotSame($serverId, $otherServerId);
        $otherUid = Calendar_Controller_Event::getInstance()->get($otherServerId)->uid;
        $this->assertNotSame($clientUid, $otherUid);
        $this->assertSame($otherUid, $controller->getAddResponseData($otherFolder->serverId, $otherServerId)->uID,
            'the device learns the UID of the server');
    }

    /**
     * 16.1: elements left out of a change keep their value, also the location ([MS-ASCAL] 3.1.5.3.2) - an empty
     * airsyncbase:Location removes it ([MS-ASAIRS] 2.2.2.28)
     */
    public function testUpdateEntry161Ghosted()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createEvent();
        $event->location = 'Room 1';
        $event->alarms = new Tinebase_Record_RecordSet(Tinebase_Model_Alarm::class, [
            new Tinebase_Model_Alarm(['minutes_before' => 15], true),
        ]);
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $this->assertCount(1, $event->alarms);

        $controller = $this->_getController161();
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(),
            $this->_getApplicationData161('<Calendar:Subject>ghosted</Calendar:Subject>'));

        $collection = new Syncroton_Model_SyncCollection(['collectionId' => $syncrotonFolder->serverId]);
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertSame('ghosted', $updatedEvent->summary);
        $this->assertSame('some text', $updatedEvent->description);
        $this->assertEquals($event->dtstart, $updatedEvent->dtstart);
        $this->assertEquals($event->dtend, $updatedEvent->dtend);
        $this->assertSame(15, $controller->getEntry($collection, $event->getId())->reminder, 'the reminder is kept');
        $this->assertCount(count($event->attendee), $updatedEvent->attendee);
        $this->assertSame('Room 1', $updatedEvent->location, 'the location is ghosted too');

        // an empty Reminder removes the reminder
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $this->_getApplicationData161('
            <Calendar:Reminder/>
            <AirSyncBase:Location><AirSyncBase:DisplayName>Room 2</AirSyncBase:DisplayName></AirSyncBase:Location>
        '));

        // NOTE: the alarm of all attendees stays - it is skipped for the user
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertFalse(isset($controller->getEntry($collection, $event->getId())->reminder), 'no reminder');
        $this->assertSame('Room 2', $updatedEvent->location);
        $this->assertSame('ghosted', $updatedEvent->summary);

        // an empty airsyncbase:Location removes the location (a new Sync: the controller of the last one has its sync
        // time stamp, the changes since then would conflict)
        $this->_getController161()->updateEntry($syncrotonFolder->serverId, $event->getId(),
            $this->_getApplicationData161('<AirSyncBase:Location/>'));
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertEmpty($updatedEvent->location);
        $this->assertSame('ghosted', $updatedEvent->summary);
    }

    /**
     * the location with the coordinates of the event: airsyncbase:Location in 16.1, calendar:Location in 14.1
     */
    public function testGetEntryLocation161()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = ActiveSync_TestCase::getTestEvent();
        $event->location = 'Metaways';
        $event->adr_lat = 53.5444;
        $event->adr_lon = 9.9926;
        $event = Calendar_Controller_Event::getInstance()->create($event);

        $syncrotonEvent = $this->_getController161()->getEntry(new Syncroton_Model_SyncCollection([
            'collectionId' => $syncrotonFolder->serverId,
        ]), $event->getId());

        $this->assertInstanceOf(Syncroton_Model_Location::class, $syncrotonEvent->airSyncBaseLocation);
        $this->assertSame('Metaways', $syncrotonEvent->airSyncBaseLocation->displayName);
        $this->assertEqualsWithDelta(53.5444, $syncrotonEvent->airSyncBaseLocation->latitude, 0.0001);
        $this->assertEqualsWithDelta(9.9926, $syncrotonEvent->airSyncBaseLocation->longitude, 0.0001);

        foreach (['16.1' => 'AirSyncBase:Location/AirSyncBase:Latitude', '14.1' => 'Calendar:Location'] as $version => $query) {
            $device = clone $this->_getDevice161();
            $device->acsversion = $version;

            $dom = (new DOMImplementation())->createDocument('uri:AirSync', 'Sync');
            $appData = $dom->documentElement->appendChild($dom->createElementNS('uri:AirSync', 'ApplicationData'));
            $syncrotonEvent->appendXML($appData, $device);
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('AirSync', 'uri:AirSync');
            $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
            $xpath->registerNamespace('Calendar', 'uri:Calendar');

            $this->assertSame(1, $xpath->query('//AirSync:ApplicationData/' . $query)->length, $version . ': ' . $dom->saveXML());
            $this->assertSame(0, $xpath->query('//AirSync:ApplicationData/'
                . ($version === '14.1' ? 'AirSyncBase:Location' : 'Calendar:Location'))->length, $version);
        }
    }

    protected function _createDailySeries(): Calendar_Model_Event
    {
        $event = ActiveSync_TestCase::getTestEvent();
        $event->summary = 'daily';
        $event->description = 'series text';
        $event->dtstart = new Tinebase_DateTime('2026-12-07 09:00:00');
        $event->dtend = new Tinebase_DateTime('2026-12-07 10:00:00');
        $event->rrule = 'FREQ=DAILY;INTERVAL=1;COUNT=5';

        return Calendar_Controller_Event::getInstance()->create($event);
    }

    /**
     * 16.1: Change of one occurrence of a series (Sync Change with InstanceId)
     */
    public function testUpdateInstance161()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createDailySeries();
        $controller = $this->_getController161();
        $utc = new DateTimeZone('UTC');

        $controller->updateInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-08 09:00:00', $utc),
            $this->_getApplicationData161('
                <Calendar:Subject>moved</Calendar:Subject>
                <Calendar:StartTime>20261208T100000Z</Calendar:StartTime>
                <Calendar:EndTime>20261208T110000Z</Calendar:EndTime>
            '));

        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertCount(1, $exceptions);
        $exception = $exceptions->getFirstRecord();
        $this->assertSame('moved', $exception->summary);
        $this->assertSame('series text', $exception->description, 'ghosted: the text of the series');
        $this->assertSame('2026-12-08 10:00:00', $exception->dtstart->toString());
        $this->assertSame('2026-12-08 09:00:00', $exception->getOriginalDtStart()->toString());
        $this->assertSame('daily', Calendar_Controller_Event::getInstance()->get($event->getId())->summary);

        // the occurrence has an exception already
        $controller->updateInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-08 09:00:00', $utc),
            $this->_getApplicationData161('<Calendar:Subject>moved again</Calendar:Subject>'));
        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertCount(1, $exceptions);
        $this->assertSame('moved again', $exceptions->getFirstRecord()->summary);
        $this->assertSame('2026-12-08 10:00:00', $exceptions->getFirstRecord()->dtstart->toString());

        // the first occurrence (the series itself)
        $controller->updateInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-07 09:00:00', $utc),
            $this->_getApplicationData161('<Calendar:Subject>first</Calendar:Subject>'));
        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($event);
        $this->assertCount(2, $exceptions);
        $this->assertSame('first', $exceptions->find('summary', 'first')->summary);
        $this->assertSame('2026-12-07 09:00:00', $exceptions->find('summary', 'first')->dtstart->toString());
        $this->assertSame('daily', Calendar_Controller_Event::getInstance()->get($event->getId())->summary);

        $this->expectException(Syncroton_Exception_NotFound::class);
        $controller->updateInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-07 09:30:00', $utc),
            $this->_getApplicationData161('<Calendar:Subject>no occurrence</Calendar:Subject>'));
    }

    /**
     * 16.1: Delete of one occurrence of a series (Sync Delete with InstanceId)
     */
    public function testDeleteInstance161()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createDailySeries();
        $controller = $this->_getController161();
        $utc = new DateTimeZone('UTC');

        $controller->deleteInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-09 09:00:00', $utc));
        // deleted already
        $controller->deleteInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-09 09:00:00', $utc));

        // an occurrence with an exception
        $controller->updateInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-10 09:00:00', $utc),
            $this->_getApplicationData161('<Calendar:Subject>exception</Calendar:Subject>'));
        $this->assertCount(1, Calendar_Controller_Event::getInstance()->getRecurExceptions($event));
        $controller->deleteInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-10 09:00:00', $utc));

        $this->assertCount(0, Calendar_Controller_Event::getInstance()->getRecurExceptions($event));
        $exdates = array_map(function ($exdate) {
            return $exdate->toString();
        }, (array) Calendar_Controller_Event::getInstance()->get($event->getId())->exdate);
        sort($exdates);
        $this->assertSame(['2026-12-09 09:00:00', '2026-12-10 09:00:00'], $exdates);

        $this->expectException(Syncroton_Exception_NotFound::class);
        $controller->deleteInstance($syncrotonFolder->serverId, $event->getId(), new DateTime('2026-12-09 09:30:00', $utc));
    }

    /**
     * 16.1: MeetingResponse - no mail to the organizer without SendResponse, a proposed time is sent to the organizer
     * (iMIP COUNTER)
     */
    public function testMeetingResponse161()
    {
        // notifications need a sender address - without smtp config (e.g. CI on GitHub) none are sent
        $this->_setMailDomainIfEmpty();

        $syncrotonFolder = $this->testCreateFolder();
        $sclever = Tinebase_User::getInstance()->getFullUserByLoginName('sclever');
        $event = ActiveSync_TestCase::getTestEvent(null, Calendar_Model_Attender::STATUS_NEEDSACTION, true);
        $event->organizer = $sclever->contact_id;
        $event = Calendar_Controller_Event::getInstance()->create($event);
        $controller = $this->_getController161();

        $response = function (int $userResponse, string $children) use ($syncrotonFolder, $event) {
            return new Syncroton_Model_MeetingResponse(new SimpleXMLElement('
                <Request xmlns="uri:MeetingResponse" xmlns:AirSyncBase="uri:AirSyncBase">
                    <UserResponse>' . $userResponse . '</UserResponse>
                    <CollectionId>' . $syncrotonFolder->serverId . '</CollectionId>
                    <RequestId>' . $event->getId() . '</RequestId>
                    ' . $children . '
                </Request>
            '));
        };
        $mailsToOrganizer = function () use ($sclever) {
            return array_values(array_filter(self::getMessages(), function (Zend_Mail $mail) use ($sclever) {
                return in_array($sclever->accountEmailAddress, $mail->getRecipients());
            }));
        };

        self::flushMailer();
        $controller->setAttendeeStatus($response(Syncroton_Model_MeetingResponse::RESPONSE_ACCEPTED, ''));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, Calendar_Model_Attender::getOwnAttender(
            Calendar_Controller_Event::getInstance()->get($event->getId())->attendee)->status);
        $this->assertCount(0, $mailsToOrganizer(), 'no SendResponse: no mail');

        self::flushMailer();
        $controller->setAttendeeStatus($response(Syncroton_Model_MeetingResponse::RESPONSE_TENTATIVE, '
            <SendResponse>
                <AirSyncBase:Body><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:Data>later?</AirSyncBase:Data></AirSyncBase:Body>
                <ProposedStartTime>' . $event->dtstart->getClone()->addHour(2)->format('Ymd\THis\Z') . '</ProposedStartTime>
                <ProposedEndTime>' . $event->dtend->getClone()->addHour(2)->format('Ymd\THis\Z') . '</ProposedEndTime>
            </SendResponse>
        '));
        $this->assertSame(Calendar_Model_Attender::STATUS_TENTATIVE, Calendar_Model_Attender::getOwnAttender(
            Calendar_Controller_Event::getInstance()->get($event->getId())->attendee)->status);

        $counter = array_filter($mailsToOrganizer(), function (Zend_Mail $mail) {
            foreach ($mail->getParts() as $part) {
                if (strpos((string) $part->type, 'method=COUNTER') !== false
                        || strpos((string) $part->getRawContent(), 'METHOD:COUNTER') !== false) {
                    return true;
                }
            }
            return false;
        });
        $this->assertCount(1, $counter, 'the proposed time is sent to the organizer');
        $this->assertStringContainsString('DTSTART;TZID=Europe/Berlin:' . $event->dtstart->getClone()->addHour(2)
            ->setTimezone('Europe/Berlin')->format('Ymd\THis'),
            implode('', array_map(function ($part) {
                return (string) $part->getRawContent();
            }, current($counter)->getParts())));
    }

    /**
     * an event with location and reminder for the tests of the Supported element
     */
    protected function _createEventWithLocationAndReminder(): Calendar_Model_Event
    {
        $event = $this->_createEvent();
        $event->location = 'Room 1';
        $event->alarms = new Tinebase_Record_RecordSet(Tinebase_Model_Alarm::class, [
            new Tinebase_Model_Alarm(['minutes_before' => 15], true),
        ]);

        return Calendar_Controller_Event::getInstance()->update($event);
    }

    /**
     * 16.1 with the Supported element of the client ([MS-ASCMD] 2.2.3.179): the listed elements left out of a change are
     * deleted, the others keep their value
     */
    public function testUpdateEntry161Supported()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $collection = new Syncroton_Model_SyncCollection(['collectionId' => $syncrotonFolder->serverId]);
        $event = $this->_createEventWithLocationAndReminder();
        $controller = $this->_getController161();

        $controller->setSupported($syncrotonFolder->serverId, ['body']);
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(),
            $this->_getApplicationData161('<Calendar:Subject>supported</Calendar:Subject>'));

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertSame('supported', $updatedEvent->summary);
        $this->assertEmpty($updatedEvent->description, 'listed: deleted');
        $this->assertSame('Room 1', $updatedEvent->location, 'not listed: ghosted');
        $this->assertSame(15, $controller->getEntry($collection, $event->getId())->reminder, 'not listed: ghosted');

        // the location of 16.x is airsyncbase:Location (a new Sync, with a new sync time stamp)
        $controller = $this->_getController161();
        $controller->setSupported($syncrotonFolder->serverId, ['airSyncBaseLocation']);
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(),
            $this->_getApplicationData161('<Calendar:Subject>supported location</Calendar:Subject>'));

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertSame('supported location', $updatedEvent->summary);
        $this->assertEmpty($updatedEvent->location, 'listed: deleted');
        $this->assertSame(15, $controller->getEntry($collection, $event->getId())->reminder);
    }

    /**
     * up to 14.1: with a Supported element the elements it doesn't list are ghosted - never the location ([MS-ASCAL]
     * 2.2.2.27); without Supported element no element is ghosted
     */
    public function testUpdateEntry141Supported()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $collection = new Syncroton_Model_SyncCollection(['collectionId' => $syncrotonFolder->serverId]);
        $event = $this->_createEventWithLocationAndReminder();
        $device = ActiveSync_TestCase::getTestDevice('windowsoutlook15');
        $device->acsversion = '14.1';
        $device = Syncroton_Registry::getDeviceBackend()->create($device);
        $controller = Syncroton_Data_Factory::factory($this->_class, $device, Tinebase_DateTime::now());
        $change = function (string $subject) use ($event) {
            // up to 14.1 clients send all elements they don't ghost - without a Supported element a missing sensitivity
            // would clear the class
            return new Syncroton_Model_Event([
                'subject'     => $subject,
                'startTime'   => $event->dtstart,
                'endTime'     => $event->dtend,
                'sensitivity' => 0,
            ]);
        };

        $controller->setSupported($syncrotonFolder->serverId, ['subject', 'startTime', 'endTime', 'body']);
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $change('supported 14.1'));

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertSame('supported 14.1', $updatedEvent->summary);
        $this->assertEmpty($updatedEvent->description, 'listed: deleted');
        $this->assertEmpty($updatedEvent->location, 'the location is never ghosted');
        $this->assertSame(15, $controller->getEntry($collection, $event->getId())->reminder, 'not listed: ghosted');

        // a new Sync, with a new sync time stamp
        $controller = Syncroton_Data_Factory::factory($this->_class, $device, Tinebase_DateTime::now());
        $controller->setSupported($syncrotonFolder->serverId, null);
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $change('without Supported'));

        $this->assertFalse(isset($controller->getEntry($collection, $event->getId())->reminder),
            'without Supported element: deleted');
    }
    protected function _getAttachmentAdd161(string $clientId, string $name, string $content): string
    {
        return '<AirSyncBase:Add>
                <AirSyncBase:ClientId>' . $clientId . '</AirSyncBase:ClientId>
                <AirSyncBase:DisplayName>' . $name . '</AirSyncBase:DisplayName>
                <AirSyncBase:Method>1</AirSyncBase:Method>
                <AirSyncBase:ContentType>text/plain</AirSyncBase:ContentType>
                <AirSyncBase:Content>' . $content . '</AirSyncBase:Content>
            </AirSyncBase:Add>';
    }

    protected function _getAttachmentDelete161(string $fileReference): string
    {
        return '<AirSyncBase:Delete><AirSyncBase:FileReference>' . $fileReference
            . '</AirSyncBase:FileReference></AirSyncBase:Delete>';
    }

    /**
     * the FileReferences of the response by ClientId
     */
    protected function _getFileReferencesOfResponse(?Syncroton_Model_Event $response): array
    {
        $this->assertInstanceOf(Syncroton_Model_Event::class, $response);
        $fileReferences = [];
        foreach ($response->attachments as $attachment) {
            $fileReferences[$attachment->clientId] = $attachment->fileReference;
        }

        return $fileReferences;
    }

    /**
     * the client fetches the attachment with ItemOperations / GetAttachment of the store Mailbox: the mail frontend
     * passes it on to the calendar frontend
     */
    protected function _fetchAttachment(string $fileReference): string
    {
        $mailFrontend = new Felamimail_Frontend_ActiveSync($this->_getDevice161(), Tinebase_DateTime::now());

        return stream_get_contents($mailFrontend->getFileReference($fileReference)->data);
    }

    protected function _getAttachmentNames(string $eventId): array
    {
        return array_values(Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments(
            Calendar_Controller_Event::getInstance()->get($eventId))->name);
    }

    /**
     * 16.1: the client adds attachments with an Add / Change (airsyncbase:Attachments/Add) and gets their
     * FileReferences in the response, fetches them, gets them with the event and removes them (Delete)
     */
    public function testAttachments161()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $collection = new Syncroton_Model_SyncCollection(['collectionId' => $syncrotonFolder->serverId]);
        $dtstart = Tinebase_DateTime::now()->addWeek(1)->setTime(10, 0);

        $controller = $this->_getController161();
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $this->_getApplicationData161('
            <Calendar:Subject>with attachments</Calendar:Subject>
            <Calendar:StartTime>' . $dtstart->format('Ymd\THis\Z') . '</Calendar:StartTime>
            <Calendar:EndTime>' . $dtstart->getClone()->addHour(1)->format('Ymd\THis\Z') . '</Calendar:EndTime>
            <AirSyncBase:Attachments>' . $this->_getAttachmentAdd161('client-1', 'agenda.txt', 'the agenda')
            . '</AirSyncBase:Attachments>'));

        $this->assertSame(['agenda.txt'], $this->_getAttachmentNames($serverId));
        $addResponse = $controller->getAddResponseData($syncrotonFolder->serverId, $serverId);
        $this->assertNotEmpty($addResponse->uID);
        $fileReferences = $this->_getFileReferencesOfResponse($addResponse);
        $this->assertSame(['client-1'], array_keys($fileReferences));
        $this->assertStringStartsWith(Calendar_Frontend_ActiveSync::FILE_REFERENCE_PREFIX . $serverId,
            $fileReferences['client-1']);
        $this->assertSame('the agenda', $this->_fetchAttachment($fileReferences['client-1']));

        // an attachment with the same name gets a new name
        $controller = $this->_getController161();
        $controller->updateEntry($syncrotonFolder->serverId, $serverId, $this->_getApplicationData161(
            '<AirSyncBase:Attachments>' . $this->_getAttachmentAdd161('client-2', 'agenda.txt', 'another agenda')
            . '</AirSyncBase:Attachments>'));
        $this->assertSame(['agenda (2).txt', 'agenda.txt'], $this->_getAttachmentNames($serverId));
        $changeResponse = $this->_getFileReferencesOfResponse(
            $controller->getChangeResponseData($syncrotonFolder->serverId, $serverId));
        $this->assertSame(['client-2'], array_keys($changeResponse));
        $this->assertSame('another agenda', $this->_fetchAttachment($changeResponse['client-2']));
        $this->assertSame('with attachments', Calendar_Controller_Event::getInstance()->get($serverId)->summary,
            'ghosted');

        // the attachments of the event in the Sync (16.1)
        $syncrotonEvent = $this->_getController161()->getEntry($collection, $serverId);
        $this->assertCount(2, $syncrotonEvent->attachments);
        $attachment = array_values(array_filter($syncrotonEvent->attachments,
            fn(Syncroton_Model_EmailAttachment $attachment) => $attachment->displayName === 'agenda.txt'))[0];
        $this->assertSame($fileReferences['client-1'], $attachment->fileReference);
        $this->assertEquals(strlen('the agenda'), $attachment->estimatedDataSize);
        $this->assertEquals(1, $attachment->method);

        // the client removes the first attachment
        $controller = $this->_getController161();
        $controller->updateEntry($syncrotonFolder->serverId, $serverId, $this->_getApplicationData161(
            '<AirSyncBase:Attachments>' . $this->_getAttachmentDelete161($fileReferences['client-1'])
            . '</AirSyncBase:Attachments>'));
        $this->assertSame(['agenda (2).txt'], $this->_getAttachmentNames($serverId));
        $this->assertNull($controller->getChangeResponseData($syncrotonFolder->serverId, $serverId),
            'no attachment added');

        $this->expectException(Syncroton_Exception_NotFound::class);
        $this->_fetchAttachment($fileReferences['client-1']);
    }

    /**
     * 16.1: attachments of an occurrence (Change with InstanceId): the exception gets them, the series keeps its own
     */
    public function testAttachmentsOfOccurrence161()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $collection = new Syncroton_Model_SyncCollection(['collectionId' => $syncrotonFolder->serverId]);
        $event = $this->_createDailySeries();
        $instanceId = new DateTime('2026-12-08 09:00:00', new DateTimeZone('UTC'));

        $this->_getController161()->updateEntry($syncrotonFolder->serverId, $event->getId(),
            $this->_getApplicationData161('<AirSyncBase:Attachments>'
                . $this->_getAttachmentAdd161('client-1', 'series.txt', 'of the series') . '</AirSyncBase:Attachments>'));

        $controller = $this->_getController161();
        $controller->updateInstance($syncrotonFolder->serverId, $event->getId(), $instanceId,
            $this->_getApplicationData161('<Calendar:Subject>moved</Calendar:Subject><AirSyncBase:Attachments>'
                . $this->_getAttachmentAdd161('client-2', 'minutes.txt', 'of the occurrence')
                . '</AirSyncBase:Attachments>'));

        $exception = Calendar_Controller_Event::getInstance()->getRecurExceptions($event)->getFirstRecord();
        $this->assertSame('moved', $exception->summary);
        $this->assertSame(['minutes.txt', 'series.txt'], $this->_getAttachmentNames($exception->getId()),
            'the new exception has the attachments of the series too');
        $this->assertSame(['series.txt'], $this->_getAttachmentNames($event->getId()));

        $this->assertNull($controller->getChangeResponseData($syncrotonFolder->serverId, $event->getId()),
            'nothing added to the series');
        $fileReferences = $this->_getFileReferencesOfResponse(
            $controller->getChangeResponseData($syncrotonFolder->serverId, $event->getId(), $instanceId));
        $this->assertSame(['client-2'], array_keys($fileReferences));
        $this->assertStringStartsWith(Calendar_Frontend_ActiveSync::FILE_REFERENCE_PREFIX . $exception->getId(),
            $fileReferences['client-2']);
        $this->assertSame('of the occurrence', $this->_fetchAttachment($fileReferences['client-2']));

        // the Sync of the series: the exception with its own attachments
        $syncrotonEvent = $this->_getController161()->getEntry($collection, $event->getId());
        $this->assertCount(1, $syncrotonEvent->attachments);
        $this->assertCount(1, $syncrotonEvent->exceptions);
        $exceptionAttachments = [];
        foreach ($syncrotonEvent->exceptions[0]->attachments as $attachment) {
            $exceptionAttachments[$attachment->displayName] = $attachment->fileReference;
        }
        $this->assertSame(['minutes.txt', 'series.txt'], array_keys($exceptionAttachments));
        $this->assertSame('of the series', $this->_fetchAttachment($exceptionAttachments['series.txt']));

        // the client removes the attachment of the series from the occurrence
        $this->_getController161()->updateInstance($syncrotonFolder->serverId, $event->getId(), $instanceId,
            $this->_getApplicationData161('<AirSyncBase:Attachments>'
                . $this->_getAttachmentDelete161($exceptionAttachments['series.txt']) . '</AirSyncBase:Attachments>'));
        $this->assertSame(['minutes.txt'], $this->_getAttachmentNames($exception->getId()));
        $this->assertSame(['series.txt'], $this->_getAttachmentNames($event->getId()));
    }

    /**
     * the attachments of an event the user can't read can't be fetched, also with a valid FileReference
     */
    public function testFetchAttachmentWithoutReadGrant()
    {
        $syncrotonFolder = $this->testCreateFolder();
        $event = $this->_createEvent();
        $controller = $this->_getController161();
        $controller->updateEntry($syncrotonFolder->serverId, $event->getId(), $this->_getApplicationData161(
            '<AirSyncBase:Attachments>' . $this->_getAttachmentAdd161('client-1', 'secret.txt', 'secret')
            . '</AirSyncBase:Attachments>'));
        $fileReference = $this->_getFileReferencesOfResponse(
            $controller->getChangeResponseData($syncrotonFolder->serverId, $event->getId()))['client-1'];
        $this->assertSame('secret', $this->_fetchAttachment($fileReference));

        Tinebase_Core::setUser($this->_personas['sclever']);
        $this->assertFalse(Tinebase_Core::getUser()->hasGrant($event->container_id, Tinebase_Model_Grants::GRANT_READ),
            'precondition: sclever can\'t read the calendar of the test user');

        try {
            $this->_fetchAttachment($fileReference);
            $this->fail('sclever fetched the attachment');
        } catch (Syncroton_Exception_NotFound) {
        }

        // an invalid FileReference
        Tinebase_Core::setUser($this->_originalTestUser);
        $this->expectException(Syncroton_Exception_NotFound::class);
        $this->_fetchAttachment(Calendar_Frontend_ActiveSync::FILE_REFERENCE_PREFIX . $event->getId());
    }
}
