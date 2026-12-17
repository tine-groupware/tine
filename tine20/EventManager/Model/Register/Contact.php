<?php declare(strict_types=1);
/**
 * class to hold Participant and Registrant Contact data
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * class to hold Participant and Registrant Contact data
 *
 * @package     EventManager
 */
class EventManager_Model_Register_Contact extends Addressbook_Model_Contact
{
    public const MODEL_NAME_PART    = 'Register_Contact';
    public const TABLE_NAME         = 'eventmanager_register_contact';

    public const FLD_REGISTRATION_ID = 'registration_id';
    public const FLD_REGISTRATION_TYPE = 'registration_type';
    public const FLD_EVENT_ID = 'event_id';

    /**
     * @param array $_definition
     */
    public static function inheritModelConfigHook(array &$_definition)
    {
        parent::inheritModelConfigHook($_definition);

        $_definition[self::VERSION] = 3;
        $_definition[self::APP_NAME] = EventManager_Config::APP_NAME;
        $_definition[self::MODEL_NAME] = self::MODEL_NAME_PART;
        $_definition[self::IS_DEPENDENT] = true;

        unset($_definition[self::CONTAINER_PROPERTY]);
        unset($_definition[self::CONTAINER_NAME]);
        unset($_definition[self::CONTAINERS_NAME]);

        $_definition[self::ASSOCIATIONS] = [];

        unset($_definition[self::TABLE][self::INDEXES]['container_id_index']);
        unset($_definition[self::TABLE][self::INDEXES][self::JSON_EXPANDER]['container_id']);

        $_definition[self::TABLE] = [
            self::NAME      => self::TABLE_NAME,
            self::INDEXES   => [
                self::FLD_ORIGINAL_ID => [
                    self::COLUMNS   => [self::FLD_ORIGINAL_ID],
                ],
                self::FLD_REGISTRATION_ID => [
                    self::COLUMNS   => [self::FLD_REGISTRATION_ID],
                ],
                self::FLD_EVENT_ID => [
                    self::COLUMNS   => [self::FLD_EVENT_ID, self::FLD_ORIGINAL_ID],
                ],
            ],
        ];
        $_definition[self::CREATE_MODULE]   = false;
        $_definition[self::EXPOSE_JSON_API] = false;
        $_definition[self::EXPOSE_HTTP_API] = false;

        $_definition[self::DENORMALIZATION_OF] = Addressbook_Model_Contact::class;
        // the participant: a dependent record of its registration
        $_definition[self::FIELDS][self::FLD_REGISTRATION_ID] = [
            self::TYPE                  => self::TYPE_RECORD,
            self::NORESOLVE             => true,
            self::NULLABLE              => true,
            self::VALIDATORS            => [
                Zend_Filter_Input::ALLOW_EMPTY  => true,
            ],
            self::CONFIG                => [
                self::APP_NAME              => EventManager_Config::APP_NAME,
                self::MODEL_NAME            => EventManager_Model_Registration::MODEL_NAME_PART,
                self::IS_PARENT             => true,
            ],
        ];
        // the registrant: one per event and contact, shared by all registrations of the event it registered
        // (EventManager_Model_Registration::FLD_REGISTRANT)
        $_definition[self::FIELDS][self::FLD_EVENT_ID] = [
            self::TYPE                  => self::TYPE_RECORD,
            self::NORESOLVE             => true,
            self::NULLABLE              => true,
            self::VALIDATORS            => [
                Zend_Filter_Input::ALLOW_EMPTY  => true,
            ],
            self::CONFIG                => [
                self::APP_NAME              => EventManager_Config::APP_NAME,
                self::MODEL_NAME            => EventManager_Model_Event::MODEL_NAME_PART,
            ],
        ];
        $_definition[self::FIELDS][self::FLD_REGISTRATION_TYPE] = [
            self::TYPE                  => self::TYPE_STRING,
            self::VALIDATORS            => [
                Zend_Filter_Input::ALLOW_EMPTY  => false,
                Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                [Zend_Validate_InArray::class, [
                    EventManager_Model_Registration::FLD_PARTICIPANT,
                    EventManager_Model_Registration::FLD_REGISTRANT,
                ]],
            ],
        ];
    }

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;
}
