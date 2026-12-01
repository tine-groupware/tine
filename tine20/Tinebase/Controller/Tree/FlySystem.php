<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2023 Metaways Infosystems GmbH (http://www.metaways.de)
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * @method static Tinebase_Controller_Tree_FlySystem getInstance()
 */
class Tinebase_Controller_Tree_FlySystem extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_Controller_Tree_FlySystem> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Tinebase_Config::APP_NAME;
        $this->_modelName = Tinebase_Model_Tree_FlySystem::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::TABLE_NAME        => Tinebase_Model_Tree_FlySystem::TABLE_NAME,
            Tinebase_Backend_Sql::MODEL_NAME        => Tinebase_Model_Tree_FlySystem::class,
            Tinebase_Backend_Sql::MODLOG_ACTIVE     => false,
        ]);
        $this->_doContainerACLChecks = false;
    }

    public static function getFlySystem(string $id): \League\Flysystem\Filesystem
    {
        if (!isset(static::$flySystems[$id])) {
            // internal usage: file access through a mount point must not depend on the admin right
            $flyConf = static::getInstance()->getWithoutRightCheck($id);
            static::$flySystems[$id] = new \League\Flysystem\Filesystem(
                $flyConf->{Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG}->getFlySystemAdapter()
            );
            static::$flyConfs[$id] = $flyConf;
        }
        static::$currentFlyConf = static::$flyConfs[$id];
        return static::$flySystems[$id];
    }

    /**
     * mount configurations (remote urls, user names, credential cache ids) are admin only
     *
     * internal code uses getWithoutRightCheck() / getAllWithoutRightCheck()
     *
     * @param string $_action {get|create|update|delete}
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkRight($_action)
    {
        if (! $this->_doRightChecks) {
            return;
        }

        if (! is_object(Tinebase_Core::getUser())
            || ! Tinebase_Core::getUser()->hasRight(Tinebase_Config::APP_NAME, Tinebase_Acl_Rights::ADMIN)
        ) {
            throw new Tinebase_Exception_AccessDenied('You are not allowed to ' . $_action . ' flysystem mounts');
        }

        parent::_checkRight($_action);
    }

    /**
     * for internal usage only, never call this with client supplied ids to return data to the client
     */
    public function getWithoutRightCheck(string $id): Tinebase_Model_Tree_FlySystem
    {
        $oldValue = $this->doRightChecks(false);
        try {
            return $this->get($id);
        } finally {
            $this->doRightChecks($oldValue);
        }
    }

    /**
     * for internal usage only (sync job)
     */
    public function getAllWithoutRightCheck(): Tinebase_Record_RecordSet
    {
        $oldValue = $this->doRightChecks(false);
        try {
            return $this->getAll();
        } finally {
            $this->doRightChecks($oldValue);
        }
    }

    public static function getCurrentFlyConfiguration(): ?Tinebase_Model_Tree_FlySystem
    {
        return static::$currentFlyConf;
    }

    public static function getHashForPath(string $path, \League\Flysystem\Filesystem $flySystem): string
    {
        return sha1($flySystem->fileSize($path) . $flySystem->lastModified($path));
    }

    public function get($_id, $_containerId = null, $_getRelatedData = true, $_getDeleted = false, bool $_aclProtect = true)
    {
        $flySystem = parent::get($_id, $_containerId, $_getRelatedData, $_getDeleted, $_aclProtect);
        $flySystem->{Tinebase_Model_Tree_FlySystem::FLD_MOUNT_POINT} = $this->getFlySystemMountPoint($flySystem);
        return $flySystem;
    }

    public function getFlySystemMountPoint(Tinebase_Model_Tree_FlySystem $flySystem): ?Tinebase_Model_Tree_Node
    {
        $fileObject = Tinebase_FileSystem::getInstance()->getFileObjectBackend()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_Tree_FileObject::class, [
                [TMFA::FIELD => 'flysystem', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $flySystem->getId()],
                [TMFA::FIELD => 'flypath', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => '/'],
            ]))->getFirstRecord();

        if ($fileObject) {
            /** @var ?Tinebase_Model_Tree_Node $treeNode */
            $treeNode = Tinebase_FileSystem::getInstance()->_getTreeNodeBackend()->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_Tree_Node::class, [
                    [TMFA::FIELD => 'object_id', TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $fileObject->getId()],
                ]))->getFirstRecord();
            return $treeNode;
        }
        return null;
    }

    /**
     * @param Tinebase_Model_Tree_FlySystem $_createdRecord
     * @param Tinebase_Record_Interface $_record
     * @return void
     */
    protected function _inspectAfterCreate($_createdRecord, Tinebase_Record_Interface $_record)
    {
        parent::_inspectAfterCreate($_createdRecord, $_record);
        $_createdRecord->{Tinebase_Model_Tree_FlySystem::FLD_MOUNT_POINT} =
            $_record->{Tinebase_Model_Tree_FlySystem::FLD_MOUNT_POINT};
        $this->inspectMountPoint($_createdRecord);
    }

    /**
     * @param Tinebase_Model_Tree_FlySystem $updatedRecord
     * @param $record
     * @param $currentRecord
     * @return void
     */
    protected function _inspectAfterUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterUpdate($updatedRecord, $record, $currentRecord);
        $updatedRecord->{Tinebase_Model_Tree_FlySystem::FLD_MOUNT_POINT} =
            $record->{Tinebase_Model_Tree_FlySystem::FLD_MOUNT_POINT};
        $this->inspectMountPoint($updatedRecord);
    }

    /**
     * the file objects of the mount point and of everything below it reference the flysystem (foreign key): purge the
     * mount point folder in the tine filesystem first. The data in the flysystem itself is kept.
     *
     * @param Tinebase_Model_Tree_FlySystem $_record
     */
    protected function _deleteLinkedObjects(Tinebase_Record_Interface $_record, bool $_purgeNow = false)
    {
        parent::_deleteLinkedObjects($_record, $_purgeNow);

        if ($mountPoint = $this->getFlySystemMountPoint($_record)) {
            $fs = Tinebase_FileSystem::getInstance();
            $fs->rmdir($fs->getPathOfNode($mountPoint, true), recursive: true, deleteFlySys: false);
        }
    }

    protected function inspectMountPoint(Tinebase_Model_Tree_FlySystem $flySystem): void
    {
        if (empty($nodeId = $flySystem->getIdFromProperty(Tinebase_Model_Tree_FlySystem::FLD_MOUNT_POINT)) ||
                /*$nodeId ===*/ $this->getFlySystemMountPoint($flySystem)/*?->getId()*/) {
            return;
        }
        $node = Tinebase_FileSystem::getInstance()->get($nodeId);
        $object = Tinebase_FileSystem::getInstance()->getFileObjectBackend()->get($node->object_id);
        $object->flysystem = $flySystem->getId();
        $object->flypath = '/';
        Tinebase_FileSystem::getInstance()->getFileObjectBackend()->update($object);
    }

    protected static $flySystems = [];
    protected static $flyConfs = [];
    protected static ?Tinebase_Model_Tree_FlySystem $currentFlyConf = null;
}