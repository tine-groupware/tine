<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 * 
 * @package     Tinebase
 * @subpackage  Server
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 * 
 */

use \Psr\Http\Message\RequestInterface;
use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * the class provides functions to handle applications
 * 
 * @package     Tinebase
 * @subpackage  Server
 */
class Tinebase_Controller extends Tinebase_Controller_Event
{
    public const SYNC_CLASS_CONTACTS = 'Contacts';
    public const SYNC_CLASS_EVENTS = 'Events';
    public const SYNC_CLASS_TASKS = 'Tasks';
    public const SYNC_CLASS_EMAIL = 'Email';

    public const SYNC_API_ACTIVESYNC = 'ActiveSync';
    public const SYNC_API_DAV = 'DAV';

    public const PAM_VALIDATE_REQUEST_TYPE = 'PAMvalidate';

    /**
     * holds the instance of the singleton
     *
     * @var Tinebase_Controller
     */
    private static $_instance = NULL;
    
    /**
     * application name
     *
     * @var string
     */
    protected $_applicationName = 'Tinebase';
    
    protected $_writeAccessLog;

    protected $_forceUnlockLoginArea = false;

    /**
     * session key of the context of the last interactive login, see getLoginContext()
     */
    public const SESSION_LOGIN_CONTEXT = 'loginContext';

    /**
     * authentication method references (RFC 8176) of the second factor validated by the current login
     *
     * @var string[]|null
     */
    protected ?array $_secondFactorAmr = null;

    public function forceUnlockLoginArea(bool $bool = true)
    {
        $this->_forceUnlockLoginArea = $bool;
    }

    /**
     * the context of the last login of the session (e.g. for OpenID Connect ID tokens):
     *  - auth_time: unix timestamp of the login (password and second factor accepted)
     *  - amr: authentication method references (RFC 8176), e.g. ['pwd', 'otp', 'mfa']
     *  - mfa: true if a second factor other than a knowledge factor (PIN) was validated
     *
     * @return array{auth_time: int, amr: string[], mfa: bool}|null null: no login in this session
     */
    public static function getLoginContext(): ?array
    {
        try {
            $context = Tinebase_Session::getSessionNamespace()->{self::SESSION_LOGIN_CONTEXT} ?? null;
        } catch (Zend_Session_Exception) {
            // no session (e.g. cli, requests without session)
            return null;
        }
        return is_array($context) ? $context : null;
    }

    /**
     * stores the context of the login in the session (see getLoginContext())
     */
    protected function _setLoginContext(?string $password): void
    {
        $amr = null !== $password && '' !== $password ? ['pwd'] : [];
        $mfa = false;
        if ($this->_secondFactorAmr) {
            $amr = array_merge($amr, $this->_secondFactorAmr);
            // a PIN is a second knowledge factor
            if ($mfa = [] !== array_diff($this->_secondFactorAmr, ['pin'])) {
                $amr[] = 'mfa';
            }
        }
        $this->_secondFactorAmr = null;

        try {
            Tinebase_Session::getSessionNamespace()->{self::SESSION_LOGIN_CONTEXT} = [
                'auth_time' => time(),
                'amr' => array_values(array_unique($amr)),
                'mfa' => $mfa,
            ];
        } catch (Zend_Session_Exception) {
            // no session (e.g. cli, requests without session)
        }
    }

    /**
     * the constructor
     *
     */
    private function __construct()
    {
        $this->_writeAccessLog = Tinebase_Application::getInstance()->isInstalled('Tinebase')
            && (Tinebase_Core::get('serverclassname') !== 'ActiveSync_Server_Http' 
                || (Tinebase_Application::getInstance()->isInstalled('ActiveSync')
                        && !(ActiveSync_Config::getInstance()->get(ActiveSync_Config::DISABLE_ACCESS_LOG))));
    }

    /**
     * don't clone. Use the singleton.
     *
     */
    private function __clone() {}

    /**
     * the singleton pattern
     *
     * @return Tinebase_Controller
     */
    public static function getInstance()
    {
        if (self::$_instance === NULL) {
            self::$_instance = new Tinebase_Controller;
        }
        
        return self::$_instance;
    }
    
    /**
     * create new user session
     *
     * @param   string                           $loginName
     * @param   string                           $password
     * @param   \Laminas\Http\PhpEnvironment\Request $request
     * @param   string                           $clientIdString
     *
     * @return  bool
     * @throws  Tinebase_Exception_MaintenanceMode
     */
    public function login($loginName, $password, \Laminas\Http\PhpEnvironment\Request $request, $clientIdString = NULL)
    {
        // enforce utf8
        $password = Tinebase_Helper::mbConvertTo($password);

        // make sure pw is always replaced in Logger
        Tinebase_Core::getLogger()->addReplacement($password);

        if (Tinebase_Core::inMaintenanceModeAll()) {
            throw new Tinebase_Exception_MaintenanceMode();
        }

        // sanitize loginname - we might not support invalid/out of range characters
        $loginName = Tinebase_Core::filterInputForDatabase($loginName);

        // rolechange user: username*authuser?
        $authUserParts = preg_split('/\*+(?=[^*]+$)/', $loginName);
        $roleChangeUserName = null;
        if (isset($authUserParts[1]) && Tinebase_User::getInstance()->getUserByLoginName($authUserParts[1])) {
            $loginName = $authUserParts[1];
            $roleChangeUserName = $authUserParts[0];
        }

        $authResult = Tinebase_Auth::getInstance()->authenticate($loginName, $password);

        return $this->processLoginAuthResult($loginName, $request, $password, $clientIdString, $authResult, $roleChangeUserName);
    }

    public function processLoginAuthResult(string $loginName, \Laminas\Http\PhpEnvironment\Request $request, ?string $password = null, ?string $clientIdString = null, ?Zend_Auth_Result $authResult = null, ?string $roleChangeUserName = null): bool
    {
        if (null === $authResult) {
            $authResult = new Zend_Auth_Result(Zend_Auth_Result::SUCCESS, $loginName);
        }

        $accessLog = Tinebase_AccessLog::getInstance()->getAccessLogEntry($loginName, $authResult, $request,
            $clientIdString);

        $this->_secondFactorAmr = null;
        $user = $this->_validateAuthResult($authResult, $accessLog);

        if (!($user instanceof Tinebase_Model_FullUser)) {
            return false;
        }

        $this->_loginUser($user, $accessLog, $password);
        $this->_setLoginContext($password);

        if (null !== $password) {
            $this->_checkPasswordPolicyAtLogin($password, $user);

            if (Tinebase_Config::getInstance()->{Tinebase_Config::PASSWORD_NTLMV2_HASH_UPDATE_ON_LOGIN}) {
                $userController = Tinebase_User::getInstance();
                if ($userController instanceof Tinebase_User_Sql) {
                    $userController->updateNtlmV2Hash($user->getId(), $password);
                }
            }
        }

        $loginEvent = new Tinebase_Event_User_Login();
        $loginEvent->password = $password;
        $loginEvent->user = $user;
        Tinebase_Event::fireEvent($loginEvent);

        if (null !== $roleChangeUserName) {
            Tinebase_Controller::getInstance()->changeUserAccount($roleChangeUserName);
        }

        return true;
    }

    protected function _checkPasswordPolicyAtLogin($password, $user)
    {
        if (Tinebase_Config::getInstance()->get(Tinebase_Config::USER_PASSWORD_POLICY)
            ->{Tinebase_Config::CHECK_AT_LOGIN}) {
            try {
                Tinebase_User_PasswordPolicy::checkPasswordPolicy($password, $user);
            } catch (Tinebase_Exception_PasswordPolicyViolation $e) {
                $session = Tinebase_Core::get(Tinebase_Core::SESSION);
                if ($session) {
                    $session->mustChangePassword = $e->getMessage();
                }
            }
        }
    }

    protected function _throwMFAException(Tinebase_Model_AreaLockConfig $config, Tinebase_Record_RecordSet $feCfg, ?Tinebase_Model_FullUser $user): never
    {
        $e = new Tinebase_Exception_AreaLocked('mfa required');
        $e->setUser($user);
        $e->setArea($config->{Tinebase_Model_AreaLockConfig::FLD_AREA_NAME});
        $e->setMFAUserConfigs($feCfg);
        throw $e;
    }

    /**
     * @param Tinebase_Model_FullUser $user
     * @param \Laminas\Http\PhpEnvironment\Request $request
     * @param string|null $clientIdString
     * @throws Tinebase_Exception_MaintenanceMode
     */
    public function loginUser(Tinebase_Model_FullUser $user, \Laminas\Http\PhpEnvironment\Request $request, $clientIdString = null)
    {
        $loginName = $user->accountLoginName;
        $authResult = new Zend_Auth_Result(Zend_Auth_Result::SUCCESS, $loginName);
        $accessLog = Tinebase_AccessLog::getInstance()->getAccessLogEntry($loginName, $authResult, $request,
            $clientIdString);
        $this->_loginUser($user, $accessLog);
    }

    /**
     * @param Tinebase_Model_FullUser $user
     * @param Tinebase_Model_AccessLog $accessLog
     * @param string|null $password
     * @throws Tinebase_Exception_MaintenanceMode
     */
    protected function _loginUser(Tinebase_Model_FullUser $user, Tinebase_Model_AccessLog $accessLog, $password = null)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
            . " Login with username {$accessLog->login_name} from {$accessLog->ip} succeeded.");

        if (Tinebase_Core::inMaintenanceMode()) {
            if (Tinebase_Core::inMaintenanceModeAll() ||
                    ! $user->hasRight('Tinebase', Tinebase_Acl_Rights::MAINTENANCE)) {
                throw new Tinebase_Exception_MaintenanceMode();
            }
        }

        Tinebase_AccessLog::getInstance()->setSessionId($accessLog);

        $this->initUser($user);

        if (null !== $password) {
            // sync clients (WebDAV, ActiveSync) authenticate every request and never get the credential cache cookie,
            // so their cc is only needed in this request. It must not replace the cc of the web client in the
            // session: a WebDAV request with basic auth can come with its session cookie (e.g. a calendar attachment
            // url /webdav/... opened in the browser) - since the session holds only one cc, the web client lost its cc
            $this->updateCredentialCache($user->accountLoginName, $password, ! $this->_isSyncClient($accessLog));
        }

        $this->_updateAccessLog($user, $accessLog);
    }
    
    /**
     * get login user
     * 
     * @param string $_username
     * @param Tinebase_Model_AccessLog $_accessLog
     * @return Tinebase_Model_FullUser|NULL
     */
    protected function _getLoginUser($_username, Tinebase_Model_AccessLog $_accessLog)
    {
        $accountsController = Tinebase_User::getInstance();
        $user = NULL;
        
        try {
            // does the user exist in the user database?
            if ($accountsController instanceof Tinebase_User_Interface_SyncAble) {
                /**
                 * catch all exceptions during user data sync
                 * either it's the first sync and no user data get synchronized or
                 * we can work with the data synced during previous login
                 */
                try {
                    // only syncContactData if non-sync client!
                    $syncOptions = $this->_isSyncClient($_accessLog)
                        ? array()
                        : array(
                            'syncContactData' => true,
                        );

                    Tinebase_User::syncUser($_username, $syncOptions);
                } catch (Exception $e) {
                    Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' Failed to sync user data for: ' . $_username . ' reason: ' . $e->getMessage());
                    Tinebase_Exception::log($e);
                }
            }

            $user = $accountsController->getFullUserByLoginName($_username);
            
            $_accessLog->account_id = $user->getId();
            $_accessLog->login_name = $user->accountLoginName;
            
        } catch (Tinebase_Exception_NotFound) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' Account ' . $_username . ' not found in account storage.');
            $_accessLog->result = Tinebase_Auth::FAILURE_IDENTITY_NOT_FOUND;
        } catch (Zend_Db_Adapter_Exception $zdae) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' Some database connection failed: ' . $zdae->getMessage());
            $_accessLog->result = Tinebase_Auth::FAILURE_DATABASE_CONNECTION;
        }
        
        return $user;
    }

    protected function _isSyncClient($accessLog)
    {
        return in_array($accessLog->clienttype, array(
            Tinebase_Server_WebDAV::REQUEST_TYPE,
            ActiveSync_Server_Http::REQUEST_TYPE
        ));
    }

    /**
     * check user status
     * 
     * @param Tinebase_Model_FullUser $_user
     * @param Tinebase_Model_AccessLog $_accessLog
     */
    protected function _checkUserStatus(Tinebase_Model_FullUser $_user, Tinebase_Model_AccessLog $_accessLog)
    {
        // is the user enabled?
        if ($_accessLog->result == Tinebase_Auth::SUCCESS && $_user->accountStatus !== Tinebase_User::STATUS_ENABLED) {
            // is the account enabled?
            if ($_user->accountStatus == Tinebase_User::STATUS_DISABLED) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::'
                    . __LINE__ . ' Account: '. $_user->accountLoginName . ' is disabled');
                $_accessLog->result = Tinebase_Auth::FAILURE_DISABLED;
            }
            
            // is the account expired?
            else if ($_user->accountStatus == Tinebase_User::STATUS_EXPIRED) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::'
                    . __LINE__ . ' Account: '. $_user->accountLoginName . ' password is expired');
                $_accessLog->result = Tinebase_Auth::FAILURE_PASSWORD_EXPIRED;
            }
            
            // too many login failures?
            else if ($_user->accountStatus == Tinebase_User::STATUS_BLOCKED) {

                // first check if the current user agent should be blocked
                if (! Tinebase_AccessLog::getInstance()->isUserAgentBlocked($_user, $_accessLog)) {
                    return;
                }

                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::'
                    . __LINE__ . ' Account: '. $_user->accountLoginName . ' is blocked');
                $_accessLog->result = Tinebase_Auth::FAILURE_BLOCKED;
            }

            // Tinebase run permission
            else if (! $_user->hasRight('Tinebase', Tinebase_Acl_Rights_Abstract::RUN)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::'
                    . __LINE__ . ' Account: '. $_user->accountLoginName . ' has not permissions for Tinebase');
                $_accessLog->result = Tinebase_Auth::FAILURE_DISABLED;
            }
        }
    }
    
    /**
     * initialize user (session, locale, tz)
     * 
     * @param Tinebase_Model_FullUser $_user
     * @param boolean $fixCookieHeader
     */
    public function initUser(Tinebase_Model_FullUser $_user, $fixCookieHeader = true)
    {
        Tinebase_Core::setUser($_user);

        if (Tinebase_Session_Abstract::getSessionEnabled()) {
            $this->_initUserSession($fixCookieHeader);
        }
        
        // need to set locale again and because locale might not be set correctly during loginFromPost
        // use 'auto' setting because it is fetched from cookie or preference then
        Tinebase_Core::setupUserLocale('auto');
        
        // need to set userTimeZone again
        $userTimezone = Tinebase_Core::getPreference()->getValue(Tinebase_Preference::TIMEZONE);
        Tinebase_Core::setupUserTimezone($userTimezone);
    }
    
    /**
     * init session after successful login
     * 
     * @param Tinebase_Model_FullUser $user
     * @param boolean $fixCookieHeader
     */
    protected function _initUserSession($fixCookieHeader = true)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
            __METHOD__ . '::' . __LINE__ . ' Init user session');

        // FIXME 0010508: Session_Validator_AccountStatus causes problems
        //Tinebase_Session::registerValidatorAccountStatus();

        Tinebase_Session::registerValidatorMaintenanceMode();
        
        if (Tinebase_Config::getInstance()->get(Tinebase_Config::SESSIONUSERAGENTVALIDATION, TRUE)) {
            Tinebase_Session::registerValidatorHttpUserAgent();
        } else {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
                __METHOD__ . '::' . __LINE__ . ' User agent validation disabled.');
        }
        
        // we only need to activate ip session validation for non-encrypted connections
        $ipSessionValidationDefault = Tinebase_Core::isHttpsRequest() ? FALSE : TRUE;
        if (Tinebase_Config::getInstance()->get(Tinebase_Config::SESSIONIPVALIDATION, $ipSessionValidationDefault)) {
            Tinebase_Session::registerValidatorIpAddress();
        } else {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
                __METHOD__ . '::' . __LINE__ . ' Session ip validation disabled.');
        }
        
        if ($fixCookieHeader && Zend_Session::getOptions('use_cookies')) {
            /** 
             * fix php session header handling http://forge.tine20.org/mantisbt/view.php?id=4918 
             * -> search all Set-Cookie: headers and replace them with the last one!
             **/
            $cookieHeaders = array();
            foreach (headers_list() as $headerString) {
                if (str_starts_with($headerString, 'Set-Cookie: TINE20SESSID=')) {
                    array_push($cookieHeaders, $headerString);
                }
            }
            header(array_pop($cookieHeaders), true);
            /** end of fix **/
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(
                __METHOD__ . '::' . __LINE__ . ' Save account object in session');
        }

        Tinebase_Session::getSessionNamespace()->currentAccount = Tinebase_Core::getUser();
    }
    
    /**
     * login failed
     *
     * @param Zend_Auth_Result $authResult
     * @param Tinebase_Model_AccessLog $accessLog
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_SystemGeneric
     * @throws Zend_Log_Exception
     */
    protected function _loginFailed(Zend_Auth_Result $authResult, Tinebase_Model_AccessLog $accessLog): void
    {
        // @todo update sql schema to allow empty sessionid column
        $accessLog->sessionid = Tinebase_Record_Abstract::generateUID();
        $accessLog->lo = $accessLog->li;
        $user = null;

        if (Tinebase_Auth::FAILURE_CREDENTIAL_INVALID == $accessLog->result) {
            $user = Tinebase_User::getInstance()->setLastLoginFailure($accessLog->login_name);
        }

        $loglevel = Zend_Log::INFO;
        
        $loginFailureCount = null;
        $clientType = $accessLog->clienttype ?? 'Unknown';
        
        if (null !== $user) {
            $accessLog->account_id = $user->getId();
            $loginFailureCount = $user['loginFailures'][$clientType] ?? 0 ;
            $warnLoginFailures = Tinebase_Config::getInstance()->get(Tinebase_Config::WARN_LOGIN_FAILURES, 4);
            if ($loginFailureCount >= $warnLoginFailures) {
                $loglevel = Zend_Log::WARN;
            }
        }

        if (Tinebase_Core::isLogLevel($loglevel)) Tinebase_Core::getLogger()->log(
            __METHOD__ . '::' . __LINE__
                . " Login with username {$accessLog->login_name} from {$accessLog->ip} failed ({$accessLog->result})!"
                . ($loginFailureCount ? " Auth failure count for client type: $clientType" . $loginFailureCount : ''),
            $loglevel);
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ . ' Auth result messages: ' . print_r($authResult->getMessages(), TRUE));

        if (Tinebase_Auth::LICENSE_USER_LIMIT_REACHED === $accessLog->result) {
            $translation = Tinebase_Translation::getTranslation();
            throw new Tinebase_Exception_SystemGeneric($translation->_('Maximum number of users reached.'));
        } else {
            Tinebase_AccessLog::getInstance()->create($accessLog);
        }
    }

    /**
     * authenticate user but don't log in
     *
     * @param   string $loginName
     * @param   string $password
     * @param   string $clientIdString
     * @return  bool
     */
    public function authenticate($loginName, $password, $clientIdString = NULL)
    {
        $result = $this->login($loginName, $password, Tinebase_Core::get(Tinebase_Core::REQUEST), $clientIdString);
        
        /**
         * we unset the Zend_Auth session variable. This way we keep the session,
         * but the user is not logged into Tine 2.0
         * we use this to validate passwords for OpenId for example
         */
        $coreSession = Tinebase_Session::getSessionNamespace();
        unset($coreSession->Zend_Auth);
        unset($coreSession->currentAccount);
        
        return $result;
    }
    
    /**
     * change user password
     *
     * @param string $_oldPassword
     * @param string $_newPassword
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_SystemGeneric
     */
    public function changePassword($_oldPassword, $_newPassword)
    {
        if (! Tinebase_Config::getInstance()->get(Tinebase_Config::PASSWORD_CHANGE, TRUE)) {
            throw new Tinebase_Exception_AccessDenied('Password change not allowed.');
        }

        $user = Tinebase_Core::getUser();
        $loginName = $user->accountLoginName;
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . " change password for $loginName");

        if ((!($user->xprops()[Tinebase_Model_FullUser::XPROP_HAS_RANDOM_PWD] ?? false)) && !Tinebase_Auth::getInstance()->isValidPassword($loginName, $_oldPassword)) {
            throw new Tinebase_Exception_InvalidArgument('Old password is wrong.');
        }
        if ($_oldPassword == $_newPassword) {
            // @Todo translation didn work
            throw new Tinebase_Exception_SystemGeneric('The new password must be different from the old one.'); // _('The new password must be different from the old one.')
        }
        Tinebase_User::getInstance()->setPassword($user, $_newPassword, true, false);
        Tinebase_Core::get(Tinebase_Core::SESSION)->mustChangePassword = null;
        Tinebase_Core::get(Tinebase_Core::SESSION)->currentAccount->password_must_change = false;

        if ($user->xprops()[Tinebase_Model_FullUser::XPROP_HAS_RANDOM_PWD] ?? false) {
            unset($user->xprops()[Tinebase_Model_FullUser::XPROP_HAS_RANDOM_PWD]);
            Tinebase_User::getInstance()->updateUserInSqlBackend($user);
        }
    }
    
    /**
     * switch to another user's account
     *
     * @param string $loginName
     * @return boolean
     * @throws Tinebase_Exception_AccessDenied
     */
    public function changeUserAccount($loginName)
    {
        $allowedRoleChanges = Tinebase_Config::getInstance()->get(Tinebase_Config::ROLE_CHANGE_ALLOWED);
        
        if (!$allowedRoleChanges) {
            throw new Tinebase_Exception_AccessDenied('It is not allowed to switch to this account');
        }
        
        $currentAccountName = Tinebase_Core::getUser()->accountLoginName;
        
        $allowedRoleChangesArray = $allowedRoleChanges->toArray();
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ . ' ROLE_CHANGE_ALLOWED: ' . print_r($allowedRoleChangesArray, true));
        
        $user = null;
        
        if (isset($allowedRoleChangesArray[$currentAccountName])
            && in_array($loginName, $allowedRoleChangesArray[$currentAccountName])
        ) {
            $user = Tinebase_User::getInstance()->getFullUserByLoginName($loginName);
            // CalDAV / ActiveSync have no session
            Tinebase_Core::set('userAccountChanged', true);
            Tinebase_Core::set('originalAccountName', $currentAccountName);
            if (Tinebase_Session::isStarted()) {
                Tinebase_Session::getSessionNamespace()->userAccountChanged = true;
                Tinebase_Session::getSessionNamespace()->originalAccountName = $currentAccountName;
            }
        } else if (Tinebase_Session::getSessionNamespace()->userAccountChanged 
            && isset($allowedRoleChangesArray[Tinebase_Session::getSessionNamespace()->originalAccountName])
        ) {
            $user = Tinebase_User::getInstance()->getFullUserByLoginName(Tinebase_Session::getSessionNamespace()->originalAccountName);
            Tinebase_Core::set('userAccountChanged', false);
            Tinebase_Core::set('originalAccountName', null);
            Tinebase_Session::getSessionNamespace()->userAccountChanged = false;
            Tinebase_Session::getSessionNamespace()->originalAccountName = null;
        }
        
        if ($user) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
                __METHOD__ . '::' . __LINE__ . ' Switching to user account ' . $user->accountLoginName);
            
            $this->initUser($user, /* $fixCookieHeader = */ false);
            return true;
        }

        return false;
    }
    
    /**
     * logout user
     *
     * @return void
     */
    public function logout()
    {
        if ($this->_writeAccessLog) {
            if (Tinebase_Core::isRegistered(Tinebase_Core::USER) && is_object(Tinebase_Core::getUser())) {
                Tinebase_AccessLog::getInstance()->setLogout();
            }
        }
    }
    
    /**
     * gets image info and data
     * 
     * @param   string $application application which manages the image
     * @param   string $identifier identifier of image/record
     * @param   string $location optional additional identifier
     * @return  Tinebase_Model_Image
     * @throws  Tinebase_Exception_NotFound
     * @throws  Tinebase_Exception_AccessDenied the virus scan blocks the file (quarantined or scan pending)
     * @throws  Tinebase_Exception_UnexpectedValue
     */
    public function getImage($application, $identifier, $location = '')
    {
        if ($location === Tinebase_Model_Image::LOCATION_VFS) {
            $node = Tinebase_FileSystem::getInstance()->get($identifier);
            $this->_assertImageNotBlockedByAvScan($node);
            $path = Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX . Tinebase_FileSystem::getInstance()->getPathOfNode($node, /* $getPathAsString */ true);
            $image = Tinebase_ImageHelper::getImageInfoFromBlob(file_get_contents($path));

        } else if ($location === Tinebase_Model_Image::LOCATION_VFS_WATERMARK) {
            $parentNode = Tinebase_FileSystem::getInstance()->get($identifier);
            // the watermark is a copy of the image: blocked as long as the image is
            $this->_assertImageNotBlockedByAvScan($parentNode);
            $watermark = Tinebase_FileSystem_RecordAttachments::getInstance()->getWatermark($parentNode);
            $this->_assertImageNotBlockedByAvScan($watermark);
            $path = Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX . Tinebase_FileSystem::getInstance()->getPathOfNode($watermark, /* $getPathAsString */ true);
            $image = Tinebase_ImageHelper::getImageInfoFromBlob(file_get_contents($path));

        } else if ($application == 'Tinebase' && $location == Tinebase_Model_Image::LOCATION_TEMP_FILE) {
            $tempFile = Tinebase_TempFile::getInstance()->getTempFile($identifier);
            $image = Tinebase_ImageHelper::getImageInfoFromBlob(file_get_contents($tempFile->path));

        } else {
            $appController = Tinebase_Core::getApplicationInstance($application);
            if (!method_exists($appController, 'getImage')) {
                throw new Tinebase_Exception_NotFound("$application has no getImage function.");
            }
            $image = $appController->getImage($identifier, $location);
        }

        if (! $image instanceof Tinebase_Model_Image) {
            if (is_array($image)) {
                $image = new Tinebase_Model_Image($image + array(
                    'application' => $application,
                    'id' => $identifier,
                    'location' => $location
                ));
            } else {
                throw new Tinebase_Exception_UnexpectedValue('broken image');
            }
        }

        return $image;
    }

    /**
     * the same checks as the downloads of the Filemanager and WebDAV
     *
     * @throws Tinebase_Exception_NotFound the first virus scan of a new file is pending (only its uploader sees it)
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _assertImageNotBlockedByAvScan(Tinebase_Model_Tree_Node $node): void
    {
        if ($node->isHiddenByAvScan()) {
            throw new Tinebase_Exception_NotFound('image not found');
        }
        if ($node->isContentBlockedByAvScan()) {
            throw new Tinebase_Exception_AccessDenied('The file is being scanned for viruses, please try again later.');
        }
        if ($node->is_quarantined) {
            throw new Tinebase_Exception_AccessDenied('The file is quarantined.');
        }
    }
    
    /**
     * remove obsolete/outdated stuff from cache
     * notes: CLEANING_MODE_OLD -> removes obsolete cache entries (files for file cache)
     *        CLEANING_MODE_ALL -> removes complete cache structure (directories for file cache) + cache entries
     * 
     * @param string $_mode
     * @return bool
     */
    public function cleanupCache($_mode = Zend_Cache::CLEANING_MODE_OLD)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
            __METHOD__ . '::' . __LINE__ . ' Cleaning up the cache (mode: ' . $_mode . ')');
        
        Tinebase_Core::getCache()->clean($_mode);

        $cacheDir = rtrim(Tinebase_Core::getCacheDir(), '/') . '/tine20Twig/';
        if (is_dir($cacheDir)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' cleaning twig cache in ' . $cacheDir . ' ...');

            $time = time() - (Zend_Cache::CLEANING_MODE_ALL === $_mode ? -100000 /*the future -> everything*/ : (7 * 24 * 3600) /* older than one week */);
            $startTime = time();
            /** @var DirectoryIterator $di */
            foreach (new DirectoryIterator($cacheDir) as $di) {
                if (!str_contains($di->getFilename(), '.') && $di->isDir()) {
                    /** @var DirectoryIterator $fileIterator */
                    foreach (new DirectoryIterator($cacheDir . $di->getFilename()) as $fileIterator) {
                        if ($fileIterator->isFile() && $fileIterator->getCTime() < $time) {
                            unlink($fileIterator->getPathname());
                        }
                    }
                    if (time() - $startTime > 3600) break; // we do this for one hour max
                }
            }
        }

        return true;
    }
    
    /**
     * cleanup old sessions files => needed only for filesystems based sessions
     *
     * @return bool
     */
    public function cleanupSessions()
    {
        $config = Tinebase_Core::getConfig();
        $backendType = Tinebase_Session_Abstract::getConfiguredSessionBackendType();
        
        if (str_starts_with((string) $backendType, 'File')) {
            $maxLifeTime = ($config->session && $config->session->lifetime) ? $config->session->lifetime : 86400;
            $path = Tinebase_Session_Abstract::getSessionDir();
            
            $unlinked = 0;
            try {
                $dir = new DirectoryIterator($path);
            } catch (Exception $e) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                    __METHOD__ . '::' . __LINE__ . " Could not cleanup sessions");
                Tinebase_Exception::log($e);
                return false;
            }
            
            foreach ($dir as $fileinfo) {
                if (!$fileinfo->isDot() && !$fileinfo->isLink() && $fileinfo->isFile()) {
                    if ($fileinfo->getMTime() < Tinebase_DateTime::now()->getTimestamp() - $maxLifeTime) {
                        unlink($fileinfo->getPathname());
                        $unlinked++;
                    }
                }
            }
            
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
                __METHOD__ . '::' . __LINE__ . " Deleted $unlinked expired session files");
            
            Tinebase_Config::getInstance()->set(Tinebase_Config::LAST_SESSIONS_CLEANUP_RUN, Tinebase_DateTime::now()->toString());
        }

        return true;
    }
    
    /**
     * spy function for unittesting of queue workers
     * 
     * this function writes the number of executions of itself in the given 
     * file and optionally sleeps a given time
     * 
     * @param string  $filename
     * @param int     $sleep
     * @param int     $fail
     */
    public function testSpy($filename=NULL, $sleep=0, $fail=NULL)
    {
        $filename = $filename ?: '/tmp/'.__METHOD__;
        $counter = file_exists($filename) ? (int) file_get_contents($filename) : 0;
        
        file_put_contents($filename, ++$counter);
        
        if ($sleep) {
            sleep($sleep);
        }
        
        if ($fail && (int) $counter <= $fail) {
            throw new Exception('spy failed on request');
        }
        
        return;
    }
    
    /**
     * handle events for Tinebase
     * 
     * @param Tinebase_Event_Abstract $_eventObject
     */
    protected function _handleEvent(Tinebase_Event_Abstract $_eventObject)
    {
        switch ($_eventObject::class) {
            case Admin_Event_DeleteGroup::class:
                foreach ($_eventObject->groupIds as $groupId) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . ' Removing role memberships of group ' .$groupId );
                    
                    $roleIds = Tinebase_Acl_Roles::getInstance()->getRoleMemberships($groupId, Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP);
                    foreach ($roleIds as $roleId) {
                        Tinebase_Acl_Roles::getInstance()->removeRoleMember($roleId, array(
                            'id'   => $groupId,
                            'type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                        ));
                    }
                }
                break;

            case Tinebase_Event_User_Login::class:
                if (null !== $_eventObject->password && ($userCtrl = Tinebase_User::getInstance()) instanceof Tinebase_User_Interface_SyncAble
                        && Tinebase_Config::getInstance()->{Tinebase_Config::USERBACKEND}->{Tinebase_Config::SYNCOPTIONS}->{Tinebase_Config::SYNC_USER_OF_GROUPS}
                        && !$userCtrl->isReadOnlyUser($_eventObject->user->getId())) {
                    $userCtrl->setPasswordInSyncBackend($_eventObject->user, $_eventObject->password);
                }
                break;
        }
    }
    
    /**
     * update access log entry if needed
     * 
     * @param Tinebase_Model_FullUser $user
     * @param Tinebase_Model_AccessLog $accessLog
     */
    protected function _updateAccessLog(Tinebase_Model_FullUser $user, Tinebase_Model_AccessLog $accessLog)
    {
        if (Zend_Auth_Result::SUCCESS === $accessLog->result &&
            (ActiveSync_Server_Http::REQUEST_TYPE === $accessLog->clienttype ||
                Tinebase_Server_WebDAV::REQUEST_TYPE === $accessLog->clienttype)) {
            $oldAccessLog = Tinebase_AccessLog::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_AccessLog::class, [
                [TMFA::FIELD => 'ip', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $accessLog->ip],
                [TMFA::FIELD => 'login_name', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $accessLog->login_name],
                [TMFA::FIELD => 'account_id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $accessLog->account_id],
                [TMFA::FIELD => 'clienttype', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $accessLog->clienttype],
                [TMFA::FIELD => 'user_agent', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $accessLog->user_agent],
                [TMFA::FIELD => 'lo', TMFA::OPERATOR => 'isnull', TMFA::VALUE => true],
                [TMFA::FIELD => 'li', TMFA::OPERATOR => 'after', TMFA::VALUE => Tinebase_DateTime::now()->subSecond(Tinebase_Session_Abstract::getSessionLifetime())],
            ]))->getFirstRecord();
            if (null !== $oldAccessLog) {
                $accessLog = $oldAccessLog;
            }
        }
        if (! $accessLog->getId()) {
            $user->setLoginTime($accessLog->ip);
            if ($this->_writeAccessLog) {
                $accessLog->setId(Tinebase_Record_Abstract::generateUID());
                $accessLog = Tinebase_AccessLog::getInstance()->create($accessLog);
            }
        }
        
        Tinebase_Core::set(Tinebase_Core::USERACCESSLOG, $accessLog);
    }
    
    /**
     * update credential cache
     * 
     * @param string $loginName
     * @param string $password
     * @param bool $saveInSession
     */
    public function updateCredentialCache($loginName, $password, bool $saveInSession = true)
    {
        $credentialCache = Tinebase_Auth_CredentialCache::getInstance()->cacheCredentials($loginName, $password,
            saveInSession: $saveInSession);
        Tinebase_Core::set(Tinebase_Core::USERCREDENTIALCACHE, $credentialCache);
    }
    
    /**
     * validate is authentication was successful, user object is available and user is not expired
     * 
     * @param Zend_Auth_Result $authResult
     * @param Tinebase_Model_AccessLog $accessLog
     * @return boolean|Tinebase_Model_FullUser
     *
     * @todo DRY!
     */
    protected function _validateAuthResult(Zend_Auth_Result $authResult, Tinebase_Model_AccessLog $accessLog)
    {
        // authentication failed
        if ($accessLog->result !== Tinebase_Auth::SUCCESS) {
            $this->_loginFailed($authResult, $accessLog);
            return false;
        }
        
        // try to retrieve user from accounts backend
        $user = $this->_getLoginUser($authResult->getIdentity(), $accessLog);
        if ($accessLog->result !== Tinebase_Auth::SUCCESS || !$user) {

            if ($user) {
                $accessLog->account_id = $user->getId();
            }
            $this->_loginFailed($authResult, $accessLog);
            return false;
        }
        
        // check if user is expired or blocked
        $this->_checkUserStatus($user, $accessLog);
        if ($accessLog->result !== Tinebase_Auth::SUCCESS) {
            $this->_loginFailed($authResult, $accessLog);
            return false;
        }

        $this->_checkUserLicense($user, $accessLog);
        if ($accessLog->result !== Tinebase_Auth::SUCCESS) {
            $this->_loginFailed($authResult, $accessLog);
            return false;
        }

        try {
            $this->_validateSecondFactor($accessLog, $user);
        } catch (Tinebase_Exception_AreaUnlockFailed $teauf) {
            $accessLog->result = Tinebase_Auth::FAILURE;
            $mfaAuthResult = new Zend_Auth_Result(
                Tinebase_Auth::FAILURE,
                $authResult->getIdentity(),
                [$teauf->getMessage()]
            );
            $this->_loginFailed($mfaAuthResult, $accessLog);
            throw $teauf;
        }

        return $user;
    }

    public function passwordLessLogin(Tinebase_Model_FullUser $user, ?string $userMFACfgId, ?string $userMFApwd, string $clientIdString): bool
    {
        if (!$user->mfa_configs instanceof Tinebase_Record_RecordSet) {
            return false;
        }

        if (null !== $userMFACfgId) {
            if (!($mfaCfg = $user->mfa_configs->getById($userMFACfgId))) {
                return false;
            }
            try {
                /** @var Tinebase_Model_MFA_UserConfig $mfaCfg */
                $mfa = Tinebase_Auth_MFA::getInstance($mfaCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID});
            } catch (Tinebase_Exception_Backend) {
                return false;
            }

            if ($mfa->getConfig()->{Tinebase_Model_MFA_Config::FLD_ALLOW_PWD_LESS_LOGIN} && $mfa->validate($userMFApwd, $mfaCfg)) {
                return $this->processLoginAuthResult(
                    loginName:  $user->accountLoginName,
                    request: Tinebase_Core::get(Tinebase_Core::REQUEST),
                    clientIdString: $clientIdString
                );
            }

            //return false;
            //we fall through and use the outer return false ... to make phpstan happy
        } else {
            $availableUserMFAcfgs = $user->mfa_configs->filter(fn (Tinebase_Model_MFA_UserConfig $uCfg) =>
                Tinebase_Auth_MFA::getInstance($uCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID})->getConfig()->{Tinebase_Model_MFA_Config::FLD_ALLOW_PWD_LESS_LOGIN});

            if (0 === $availableUserMFAcfgs->count()) {
                return false;
            }

            $this->_throwMFAException(new Tinebase_Model_AreaLockConfig([Tinebase_Model_AreaLockConfig::FLD_AREA_NAME => Tinebase_Model_AreaLockConfig::AREA_LOGIN], true),
                $availableUserMFAcfgs, $user);
        }

        return false;
    }

    /**
     * @param Tinebase_Model_AccessLog $accessLog
     * @param Tinebase_Model_FullUser $user
     * @return bool
     */
    public function _validateSecondFactor(Tinebase_Model_AccessLog $accessLog, Tinebase_Model_FullUser $user): void
    {
        $required = false;
        $areaLock = Tinebase_AreaLock::getInstance();
        $userConfigIntersection = new Tinebase_Record_RecordSet(Tinebase_Model_MFA_UserConfig::class);
        if ($areaLock->hasLock(Tinebase_Model_AreaLockConfig::AREA_LOGIN)) {
            if (Tinebase_Auth_MFA::checkMFABypass()) {
                if ($this->_forceUnlockLoginArea) {
                    $areaLock->forceUnlock(Tinebase_Model_AreaLockConfig::AREA_LOGIN);
                }
                return;
            }

            /** @var Tinebase_Model_AreaLockConfig $areaConfig */
            foreach ($areaLock->getAreaConfigs(Tinebase_Model_AreaLockConfig::AREA_LOGIN) as $areaConfig) {
                if (Tinebase_Model_AreaLockConfig::POLICY_REQUIRED ===
                        $areaConfig->{Tinebase_Model_AreaLockConfig::FLD_POLICY}) {
                    $required = true;
                }
                $userConfigIntersection->mergeById($areaConfig->getUserMFAIntersection($user));
            }

            // user has no 2FA config -> currently its sort of optional -> no check
            if (!$required && $this->_forceUnlockLoginArea && count($userConfigIntersection->mfa_configs) === 0) {
                Tinebase_Core::get(Tinebase_Core::SESSION)->encourage_mfa = true;
                $areaLock->forceUnlock(Tinebase_Model_AreaLockConfig::AREA_LOGIN);
                return;
            }
        }

        if (($accessLog->clienttype !== Tinebase_Frontend_Json::REQUEST_TYPE &&
                $accessLog->clienttype !== self::PAM_VALIDATE_REQUEST_TYPE &&
                $accessLog->clienttype !== SSO_Controller::OIDC_AUTH_REQUEST_TYPE
            ) ||
                ! $areaLock->hasLock(Tinebase_Model_AreaLockConfig::AREA_LOGIN) ||
                ! $areaLock->isLocked(Tinebase_Model_AreaLockConfig::AREA_LOGIN)
        ) {
            // no login lock or non json access
            return;
        }

        $areaConfig = $areaLock->getLastAuthFailedAreaConfig();

        $context = $this->getRequestContext();
        $mfaId = $context['MFAId'];
        $password = $context['MFAPassword'];

        // check if FE send mfa or if we only have one 2FA configured anyway
        if ((!empty($mfaId) && $userConfigIntersection->getById($mfaId)) || (1 === $userConfigIntersection->count() &&
                ($mfaId = $userConfigIntersection->getFirstRecord()->getId()))) {
            $userCfg = $userConfigIntersection->getById($mfaId);
            // FE send provider and password -> validate it
            if (!empty($password)) {
                foreach ($areaLock->getAreaConfigs(Tinebase_Model_AreaLockConfig::AREA_LOGIN)->filter(fn($rec) => in_array($userCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID}, $rec->{Tinebase_Model_AreaLockConfig::FLD_MFAS})) as $areaCfg) {
                    if (!$areaLock->hasValidAuthOf($areaCfg)) {
                        $areaLock->unlock(
                            $areaCfg->{Tinebase_Model_AreaLockConfig::FLD_AREA_NAME},
                            $mfaId,
                            $password,
                            $user
                        );
                        $mfaAdapter = Tinebase_Auth_MFA::getInstance(
                            $userCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID}
                        )->getAdapter();
                        $this->_secondFactorAmr =
                            $mfaAdapter instanceof Tinebase_Auth_MFA_AuthMethodReferencesInterface
                                ? $mfaAdapter->getAuthMethodReferences() : [];
                        break;
                    }
                }
                return;
            } else {
                if (!Tinebase_Auth_MFA::getInstance($userCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID})
                        ->sendOut($userCfg, $user)) {
                    throw new Tinebase_Exception_SystemGeneric(Tinebase_Translation::getTranslation()
                        ->_('MFA send out failed, please try again or check with your system administrator'));
                } else {
                    // success, FE to render input field
                    $this->_throwMFAException($areaConfig, new Tinebase_Record_RecordSet(
                        Tinebase_Model_MFA_UserConfig::class, [$userCfg]), $user);
                }
            }
        } else {
            // FE to render selection which 2FA to use
            $this->_throwMFAException($areaConfig, $areaConfig->getUserMFAIntersection($user), $user);
        }

        // must never reach this
        assert(false, 'should return true or throw, line must not be reached');
    }

    /**
     * check user license
     *
     * @param $user
     * @param $accessLog
     * @return bool
     * @throws Tinebase_Exception_NotFound
     */
    protected function _checkUserLicense($user, $accessLog)
    {
        // only check license for first request of sync session
        if ($this->_isSyncClient($accessLog) && $accessLog->getId()) {
            return true;
        }

        try {
            $oldUser = Tinebase_Core::getUser();
            Tinebase_Core::setUser($user);

            $license = Tinebase_License::getInstance();
            if ($license->isLicenseAvailable() && !$license->isValid()) {
                $accessLog->result = Tinebase_Auth::LICENSE_EXPIRED;
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                        . ' Account: ' . $user->accountLoginName . ' login failed: license is expired');
                }
                return false;
            }

            if (!$license->checkUserLimit($user)) {
                $accessLog->result = Tinebase_Auth::LICENSE_USER_LIMIT_REACHED;
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . ' Account: ' . $user->accountLoginName . ' login failed: license user limit is reached');
                return false;
            }

            return true;
        } finally {
            if ($oldUser)
                Tinebase_Core::setUser($oldUser);
            else
                Tinebase_Core::unsetUser();
        }
    }

    /**
     * returns true if user account has been changed
     * 
     * @return boolean
     */
    public function userAccountChanged()
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ .' check if userAccountChanged');

        try {
            $session = Tinebase_Session::getSessionNamespace();
            return ($session instanceof Zend_Session_Namespace && isset($session->userAccountChanged))
                ? $session->userAccountChanged
                : false;
        } catch (Zend_Session_Exception) {
            return !! Tinebase_Core::get('userAccountChanged');
        }
    }

    /**
     * rebuild paths
     *
     * @return bool
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_NotFound
     */
    public function rebuildPaths()
    {
        if (true !== Tinebase_Config::getInstance()->featureEnabled(Tinebase_Config::FEATURE_SEARCH_PATH)) {
            Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' search paths are not enabled');
            return false;
        }

        $applications = Tinebase_Application::getInstance()->getApplications();
        foreach ($applications as $application) {
            try {
                $app = Tinebase_Core::getApplicationInstance($application, '', true);
            } catch (Tinebase_Exception_NotFound $tenf) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $tenf->getMessage());
                continue;
            } catch (Tinebase_Exception_AccessDenied $tead) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $tead->getMessage());
                continue;
            }

            if (! $app instanceof Tinebase_Controller_Abstract) {
                continue;
            }

            $pathModels = $app->getModelsUsingPaths();
            if (!is_array($pathModels)) {
                $pathModels = array();
            }
            foreach($pathModels as $pathModel) {
                $controller = Tinebase_Core::getApplicationInstance($pathModel, '', true);

                $_filter = $pathModel . 'Filter';
                $_filter = new $_filter();

                $iterator = new Tinebase_Record_Iterator(array(
                    'iteratable' => $this,
                    'controller' => $controller,
                    'filter' => $_filter,
                    'options' => array('getRelations' => true),
                    'function' => 'rebuildPathsIteration',
                ));
                $result = $iterator->iterate();

                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                    if (false === $result) {
                        $result['totalcount'] = 0;
                    }
                    Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Build paths for ' . $result['totalcount'] . ' records of ' . $pathModel);
                }
            }
        }

        Tinebase_TransactionManager::getInstance()->resetTransactions();
        /** @phpstan-ignore-next-line */
        Tinebase_Record_Path::getInstance()->getBackend()->executeDelayed();
        Tinebase_Path_Backend_Sql::optimizePathsTable();

        return true;
    }

    /**
     * rebuild paths for multiple records in an iteration
     * @see Tinebase_Record_Iterator / self::rebuildPaths()
     *
     * @param Tinebase_Record_RecordSet $records
     */
    public function rebuildPathsIteration(Tinebase_Record_RecordSet $records)
    {
        /** @var Tinebase_Record_Interface $record */
        foreach ($records as $record) {
            try {
                Tinebase_Record_Path::getInstance()->rebuildPaths($record);
            } catch (Exception $e) {
                Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' record path building failed: '
                    . $e->getMessage() . PHP_EOL
                    . $e->getTraceAsString() . PHP_EOL
                    . $record->toArray());
            }
        }
    }

    /**
     * @return bool
     */
    public function cleanAclTables()
    {
        $treeNodeAcl = new Tinebase_Backend_Sql_Grants(array(
            'modelName' => Tinebase_Model_Grants::class,
            'tableName' => 'tree_node_acl',
            'recordTable' => 'tree_nodes'
        ));
        $treeNodeAcl->cleanGrants();

        $persistentFilterAcl = new Tinebase_Backend_Sql_Grants(array(
            'modelName' => Tinebase_Model_PersistentFilterGrant::class,
            'tableName' => 'filter_acl',
            'recordTable' => 'filter'
        ));
        $persistentFilterAcl->cleanGrants();

        $containerAcl = new Tinebase_Backend_Sql_Grants(array(
            'modelName' => Tinebase_Model_Grants::class,
            'tableName' => 'container_acl',
            'recordTable' => 'container',
            'recordColumn' => 'container_id'
        ));
        $containerAcl->cleanGrants();

        return true;
    }

    public static function addFastRoutes(\FastRoute\RouteCollector $r): void {
        $r->addGroup('', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/favicon[/{size}[/{ext}]]', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'getFavicon', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Favicon of the installation')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Favicon of the installation',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());

            $routeCollector->get('/logo[/{type}[/{size}[/{colorSchema}[/{mime:.*}]]]]', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'getLogo', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Logo of the installation')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Logo of the installation',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());

            $routeCollector->get('/health', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'healthCheck', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_IP],
                Tinebase_Expressive_RouteHandler::PUBLIC_SWITCH => [
                    'type' => Tinebase_Expressive_RouteHandler::SWITCH_CONFIG,
                    'app' => Tinebase_Config::APP_NAME,
                    'name' => Tinebase_Config::ALLOWEDHEALTHCHECKIPS,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Health check for monitoring and load balancers')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Health check for monitoring and load balancers',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());

            $routeCollector->post('/authPAM/validate', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicPostAuthPAMvalidate', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_CREDENTIALS],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Tinebase_Model_FullUser::class => 'read',
                    Tinebase_Model_AccessLog::class => 'write',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_TOKEN_USER,
                // _('Password and MFA check for the PAM module')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Password and MFA check for the PAM module',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE_CALLBACK => [Tinebase_Controller::class, 'ignoreSSOpamMaintenanceMode'],
            ]))->toArray());

            $routeCollector->get('/metrics[/{apiKey}]', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'getStatusMetrics', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_API_KEY],
                Tinebase_Expressive_RouteHandler::PUBLIC_SWITCH => [
                    'type' => Tinebase_Expressive_RouteHandler::SWITCH_CONFIG,
                    'app' => Tinebase_Config::APP_NAME,
                    'name' => Tinebase_Config::METRICS_API_KEY,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Tinebase_Model_FullUser::class => 'read',
                    Tinebase_Model_Tree_Node::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Usage metrics (users, storage) for monitoring')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Usage metrics (users, storage) for monitoring',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());

            $routeCollector->get('/status.php', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'publicStatusPhpApi', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Server status for ownCloud / Nextcloud sync clients')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Server status for ownCloud / Nextcloud sync clients',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());
        });

        $r->addGroup('/Tinebase', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/_status[/{apiKey}]', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'getStatus', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_API_KEY],
                Tinebase_Expressive_RouteHandler::PUBLIC_SWITCH => [
                    [
                        'type' => Tinebase_Expressive_RouteHandler::SWITCH_CONFIG,
                        'app' => Tinebase_Config::APP_NAME,
                        'name' => Tinebase_Config::STATUS_INFO,
                    ],
                    [
                        'type' => Tinebase_Expressive_RouteHandler::SWITCH_CONFIG,
                        'app' => Tinebase_Config::APP_NAME,
                        'name' => Tinebase_Config::STATUS_API_KEY,
                    ],
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Status of the installation (action queue) for monitoring')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Status of the installation (action queue) for monitoring',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());

            $routeCollector->addRoute(['GET', 'POST'], '/export/{definitionId}', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Export_Abstract::class, 'expressiveApi'))->toArray());

            $routeCollector->post('/sendSupportRequest', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'postSendSupportRequest', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_SWITCH => [
                    'type' => Tinebase_Expressive_RouteHandler::SWITCH_CONFIG,
                    'app' => Tinebase_Config::APP_NAME,
                    'name' => Tinebase_Config::SUPPORT_REQUEST_NOTIFICATION_ROLE,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Tinebase_Model_FullUser::class => 'read',
                    Tinebase_Model_Role::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Support request to the admins when no SMS code arrives')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Support request to the admins when no SMS code arrives',
            ]))->toArray());
        });

        $r->addGroup('/autodiscover', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->post('/autodiscover.xml', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicApiMSAutodiscoverXml', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_SWITCH => [
                    'type' => Tinebase_Expressive_RouteHandler::SWITCH_FEATURE,
                    'app' => Tinebase_Config::APP_NAME,
                    'name' => Tinebase_Config::FEATURE_AUTODISCOVER,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Autodiscover of the server settings for Outlook and mobile devices')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Autodiscover of the server settings for Outlook and mobile devices',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());
        });

        $r->addGroup('/Autodiscover', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->post('/Autodiscover.xml', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicApiMSAutodiscoverXml', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_SWITCH => [
                    'type' => Tinebase_Expressive_RouteHandler::SWITCH_FEATURE,
                    'app' => Tinebase_Config::APP_NAME,
                    'name' => Tinebase_Config::FEATURE_AUTODISCOVER,
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Autodiscover of the server settings for Outlook and mobile devices')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Autodiscover of the server settings for Outlook and mobile devices',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());
        });
        $r->addGroup('/.well-known', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/webfinger', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Webfinger::class, 'handlePublicGet', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('WebFinger discovery (OpenID Connect issuer)')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'WebFinger discovery (OpenID Connect issuer)',
                Tinebase_Expressive_RouteHandler::IGNORE_MAINTENANCE_MODE => true,
            ]))->toArray());
        });

        $r->addGroup('/ocs/v2.php/cloud', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/user', (new Tinebase_Expressive_RouteHandler(
                Tinebase_OwncloudAPI::class, 'getUser', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_CREDENTIALS],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Tinebase_Model_FullUser::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS =>
                    Tinebase_Expressive_RouteHandler::ACTS_AS_TOKEN_USER,
                // _('User info for ownCloud / Nextcloud sync clients')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'User info for ownCloud / Nextcloud sync clients',
            ]))->toArray());

            $routeCollector->get('/capabilities', (new Tinebase_Expressive_RouteHandler(
                Tinebase_OwncloudAPI::class, 'getCapabilities', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Capabilities for ownCloud / Nextcloud sync clients')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION =>
                    'Capabilities for ownCloud / Nextcloud sync clients',
            ]))->toArray());
        });

        $r->addGroup('/view', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('[/{path:.+}]', (new Tinebase_Expressive_RouteHandler(
                Tinebase_Controller::class, 'publicPrivacyPolicy', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    Addressbook_Model_Contact::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Privacy policy page')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Privacy policy page',
            ]))->toArray());
        });
    }

    public function publicPrivacyPolicy(?string $path = null): \Psr\Http\Message\ResponseInterface
    {
        $locale = Tinebase_Core::getLocale();
        $jsFiles[] = "index.php?method=Tinebase.getJsTranslations&locale={$locale}&app=Tinebase";

        $allowedPages = [
            'privacy-policy' => 'privacy',
        ];

        $context = [
            'lang' => $locale,
            'requiredPublicPagesConfig' => false,
        ];

        // Check if it's a static page
        if (isset($allowedPages[$path])) {
            $template = $allowedPages[$path];
            return Tinebase_Frontend_Http_SinglePageApplication::getClientHTML($jsFiles,
                Tinebase_Config::APP_NAME,
                "$template.html.twig", context: $context);
        }

        $response = new \Laminas\Diactoros\Response(status: 404, headers: [
            'Content-Type' => 'application/json',
        ]);
        $response->getBody()->write(json_encode([
            'error' => 'Not found'
        ]));
        return $response;
    }

    public function publicStatusPhpApi(): \Psr\Http\Message\ResponseInterface
    {
        $response = new \Laminas\Diactoros\Response(headers: [
            'Content-Type' => 'application/json',
        ]);
        $response->getBody()->write(json_encode([
            'installed'     => true,
            'version'       => '10.0.10.4',
            'versionstring' => '10.0.10',
            'maintenance'   => false,
            'edition'       => '',
            'productname'   => Tinebase_Config::getInstance()->{Tinebase_Config::BRANDING_TITLE}
        ]));
        return $response;
    }

    public function postSendSupportRequest(): \Psr\Http\Message\ResponseInterface
    {
        try {
            $roleName = Tinebase_Config::getInstance()->{Tinebase_Config::SUPPORT_REQUEST_NOTIFICATION_ROLE};

            if (!$roleName) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Admin role is not configured , skip sending support request' . PHP_EOL);
                return new \Laminas\Diactoros\Response;
            }

            /** @var \Psr\Http\Message\ServerRequestInterface $request */
            $request = Tinebase_Core::getContainer()->get(\Psr\Http\Message\RequestInterface::class);
            $post = json_decode((string)$request->getBody(), true);
            if (!is_array($post) || !($post['message'] ?? false)) {
                return new \Laminas\Diactoros\Response(status: 400);
            }

            // TODO FIXME make sure msg is pure text, no potentially malicious email content
            $user = Tinebase_User::getInstance()->getUserByLoginName($post['accountLoginName']);

            $adminRole = Tinebase_Acl_Roles::getInstance()->getRoleByName($roleName);
            $recipientIds = Tinebase_Role::getInstance()->getRoleMembersAccounts($adminRole->getId());
            $recipients = Tinebase_User::getInstance()->getMultiple(array_unique($recipientIds), Tinebase_Model_FullUser::class)
                ->contact_id;

            $locale = Tinebase_Translation::getLocale(Tinebase_Core::getPreference()->getValueForUser(Tinebase_Preference::LOCALE,
                $user->accountId));
            $translate = Tinebase_Translation::getTranslation(_locale: $locale);
            $subject = $translate->_('Support Request');
            $messagePlain = strip_tags($post['message']);

            Tinebase_Notification::getInstance()->send(
                $user,
                $recipients,
                $subject,
                $messagePlain
            );
            $response = new \Laminas\Diactoros\Response();
            $response->getBody()->write(json_encode(['success' => true]));
            return new $response;
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        }
        return (new \Laminas\Diactoros\Response(status: 500));
    }

    public static function ignoreSSOpamMaintenanceMode(): bool
    {
        return static::hasMaintenanceModeFlag(Tinebase_Config::MAINTENANCE_MODE_FLAG_ALLOW_SSO_PAM);
    }

    public function publicPostAuthPAMvalidate(): \Psr\Http\Message\ResponseInterface
    {
        try {
            /** @var \Psr\Http\Message\ServerRequestInterface $request */
            $request = Tinebase_Core::getContainer()->get(\Psr\Http\Message\RequestInterface::class);

            if (!($body = json_decode($request->getBody()->getContents(), true)) || !isset($body['user']) ||
                    (!isset($body['pass']) && !isset($body['password']))) {
                return $this->_publicPostAuthPAMvalidateReturnError('bad request, json body needs to have user and password');
            }

            if (isset($body['pass'])) {
                Tinebase_Exception::log(new Tinebase_Exception('pass is legacy and NEEDS to be replaced by caller, use password instead!'));
                $password = $body['pass'];
            } else {
                $password = $body['password'];
            }

            try {
                $user = Tinebase_User::getInstance()->getFullUserByLoginName($body['user']);
            } catch (Tinebase_Exception_NotFound) {
                return $this->_publicPostAuthPAMvalidateReturnStatus(false);
            }
            if (isset($body['required-group'])) {
                try {
                    $group = Tinebase_Group::getInstance()->getGroupByName($body['required-group']);
                } catch (Tinebase_Exception_Record_NotDefined) {
                    return $this->_publicPostAuthPAMvalidateReturnError('required group does not exist');
                }
                if (!in_array($group->getId(), Tinebase_Group::getInstance()->getGroupMemberships($user))) {
                    return $this->_publicPostAuthPAMvalidateReturnStatus(false);
                }
            }

            $areaLock = Tinebase_AreaLock::getInstance();
            $userConfigIntersection = new Tinebase_Record_RecordSet(Tinebase_Model_MFA_UserConfig::class);
            /** @var Tinebase_Model_AreaLockConfig $areaConfig */
            foreach ($areaLock->getAreaConfigs(Tinebase_Model_AreaLockConfig::AREA_LOGIN) as $areaConfig) {
                $userConfigIntersection->mergeById($areaConfig->getUserMFAIntersection($user));
            }

            if (0 === $userConfigIntersection->count()) {
                return $this->_publicPostAuthPAMvalidateReturnStatus(false);
            }

            /** @var Tinebase_Model_MFA_UserConfig $uConf */
            foreach ($userConfigIntersection as $uConf) {
                if (null === ($mfaLength = Tinebase_Auth_MFA::getInstance(
                        $uConf->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID})->getAdapter()->getClientPasswordLength())) {
                    if (null === ($mfaLength = $uConf->{Tinebase_Model_MFA_UserConfig::FLD_CONFIG}->getClientPasswordLength())) {
                        continue;
                    }
                }
                if (strlen((string) $password) <= $mfaLength) {
                    continue;
                }
                if (Tinebase_Auth::getInstance()->authenticate($body['user'], substr((string) $password, 0, 0 - $mfaLength))
                        ->getCode() !== Tinebase_Auth::SUCCESS) {
                    continue;
                }

                $this->setRequestContext([
                    'MFAPassword' => substr((string) $password, 0 - $mfaLength),
                    'MFAId' => $uConf->getId(),
                ]);

                try {
                    if ($this->login($body['user'], substr((string) $password, 0, 0 - $mfaLength), Tinebase_Core::getRequest(), self::PAM_VALIDATE_REQUEST_TYPE)) {
                        return $this->_publicPostAuthPAMvalidateReturnStatus(true);
                    }
                } catch (Tinebase_Exception_AreaUnlockFailed) {
                    $this->_publicPostAuthPAMvalidateReturnStatus(false);
                }
            }

            return $this->_publicPostAuthPAMvalidateReturnStatus(false);
        } catch (Tinebase_Exception_MaintenanceMode) {
            return $this->_publicPostAuthPAMvalidateReturnError('maintenance mode is on');
        } catch (Exception) {
            return $this->_publicPostAuthPAMvalidateReturnError('internal server error');
        }
    }

    protected function _publicPostAuthPAMvalidateReturnStatus(bool $value): \Laminas\Diactoros\Response
    {
        return (new \Laminas\Diactoros\Response('php://memory', 200))
            ->withAddedHeader('Content-Type', 'application/json')
            ->withBody(
                (new \Laminas\Diactoros\StreamFactory())->createStream(
                    json_encode(['login-success' => $value])
                )
            );
    }

    protected function _publicPostAuthPAMvalidateReturnError(string $msg): \Laminas\Diactoros\Response
    {
        return (new \Laminas\Diactoros\Response('php://memory', 200))
            ->withAddedHeader('Content-Type', 'application/json')
            ->withBody(
                (new \Laminas\Diactoros\StreamFactory())->createStream(
                    json_encode(['error' => ['message' => $msg]])
                )
            );
    }

    /**
     * @return \Laminas\Diactoros\Response
     * @throws Tinebase_Exception_AccessDenied
     *
     * @todo replace with "healthCheck"?
     */
    public function getStatus($apiKey = null)
    {
        if (! Tinebase_Config::getInstance()->get(Tinebase_Config::STATUS_INFO) || ! Tinebase_Config::getInstance()->get(Tinebase_Config::STATUS_API_KEY)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' No API key configured');

            return new \Laminas\Diactoros\Response\EmptyResponse();
        }

        if ($apiKey !== Tinebase_Config::getInstance()->get(Tinebase_Config::STATUS_API_KEY, false)) {
            throw new Tinebase_Exception_AccessDenied('Not authorized. Invalid API Key.');
        }

        // @todo fetch more status info

        $data = [
            'actionqueue' => Tinebase_ActionQueue::getStatus(),
        ];
        $response = new \Laminas\Diactoros\Response\JsonResponse($data);
        return $response;
    }

    /**
     * @return \Laminas\Diactoros\Response
     * @throws Tinebase_Exception_AccessDenied
     */
    public function getStatusMetrics($apiKey = null)
    {
        $apiKeyCfg = Tinebase_Config::getInstance()->get(Tinebase_Config::METRICS_API_KEY, false);
        if (!$apiKeyCfg) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' No API key configured');
            return new \Laminas\Diactoros\Response\EmptyResponse();
        }

        if ($apiKey !== $apiKeyCfg) {
            throw new Tinebase_Exception_AccessDenied('Not authorized. Invalid metrics API Key.');
        }
        
        $data = [];
        foreach (Tinebase_Application::getInstance()->getApplications() as $application) {
            $appControllerName = $application->name . '_Controller';
            if (class_exists($appControllerName)) {
                $appController = call_user_func($appControllerName . '::getInstance');
                if (method_exists($appController, 'metrics')) {
                    $metricsData = $appController->metrics();
                    $data = array_merge($data, $metricsData);
                }
            }
        }

        return new \Laminas\Diactoros\Response\JsonResponse($data);
    }

    /**
     * get application metrics
     *
     * @return array
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    public function metrics(): array
    {
        $data = [
            'activeUsers' => Tinebase_User::getInstance()->getActiveUserCount(),
            'nonSystemUsers' => Tinebase_User::getInstance()->countNonSystemUsers(),
            'quotas' => Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA}->toArray(),
        ];

        $fileSystem = Tinebase_FileSystem::getInstance();
        $rootPath = $fileSystem->getApplicationBasePath('Tinebase');
        $fileSystemStorage = $fileSystem->getEffectiveAndLocalQuota($fileSystem->stat($rootPath));
        $data = array_merge($data, ['fileStorage' => $fileSystemStorage['effectiveUsage']]);

        if (Tinebase_EmailUser::manages(Tinebase_Config::IMAP)) {
            try {
                $imapBackend = Tinebase_EmailUser::getInstance();
            } catch (Tinebase_Exception_Backend) {
                $imapBackend = null;
            }

            if ($imapBackend instanceof Tinebase_EmailUser_Imap_Dovecot) {
                $imapUsageQuota = $imapBackend->getTotalUsageQuota();
                $emailStorage = $imapUsageQuota['mailQuota'];
                $data = array_merge($data, ['emailStorage' => $emailStorage]);

                // there are tine instances without felamimail that still have system mailaccounts
                // we need to get the number of mail accounts from the users
                $usersWithSystemAccount = 0;
                foreach (Tinebase_User::getInstance()->getUsers() as $user) {
                    $systemEmailUser = Tinebase_EmailUser_XpropsFacade::getEmailUserFromRecord($user);
                    if ($imapBackend->userExists($systemEmailUser)) {
                        $usersWithSystemAccount++;
                    }
                }
                $data = array_merge($data, ['usersWithSystemAccount' => $usersWithSystemAccount]);
            }
        }
        
        return $data;
    }

    /**
     * return tine20 health (json encoded)
     * - status can be one of [pass, fail, warn]
     * - returns http error code 500 on fail
     * - checks: config, db, temp dir, files dir
     * - client ip address needs to be in Tinebase_Config::ALLOWEDHEALTHCHECKIPS
     * - returns 503 if maintenance mode is ond and MAINTENANCE_MODE_HEALTH_CHECK = true
     *
     * @return \Laminas\Diactoros\Response
     *
     * @todo add cache check (see \Tinebase_Frontend_Cli::monitoringCheckCache + add $this->checkCache())
     * @todo use api key instead of client whitelist?
     */
    public function healthCheck()
    {
        $clientIp = Tinebase_Core::getRequest()->getRemoteAddress();
        if (! in_array($clientIp, Tinebase_Config::getInstance()->{Tinebase_Config::ALLOWEDHEALTHCHECKIPS})) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE))
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' client ip not allowed: '
                    . $clientIp);
            return new \Laminas\Diactoros\Response('php://memory', 404);
        }

        if (Tinebase_Core::inMaintenanceModeAll()
            && Tinebase_Config::getInstance()->{Tinebase_Config::MAINTENANCE_MODE_HEALTH_CHECK}
        ) {
            $data = [
                'status' => 'maintenance',
                'problems' => [],
            ];
            return new \Laminas\Diactoros\Response\JsonResponse($data, 503);
        }

        $status = 'pass';
        $problems = [];
        if (! Tinebase_Controller::getInstance()->checkConfig()) {
            $status = 'fail';
            $problems[] = 'config';
        }

        try {
            Tinebase_Core::getDb();
        } catch (Zend_Db_Adapter_Exception $zdae) {
            if (Tinebase_Core::isLogLevel(Zend_Log::ERR))
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' '
                    . $zdae->getMessage());
            $status = 'fail';
            $problems[] = 'database';
        }

        $dirsToCheck = [
            'temp dir' => Tinebase_Core::getTempDir(),
            'files dir' => Tinebase_Core::getConfig()->filesdir
        ];
        foreach ($dirsToCheck as $key => $dir) {
            if (empty($dir)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::ERR))
                    Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' ' . $key . ' not configured');
                $status = 'fail';
                $problems[] = $key;
            } else {
                $filename = $dir . DIRECTORY_SEPARATOR . __METHOD__ . Tinebase_Record_Abstract::generateUID(10);
                try {
                    file_put_contents($filename, 'abc');
                    unlink($filename);
                } catch (Throwable $t) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::ERR))
                        Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' ' . $t->getMessage());
                    $status = 'fail';
                    $problems[] = $key;
                }
            }
        }

        $code = $status === 'fail' ? 500 : 200;
        $data = [
            'status' => $status,
            'problems' => $problems,
        ];
        return new \Laminas\Diactoros\Response\JsonResponse($data, $code);
    }

    /**
     * report the webdav (sync client) issues once a day (Tinebase_Config::REPORT_WEBDAV)
     *
     * - affected users: their own issues they can fix
     * - report users: the issues of all users, incl. the ones the users can't fix
     */
    public function reportWebDavIssues(): bool
    {
        $cfg = Tinebase_Config::getInstance()->{Tinebase_Config::REPORT_WEBDAV};
        $affectedUser = $cfg->{Tinebase_Config::REPORT_WEBDAV_AFFECTED_USER};
        $reportUsers = $cfg->{Tinebase_Config::REPORT_WEBDAV_USER_LIST};
        if (!$affectedUser && !$reportUsers) {
            return true;
        }

        [$issues, $ids] = $this->_getWebDavIssues();

        if ($affectedUser) {
            foreach (array_unique(array_column($issues, 'accountId')) as $accountId) {
                $own = array_filter($issues, fn($i) => $i['accountId'] === $accountId && 'other' !== $i['reason']);
                if ($own) {
                    $account = Tinebase_User::getInstance()->getFullUserById($accountId);
                    $this->_sendWebDavIssueReport([$accountId], $own, false,
                        $account->accountDisplayName . ' (' . $account->accountLoginName . ')');
                }
            }
        }
        if ($reportUsers && $issues) {
            $this->_sendWebDavIssueReport($reportUsers, $issues, true);
        }

        if (!empty($ids)) {
            Tinebase_Core::getDb()->query('UPDATE '
                . SQL_TABLE_PREFIX . Tinebase_Model_WebDavIssue::TABLE_NAME . ' SET '
                . Tinebase_Model_WebDavIssue::FLD_REPORTED . ' = 1 WHERE `id` IN '
                . Tinebase_Core::getDb()->quoteInto('(?)', $ids));
        }

        return true;
    }

    /**
     * the unreported issues, deduplicated by reason, user and path
     *
     * @return array [issues: [reason, accountId, user, path, count, last, clients], ids of all unreported issues]
     */
    protected function _getWebDavIssues(): array
    {
        $start = 0;
        $limit = 100;
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_WebDavIssue::class, [
            [TMFA::FIELD => Tinebase_Model_WebDavIssue::FLD_REPORTED, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => false],
        ]);

        $ids = [];
        $issues = [];
        /** @var Tinebase_Model_FullUser[] $accounts */
        $accounts = [];

        do {
            $pagination = new Tinebase_Model_Pagination([
                'start' => $start,
                'limit' => $limit,
            ]);
            $result = Tinebase_Controller_WebDavIssue::getInstance()->search($filter, $pagination);
            /** @var Tinebase_Model_WebDavIssue $issue */
            foreach ($result as $issue) {
                $ids[] = $issue->getId();
                list($throwable, ) = explode(' ', $issue->{Tinebase_Model_WebDavIssue::FLD_EXCEPTION}, 2);

                $accountId = $issue->getIdFromProperty(Tinebase_Model_WebDavIssue::FLD_ACCOUNT_ID);
                try {
                    $accounts[$accountId] ??= Tinebase_User::getInstance()->getFullUserById($accountId);
                } catch (Tinebase_Exception_NotFound) {
                    continue;
                }
                $reason = $this->_getWebDavIssueReason($throwable, $issue) ?? 'other';
                [$root, $parts] = $this->_getWebDavIssuePath($issue->{Tinebase_Model_WebDavIssue::FLD_URI}, $accounts[$accountId]);
                $key = $reason . '|' . $accountId . '|' . $root . '/' . implode('/', $parts);
                $issues[$key] ??= ['reason' => $reason, 'accountId' => $accountId,
                    'user' => $accounts[$accountId]->accountDisplayName, 'root' => $root, 'parts' => $parts, 'count' => 0,
                    'last' => null, 'clients' => []];
                $issues[$key]['count'] += 1;
                $issues[$key]['last'] = max($issues[$key]['last'], $issue->{Tinebase_Model_WebDavIssue::FLD_CREATION_TIME});
                if ($client = $this->_getWebDavIssueClient($issue->{Tinebase_Model_WebDavIssue::FLD_REQUEST_HEADERS})) {
                    $issues[$key]['clients'][$client] = $client;
                }
            }

            $start += $limit;
        } while ($result->count() === $limit);

        return [array_values($issues), $ids];
    }

    /**
     * one mail per recipient, in the language and timezone of the recipient
     *
     * @param array $recipients account ids
     * @param array $issues see _getWebDavIssues()
     * @param bool $summary for the report users: the issues of all users
     * @param string|null $account the affected user (not in the summary)
     */
    protected function _sendWebDavIssueReport(array $recipients, array $issues, bool $summary, ?string $account = null): void
    {
        foreach (Tinebase_User::getInstance()->getMultiple($recipients) as $recipient) {
            $preference = Tinebase_Core::getPreference();
            $locale = Tinebase_Translation::getLocale($preference->getValueForUser(Tinebase_Preference::LOCALE, $recipient->getId()));
            $timezone = $preference->getValueForUser(Tinebase_Preference::TIMEZONE, $recipient->getId());
            $fmTranslate = Tinebase_Translation::getTranslation(Filemanager_Config::APP_NAME, $locale);
            $roots = ['shared' => $fmTranslate->_('Shared folders'), 'own' => $fmTranslate->_('My folders')];

            // groups in the order of the mail (titles and hints in the template), the issues by user and path
            $groups = [];
            foreach (array_merge(self::WEBDAV_ISSUE_REASONS, ['other']) as $reason) {
                $groupIssues = array_map(fn($i) => array_merge($i, [
                    'path' => '/' . implode('/', array_merge($i['root'] ? [$roots[$i['root']]] : [], $i['parts'])),
                    'last' => Tinebase_Translation::dateToStringInTzAndLocaleFormat($i['last'], $timezone, $locale),
                    'clients' => implode(', ', $i['clients']),
                ]), array_filter($issues, fn($i) => $i['reason'] === $reason));
                usort($groupIssues, fn($a, $b) => [$a['user'], $a['path']] <=> [$b['user'], $b['path']]);
                if ($groupIssues) {
                    $groups[] = ['reason' => $reason, 'issues' => $groupIssues];
                }
            }

            $template = (new Tinebase_Twig($locale, Tinebase_Translation::getTranslation('Tinebase', $locale)))
                ->load('Tinebase/views/emails/webDavIssueReportEmail.html.twig');
            $context = [
                'contact' => Addressbook_Controller_Contact::getInstance()->getContactByUserId($recipient->getId(), true),
                'summary' => $summary,
                'account' => $account,
                'groups' => $groups,
            ];
            $html = $template->render($context);
            Tinebase_Notification::getInstance()->send(Tinebase_Core::getUser(), [$context['contact']],
                trim($template->renderBlock('subject', $context)), $this->_getPlainText($html), $html);
        }
    }

    /**
     * plain text part of a html mail: paragraphs, headings and table rows as lines, table cells separated by " | "
     */
    protected function _getPlainText(string $html): string
    {
        $html = preg_replace('#<(head|style|script)\b.*?</\1>#is', '', $html);
        $html = preg_replace('#</t[dh]>\s*(?=<t[dh]\b)#i', ' | ', $html);
        $html = preg_replace('#<(br|hr|/p|/div|/h\d|/tr|/table)\b[^>]*>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_map(fn($line) => trim(preg_replace('/[\s\x{00a0}]+/u', ' ', $line), " |"), explode("\n", $text));
        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * webdav issues the users can fix, in the order of the report (then 'other': the ones the users can't fix)
     */
    public const WEBDAV_ISSUE_REASONS = ['write', 'delete', 'rootFolder', 'invalidName'];

    /**
     * @return string|null one of WEBDAV_ISSUE_REASONS, null: not for the affected user
     */
    protected function _getWebDavIssueReason(string $throwable, Tinebase_Model_WebDavIssue $issue): ?string
    {
        if (!in_array($throwable, [Sabre\DAV\Exception\Forbidden::class, Tinebase_Exception_AccessDenied::class])) {
            return null;
        }

        $code = (int)$issue->{Tinebase_Model_WebDavIssue::FLD_CODE};
        return match (true) {
            Tinebase_Model_WebDavIssue::CODE_INVALID_NAME === $code => 'invalidName',
            Tinebase_Model_WebDavIssue::CODE_ROOT_FOLDER === $code => 'rootFolder',
            Tinebase_Model_WebDavIssue::CODE_DELETE === $code,
                'DELETE' === $issue->{Tinebase_Model_WebDavIssue::FLD_REQUEST_METHOD} => 'delete',
            default => 'write',
        };
    }

    /**
     * path of the webdav uri without host and webdav root: the root folder (shared, own or null), named in the mail
     * like in the Filemanager in the language of the recipient, and the other parts of the path
     *
     * @return array [root, parts]
     */
    protected function _getWebDavIssuePath(string $uri, Tinebase_Model_FullUser $account): array
    {
        $path = rawurldecode((string)parse_url($uri, PHP_URL_PATH));
        $path = preg_replace('#^/(remote\.php/(webdav|dav/files/[^/]+)|webdav(/Filemanager)?)(?=/|$)#', '', $path);
        $parts = array_values(array_filter(explode('/', $path), 'strlen'));
        if (Tinebase_FileSystem::FOLDER_TYPE_PERSONAL === ($parts[0] ?? null)) {
            array_shift($parts);
        }

        // own folder: login or display name (Tinebase_Config::USE_LOGINNAME_AS_FOLDERNAME)
        $root = match ($parts[0] ?? null) {
            Tinebase_FileSystem::FOLDER_TYPE_SHARED => 'shared',
            $account->accountLoginName, $account->accountDisplayName => 'own',
            default => null,
        };
        if ($root) {
            array_shift($parts);
        }
        return [$root, $parts];
    }

    /**
     * sync client of the request, e.g. "ownCloud 5.2.0 (Windows)", otherwise the shortened user agent
     *
     * ownCloud: Mozilla/5.0 (Windows) mirall/5.2.0 (build 13917) (ownCloud, ...), Mozilla/5.0 (iOS) ownCloud-iOS/12.2.0
     */
    protected function _getWebDavIssueClient(?string $headers): ?string
    {
        if (!$headers || !preg_match('/^\s*\[user-agent\] => (.+)$/mi', $headers, $m)) {
            return null;
        }
        $userAgent = trim($m[1]);
        if (str_contains($userAgent, 'ownCloud') && preg_match('#^Mozilla/[\d.]+ \(([^)]+)\) \S+/([\d.]+)#', $userAgent, $m)) {
            return 'ownCloud ' . $m[2] . ' (' . ('Macintosh' === $m[1] ? 'macOS' : $m[1]) . ')';
        }
        return mb_strimwidth($userAgent, 0, 60, '…');
    }

    /**
     * @return bool
     */
    public function checkConfig()
    {
        $configfile = Setup_Core::getConfigFilePath();
        if (!$configfile) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT))
                Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' Config file missing');
            return false;
        }
        $configfile = escapeshellcmd($configfile);
        if (preg_match('/^win/i', PHP_OS)) {
            exec("php -l $configfile 2> NUL", $error, $code);
        } else {
            exec("php -l $configfile 2> /dev/null", $error, $code);
        }
        if ($code !== 0) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT))
                Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__ . ' Config file syntax error');
            return false;
        }

        if (!is_array($rootCfgData = include($configfile))) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__
                . ' including file does not return an array: ' . $configfile);
            return false;
        }
        if (! ($confdFolder = $rootCfgData[Tinebase_Config::CONFD_FOLDER] ?? null)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' no confd folder configured.');
            return true;
        }
        if (!is_readable($confdFolder)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__
                . ' can\'t open conf.d folder "' . $confdFolder . '"');
            return false;
        }

        $dirEntries = scandir($confdFolder, SCANDIR_SORT_ASCENDING);
        if ($dirEntries === false) {
            if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__
                . ' scandir() failed on folder "' . $confdFolder . '"');
            return false;
        }

        foreach ($dirEntries as $dirEntry) {
            $filename = $confdFolder . DIRECTORY_SEPARATOR . $dirEntry;
            if (str_ends_with($dirEntry, '.inc.json')) {
                if (!is_array(json_decode(file_get_contents($filename, false), true))) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__
                        . ' Failed json decodeing: ' . $filename);
                    return false;
                }
            } elseif (strpos($dirEntry, '.inc.php') === (strlen($dirEntry) - 8)) {
                if (preg_match('/^win/i', PHP_OS)) {
                    exec("php -l $filename 2> NUL", $error, $code);
                } else {
                    exec("php -l $filename 2> /dev/null", $error, $code);
                }
                if ($code !== 0) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__
                        . ' PHP syntax check failed for ' . $filename . ': ' . print_r($error, true));
                    return false;
                }
                if (!is_array(include($filename))) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::CRIT)) Tinebase_Core::getLogger()->crit(__METHOD__ . '::' . __LINE__
                        . ' including file does not return an array: ' . $filename);
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * @param int|string $size
     * @param string $ext
     * @return \Laminas\Diactoros\Response
     * @throws Tinebase_Exception
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Zend_Cache_Exception
     *
     * @todo fix $size param - it should not be allowed to set it to png/svg
     */
    public function getFavicon($size = 16, string $ext = 'png')
    {
        if ($size == 'svg' || $ext == 'svg') {
            $config = Tinebase_Config::getInstance()->get(Tinebase_Config::BRANDING_FAVICON_SVG);

            $response = new \Laminas\Diactoros\Response();
            $response->getBody()->write(Tinebase_Helper::getFileOrUriContents($config));

            return $response
                ->withAddedHeader('Content-Type', 'image/svg+xml');
        } else if ($size === 'png') {
            $size = 16;
            $ext = 'png';
        }
        $mime = Tinebase_ImageHelper::getMime($ext);
        if (! in_array($mime, Tinebase_ImageHelper::getSupportedImageMimeTypes())) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE))
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Image format not supported: ' . $mime . ' ... using png');
            $mime = Tinebase_ImageHelper::getMime('png');
        }

        if (! is_numeric($size)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE))
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Size should be numeric ... setting it to 16');
            $size = 16;
        }

        $cacheId = sha1(self::class . 'getFavicon' . $size . $mime);
        $imageBlob = Tinebase_Core::getCache()->load($cacheId);

        if (! $imageBlob) {
            $icon = './images/favicon.png';
            $config = Tinebase_Config::getInstance()->get(Tinebase_Config::BRANDING_FAVICON);

            if (!is_array($config)) {
                $config = [16 => $config];
            }

            // find next bigger source icon
            ksort($config);
            foreach($config as $s => $icon) {
                if ($s >= $size) break;
            }

            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Using favicon ' . $icon);

            $blob = Tinebase_Helper::getFileOrUriContents($icon);
            $image = Tinebase_Model_Image::getImageFromBlob($blob);
            Tinebase_ImageHelper::resize($image, $size, $size, Tinebase_ImageHelper::RATIOMODE_PRESERVNOFILL);
            $imageBlob = $image->getBlob($mime);
            Tinebase_Core::getCache()->save($imageBlob, $cacheId);
        }

        $response = new \Laminas\Diactoros\Response();
        $response->getBody()->write($imageBlob);

        return $response
            ->withAddedHeader('Content-Type', $mime);
    }

    /**
     * @param string $type
     * @param string $size
     * @return \Laminas\Diactoros\Response|\Psr\Http\Message\MessageInterface
     * @throws FileNotFoundException
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Zend_Cache_Exception
     */
    public function getLogo($type = 'b', $size = '300x100', $colorSchema='light', $mime='image/png')
    {
        if (! in_array($type, ['b', 'i'])) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Unknown type: ' . $type
                    . ' Using default "b"');
            $type = 'b';
        }

        // TODO why do we have this param if only one size is supported? :)
        if (! in_array($size, ['135x50', '300x100'])) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Unknown size: ' . $type
                    . ' Using default "135x50"');
            $size = '135x50';
        }

        if (! in_array($mime, array_merge(\Tinebase_ImageHelper::getSupportedImageMimeTypes(), ['image/svg+xml']))) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Unknown mime: ' . $mime
                    . ' Using default "image/png"');
            $mime='image/png';
        }

        if (! in_array($colorSchema, ['light', 'dark'])) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Unknown colorSchema: ' . $colorSchema
                    . ' Using default "light"');
            }
            $colorSchema = 'light';
        }

        $cacheId = sha1(self::class . 'getLogo' . $type . $size . $mime . $colorSchema);
        $imageBlob = Tinebase_Core::getCache()->load($cacheId);

        if (!$imageBlob) {
            $path = Tinebase_Core::getLogo($type, $colorSchema, $mime === 'image/svg+xml');
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Fetching image blob from ' . $path);
            }
            $blob = Tinebase_Helper::getFileOrUriContents($path);

            if ($mime === 'image/svg+xml' && str_starts_with((string) $blob, '<?xml')) {
                $imageBlob = $blob;
            } else {
                $mime = $mime !== 'image/svg+xml' ? $mime : 'image/png'; // fallback to png
                preg_match('/^(\d+)x(\d+)$/', $size, $matches);
                $image = Tinebase_Model_Image::getImageFromBlob($blob);
                if (
                    $mime === 'image/png'
                    && $colorSchema === 'dark'
                    && $path === Tinebase_Core::getLogo($type, 'light', false)
                    // no separate dark png
                    // @FIXME: what if same img configured for both dark and light
                ) {
                    $image->invert();
                }
                Tinebase_ImageHelper::resize($image, $matches[1], $matches[2], Tinebase_ImageHelper::RATIOMODE_PRESERVNOFILL);
                $imageBlob = $image->getBlob($mime);
            }

            Tinebase_Core::getCache()->save($imageBlob, $cacheId);
        }

        $response = new \Laminas\Diactoros\Response();
        $response->getBody()->write($imageBlob);

        $mime = $mime === 'image/svg+xml' && str_starts_with((string) $imageBlob, '<?xml') ? $mime : 'image/png';
        return $response
            ->withAddedHeader('Content-Type', $mime);
    }
    
    /**
     * @return bool
     */
    public function actionQueueConsistencyCheck()
    {
        if (Tinebase_Config::getInstance()->{Tinebase_Config::ACTIONQUEUE}->{Tinebase_Config::ACTIONQUEUE_ACTIVE} &&
            Tinebase_ActionQueue::getInstance()->hasAsyncBackend()) {

            if (null === ($queueState = json_decode((string) Tinebase_Application::getInstance()->getApplicationState('Tinebase',
                    Tinebase_Application::STATE_ACTION_QUEUE_STATE), true))) {
                $queueState = [
                    'lastFullCheck' => 0,
                    'lastSizeOver10k' => false,
                    'actionQueueMissingQueueKeys' => [],
                    'actionQueueMissingDaemonKeys' => [],
                    'lastLRSizeOver10k' => false,
                    'actionQueueLRMissingQueueKeys' => [],
                    'actionQueueLRMissingDaemonKeys' => [],
                ];
            }

            $time = [
                'actionQueue' => ['dataWarn' => 15, 'dataErr' => 60],
                'actionQueueLR' => ['dataWarn' => 60, 'dataErr' => 5 * 60],
            ];

            foreach (array_merge([
                        'actionQueue' => Tinebase_ActionQueue::getInstance(),
                    ], Tinebase_Config::getInstance()->{Tinebase_Config::ACTIONQUEUE}->{Tinebase_Config::ACTIONQUEUE_LONG_RUNNING} ? [
                        'actionQueueLR' => Tinebase_ActionQueue::getInstance(Tinebase_ActionQueue::QUEUE_LONG_RUN)
                    ] : []) as $qName => $actionQueue) {

                $missingQueueKeys = [];
                $missingDaemonKeys = [];
                $warn = null;
                $err = null;
                // go through queue and daemon struct and check timestamps in data
                // remember stuff we did not find
                foreach ($actionQueue->getQueueKeys() as $key) {
                    if (empty($data = $actionQueue->getData($key))) {
                        if (isset($queueState[$qName . 'MissingQueueKeys'][$key])) {
                            if (null === $warn) {
                                $warn = $qName . ' contains keys which are not present in data';
                            }
                        } else {
                            $missingQueueKeys[$key] = true;
                        }
                    } else {
                        if (($timediff = time() - $data['time']) > $time[$qName]['dataWarn'] * 60) {
                            if (null === $warn) {
                                $warn = $qName . ' data contains data older than ' . $time[$qName]['dataWarn'] . ' minutes';
                            }
                        }
                        if ($timediff > $time[$qName]['dataErr'] * 60) {
                            $err = $qName . ' data contains data older than ' . $time[$qName]['dataErr'] . ' minutes';
                        }
                    }
                }
                $queueState[$qName . 'MissingQueueKeys'] = $missingQueueKeys;

                foreach ($actionQueue->getDaemonStructKeys() as $key) {
                    if (empty($data = $actionQueue->getData($key))) {
                        if (isset($queueState[$qName . 'MissingDaemonKeys'][$key])) {
                            if (null === $warn) {
                                $warn = $qName . ' daemon contains keys which are not present in data';
                            }
                        } else {
                            $missingDaemonKeys[$key] = true;
                        }
                    } else {
                        if (($timediff = time() - $data['time']) > $time[$qName]['dataWarn'] * 60) {
                            if (null === $warn) {
                                $warn = $qName . ' data contains data older than ' . $time[$qName]['dataWarn'] . ' minutes';
                            }
                        }
                        if ($timediff > $time[$qName]['dataErr'] * 60) {
                            $err = $qName . ' data contains data older than ' . $time[$qName]['dataErr'] . ' minutes';
                        }
                    }
                }
                $queueState[$qName . 'MissingDaemonKeys'] = $missingDaemonKeys;

                // go through data keys and check timestmaps
                while (false !== ($data = $actionQueue->iterateAllData())) {
                    foreach ($data as $jobId) {
                        if (!empty($job = $actionQueue->getData($jobId))) {
                            if (($timediff = time() - $job['time']) > $time[$qName]['dataWarn'] * 60) {
                                if (null === $warn) {
                                    $warn = $qName . ' data contains data older than ' . $time[$qName]['dataWarn'] . ' minutes';
                                }
                            }
                            if ($timediff > $time[$qName]['dataErr'] * 60) {
                                $err = $qName . ' data contains data older than ' . $time[$qName]['dataErr'] . ' minutes';
                            }
                        }
                    }
                }

                if (null !== $err) {
                    $e = new Tinebase_Exception($err);
                    Tinebase_Exception::log($e);
                } elseif (null !== $warn) {
                    ($e = new Tinebase_Exception($warn))->setLogLevelMethod('warn');
                    Tinebase_Exception::log($e);
                }
            }

            Tinebase_Application::getInstance()->setApplicationState('Tinebase',
                Tinebase_Application::STATE_ACTION_QUEUE_STATE, json_encode($queueState));
        }
        return true;
    }

    /**
     * @return bool
     */
    public function actionQueueActiveMonitoring()
    {
        if (Tinebase_Config::getInstance()->{Tinebase_Config::ACTIONQUEUE}->{Tinebase_Config::ACTIONQUEUE_ACTIVE} &&
                Tinebase_ActionQueue::getInstance()->hasAsyncBackend()) {
            Tinebase_ActionQueue::getInstance()->executeAction([
                'action' => 'Tinebase.measureActionQueue',
                'params' => [microtime(true)]
            ]);
            if (Tinebase_Config::getInstance()->{Tinebase_Config::ACTIONQUEUE}->{Tinebase_Config::ACTIONQUEUE_LONG_RUNNING}) {
                Tinebase_ActionQueue::getInstance(Tinebase_ActionQueue::QUEUE_LONG_RUN)->executeAction([
                    'action' => 'Tinebase.measureActionQueueLongRun',
                    'params' => [microtime(true)]
                ]);
            }
        }
        return true;
    }

    /**
     * @param float $start
     */
    public function measureActionQueue($start)
    {
        $end = microtime(true);
        $duration = $end - $start;
        $now = time();
        $lastUpdate = Tinebase_Application::getInstance()->getApplicationState('Tinebase',
            Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION_UPDATE);
        if ($now - intval($lastUpdate) > 58) {
            Tinebase_Application::getInstance()->setApplicationState('Tinebase',
                Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION, sprintf('%.3f', $duration));
            Tinebase_Application::getInstance()->setApplicationState('Tinebase',
                Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION_UPDATE, $now);
        }
    }

    /**
     * @param float $start
     */
    public function measureActionQueueLongRun($start)
    {
        $end = microtime(true);
        $duration = $end - $start;
        $now = time();
        $lastUpdate = Tinebase_Application::getInstance()->getApplicationState('Tinebase',
            Tinebase_Application::STATE_ACTION_QUEUE_LR_LAST_DURATION_UPDATE);
        if ($now - intval($lastUpdate) > 58) {
            Tinebase_Application::getInstance()->setApplicationState('Tinebase',
                Tinebase_Application::STATE_ACTION_QUEUE_LR_LAST_DURATION, sprintf('%.3f', $duration));
            Tinebase_Application::getInstance()->setApplicationState('Tinebase',
                Tinebase_Application::STATE_ACTION_QUEUE_LR_LAST_DURATION_UPDATE, $now);
        }
    }

    public function forceResync($contentClasses = [], $userIds = [], $apis = [])
    {
        $allowedContentClasses = [
            self::SYNC_CLASS_CONTACTS,
            self::SYNC_CLASS_EMAIL,
            self::SYNC_CLASS_EVENTS,
            self::SYNC_CLASS_TASKS,
        ];
        $allowedApis = [
            self::SYNC_API_ACTIVESYNC,
            self::SYNC_API_DAV,
        ];

        if (empty($apis)) {
            $apis = $allowedApis;
        } else {
            $apis = array_intersect($allowedApis, $apis);
        }

        if (empty($contentClasses)) {
            $contentClasses = $allowedContentClasses;
        } else {
            $contentClasses = array_intersect($allowedContentClasses, $contentClasses);
        }

        // resolve account login names to user ids
        if (!empty($userIds)) {
            $newUserIds = [];
            foreach ($userIds as $userId) {
                try {
                    $user = Tinebase_User::getInstance()->getFullUserById($userId);
                } catch (Tinebase_Exception_NotFound) {
                    $user = Tinebase_User::getInstance()->getUserByPropertyFromSqlBackend('accountLoginName', $userId);
                }
                $newUserIds[] = $user->getId();
            }
            $userIds = $newUserIds;
        }

        foreach ($apis as $api) {
            $this->{'_forceResync' . $api}($contentClasses, $userIds);
        }
    }

    protected function _forceResyncActiveSync($contentClasses, $userIds)
    {
        $allowedContentClasses = [
            self::SYNC_CLASS_CONTACTS  => Syncroton_Data_Factory::CLASS_CONTACTS,
            self::SYNC_CLASS_EVENTS    => Syncroton_Data_Factory::CLASS_CALENDAR,
            self::SYNC_CLASS_TASKS     => Syncroton_Data_Factory::CLASS_TASKS,
            self::SYNC_CLASS_EMAIL     => Syncroton_Data_Factory::CLASS_EMAIL,
        ];
        if (empty($contentClasses)) {
            $classes = $allowedContentClasses;
        } else {
            $classes = [];
            foreach ($contentClasses as $cc) {
                if (isset($allowedContentClasses[$cc])) {
                    $classes[] = $cc;
                }
            }
            if (empty($classes)) {
                return;
            }
        }
        if (empty($userIds)) {
            $userIds = Tinebase_User::getInstance()->getUsers();
        }
        $activeSync = ActiveSync_Controller::getInstance();
        foreach ($userIds as $userId) {
            foreach ($classes as $cc) {
                $activeSync->resetSyncForUser($userId, $cc);
            }
        }
    }

    protected function _forceResyncDAV($contentClasses, $userIds)
    {
        foreach ($contentClasses as $cc) {
            switch ($cc) {
                case self::SYNC_CLASS_CONTACTS:
                    $filter = [
                        ['field' => 'application_id', 'operator' => 'equals', 'value' =>
                            Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId()],
                        ['field' => 'model', 'operator' => 'equals', 'value' => Addressbook_Model_Contact::class]
                    ];
                    break;
                case self::SYNC_CLASS_EVENTS:
                    $filter = [
                        ['field' => 'application_id', 'operator' => 'equals', 'value' =>
                            Tinebase_Application::getInstance()->getApplicationByName('Calendar')->getId()],
                        ['field' => 'model', 'operator' => 'equals', 'value' => Calendar_Model_Event::class]
                    ];
                    break;
                case self::SYNC_CLASS_TASKS:
                    $filter = [
                        ['field' => 'application_id', 'operator' => 'equals', 'value' =>
                            Tinebase_Application::getInstance()->getApplicationByName('Tasks')->getId()],
                        ['field' => 'model', 'operator' => 'equals', 'value' => Tasks_Model_Task::class]
                    ];
                    break;
                default:
                    continue 2;
            }
            if (!empty($userIds)) {
                $filter[] = ['field' => 'owner_id', 'operator' => 'in', 'value' => $userIds];
            }

            Tinebase_Container::getInstance()->forceSyncTokenResync(new Tinebase_Model_ContainerFilter($filter));
        }
    }

    public function publicApiMSAutodiscoverXml()
    {
        $tinebaseConfig = Tinebase_Config::getInstance();
        if (!$tinebaseConfig->featureEnabled(Tinebase_Config::FEATURE_AUTODISCOVER)) {
            throw new Tinebase_Exception_AccessDenied('this feature is not activated');
        }

        /** @var \Laminas\Diactoros\Request $request */
        $request = Tinebase_Core::getContainer()->get(RequestInterface::class);
        $body = Tinebase_Helper::mbConvertTo((string)$request->getBody());
        if (Tinebase_Core::isLogLevel(Tinebase_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' request body: ' . $body);
        }
        $reqXml = simplexml_load_string($body);
        $view = new Zend_View();
        $view->setScriptPath(__DIR__ . '/views/autodiscover');
        $response = new \Laminas\Diactoros\Response();
        $response = $response->withHeader('Content-Type', 'text/xml');

        if (!$reqXml || empty($reqXml->Request) || empty($reqXml->Request->AcceptableResponseSchema)
            // the schema is echoed as namespace uri of the response
            || !preg_match('#^[\w.:/\-]+$#D', (string)$reqXml->Request->AcceptableResponseSchema)
        ) {
            $response->getBody()->write($view->render('error.php'));

        } elseif (strpos($reqXml->Request->AcceptableResponseSchema, 'mobilesync') ||
                strpos($reqXml->Request->AcceptableResponseSchema, 'outlook')) {

            $view->schema = $reqXml->Request->AcceptableResponseSchema;
            if (!empty($reqXml->Request->EMailAddress)) {
                $view->email = $reqXml->Request->EMailAddress;
            }
            $view->url = Tinebase_Core::getUrl() . '/Microsoft-Server-ActiveSync';
            $view->serverName = $tinebaseConfig->{Tinebase_Config::BRANDING_TITLE};
            $view->account = '';

            if (strpos($reqXml->Request->AcceptableResponseSchema, 'outlook') && $tinebaseConfig
                    ->featureEnabled(Tinebase_Config::FEATURE_AUTODISCOVER_MAILCONFIG)) {
                $protocols = [];
                $imapConfig = $tinebaseConfig->{Tinebase_Config::IMAP};
                // TODO: make host configurable independently, as 'localhost' wont help external clients
                if ($imapConfig && $imapConfig->host) {
                    $protocols['IMAP']['Server'] = $imapConfig->host;
                    $protocols['IMAP']['Port'] = $imapConfig->port;
                    $protocols['IMAP']['SSL'] = $imapConfig->ssl ? 'on' : 'off';
                    $protocols['IMAP']['SPA'] = 'off';
                    $protocols['IMAP']['AuthRequired'] = 'on';
                }
                $smtpConfig = $tinebaseConfig->{Tinebase_Config::SMTP};
                if ($smtpConfig && $smtpConfig->host) {
                    $protocols['SMTP']['Server'] = $smtpConfig->host;
                    $protocols['SMTP']['Port'] = $smtpConfig->port;
                    $protocols['SMTP']['SSL'] = $smtpConfig->ssl ? 'on' : 'off';
                    $protocols['SMTP']['SPA'] = 'off';
                    $protocols['SMTP']['AuthRequired'] = 'on';
                }
                if (!empty($protocols)) {
                    $subView = new Zend_View();
                    $subView->setScriptPath(__DIR__ . '/views/autodiscover');
                    $subView->protocols = $protocols;
                    $view->account = $subView->render('outlook.php');
                }
            }

            $response->getBody()->write($view->render('mobilesync.php'));

        } else {
            $response->getBody()->write($view->render('error.php'));
        }

        if (Tinebase_Core::isLogLevel(Tinebase_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' response body: ' .
                (string)$response->getBody());

        return $response;
    }

    /**
     * enable Maintenance Mode
     */
    public function goIntoMaintenanceMode(array $flags)
    {
        parent::goIntoMaintenanceMode($flags);
        Tinebase_Session::deleteSessions();
    }

    /**
     * get core data for this application
     *
     * @return Tinebase_Record_RecordSet
     */
    public function getCoreDataForApplication()
    {
        $result = parent::getCoreDataForApplication();

        $application = Tinebase_Application::getInstance()->getApplicationByName($this->_applicationName);

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => Tinebase_Model_NumberableConfig::class,
            'application_id' => $application,
            'model' => Tinebase_Model_NumberableConfig::class,
        )));

        if (Tinebase_Config::getInstance()->featureEnabled(
            Tinebase_Config::FEATURE_COMMUNITY_IDENT_NR)
        ) {
            $result->addRecord(new CoreData_Model_CoreData(array(
                'id' => 'cs_community_identification_number',
                'application_id' => $application,
                'model' => 'Tinebase_Model_MunicipalityKey',
                'label' => 'Municipality Key' // _('Municipality Key')
            )));
        }

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => Tinebase_Model_EvaluationDimension::class,
            'application_id' => $application,
            'model' => Tinebase_Model_EvaluationDimension::class,
        )));

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => Tinebase_Model_BankAccount::class,
            'application_id' => $application,
            'model' => Tinebase_Model_BankAccount::class,
        )));

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => Tinebase_Model_BankHolidayCalendar::class,
            'application_id' => $application,
            'model' => Tinebase_Model_BankHolidayCalendar::class,
//            'label' => 'Bank Holiday Calendar' // _('Bank Holiday Calendar')
        )));

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => Tinebase_Model_Instance::class,
            'application_id' => $application,
            'model' => Tinebase_Model_Instance::class,
        )));

        return $result;
    }

    /**
     * removes all deleted/obsolete data before $beforeDate from $tables (no tables given: from all tables)
     * removes all data marked for purging ignoring given beforeDate
     *
     * daily scheduler
     * tb cli
     *
     * @param Tinebase_DateTime|null $beforeDate
     * @param array $tables
     * @param bool $doEverything
     * @return bool
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function removeObsoleteData(?Tinebase_DateTime $beforeDate = null, array $tables = [], bool $doEverything = true): bool
    {
        if (empty($tables)) {
            if (Tinebase_Core::isLogLevel(Tinebase_Log::INFO))
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . ' No tables given. Purging records from all tables.');
            $tables = $this->getAllApplicationTables();
        }
        $orderedTables = $this->_orderTables($tables);
        if (! $beforeDate) {
            $beforeDate = Tinebase_DateTime::now()->subMonth(
                Tinebase_Config::getInstance()->get(Tinebase_Config::DELETED_DATA_RETENTION_TIME)
            );
        }

        $this->_purgeTables($beforeDate, $orderedTables);

        Tinebase_Container::getInstance()->clearContainerContent();
        Tinebase_Timemachine_ModificationLog::getInstance()->purgeOrphans();

        if ($doEverything) {
            // TODO optimize & activate again
            // TODO maybe add time limit (1-2 hours) save time of note when time limit is reached
            //      and begin there next time this is called?
            // Tinebase_Notes::getInstance()->removeObsoleteData(beforeDate: $beforeDate);

            // TODO implement
            /*
            echo "\nCleaning relations...";
            $this->cleanRelations();

            echo "\nCleaning modlog...";
            $this->cleanModlog();

            echo "\nCleaning customfields...";
            $this->cleanCustomfields();

            echo "\nCleaning files...";
            $this->clearDeletedFiles();

            echo "\nOptimizing path table...";
            Tinebase_Path_Backend_Sql::optimizePathsTable();
            */
        }

        return true;
    }

    /**
     * @param Tinebase_DateTime $beforeDate
     * @param array $orderedTables
     * @return void
     */
    protected function _purgeTables(Tinebase_DateTime $beforeDate, array $orderedTables): void
    {
        $db = Tinebase_Core::getDb();

        $beforeDayString = $beforeDate->toString('Y-m-d');
        if (Tinebase_Core::isLogLevel(Tinebase_Log::INFO))
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Removing all deleted entries before '
            . $beforeDayString);
        $where = array(
            $db->quoteInto($db->quoteIdentifier('deleted_time') . ' < ?', $beforeDayString)
        );
        $where[] = $isDeletedWhere = $db->quoteInto($db->quoteIdentifier('is_deleted') . ' = ?', 1);
        $where[] = ($quotedPurgeDate = $db->quoteIdentifier('purge_date')) . ' IS NULL';

        $purgeDateWhere = [
            $isDeletedWhere,
            $quotedPurgeDate . ' <> "1970-01-01 00:00:00"',
            $quotedPurgeDate . ' IS NOT NULL',
            $quotedPurgeDate . ' <= CURDATE()',
        ];

        foreach ($orderedTables as $table) {
            try {
                $schema = Tinebase_Db_Table::getTableDescriptionFromCache(SQL_TABLE_PREFIX . $table);
            } catch (Zend_Db_Statement_Exception $zdse) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . " Could not get schema (" . $zdse->getMessage() . "). Skipping table $table");
                continue;
            }
            if (!(isset($schema['is_deleted']) || array_key_exists('is_deleted', $schema))
                || !(isset($schema['deleted_time']) || array_key_exists('deleted_time', $schema))) {
                continue;
            }

            $deleteCount = 0;
            try {
                if ($table === 'tree_nodes') {
                    $deleteCount += Tinebase_FileSystem::getInstance()->purgeTreeNodes($where);
                    $deleteCount += Tinebase_FileSystem::getInstance()->purgeTreeNodes($purgeDateWhere, false);
                } else {
                    $deleteCount += Tinebase_Core::getDb()->delete(SQL_TABLE_PREFIX . $table, $where);
                    $deleteCount += Tinebase_Core::getDb()->delete(SQL_TABLE_PREFIX . $table, $purgeDateWhere);
                }
            } catch (Zend_Db_Statement_Exception $zdse) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . " Failed to purge deleted records for table $table. " . $zdse->getMessage());
            }
            if ($deleteCount > 0) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . " Cleared table $table (deleted $deleteCount records).");
            } else {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . " Nothing to purge from $table");
            }
        }
    }

    /**
     * get all app tables
     *
     * @return array
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function getAllApplicationTables(): array
    {
        $result = array();

        $enabledApplications = Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::ENABLED);
        foreach ($enabledApplications as $application) {
            $result = array_merge($result, Tinebase_Application::getInstance()->getApplicationTables($application));
        }

        return $result;
    }

    /**
     * order tables for purging deleted records in a defined order
     *
     * @param array $tables
     * @return array
     *
     * TODO could be improved by using usort
     */
    protected function _orderTables($tables): array
    {
        // tags + tree_nodes should be deleted first
        // containers should be deleted last

        $orderedTables = array();
        $lastTables = array();
        foreach($tables as $table) {
            switch ($table) {
                case 'container':
                    $lastTables[] = $table;
                    break;
                case Timetracker_Model_Timeaccount::TABLE_NAME:
                    array_unshift($lastTables, $table);
                    break;
                case 'tags':
                case 'tree_nodes': // delete them before tree_objects
                case 'cal_attendee': // delete them before events
                    array_unshift($orderedTables, $table);
                    break;
                default:
                    $orderedTables[] = $table;
            }
        }
        return array_merge($orderedTables, $lastTables);
    }


    /**
     * avScan hashFile
     *
     * @throws Tinebase_Exception_UnexpectedValue
     */
    public function avScanHashFile(string $_hashFile): bool
    {
        $avResult = Tinebase_FileSystem::getInstance()->avScanHashFile($_hashFile);
        // Extract the directory name (first 3 characters of hash)
        $pathParts = explode('/', $_hashFile);
        if (count($pathParts) < 2) {
            throw new Tinebase_Exception_UnexpectedValue('not a valid hash file path ' . $_hashFile);
        }
        $dirPart = $pathParts[count($pathParts) - 2];
        $filePart = $pathParts[count($pathParts) - 1];
        $originalHash = $dirPart . $filePart;

        // not scanned (scanner error): the periodic avscan retries it, a new file stays pending
        if (Tinebase_FileSystem_AVScan_Result::RESULT_ERROR !== $avResult->result) {
            Tinebase_FileSystem::getInstance()->_updateAvScanOfFileHash($originalHash, $avResult->result);
        }

        return true;
    }
}
