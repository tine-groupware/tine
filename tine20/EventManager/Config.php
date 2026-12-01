<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     EventManager
 * @subpackage  Config
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2020-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * EventManager config class
 *
 * @package     EventManager
 * @subpackage  Config
 *
 */
class EventManager_Config extends Tinebase_Config_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<EventManager_Config> */
    use Tinebase_Controller_SingletonTrait;

    public const APP_NAME = 'EventManager';
    public const LANGUAGES_AVAILABLE = 'languagesAvailable';
    public const EVENT_TYPE = 'eventType';
    public const EVENT_STATUS = 'eventStatus';
    public const REGISTRATION_FUNCTION = 'registrationFunction';
    public const REGISTRATION_SOURCE = 'registrationSource';
    public const REGISTRATION_STATUS = 'registrationStatus';
    public const REGISTRATION_WAITING_LIST = 'registrationWaitingList';
    public const APPOINTMENT_STATUS = 'appointmentStatus';
    public const OPTION_LEVEL = 'optionLevel';
    public const DISPLAY_TYPE = 'displayType';
    public const OPTION_REQUIRED_TYPE = 'optionRequiredType';
    public const RULE_TYPE = 'ruleType';
    public const CRITERIA_TYPE = 'criteriaType';
    public const DEFAULT_CONTACT_EVENT_CONTAINER = 'defaultContactEventContainer';
    public const DEFAULT_CALENDAR_EVENT_CONTAINER = 'defaultCalendarEventContainer';
    public const ALLOWED_FILE_TYPE = 'allowedFileType';

    public const EVENT_FOLDER_FILEMANAGER_PATH = 'eventFolderFileManagerPath';
    public const JWT_SECRET = 'jwtSecret';
    public const JWT_TTL = 'jwtTtl';
    public const PARENT_CONSENT_EXPIRY_DAYS = 'parentConsentExpiryDays';
    public const EVENT_REGISTER_OTHERS = 'eventRegisterOthers';
    /**
     * EVENT_REGISTER_OTHERS: the registrant may register anyone
     */
    public const REGISTER_OTHERS_ANYONE = '1';
    /**
     * EVENT_REGISTER_OTHERS: the registrant may register themselves only
     */
    public const REGISTER_OTHERS_ONLY_THEMSELVES = '2';
    /**
     * EVENT_REGISTER_OTHERS: the registrant registers their dependants (e.g. a parent the children) - the
     * participant is registered on behalf and becomes a dependant of the registrant
     */
    public const REGISTER_OTHERS_DEPENDANTS = '3';
    public const EVENT_PASTORAL_URL = 'eventPastoralUrl';

    public const EVENT_SHARED_CONTAINER_NAME = 'eventSharedContainerName';
    public const EVENT_NOTIFICATION_EMAIL = 'eventNotificationEmail';
    public const EVENT_NOTIFICATION_NAME = 'eventNotificationName';
    public const EVENT_TEMPLATES_CONTAINER_NAME = 'eventTemplatesContainerName';
    public const GUARDIAN_REQUIRED_AGE = 'guardianRequiredAge';
    public const REGISTRATION_COMMUNICATION_PREFERENCE = 'eventCommunicationPreference';



    /**
     * (non-PHPdoc)
     * @see tine20/Tinebase/Config/Abstract::$_appName
     */
    protected $_appName = self::APP_NAME;

    /**
     * (non-PHPdoc)
     * @see tine20/Tinebase/Config/Definition::$_properties
     */
    protected static $_properties = [
        self::EVENT_TYPE => [
            self::LABEL                 => 'Type', //_('Type')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR              => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Main Event'], //_('Main Event')
                    ['id' => 2,      'value' => 'Workshop'], //_('Workshop')
                    ['id' => 3,      'value' => 'Project Event'], //_('Project Event')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::EVENT_STATUS => [
            self::LABEL                 => 'Status', //_('Status')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Active'], //_('Active')
                    ['id' => 2,      'value' => 'Draft'], //_('Draft')
                    ['id' => 3,      'value' => 'Completed'], //_('Completed')
                    ['id' => 4,      'value' => 'Canceled'], //_('Canceled')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::REGISTRATION_FUNCTION => [
            self::LABEL                 => 'Function', //_('Function')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Participant'], //_('Participant')
                    ['id' => 2,      'value' => 'Chair'], //_('Chair')
                    ['id' => 3,      'value' => 'Speaker'], //_('Speaker')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::REGISTRATION_SOURCE => [
            self::LABEL                 => 'Source', //_('Source')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Online'], //_('Online')
                    ['id' => 2,      'value' => 'Manually'], //_('Manually')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::REGISTRATION_STATUS => [
            self::LABEL                 => 'Status', //_('Status')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Confirmed'], //_('Confirmed')
                    ['id' => 2,      'value' => 'Waiting list'], //_('Waiting list')
                    ['id' => 3,      'value' => 'Cancelled'], //_('Cancelled')
                    ['id' => 4,      'value' => 'Awaiting parent consent'], //_('Awaiting parent consent')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::REGISTRATION_WAITING_LIST => [
            self::LABEL                 => 'Reason Waiting List', //_('Reason Waiting List')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Capacity exceeded'], //_('Capacity exceeded')
                    ['id' => 2,      'value' => 'Registration deadline passed'], //_('Registration deadline passed')
                    ['id' => 3,      'value' => 'Other'], //_('Other')
                ],
                self::DEFAULT_STR => 3
            ]
        ],
        self::APPOINTMENT_STATUS => [
            self::LABEL                 => 'Status', //_('Status')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Confirmed'], //_('Confirmed')
                    ['id' => 2,      'value' => 'Rescheduled'], //_('Rescheduled')
                    ['id' => 3,      'value' => 'Cancelled'], //_('Cancelled')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::OPTION_LEVEL => [
            self::LABEL                 => 'Level', //_('Level')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Level 1'], //_('Level 1')
                    ['id' => 2,      'value' => 'Level 2'], //_('Level 2')
                    ['id' => 3,      'value' => 'Level 3'], //_('Level 3')
                    ['id' => 4,      'value' => 'Level 4'], //_('Level 4')
                    ['id' => 5,      'value' => 'Level 5'], //_('Level 5')
                    ['id' => 6,      'value' => 'Level 6'], //_('Level 6')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::OPTION_REQUIRED_TYPE => [
            self::LABEL                 => 'Option Required Type', //_('Option Required Type')
            self::DESCRIPTION           => 'List of all option required type available',
                                        //_('List of all option required type available')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => 1, 'value' => 'Yes'], //_('Yes')
                    ['id' => 2, 'value' => 'No'], //_('No')
                    ['id' => 3, 'value' => 'If'], //_('If')
                ],
                self::DEFAULT_STR => 1
            ],
        ],
        self::DISPLAY_TYPE => [
            self::LABEL                 => 'Display Type', //_('Display Type')
            self::DESCRIPTION           => 'List of all display type available',
                                        //_('List of all display type available')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => 1, 'value' => 'Always'], //_('Always')
                    ['id' => 2, 'value' => 'If'], //_('If')
                ],
                self::DEFAULT_STR => 1
            ],
        ],
        self::RULE_TYPE => [
            self::LABEL                 => 'Rule Type', //_('Rule Type')
            self::DESCRIPTION           => 'List of all rule type available', //_('List of all rule type available')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => 1, 'value' => 'One or more conditions are fulfilled'],
                                        //_('One or more conditions are fulfilled')
                    ['id' => 2, 'value' => 'All conditions are fulfilled'],
                                        //_('All conditions are fulfilled')
                ],
                self::DEFAULT_STR => 1
            ],
        ],
        self::CRITERIA_TYPE => [
            self::LABEL                 => 'Criteria Type', //_('Criteria Type')
            self::DESCRIPTION           => 'List of all criteria type available',
                                        //_('List of all criteria type available')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => 1, 'value' => 'Yes'], //_('Yes')
                    ['id' => 2, 'value' => 'No'], //_('No')
                    ['id' => 3, 'value' => 'is'], //_('is')
                    ['id' => 4, 'value' => 'is not'], //_('is not')
                    ['id' => 5, 'value' => 'greater or equal to'], //_('greater or equal to')
                    ['id' => 6, 'value' => 'smaller than'], //_('smaller than')
                ],
                self::DEFAULT_STR => 1
            ],
        ],
        self::DEFAULT_CONTACT_EVENT_CONTAINER => [
            self::LABEL                 => 'Default Container for Contacts of an Event',
                                        //_('Default Container for Contacts of an Event')
            self::DESCRIPTION           => 'The container where new contacts are created.',
                                        //_('The container where new contacts are created.')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
        ],
        self::DEFAULT_CALENDAR_EVENT_CONTAINER => [
            self::LABEL                 => 'Default Calendar for Events',
                                        //_('Default Calendar for Events')
            self::DESCRIPTION           => 'The shared calendar where the calendar events of the events are created.',
                                        //_('The shared calendar where the calendar events of the events are created.')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
        ],
        self::ALLOWED_FILE_TYPE => [
            self::LABEL                 => 'Allowed file type', //_('Allowed file type')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => self::TYPE_ARRAY,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                '.pdf', '.doc' ,'.docx', '.png', '.jpeg', '.txt', '.html', '.htm', '.jpg', '.csv', '.xlsx', '.xls'
            ],
        ],
        self::EVENT_FOLDER_FILEMANAGER_PATH => [
            self::LABEL                 => 'Event Folder FileManager Path', //_('Event Folder FileManager Path')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
        ],
        self::JWT_SECRET => [
            self::LABEL                 => 'EventManager registration secret string',
                                        //_('EventManager registration secret string')
            self::DESCRIPTION           =>
                'The EventManager JWT secret string',
            //_('The EventManager JWT secret string')
            self::TYPE                  => self::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => false,
            self::SETBYADMINMODULE      => false,
            self::SETBYSETUPMODULE      => true,
            self::RANDOMIZEIFEMPTY      => true,
        ],
        self::EVENT_REGISTER_OTHERS => [
            self::LABEL                 => 'Registrants are allowed to register',
            //_('Registrants are allowed to register')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR              => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Anyone'], //_('Anyone')
                    ['id' => 2,      'value' => 'Only themselves'], //_('Only themselves')
                    ['id' => 3,      'value' => 'Dependants'], //_('Dependants')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
        self::EVENT_PASTORAL_URL => [
            self::LABEL                 => 'Pastoral Erzbistum Hamburg URL to events',
            //_('Pastoral Erzbistum Hamburg URL to events')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
        ],
        self::LANGUAGES_AVAILABLE => [
            self::LABEL                 => 'Available Languages', //_('Available Languages')
            self::DESCRIPTION           => 'List of the languages in which multilingual texts are available.',
            //_('List of the languages in which multilingual texts are available.')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            'localeTranslationList'     => 'Language',
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => 'de', 'value' => 'German'],
                    ['id' => 'en', 'value' => 'English'],
                ],
                self::DEFAULT_STR           => 'de',
            ],
        ],
        self::EVENT_SHARED_CONTAINER_NAME => [
            self::LABEL                 => 'EVENT SHARED CONTAINER NAME',
            //_('EVENT SHARED CONTAINER NAME')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => 'Allg. Veranstaltungen',
        ],
        self::EVENT_NOTIFICATION_EMAIL => [
            self::LABEL                 => 'Sender email for the notification emails',
            //_('Sender email for the notification emails')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => self::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
        ],
        self::EVENT_NOTIFICATION_NAME => [
            self::LABEL                 => 'Sender name for the notification emails',
            //_('Sender name for the notification emails')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => self::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
        ],
        self::EVENT_TEMPLATES_CONTAINER_NAME => [
            self::LABEL                 => 'EVENT_TEMPLATES_CONTAINER_NAME',
            //_('EVENT_TEMPLATES_CONTAINER_NAME')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_STRING,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => 'Vorlagen',
        ],
        self::JWT_TTL => [
            self::LABEL                 => 'Lifetime of public links (seconds)',
            //_('Lifetime of public links (seconds)')
            self::DESCRIPTION           =>
                'Validity of the links in the emails of the public registration, in seconds',
            //_('Validity of the links in the emails of the public registration, in seconds')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_INT,
            self::CLIENTREGISTRYINCLUDE => false,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => 3600,
        ],
        self::PARENT_CONSENT_EXPIRY_DAYS => [
            self::LABEL                 => 'Days to wait for the parent consent',
            //_('Days to wait for the parent consent')
            self::DESCRIPTION           =>
                'Registrations awaiting the parent consent are deleted after this number of days',
            //_('Registrations awaiting the parent consent are deleted after this number of days')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_INT,
            self::CLIENTREGISTRYINCLUDE => false,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => 14,
        ],
        self::GUARDIAN_REQUIRED_AGE => [
            self::LABEL                 => 'Guardian required age',
            //_('Guardian required age')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                  => Tinebase_Config_Abstract::TYPE_INT,
            self::CLIENTREGISTRYINCLUDE => false,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => 16,
        ],
        self::REGISTRATION_COMMUNICATION_PREFERENCE => [
            self::LABEL                 => 'Communication Preference', //_('Communication Preference')
            self::DESCRIPTION           => '', //_('')
            self::TYPE                 => Tinebase_Config_Abstract::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR               => [
                self::RECORDS  => [
                    ['id' => 1,      'value' => 'Participant E-mail'], //_('Participant E-mail')
                    ['id' => 2,      'value' => 'Registrant E-mail'], //_('Registrant E-mail')
                    ['id' => 3,      'value' => 'Participant E-mail, Registrant E-mail in CC'],
                    //_('Participant E-mail, Registrant E-mail in CC')
                ],
                self::DEFAULT_STR => 1
            ]
        ],
    ];

    /**
     * (non-PHPdoc)
     * @see tine20/Tinebase/Config/Abstract::getProperties()
     */
    public static function getProperties()
    {
        return self::$_properties;
    }
}
