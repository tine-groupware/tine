<?php
/**
 * main controller for DFCom application
 *
 * @package     DFCom
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Stefanie Stamer <s.stamer@metaways.de>
 * @copyright   Copyright (c) 2018 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * Device controller class for DFCom application
 *
 * @package     DFCom
 * @subpackage  Controller
 */
class DFCom_Controller extends Tinebase_Controller_Event
{
    /**
     * holds the instance of the singleton
     *
     * @var DFCom_Controller
     */
    private static $_instance = NULL;

    /**
     * holds the default Model of this application
     * @var string
     */
    protected static $_defaultModel = DFCom_Model_Device::class;

    /**
     * application name (is needed in checkRight())
     *
     * @var string
     */
    protected $_applicationName = 'DFCom';

    /**
     * don't clone. Use the singleton.
     *
     */
    private function __clone()
    {
    }

    /**
     * the singleton pattern
     *
     * @return DFCom_Controller
     */
    public static function getInstance()
    {
        if (self::$_instance === NULL) {
            self::$_instance = new DFCom_Controller();
        }

        return self::$_instance;
    }

    /**
     * event handler function
     *
     * all events get routed through this function
     *
     * @param Tinebase_Event_Abstract $_eventObject the eventObject
     */
    protected function _handleEvent(Tinebase_Event_Abstract $_eventObject)
    {

    }

    public static function addFastRoutes(\FastRoute\RouteCollector $routeCollector): void
    {
        $routeCollector->addGroup('/DFCom/v1', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->get('/device/dispatchRecord', (new Tinebase_Expressive_RouteHandler(
                DFCom_Controller_Device::class, 'dispatchRecord', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    DFCom_Model_Device::class => 'write',
                    DFCom_Model_DeviceList::class => 'write',
                    DFCom_Model_DeviceRecord::class => 'write',
                    HumanResources_Model_Employee::class => 'read',
                    HumanResources_Model_AttendanceRecord::class => 'write',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => [
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                    Tinebase_Expressive_RouteHandler::ACTS_AS_TOKEN_USER,
                ],
                // _('Records of a DataFox device (clock in / out)')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Records of a DataFox device (clock in / out)',
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [
                    DFCom_Config::PUBLIC_ROLE_NAME
                ],
            ]))->toArray());
            $routeCollector->get('/device/{deviceId}/list/{listId}[/{authKey}]', (new Tinebase_Expressive_RouteHandler(
                DFCom_Controller_DeviceList::class, 'getDeviceList', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    DFCom_Model_Device::class => 'write',
                    DFCom_Model_DeviceList::class => 'read',
                    HumanResources_Model_Employee::class => 'read',
                    HumanResources_Model_FreeTimeType::class => 'read',
                    Timetracker_Model_Timeaccount::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => [
                    Tinebase_Expressive_RouteHandler::ACTS_AS_ROUTE_ROLE,
                    Tinebase_Expressive_RouteHandler::ACTS_AS_TOKEN_USER,
                ],
                // _('List download for a DataFox device')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'List download for a DataFox device',
                Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [
                    DFCom_Config::PUBLIC_ROLE_NAME
                ],
            ]))->toArray());
        });
    }
}