<?php
/**
 * Tine 2.0
 * 
 * @package     Tinebase
 * @subpackage  Server
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2007-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

/**
 * JSON Server class with handle() function
 * 
 * @package     Tinebase
 * @subpackage  Server
 */
class Tinebase_Server_Json extends Tinebase_Server_Abstract implements Tinebase_Server_Interface
{
    /**
     * methods that may be called without json key (e.g. before the login) - register of the public interfaces:
     * Tinebase_PublicInterfaces
     */
    public const ANONYMOUS_METHODS = [
        '', //empty method
        'Tinebase.authenticate',
        'Tinebase.getRegistryData',
        'Tinebase.getAllRegistryData',
        'Tinebase.login',
        'Tinebase.logout',
        'Tinebase.getAvailableTranslations',
        'Tinebase.setLocale',
        'Tinebase.checkAuthToken',
        'Tinebase_AreaLock.unlock',
        'Tinebase.getWebAuthnAuthenticateOptionsForMFA',
        'Tinebase.getWebAuthnAuthenticateOptionsForLogin',
    ];

    /**
     * handled request methods
     * 
     * @var array
     */
    protected $_methods = array();
    
    /**
     * 
     * @var boolean
     */
    protected $_supportsSessions = true;
    
    /**
     * (non-PHPdoc)
     * @see Tinebase_Server_Interface::handle()
     */
    public function handle(?\Laminas\Http\Request $request = null, $body = null)
    {
        if (class_exists('Tideways\Profiler')) {
            \Tideways\Profiler::watchCallback(
                'Zend_Json_Server::_handle',
                function($context) {
                    \Tideways\Profiler::setTransactionName($name = 'Json: ' . $context['object']->getRequest()->getMethod());
                }
            );
        }

        Tinebase_AreaLock::getInstance()->activatedByFE();

        $this->_request = $request instanceof \Laminas\Http\Request ? $request : Tinebase_Core::get(Tinebase_Core::REQUEST);
        $this->_body    = $body ?? fopen('php://input', 'r');

        // only for debugging
        //Tinebase_Core::getLogger()->DEBUG(__METHOD__ . '::' . __LINE__ . " raw request: " . $request->__toString());
        
        $exception = false;
        
        if (Tinebase_Session::sessionExists()) {
            try {
                Tinebase_Core::startCoreSession();
            } catch (Tinebase_Exception_NotFound | Zend_Session_Exception $e) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ .' Starting session failed: ' .
                    $e::class . ' ' . $e->getMessage());
                $exception = new Tinebase_Exception_AccessDenied('Not Authorised', 401);
                Tinebase_Session::expireSessionCookie();
            }
        }

        if ($exception === false) {
            try {
                Tinebase_Core::initFramework();
            } catch (Throwable $e) {
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ .' initFramework exception: ' .
                    $e::class . ' ' . $e->getMessage());
                $exception = $e;
            }
        }

        if (false === $exception && null === Tinebase_Core::getUser() && $this->_request->getHeader('Authorization')) {
            try {
                $this->_handleAppPwdAuth();
            } catch (Throwable $t) {
                $exception = $t;
            }
        }
        
        $json = $this->_request->getContent();
        $json = Tinebase_Core::filterInputForDatabase($json);

        if (empty($json)) {
            // nginx cuts the JSON POST payload if out of disk space ... but also client might be sending us empty payload
            throw new Tinebase_Exception_SystemGeneric('Got empty JSON request');
        }

        try {
            $requests = Zend_Json::decode($json);
            if (! is_array($requests)) {
                throw new Zend_Json_Exception('JSON request needs to be an object or an array');
            }
        } catch (Zend_Json_Exception $zje) {
            // answer with a JSON-RPC parse error (id null) - the requests are unknown
            if (! headers_sent()) {
                header('Content-type: application/json');
            }
            echo $this->_handleException(
                (new Zend_Json_Server_Request())->setVersion('2.0'),
                new Tinebase_Exception_SystemGeneric(
                    'Invalid JSON request: ' . $zje->getMessage(),
                    Zend_Json_Server_Error::ERROR_PARSE
                )
            );
            return;
        }

        if (str_starts_with($json, '[')) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' batched request');
            }
            $isBatchedRequest = true;
        } else {
            $isBatchedRequest = false;
            $requests = [$requests];
        }

        $this->_logRequests($requests);
        $this->_addRequestsToSentryContext($requests);

        $response = array();
        foreach ($requests as $requestOptions) {
            if (is_array($requestOptions)) {
                if (isset($requestOptions['id']) && ! is_scalar($requestOptions['id'])) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::ERR)) Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__
                        . ' Request ID needs to be a scalar, got: ' . print_r($requestOptions['id'], true));
                    $response[] = null;
                } else {
                    $jsonRequest = new Zend_Json_Server_Request();
                    $jsonRequest->setOptions($requestOptions);

                    $response[] = $exception ?
                        $this->_handleException($jsonRequest, $exception) :
                        $this->_handle($jsonRequest);
                }
            } else {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Got empty or invalid request options: skip request.');
                $response[] = null;
            }
        }

        if (! headers_sent()) {
            header('Content-type: application/json');
        }

        try {
            $output = $isBatchedRequest ? '['. implode(',', $response) .']' : $response[0];
            $output = (string) $output;
            if (empty($output)) {
                throw new Zend_Json_Exception('json encoding failed - bad chars?');
            }
        } catch (Throwable $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Got non-json response, last json error: ' . json_last_error_msg() . ' ' . $e::class . ' ' .
                    $e->getMessage());
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    foreach ($response as $r) {
                        Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                            . ' response: ' . print_r($r->getResult(), true));
                    }
                }
            }

            // trying to fix this:
            foreach ($response as $r) {
                $result = $r->getResult();
                $this->_jsonClean($result);
                $r->setResult($result);
            }

            try {
                $output = $isBatchedRequest ? '['. implode(',', $response) .']' : $response[0];
                $output = (string) $output;
            } catch (Throwable $e) {
                $exception = new Zend_Server_Exception('Got error during json encode: ' . json_last_error_msg() . ' ' .
                    $e::class . ' ' . $e->getMessage());
                $output = $this->_handleException($this->_request, $exception);
            }
        }

        echo $output;
    }

    /**
     * log request in log
     *
     * @param array $requestData
     */
    protected function _logRequests(array $requestData): void
    {
        if (! Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            return;
        }

        $requestData = $this->_stripPasswordsFromRequestData($requestData);
        $requestData = var_export($requestData, true);
        $requestData = mb_substr($requestData, 0, 2 * 1024 * 1024); // limit log size to ~2 MB

            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . ' JSON request - raw data: ' . $requestData);
    }

    /**
     * @param array $requestData
     * @return array
     */
    protected function _stripPasswordsFromRequestData($requestData)
    {
        foreach ($requestData as $i => $request) {
            foreach (array('password', 'oldPassword', 'newPassword', 'accountPassword') as $field) {
                if (isset($requestData[$i]["params"][$field])) {
                    $requestData[$i]["params"][$field] = "*******";
                }
            }
            // TODO add more methods
            //      get this from SMD?
            if (($request['method'] ?? null) === 'Admin.resetPassword') {
                $requestData[$i]['params'][1] = "*******";
            }
        }
        return $requestData;
    }

    /**
     * add json data to sentry client as extra context
     *
     * @param array $requestData
     */
    protected function _addRequestsToSentryContext($requestData)
    {
        // TODO allow to configure this?
        if (Tinebase_Core::isRegistered('SENTRY')) {
            $requestData = $this->_stripPasswordsFromRequestData($requestData);
            Sentry\configureScope(function (Sentry\State\Scope $scope) use ($requestData): void {
                $scope->setExtra('requestData', $requestData);
            });
        }
    }

    /**
     * @param $data
     */
    protected function _jsonClean(&$data)
    {
        if (is_null($data) || is_int($data)) {
            // just return
        } elseif (is_string($data)) {
            $data = @mb_convert_encoding($data, 'utf8', 'utf8');
        } elseif (is_array($data)) {
            foreach($data as &$val) {
                $this->_jsonClean($val);
            }
            unset($val);
        } /*elseif (is_object($data)) {
            // bad, lets just hope for the best
        } else {
            // bad, lets just hope for the best
        }*/
    }
    
    /**
     * get JSON from cache or new instance
     * 
     * @param array $classes for Zend_Cache_Frontend_File
     * @return Zend_Json_Server
     */
    protected static function _getServer($classes = null)
    {
        $appPwd = Tinebase_Session::isStarted() ?
            Tinebase_Session::getSessionNamespace()->{Tinebase_Model_AppPassword::class} : null;

        $lifetime = defined('TINE20_BUILDTYPE') && TINE20_BUILDTYPE === Tinebase_Config::BUILD_TYPE_DEVELOPMENT ? 30 : 36000 /* 10 hours */;
        // setup cache if available and we are in production mode
        if (
            is_array($classes)
            && $cache = Tinebase_Core::getCache()
        ) {
            try {
                $cacheId = Tinebase_Helper::convertCacheId('_handle_' . sha1(json_encode($classes)) . '_' .
                    (self::userIsRegistered() ? Tinebase_Core::getUser()->getId() : Tinebase_Core::USER_ANONYMOUS) .
                    ($appPwd ? $appPwd->getId() : ''));

                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . " Get server from cache");
                }

                if ($serverCacheId = $cache->load($cacheId)) {
                    if (function_exists('apcu_fetch')
                        && is_string($serverCacheId)
                        && $server = apcu_fetch($serverCacheId)
                    ) {
                        return $server;
                    }
                    $server = $cache->load($serverCacheId);
                    if ($server instanceof Zend_Json_Server) {
                        if (function_exists('apcu_add') && is_string($serverCacheId)) {
                            apcu_add($serverCacheId, $server, $lifetime);
                        }
                        return $server;
                    }
                }
            } catch (Zend_Cache_Exception $zce) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                    Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                        . " Failed to create cache. Exception: \n". $zce);
                }
            }
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' setting up json server ...');
        }
        
        $server = new Tinebase_Server_ZendJsonWrapper();
        $server->setAutoEmitResponse(false);
        $server->setAutoHandleExceptions(false);
        if ($appPwd) {
            $server->setAllowList($appPwd->{Tinebase_Model_AppPassword::FLD_CHANNELS});
        }
        
        if (is_array($classes)) {
            foreach ($classes as $class => $namespace) {
                try {
                    $server->setClass($class, $namespace);
                } catch (Exception $e) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . " Failed to add JSON API for '$class' => '$namespace' Exception: \n". $e->getMessage());
                    Tinebase_Exception::log($e);
                }
            }
        }

        if (self::userIsRegistered() || $appPwd) {
            $definitions = self::_getModelConfigMethods('Tinebase_Server_Json');
            if ($appPwd) {
                $definitions = array_intersect_key($definitions, $appPwd->{Tinebase_Model_AppPassword::FLD_CHANNELS});
            }
            $server->loadFunctions($definitions);
        }
        
        if (isset($cache)) {
            $serverCacheId = $server->getCacheKey();
            if (function_exists('apcu_add')) {
                apcu_add($serverCacheId, $server, $lifetime);
            }
            if (false === $cache->test($serverCacheId)) {
                $cache->save($server, $serverCacheId, specificLifetime: $lifetime);
            }
            $cache->save($serverCacheId, $cacheId, specificLifetime: $lifetime);
        }

        return $server;
    }

    /**
     * handler for JSON api requests
     * @todo session expire handling
     * 
     * @param $request
     * @return JSON
     */
    protected function _handle($request, $retries = 0)
    {
        try {
            $method = $request->getMethod();
            Tinebase_Core::getLogger()->INFO(__METHOD__ . '::' . __LINE__ .' is JSON request. method: ' . $method);

            if ($method != 'Tinebase.login' && isset($_SERVER['HTTP_X_TINE20_CLIENTASSETHASH']) && $_SERVER['HTTP_X_TINE20_CLIENTASSETHASH'] &&
                $_SERVER['HTTP_X_TINE20_CLIENTASSETHASH'] != Tinebase_Frontend_Http_SinglePageApplication::getAssetHash()) {
                throw new Tinebase_Exception_ClientOutdated();
            }
            if (!Tinebase_Session::isStarted() || !Tinebase_Session::getSessionNamespace()->{Tinebase_Model_AppPassword::class}) {
                $jsonKey = $_SERVER['HTTP_X_TINE20_JSONKEY'] ?? '';
                $this->_checkJsonKey($method, $jsonKey);
            }
            
            if (empty($method)) {
                // SMD request
                return self::getServiceMap();
            }

            self::_checkAreaLock($method);
            self::_checkRateLimit(Tinebase_Server_Json::class, $method);
            
            $this->_methods[] = $method;

            $classes = self::_getServerClasses();
            $server = self::_getServer($classes);

            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                __METHOD__ . '::' . __LINE__ .' handle request ...');

            $response = $server->handle($request);
            if ($response->isError()) {
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' Got response error: '
                    . print_r($response->getError()->toArray(), true));
            }
            return $response;
            
        } catch (Throwable $exception) {
            if ($retries < 2 && Tinebase_Exception::isDbTransactionRetryable($exception)) {
                // NOTE: changes outside of the database (e.g. LDAP, IMAP) of the failed try are not rolled back
                Tinebase_TransactionManager::getInstance()->rollBack();
                Tinebase_Exception::log($exception);
                Tinebase_Exception::log(new Tinebase_Exception_Backend('Retryable database error'
                    . ' (deadlock / snapshot conflict), retrying: ' . $retries));
                return $this->_handle($request, $retries + 1);
            }
            return $this->_handleException($request, $exception);
        }
    }
    
    /**
     * handle exceptions
     * 
     * @param Zend_Json_Server_Request_Http|Tinebase_Http_Request $request
     * @param Throwable $exception
     * @return Zend_Json_Server_Response
     */
    protected function _handleException($request, $exception)
    {
        $suppressTrace = Tinebase_Core::getConfig()->get(Tinebase_Config::SUPPRESS_EXCEPTION_TRACES);
        if ($exception instanceof Tinebase_Exception_ProgramFlow) {
            Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $exception::class . ' -> ' .
                $exception->getMessage());
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' .
                $exception->getTraceAsString());
        } else {
            Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' ' . $exception::class . ' -> ' .
                $exception->getMessage());
            Tinebase_Exception::log($exception);
        }
        
        $exceptionData = method_exists($exception, 'toArray')? $exception->toArray() : array();
        $exceptionData['message'] = htmlentities($exception->getMessage(), ENT_COMPAT, 'UTF-8');
        $exceptionData['code']    = $exception->getCode();
        
        if ($exception instanceof Tinebase_Exception) {
            $exceptionData['appName'] = $exception->getAppName();
            $exceptionData['title'] = $exception->getTitle();
        }

        if ($suppressTrace !== true) {
            $exceptionData['trace'] = Tinebase_Exception::getTraceAsArray($exception);
        }

        $server = self::_getServer();
        $server->fault($exceptionData['message'], $exceptionData['code'], $exceptionData);
        
        $response = $server->getResponse();
        // NOTE: Tinebase_Http_Request has no getId() - should we add the function?
        if (method_exists($request, 'getId') && null !== ($id = $request->getId())) {
            $response->setId($id);
        }
        if ($request && null !== ($version = $request->getVersion())) {
            $response->setVersion($version);
        }
    
        return $response;
    }
    
    /**
     * return service map
     * 
     * @return Zend_Json_Server_Smd
     */
    public static function getServiceMap()
    {
        $classes = self::_getServerClasses();
        $server = self::_getServer($classes);
        
        $server->setTarget('index.php')
               ->setEnvelope(Zend_Json_Server_Smd::ENV_JSONRPC_2);
            
        return $server->getServiceMap();
    }

    /**
     * get frontend classes for json server
     *
     * @return array
     */
    protected static function _getServerClasses()
    {
        $classes = array();

        $classes['Tinebase_Frontend_Json'] = 'Tinebase';
        // only load restricted apis if no area_login lock is set or if it is unlocked already
        if (self::userIsRegistered() || (Tinebase_Session::isStarted() && Tinebase_Session::getSessionNamespace()->{Tinebase_Model_AppPassword::class})) {
            $classes['Tinebase_Frontend_Json_Container'] = 'Tinebase_Container';
            $classes['Tinebase_Frontend_Json_PersistentFilter'] = 'Tinebase_PersistentFilter';
            $classes['Tinebase_Frontend_Json_AreaLock'] = 'Tinebase_AreaLock';

            $userApplications = Tinebase_Core::getUser()->getApplications(TRUE);

            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                __METHOD__ . '::' . __LINE__ .' fetching app json classes');

            foreach ($userApplications as $application) {
                $jsonAppName = $application->name . '_Frontend_Json';
                if (class_exists($jsonAppName)) {
                    $classes[$jsonAppName] = $application->name;
                }
                if (class_exists($jsonAppName . 'Public')) {
                    $classes[$jsonAppName . 'Public'] = $application->name;
                }
            }
        } else {
            if (Tinebase_Core::isRegistered(Tinebase_Core::USER)) {
                $classes['Tinebase_Frontend_Json_AreaLock'] = 'Tinebase_AreaLock';
            }
            foreach (Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::ENABLED) as $application) {
                if (Tinebase_Config::APP_NAME === $application->name) {
                    continue;
                }
                if (! Tinebase_License::getInstance()->isPermitted($application->name)) {
                    continue;
                }
                $jsonAppName = $application->name . '_Frontend_JsonPublic';
                if (class_exists($jsonAppName)) {
                    $classes[$jsonAppName] = $application->name;
                }
            }
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__
            . ' Got frontend classes: ' . print_r($classes, true));

        return $classes;
    }

    /**
     * check json key
     *
     * @param string $method
     * @param string $jsonKey
     */
    protected function _checkJsonKey($method, $jsonKey)
    {
        // check json key for all methods but some exceptions
        if (
            !in_array($method, self::ANONYMOUS_METHODS)
            && ($jsonKey !== Tinebase_Core::get('jsonKey') || !self::userIsRegistered())
            && ('Tinebase_AreaLock.triggerMFA' !== $method || !is_object(Tinebase_Core::getUser()))
        ) {
            $request = Tinebase_Core::getRequest();
            if (!self::userIsRegistered()) {
                if (is_object(Tinebase_Core::getUser())) {
                    self::_checkAreaLock(Tinebase_Model_AreaLockConfig::AREA_LOGIN);
                }
                Tinebase_Core::getLogger()->INFO(__METHOD__ . '::' . __LINE__ .
                    ' Attempt to request a privileged Json-API method (' . $method . ') without authorisation from "' .
                    $request->getRemoteAddress() . '". (session timeout?)');
                Tinebase_Core::getLogger()->DEBUG(__METHOD__ . '::' . __LINE__ .
                    ' unauthorised request details: ' .
                    print_r($request->getServer()->toArray(), true));
            } else {
                Tinebase_Core::getLogger()->WARN(__METHOD__ . '::' . __LINE__ . ' Fatal: got wrong json key! (' . $jsonKey . ') Possible CSRF attempt!' .
                    ' affected account: ' . print_r(Tinebase_Core::getUser()->toArray(), true) .
                    ' request: ' . print_r($request->getServer()->toArray(), true)
                );
            }
            
            throw new Tinebase_Exception_AccessDenied('Not Authorised', 401);
        }
    }
    
    /**
    * returns request method
    *
    * @return string|NULL
    */
    public function getRequestMethod()
    {
        return (! empty($this->_methods)) ? implode('|', $this->_methods) : NULL;
    }

    /** this method will also check login area lock */
    public static function userIsRegistered()
    {
        return Tinebase_Core::isRegistered(Tinebase_Core::USER)
            && is_object(Tinebase_Core::getUser()) && self::checkLoginAreaLock();
    }

    public static function exposeApi($config)
    {
        return $config && $config->exposeJsonApi;
    }

    public static function getCommonApiMethods($simpleModelName)
    {
        return array(
            'get' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'string',
                        'name' => 'id',
                    )),
                ),
                'help'   => 'get one ' . $simpleModelName . ' identified by $id',
                'plural' => false,
            ),
            'count' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'filter',
                    )),
                ),
                'help'   => 'Count search results for ' . $simpleModelName . 's matching given arguments',
                'plural' => true,
            ),
            'search' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'filter',
                    )),
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'paging',
                    )),
                ),
                'help'   => 'Search for ' . $simpleModelName . 's matching given arguments',
                'plural' => true,
            ),
            'save' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'recordData',
                    )),
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'boolean',
                        'name' => 'duplicateCheck',
                        'optional' => true,
                    )),
                ),
                'help'   => 'Save ' . $simpleModelName . '',
                'plural' => false,
            ),
            'copy' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'recordData',
                    )),
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'boolean',
                        'name' => 'persist',
                    )),
                ),
                'help'   => 'Copy ' . $simpleModelName . ' persistent or just phantom',
                'plural' => false,
            ),
            'delete' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'ids',
                    )),
                ),
                'help'   => 'Delete multiple ' . $simpleModelName . 's',
                'plural' => true,
            ),
            /**
             * @param string $tempFileId to import
             * @param string $importDefinitionId
             * @param array $options additional import options
             * @param array $clientRecordData
             */
            'import' => array(
                'params' => array(
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'string',
                        'name' => 'tempFileId',
                    )),
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'string',
                        'name' => 'definitionId',
                    )),
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'importOptions',
                        'optional' => true,
                    )),
                    new Zend_Server_Method_Parameter(array(
                        'type' => 'array',
                        'name' => 'clientRecordData',
                        'optional' => true,
                    )),
                ),
                'help'   => 'Import ' . $simpleModelName . 's',
                'plural' => true,
            ),
        );
    }

    protected static function _getFrontend($application)
    {
        $appJsonFrontendClass = $application->name . '_Frontend_Json';
        if (class_exists($appJsonFrontendClass)) {
            $object = new $appJsonFrontendClass();
        } else {
            $object = new Tinebase_Frontend_Json_Generic($application->name);
        }

        return $object;
    }
}
