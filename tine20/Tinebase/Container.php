<?php
/**
 * Tine 2.0
 * 
 * @package     Tinebase
 * @subpackage  Container
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 * 
 * @todo        refactor that: remove code duplication, remove Zend_Db_Table_Abstract usage, use standard record controller/backend functions
 *              -> make use of Tinebase_Backend_Sql_Grants
 * @todo        move (or replace from) functions to backend
 * @todo        switch containers to hash ids
 */

/**
 * this class handles access rights(grants) to containers
 * 
 * any record in Tine 2.0 is tied to a container. the rights of an account on a record gets 
 * calculated by the grants given to this account on the container holding the record (if you know what i mean ;-))
 * 
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Container extends Tinebase_Backend_Sql_Abstract implements Tinebase_Controller_SearchInterface, Tinebase_Container_Interface
{
    use Tinebase_Controller_Record_ModlogTrait;

    /**
     * Table name without prefix
     *
     * @var string
     */
    protected $_tableName = 'container';
    
    /**
     * Model name
     *
     * @var string
     */
    protected $_modelName = 'Tinebase_Model_Container';
    
    /**
     * if modlog is active, we add 'is_deleted = 0' to select object in _getSelect()
     *
     * @var boolean
     */
    protected $_modlogActive = TRUE;
    
    /**
     * the table object for the container_acl table
     *
     * @var Zend_Db_Table_Abstract
     */
    protected $_containerAclTable;
    
    /**
     * container content history backend
     * 
     * @var Tinebase_Backend_Sql
     */
    protected $_contentBackend = NULL;
    
    /**
     * don't clone. Use the singleton.
     *
     */
    private function __clone() {}
    
    /**
     * holds the instance of the singleton
     *
     * @var Tinebase_Container
     */
    private static $_instance = NULL;
    
    /**
     * default column(s) for count
     *
     * @var string
     */
    protected $_defaultCountCol = 'id';

    /**
     * whether or not to execute _addSearchAclFilter
     *
     * @var bool
     */
    protected $_doSearchAclFilter = true;

    /**
     * cache timeout for ACL related cache entries (in seconds)
     * 
     * @see 0007266: make groups / group memberships cache cleaning more efficient
     * @var integer
     */
    public const ACL_CACHE_TIMEOUT = 30;
    
    /**
     * the singleton pattern
     *
     * @return Tinebase_Container
     */
    public static function getInstance() 
    {
        if (self::$_instance === NULL) {
            self::$_instance = new Tinebase_Container();
        }
        
        return self::$_instance;
    }

    public static function destroyInstance()
    {
        self::$_instance = null;
    }

    /**
     * get content backend
     * 
     * @return Tinebase_Backend_Sql
     * 
     * @todo move this to constructor when this no longer extends Tinebase_Backend_Sql_Abstract
     */
    public function getContentBackend()
    {
        if ($this->_contentBackend === NULL) {
            $this->_contentBackend  = new Tinebase_Backend_Sql(array(
                'modelName' => 'Tinebase_Model_ContainerContent', 
                'tableName' => 'container_content',
            ));
        }
        
        return $this->_contentBackend;
    }

    /**
     * get list of records
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param Tinebase_Model_Pagination $_pagination
     * @param bool $_getRelations
     * @param bool $_onlyIds
     * @param string $_action
     * @return Tinebase_Record_RecordSet<Tinebase_Model_Container>
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function search(?\Tinebase_Model_Filter_FilterGroup $_filter = NULL, ?\Tinebase_Model_Pagination $_pagination = NULL, $_getRelations = FALSE, $_onlyIds = FALSE, $_action = 'get')
    {
        $this->_addSearchAclFilter($_filter);

        return parent::search($_filter, $_pagination, $_onlyIds);
    }

    /**
     * Gets total count of search with $_filter
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action
     * @return int
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function searchCount(Tinebase_Model_Filter_FilterGroup $_filter, $_action = 'get'): int
    {
        $this->_addSearchAclFilter($_filter);
        return parent::searchCount($_filter);
    }

    /**
     * Return array with total count of search with $_filter and additional sum / search count columns
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action for right/acl check
     * @return array
     */
    public function searchCountSum(Tinebase_Model_Filter_FilterGroup $_filter,
                                   string $_action = Tinebase_Controller_Record_Abstract::ACTION_GET): array
    {
        $this->_addSearchAclFilter($_filter);
        return parent::searchCountSum($_filter);
    }

    /**
     * sets _doSearchAclFilter, returns old value. Pass null to not set, just get
     *
     * @param bool $bool
     * @return bool
     */
    public function doSearchAclFilter($bool = true)
    {
        $oldValue = $this->_doSearchAclFilter;
        if (null !== $bool) {
            $this->_doSearchAclFilter = (bool)$bool;
        }
        return $oldValue;
    }

    /**
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @throws Tinebase_Exception_InvalidArgument
     */
    protected function _addSearchAclFilter(Tinebase_Model_Filter_FilterGroup $_filter)
    {
        if (true !== $this->_doSearchAclFilter) {
            return;
        }

        if (! $_filter instanceof Tinebase_Model_ContainerFilter) {
            throw new Tinebase_Exception_InvalidArgument('filter is expected to be instanceof Tinebase_Model_ContainerFilter');
        }
        if (count($_filter->getFilter('application_id', true)) !== 1 ||
            null === ($applicationFilter = $_filter->getFilter('application_id')) ||
            $applicationFilter->getOperator() !== 'equals') {
            throw new Tinebase_Exception_InvalidArgument('filter needs to contain exactly 1 application_id equals filter');
        }
        if ($_filter->getCondition() !== Tinebase_Model_Filter_FilterGroup::CONDITION_AND) {
            throw new Tinebase_Exception_InvalidArgument('outermost filter needs to be of condition AND');
        }
        $_filter->addFilter(new Tinebase_Model_Filter_Id('id', 'in', $this->getContainersByApplicationId(
            $applicationFilter->getValue(), Tinebase_Core::getUser()->getId(), Tinebase_Model_Grants::GRANT_READ)
            ->getArrayOfIds()));
    }

    /**
     * creates a new container
     *
     * @param   Tinebase_Model_Container $_container the new container
     * @param   Tinebase_Record_RecordSet $_grants the grants for the new folder
     * @param   bool  $_ignoreAcl
     * @param   bool  $_ignoreDuplicate
     * @return  Tinebase_Model_Container the newly created container
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_Backend
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_NotAllowed
     * @throws Tinebase_Exception_Record_Validation
     * @throws Tinebase_Exception_SystemGeneric
     */
    public function addContainer(Tinebase_Model_Container $_container, $_grants = null, $_ignoreAcl = false, $_ignoreDuplicate = false)
    {
        $_container->isValid(TRUE);

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::'
            . __LINE__ . ' Add new container: ' . print_r($_container->toArray(), true) . ' with the following grants: '
            . print_r($_grants instanceof Tinebase_Record_RecordSet ? $_grants->toArray() : $_grants, true));
        
        if ($_ignoreAcl !== true) {
            $this->_checkAddAcl($_container);
        }
        
        if (! empty($_container->owner_id)) {
            $accountId = $_container->owner_id instanceof Tinebase_Model_User ? $_container->owner_id->getId() : $_container->owner_id;
        } else {
            $accountId = (is_object(Tinebase_Core::getUser())) ? Tinebase_Core::getUser()->getId() : NULL;
            if ($_container->type === Tinebase_Model_Container::TYPE_PERSONAL) {
                $_container->owner_id = $accountId;
            }
        }

        $this->_handleDuplicate($_container, $_ignoreDuplicate);

        if ($_grants === NULL || count($_grants) == 0) {
            // TODO fetch personal grants depending on grants/record model
            $grants = Tinebase_Model_Grants::getPersonalGrants($accountId);
            if (    $_container->type === Tinebase_Model_Container::TYPE_SHARED
                 && ! Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED)) {
    
                // add all grants to creator and
                // add read grants to any other user
                $grants->addRecord(new Tinebase_Model_Grants(array(
                    'account_id'      => '0',
                    'account_type'    => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                    Tinebase_Model_Grants::GRANT_READ    => true,
                    // TODO allow to configure export/sync for anyone on shared containers
//                    Tinebase_Model_Grants::GRANT_EXPORT  => true,
//                    Tinebase_Model_Grants::GRANT_SYNC    => true,
                ), TRUE));
            }
        } else {
            $grants = $_grants;
        }
        
        $event = new Tinebase_Event_Container_BeforeCreate();
        $event->accountId = $accountId;
        $event->container = $_container;
        $event->grants = $grants;
        Tinebase_Event::fireEvent($event);
        
        Tinebase_Timemachine_ModificationLog::setRecordMetaData($_container, 'create');
        /** @var Tinebase_Model_Container $container */
        $container = $this->create($_container);
        Tinebase_Notes::getInstance()->addSystemNote($container, Tinebase_Core::getUser());
        $this->setGrants($container->getId(), $event->grants, TRUE, FALSE);

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::'
            . __LINE__ . ' Created new ' . $_container->type . ' container for account id ' . $accountId
            . ' with container_id ' . $container->getId());

        $event = new Tinebase_Event_Container_AfterCreate();
        $event->container = $container;
        Tinebase_Event::fireEvent($event);

        return $container;
    }

    /**
     * @param Tinebase_Model_Container $_container
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     */
    protected function _checkAddAcl(Tinebase_Model_Container $_container)
    {
        switch ($_container->type) {
            case Tinebase_Model_Container::TYPE_PERSONAL:
                // is the user allowed to create personal container?
                break;

            case Tinebase_Model_Container::TYPE_SHARED:
                $application = Tinebase_Application::getInstance()->getApplicationById($_container->application_id);
                $appName = (string) $application;
                $manageRight = false;

                // check for MANAGE_SHARED_FOLDERS right
                $appAclClassName = $appName . '_Acl_Rights';
                if (@class_exists($appAclClassName)) {
                    $appAclObj = call_user_func(array($appAclClassName, 'getInstance'));
                    $allRights = $appAclObj->getAllApplicationRights();
                    if (in_array(Tinebase_Acl_Rights::MANAGE_SHARED_FOLDERS, $allRights)) {
                        $manageRight = Tinebase_Core::getUser()->hasRight($appName, Tinebase_Acl_Rights::MANAGE_SHARED_FOLDERS);
                    }
                }


                if (!$manageRight && !Tinebase_Core::getUser()->hasRight($appName, Tinebase_Acl_Rights::ADMIN)) {
                    throw new Tinebase_Exception_AccessDenied('Permission to add shared container denied.');
                }
                break;

            default:
                throw new Tinebase_Exception_InvalidArgument('Can add personal or shared folders only when ignoring ACL.');
        }
    }

    /**
     * @param Tinebase_Model_Container $container
     * @param bool $ignoreDuplicate
     * @return void
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _handleDuplicate(Tinebase_Model_Container $container, bool $ignoreDuplicate)
    {
        try {
            $this->_checkExistence($container);
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            if ($ignoreDuplicate) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Found existing container - adding UID to name ...');
                $container->name = $container->name . ' ' . Tinebase_Record_Abstract::generateUID(6);
            } else {
                throw $tesg;
            }
        }
    }

    /**
     * @param Tinebase_Model_Container $container
     * @return void
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _checkExistence(Tinebase_Model_Container $container)
    {
        if ($this->_getDuplicate($container)) {
            throw new Tinebase_Exception_SystemGeneric('The container already exists');
        }
    }

    /**
     * @param Tinebase_Model_Container $container
     * @return Tinebase_Model_Container|null existing container with the same application, model and name (and owner)
     */
    protected function _getDuplicate(Tinebase_Model_Container $container): ?Tinebase_Model_Container
    {
        $filter = [
            'application_id' => $container->application_id,
            'model' => $container->model,
            'name' => $container->name,
        ];
        if (! empty($container->owner)) {
            $filter['owner'] = $container->owner;
        }
        return $this->_getExistingContainer($filter);
    }

    /**
     * do something after creation of record
     *
     * @param Tinebase_Record_Interface $_newRecord
     * @param Tinebase_Record_Interface $_recordToCreate
     * @return void
     */
    protected function _inspectAfterCreate(Tinebase_Record_Interface $_newRecord, Tinebase_Record_Interface $_recordToCreate)
    {
        $this->_writeModLog($_newRecord, null);
    }

    /**
     * add grants to container
     *
     * @param   int|Tinebase_Model_Container $_containerId
     * @param $_accountType
     * @param   int $_accountId
     * @param   array $_grants list of grants to add
     * @param bool $_ignoreAcl
     * @return  boolean
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     */
    public function addGrants($_containerId, $_accountType, $_accountId, array $_grants, $_ignoreAcl = FALSE)
    {
        $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        
        if($_ignoreAcl !== TRUE and !$this->hasGrant(Tinebase_Core::getUser(), $_containerId, Tinebase_Model_Grants::GRANT_ADMIN)) {
            throw new Tinebase_Exception_AccessDenied('Permission to manage grants on container denied.');
        }
        
        $accountId = match ($_accountType) {
            Tinebase_Acl_Rights::ACCOUNT_TYPE_USER => Tinebase_Model_User::convertUserIdToInt($_accountId),
            Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP => Tinebase_Model_Group::convertGroupIdToInt($_accountId),
            Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE => '0',
            Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE => Tinebase_Model_Role::convertRoleIdToInt($_accountId),
            default => throw new Tinebase_Exception_InvalidArgument('invalid $_accountType'),
        };
        
        $containerGrants = $this->getGrantsOfContainer($containerId, TRUE);
        $containerGrants->addIndices(array('account_type', 'account_id'));
        $existingGrants = $containerGrants->filter('account_type', $_accountType)->filter('account_id', $accountId)
            ->getFirstRecord();
        
        foreach($_grants as $grant) {
            if ($existingGrants === NULL || ! $existingGrants->{$grant}) {
                $data = array(
                    'id'            => Tinebase_Record_Abstract::generateUID(),
                    'container_id'  => $containerId,
                    'account_type'  => $_accountType,
                    'account_id'    => $accountId,
                    'account_grant' => $grant
                );
                $this->_getContainerAclTable()->insert($data);
            }
        }

        $container = $this->get($containerId);
        $newGrants = $this->getGrantsOfContainer($containerId, true);
        $this->_writeModLog(
            new Tinebase_Model_Container(array('id' => $containerId, 'account_grants' => $newGrants, 'seq' => $container->seq + 1), true),
            new Tinebase_Model_Container(array('id' => $containerId, 'seq' => $container->seq), true)
        );

        $this->updateMultiple([$container->getId()], ['seq' => $container->seq + 1]);

        $this->_clearCache($containerId);
        
        return true;
    }
    
    /**
     * resolves the $_recordClass argument for legacy handling: $_recordClass was before $_application
     * in getDefaultContainer and getPersonalContainer
     * @param string|Tinebase_Record_Interface $_recordClass
     * @throws Tinebase_Exception_InvalidArgument
     * @return array
     */
    protected function _resolveRecordClassArgument($_recordClass)
    {
        $ret = array();
        if(is_string($_recordClass)) {
            $split = explode('_', $_recordClass);
            switch (count($split)) {
                case 1:
                    // only app name given - check if it has a default model
                    $defaultModel = Tinebase_Core::getApplicationInstance('Calendar')->getDefaultModel();
                    if ($defaultModel) {
                        $ret['appName'] = $split[0];
                        $ret['recordClass'] = $defaultModel;
                    } else {
                        throw new Tinebase_Exception_InvalidArgument(
                            'Using application name is deprecated and no default model found. Use the classname of the model itself.');
                    }
                case 3:
                case 4:
                    $ret['appName'] = $split[0];
                    $ret['recordClass'] = $_recordClass;
                    break;
                default: throw new Tinebase_Exception_InvalidArgument('Invalid value as recordClass given: ' . print_r($_recordClass, 1));
            }
        } elseif (in_array('Tinebase_Record_Interface', class_implements($_recordClass))) {
            $ret['appName'] = $_recordClass->getApplication();
            $ret['recordClass'] = $_recordClass::class;
        } else {
            throw new Tinebase_Exception_InvalidArgument('Invalid value as recordClass given: ' . print_r($_recordClass, 1));
        }
        
        return $ret;
    }

    /**
     * return all container, which the user has the requested right for
     *
     * used to get a list of all containers accesssible by the current user
     * 
     * @param   string|Tinebase_Model_User          $accountId
     * @param   string                              $recordClass
     * @param   array|string                        $grant
     * @param   bool                                $onlyIds return only ids
     * @param   bool                                $ignoreACL
     * @return  Tinebase_Record_RecordSet<Tinebase_Model_Container>|array
     * @throws  Tinebase_Exception_NotFound
     */
    public function getContainerByACL($accountId, $recordClass, $grant, $onlyIds = FALSE, $ignoreACL = FALSE)
    {
        // legacy handling
        $meta = $this->_resolveRecordClassArgument($recordClass);
        $recordClass = $meta['recordClass'];

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . ' app: ' . $meta['appName'] . ' / account: ' . $accountId . ' / grant:' . implode('/', (array)$grant));
        
        $accountId     = Tinebase_Model_User::convertUserIdToInt($accountId);
        $applicationId = Tinebase_Application::getInstance()->getApplicationByName($meta['appName'])->getId();
        $grant         = $ignoreACL ? '*' : $grant;
        
        // always bring values in the same order for $classCacheId
        $sortedGrant = $grant;
        if (is_array($sortedGrant)) {
            sort($sortedGrant);
        }
        
        $classCacheId = $accountId . $applicationId . implode('', (array)$sortedGrant) . (int)$onlyIds . (int)$ignoreACL;
        
        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }
        
        $select = $this->_getSelect($onlyIds ? 'id' : '*')
            ->distinct()
            ->joinLeft(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'), 
                /* on     */ "{$this->_db->quoteIdentifier('container_acl.container_id')} = {$this->_db->quoteIdentifier('container.id')}",
                /* select */ array()
            )
            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $applicationId);

        static::addGrantsSql($select, $accountId, $grant);
        
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        
        if ($onlyIds) {
            $result = $stmt->fetchAll(Zend_Db::FETCH_COLUMN);
        } else {
            $result = new Tinebase_Record_RecordSet('Tinebase_Model_Container', $stmt->fetchAll(Zend_Db::FETCH_ASSOC), true);
        }
        
        // any account should have at least one personal folder
        // @todo add test for empty case
        if (empty($result)) {
            /** @var Tinebase_Record_Interface $recordClass */
            if (!($mc = $recordClass::getConfiguration()) || $mc->hasPersonalContainer) {
                $personalContainer = $this->getDefaultContainer($recordClass, $accountId);
            } else {
                $personalContainer = null;
            }
            if ($personalContainer instanceof Tinebase_Model_Container) {
                $result = ($onlyIds) ? 
                    array($personalContainer->getId()) : 
                    new Tinebase_Record_RecordSet('Tinebase_Model_Container', array($personalContainer), TRUE);
            }
        }
        
        $this->saveInClassCache(__FUNCTION__, $classCacheId, $result);
        
        return $result;
    }
    
    /**
     * return a container by containerId
     * - cache the results because this function is called very often
     *
     * @todo what about grant checking here???
     * 
     * @param   string|Tinebase_Model_Container $_containerId the id of the container
     * @param   bool                         $_getDeleted get deleted records
     * @return  Tinebase_Model_Container
     */
    public function getContainerById($_containerId, $_getDeleted = FALSE)
    {
        $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        
        $cacheId = $containerId . 'd' . (int)$_getDeleted;
        
        try {
            $container = $this->loadFromClassCache(__FUNCTION__, $cacheId,
                Tinebase_Cache_PerRequest::VISIBILITY_SHARED);
            if ($container instanceof Tinebase_Model_Container) {
                return $container;
            }
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        /** @var Tinebase_Model_Container $result */
        $result = $this->get((string)$containerId, $_getDeleted);
        
        $this->saveInClassCache(__FUNCTION__, $cacheId, $result, Tinebase_Cache_PerRequest::VISIBILITY_SHARED);

        return $result;
    }
    
    /**
     * return a container identified by path
     *
     * @param   string  $_path        the path to the container
     * @param   bool    $_getDeleted  get deleted records
     * @return  Tinebase_Model_Container
     * @throws  Tinebase_Exception_NotFound
     */
    public function getByPath($_path, $_getDeleted = FALSE)
    {
        if (($containerId = Tinebase_Model_Container::pathIsContainer($_path) === false)) {
            throw new Tinebase_Exception_UnexpectedValue ("Invalid path $_path supplied.");
        }
    
        return $this->getContainerById($containerId, $_getDeleted);
    }
    
    /**
     * return a container by container name
     *
     * @param   string                             $recordClass
     * @param   int|Tinebase_Model_Container       $containerName
     * @param   string                             $type
     * @param   string                             $ownerId
     * @return  Tinebase_Model_Container
     * @throws  Tinebase_Exception_NotFound
     * @throws  Tinebase_Exception_UnexpectedValue
     *
     * TODO needs fixing, you dont get container by application name, maybe by models (yet maybe we want to have
     * TODO containers containing multiple models at some point? ... needs a proper uniqueness here!)
     */
    public function getContainerByName($recordClass, $containerName, $type, $ownerId = NULL)
    {
        // legacy handling
        $meta = $this->_resolveRecordClassArgument($recordClass);

        if (! in_array($type, array(Tinebase_Model_Container::TYPE_PERSONAL, Tinebase_Model_Container::TYPE_SHARED))) {
            throw new Tinebase_Exception_UnexpectedValue ("Invalid type $type supplied.");
        }
        
        if ($type == Tinebase_Model_Container::TYPE_PERSONAL && empty($ownerId)) {
            throw new Tinebase_Exception_UnexpectedValue ('$ownerId can not be empty for personal folders');
        }
        
        $ownerId = $ownerId instanceof Tinebase_Model_User ? $ownerId->getId() : $ownerId;
        
        $applicationId = Tinebase_Application::getInstance()->getApplicationByName($meta['appName'])->getId();

        $select = $this->_getSelect()
            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $applicationId)
            ->where("{$this->_db->quoteIdentifier('container.name')} = ?", $containerName)
            ->where("{$this->_db->quoteIdentifier('container.type')} = ?", $type)
            ->where("{$this->_db->quoteIdentifier('container.is_deleted')} = ?", 0, Zend_Db::INT_TYPE);

        if ($type == Tinebase_Model_Container::TYPE_PERSONAL) {
            $select->where("{$this->_db->quoteIdentifier('owner_id')} = ?", $ownerId);
        }
        
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        $containersData = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);
        
        if (count($containersData) == 0) {
            throw new Tinebase_Exception_NotFound("Container $containerName not found.");
        }
        if (count($containersData) > 1) {
            throw new Tinebase_Exception_Duplicate("Container $containerName name duplicate.");
        }

        return new Tinebase_Model_Container($containersData[0]);
    }
    
    /**
     * returns the personal container of a given account accessible by a another given account
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   string|Tinebase_Record_Interface    $_recordClass
     * @param   int|Tinebase_Model_User             $_owner
     * @param   array|string                        $_grant
     * @param   bool                                $_ignoreACL
     * @return  Tinebase_Record_RecordSet<Tinebase_Model_Container>
     * @throws  Tinebase_Exception_NotFound
     */
    public function getPersonalContainer($_accountId, $_recordClass, $_owner, $_grant = Tinebase_Model_Grants::GRANT_READ, $_ignoreACL = false)
    {
        $meta = $this->_resolveRecordClassArgument($_recordClass);
        
        $accountId   = Tinebase_Model_User::convertUserIdToInt($_accountId);
        $ownerId     = Tinebase_Model_User::convertUserIdToInt($_owner);
        $grant       = $_ignoreACL ? '*' : $_grant;
        $application = Tinebase_Application::getInstance()->getApplicationByName($meta['appName']);

        $classCacheId = $accountId .
                        $application->getId() .
                        ($meta['recordClass'] ?: null) .
                        $ownerId .
                        implode('', (array)$grant) .
                        (int)$_ignoreACL;

        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        $select = $this->_db->select()
            ->distinct() // TODO needed?
            ->from(array('container' => SQL_TABLE_PREFIX . 'container'))
            ->join(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'),
                /* on     */ "{$this->_db->quoteIdentifier('container.id')} = {$this->_db->quoteIdentifier('container_acl.container_id')}",
                /* select */ array()
            )

            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $application->getId())
            ->where("{$this->_db->quoteIdentifier('container.type')} = ?", Tinebase_Model_Container::TYPE_PERSONAL)
            ->where("{$this->_db->quoteIdentifier('container.is_deleted')} = ?", 0, Zend_Db::INT_TYPE)
            ->where("{$this->_db->quoteIdentifier('container.owner_id')} = ?", $ownerId)

            ->order('container.creation_time');

        static::addGrantsSql($select, $accountId, $grant);
        
        if ($meta['recordClass']) {
            // TODO needs fixing, you dont get container by application name, maybe by models (yet maybe we want to have
            //      containers containing multiple models at some point? ... needs a proper uniqueness here!)
            // TODO we also might fix (or remove) createPersonalFolder for Addressbook + Calendar as they always create Contact/Event containers
            if (in_array($meta['recordClass'], ['Addressbook_Model_List', 'Calendar_Model_Poll'])) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' FIXME: Lists+Contacts and Events+Polls share the containers! Implement multi-model containers');
            } else {
                $select->where("{$this->_db->quoteIdentifier('container.model')} = ?", $meta['recordClass']);
            }
        }
        
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        $containersData = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);

        // if no containers where found, maybe something went wrong when creating the initial folder
        // let's check if the controller of the application has a function to create the needed folders
        if (empty($containersData) && $accountId === $ownerId) {
            $application = Tinebase_Core::getApplicationInstance($meta['appName'], '', true);

            if ($application instanceof Tinebase_Application_Container_Interface && method_exists($application, 'createPersonalFolder')) {
                return $application->createPersonalFolder($accountId);
            } else if ($meta['recordClass']) {
                try {
                    $containersData = [$this->createDefaultContainer($meta['recordClass'], $meta['appName'], $accountId)];
                } catch (Zend_Db_Statement_Exception $zdse) {
                    if (Tinebase_Exception::isDbDuplicate($zdse)) {
                        Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $zdse->getMessage());
                        // try again with different name
                        $translation = Tinebase_Translation::getTranslation();
                        $containerName = $translation->_("Personal container");
                        $containersData = [$this->createDefaultContainer(
                            $meta['recordClass'], $meta['appName'], $accountId, $containerName)];
                    } else {
                        throw $zdse;
                    }
                }
            }
        }

        $containers = new Tinebase_Record_RecordSet('Tinebase_Model_Container', $containersData, TRUE);

        $this->saveInClassCache(__FUNCTION__, $classCacheId, $containers);

        return $containers;
    }

    /**
     * create default container for a user
     *
     * @param string $recordClass
     * @param string $applicationName
     * @param Tinebase_Model_User|string $account
     * @param string $containerName
     * @return Tinebase_Model_Container
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     */
    public function createDefaultContainer($recordClass, $applicationName, $account, $containerName = null)
    {
        if (! $account instanceof Tinebase_Model_User) {
            $account = Tinebase_User::getInstance()->getUserByPropertyFromSqlBackend('accountId', $account);
        }

        if (! $containerName) {
            $containerName = $this->_getDefaultContainerName($recordClass, $applicationName, $account);
        }

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
            . ' Creating new default container ' . $containerName . ' for '
            . $account->accountFullName . ' for model ' . $recordClass);

        return $this->addContainer(new Tinebase_Model_Container(array(
            'name' => $containerName,
            'type' => Tinebase_Model_Container::TYPE_PERSONAL,
            'owner_id' => $account->getId(),
            'backend' => 'Sql',
            'model' => $recordClass,
            'color' => '#' . Tinebase_Record_Abstract::generateUID(6),
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName($applicationName)->getId()
        )), null, false, true);
    }

    /**
     * name of a new personal container: with the container name of the model (e.g. "Project list"), so the
     * containers of the apps can be told apart; the generic name for models without one
     *
     * @param string $recordClass
     * @param string $applicationName
     * @param Tinebase_Model_User $account
     * @return string
     */
    protected function _getDefaultContainerName($recordClass, $applicationName, $account): string
    {
        $tinebaseTranslation = Tinebase_Translation::getTranslation('Tinebase');

        $modelConfig = is_string($recordClass) && class_exists($recordClass)
            && is_callable([$recordClass, 'getConfiguration'])
            ? $recordClass::getConfiguration()
            : null;
        $modelContainerName = $modelConfig ? $modelConfig->containerName : null;

        if (! $modelContainerName) {
            return sprintf($tinebaseTranslation->_("%s's personal container"), $account->accountFullName);
        }

        $appTranslation = Tinebase_Translation::getTranslation($applicationName);
        $translatedContainerName = $modelConfig->containersName
            ? $appTranslation->plural($modelContainerName, $modelConfig->containersName, 1)
            : $appTranslation->_($modelContainerName);

        // NOTE: German needs the gender of the container name for "personal" - the translation may leave it out
        return sprintf(
            $tinebaseTranslation->_('%1$s\'s personal %2$s'),
            $account->accountFullName,
            $translatedContainerName
        );
    }

    /**
     * appends container_acl sql 
     * 
     * @param  Zend_Db_Select    $_select
     * @param  String            $_accountId
     * @param  Array|String      $_grant
     * @param  String            $_aclTableName (deprecated)
     * @param  bool              $_andGrants
     * @return void
     */
    public static function addGrantsSql($_select, $_accountId, $_grant, $_aclTableName = 'container_acl', $_andGrants = FALSE, $joinCallBack = null)
    {
        $accountId = $_accountId instanceof Tinebase_Record_Interface
            ? $_accountId->getId()
            : $_accountId;
        
        $db = $_select->getAdapter();
        
        $grants = is_array($_grant) ? $_grant : array($_grant);

        $groupMemberships   = Tinebase_Group::getInstance()->getGroupMemberships($accountId);
        $roleMemberships    = Tinebase_Acl_Roles::getInstance()->getRoleMemberships($accountId);
        // enforce string for pgsql
        array_walk($roleMemberships, function(&$item) {$item = (string)$item;});

        // the grants of anyone don't apply to the anonymous user (Tinebase_User::isAnonymousUser()) - except the ones of
        // custom field configs: the system custom fields are part of the models (e.g. the addresses of the contact and
        // its model config hook), the anonymous user needs them like any other user. The data of the records stays
        // protected by the grants of their containers.
        $anyoneApplies = !Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED)
            && ('customfield_acl' === $_aclTableName || !Tinebase_User::isAnonymousUser($accountId));

        $accountSelectFunc = function($quotedActId, $quotedActType) use($_select, $db, $accountId, $groupMemberships, $roleMemberships, $anyoneApplies) {
            $accountSelect = new Tinebase_Backend_Sql_Filter_GroupSelect($_select);
            $accountSelect
                ->orWhere("{$quotedActId} = ? AND {$quotedActType} = " . $db->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_USER), $accountId)
                ->orWhere("{$quotedActId} IN (?) AND {$quotedActType} = " . $db->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP), empty($groupMemberships) ? ' ' : $groupMemberships)
                ->orWhere("{$quotedActId} IN (?) AND {$quotedActType} = " . $db->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE), empty($roleMemberships) ? ' ' : $roleMemberships);

            if ($anyoneApplies) {
                $accountSelect->orWhere("{$quotedActType} = ?", Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE);
            }
            $accountSelect->appendWhere(Zend_Db_Select::SQL_AND);
        };
        
        $accountSelectFunc($db->quoteIdentifier("{$_aclTableName}.account_id"), $db->quoteIdentifier("{$_aclTableName}.account_type"));
        
        // we only need to filter, if the filter does not contain %
        if (!in_array('*', $grants)) {
            // @todo fetch wildcard from specific db adapter
            $grants = str_replace('*', '%', $grants);
        
            $quotedGrant   = $db->quoteIdentifier($_aclTableName . '.account_grant');

            if (null === $joinCallBack) {
                $joinCallBack = static::addGrantsSqlCallback(...);
            }
            $iteration = 0;
            // does the admin grant satisfy the requested grants (Tinebase_Model_Grants::isImpliedByAdmin() of each
            // grant)? Evaluated like the sql below: "&" binds stronger than "|", "(" and ")" group. Per bracket level:
            // [one of its "|" terms is satisfied, value of its current "&" chain (null: no term yet)]
            $adminLevels = [[false, null]];
            $addToAdminLevel = static function (bool $and, bool $satisfied) use (&$adminLevels): void {
                [$any, $chain] = array_pop($adminLevels);
                $adminLevels[] = null === $chain ? [$any, $satisfied]
                    : ($and ? [$any, $chain && $satisfied] : [$any || $chain, $satisfied]);
            };
            $grantsSelect = new Tinebase_Backend_Sql_Filter_GroupSelect($_select);
            $grantsSelect->openBracket();
            foreach ($grants as $grant) {
                if ($grant[0] === '(') {
                    $grantsSelect->openBracket();
                    $grant = substr((string) $grant, 1);
                    $adminLevels[] = [false, null];
                }
                if ($grant[0] === '&') {
                    ++$iteration;
                    $andGrants = true;
                    $grant = substr((string) $grant, 1);
                } elseif ($grant[0] === '|') {
                    $andGrants = false;
                    $grant = substr((string) $grant, 1);
                } else {
                    $andGrants = $_andGrants;
                }
                if ($grant[strlen((string) $grant) - 1] === ')') {
                    $closeBracket = true;
                    $grant = rtrim((string) $grant, ')');
                } else {
                    $closeBracket = false;
                }
                $addToAdminLevel($andGrants, Tinebase_Model_Grants::isImpliedByAdmin($grant));
                if ($andGrants) {
                    if ($iteration > 0) {
                        $callbackIdentifier = call_user_func($joinCallBack, $_select, $iteration);
                        $grantsSelect->where($db->quoteIdentifier($callbackIdentifier . '.account_grant') . ' LIKE ?', $grant);
                        $accountSelectFunc($db->quoteIdentifier("{$callbackIdentifier}.account_id"), $db->quoteIdentifier("{$callbackIdentifier}.account_type"));
                    } else {
                        $grantsSelect->where($quotedGrant . ' LIKE ?', $grant);
                    }
                    ++$iteration;
                } else {
                    $grantsSelect->orWhere($quotedGrant . ' LIKE ?', $grant);
                }
                if ($closeBracket) {
                    $grantsSelect->closeBracket();
                    // a bracket starts its level (GroupSelect::openBracket() puts no operator before it): its value is
                    // the first term of the level around it
                    [$any, $chain] = array_pop($adminLevels);
                    $addToAdminLevel(false, $any || (bool) $chain);
                }
            }
            $grantsSelect->closeBracket();
            [$any, $chain] = $adminLevels[0];

            // admin grant includes all other grants - except the private grant (e.g. "read & private" needs it, "read |
            // private" doesn't). The acl rows may belong to containers / records of any grants model: the rule of
            // Tinebase_Model_Grants
            if (($any || $chain) && ! in_array(Tinebase_Model_Grants::GRANT_ADMIN, $grants)) {
                $grantsSelect->orWhere($quotedGrant . ' LIKE ?', Tinebase_Model_Grants::GRANT_ADMIN);
            }

            $grantsSelect->appendWhere(Zend_Db_Select::SQL_AND);
        }
    }

    /**
     * gets default container of given user for given app
     *  - did and still does return personal first container by using the application name instead of the recordClass name
     *  - allows now to use different models with default container in one application
     *
     * @param   string|Tinebase_Record_Interface    $recordClass
     * @param   string|Tinebase_Model_User          $accountId use current user if omitted
     * @param   string                              $defaultContainerPreferenceName
     * @return  Tinebase_Model_Container
     * 
     * @todo get default container name from app/translations?
     */
    public function getDefaultContainer($recordClass, $accountId = NULL, $defaultContainerPreferenceName = NULL)
    {
        // legacy handling
        $meta = $this->_resolveRecordClassArgument($recordClass);

        $account = ($accountId !== NULL)
            ? Tinebase_User::getInstance()->getUserByPropertyFromSqlBackend('accountId', $accountId)
            : Tinebase_Core::getUser();

        if ($defaultContainerPreferenceName !== NULL) {
            $defaultContainerId = Tinebase_Core::getPreference($meta['appName'])->getValueForUser($defaultContainerPreferenceName, $account->getId());
            try {
                $result = $this->getContainerById($defaultContainerId);
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Got default container from preferences: ' . $result->name);
                return $result;
            } catch (Tinebase_Exception $te) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' Default container not found (' . $te->getMessage() . ')');
                // default may be gone -> remove default adb pref
                $appPref = Tinebase_Core::getPreference($meta['appName']);
                if ($appPref) {
                    $appPref->deleteUserPref($defaultContainerPreferenceName);
                }
            }
        }

        $result = $this->getPersonalContainer($account, $recordClass, $account, Tinebase_Model_Grants::GRANT_ADD)->getFirstRecord();
        
        if ($result === NULL) {
            $result = $this->createDefaultContainer($recordClass, $meta['appName'], $accountId);
        }
        
        if ($defaultContainerPreferenceName !== NULL) {
            // save as new pref
            Tinebase_Core::getPreference($meta['appName'])->setValue($defaultContainerPreferenceName, $result->getId());
        }

        return $result;
    }
    
    /**
     * returns the shared container for a given application accessible by the current user
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   string|Tinebase_Record_Interface    $recordClass
     * @param   array|string                        $_grant
     * @param   bool                                $_ignoreACL
     * @param   bool                                $_andGrants
     * @param   bool                                $_onlyModel only containers of the model of $recordClass - an
     *                                                  application might have containers of different models (e.g.
     *                                                  HumanResources: divisions and qualification catalogs)
     * @return  Tinebase_Record_RecordSet<Tinebase_Model_Container>
     * @throws  Tinebase_Exception_NotFound
     */
    public function getSharedContainer(
        $_accountId,
        $recordClass,
        $_grant,
        $_ignoreACL = false,
        $_andGrants = false,
        bool $_onlyModel = false
    ) {
        // legacy handling
        $meta = $this->_resolveRecordClassArgument($recordClass);
        $application = Tinebase_Application::getInstance()->getApplicationByName($meta['appName']);
        $accountId   = Tinebase_Model_User::convertUserIdToInt($_accountId);
        $grant       = $_ignoreACL ? '*' : $_grant;
        
        $classCacheId = Tinebase_Helper::convertCacheId(
            $accountId .
            $application->getId() .
            implode('', (array)$grant) .
            (int)$_ignoreACL .
            (int)$_andGrants .
            ($_onlyModel ? $meta['recordClass'] : '')
        );

        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        $select = $this->_getSelect(array(self::ALLCOL, "CONCAT(COALESCE(hierarchy, ''), name) as hierachyName"))
            ->distinct()
            ->joinLeft(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'), 
                /* on     */ "{$this->_db->quoteIdentifier('container_acl.container_id')} = {$this->_db->quoteIdentifier('container.id')}",
                array()
            )
            
            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $application->getId())
            ->where("{$this->_db->quoteIdentifier('container.type')} = ?", Tinebase_Model_Container::TYPE_SHARED);
        // lists + contacts and events + polls share the containers, see getPersonalContainer
        $filterModel = $_onlyModel && $meta['recordClass'] && str_contains($meta['recordClass'], '_Model_') &&
            !in_array($meta['recordClass'], ['Addressbook_Model_List', 'Calendar_Model_Poll']);
        if ($filterModel) {
            $select->where("{$this->_db->quoteIdentifier('container.model')} = ?", $meta['recordClass']);
        }
        
        $select->order(['order', 'hierachyName']);

        static::addGrantsSql($select, $accountId, $grant, 'container_acl', $_andGrants, self::class . '::addGrantsSqlCallback');

        /** @var Tinebase_Model_Grants $grantModel */
        foreach (Tinebase_Application::getInstance()->getAllApplicationGrantModels($application) as $grantModel) {
            $grantModel::addCustomGetSharedContainerSQL($select, $application, $accountId, $grant);
        }

        $data = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select)->fetchAll(Zend_Db::FETCH_ASSOC);
        
        $containers = new Tinebase_Record_RecordSet('Tinebase_Model_Container', $data, TRUE);

        $this->saveInClassCache(__FUNCTION__, $classCacheId, $containers);
        
        Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ 
            . ' Found ' . count($containers) . ' shared container(s) in application ' . $application->name);
        
        return $containers;
    }
    
    /**
     * return users which made personal containers accessible to given account
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   string|Tinebase_Model_Application   $recordClass
     * @param   array|string                        $_grant
     * @param   bool                                $_ignoreACL
     * @param   bool                                $_andGrants
     * @return  Tinebase_Record_RecordSet set of Tinebase_Model_User
     */
    public function getOtherUsers($_accountId, $recordClass, $_grant, $_ignoreACL = FALSE, $_andGrants = FALSE)
    {
        $meta = \Tinebase_Application::extractAppAndModel($recordClass);
        $userIds = $this->_getOtherAccountIds($_accountId, $meta['appName'], $_grant, $_ignoreACL, $_andGrants);
        
        $users = Tinebase_User::getInstance()->getMultiple($userIds);
        $users->sort('accountDisplayName');
        
        return $users;
    }

    /**
     * appends container_acl sql
     *
     * @param  Zend_Db_Select    $_select
     * @param  integer           $iteration
     * @return string table identifier to work on
     */
    public static function addGrantsSqlCallback($_select, $iteration)
    {
        $db = $_select->getAdapter();
        $_select->joinLeft(array(
            /* table  */ 'container_acl' . $iteration => SQL_TABLE_PREFIX . 'container_acl'),
            /* on     */ $db->quoteIdentifier('container_acl' . $iteration . '.container_id') . ' = ' . $db->quoteIdentifier('container.id'),
            array()
        );
        return 'container_acl' . $iteration;
    }

    /**
     * return account ids of accounts which made personal container accessible to given account
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   string|Tinebase_Model_Application   $_application
     * @param   array|string                        $_grant
     * @param   bool                                $_ignoreACL
     * @param   bool                                $_andGrants
     * @return  array of array of containerData
     */
    protected function _getOtherAccountIds($_accountId, $_application, $_grant, $_ignoreACL = FALSE, $_andGrants = FALSE)
    {
        $accountId   = Tinebase_Model_User::convertUserIdToInt($_accountId);
        $application = Tinebase_Application::getInstance()->getApplicationByName($_application);
        $grant       = $_ignoreACL ? '*' : $_grant;

        $classCacheId = Tinebase_Helper::convertCacheId($accountId . $application->getId() . implode('', (array)$grant) . (int)$_ignoreACL . (int)$_andGrants);
        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        $select = $this->_db->select()
            ->from(array('container' => SQL_TABLE_PREFIX . 'container'), array('owner_id'))
            ->join(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'),
                /* on     */ "{$this->_db->quoteIdentifier('container_acl.container_id')} = {$this->_db->quoteIdentifier('container.id')}",
                /* select */ array('container_id' => 'container.id')
            )
            ->join(array(
                /* table  */ 'accounts' => SQL_TABLE_PREFIX . 'accounts'),
                /* on     */ "{$this->_db->quoteIdentifier('container.owner_id')} = {$this->_db->quoteIdentifier('accounts.id')}",
                /* select */ array()
            )
            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $application->getId())
            ->where("{$this->_db->quoteIdentifier('container.type')} = ?", Tinebase_Model_Container::TYPE_PERSONAL)
            ->where("{$this->_db->quoteIdentifier('container.is_deleted')} = ?", 0, Zend_Db::INT_TYPE)
            ->where("{$this->_db->quoteIdentifier('container.owner_id')} != ?", $accountId)
            ->where("{$this->_db->quoteIdentifier('accounts.status')} IN (?)",
                [Tinebase_Model_FullUser::ACCOUNT_STATUS_BLOCKED, Tinebase_Model_FullUser::ACCOUNT_STATUS_ENABLED]);

        static::addGrantsSql($select, $accountId, $grant, 'container_acl', $_andGrants, self::class . '::addGrantsSqlCallback');

        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        $accountIds = $stmt->fetchAll(Zend_Db::FETCH_COLUMN);

        $this->saveInClassCache(__FUNCTION__, $classCacheId, $accountIds);

        return $accountIds;
    }
    
    /**
     * return set of all personal container of other users made accessible to the given account 
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   string|Tinebase_Model_Application   $recordClass
     * @param   array|string                        $_grant
     * @param   bool                                $_ignoreACL
     * @return  Tinebase_Record_RecordSet set of Tinebase_Model_Container
     */
    public function getOtherUsersContainer($_accountId, $recordClass, $_grant, $_ignoreACL = FALSE)
    {
        // legacy handling
        $meta = \Tinebase_Application::extractAppAndModel($recordClass);
        $result = $this->_getOtherUsersContainerData($_accountId, $meta['appName'], $_grant, $_ignoreACL);

        return $result;
    }
    
    /**
     * return containerData of containers which made personal accessible to given account
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   string|Tinebase_Model_Application   $_application
     * @param   array|string                        $_grant
     * @param   bool                                $_ignoreACL
     * @return  Tinebase_Record_RecordSet set of Tinebase_Model_Container
     */
    protected function _getOtherUsersContainerData($_accountId, $_application, $_grant, $_ignoreACL = FALSE)
    {
        $accountId   = Tinebase_Model_User::convertUserIdToInt($_accountId);
        $application = Tinebase_Application::getInstance()->getApplicationByName($_application);
        $grant       = $_ignoreACL ? '*' : $_grant;
        
        $classCacheId = $accountId .
                        $application->getId() .
                        implode('', (array)$grant) .
                        (int)$_ignoreACL;

        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        $select = $this->_db->select()
            ->from(array('container' => SQL_TABLE_PREFIX . 'container'))
            ->join(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'),
                /* on     */ "{$this->_db->quoteIdentifier('container.id')} = {$this->_db->quoteIdentifier('container_acl.container_id')}",
                /* select */ array()
            )
            ->join(array(
                /* table  */ 'accounts' => SQL_TABLE_PREFIX . 'accounts'),
                /* on     */ "{$this->_db->quoteIdentifier('container.owner_id')} = {$this->_db->quoteIdentifier('accounts.id')}",
                /* select */ array()
            )
            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $application->getId())
            ->where("{$this->_db->quoteIdentifier('container.type')} = ?", Tinebase_Model_Container::TYPE_PERSONAL)
            ->where("{$this->_db->quoteIdentifier('container.is_deleted')} = ?", 0, Zend_Db::INT_TYPE)
            ->where("{$this->_db->quoteIdentifier('container.owner_id')} != ?", $accountId)
            ->where("{$this->_db->quoteIdentifier('accounts.status')} = ?", 'enabled')
            
            ->order('accounts.display_name');

        static::addGrantsSql($select, $accountId, $grant);
        
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);

        $result = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);
        $containers = new Tinebase_Record_RecordSet('Tinebase_Model_Container', $result, TRUE);

        $this->saveInClassCache(__FUNCTION__, $classCacheId, $containers);
        
        return $containers;
    }

    /**
     * Deletes entries
     *
     * @param string|integer|Tinebase_Record_Interface|array $_id
     * @return int The number of affected rows.
     */
    public function delete($_id)
    {
        if (empty($_id)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' No records deleted.');
            return 0;
        }

        $idArray = (! is_array($_id)) ? array(Tinebase_Record_Abstract::convertId($_id, $this->_modelName)) : $_id;

        foreach($idArray as $id) {
            $this->deleteContainer($id);
        }
    }

    /**
     * delete container if user has the required right
     *
     * @param   int|Tinebase_Model_Container $_containerId
     * @param   boolean $_ignoreAcl
     * @throws  Tinebase_Exception_AccessDenied
     * @throws  Tinebase_Exception_Record_SystemContainer
     * @throws  Tinebase_Exception_InvalidArgument
     * 
     * @todo move records in deleted container to personal container?
     */
    public function deleteContainer($_containerId, $_ignoreAcl = false)
    {
        $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        $container = ($_containerId instanceof Tinebase_Model_Container) ? $_containerId : $this->getContainerById($containerId, $_ignoreAcl);
        $this->checkSystemContainer($containerId);

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
            . ' Deleting container id ' . $containerId . ' ...');

        if ($_ignoreAcl !== TRUE) {
            if(!$this->hasGrant(Tinebase_Core::getUser(), $containerId, Tinebase_Model_Grants::GRANT_ADMIN) && (
                    !isset($container->xprops()['Calendar']['Resource']['resource_id']) ||
                    !Tinebase_Core::getUser()->hasRight('Calendar', Calendar_Acl_Rights::MANAGE_RESOURCES))) {
                throw new Tinebase_Exception_AccessDenied('Permission to delete container denied.');
            }

            if($container->type !== Tinebase_Model_Container::TYPE_PERSONAL and $container->type !== Tinebase_Model_Container::TYPE_SHARED) {
                throw new Tinebase_Exception_InvalidArgument('Can delete personal or shared containers only.');
            }

            if ($container->type === Tinebase_Model_Container::TYPE_PERSONAL) {
                // get personal container
                $personalContainer = $this->getDefaultContainer($container->model, Tinebase_Core::getUser());
                if ((string)($personalContainer->getId()) === (string)$containerId) {
                    // _('You are not allowed to delete your default container!')
                    throw new Tinebase_Exception_SystemGeneric('You are not allowed to delete your default container!');
                }
            }
        }

        $tm = Tinebase_TransactionManager::getInstance();
        $myTransactionId = $tm->startTransaction(Tinebase_Core::getDb());

        try {
            $this->_writeModLog(null, $container);

            $this->deleteContainerContents($container, $_ignoreAcl);
            Tinebase_Timemachine_ModificationLog::setRecordMetaData($container,
                Tinebase_Controller_Record_Abstract::ACTION_DELETE);
            $deletedContainer = $this->update($container, true, false, false);

            $event = new Tinebase_Event_Record_Delete();
            $event->observable = $deletedContainer;
            Tinebase_Record_PersistentObserver::getInstance()->fireEvent($event);
        } catch (Exception $e) {
            $tm->rollBack();
            // otherwise it would not be logged by the server code
            if ($e instanceof Tinebase_Exception_ProgramFlow) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' ' . $e->getMessage()
                );
            }
            throw $e;
        }

        $tm->commitTransaction($myTransactionId);

        return $deletedContainer;

        /*
        // move all contained objects to next available personal container and try again to delete container
        $app = Tinebase_Application::getApplicationById($container->application_id);

        // get personal containers
        $personalContainers = $this->getPersonalContainer(
            Tinebase_Core::getUser(),
            $app->name,
            $container->owner,
            Tinebase_Model_Grants::GRANT_ADD
        );

        //-- determine first matching personal container (or create new one)
        // $personalContainer =

        //-- move all records to personal container

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
            . ' Moving all records from container ' . $containerId . ' to personal container ' . $personalContainer->getId()
        );
        */
    }
    
    /**
     * set delete flag of records belonging to the given container
     * 
     * @param Tinebase_Model_Container $container
     */
    public function deleteContainerContents($container, $_ignoreAcl = FALSE)
    {
        $model = $container->model;

        if (empty($model)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' No container model defined');
            return;
        }

        $controller = Tinebase_Core::getApplicationInstance($model, /* $_modelName */ '', $_ignoreAcl);

        if ($controller) {
            $acl = null;
            if ($_ignoreAcl === TRUE && method_exists($controller, 'doContainerACLChecks')) {
                $acl = $controller->doContainerACLChecks(FALSE);
            }

            if (method_exists($controller, 'deleteContainerContents')) {
                $controller->deleteContainerContents($container, $_ignoreAcl);
            } else {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' No deleteContainerContents defined in controller ' . $controller::class);
            }

            if ($acl) {
                $controller->doContainerACLChecks($acl);
            }
        }
    }

    /**
     * @param string $_applicationId
     * @param string $_accountId
     * @param string|array $_grants
     * @return Tinebase_Record_RecordSet
     */
    public function getContainersByApplicationId($_applicationId, $_accountId, $_grants)
    {
        $accountId   = Tinebase_Model_User::convertUserIdToInt($_accountId);

        $classCacheId = $accountId . '#~#' . $_applicationId . join(',', (array)$_grants);

        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        $select = $this->_db->select()
            ->from(array('container' => SQL_TABLE_PREFIX . 'container'))
            ->join(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'),
                /* on     */ "{$this->_db->quoteIdentifier('container.id')} = {$this->_db->quoteIdentifier('container_acl.container_id')}",
                /* select */ array()
            )
            ->where("{$this->_db->quoteIdentifier('container.application_id')} = ?", $_applicationId)
            ->where("{$this->_db->quoteIdentifier('container.is_deleted')} = ?", 0, Zend_Db::INT_TYPE);

        static::addGrantsSql($select, $accountId, $_grants);

        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);

        $result = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);
        $containers = new Tinebase_Record_RecordSet('Tinebase_Model_Container', $result, TRUE);

        $this->saveInClassCache(__FUNCTION__, $classCacheId, $containers);

        return $containers;
    }

    /**
     * drop container by application id, this is a straight and hard DB deletion
     * ATTENTION this does not follow deleteContainer() cleanup logic, this JUST deletes the containers, nothing more
     * 
     * @param string $_applicationId
     * @return integer number of deleted containers
     */
    public function dropContainerByApplicationId($_applicationId)
    {
        $this->resetClassCache();
        
        return $this->deleteByProperty($_applicationId, 'application_id');
    }
    
    /**
     * set container name, if the user has the required right
     *
     * @param   int|Tinebase_Model_Container $_containerId
     * @param   string $_containerName the new name
     * @return  Tinebase_Model_Container
     * @throws  Tinebase_Exception_AccessDenied
     */
    public function setContainerName($_containerId, $_containerName)
    {
        $container = ($_containerId instanceof Tinebase_Model_Container) ? $_containerId : $this->getContainerById($_containerId);
        
        if (!$this->hasGrant(Tinebase_Core::getUser(), $container, Tinebase_Model_Grants::GRANT_ADMIN)) {
            throw new Tinebase_Exception_AccessDenied('Permission to rename container denied.');
        }
        
        $container->name = $_containerName;
        
        return $this->update($container);
    }

    /**
     * set container color, if the user has the required right
     *
     * @param   int|Tinebase_Model_Container $_containerId
     * @param   string $_color the new color
     * @return  Tinebase_Model_Container
     * @throws  Tinebase_Exception_AccessDenied
     */
    public function setContainerColor($_containerId, $_color)
    {
        $container = ($_containerId instanceof Tinebase_Model_Container) ? $_containerId : $this->getContainerById($_containerId);

        if (! $this->hasGrant(Tinebase_Core::getUser(), $container, Tinebase_Model_Grants::GRANT_ADMIN)) {
            throw new Tinebase_Exception_AccessDenied('Permission to set color of container denied.');
        }

        if (! preg_match('/^#[0-9a-fA-F]{6}$/', $_color)) {
            throw new Tinebase_Exception_UnexpectedValue('color is not valid');
        }

        $container->color = $_color;
        
        return $this->update($container, 'update');
    }
    
    /**
     * check if the given user user has a certain grant
     *
     * the admin grant includes all other grants except the private grant (isImpliedByAdmin() of the grants model of
     * the container)
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   int|Tinebase_Record_Interface        $_containerId
     * @param   array|string                        $_grant  one grant - several grants are deprecated (one of them is
     *                                                       enough): use hasAnyGrant() / hasAllGrants()
     * @return  boolean
     */
    public function hasGrant($_accountId, $_containerId, $_grant)
    {
        if (is_array($_grant) && count($_grant) > 1 && Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Several grants are deprecated here'
                . ' (one of them is enough) - use hasAnyGrant() / hasAllGrants(): ' . implode(', ', $_grant));
        }

        $allGrants = $this->_getAccountGrantsOfContainer($_accountId, $_containerId, (array)$_grant);
        if (null === $allGrants) {
            return false;
        }

        $matchingGrants = array_intersect((array)$_grant, $allGrants);
        if (count($matchingGrants)) {
            return true;
        }

        // the admin grant includes all other grants (isImpliedByAdmin() of the grants model) - like in the search
        if (! in_array(Tinebase_Model_Grants::GRANT_ADMIN, $allGrants)) {
            return false;
        }
        $grantsModel = $this->getContainerById(Tinebase_Model_Container::convertContainerId($_containerId), true)
            ->getGrantClass();
        return count(array_filter((array)$_grant, $grantsModel::isImpliedByAdmin(...))) > 0;
    }

    /**
     * the user has at least one of the grants (the admin grant includes all others except the private grant)
     *
     * @param   string|int|Tinebase_Model_User      $_accountId
     * @param   mixed                               $_containerId  int|string|Tinebase_Model_Container - an invalid
     *                                                             id (e.g. null) gives false
     * @param   string[]                            $grants
     * @throws  Tinebase_Exception_InvalidArgument  no grants
     */
    public function hasAnyGrant(string|int|Tinebase_Model_User $_accountId, mixed $_containerId, array $grants): bool
    {
        Tinebase_Model_Grants::assertGrantList($grants);
        foreach ($grants as $grant) {
            if ($this->hasGrant($_accountId, $_containerId, $grant)) {
                return true;
            }
        }

        return false;
    }

    /**
     * the user has all of the grants (the admin grant includes all others except the private grant)
     *
     * @param   string|int|Tinebase_Model_User      $_accountId
     * @param   mixed                               $_containerId  int|string|Tinebase_Model_Container - an invalid
     *                                                             id (e.g. null) gives false
     * @param   string[]                            $grants
     * @throws  Tinebase_Exception_InvalidArgument  no grants
     */
    public function hasAllGrants(string|int|Tinebase_Model_User $_accountId, mixed $_containerId, array $grants): bool
    {
        Tinebase_Model_Grants::assertGrantList($grants);
        foreach ($grants as $grant) {
            if (! $this->hasGrant($_accountId, $_containerId, $grant)) {
                return false;
            }
        }

        return true;
    }

    /**
     * the user meets the required grants of a search (Tinebase_Model_Filter_Container::setRequiredGrants()) in the
     * container: checked with the same SQL as the search (addGrantsSql()), so also the grant expressions with "&",
     * "|" and brackets (e.g. ['readGrant', '&syncGrant']) give the same result
     *
     * @param   string|int|Tinebase_Model_User      $_accountId
     * @param   mixed                               $_containerId    int|string|Tinebase_Model_Container - an
     *                                                               invalid id (e.g. null) gives false
     * @param   string[]                            $requiredGrants  grants, also with the prefixes of addGrantsSql()
     */
    public function meetsRequiredGrants(
        string|int|Tinebase_Model_User $_accountId,
        mixed $_containerId,
        array $requiredGrants
    ): bool {
        if (empty($requiredGrants)) {
            return false;
        }

        $accountId = Tinebase_Model_User::convertUserIdToInt($_accountId);
        try {
            $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        } catch (Tinebase_Exception_InvalidArgument $teia) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $teia->getMessage());
            }
            return false;
        }

        $classCacheId = $accountId . $containerId . implode(',', $requiredGrants);
        try {
            return $this->loadFromClassCache(__FUNCTION__, $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // continue...
        }

        $select = $this->_getSelect('id', true)
            ->distinct()
            ->where("{$this->_db->quoteIdentifier('container.id')} = ?", $containerId)
            ->join(
                ['container_acl' => SQL_TABLE_PREFIX . 'container_acl'],
                "{$this->_db->quoteIdentifier('container_acl.container_id')} = "
                    . $this->_db->quoteIdentifier('container.id'),
                []
            );
        static::addGrantsSql($select, $accountId, $requiredGrants);

        $result = count($this->_db->query('/*' . __FUNCTION__ . '*/' . $select)->fetchAll(Zend_Db::FETCH_COLUMN)) > 0;
        $this->saveInClassCache(__FUNCTION__, $classCacheId, $result);

        return $result;
    }

    /**
     * the grants the account has in the container (raw - without the ones the admin grant includes)
     *
     * @param   string|int|Tinebase_Model_User      $_accountId
     * @param   mixed                               $_containerId  int|string|Tinebase_Model_Container
     * @param   string[]                            $grants        the grants to check, for the log
     * @return  string[]|null  null: invalid container id
     */
    protected function _getAccountGrantsOfContainer(
        string|int|Tinebase_Model_User $_accountId,
        mixed $_containerId,
        array $grants
    ): ?array {
        $accountId = Tinebase_Model_User::convertUserIdToInt($_accountId);

        try {
            $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        } catch (Tinebase_Exception_InvalidArgument $teia) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $teia->getMessage());
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $teia->getTraceAsString());
            return null;
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__
            . ' account: ' . $accountId . ' / containerId: ' . $containerId . ' / grant:' . implode('/', $grants));

        // all grants of the account in the container - the same for every grant to check
        $classCacheId = $accountId . $containerId;

        try {
            $allGrants = $this->loadFromClassCache('hasGrant', $classCacheId);
        } catch (Tinebase_Exception_NotFound) {
            // NOTE: some tests ask for already deleted container ;-)
            $select = $this->_getSelect(array(), true)
                ->distinct()
                ->where("{$this->_db->quoteIdentifier('container.id')} = ?", $containerId)
                ->join(array(
                    /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'),
                    /* on     */ "{$this->_db->quoteIdentifier('container_acl.container_id')} = {$this->_db->quoteIdentifier('container.id')}",
                    /* select */ array('container_acl.account_grant')
                );

            static::addGrantsSql($select, $accountId, '*');

            $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);

            $allGrants = $stmt->fetchAll(Zend_Db::FETCH_COLUMN);
            $this->saveInClassCache('hasGrant', $classCacheId, $allGrants);
        }

        return $allGrants;
    }

    /**
     * get all grants assigned to this container
     *
     * @param   int|Tinebase_Model_Container $_containerId
     * @param   bool                         $_ignoreAcl
     * @return  Tinebase_Record_RecordSet subtype Tinebase_Model_Grants
     * @throws  Tinebase_Exception_AccessDenied
     */
    public function getGrantsOfContainer($_containerId, $_ignoreAcl = FALSE)
    {
        $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        $container = $_containerId instanceof Tinebase_Model_Container ? $_containerId : $this->getContainerById($containerId);
        $grantModel = $container->getGrantClass();
        $grants = new Tinebase_Record_RecordSet($grantModel);
        
        $select = $this->_getAclSelectByContainerId($containerId)
            ->group(array('container_acl.container_id', 'container_acl.account_type', 'container_acl.account_id'));
        
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);

        $grantsData = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);

        foreach ($grantsData as $grantData) {
            $givenGrants = explode(',', (string) $grantData['account_grants']);
            foreach($givenGrants as $grant) {
                $grantData[$grant] = TRUE;
            }
            
            $containerGrant = new $grantModel($grantData, TRUE);

            $grants->addRecord($containerGrant);
        }
        
        if ($_ignoreAcl !== TRUE) {
            if (TRUE !== $this->hasGrant(Tinebase_Core::getUser()->getId(), $containerId, Tinebase_Model_Grants::GRANT_ADMIN)) {
                throw new Tinebase_Exception_AccessDenied('Permission to get grants of container denied.');
            }
        }
        return $grants;
    }
    
    /**
     * get select with acl (grants) by container ID
     * 
     * @param integer $containerId
     * @return Zend_Db_Select
     */
    protected function _getAclSelectByContainerId($containerId)
    {
         $select = $this->_db->select()
            ->from(
                array('container_acl' => SQL_TABLE_PREFIX . 'container_acl'),
                array('*', 'account_grants' => $this->_dbCommand->getAggregate('container_acl.account_grant'))
            )
            ->where("{$this->_db->quoteIdentifier('container_acl.container_id')} = ?", $containerId);
         return $select;
    }
    
    /**
     * get grants assigned to one account of one container
     *
     * @param   string|Tinebase_Model_User          $_accountId
     * @param   int|Tinebase_Model_Container        $_containerId
     * @param   string                              $_grantModel
     * @return Tinebase_Model_Grants
     */
    public function getGrantsOfAccount($_accountId, $_containerId)
    {
        $accountId          = Tinebase_Model_User::convertUserIdToInt($_accountId);
        $containerId        = Tinebase_Model_Container::convertContainerId($_containerId);
        $container          = ($_containerId instanceof Tinebase_Model_Container) ? $_containerId : $this->getContainerById($_containerId);
        $grantModel         = $container->getGrantClass();

        // with the injected roles (a public route): its grants must not end up in the cache of the account
        $classCacheId = $accountId . $containerId . $container->seq . $grantModel
            . implode(',', Tinebase_Acl_Roles::getInstance()->getInjectedRoleMemberships($accountId));

        try {
            $grants = $this->loadFromClassCache(__FUNCTION__, $classCacheId, Tinebase_Cache_PerRequest::VISIBILITY_SHARED);
            if ($grants instanceof Tinebase_Model_Grants) {
                return $grants;
            } else {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ .
                    ' Invalid data in cache ... fetching fresh data from DB');
            }
        } catch (Tinebase_Exception_NotFound) {
            // not found in cache
        }

        $select = $this->_getAclSelectByContainerId($containerId)
            ->group('container_acl.account_grant');

        static::addGrantsSql($select, $accountId, '*');

        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);

        $rows = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);

        $grants = $this->_getGrantsFromArray($rows, $accountId, $grantModel);

        $this->saveInClassCache(__FUNCTION__, $classCacheId, $grants, Tinebase_Cache_PerRequest::VISIBILITY_SHARED, self::ACL_CACHE_TIMEOUT);

        return $grants;
    }
    
    /**
     * get grants assigned to given account of multiple records
     *
     * @param   Tinebase_Record_RecordSet   $_records records to get the grants for
     * @param   string|Tinebase_Model_User  $_accountId the account to get the grants for
     * @param   string                      $_containerProperty container property
     * @param   string                      $_grantModel
     * @throws  Tinebase_Exception_NotFound
     */
    public function getGrantsOfRecords(Tinebase_Record_RecordSet $_records, $_accountId, $_containerProperty = 'container_id')
    {
        $containers = $this->getContainerGrantsOfRecords($_records, $_accountId, $_containerProperty);
        
        if (!$containers) {
            return;
        }
        
        // add container & grants to records
        foreach ($_records as &$record) {
            if (!$containerId = $record->$_containerProperty) {
                continue;
            }
            
            if (! is_array($containerId) && ! $containerId instanceof Tinebase_Record_Interface && isset($containers[$containerId])) {
                if (isset($containers[$containerId]->path)) {
                    $record->$_containerProperty = $containers[$containerId];
                } else {
                    // if path is not determinable, skip this container
                    // @todo is it correct to remove record from recordSet???
                    $_records->removeRecord($record);
                }
            }
        }
    }
    
    /**
     * get grants for containers assigned to given account of multiple records
     *
     * @param Tinebase_Record_RecordSet $_records
     * @param string|Tinebase_Model_User $_accountId
     * @param string $_containerProperty
     * @return array
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     * @throws Zend_Db_Select_Exception
     * @throws Zend_Db_Statement_Exception
     */
    public function getContainerGrantsOfRecords(Tinebase_Record_RecordSet $_records, $_accountId, string $_containerProperty = 'container_id'): array
    {
        $containerIds = array();
        foreach ($_records as $record) {
            if (isset($record[$_containerProperty])) {
                try {
                    $containerId = Tinebase_Model_Container::convertContainerId($record[$_containerProperty]);
                } catch (Tinebase_Exception_InvalidArgument $teia) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                        __METHOD__ . '::' . __LINE__ . ' ' . $teia->getMessage()
                        . ' ' . print_r($record->toArray(), true)
                    );
                    continue;
                }
                if (!isset($containerIds[$containerId])) {
                    $containerIds[$containerId] = $containerId;
                }
            }
        }

        if (empty($containerIds)) {
            return [];
        }

        return $this->getContainerWithGrants($containerIds, $_accountId);
    }

    /**
     * @param array $_containerIds
     * @param string $_accountId
     * @return array
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     * @throws Zend_Db_Select_Exception
     * @throws Zend_Db_Statement_Exception
     */
    public function getContainerWithGrants(array $_containerIds, $_accountId): array
    {
        if (empty($_containerIds)) {
            return [];
        }

        $accountId = $_accountId instanceof Tinebase_Record_Interface
            ? $_accountId->getId()
            : $_accountId;

        if (empty($accountId)) {
            return [];
        }

        $select = $this->_getSelect('*', TRUE)
            ->where("{$this->_db->quoteIdentifier('container.id')} IN (?)", $_containerIds)
            ->joinLeft(array(
                /* table  */ 'container_acl' => SQL_TABLE_PREFIX . 'container_acl'), 
                /* on     */ "{$this->_db->quoteIdentifier('container_acl.container_id')} = {$this->_db->quoteIdentifier('container.id')}",
                /* select */ array('*', 'account_grants' => $this->_dbCommand->getAggregate('container_acl.account_grant'))
            )
            ->group(['container.id']);

        static::addGrantsSql($select, $accountId, '*');
        $where = $select->getPart(Zend_Db_Select::WHERE);
        $where[1] = rtrim((string) $where[1], ')') . ') OR container_acl.account_type IS NULL)';
        $select->reset(Zend_Db_Select::WHERE);
        $select->where(join(' ', $where));
        $select->columns(['containerid' => 'id'], 'container');
        
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        $rows = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);

        $containers = [];
        // add results to container ids and get grants array
        foreach ($rows as $row) {
            // NOTE id is non-ambiguous
            $row['id']   = $row['containerid'];
            $container = new Tinebase_Model_Container($row, TRUE);
            
            $grantsArray = array_unique(explode(',', (string)$row['account_grants']));
            $container->account_grants = $this->_getGrantsFromArray($grantsArray, $accountId,
                $container->getGrantClass())->toArray();
            
            $containers[$row['id']] = $container;
            
            try {
                $container->path = $container->getPath();
            } catch (Exception $e) {
                // @todo is it correct to catch all exceptions here?
                Tinebase_Exception::log($e);
            }
        }
        
        return $containers;
    }
    
    /**
     * set all grants for given container
     *
     * @param   int|Tinebase_Model_Container $_containerId
     * @param   Tinebase_Record_RecordSet $_grants
     * @param   boolean $_ignoreAcl
     * @param   boolean $_failSafe don't allow to remove all admin grants for container
     * @return  Tinebase_Record_RecordSet subtype Tinebase_Model_Grants
     * @throws  Tinebase_Exception_AccessDenied
     * @throws  Tinebase_Exception_Backend
     * @throws  Tinebase_Exception_SystemGeneric
     */
    public function setGrants($_containerId, Tinebase_Record_RecordSet $_grants, $_ignoreAcl = FALSE, $_failSafe = TRUE) 
    {
        $containerId = Tinebase_Model_Container::convertContainerId($_containerId);
        
        if($_ignoreAcl !== TRUE) {
            if(!$this->hasGrant(Tinebase_Core::getUser(), $containerId, Tinebase_Model_Grants::GRANT_ADMIN)) {
                throw new Tinebase_Exception_AccessDenied('Permission to set grants of container denied.');
            }
        }
        
        $this->_keepAdminGrantOfOwner($_containerId, $_grants);

        // do failsafe check
        /** @var Tinebase_Model_Grants $grantsClass */
        $grantsClass = $_grants->getRecordClassName();
        if ($_failSafe && $grantsClass::doSetGrantFailsafeCheck()) {
            $adminGrant = FALSE;
            foreach ($_grants as $recordGrants) {
                if ($recordGrants->{Tinebase_Model_Grants::GRANT_ADMIN}) {
                    $adminGrant = TRUE;
                }
            }
            if (count($_grants) == 0 || ! $adminGrant) {
                // _('You are not allowed to remove all (admin) grants for this container.')
                throw new Tinebase_Exception_SystemGeneric('You are not allowed to remove all (admin) grants for this container.');
            }
        }
        
        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
            __METHOD__ . '::' . __LINE__ . ' Setting grants for container id ' . $containerId . ' ...');
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(
            __METHOD__ . '::' . __LINE__ . ' ' . print_r($_grants->toArray(), TRUE));
        
        try {

            $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

            $where = $this->_getContainerAclTable()->getAdapter()->quoteInto($this->_db->quoteIdentifier('container_id') . ' = ?', $containerId);
            $this->_getContainerAclTable()->delete($where);

            foreach ($_grants as $recordGrants) {
                $data = array(
                    'container_id' => $containerId,
                    'account_id' => is_array($recordGrants['account_id']) ?
                        ($recordGrants['account_id']['id'] ?? $recordGrants['account_id']['accountId']) : $recordGrants['account_id'],
                    'account_type' => $recordGrants['account_type'],
                );

                foreach ($recordGrants as $grantName => $grant) {
                    if (in_array($grantName, $recordGrants->getAllGrants()) && $grant === TRUE) {
                        $data['id'] = $recordGrants->generateUID();
                        try {
                            $this->_getContainerAclTable()->insert($data + array('account_grant' => $grantName));
                        } catch (Zend_Db_Statement_Exception $zdse) {
                            if (! Tinebase_Exception::isDbDuplicate($zdse)) {
                                throw $zdse;
                            }
                        }
                    }
                }
            }

            $container = $this->get($containerId);
            $newGrants = $this->getGrantsOfContainer($containerId, true);
            $this->_writeModLog(
                new Tinebase_Model_Container(array('id' => $containerId, 'account_grants' => $newGrants, 'seq' => $container->seq + 1), true),
                new Tinebase_Model_Container(array('id' => $containerId, 'seq' => $container->seq), true)
            );

            $this->updateMultiple([$container->getId()], ['seq' => $container->seq + 1]);

            $this->_clearCache($containerId);

            Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);
        } catch (Exception $e) {
            Tinebase_TransactionManager::getInstance()->rollBack();
            Tinebase_Exception::log($e);
            throw new Tinebase_Exception_Backend($e->getMessage());
        }
        
        return $this->getGrantsOfContainer($containerId, $_ignoreAcl);
    }

    /**
     * the owner of a personal container keeps its admin grant (rule Tinebase.ownerKeepsAdmin) - whoever sets the
     * grants: the owner, the Admin module, the setup or the CLI
     *
     * @param Tinebase_Model_Container|string $_container a record: with the type it gets (Admin module)
     */
    protected function _keepAdminGrantOfOwner($_container, Tinebase_Record_RecordSet $_grants): void
    {
        $ownerId = $this->_getExistingOwnerId($_container);
        if (null === $ownerId) {
            return;
        }

        foreach ($_grants as $grant) {
            if ($this->_isGrantOfUser($grant, $ownerId)) {
                if (! $grant->{Tinebase_Model_Grants::GRANT_ADMIN}) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                            . ' The owner keeps the admin grant of the personal container ' . $ownerId);
                    }
                    $grant->{Tinebase_Model_Grants::GRANT_ADMIN} = true;
                }
                return;
            }
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' The owner keeps the admin grant of the personal container - adding the grants of ' . $ownerId);
        }
        $grantsClass = $_grants->getRecordClassName();
        $_grants->addRecord(new $grantsClass([
            'account_id' => $ownerId,
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Grants::GRANT_ADMIN => true,
        ]));
    }

    /**
     * the owner (owner_id) of a personal container - null for shared containers, a container without owner and when
     * the account of the owner doesn't exist (any more, e.g. the personal containers of deleted users are kept)
     *
     * @param Tinebase_Model_Container|string $_container a record: with the type it gets (Admin module)
     */
    protected function _getExistingOwnerId($_container): ?string
    {
        try {
            $stored = $this->getContainerById(Tinebase_Model_Container::convertContainerId($_container));
        } catch (Tinebase_Exception_NotFound) {
            return null;
        }
        $type = $_container instanceof Tinebase_Model_Container && $_container->type
            ? $_container->type
            : $stored->type;
        if (Tinebase_Model_Container::TYPE_PERSONAL !== $type || empty($stored->owner_id)) {
            return null;
        }

        $ownerId = Tinebase_Model_User::convertUserIdToInt($stored->owner_id);
        try {
            Tinebase_User::getInstance()->getUserById($ownerId);
        } catch (Tinebase_Exception_NotFound) {
            return null;
        }
        return $ownerId;
    }

    protected function _isGrantOfUser(Tinebase_Model_Grants $_grant, string $_accountId): bool
    {
        if (Tinebase_Acl_Rights::ACCOUNT_TYPE_USER !== $_grant->account_type) {
            return false;
        }
        $accountId = $_grant->account_id;
        if (is_array($accountId)) {
            $accountId = $accountId['id'] ?? $accountId['accountId'] ?? null;
        } elseif ($accountId instanceof Tinebase_Model_User) {
            $accountId = $accountId->getId();
        }
        return $_accountId === (string) $accountId;
    }

    /**
     * get owner (account_id) of container
     * 
     * @param Tinebase_Model_Container $_container
     * @return string|boolean
     */
    public function getContainerOwner(Tinebase_Model_Container $_container)
    {
        if ($_container->type !== Tinebase_Model_Container::TYPE_PERSONAL) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ 
                . ' Only personal containers have an owner.');
            return FALSE;
        }

        if ($_container->owner_id) {
            return $_container->owner_id;
        }

        $grants = (! $_container->account_grants) ? $this->getGrantsOfContainer($_container, true) : $_container->account_grants;
        
        if (count($grants) === 0) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ 
                . ' Container ' . $_container->name . ' has no account grants.');
            return FALSE;
        }
        
        // return first admin user
        foreach ($grants as $grant) {
            if ($grant->{Tinebase_Model_Grants::GRANT_ADMIN} && $grant->account_type == Tinebase_Acl_Rights::ACCOUNT_TYPE_USER) {
                return $grant->account_id;
            }
        }
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ . ' Container ' . $_container->name . ' has no owner.');
        
        return FALSE;
    }
    
    /**
     * only one admin is allowed for personal containers
     * 
     * @param $_container
     * @throws Tinebase_Exception_SystemGeneric
     * @throws Tinebase_Exception_UnexpectedValue
     *
     * @deprecated: could be removed because we have an owner property and could have multiple admins for a personal container now
     */
    public function checkContainerOwner(Tinebase_Model_Container $_container)
    {
        if ($_container->type !== Tinebase_Model_Container::TYPE_PERSONAL || empty($_container->account_grants)) {
            return;
        }
        
        if (! $_container->account_grants instanceof Tinebase_Record_RecordSet) {
            throw new Tinebase_Exception_UnexpectedValue('RecordSet of grants expected.');
        }

        $_container->account_grants->addIndices(array(Tinebase_Model_Grants::GRANT_ADMIN));
        $adminGrants = $_container->account_grants->filter(Tinebase_Model_Grants::GRANT_ADMIN, TRUE);
        // the owner keeps the admin grant (see setGrants()) - also if the grants don't give it to the owner
        $ownerId = $this->_getExistingOwnerId($_container);
        if (null !== $ownerId) {
            $adminGrants = $adminGrants->filter(fn ($grant) => ! $this->_isGrantOfUser($grant, $ownerId));
        }
        if (count($adminGrants) + (null === $ownerId ? 0 : 1) > 1) {
            Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' Multiple admin grants detected in container "' . $_container->name . '"');
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . print_r($adminGrants->toArray(), TRUE));
            throw new Tinebase_Exception_SystemGeneric('Personal containers can have only one owner!'); // _('Personal containers can have only one owner!')
        }
    }
    
    /**
     * remove all container related entries from cache
     * 
     * @param int|Tinebase_Model_Container $containerId
     */
    protected function _clearCache($containerId) 
    {
        $containerId = Tinebase_Model_Container::convertContainerId($containerId);
        $cache = Tinebase_Core::getCache();
        
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ 
            . ' Removing all cache entries for container id ' . $containerId);

        $null = null;
        $idsToDelete = array(
            sha1($this->_getInClassCacheIdentifier() . 'getContainerById' . sha1($containerId . 'd0') . $null),
            sha1($this->_getInClassCacheIdentifier() . 'getContainerById' . sha1($containerId . 'd1') . $null),
        );
        
        foreach ($idsToDelete as $id) {
            $cache->remove($id);
        }

        // also clear all entries tagged with this container_ID
        $cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_TAG, ['container_' . $containerId]);
        
        $this->resetClassCache();
    }

    /**
     * lazy loading for containerACLTable
     * 
     * @return Tinebase_Db_Table
     */
    protected function _getContainerAclTable()
    {
        if (! $this->_containerAclTable) {
            $this->_containerAclTable = new Tinebase_Db_Table(array('name' => SQL_TABLE_PREFIX . 'container_acl'));
        }
        
        return $this->_containerAclTable;
    }
    
    /**
     * get grants record from an array with grant values
     *
     * @param array $_grantsArray
     * @param int $_accountId
     * @param string $_grantModel
     * @return Tinebase_Model_Grants (or child class)
     */
    protected function _getGrantsFromArray(array $_grantsArray, $_accountId, $_grantModel)
    {
        $grants = array();
        foreach($_grantsArray as $key => $value) {
            $grantValue = (is_array($value)) ? $value['account_grant'] : $value;
            $grants[$grantValue] = TRUE;
        }
        if (isset($grants[Tinebase_Model_Grants::GRANT_ADMIN])) {
            // the grants of the account: the admin grant includes all other grants (also for the client)
            foreach ($_grantModel::getAllGrants() as $grant) {
                if ($_grantModel::isImpliedByAdmin($grant)) {
                    $grants[$grant] = true;
                }
            }
        }
        $grantsFields = array(
            'account_id'     => $_accountId,
            'account_type'   => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
        );
        $grantsFields = array_merge($grantsFields, $grants);

        /** @var Tinebase_Model_Grants $grants */
        $grants = new $_grantModel($grantsFields, TRUE);

        return $grants;
    }

    /**
     * locks container rows with SELECT ... FOR UPDATE
     *
     * Call this as the first statement of a transaction, before a non-locking read creates the read view.
     * This prevents "1020 Record has changed since last read" (MariaDB innodb_snapshot_isolation) on
     * foreign key checks and content_seq updates if other transactions change the container concurrently.
     *
     * @param array<string|Tinebase_Model_Container>|string|Tinebase_Model_Container $containerIds
     */
    public function lockContainersForUpdate(array|string|Tinebase_Model_Container $containerIds): void
    {
        $ids = [];
        foreach (is_array($containerIds) ? $containerIds : [$containerIds] as $containerId) {
            $ids[] = Tinebase_Model_Container::convertContainerId($containerId);
        }
        $ids = array_unique($ids);
        // always lock in the same order to avoid deadlocks
        sort($ids);

        foreach ($ids as $id) {
            $this->_db->select()
                ->forUpdate(true)
                ->from($this->_tablePrefix . $this->_tableName, ['id'])
                ->where($this->_db->quoteIdentifier('id') . ' = ?', $id)
                ->query()
                ->fetchAll();
        }
    }

    /**
     * increase content sequence of container
     * - should be increased for each create/update/delete operation in this container
     * 
     * @param integer|Tinebase_Model_Container $containerId
     * @param string $action
     * @param string $recordId
     * @return integer new content seq
     */
    public function increaseContentSequence($containerId, $action = NULL, $recordId = NULL)
    {
        $containerId = Tinebase_Model_Container::convertContainerId($containerId);

        $newContentSeq = NULL;
        try {
            $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction($this->_db);
        
            $quotedIdentifier = $this->_db->quoteIdentifier('content_seq');
            $data = array(
                'content_seq' => new Zend_Db_Expr('(CASE WHEN ' . $quotedIdentifier . ' >= 1 THEN ' . $quotedIdentifier . ' + 1 ELSE 1 END)')
            );
            $where = array(
                $this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' = ?', $containerId)
            );
            $this->_db->update($this->_tablePrefix . $this->_tableName, $data, $where);
            
            $newContentSeq = $this->getContentSequence($containerId);
            if ($newContentSeq === NULL) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Something strange happend: content seq of NULL has been detected for container ' . $containerId . ' . Setting it to 0.');
                $newContentSeq = 0;
            } else {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Increased content seq of container ' . $containerId . ' to ' . $newContentSeq);
            }
            
            // create new entry in container_content table
            if ($action !== NULL && $recordId !== NULL) {
                $contentRecord = new Tinebase_Model_ContainerContent(array(
                    'container_id' => $containerId,
                    'action'       => $action,
                    'record_id'    => $recordId,
                    'time'         => Tinebase_DateTime::now(),
                    'content_seq'  => $newContentSeq,
                ));
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                    __METHOD__ . '::' . __LINE__
                    . ' Creating "' . $action . '" action content history record for record id ' . $recordId);
                try {
                    $this->getContentBackend()->create($contentRecord);
                } catch (Zend_Db_Statement_Exception $zdse) {
                    if (Tinebase_Exception::isDbDuplicate($zdse)) {
                        if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(
                            __METHOD__ . '::' . __LINE__ . ' ' . $zdse->getMessage());
                    } else {
                        throw $zdse;
                    }
                }
            }
            
            Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);
            
            $this->resetClassCache();
            
        } catch (Exception $e) {
            Tinebase_TransactionManager::getInstance()->rollBack();
            throw $e;
        }
        
        return $newContentSeq;
    }
    
    /**
     * get content history since given content_seq
     *
     * returns null if the lastContentSeq was not found in DB and was not -1 or 0
     * -1 is used when paging or for inbox which actually doesnt have a sync token
     * 0 is the initial container content_seq, thus the initial sync token for an empty container
     * 
     * @param integer|Tinebase_Model_Container $containerId
     * @param integer $lastContentSeq
     * @return Tinebase_Record_RecordSet<Tinebase_Model_ContainerContent>|null
     */
    public function getContentHistory($containerId, $lastContentSeq = -1)
    {
        $filter = new Tinebase_Model_ContainerContentFilter(array(
            array('field' => 'container_id', 'operator' => 'equals',  'value' => Tinebase_Model_Container::convertContainerId($containerId)),
            array('field' => 'content_seq',  'operator' => 'greater', 'value' => ($lastContentSeq == -1 ? $lastContentSeq : $lastContentSeq - 1)),
        ));
        $pagination = new Tinebase_Model_Pagination(array(
            'sort' => 'content_seq'
        ));
        $result = $this->getContentBackend()->search($filter, $pagination);
        if ($lastContentSeq != -1 && $lastContentSeq != 0) {
            if ($result->count() === 0) {
                return null;
            }
            $firstRecord = $result->getFirstRecord();
            if ($firstRecord->content_seq != $lastContentSeq) {
                return null;
            }
            $result->removeRecord($firstRecord);
        }
        return $result;
    }

    /**
     * get content sequences for single container or array of ids
     * 
     * @param array|integer|Tinebase_Model_Container $containerIds
     * @return array with key = container id / value = content seq number | integer
     *
     * TODO improve function: should only have one param & return type
     */
    public function getContentSequence($containerIds)
    {
        if (empty($containerIds)) {
            return NULL;
        }
        
        $containerIds = (! is_array($containerIds))
            ? Tinebase_Model_Container::convertContainerId($containerIds)
            : $containerIds;

        $select = $this->_getSelect(array('id', 'content_seq'), TRUE);
        $select->where($this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' IN (?)', (array) $containerIds));
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        $result = $stmt->fetchAll();
        foreach ($result as $key => $value) {
            $result[$value['id']] = $value['content_seq'];
        }

        $result = (is_array($containerIds))
            ? $result
            : (is_scalar($containerIds) && isset($result[$containerIds]) ? $result[$containerIds] : NULL);
        return $result;
    }
    
    /**
     * checks if container to delete is a "system" container 
     * 
     * @param array|integer|Tinebase_Model_Container $containerIds
     * @throws Tinebase_Exception_Record_SystemContainer
     * 
     * @TODO: generalize when there are more "system" containers
     */
    public function checkSystemContainer($containerIds)
    {
        if (!is_array($containerIds)) $containerIds = array($containerIds);

        // at the moment, just the internal addressbook is checked
        $defaultAddressbookId = Addressbook_Controller::getDefaultInternalAddressbook();

        if ($defaultAddressbookId && in_array($defaultAddressbookId, $containerIds)) {
            // _('You are not allowed to delete this container. Please define another container as the default Addressbook for internal contacts!')
            throw new Tinebase_Exception_Record_SystemContainer('You are not allowed to delete this container. Please define another container as the default Addressbook for internal contacts!');
        }
    }

    /**
     * create a new system container
     * - by default user group gets READ grant
     * - by default admin group gets all grants
     *
     * NOTE: this should never be called in user land and only in admin/setup contexts
     *
     * @param Tinebase_Model_Application|string $application app record, app id or app name
     * @param string $model the model the container contains
     * @param string $name
     * @param ?string $configId get/save id from/in config if given
     * @param ?Tinebase_Record_RecordSet $grants use this to overwrite default grants
     * @param ?Tinebase_Config_Abstract $config
     * @return Tinebase_Model_Container
     *
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_Backend
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_NotAllowed
     * @throws Tinebase_Exception_Record_Validation
     * @throws Tinebase_Exception_SystemGeneric
     */
    public function createSystemContainer($application,
                                          string $model,
                                          string $name,
                                          ?string $configId = null,
                                          ?Tinebase_Record_RecordSet $grants = null,
                                          ?Tinebase_Config_Abstract $config = null): Tinebase_Model_Container
    {
        $application = ($application instanceof Tinebase_Model_Application)
            ? $application
            : Tinebase_Application::getInstance()->getApplicationById($application);
        $configContainerId = null;

        if ($configId !== null) {
            $configClass = $application->name . '_Config';
            if (! $config && @class_exists($configClass)) {
                $config = call_user_func(array($configClass, 'getInstance'));
            }
            if ($config) {
                $configContainerId = $config->get($configId);
            } else {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' Could not find config class ' . $configClass);
            }
        }

        $systemContainer = $this->_getExistingContainer([
            'application_id' => $application->getId(),
            'model' => $model,
            'name' => $name,
        ], $configContainerId);

        if (! $systemContainer) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Creating system container for model ' . $model);

            $newContainer = new Tinebase_Model_Container(array(
                'name' => $name,
                'type' => Tinebase_Model_Container::TYPE_SHARED,
                'backend' => 'Sql',
                'application_id' => $application->getId(),
                'model' => $model
            ));

            $grants = ($grants) ?: Tinebase_Model_Grants::getDefaultGrants();
            $systemContainer = $this->addContainer($newContainer, $grants, true);

            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Created new system container ' . $name . ' for application ' . $application->name);

            if ($configId !== null && $config) {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                    __METHOD__ . '::' . __LINE__ . ' Setting system container config "' . $configId . '" = '
                    . $systemContainer->getId());
                $config->set($configId, $systemContainer->getId());
            }

            $this->resetClassCache();
        }

        return $systemContainer;
    }

    /**
     * @param array $props
     * @param string|null $configId
     * @return Tinebase_Model_Container|null
     * @throws Tinebase_Exception_InvalidArgument
     */
    protected function _getExistingContainer(array $props, ?string $configId = null): ?Tinebase_Model_Container
    {
        if ($configId) {
            try {
                /* @var Tinebase_Model_Container $container */
                $container = Tinebase_Container::getInstance()->get($configId);
                return $container;
            } catch (Tinebase_Exception_NotFound) {
            }
        }

        $aclFilter = $this->doSearchAclFilter(false);
        $filter = [];
        foreach ($props as $field => $value) {
            $filter[] = ['field' => $field, 'operator' => 'equals', 'value' => $value ];
        }
        /** @var ?Tinebase_Model_Container $existingContainer */
        $existingContainer = $this->search(new Tinebase_Model_ContainerFilter($filter))->getFirstRecord();
        $this->doSearchAclFilter($aclFilter);
        return $existingContainer;
    }

    /**
     * Updates existing container and clears the cache entry of the container
     *
     * @param Tinebase_Model_Container $_record
     * @param boolean $_updateDeleted = false
     * @param boolean $_fireEvent = true
     * @param boolean $_setMetaData = true
     * @return Tinebase_Model_Container Record|NULL
     */
    public function update(Tinebase_Record_Interface $_record, $_updateDeleted = false, $_fireEvent = true, $_setMetaData = true)
    {
        $this->_clearCache($_record);

        $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        // use get (avoids cache) or getContainerById, guess its better to avoid the cache
        $oldContainer = $this->get($_record->getId(), $_updateDeleted);
        if ($_setMetaData) {
            Tinebase_Timemachine_ModificationLog::setRecordMetaData($_record,
                Tinebase_Controller_Record_Abstract::ACTION_UPDATE, $oldContainer);
        }

        if ($_fireEvent) {
            $event = new Tinebase_Event_Record_BeforeUpdate();
            $event->observable = $_record;
            $event->oldRecord = $oldContainer;
            Tinebase_Record_PersistentObserver::getInstance()->fireEvent($event);
        }

        try {
            $result = parent::update($_record);
        } catch (Zend_Db_Statement_Exception $zdse) {
            if (Tinebase_Exception::isDbDuplicate($zdse)) {
                $translation = Tinebase_Translation::getTranslation();
                throw new Tinebase_Exception_SystemGeneric($translation->_('A container with this name already exists.'));
            } else {
                throw $zdse;
            }
        }

        unset($result->account_grants);
        unset($oldContainer->account_grants);
        $mods = $this->_writeModLog($result, $oldContainer);
        Tinebase_Notes::getInstance()->addSystemNote($result, Tinebase_Core::getUser(),
            Tinebase_Model_Note::SYSTEM_NOTE_NAME_CHANGED, $mods);

        if ($_fireEvent) {
            $event = new Tinebase_Event_Record_Update();
            $event->observable = $result;
            $event->oldRecord = $oldContainer;
            Tinebase_Record_PersistentObserver::getInstance()->fireEvent($event);
        }

        Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);

        return $result;
    }

    public function setContainerOwners()
    {
        $select = $this->_getSelect('id')
            ->where('type = ?', Tinebase_Model_Container::TYPE_PERSONAL)
            ->where('owner_id is null or owner_id = ?', '');

        $stmt = $this->_db->query($select);
        $containers = $stmt->fetchAll(Zend_Db::FETCH_ASSOC);

        $count = 0;
        foreach ($containers as $container) {
            $id = $container['id'];
            $grants = $this->getGrantsOfContainer($id, /* ignore acl */ true);
            foreach ($grants as $grant) {
                if ($grant->adminGrant && $grant->account_type == 'user') {
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                        . ' Set owner for container id ' . $id . ': ' .  $grant->account_id);
                    $where  = array(
                        $this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' = ?', $id),
                    );

                    $this->_db->update($this->_tablePrefix . $this->_tableName, array('owner_id' => $grant->account_id), $where);

                    $count++;
                }
            }
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
            . ' Set owner for ' . $count . ' containers.');
    }

    /**
     * apply modification logs from a replication master locally
     *
     * @param Tinebase_Model_ModificationLog $_modification
     * @throws Tinebase_Exception
     */
    public function applyReplicationModificationLog(Tinebase_Model_ModificationLog $_modification)
    {
        switch ($_modification->change_type) {
            case Tinebase_Timemachine_ModificationLog::CREATED:
                $diff = new Tinebase_Record_Diff(json_decode($_modification->new_value, true));
                $model = $_modification->record_type;
                $record = new $model($diff->diff);
                if ($record->application_id === $_modification->instance_id) {
                    $record->application_id = Tinebase_Core::getTinebaseId();
                }
                $modLog = Tinebase_Timemachine_ModificationLog::getInstance();
                if (! $modLog->isApplicationOfModificationInstalled($_modification, $record->application_id)) {
                    break;
                }
                $this->_deleteEmptyLocalDuplicate($record);
                $this->addContainer($record, null, true);
                break;

            case Tinebase_Timemachine_ModificationLog::UPDATED:
                $diff = new Tinebase_Record_Diff(json_decode($_modification->new_value, true));
                try {
                    if (isset($diff->diff['account_grants'])) {
                        $container = $this->getContainerById($_modification->record_id);
                        $this->setGrants($container, new Tinebase_Record_RecordSet(
                            $container->getGrantClass(),
                            $diff->diff['account_grants']['added']),
                            true,
                            false
                        );
                    } else {
                        $record = $this->get($_modification->record_id, true);
                        $record->applyDiff($diff);
                        $this->update($record, true);
                    }
                } catch (Tinebase_Exception_NotFound $tenf) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) Tinebase_Core::getLogger()->warn(
                        __METHOD__ . '::' . __LINE__ . ' ' . $tenf->getMessage());
                }
                break;

            case Tinebase_Timemachine_ModificationLog::DELETED:
                // the container of an app not installed here has not been replicated
                $oldData = json_decode((string) $_modification->new_value, true)['oldData'] ?? [];
                $applicationId = $oldData['application_id'] ?? null;
                if ($applicationId && $applicationId !== $_modification->instance_id) {
                    $modLog = Tinebase_Timemachine_ModificationLog::getInstance();
                    if (! $modLog->isApplicationOfModificationInstalled($_modification, $applicationId)) {
                        break;
                    }
                }
                $this->deleteContainer($_modification->record_id, true);
                break;

            default:
                throw new Tinebase_Exception('unknown Tinebase_Model_ModificationLog->change_type: '
                    . $_modification->change_type);
        }
    }

    /**
     * the replica might have created a container of the primary itself already, with another id (e.g. a system
     * container created on first use) - the replicated container would be a duplicate then. such a local container
     * is deleted if it has no content, so the replication can go on. with content, it stays and the replication
     * fails as before ("The container already exists").
     *
     * @param Tinebase_Model_Container $replicatedContainer
     * @return void
     */
    protected function _deleteEmptyLocalDuplicate(Tinebase_Model_Container $replicatedContainer): void
    {
        $duplicate = $this->_getDuplicate($replicatedContainer);
        if (! $duplicate || $duplicate->getId() === $replicatedContainer->getId() || ! empty($duplicate->content_seq)) {
            return;
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
            Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                . ' Deleting local container "' . $duplicate->name . '" (id ' . $duplicate->getId()
                . ') without content - it is replaced by the replicated container with id '
                . $replicatedContainer->getId());
        }
        $this->deleteContainer($duplicate, true);
    }

    /**
     * returns container numberable config if present in xprops
     *
     * @param $record
     * @return array
     */
    public function getNumberableConfig($record)
    {
        if ($record->has('container_id')) {
            $container = $this->getContainerById($record->container_id);
            if (isset($container->xprops()[Tinebase_Numberable::CONFIG_XPROPS]) && is_array($container->xprops()[Tinebase_Numberable::CONFIG_XPROPS])) {
                return $container->xprops()[Tinebase_Numberable::CONFIG_XPROPS];
            }
        }

        return [];
    }

    /**
     * forces containers that support sync token to resync via WebDAV sync tokens
     *
     * this will DELETE the complete content history for the affected containers
     * this will increate the sequence for all records in all affected containers
     * this will increate the sequence of all affected containers
     *
     * this will cause 2 BadRequest responses to sync token requests
     * the first one as soon as the client notices that something changed and sends a sync token request
     * eventually the client receives a false sync token (as we increased content sequence, but we dont have a content history entry)
     * eventually not (if something really changed in the calendar in the meantime)
     *
     * in case the client got a fake sync token, the clients next sync token request (once something really changed) will fail again
     * after something really changed valid sync tokens will be handed out again
     *
     * @param Zend_Console_Getopt $_opts
     */
    public function forceSyncTokenResync(Tinebase_Model_ContainerFilter $filter)
    {
        $contentBackend = $this->getContentBackend();
        $db = Tinebase_Core::getDb();
        $modelBackendCache = [];
        $oldDoSearchAcl = $this->_doSearchAclFilter;
        $this->_doSearchAclFilter = false;

        try {
            /** @var Tinebase_Model_Container $container */
            foreach ($this->search($filter) as $container) {
                $transactionId = Tinebase_TransactionManager::getInstance()->startTransaction($db);
                if (!isset($modelBackendCache[$container->model])) {
                    $recordsBackend = Tinebase_Core::getApplicationInstance($container->model)->getBackend();
                    $modelBackendCache[$container->model] = $recordsBackend;
                } else {
                    $recordsBackend = $modelBackendCache[$container->model];
                }

                if (method_exists($recordsBackend, 'increaseSeqsForContainerId')) {
                    // increase sequence for all records in this container
                    $recordsBackend->increaseSeqsForContainerId($container->getId());

                    // increase sequence on this container
                    $this->increaseContentSequence($container->getId());

                    // delete content history for this container
                    $numDeletedContentHistory = $contentBackend->deleteByProperty($container->getId(), 'container_id');
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                        Tinebase_Core::getLogger()->info(__METHOD__ . '::' .
                            __LINE__ . ' ' . $container->getId() . ' ' . $container->name .
                            ' deleted content history entries: ' . $numDeletedContentHistory);
                    }
                }
                Tinebase_TransactionManager::getInstance()->commitTransaction($transactionId);
            }
        } finally {
            $this->_doSearchAclFilter = $oldDoSearchAcl;
        }
    }

    /**
     * Delete duplicate container without contents.
     * Rename duplicate container with contents (adding '(N)')
     *
     * @param $application
     * @param null $dryrun
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_SystemContainer
     * @return integer
     *
     * TODO also check translated names
     * TODO allow to move records into the older container
     */
    public function deleteDuplicateContainer($application, $dryrun = null)
    {
        $application = Tinebase_Application::getInstance()->getApplicationByName($application);

        $filter = new Tinebase_Model_ContainerFilter([
            ['field' => 'application_id', 'operator' => 'equals', 'value' => $application->getId()]
        ]);

        Tinebase_Container::getInstance()->doSearchAclFilter(false);

        $containers = Tinebase_Container::getInstance()->search($filter);

        Tinebase_Container::getInstance()->doSearchAclFilter(true);

        $changedCount = 0;
        while (null !== ($container = $containers->getFirstRecord())) {
            // first find all containers sorted by creation_time
            $duplicate = $containers->filter('name', $container['name'])->filter('type', $container->type)
                ->filter('owner_id', $container->owner_id);
            $duplicate->sort('creation_time', 'ASC');

            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Container: . ' . $duplicate->getFirstRecord()['id'] . ' is the default Container');

            $containers->removeRecord($duplicate->getFirstRecord());
            $duplicate->removeFirst();
            if ($duplicate->count() > 0) {

                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . ' Duplicates found. ' . $duplicate);

                $renameCounter = 1;
                foreach ($duplicate as $dupContainer) {
                    if ($dupContainer['content_seq'] == 0) {
                        if ($dryrun) {
                            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                                . ' Dry run: Duplicate ' . $dupContainer['name'] . ' ' . $dupContainer['id'] . ' will remove.');

                        } else {
                            Tinebase_Container::getInstance()->deleteContainer($dupContainer['id'], true);

                            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                                . ' Duplicate ' . $dupContainer['name'] . ' ' . $dupContainer['id'] . ' remove.');
                        }
                    } else {
                        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                            . ' Duplicate ' . $dupContainer['name'] . ' ' . $dupContainer['id'] . ' don´t remove, because in container exist records');

                        $dupContainer->name .= '(' . ($renameCounter++) . ')';
                        Tinebase_Container::getInstance()->update($dupContainer);
                    }
                }
                $changedCount += $duplicate->count();
                $containers->removeRecords($duplicate);
            }
        }

        return $changedCount;
    }

    public function getModel()
    {
        return Tinebase_Model_Container::class;
    }

    public function clearContainerContent()
    {
        /* @var Tinebase_Model_Container $container */
        foreach ($this->getAll() as $container) {
            try {
                $appController = Tinebase_Core::getApplicationInstance($container->model);
                if ($appController instanceof Tinebase_Controller_Record_Abstract) {
                    $this->_clearSingleContainerContent($container, $appController);
                }
            } catch (Exception) {
            }
        }
    }

    protected function _clearSingleContainerContent(
        Tinebase_Model_Container $container,
        Tinebase_Controller_Record_Abstract $controller
    ): void
    {
        $controllerBackend = $controller->getBackend();
        if (!$controllerBackend instanceof Tinebase_Backend_Sql_Interface) {
            // skip - no sql backend
            return;
        }

        // remove all content records that no longer exist in record table
        $select = $this->getAdapter()->select()
            ->from(['content' => $this->getContentBackend()->getTablePrefix()
                . $this->getContentBackend()->getTableName()], ['id'])
            ->joinLeft(
                ['records' => $controllerBackend->getTablePrefix()
                    . $controllerBackend->getTableName()],
                "{$this->_db->quoteIdentifier('records.id')}" .
                    "= {$this->_db->quoteIdentifier('content.record_id')}"
            )
            ->where("{$this->_db->quoteIdentifier('content.container_id')} = ?", $container->getId())
            ->where("{$this->_db->quoteIdentifier('records.id')} is NULL");
        $stmt = $this->_db->query('/*' . __FUNCTION__ . '*/' . $select);
        $ids = $stmt->fetchAll(Zend_Db::FETCH_COLUMN);
        if (count($ids) > 0) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                    . ' Found ' . count($ids) . ' content records for removal');
            }
            $this->getContentBackend()->delete($ids);
        }
    }

    public function clearAllContainerContent(?Tinebase_DateTime $before = null)
    {
        $backend = $this->getContentBackend();
        $table = $backend->getTablePrefix() . $backend->getTableName();
        $db = $backend->getAdapter();
        if (!$before) {
            $db->query("TRUNCATE TABLE " . $table);
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()
                    ->info(__METHOD__ . '::' . __LINE__ . ' Truncated ' . $table . ' table');
            }
        } else {
            $number = $db->delete($table, [
                $db->quoteInto('time <= ?', $before)
            ]);
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                Tinebase_Core::getLogger()
                    ->info(__METHOD__ . '::' . __LINE__ . ' Deleted ' . $number . ' records from ' . $table);
            }
        }
    }
}
