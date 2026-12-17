<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * a user who gets an email on new (and changed) responses to a form of the app (see
 * Forms_Controller_ResponseNotification). Stored as json in the form, with the id of the user as id
 * (Forms_Controller_Form::_prepareNotificationRecipients()).
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_NotificationRecipient extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'NotificationRecipient';

    public const FLD_ACCOUNT_ID = 'account_id';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::RECORD_NAME               => 'Notification recipient', // gettext('GENDER_Notification recipient')
        self::RECORDS_NAME              => 'Notification recipients',
        // ngettext('Notification recipient', 'Notification recipients', n)
        // the name of the user in the list of the dialog: the user (Forms_Frontend_Json), or the contact of the user
        // just picked in the dialog
        self::TITLE_PROPERTY            => '{{ account_id.accountDisplayName|default(account_id.n_fileas) }}',
        self::MODLOG_ACTIVE             => false,
        self::IS_DEPENDENT              => true,
        // the list of the form shows the users only, picked with a user picker
        self::IS_METADATA_MODEL_FOR     => self::FLD_ACCOUNT_ID,

        self::APP_NAME                  => Forms_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::FIELDS                    => [
            self::FLD_ACCOUNT_ID            => [
                self::LABEL                     => 'User', // _('User')
                self::TYPE                      => self::TYPE_USER,
                self::LENGTH                    => 40,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
        ],
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;

    /**
     * the name of the user in the history of the form (system notes), not the id
     */
    public function getNotesTranslatedText()
    {
        $account = $this->{self::FLD_ACCOUNT_ID};
        if ($account instanceof Tinebase_Model_User) {
            return (string)$account->accountDisplayName;
        }
        if (is_array($account)) {
            return (string)($account['accountDisplayName'] ?? $account['accountId'] ?? '');
        }
        try {
            return (string)Tinebase_User::getInstance()->getUserById((string)$account)->accountDisplayName;
        } catch (Tinebase_Exception_NotFound) {
            return (string)$account;
        }
    }
}
