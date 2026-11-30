<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia wulff <t.wulff@metaways.de>
 */
class Tinebase_Frontend_Http_CspRegistry
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_Frontend_Http_CspRegistry> */
    use Tinebase_Controller_SingletonTrait;

    protected static array $_sources = [
        'script-src'  => [],
        'connect-src' => [],
        'img-src'     => [],
        'frame-src'   => [],
        'style-src'   => [],
        'object-src'  => [],
        'font-src'    => [],
    ];

    public function addSource(string $directive, string $source): void
    {
        if (!array_key_exists($directive, self::$_sources)) {
            throw new Tinebase_Exception_InvalidArgument(
                "Unknown CSP directive: $directive"
            );
        }

        if (!in_array($source, self::$_sources[$directive], true)) {
            self::$_sources[$directive][] = $source;
        }
    }

    public function getSources(string $directive): array
    {
        return self::$_sources[$directive] ?? [];
    }

    public function reset(): void
    {
        array_walk(self::$_sources, fn(&$v) => $v = []);
    }

    public function registerAppSources(): void
    {
        if (! Tinebase_Application::getInstance()->isInstalled(Tinebase_Config::APP_NAME)) {
            // not installed yet - no app sources, the client shows the setup required message
            return;
        }

        $allApps = Tinebase_Application::getInstance()->getApplications();
        foreach ($allApps as $app) {
            if (Tinebase_Application::getInstance()->isInstalled($app->id, true)) {
                $appConfig = $app->name . '_Config';
                if (class_exists($appConfig) && method_exists($appConfig, 'registerCspSources')) {
                    $appConfig::getInstance()->registerCspSources();
                }
            }
        }
    }
}
