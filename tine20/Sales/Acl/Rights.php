<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 * 
 * @package     Sales
 * @subpackage  Acl
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

/**
 * this class handles the rights for the crm application
 * 
 * a right is always specific to an application and not to a record
 * examples for rights are: admin, run
 * 
 * to add a new right you have to do these 3 steps:
 * - add a constant for the right
 * - add the constant to the $addRights in getAllApplicationRights() function
 * . add getText identifier in getTranslatedRightDescriptions() function
 * 
 * TODO: make the manage_ right generic for each model
 * 
 * @package     Tinebase
 * @subpackage  Acl
 */
class Sales_Acl_Rights extends Tinebase_Acl_Rights_Abstract
{
    /**
     * the right to manage products
     * @staticvar string
     */
    const MANAGE_PRODUCTS = 'manage_products';
    
    /**
     * the right to manage contracts
     * @staticvar string
     */
    const MANAGE_CONTRACTS = 'manage_contracts';

    /**
     * the right to manage contracts
     * @staticvar string
     */
    const MANAGE_DIVISIONS = 'manage_divisions';
    
    /**
     * the right to manage customers
     * 
     * @staticvar string
     */
    const MANAGE_CUSTOMERS = 'manage_customers';
    
    /**
     * the right to manage suppliers
     * 
     * @staticvar string
     */
    const MANAGE_SUPPLIERS = 'manage_suppliers';
    
    /**
     * the right to manage offers
     *
     * @staticvar string
     */
    const MANAGE_OFFERS = 'manage_offers';
    
    /**
     * the right to manage order confirmations
     *
     * @staticvar string
     */
    const MANAGE_ORDERCONFIRMATIONS = 'manage_orderconfirmations';
    
    /**
     * the right to change the number of order confirmations after creating
     *
     * @staticvar string
     */
    const CHANGE_OC_NUMBER = 'change_oc_number';
    
    /**
     * the right to change or set the number of invoices
     *
     * @staticvar string
     */
    const SET_INVOICE_NUMBER = 'set_invoice_number';
    
    /**
     * the right to manage invoices
     * 
     * @staticvar string
     */
    const MANAGE_INVOICES = 'manage_invoices';
    
    /**
     * the right to manage purchase invoices
     * 
     * @staticvar string
     */
    const MANAGE_PURCHASE_INVOICES = 'manage_purchase_invoices';
    
    /**
     * the right to manage credits
     * 
     * @staticvar string
     */
    const MANAGE_CREDITS = 'manage_credits';
    
    /**
     * holds the instance of the singleton
     *
     * @var Sales_Acl_Rights
     */
    private static $_instance = NULL;
    
    /**
     * the clone function
     *
     * disabled. use the singleton
     */
    private function __clone() 
    {
    }
    
    /**
     * the singleton pattern
     *
     * @return Sales_Acl_Rights
     */
    public static function getInstance() 
    {
        if (self::$_instance === NULL) {
            self::$_instance = new self();
        }
        
        return self::$_instance;
    }
    
    /**
     * get all possible application rights
     *
     * @return  array   all application rights
     */
    public function getAllApplicationRights()
    {
        
        $allRights = parent::getAllApplicationRights();
        
        $addRights = array (
            Tinebase_Acl_Rights::USE_PERSONAL_TAGS,
            self::MANAGE_PRODUCTS,
            self::MANAGE_CONTRACTS,
            self::MANAGE_CUSTOMERS,
            self::MANAGE_DIVISIONS,
        );
        
        // add rights dependent on feature switches: the right of a module (document or legacy module)
        $config = Sales_Config::getInstance();
        $enabled = fn(string ...$features) => (bool) array_filter($features, fn($f) => $config->featureEnabled($f));
        if ($enabled(Sales_Config::FEATURE_DOCUMENT_INVOICES_MODULE, Sales_Config::FEATURE_LEGACY_INVOICES_MODULE)) {
            $addRights[] = self::MANAGE_INVOICES;
        }
        if ($enabled(Sales_Config::FEATURE_LEGACY_INVOICES_MODULE)) {
            $addRights[] = self::SET_INVOICE_NUMBER;
        }
        if ($enabled(Sales_Config::FEATURE_SUPPLIERS_MODULE)) {
            $addRights[] = self::MANAGE_SUPPLIERS;
        }
        if ($enabled(Sales_Config::FEATURE_PURCHASE_INVOICES_MODULE)) {
            $addRights[] = self::MANAGE_PURCHASE_INVOICES;
        }
        if ($enabled(Sales_Config::FEATURE_DOCUMENT_OFFERS_MODULE, Sales_Config::FEATURE_LEGACY_OFFERS_MODULE)) {
            $addRights[] = self::MANAGE_OFFERS;
        }
        $ordersOrDeliveries = $enabled(
            Sales_Config::FEATURE_DOCUMENT_ORDERS_MODULE,
            Sales_Config::FEATURE_DOCUMENT_DELIVERIES_MODULE,
            Sales_Config::FEATURE_LEGACY_ORDERCONFIRMATIONS_MODULE
        );
        if ($ordersOrDeliveries) {
            $addRights[] = self::MANAGE_ORDERCONFIRMATIONS;
        }
        // the numbers of the legacy order confirmations and offers
        $legacyNumbers = $enabled(
            Sales_Config::FEATURE_LEGACY_ORDERCONFIRMATIONS_MODULE,
            Sales_Config::FEATURE_LEGACY_OFFERS_MODULE
        );
        if ($legacyNumbers) {
            $addRights[] = self::CHANGE_OC_NUMBER;
        }
        if ($enabled(Sales_Config::FEATURE_DOCUMENT_CREDITS_MODULE)) {
            $addRights[] = self::MANAGE_CREDITS;
        }

        $allRights = array_merge($allRights, $addRights);
        
        return $allRights;
    }

    /**
     * get translated right descriptions
     * 
     * @return  array with translated descriptions for this applications rights
     */
    public static function getTranslatedRightDescriptions()
    {
        $translate = Tinebase_Translation::getTranslation('Sales');
        
        // NOTE: products, customers and suppliers can be seen by all users with access to Sales - the rights guard
        //       create / update / delete. The rights of the documents and contracts only show the modules - access is
        //       defined by the grants of the divisions / contract folders.
        $rightDescriptions = array(
            self::MANAGE_PRODUCTS => array(
                'text'          => $translate->_('Create, edit and delete products'),
                'description'   => $translate->_('All users with access to Sales can see the products. This right additionally allows to create, edit and delete them.'),
            ),
            self::MANAGE_CUSTOMERS => array(
                'text'          => $translate->_('Create, edit and delete customers'),
                'description'   => $translate->_('All users with access to Sales can see the customers. This right additionally allows to create, edit and delete them and shows the modules customers and debitors. Access to the debitors is defined by the grants of the divisions.'),
            ),
            self::MANAGE_SUPPLIERS => array(
                'text'          => $translate->_('Create, edit and delete suppliers'),
                'description'   => $translate->_('All users with access to Sales can see the suppliers. This right additionally allows to create, edit and delete them and shows the module suppliers.'),
            ),
            self::MANAGE_CONTRACTS => array(
                'text'          => $translate->_('Show module contracts'),
                'description'   => $translate->_('Shows the module contracts. Who can see and edit contracts is defined by the grants of the contract folders.'),
            ),
            self::MANAGE_OFFERS => array(
                'text'          => $translate->_('Show module offers'),
                'description'   => $translate->_('Shows the module offers. Who can see and edit offers is defined by the grants of the divisions.'),
            ),
            self::MANAGE_ORDERCONFIRMATIONS => array(
                'text'          => $translate->_('Show modules orders and deliveries'),
                'description'   => $translate->_('Shows the modules orders and deliveries. Who can see and edit orders and deliveries is defined by the grants of the divisions.'),
            ),
            self::MANAGE_INVOICES => array(
                'text'          => $translate->_('Show module invoices'),
                'description'   => $translate->_('Shows the module invoices. Who can see and edit invoices is defined by the grants of the divisions.'),
            ),
            self::MANAGE_CREDITS => array(
                'text'          => $translate->_('Show module credits'),
                'description'   => $translate->_('Shows the module credits. Who can see and edit credits is defined by the grants of the divisions.'),
            ),
            self::MANAGE_PURCHASE_INVOICES => array(
                'text'          => $translate->_('Show module purchase invoices'),
                'description'   => $translate->_('Shows the module purchase invoices. Who can see, edit and approve purchase invoices is defined by the grants of the divisions.'),
            ),
            self::MANAGE_DIVISIONS => array(
                'text'          => $translate->_('Create divisions'),
                'description'   => $translate->_('All users can see the divisions. Editing and deleting a division needs its admin grant.'),
            ),
            self::CHANGE_OC_NUMBER => array(
                'text'          => $translate->_('Change number of legacy offers and order confirmations'),
                'description'   => $translate->_('Allows to change the number of an offer or order confirmation of the legacy modules. No effect on the new documents.'),
            ),
            self::SET_INVOICE_NUMBER => array(
                'text'          => $translate->_('Set number of legacy invoices'),
                'description'   => $translate->_('Allows to set the number of an invoice of the legacy invoice module. No effect on the new documents.'),
            ),
        );
        
        $rightDescriptions = array_merge($rightDescriptions, parent::getTranslatedRightDescriptions());
        return $rightDescriptions;
    }
}
