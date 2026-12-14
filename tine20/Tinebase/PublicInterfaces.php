<?php

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Server
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

declare(strict_types=1);

use Tinebase_Expressive_RouteHandler as RouteHandler;

/**
 * the register of the public interfaces: everything that can be called without a login
 *
 * - the public Expressive routes (RouteHandler::IS_PUBLIC) of all installed applications - also of the disabled ones
 *   and the ones switched off by a config / feature - with their metadata (RouteHandler::PUBLIC_SECURED_BY …)
 * - the anonymous methods of the HTTP API (Tinebase_Frontend_Http, Filemanager_Frontend_Download), the JSON API
 *   (Tinebase_Server_Json) and the Setup JSON API (Setup_Server_Json)
 * - the methods of the <App>_Frontend_JsonPublic classes
 * - the anonymous CLI methods (Tinebase_Server_Cli, <App>_Frontend_Cli::getAnonymousMethods())
 *
 * @package     Tinebase
 * @subpackage  Server
 */
class Tinebase_PublicInterfaces
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_PublicInterfaces> */
    use Tinebase_Controller_SingletonTrait;

    public const TYPE_ROUTE = 'route';
    public const TYPE_HTTP = 'http';
    public const TYPE_JSON = 'json';
    public const TYPE_JSON_PUBLIC = 'jsonPublic';
    public const TYPE_SETUP = 'setup';
    public const TYPE_CLI = 'cli';

    public const FLD_ID = 'id';
    public const FLD_TYPE = 'type';
    public const FLD_APPLICATION = 'application';
    public const FLD_NAME = 'name';
    public const FLD_HANDLER = 'handler';
    /** reachable right now: application enabled and all switches on */
    public const FLD_ENABLED = 'enabled';
    public const FLD_APPLICATION_ENABLED = 'applicationEnabled';
    /** [['type' => RouteHandler::SWITCH_*, 'application' => …, 'name' => …, 'label' => …, 'enabled' => bool]] */
    public const FLD_SWITCHES = 'switches';
    public const FLD_SECURED_BY = 'securedBy';
    /** [['model' => …, 'access' => 'read' | 'write']] */
    public const FLD_MODELS = 'models';
    /** as whom it acts: [RouteHandler::ACTS_AS_*] */
    public const FLD_ACTS_AS = 'actsAs';
    /** the roles of RouteHandler::PUBLIC_USER_ROLES */
    public const FLD_ROLES = 'roles';
    public const FLD_DESCRIPTION = 'description';
    /** the route declares its metadata (RouteHandler::PUBLIC_SECURED_BY …) */
    public const FLD_DOCUMENTED = 'documented';

    /**
     * all public interfaces of the installed applications
     *
     * @return array<array<string, mixed>>
     */
    public function getInterfaces(): array
    {
        $applications = Tinebase_Application::getInstance()->getApplications();
        // Tinebase first
        $applications->sort(fn(Tinebase_Model_Application $app) =>
            (Tinebase_Config::APP_NAME === $app->name ? '0' : '1') . $app->name);

        $result = [];
        foreach ($applications as $application) {
            $result = array_merge($result, $this->_getRoutes($application));
        }
        foreach ($applications as $application) {
            $result = array_merge($result, $this->_getMethods($application));
        }
        return array_merge($result, $this->_getSetupMethods());
    }

    /**
     * the anonymous methods of the Setup JSON API (setup.php) - Setup is no application in the database
     *
     * @return array<array<string, mixed>>
     */
    protected function _getSetupMethods(): array
    {
        $setup = new Tinebase_Model_Application([
            'name'      => 'Setup',
            'status'    => Tinebase_Application::ENABLED,
        ], true);
        $result = [];
        $methods = array_merge(
            Setup_Server_Json::ANONYMOUS_SETUP_METHODS,
            Setup_Server_Json::ANONYMOUS_SETUP_METHODS_WITHOUT_CONFIG
        );
        foreach ($methods as $method) {
            $result[] = $this->_getEntry(self::TYPE_SETUP, $setup, $method, [
                self::FLD_HANDLER       => $this->_getJsonHandler($method, 'Setup'),
                self::FLD_SECURED_BY    => [RouteHandler::SECURED_BY_NONE],
                self::FLD_ACTS_AS       => RouteHandler::ACTS_AS_ANONYMOUS,
                self::FLD_DOCUMENTED    => true,
                self::FLD_ENABLED       => !in_array($method, Setup_Server_Json::ANONYMOUS_SETUP_METHODS_WITHOUT_CONFIG)
                    || !Setup_Core::configFileExists(),
            ]);
        }
        return $result;
    }

    /**
     * the public routes of an application
     *
     * @param Tinebase_Model_Application $application
     * @return array<array<string, mixed>>
     */
    protected function _getRoutes(Tinebase_Model_Application $application): array
    {
        $className = $application->name . '_Controller';
        if (!class_exists($className) || !method_exists($className, 'addFastRoutes')) {
            return [];
        }

        try {
            $routes = Tinebase_Expressive_RouteRecorder::record([$className, 'addFastRoutes']);
        } catch (Throwable $t) {
            // one broken application must not hide the public interfaces of the others
            Tinebase_Exception::log($t);
            return [];
        }

        $result = [];
        foreach ($routes as $route) {
            $handler = $route['handler'];
            if (!is_array($handler) || !($handler[RouteHandler::IS_PUBLIC] ?? false)) {
                continue;
            }
            $name = implode(' ', $route['httpMethods']) . ' ' . $route['path'];
            $isDocumented = isset($handler[RouteHandler::PUBLIC_SECURED_BY]);
            $result[] = $this->_getEntry(self::TYPE_ROUTE, $application, $name, [
                self::FLD_HANDLER       => $handler[RouteHandler::CLASS_NAME] . '::' . $handler[RouteHandler::METHOD],
                self::FLD_SWITCHES      => $this->_normalizeSwitches($handler[RouteHandler::PUBLIC_SWITCH] ?? []),
                self::FLD_SECURED_BY    => (array)($handler[RouteHandler::PUBLIC_SECURED_BY] ?? []),
                self::FLD_MODELS        => $this->_normalizeModels($handler[RouteHandler::PUBLIC_MODELS] ?? []),
                self::FLD_ACTS_AS       => (array)($handler[RouteHandler::PUBLIC_ACTS_AS]
                    ?? (isset($handler[RouteHandler::PUBLIC_USER_ROLES]) ? RouteHandler::ACTS_AS_ROUTE_ROLE : [])),
                self::FLD_ROLES         => $handler[RouteHandler::PUBLIC_USER_ROLES] ?? [],
                self::FLD_DESCRIPTION   => $handler[RouteHandler::PUBLIC_DESCRIPTION] ?? null,
                self::FLD_DOCUMENTED    => $isDocumented,
            ]);
        }
        return $result;
    }

    /**
     * the anonymous methods of the HTTP, JSON, Setup and CLI APIs and the JsonPublic methods of an application
     *
     * @param Tinebase_Model_Application $application
     * @return array<array<string, mixed>>
     */
    protected function _getMethods(Tinebase_Model_Application $application): array
    {
        $result = [];
        $anonymous = [
            self::FLD_SECURED_BY    => [RouteHandler::SECURED_BY_NONE],
            self::FLD_ACTS_AS       => RouteHandler::ACTS_AS_ANONYMOUS,
            self::FLD_DOCUMENTED    => true,
        ];

        if (Tinebase_Config::APP_NAME === $application->name) {
            foreach (Tinebase_Frontend_Http::ANONYMOUS_METHODS as $method) {
                $result[] = $this->_getEntry(self::TYPE_HTTP, $application, 'Tinebase.' . $method, $anonymous + [
                    self::FLD_HANDLER       => Tinebase_Frontend_Http::class . '::' . $method,
                ]);
            }
            foreach (Tinebase_Server_Json::ANONYMOUS_METHODS as $method) {
                if ('' === $method) {
                    // the service map (SMD)
                    continue;
                }
                $result[] = $this->_getEntry(self::TYPE_JSON, $application, $method, $anonymous + [
                    self::FLD_HANDLER       => $this->_getJsonHandler($method),
                ]);
            }
            foreach (Tinebase_Server_Cli::getAnonymousMethods() as $method) {
                $result[] = $this->_getEntry(self::TYPE_CLI, $application, $method, $anonymous + [
                    self::FLD_HANDLER       => Tinebase_Frontend_Cli::class . '::' . explode('.', $method)[1],
                ]);
            }
            return $result;
        }

        if ('Filemanager' === $application->name) {
            $descriptions = [
                // _('Download of a file of a download link')
                'downloadNode'      => 'Download of a file of a download link',
                // _('Shows the file or folder of a download link')
                'displayNode'       => 'Shows the file or folder of a download link',
                // _('Helper that only encodes its parameter')
                'urlEncodeArray'    => 'Helper that only encodes its parameter',
            ];
            foreach (Filemanager_Frontend_Download::ANONYMOUS_METHODS as $method) {
                $isHelper = 'urlEncodeArray' === $method;
                $result[] = $this->_getEntry(self::TYPE_HTTP, $application, 'Download.' . $method, [
                    self::FLD_HANDLER       => Filemanager_Frontend_Download::class . '::' . $method,
                    self::FLD_SECURED_BY    => $isHelper ? [RouteHandler::SECURED_BY_NONE]
                        : [RouteHandler::SECURED_BY_TOKEN, RouteHandler::SECURED_BY_PASSWORD],
                    self::FLD_MODELS        => $isHelper ? [] : $this->_normalizeModels([
                        Filemanager_Model_DownloadLink::class => 'read',
                        Tinebase_Model_Tree_Node::class => 'read',
                    ]),
                    self::FLD_ACTS_AS       => $isHelper ? RouteHandler::ACTS_AS_ANONYMOUS
                        : RouteHandler::ACTS_AS_LINK_CREATOR,
                    self::FLD_DESCRIPTION   => $descriptions[$method] ?? null,
                    self::FLD_DOCUMENTED    => isset($descriptions[$method]),
                    // Tinebase_Server_Http offers the class Download to everyone, without checking the application
                    self::FLD_APPLICATION_ENABLED => true,
                ]);
            }
        }

        $jsonPublicClass = $application->name . '_Frontend_JsonPublic';
        if (class_exists($jsonPublicClass)) {
            foreach ((new ReflectionClass($jsonPublicClass))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                // Zend_Json_Server offers all public methods, also the static and the inherited ones
                if (str_starts_with($method->getName(), '__')) {
                    continue;
                }
                $name = $application->name . '.' . $method->getName();
                $result[] = $this->_getEntry(self::TYPE_JSON_PUBLIC, $application, $name, [
                    self::FLD_HANDLER       => $method->getDeclaringClass()->getName() . '::' . $method->getName(),
                    self::FLD_DOCUMENTED    => false,
                ]);
            }
        }

        $cliClass = $application->name . '_Frontend_Cli';
        if (class_exists($cliClass) && method_exists($cliClass, 'getAnonymousMethods')) {
            foreach (call_user_func([$cliClass, 'getAnonymousMethods']) as $method) {
                $result[] = $this->_getEntry(self::TYPE_CLI, $application, $method, $anonymous + [
                    self::FLD_HANDLER       => $cliClass . '::' . explode('.', $method)[1],
                ]);
            }
        }

        return $result;
    }

    /**
     * @param string $type
     * @param Tinebase_Model_Application $application
     * @param string $name
     * @param array $data
     * @return array<string, mixed>
     */
    protected function _getEntry(
        string $type,
        Tinebase_Model_Application $application,
        string $name,
        array $data
    ): array {
        $applicationEnabled = $data[self::FLD_APPLICATION_ENABLED] ?? (
            Tinebase_Application::ENABLED === $application->status
            // Tinebase can't be disabled, the CLI doesn't check the state of the application
            || Tinebase_Config::APP_NAME === $application->name || self::TYPE_CLI === $type
        );
        $switches = $data[self::FLD_SWITCHES] ?? [];
        foreach ($switches as &$switch) {
            $switch = $this->_resolveSwitch($switch);
        }
        unset($switch);

        $translation = Tinebase_Translation::getTranslation($application->name);
        $description = $data[self::FLD_DESCRIPTION] ?? null;

        return array_merge($data, [
            self::FLD_ID                    => $type . ':' . $name,
            self::FLD_TYPE                  => $type,
            self::FLD_APPLICATION           => $application->name,
            self::FLD_NAME                  => $name,
            self::FLD_ENABLED               => $applicationEnabled && ($data[self::FLD_ENABLED] ?? true)
                && count(array_filter($switches, fn($switch) => !$switch['enabled'])) === 0,
            self::FLD_APPLICATION_ENABLED   => $applicationEnabled,
            self::FLD_SWITCHES              => $switches,
            self::FLD_SECURED_BY            => $data[self::FLD_SECURED_BY] ?? [],
            self::FLD_MODELS                => $data[self::FLD_MODELS] ?? [],
            self::FLD_ACTS_AS               => (array)($data[self::FLD_ACTS_AS] ?? []),
            self::FLD_ROLES                 => $data[self::FLD_ROLES] ?? [],
            self::FLD_DESCRIPTION           => $description ? $translation->_($description) : null,
            self::FLD_DOCUMENTED            => $data[self::FLD_DOCUMENTED] ?? false,
        ]);
    }

    /**
     * RouteHandler::PUBLIC_SWITCH: one switch or a list of switches (all of them must be on)
     *
     * @param array $switches
     * @return array<array{type: string, application: string, name: string, key?: string}>
     */
    protected function _normalizeSwitches(array $switches): array
    {
        if (isset($switches['type'])) {
            $switches = [$switches];
        }
        return array_values(array_map(fn(array $switch) => array_filter([
            'type'          => $switch['type'],
            'application'   => $switch['app'],
            'name'          => $switch['name'] ?? null,
            'key'           => $switch['key'] ?? null,
        ]), $switches));
    }

    /**
     * RouteHandler::PUBLIC_MODELS: [model => 'read' | 'write']
     *
     * @param array $models
     * @return array<array{model: string, access: string, label: string}>
     */
    protected function _normalizeModels(array $models): array
    {
        $result = [];
        foreach ($models as $model => $access) {
            $result[] = ['model' => $model, 'access' => $access, 'label' => $this->_getModelLabel($model)];
        }
        return $result;
    }

    /**
     * the translated name of the records of a model (model configuration), else the name of the model
     *
     * @param string $model
     * @return string
     */
    protected function _getModelLabel(string $model): string
    {
        [$appName, , $modelName] = array_pad(explode('_', $model, 3), 3, $model);
        try {
            $isRecord = class_exists($model) && is_subclass_of($model, Tinebase_Record_Interface::class);
            if ($isRecord && ($recordsName = $model::getConfiguration()?->recordsName)) {
                return Tinebase_Translation::getTranslation($appName)->_($recordsName);
            }
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        }
        return $modelName;
    }

    /**
     * the state and the label of a switch
     *
     * @param array $switch
     * @return array
     */
    protected function _resolveSwitch(array $switch): array
    {
        $appName = $switch['application'];
        $switch['enabled'] = false;
        $switch['label'] = $switch['name'] ?? $appName;
        if (!Tinebase_Application::getInstance()->isInstalled($appName)) {
            return $switch;
        }

        try {
            $config = Tinebase_Config_Abstract::factory($appName);
            switch ($switch['type']) {
                case RouteHandler::SWITCH_APP:
                    $switch['enabled'] = Tinebase_Application::getInstance()->isInstalled($appName, true);
                    break;
                case RouteHandler::SWITCH_FEATURE:
                    $switch['enabled'] = (bool)$config->featureEnabled($switch['name']);
                    $definition = $config->getDefinition(Tinebase_Config_Abstract::ENABLED_FEATURES);
                    $label = $definition['content'][$switch['name']]['label'] ?? null;
                    break;
                case RouteHandler::SWITCH_CONFIG:
                    $value = $config->get($switch['name']);
                    if (isset($switch['key'])) {
                        $value = $value->{$switch['key']} ?? null;
                    }
                    $switch['enabled'] = $value instanceof Countable ? count($value) > 0 : !empty($value);
                    $label = $config->getDefinition($switch['name'])['label'] ?? null;
                    break;
            }
            if (!empty($label)) {
                $switch['label'] = Tinebase_Translation::getTranslation($appName)->_($label);
            }
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        }
        return $switch;
    }

    /**
     * the class::method of a JSON API method like "Tinebase.login" or "Tinebase_AreaLock.unlock"
     *
     * @param string $method
     * @param string $frontend 'Frontend' or 'Setup' (Setup_Frontend_Json)
     * @return string
     */
    protected function _getJsonHandler(string $method, string $frontend = ''): string
    {
        [$prefix, $methodName] = explode('.', $method);
        if ('Setup' === $frontend) {
            $class = $prefix . '_Frontend_Json';
        } elseif (str_contains($prefix, '_')) {
            // e.g. Tinebase_AreaLock → Tinebase_Frontend_Json_AreaLock
            [$app, $sub] = explode('_', $prefix, 2);
            $class = $app . '_Frontend_Json_' . $sub;
        } else {
            $class = $prefix . '_Frontend_Json';
        }
        return $class . '::' . $methodName;
    }
}
