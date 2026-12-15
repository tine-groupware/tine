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
 * Forms main controller
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller extends Tinebase_Controller_Event
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller> */
    use Tinebase_Controller_SingletonTrait;

    protected static $_defaultModel = Forms_Model_Form::class;

    /**
     * owners set explicitly (see setFileOwner())
     *
     * @var array<string, Forms_Controller_FileOwnerInterface>
     */
    protected static array $_fileOwners = [];

    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
    }

    /**
     * the page to fill in a form and its api (see Forms_Controller_PublicApi)
     */
    public static function addFastRoutes(\FastRoute\RouteCollector $r): void
    {
        $r->addGroup('/' . Forms_Config::APP_NAME, function (\FastRoute\RouteCollector $routeCollector) {
            // a form flagged as public: anyone with its link (register of the public interfaces)
            $public = fn (string $description, array $models = []) => [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => $models,
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => $description,
            ];
            $user = [Tinebase_Expressive_RouteHandler::IS_PUBLIC => false];
            $api = Forms_Controller_PublicApi::class;
            $routes = [
                // _('Page to fill in a public form')
                ['get', '/view/form/{id}', 'publicApiMainScreen', $public('Page to fill in a public form')],
                // _('A public form with its questions')
                ['get', '/public/form/{id}', 'publicApiGetForm', $public('A public form with its questions', [
                    Forms_Model_Form::class => 'read',
                ])],
                // _('Saves the answers to a public form')
                ['post', '/public/form/{id}/response', 'publicApiPostResponse', $public(
                    'Saves the answers to a public form',
                    [Forms_Model_FormResponse::class => 'write']
                )],
                // _('Uploads a file as the answer to a question of a public form')
                ['post', '/public/form/{id}/file/{item_id}', 'publicApiPostFile', $public(
                    'Uploads a file as the answer to a question of a public form',
                    [Tinebase_Model_TempFile::class => 'write']
                )],
                // _('File of a question of a public form')
                ['get', '/public/form/{id}/file/{node_id}', 'publicApiGetFile', $public(
                    'File of a question of a public form',
                    [Tinebase_Model_Tree_Node::class => 'read']
                )],
                ['get', '/user/form/{id}', 'userApiGetForm', $user],
                ['post', '/user/form/{id}/response', 'userApiPostResponse', $user],
                ['post', '/user/form/{id}/file/{item_id}', 'userApiPostFile', $user],
                ['get', '/user/form/{id}/file/{node_id}', 'userApiGetFile', $user],
                ['get', '/user/response/{response_id}/file/{node_id}', 'userApiGetResponseFile', $user],
            ];
            foreach ($routes as [$method, $path, $function, $options]) {
                $routeCollector->{$method}($path, (new Tinebase_Expressive_RouteHandler($api, $function, $options))
                    ->toArray());
            }
        });
    }
    /**
     * the owner that stores the files of forms / responses with this owner model: the controller of the owner model
     * (e.g. EventManager_Controller_Event for forms of events), if it implements Forms_Controller_FileOwnerInterface;
     * forms without owner (forms of the app) and their responses: Forms_Controller_Form
     */
    public static function getFileOwner(?string $ownerModel): ?Forms_Controller_FileOwnerInterface
    {
        if (null === $ownerModel || '' === $ownerModel) {
            // a form of the app Forms: Forms stores its files itself
            return self::$_fileOwners[Forms_Model_Form::class] ?? Forms_Controller_Form::getInstance();
        }
        if (isset(self::$_fileOwners[$ownerModel])) {
            return self::$_fileOwners[$ownerModel];
        }
        if (!class_exists($ownerModel) || !is_subclass_of($ownerModel, Tinebase_Record_Interface::class)) {
            return null;
        }

        try {
            $controller = Tinebase_Core::getApplicationInstance($ownerModel, '', true);
        } catch (Exception $e) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' No controller for owner model ' . $ownerModel . ': ' . $e->getMessage());
            return null;
        }
        return $controller instanceof Forms_Controller_FileOwnerInterface ? $controller : null;
    }

    /**
     * sets the owner of the files for an owner model whose controller is not the owner (e.g. tests), null removes it
     */
    public static function setFileOwner(string $ownerModel, ?Forms_Controller_FileOwnerInterface $owner): void
    {
        if (null === $owner) {
            unset(self::$_fileOwners[$ownerModel]);
        } else {
            self::$_fileOwners[$ownerModel] = $owner;
        }
    }

    /**
     * switches the access check of the record controllers of Forms off for trusted code without the grants of the user
     * (e.g. the page to fill in a form, a migration that creates the forms of the owners) - or on again
     *
     * @return Closure restores the old values
     */
    public static function setAclChecks(bool $value): Closure
    {
        $controllers = [
            Forms_Controller_Form::getInstance(),
            Forms_Controller_FormItem::getInstance(),
            Forms_Controller_FormItemLocalization::getInstance(),
            Forms_Controller_Choice::getInstance(),
            Forms_Controller_ChoiceLocalization::getInstance(),
            Forms_Controller_FormResponse::getInstance(),
            Forms_Controller_Answer::getInstance(),
        ];
        $oldValues = [];
        foreach ($controllers as $controller) {
            $oldValues[] = [$controller, $controller->doContainerACLChecks($value)];
        }
        return function () use ($oldValues) {
            foreach ($oldValues as [$controller, $oldValue]) {
                $controller->doContainerACLChecks($oldValue);
            }
        };
    }

    /**
     * runs $fn again (up to $tries times) when the database rolled back its transaction and a new try can succeed:
     * a deadlock, or "1020 Record has changed since last read" (MariaDB innodb_snapshot_isolation) - e.g. two sends
     * that book the same places at the same time (see Forms_Controller_Choice::lockPlaces())
     *
     * For a save outside of a transaction (e.g. a request of a public api; the json api does this already, see
     * Tinebase_Server_Json): $fn opens the transaction, and it must not have changed anything outside of the database
     * that a new try does again. Inside of an open transaction $fn runs once - the rollback ends the outer transaction
     * too, its caller has to start again.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function retryOnDbConflict(callable $fn, int $tries = 3): mixed
    {
        if (Tinebase_TransactionManager::getInstance()->hasOpenTransactions()) {
            return $fn();
        }
        for ($try = 1;; $try++) {
            try {
                return $fn();
            } catch (Throwable $e) {
                if ($try >= $tries || !Tinebase_Exception::isDbTransactionRetryable($e)) {
                    throw $e;
                }
                // the controllers roll back on their exceptions - a transaction of $fn itself might still be open
                Tinebase_TransactionManager::getInstance()->rollBack();
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Database conflict, try ' . ($try + 1) . ' of ' . $tries . ': ' . $e->getMessage());
            }
        }
    }

    /**
     * action queue: the emails on a new response to a form of the app (see Forms_Controller_ResponseNotification)
     *
     * Never fails: without a worker (action queue backend Direct) it runs after the commit of the response in the
     * request of the respondent, which must not fail then - the response is saved.
     *
     * @param ?string $senderName null: anonymous (public link)
     * @return int the number of emails sent
     */
    public function sendResponseNotification(
        string $responseId,
        ?string $senderName = null,
        bool $limitReached = false
    ): int {
        try {
            return Forms_Controller_ResponseNotification::getInstance()->send($responseId, $senderName, $limitReached);
        } catch (Throwable $e) {
            Tinebase_Exception::log($e);
            return 0;
        }
    }

    /**
     * the default language of the texts of forms (config languagesAvailable)
     */
    public static function getDefaultLanguage(): string
    {
        $languages = Forms_Config::getInstance()->get(Forms_Config::LANGUAGES_AVAILABLE);
        return (string)($languages->default ?: 'de');
    }

    /**
     * the language if it is one of the config languagesAvailable, otherwise the default language - for a language of a
     * client (e.g. of the browser of an anonymous visitor), the language of a response is a validated keyfield
     */
    public static function getAvailableLanguage(?string $language): string
    {
        $languages = Forms_Config::getInstance()->get(Forms_Config::LANGUAGES_AVAILABLE);
        return $language && $languages->records->getById($language) ? $language : self::getDefaultLanguage();
    }

    /**
     * the text of a localized property in the given language, falls back to the default language and then to the
     * first not empty text
     *
     * @param Tinebase_Record_RecordSet|array|null $localizations of Tinebase_Record_PropertyLocalization
     */
    public static function getLocalizedText($localizations, ?string $language = null): string
    {
        return Tinebase_Record_PropertyLocalization::getLocalizedText(
            $localizations,
            [$language, self::getDefaultLanguage()],
            true
        ) ?? '';
    }
}
