<?php
/**
 * GDPR Controller
 *
 * @package      GDPR
 * @subpackage   Controller
 * @license      http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author       Paul Mehrer <p.mehrer@metaways.de>
 * @copyright    Copyright (c) 2018-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * GDPR Controller
 *
 * @package      GDPR
 * @subpackage   Controller
 */
class GDPR_Controller extends Tinebase_Controller_Event implements
    Felamimail_Controller_MassMailingPluginInterface
{
    // TODO really?
    protected static $_defaultModel = GDPR_Model_DataProvenance::class;

    private function __construct()
    {
        $this->_applicationName = GDPR_Config::APP_NAME;
    }

    private function __clone()
    {
    }

    private static $_instance = null;

    /**
     * singleton
     *
     * @return self
     */
    public static function getInstance()
    {
        if (self::$_instance === null) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    /**
     * get core data for this application
     *
     * @return Tinebase_Record_RecordSet
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_NotAllowed
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function getCoreDataForApplication()
    {
        $result = parent::getCoreDataForApplication();

        $application = Tinebase_Application::getInstance()->getApplicationByName($this->_applicationName);

        $result->addRecord(new CoreData_Model_CoreData([
            'id' => GDPR_Model_DataProvenance::class,
            'application_id' => $application,
            'model' => GDPR_Model_DataProvenance::class,
            'label' => 'Data provenances' // _('Data provenances')
        ]));
        $result->addRecord(new CoreData_Model_CoreData([
            'id' => GDPR_Model_DataIntendedPurpose::class,
            'application_id' => $application,
            'model' => GDPR_Model_DataIntendedPurpose::class,
            'label' => 'Purpose of processing' // _('Purpose of processing')
        ]));

        return $result;
    }

    /**
     * @param Felamimail_Model_Message $_message
     * @return null
     * @throws Tinebase_Exception_Backend_Database
     */
    public function prepareMassMailingMessage(Felamimail_Model_Message $_message, Tinebase_Twig $_twig, &$context)
    {
        GDPR_Controller_DataIntendedPurposeRecord::getInstance()->prepareMassMailingMessage($_message, $_twig, $context);
        return ;
    }

    public static function addFastRoutes(\FastRoute\RouteCollector $routeCollector): void
    {
        $routeCollector->addGroup('/GDPR', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/view[/{path:.+}]', (new Tinebase_Expressive_RouteHandler(
                GDPR_Controller::class, 'publicApiMainScreen', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Consent website and legal pages')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Consent website and legal pages',
            ]))->toArray());
            $routeCollector->get('/manageConsent[/{token}]', (new Tinebase_Expressive_RouteHandler(
                GDPR_Controller_DataIntendedPurposeRecord::class, 'publicApiGetManageConsentByToken', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY => [
                    Tinebase_Expressive_RouteHandler::SECURED_BY_JWT,
                    Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    GDPR_Model_DataIntendedPurpose::class => 'read',
                    Addressbook_Model_Contact::class => 'read',
                    GDPR_Model_DataIntendedPurposeRecord::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [GDPR_Config::PUBLIC_ROLE_NAME],
                // _('Consents of a contact (manage link)')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Consents of a contact (manage link)',
            ]))->toArray());
            $routeCollector->post('/manageConsent/{token}', (new Tinebase_Expressive_RouteHandler(
            GDPR_Controller_DataIntendedPurposeRecord::class, 'publicApiPostManageConsentByToken', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY => [
                    Tinebase_Expressive_RouteHandler::SECURED_BY_JWT,
                    Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    GDPR_Model_DataIntendedPurposeRecord::class => 'write',
                    Addressbook_Model_Contact::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [GDPR_Config::PUBLIC_ROLE_NAME],
                // _('Gives or withdraws consents (manage link)')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Gives or withdraws consents (manage link)',
            ]))->toArray());
            $routeCollector->get('/register/for[/{dipId}]', (new Tinebase_Expressive_RouteHandler(
                GDPR_Controller_DataIntendedPurposeRecord::class, 'publicApiGetRegisterForDataIntendedPurpose', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    GDPR_Model_DataIntendedPurpose::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [GDPR_Config::PUBLIC_ROLE_NAME],
                // _('Data intended purposes of the registration form')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Data intended purposes of the registration form',
            ]))->toArray());
            $routeCollector->post('/register/for[/{dipId}]', (new Tinebase_Expressive_RouteHandler(
                GDPR_Controller_DataIntendedPurposeRecord::class, 'publicApiPostRegisterForDataIntendedPurpose', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Addressbook_Model_Contact::class => 'write',
                    GDPR_Model_DataIntendedPurposeRecord::class => 'write',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [GDPR_Config::PUBLIC_ROLE_NAME],
                // _('Requests a registration link by email')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Requests a registration link by email',
            ]))->toArray());
            $routeCollector->get('/register/{token}', (new Tinebase_Expressive_RouteHandler(
                GDPR_Controller_DataIntendedPurposeRecord::class, 'publicApiGetRegisterFromToken', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY => [
                    Tinebase_Expressive_RouteHandler::SECURED_BY_JWT,
                    Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    GDPR_Model_DataIntendedPurpose::class => 'read',
                    Addressbook_Model_Contact::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [GDPR_Config::PUBLIC_ROLE_NAME],
                // _('Registration form of an email link')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Registration form of an email link',
            ]))->toArray());
            $routeCollector->post('/register/{token}', (new Tinebase_Expressive_RouteHandler(
                GDPR_Controller_DataIntendedPurposeRecord::class, 'publicApiPostRegisterFromToken', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_JWT],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Addressbook_Model_Contact::class => 'write',
                    GDPR_Model_DataIntendedPurposeRecord::class => 'write',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [GDPR_Config::PUBLIC_ROLE_NAME],
                // _('Registers a contact and its consent')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Registers a contact and its consent',
            ]))->toArray());
        });
    }

    public function publicApiMainScreen($path = null)
    {
        $locale = $this->getLocale();
        $jsFiles[] = "index.php?method=Tinebase.getJsTranslations&locale={$locale}&app=GDPR";

        $allowedPages = [
            'terms' => 'terms',
            'privacy-policy' => 'privacy',
            'imprint' => 'imprint',
        ];
        $context = [
            'lang' => $locale,
            'requiredPublicPagesConfig' => true,
        ];
        // Check if it's a static page
        if (isset($allowedPages[$path])) {
            $template = $allowedPages[$path];
            return Tinebase_Frontend_Http_SinglePageApplication::getClientHTML($jsFiles, 'Tinebase', "$template.html.twig", context: $context);
        }

        $jsFiles[] = 'GDPR/js/ConsentClient/src/index.es6.js';
        return Tinebase_Frontend_Http_SinglePageApplication::getClientHTML($jsFiles, GDPR_Config::APP_NAME, context: $context);
    }

    /**
     * the role of the anonymous user on the public GDPR routes (GDPR_Config::PUBLIC_ROLE_NAME), created if missing
     */
    public function getPublicRole(): Tinebase_Model_Role
    {
        try {
            return Tinebase_Acl_Roles::getInstance()->getRoleByName(GDPR_Config::PUBLIC_ROLE_NAME);
        } catch (Tinebase_Exception_NotFound) {
            return Tinebase_Acl_Roles::getInstance()->createRole(new Tinebase_Model_Role([
                'name' => GDPR_Config::PUBLIC_ROLE_NAME,
                'description' => 'Used by the anonymous user on the public GDPR pages (registration and consent'
                    . ' management): its grants on the subscription address book are what these pages may do there',
            ]));
        }
    }

    /**
     * the grants of the registration flow on the subscription container: find contacts by email, create and update
     * them (no private data)
     */
    public function getPublicRoleGrant(): Addressbook_Model_ContactGrants
    {
        return new Addressbook_Model_ContactGrants([
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE,
            'account_id' => $this->getPublicRole()->getId(),
            Tinebase_Model_Grants::GRANT_READ => true,
            Tinebase_Model_Grants::GRANT_ADD => true,
            Tinebase_Model_Grants::GRANT_EDIT => true,
        ], true);
    }

    /**
     * the address book of the public registrations (GDPR_Config::SUBSCRIPTION_CONTAINER_ID), created if missing: the
     * role of the public routes gets the grants of the registration flow there, the anonymous user itself none
     */
    public function getSubscriptionContainerId(): string
    {
        $config = GDPR_Config::getInstance();
        if ($containerId = $config->get(GDPR_Config::SUBSCRIPTION_CONTAINER_ID)) {
            try {
                return Tinebase_Container::getInstance()->getContainerById($containerId)->getId();
            } catch (Tinebase_Exception_NotFound) {
                // deleted: create a new one
            }
        }

        $grants = $this->_getDefaultGrantsWithoutUsers();
        $grants->addRecord($this->getPublicRoleGrant());
        $container = Tinebase_Container::getInstance()->addContainer(new Tinebase_Model_Container([
            'name' => 'GDPR Contacts',
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'Sql',
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName(
                Addressbook_Config::APP_NAME
            )->getId(),
            'model' => Addressbook_Model_Contact::class,
        ]), $grants, true);
        $config->set(GDPR_Config::SUBSCRIPTION_CONTAINER_ID, $container->getId());

        return $container->getId();
    }

    /**
     * gives the role of the public routes the grants of the registration flow on the subscription container and
     * removes the grants of the anonymous user there: before the role existed, the container was created in a public
     * request with all grants for the anonymous user
     */
    public function setPublicRoleGrants(string $containerId): void
    {
        $anonymousId = Tinebase_User::getInstance()->getFullUserByLoginName(Tinebase_User::SYSTEM_USER_ANONYMOUS)
            ->getId();
        $roleGrant = $this->getPublicRoleGrant();
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($containerId, true)->filter(
            fn (Tinebase_Model_Grants $grant) => !(
                ($grant->account_type === Tinebase_Acl_Rights::ACCOUNT_TYPE_USER
                    && (string) $grant->account_id === (string) $anonymousId)
                || ($grant->account_type === Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE
                    && (string) $grant->account_id === (string) $roleGrant->account_id)
            )
        );
        if (0 === count($grants->filter(Tinebase_Model_Grants::GRANT_ADMIN, true))) {
            // the anonymous user was the only admin of the container
            $grants->merge($this->_getDefaultGrantsWithoutUsers());
        }
        $grants->addRecord($roleGrant);
        Tinebase_Container::getInstance()->setGrants($containerId, $grants, true, false);
    }

    /**
     * the default grants of a shared address book without the one of the current user (the anonymous user in a
     * public request, the setup user in an update)
     */
    protected function _getDefaultGrantsWithoutUsers(): Tinebase_Record_RecordSet
    {
        return Addressbook_Model_ContactGrants::getDefaultGrants()->filter(
            fn (Tinebase_Model_Grants $grant) => $grant->account_type !== Tinebase_Acl_Rights::ACCOUNT_TYPE_USER
        );
    }

    public static function getLocale($userId = null)
    {
        if ($userId && $userLocale = Tinebase_Translation::getLocale(Tinebase_Core::getPreference()->getValueForUser(Tinebase_Preference::LOCALE, $userId))) {
            return $userLocale;
        }

        $defaultLocale = Tinebase_Core::getLocale();
        $array = array_keys($defaultLocale->getBrowser());
        $browserLocaleString = array_shift($array);
        return Tinebase_Translation::getLocale($browserLocaleString ?? Tinebase_Core::getLocale());
    }
}
