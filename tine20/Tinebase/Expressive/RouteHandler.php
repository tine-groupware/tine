<?php
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Expressive
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2017-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Tinebase Expressive Route Handler
 *
 * use the toArray method and put the result as route handler into FastRoute
 * use the fromArray method with the data received as route handler from FastRoute
 *
 * as for each route one "instance" will be cached in FastRoute (using var_export), the most efficient method is
 * to use a plain and simple array.
 *
 * @package     Tinebase
 * @subpackage  Expressive
 */
class Tinebase_Expressive_RouteHandler
{
    // only public routes can ignore the maintenance mode
    public const IGNORE_MAINTENANCE_MODE = 'ignoreMaintenanceMode';
    public const IGNORE_MAINTENANCE_MODE_CALLBACK = 'ignoreMaintenanceModeCB';
    public const IS_PUBLIC = 'isPublic';
    public const PUBLIC_USER_ROLES = 'publicUserRoles';

    // the register of the public interfaces (Tinebase_PublicInterfaces, Admin): what a public route is, how it is
    // secured and what it touches
    /** how the public route is secured: a list of SECURED_BY_* */
    public const PUBLIC_SECURED_BY = 'publicSecuredBy';
    /** what turns the public route on: ['type' => SWITCH_*, 'app' => …, 'name' => …] - default: its application */
    public const PUBLIC_SWITCH = 'publicSwitch';
    /** the data the public route reads / writes: [model => 'read' | 'write'] */
    public const PUBLIC_MODELS = 'publicModels';
    /** as whom the public route acts: ACTS_AS_* or a list of them (e.g. the link creator or the user of a token) */
    public const PUBLIC_ACTS_AS = 'publicActsAs';
    /** what the public route is for - English, translated with its application */
    public const PUBLIC_DESCRIPTION = 'publicDescription';

    public const SECURED_BY_NONE = 'none';
    /** a secret in the URL / request: link id, poll id, auth key, access token */
    public const SECURED_BY_TOKEN = 'token';
    public const SECURED_BY_JWT = 'jwt';
    public const SECURED_BY_API_KEY = 'apiKey';
    public const SECURED_BY_IP = 'ip';
    /** username + password of an account */
    public const SECURED_BY_CREDENTIALS = 'credentials';
    /** a password of the object, e.g. of a download link or poll */
    public const SECURED_BY_PASSWORD = 'password';
    /** the protocol itself, e.g. OAuth2 / OpenID Connect / SAML */
    public const SECURED_BY_PROTOCOL = 'protocol';

    public const SWITCH_APP = 'app';
    public const SWITCH_CONFIG = 'config';
    public const SWITCH_FEATURE = 'feature';

    /** the anonymous user, with the ACL of the controllers switched off where needed */
    public const ACTS_AS_ANONYMOUS = 'anonymous';
    /** the user who created the link / poll (capability link) */
    public const ACTS_AS_LINK_CREATOR = 'linkCreator';
    /** the owner of the URL, e.g. of a free/busy URL */
    public const ACTS_AS_URL_OWNER = 'urlOwner';
    /** the anonymous user with the roles of PUBLIC_USER_ROLES */
    public const ACTS_AS_ROUTE_ROLE = 'routeRole';
    /** the user the credentials / token / protocol identify */
    public const ACTS_AS_TOKEN_USER = 'tokenUser';

    protected const PUBLIC_INFO_KEYS = [self::PUBLIC_SECURED_BY, self::PUBLIC_SWITCH, self::PUBLIC_MODELS,
        self::PUBLIC_ACTS_AS, self::PUBLIC_DESCRIPTION];
    public const UNAUTHORIZED_REDIRECT_LOGIN = 'unauthRedirectLogin';
    public const CLASS_NAME = 'class';
    public const METHOD = 'method';
    public const NAME = 'name';

    /**
     * pipeInject data should be an array of arrays containing the PIPE_INJECT_* data
     */
    public const PIPE_INJECT = 'pipeInject';
    public const PIPE_INJECT_CLASS = 'pIClass';

    /**
     * @var array
     */
    protected $_vars = null;

    protected $_ignoreMaintenanceMode = false;

    /** @var ?callable $_ignoreMaintenanceModeCallBack */
    protected $_ignoreMaintenanceModeCallBack = null;
    protected $_isPublic = false;
    protected $_publicUserRoles = null;
    protected $_publicUserRolesIds = null;
    protected array $_publicInfo = [];
    protected bool $_unauthRedirectLogin = false;

    protected $_class = null;
    protected $_method = null;
    protected $_methodParams = [];
    protected $_isStatic = false;
    protected $_hasGetInstance = true;
    protected $_pipeInjectData = [];
    protected $_name = null;

    /**
     * Tinebase_Expressive_RouteHandler constructor.
     * @param string $class
     * @param string $method
     * @param array $_options
     */
    public function __construct($class, $method, array $_options = [])
    {
        if (isset($_options[self::IGNORE_MAINTENANCE_MODE])) {
            $this->_ignoreMaintenanceMode = (bool) $_options[self::IGNORE_MAINTENANCE_MODE];
        }
        if (isset($_options[self::IGNORE_MAINTENANCE_MODE_CALLBACK]) && is_array($_options[self::IGNORE_MAINTENANCE_MODE_CALLBACK])) {
            $this->_ignoreMaintenanceModeCallBack = $_options[self::IGNORE_MAINTENANCE_MODE_CALLBACK];
        }
        if (isset($_options[self::IS_PUBLIC])) {
            $this->_isPublic = (bool) $_options[self::IS_PUBLIC];
            if (isset($_options[self::PUBLIC_USER_ROLES])) {
                $this->_publicUserRoles = $_options[self::PUBLIC_USER_ROLES];
            }
            $this->_publicInfo = array_intersect_key($_options, array_flip(self::PUBLIC_INFO_KEYS));
        }
        $this->_unauthRedirectLogin = (bool)($_options[self::UNAUTHORIZED_REDIRECT_LOGIN] ?? false);
        if (isset($_options[self::PIPE_INJECT])) {
            $this->_pipeInjectData = $_options[self::PIPE_INJECT];
        }
        if (isset($_options[self::NAME])) {
            $this->_name = $_options[self::NAME];
        } else {
            $this->_name = $class . '::' . $method;
        }

        $this->_class = $class;
        $this->_method = $method;
        $reflection = new ReflectionMethod($class, $method);
        $this->_methodParams = $reflection->getParameters();
        $this->_isStatic = $reflection->isStatic();
        $this->_hasGetInstance = method_exists($class, 'getInstance');
    }

    public function getName(): string
    {
        return $this->_name;
    }

    /**
     * the goal is to keep this array slim, it will be stored by var_export in the FastRoute cache
     *
     * @return array
     */
    public function toArray()
    {
        $result = [
            self::CLASS_NAME        => $this->_class,
            self::METHOD            => $this->_method,
        ];
        if (false !== $this->_isPublic) {
            $result[self::IS_PUBLIC] = $this->_isPublic;
            if (null !== $this->_publicUserRoles) {
                $result[self::PUBLIC_USER_ROLES] = $this->_publicUserRoles;
            }
            if (false !== $this->_ignoreMaintenanceMode) {
                $result[self::IGNORE_MAINTENANCE_MODE] = $this->_ignoreMaintenanceMode; // only public routes can ignore maintenance mode
            }
            if (is_array($this->_ignoreMaintenanceModeCallBack)) {
                $result[self::IGNORE_MAINTENANCE_MODE_CALLBACK] = $this->_ignoreMaintenanceModeCallBack;
            }
            if (Tinebase_Expressive_RouteRecorder::isRecording()) {
                // only the register of the public interfaces needs the metadata, not the FastRoute cache
                $result += $this->_publicInfo;
            }
        }
        if (!empty($this->_pipeInjectData)) {
            $result[self::PIPE_INJECT] = $this->_pipeInjectData;
        }
        if ($this->_unauthRedirectLogin) {
            $result[self::UNAUTHORIZED_REDIRECT_LOGIN] = $this->_unauthRedirectLogin;
        }

        return $result;
    }

    /**
     * @param array $data
     * @return Tinebase_Expressive_RouteHandler
     */
    public static function fromArray(array $data)
    {
        $className = static::class;
        $instance = new $className($data[self::CLASS_NAME], $data[self::METHOD], $data);
        return $instance;
    }

    public function unauthorizedRedirectLogin(): bool
    {
        return $this->_unauthRedirectLogin;
    }

    /**
     * @return bool
     */
    public function isPublic()
    {
        return $this->_isPublic;
    }

    /**
     * the metadata of a public route for the register of the public interfaces (PUBLIC_SECURED_BY …)
     *
     * @return array
     */
    public function getPublicInfo(): array
    {
        return $this->_publicInfo;
    }

    /**
     * @return array|null the names of the roles the anonymous user gets for the request
     */
    public function getPublicUserRoleNames(): ?array
    {
        return $this->_publicUserRoles;
    }

    public function ignoreMaintenanceMode(): bool
    {
        return $this->_ignoreMaintenanceMode ?: (is_callable($this->_ignoreMaintenanceModeCallBack) ? call_user_func($this->_ignoreMaintenanceModeCallBack) : false);
    }

    /**
     * @return bool
     */
    public function hasPipeInject()
    {
        return !empty($this->_pipeInjectData);
    }

    /**
     * @return array
     */
    public function getPipeInject()
    {
        return $this->_pipeInjectData;
    }

    /**
     * @param array $array
     */
    public function setVars(array $array)
    {
        $this->_vars = $array;
    }

    /**
     * @return string
     */
    public function getApplicationName()
    {
        return current(explode('_', (string) $this->_class));
    }

    /**
     * TODO think about return type? should it be Tinebase_Record_Interface|Tinebase_Record_RecordSet
     * @return mixed
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function dispatch()
    {
        if (class_exists('Tideways\Profiler')) {
            \Tideways\Profiler::setTransactionName('Expressive: ' . $this->getName());
        }

        $orderedParams = [];
        foreach ($this->_methodParams as $refParam) {
            $refParamName = $refParam->getName();
            if (isset($this->_vars[$refParamName])) {
                // TODO: $refParam->getClass() -> create instance
                $orderedParams[$refParamName] = $this->_vars[$refParamName];
            } elseif ($refParam->isOptional()) {
                $orderedParams[$refParamName] = $refParam->getDefaultValue();
            } else {
                // TODO: $refParam->getClass() -> check for factory maybe?
                // TODO: dependency injection!
                throw new Tinebase_Exception_InvalidArgument($this->_class . '::' . $this->_method
                    . ' is missing required parameter: ' . $refParam->getName());
            }
        }

        if ($this->_isStatic) {
            $callable = [$this->_class, $this->_method];
        } elseif ($this->_hasGetInstance) {
            $callable = [call_user_func([$this->_class, 'getInstance']), $this->_method];
        } else {
            $callable = [new $this->_class, $this->_method];
        }

        Tinebase_Server_Expressive::checkRateLimit($this->_class . '.' . $this->_method);

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::'
                . __LINE__ . ' Calling: ' . $this->_class . '::' . $this->_method);
        }

        return call_user_func_array($callable, $orderedParams);
    }

    public function setPublicRoles()
    {
        if (null === $this->_publicUserRoles) return;

        if (null === $this->_publicUserRolesIds) {
            $this->_publicUserRolesIds = Tinebase_Acl_Roles::getInstance()->search(new Tinebase_Model_RoleFilter([
                ['field' => 'name', 'operator' => 'in', 'value' => $this->_publicUserRoles]
            ]))->getArrayOfIds();
        }

        $currentUser = Tinebase_Core::getUser();
        if (! $currentUser) {
            $currentUser = Tinebase_User::getInstance()->getFullUserByLoginName(Tinebase_User::SYSTEM_USER_ANONYMOUS);
            Tinebase_Core::set(Tinebase_Core::USER, $currentUser);
        }

        Tinebase_Acl_Roles::getInstance()->injectRoleMemberships($this->_publicUserRolesIds, $currentUser->getId());
        // the grants of the user cached in this request don't include the roles of the route
        Tinebase_Container::getInstance()->resetClassCache();
    }

    public function unsetPublicRoles()
    {
        if (null === $this->_publicUserRoles) return;
        Tinebase_Acl_Roles::getInstance()->unInjectRoleMemberships(Tinebase_Core::getUser()->getId());
        Tinebase_Container::getInstance()->resetClassCache();
    }
}
