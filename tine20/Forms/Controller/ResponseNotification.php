<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * emails on new responses to a form of the app: the users of the setting "Notify by email" of the form
 * (notification_recipients) get one email per new response.
 *
 * The email has no answers (no personal data in mailboxes): the form, the time, who sent the response ("anonymous" for
 * the public link) and a link to the answers of the form. In the language of the recipient (preference), the name of
 * the form as it is.
 *
 * Only the new responses sent with the page to fill in a form are notified (Forms_Controller_PublicApi), not the
 * changes of a response (by the user who sent it, or in the edit dialog of the form). The emails are sent by the action
 * queue (asynchronously), only to recipients who may read the form (run right of Forms, read or admin grant of its
 * folder) - they couldn't open the link otherwise.
 *
 * At most LIMIT_PER_HOUR new responses to a form within an hour are notified: the public link of a form must not flood
 * the mailboxes of the recipients. The email of the last one says so; the next responses are notified again when there
 * are fewer within the hour before them.
 *
 * Forms of owners (e.g. the registration form of an event) have no recipients: their owner notifies itself.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_ResponseNotification
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_ResponseNotification> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the new responses to a form within an hour (this one included) that are notified at most
     */
    public const LIMIT_PER_HOUR = 10;

    protected function __construct()
    {
    }

    /**
     * queues the emails for a new response, if the form has recipients (sent after the commit of the transaction, see
     * Forms_Controller::sendResponseNotification()) - in the transaction of the response, which is then counted in
     * LIMIT_PER_HOUR
     *
     * The sender is the current user (anonymous: the system user of the public link). Their name goes with the job: a
     * user deleted until the job runs is still named.
     */
    public function queue(Forms_Model_Form $form, Forms_Model_FormResponse $response): void
    {
        if (!$this->_notifies($form)) {
            return;
        }

        $count = $this->_countRecentResponses($form);
        if ($count > self::LIMIT_PER_HOUR) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' More than ' . self::LIMIT_PER_HOUR
                . ' responses to the form ' . $form->getId() . ' within an hour - no notification');
            return;
        }
        $sender = Tinebase_Core::getUser();
        Tinebase_ActionQueue::getInstance()->queueAction(
            Forms_Config::APP_NAME . '.sendResponseNotification',
            $response->getId(),
            Tinebase_User::SYSTEM_USER_ANONYMOUS === $sender->accountLoginName
                ? null
                : (string)$sender->accountDisplayName,
            self::LIMIT_PER_HOUR === $count
        );
    }

    /**
     * the new responses to the form within the last hour - counted up to LIMIT_PER_HOUR + 1
     */
    protected function _countRecentResponses(Forms_Model_Form $form): int
    {
        // the column is in UTC, like the value (a filter without the option timezone doesn't convert it)
        $since = Tinebase_DateTime::now()->subHour(1)->format(Tinebase_Record_Abstract::ISO8601LONG);
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
            ['field' => Forms_Model_FormResponse::FLD_OWNER_MODEL, 'operator' => 'equals',
                'value' => Forms_Model_Form::class],
            ['field' => Forms_Model_FormResponse::FLD_OWNER_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ['field' => 'creation_time', 'operator' => 'after', 'value' => $since],
        ]);
        return count(Forms_Controller_FormResponse::getInstance()->getBackend()->search(
            $filter,
            new Tinebase_Model_Pagination(['limit' => self::LIMIT_PER_HOUR + 1]),
            true
        ));
    }

    /**
     * sends the emails of a new response (action queue): with the form as it is stored now - nothing if the response
     * or the form was deleted or the form has no recipients any more
     *
     * The response and the form are read from the backends: only their fields are needed, not the questions and the
     * answers (without a worker, the action queue sends in the request of the respondent).
     *
     * @param ?string $senderName the name of the user who sent the response, null: anonymous (public link)
     * @param bool $limitReached the last response notified within the hour (LIMIT_PER_HOUR): the email says so
     * @return int the number of emails sent
     */
    public function send(string $responseId, ?string $senderName = null, bool $limitReached = false): int
    {
        try {
            $response = Forms_Controller_FormResponse::getInstance()->getBackend()->get($responseId);
            $form = Forms_Controller_Form::getInstance()->getBackend()->get(
                (string)$response->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID)
            );
        } catch (Tinebase_Exception_NotFound) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Response ' . $responseId . ' or its form was deleted - no notification');
            return 0;
        }
        if (!$this->_notifies($form)) {
            return 0;
        }

        $sent = 0;
        foreach ($form->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS} as $recipient) {
            $accountId = (string)$recipient->getIdFromProperty(Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID);
            try {
                $sent += $this->_sendTo($accountId, $form, $senderName, $response->creation_time, $limitReached)
                    ? 1 : 0;
            } catch (Throwable $e) {
                // the other recipients get theirs (also on errors, e.g. a TypeError of strict types)
                Tinebase_Exception::log($e);
            }
        }
        return $sent;
    }

    /**
     * whether the form notifies its new responses: a form of the app with recipients
     */
    protected function _notifies(Forms_Model_Form $form): bool
    {
        if (
            $form->{Forms_Model_Form::FLD_OWNER_MODEL}
            || !$form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)
        ) {
            return false;
        }
        $recipients = $form->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS};
        return $recipients instanceof Tinebase_Record_RecordSet && $recipients->count() > 0;
    }

    /**
     * @param ?string $senderName null: anonymous (public link)
     * @return bool sent - not to deleted, disabled or expired users, users who may not read the form and users without
     *   email address
     */
    protected function _sendTo(
        string $accountId,
        Forms_Model_Form $form,
        ?string $senderName,
        ?Tinebase_DateTime $time,
        bool $limitReached = false
    ): bool {
        try {
            $user = Tinebase_User::getInstance()->getFullUserById($accountId);
        } catch (Tinebase_Exception_NotFound) {
            // a deleted user stays in the list (the dialog shows the name) until someone removes it
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' User ' . $accountId
                . ' was deleted - no notification');
            return false;
        }
        if (!$this->_mayReadForm($user, $form)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' User ' . $user->accountLoginName
                . ' is disabled or expired or may not read the form ' . $form->getId() . ' - no notification');
            return false;
        }
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByUserId($accountId, true);
        if (empty($contact->email)) {
            return false;
        }

        $preferences = Tinebase_Core::getPreference();
        $locale = Tinebase_Translation::getLocale(
            (string)($preferences->getValueForUser(Tinebase_Preference::LOCALE, $accountId)
                ?: Tinebase_Config::DEFAULT_LOCALE_AUTO)
        );
        $timezone = $preferences->getValueForUser(Tinebase_Preference::TIMEZONE, $accountId);
        $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, $locale);

        $subject = sprintf(
            $translate->_('New response to the form "%s"'),
            (string)$form->{Forms_Model_Form::FLD_NAME}
        );
        $lines = [
            $subject,
            '',
            $translate->_('Sent on') . ': '
                . Tinebase_Translation::dateToStringInTzAndLocaleFormat($time, $timezone, $locale),
            $translate->_('Sent by') . ': ' . ($senderName ?? $translate->_('anonymous (public link)')),
            '',
            $translate->_('Show the answers') . ': ' . self::getAnswersUrl($form->getId()),
        ];
        if ($limitReached) {
            array_push(
                $lines,
                '',
                $translate->_('Many responses at the moment: the next responses are not notified by email.'),
                sprintf(
                    $translate->_('Emails are sent again when there are fewer than %d responses within an hour.'),
                    self::LIMIT_PER_HOUR
                )
            );
        }

        Tinebase_Notification::getInstance()->send(null, [$contact], $subject, implode("\n", $lines) . "\n");
        return true;
    }

    /**
     * whether the user may log in and read the form (forms of the app): the run right of Forms and the read or admin
     * grant of its folder - the admin grant includes the others (Tinebase_Controller_Record_Abstract::_checkGrant())
     *
     * The same as Forms_Controller_Form::checkFormGrant() (get) for the user - which checks the current user only:
     * switching to each recipient (Tinebase_Core::setUser()) recreates all model configurations, also in the request
     * of the respondent. Forms_Controller_PublicApiTest::testNotificationOnlyToUsersWhoMayReadTheForm compares both.
     */
    protected function _mayReadForm(Tinebase_Model_FullUser $user, Forms_Model_Form $form): bool
    {
        if (
            in_array($user->accountStatus, [
                Tinebase_Model_User::ACCOUNT_STATUS_DISABLED,
                Tinebase_Model_User::ACCOUNT_STATUS_EXPIRED,
            ], true)
            || !$user->hasRight(Forms_Config::APP_NAME, Tinebase_Acl_Rights::RUN)
        ) {
            return false;
        }
        return Tinebase_Container::getInstance()->hasGrant(
            $user->getId(),
            $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID),
            // the admin grant includes the read grant
            Tinebase_Model_Grants::GRANT_READ
        );
    }

    /**
     * the link to the tab "Answers" of the form (route showAnswers of Tine.Forms.Application)
     */
    public static function getAnswersUrl(string $formId): string
    {
        return rtrim((string)Tinebase_Core::getUrl(), '/') . '/#/' . Forms_Config::APP_NAME . '/showAnswers/'
            . $formId;
    }
}
