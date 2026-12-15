<?php

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Expressive
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

declare(strict_types=1);

/**
 * collects the routes of addFastRoutes() instead of dispatching them, for the register of the public interfaces
 * (Tinebase_PublicInterfaces)
 *
 * While it records:
 * - addFastRoutes() also adds the routes that are switched off (e.g. by a feature) - check isRecorder() - so the
 *   register can list them as off
 * - Tinebase_Expressive_RouteHandler::toArray() contains the metadata of the public routes (PUBLIC_SECURED_BY …),
 *   which the FastRoute cache doesn't need
 *
 * @package     Tinebase
 * @subpackage  Expressive
 */
class Tinebase_Expressive_RouteRecorder extends \FastRoute\RouteCollector
{
    protected static int $_recording = 0;

    /**
     * @var array<array{httpMethods: string[], path: string, handler: mixed}>
     */
    protected array $_routes = [];

    public function __construct()
    {
        parent::__construct(new \FastRoute\RouteParser\Std(), new \FastRoute\DataGenerator\GroupCountBased());
    }

    /**
     * the route collector of addFastRoutes() only records the routes
     *
     * @param \FastRoute\RouteCollector $routeCollector
     * @return bool
     */
    public static function isRecorder(\FastRoute\RouteCollector $routeCollector): bool
    {
        return $routeCollector instanceof self;
    }

    /**
     * a recorder is collecting routes right now
     *
     * @return bool
     */
    public static function isRecording(): bool
    {
        return self::$_recording > 0;
    }

    /**
     * records the routes the callback adds to the recorder
     *
     * @param callable $addRoutes gets the recorder, e.g. [Calendar_Controller::class, 'addFastRoutes']
     * @return array<array{httpMethods: string[], path: string, handler: mixed}>
     */
    public static function record(callable $addRoutes): array
    {
        $recorder = new self();
        ++self::$_recording;
        try {
            $addRoutes($recorder);
        } finally {
            --self::$_recording;
        }
        return $recorder->getRoutes();
    }

    /**
     * @param string|string[] $httpMethod
     * @param string $route
     * @param mixed $handler
     */
    public function addRoute($httpMethod, $route, $handler)
    {
        $this->_routes[] = [
            'httpMethods'   => (array)$httpMethod,
            'path'          => $this->currentGroupPrefix . $route,
            'handler'       => $handler,
        ];
    }

    /**
     * @return array<array{httpMethods: string[], path: string, handler: mixed}>
     */
    public function getRoutes(): array
    {
        return $this->_routes;
    }
}
