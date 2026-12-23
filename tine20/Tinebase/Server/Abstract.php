<?php
/**
 * Tine 2.0
 * 
 * @package     Tinebase
 * @subpackage  Server
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2013-2023 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Server Abstract with handle function
 * 
 * @package     Tinebase
 * @subpackage  Server
 */
abstract class Tinebase_Server_Abstract implements Tinebase_Server_Interface
{
    public const HTTP_ERROR_CODE_FORBIDDEN = 403;
    public const HTTP_ERROR_CODE_NOT_FOUND = 404;
    public const HTTP_ERROR_CODE_SERVICE_UNAVAILABLE = 503;
    public const HTTP_ERROR_CODE_INTERNAL_SERVER_ERROR = 500;

    /**
     * the request
     * @var \Laminas\Http\Request
     */
    protected $_request = NULL;
    
    /**
     * the request body
     * 
     * @var resource|string
     */
    protected $_body;
    
    /**
     * set to true if server supports sessions
     * 
     * @var boolean
     */
    protected $_supportsSessions = false;

    /**
     * cache for modelconfig methods by frontend and applications of the user
     *
     * @var array
     */
    protected static $_modelConfigMethods = array();

    public function __construct()
    {
        if ($this->_supportsSessions) {
            Tinebase_Session_Abstract::setSessionEnabled('TINE20SESSID');
        }
    }
    
    /**
     * read auth data from all available sources
     * 
     * @param \Laminas\Http\PhpEnvironment\Request $request
     * @throws Tinebase_Exception_NotFound
     * @return array
     */
    protected function _getAuthData(\Laminas\Http\PhpEnvironment\Request $request)
    {
        if ($authData = $this->_getPHPAuthData($request)) {
            return $authData;
        }
        
        if ($authData = $this->_getBasicAuthData($request)) {
            return $authData;
        }
        
        throw new Tinebase_Exception_NotFound('No auth data found');
    }
    
    /**
     * fetch auch from PHP_AUTH*
     * 
     * @param  \Laminas\Http\PhpEnvironment\Request  $request
     * @return array
     */
    protected function _getPHPAuthData(\Laminas\Http\PhpEnvironment\Request $request)
    {
        if ($request->getServer('PHP_AUTH_USER')) {
            return array(
                $request->getServer('PHP_AUTH_USER'),
                $request->getServer('PHP_AUTH_PW')
            );
        }
    }
    
    /**
     * fetch basic auth credentials
     * 
     * @param  \Laminas\Http\PhpEnvironment\Request  $request
     * @return array
     */
    protected function _getBasicAuthData(\Laminas\Http\PhpEnvironment\Request $request)
    {
        if ($header = $request->getHeaders('Authorization')) {
            return explode(
                ":",
                base64_decode(substr((string) $header->getFieldValue(), 6)),  // "Basic didhfiefdhfu4fjfjdsa34drsdfterrde..."
                2
            );
            
        } elseif ($header = $request->getServer('HTTP_AUTHORIZATION')) {
            return explode(
                ":",
                base64_decode(substr($header, 6)),  // "Basic didhfiefdhfu4fjfjdsa34drsdfterrde..."
                2
            );
            
        } else {
            // check if (REDIRECT_)*REMOTE_USER is found in SERVER vars
            $name = 'REMOTE_USER';
            
            for ($i=0; $i<5; $i++) {
                if ($header = $request->getServer($name)) {
                    return explode(
                        ":",
                        base64_decode(substr($header, 6)),  // "Basic didhfiefdhfu4fjfjdsa34drsdfterrde..."
                        2
                    );
                }
                
                $name = 'REDIRECT_' . $name;
            }
        }
    }

    protected function _sendUnauthorizedHeader()
    {
        @header('WWW-Authenticate: Basic realm="' . $this->_getRealm() .  '"');
        @header('HTTP/1.1 401 Unauthorized');
    }

    /**
     * the realm must be stable across updates: clients (e.g. Thunderbird) store
     * credentials per origin AND realm, so a realm containing the version
     * orphans the stored password with every update.
     * it also has to be plain ASCII as header values are interpreted as
     * ISO-8859-1 (the default branding title "tine ®" shows up as "tine Â®").
     */
    protected function _getRealm(): string
    {
        $title = (string) Tinebase_Config::getInstance()->get(Tinebase_Config::BRANDING_TITLE);
        $title = trim((string) preg_replace('/[^\x20-\x7E]+/', '', $title));
        $title = str_replace(['"', '\\'], '', $title);

        return ($title !== '' ? $title : 'tine') . ' WebDAV Service';
    }

    /**
     * get default modelconfig methods
     *
     * @param string $frontend
     * @return array of Zend_Server_Method_Definition
     */
    protected static function _getModelConfigMethods($frontend)
    {
        // get all apps user has RUN right for
        try {
            $userApplications = Tinebase_Core::getUser() ? Tinebase_Core::getUser()->getApplications() : array();
        } catch (Tinebase_Exception_NotFound) {
            // session might be invalid, destroy it
            Tinebase_Session::destroyAndRemoveCookie();
            $userApplications = array();
        }

        // the methods depend on the applications of the user - a process can serve several users (e.g. the public api
        // of the polls runs as the anonymous user, the cli and the tests switch the user)
        $applicationIds = [];
        foreach ($userApplications as $application) {
            $applicationIds[] = $application->getId();
        }
        sort($applicationIds);
        $cacheKey = $frontend . ':' . implode(',', $applicationIds);
        if (array_key_exists($cacheKey, Tinebase_Server_Abstract::$_modelConfigMethods)) {
            return Tinebase_Server_Abstract::$_modelConfigMethods[$cacheKey];
        }

        $definitions = array();
        foreach ($userApplications as $application) {
            if ('Setup' === $application->name) {
                continue;
            }
            if (! Tinebase_License::getInstance()->isPermitted($application->name)) {
                continue;
            }
            try {
                $controller = Tinebase_Core::getApplicationInstance($application->name);
                $models = $controller->getModels();
                if (!$models) {
                    continue;
                }
            } catch (Exception $e) {
                if (! $e instanceof Tinebase_Exception_AccessDenied) {
                    Tinebase_Exception::log($e);
                }
                continue;
            }
            $frontEndObject = $frontend::_getFrontend($application);
            $invokeArguments = str_ends_with($frontEndObject::class, '_Generic') ? [$application->name] : [];

            foreach ($models as $model) {
                if (! class_exists($model)) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) Tinebase_Core::getLogger()->warn(
                        __METHOD__ . '::' . __LINE__ . ' Model class not found: ' . $model);
                    continue;
                }

                $config = $model::getConfiguration();
                if ($frontend::exposeApi($config)) {
                    $simpleModelName = Tinebase_Record_Abstract::getSimpleModelName($application, $model);
                    $commonApiMethods = $frontend::getCommonApiMethods($simpleModelName);

                    foreach ($commonApiMethods as $name => $method) {
                        $key = $application->name . '.' . $name . $simpleModelName . ($method['plural'] ? 's' : '');
                        $definitions[$key] = new Zend_Server_Method_Definition(array(
                            'name'            => $key,
                            'prototypes'      => array(array(
                                'returnType' => 'array',
                                'parameters' => $method['params']
                            )),
                            'methodHelp'      => $method['help'],
                            'invokeArguments' => $invokeArguments,
                            'callback'        => array(
                                'type'   => 'instance',
                                'class'  => $frontEndObject::class,
                                'method' => $name . $simpleModelName . ($method['plural'] ? 's' : '')
                            ),
                        ));
                    }
                } else {
                    $simpleModelName = Tinebase_Record_Abstract::getSimpleModelName($application, $model);
                    if (method_exists($frontEndObject, 'search' . $simpleModelName . 's')) {
                        $commonApiMethods = $frontend::getCommonApiMethods($simpleModelName);
                        $name = 'count';
                        $method = $commonApiMethods[$name];
                        $key = $application->name . '.' . $name . $simpleModelName . ($method['plural'] ? 's' : '');
                        $definitions[$key] = new Zend_Server_Method_Definition(array(
                            'name'            => $key,
                            'prototypes'      => array(array(
                                'returnType' => 'array',
                                'parameters' => $method['params']
                            )),
                            'methodHelp'      => $method['help'],
                            'invokeArguments' => array(),
                            'object'          => clone $frontEndObject,
                            'callback'        => array(
                                'type'   => 'instance',
                                'class'  => $frontEndObject::class,
                                'method' => $name . $simpleModelName . ($method['plural'] ? 's' : '')
                            ),
                        ));
                    }
                }
            }
        }

        Tinebase_Server_Abstract::$_modelConfigMethods[$cacheKey] = $definitions;

        return $definitions;
    }

    /**
     * @return void
     * @throws Tinebase_Exception_Unauthorized
     * @throws Zend_Session_Exception
     */
    final protected function _disallowAppPwdSessions(): void
    {
        if (Tinebase_Session::sessionExists()) {
            if (!Tinebase_Session::isStarted()) {
                try {
                    Tinebase_Core::startCoreSession();
                } catch (Tinebase_Exception_NotFound $tenf) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                        Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                            . ' ' . $tenf->getMessage());
                    }
                    throw new Tinebase_Exception_Unauthorized('User not found');
                }
            }

            if (Tinebase_Session::getSessionNamespace()->{Tinebase_Model_AppPassword::class}) {
                throw new Tinebase_Exception_Unauthorized('Session not allowed for this api');
            }
        }
    }

    final protected function _handleAppPwdAuth(): void
    {
        $isGetAuth = false;
        $basicAuthValue = null;
        $isBasicAuth = false;
        if ($authValue = $this->_request->getHeader('Authorization', null)?->getFieldValue()) {
            if (str_starts_with($authValue, 'Basic ') && ($basicAuthValue = base64_decode(substr($authValue, 6), true))
                    && 2 === count($basicAuthValue = explode(':', $basicAuthValue, 2))) {
                $isBasicAuth = true;
            } elseif (str_starts_with($authValue, 'Bearer ')) {
                $authValue = substr($authValue, 7);
            }
        } elseif ($authValue = $this->_request->getQuery('Authorization')) {
            $isGetAuth = true;
            if (($basicAuthValue = base64_decode((string)$authValue, true))
                    && 2 === count($basicAuthValue = explode(':', $basicAuthValue, 2))) {
                $isBasicAuth = true;
            }
        } else {
            return;
        }

        $user = null;
        if ($isBasicAuth) {
            try {
                $user = Tinebase_User::getInstance()->getFullUserByLoginName($basicAuthValue[0]);
            } catch (Tinebase_Exception_NotFound) {
                return;
            }
            $appPwd = Tinebase_Controller_AppPassword::getInstance()->getByToken($user->getId(), $basicAuthValue[1]);
        } else {
            if (null !== ($appPwd = Tinebase_Controller_AppPassword::getInstance()->getByJwt($authValue))) {
                try {
                    $user = Tinebase_User::getInstance()->getFullUserById($appPwd->{Tinebase_Model_AppPassword::FLD_ACCOUNT_ID});
                } catch (Tinebase_Exception_NotFound) {
                    return;
                }
            }
        }
        if (null === $appPwd) {
            return;
        }
        // no app password for a disabled or expired account - a blocked one (too many failed password logins)
        // keeps its app passwords
        if (!in_array($user?->accountStatus, [Tinebase_User::STATUS_ENABLED, Tinebase_User::STATUS_BLOCKED], true)) {
            return;
        }
        if ($isGetAuth && !$appPwd->{Tinebase_Model_AppPassword::FLD_ALLOW_GET}) {
            return;
        }

        if (!Tinebase_Session::sessionExists()) {
            try {
                Tinebase_Core::startCoreSession();
            } catch (Zend_Session_Exception) {
                // expire session cookie for client
                Tinebase_Session::expireSessionCookie();

                throw new Tinebase_Exception_AccessDenied('Not Authorised', 401);
            }
        }

        $session = Tinebase_Session::getSessionNamespace();
        $session->{Tinebase_Model_AppPassword::class} = $appPwd;
        $session->currentAccount = $user;
        Tinebase_Core::setUser($user);
    }

    /**
     * checks whether either no area_login lock is set or if it is unlocked already
     */
    final static public function checkLoginAreaLock(): bool
    {
        return !Tinebase_AreaLock::getInstance()->hasLock(Tinebase_Model_AreaLockConfig::AREA_LOGIN) ||
            !Tinebase_AreaLock::getInstance()->isLocked(Tinebase_Model_AreaLockConfig::AREA_LOGIN);
    }

    final static protected function _checkAreaLock($_method)
    {
        if (Tinebase_AreaLock::getInstance()->hasLock($_method)) {
            if (Tinebase_AreaLock::getInstance()->isLocked($_method)) {
                $teal = new Tinebase_Exception_AreaLocked('Application is locked: '
                    . $_method);
                $cfg = Tinebase_AreaLock::getInstance()->getLastAuthFailedAreaConfig();
                $teal->setArea($cfg->{Tinebase_Model_AreaLockConfig::FLD_AREA_NAME});
                $teal->setMFAUserConfigs($cfg->getUserMFAIntersection(Tinebase_Core::getUser()));
                throw $teal;
            }
        }
    }

    /**
     * @param string $frontend
     * @param string $_method
     * @return void
     * @throws Tinebase_Exception_RateLimit
     */
    final static protected function _checkRateLimit(string $frontend, string $_method = '*'): void
    {
        $rateLimit = new Tinebase_Server_RateLimit();
        if ($rateLimit->hasRateLimit($frontend, $_method)) {
            if (! $rateLimit->check($frontend, $_method)) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(
                        __METHOD__ . '::' . __LINE__ . ' Rate limit hit for : ' . $frontend . '.' . $_method);
                }
                throw new Tinebase_Exception_RateLimit($frontend . ' Method is rate-limited: ' . $_method);
            }
        }
    }

    /**
     * @param int $code
     */
    public static function setHttpHeader($code)
    {
        if (! headers_sent()) {
            match ($code) {
                self::HTTP_ERROR_CODE_FORBIDDEN => header('HTTP/1.1 403 Forbidden'),
                self::HTTP_ERROR_CODE_NOT_FOUND => header('HTTP/1.1 404 Not Found'),
                self::HTTP_ERROR_CODE_SERVICE_UNAVAILABLE => header('HTTP/1.1 503 Service Unavailable'),
                default => header("HTTP/1.1 500 Internal Server Error"),
            };
        }
    }
}
