<?php
/**
 * Tine 2.0
 *
 * @package     Felamimail
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2009-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * 
 * @todo        this should extend Felamimail_Controller_Folder (like Felamimail_Controller_Cache_Message)
 */

/**
 * cache controller for Felamimail folders
 *
 * @package     Felamimail
 * @subpackage  Controller
 */
class Felamimail_Controller_Cache_Folder extends Tinebase_Controller_Abstract
{
    /**
     * seconds an update waits for the update of the same folder level by another process
     */
    public const UPDATE_LOCK_TIMEOUT = 30;

    /**
     * application name (is needed in checkRight())
     *
     * @var string
     */
    protected $_applicationName = 'Felamimail';
    
    /**
     * folder backend
     *
     * @var Felamimail_Backend_Folder
     */
    protected $_backend = NULL;

    protected string $_delimiter;

    /**
     * holds the instance of the singleton
     *
     * @var Felamimail_Controller_Cache_Folder
     */
    private static $_instance = NULL;
    
    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    private function __construct()
    {
        $this->_backend = new Felamimail_Backend_Folder();
    }
    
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
     * @return Felamimail_Controller_Cache_Folder
     */
    public static function getInstance() 
    {
        if (self::$_instance === NULL) {
            self::$_instance = new Felamimail_Controller_Cache_Folder();
        }
        
        return self::$_instance;
    }
    
    /***************************** public funcs *******************************/
    
    /**
     * get (sub) folder and create folders in db backend cache
     *
     * @param  mixed $_accountId
     * @param  string $_folderName global name
     * @param  boolean $_recursive 
     * @return Tinebase_Record_RecordSet of Felamimail_Model_Folder
     */
    public function update($_accountId, $_folderName = '', $_recursive = false)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . ' Updating folder cache of parent folder: ' . $_folderName);
        
        $account = ($_accountId instanceof Felamimail_Model_Account) ? $_accountId : Felamimail_Controller_Account::getInstance()->get($_accountId);
        $this->_delimiter = $account->delimiter ? $account->delimiter : Felamimail_Model_Account::DEFAULT_FOLDER_DELIMITER;

        // NOTE: two updates of the same folder level at the same time (e.g. the first folder requests of two clients of
        //       the user) both created the folders missing in the cache, and afterwards each one removed the folders of
        //       the other one (_removeFromCache() keeps only the ids of its own result). Folders like the INBOX were
        //       missing in the cache then - for good, as the folder search asks the IMAP server only for an empty
        //       level.
        $lock = $this->_acquireUpdateLock($account->getId(), (string) $_folderName);
        try {
            $folders = $this->_getFoldersFromIMAP($account, $_folderName);
            
            $result = $this->_getOrCreateFolders($folders, $account, $_folderName);
            
            $hasChildren = (empty($folders) || count($folders) > 0 && count($result) == 0) ? 0 : 1;
            $this->_updateHasChildren($_accountId, $_folderName, $hasChildren);
            
            if ($_recursive) {
                $this->_updateRecursive($account, $result);
            }
        } catch (Zend_Mail_Protocol_Exception $zmpe) {
            Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' IMAP Protocol Exception: ' . $zmpe->getMessage());
            $result = new Tinebase_Record_RecordSet('Felamimail_Model_Folder');
        } finally {
            $lock?->release();
        }
        
        return $result;
    }

    /**
     * the folders of a level from the cache - from the IMAP server if the level is not in the cache yet
     *
     * NOTE: reads the level with the lock of its update: while another process fills the level, the folders it didn't
     *       add yet (e.g. the INBOX) would be missing in the result
     *
     * @param string|Felamimail_Model_Account $_accountId
     * @param string $_folderName global name of the parent folder ('' for the root level)
     * @return Tinebase_Record_RecordSet of Felamimail_Model_Folder
     */
    public function getFolders($_accountId, string $_folderName = ''): Tinebase_Record_RecordSet
    {
        $accountId = $_accountId instanceof Felamimail_Model_Account ? $_accountId->getId() : $_accountId;
        $lock = $this->_acquireUpdateLock($accountId, $_folderName);
        try {
            $result = $this->_backend->search(new Felamimail_Model_FolderFilter([
                ['field' => 'parent',     'operator' => 'equals', 'value' => $_folderName],
                ['field' => 'account_id', 'operator' => 'equals', 'value' => $accountId],
            ]));
            if (count($result) == 0) {
                $result = $this->update($_accountId, $_folderName);
            }
        } finally {
            $lock?->release();
        }

        return $result;
    }

    /**
     * id of the lock of the cache update of a folder level
     *
     * @param string $_accountId
     * @param string $_folderName global name of the parent folder ('' for the root level)
     * @return string
     */
    public static function getUpdateLockId(string $_accountId, string $_folderName): string
    {
        return __CLASS__ . '::update#~#' . $_accountId . '#~#' . $_folderName;
    }

    /**
     * acquires the lock of the cache update of a folder level - waits while another process updates the same level
     *
     * @param string $_accountId
     * @param string $_folderName
     * @return Tinebase_Lock_Interface|null null if this process holds the lock already (an update of the same level
     *                                      within the update) or if the other process didn't finish in time
     */
    protected function _acquireUpdateLock(string $_accountId, string $_folderName): ?Tinebase_Lock_Interface
    {
        $lock = Tinebase_Core::getMultiServerLock(static::getUpdateLockId($_accountId, $_folderName));
        if ($lock->isLocked()) {
            return null;
        }

        $deadline = microtime(true) + static::UPDATE_LOCK_TIMEOUT;
        // NOTE: tryAcquire() returns false at once if another process holds the lock, its timeout doesn't wait for it
        while (! $lock->tryAcquire(0)) {
            if (microtime(true) >= $deadline) {
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__ . ' Another process still updates the'
                    . ' folder cache of "' . $_folderName . '" (account ' . $_accountId . ') after '
                    . static::UPDATE_LOCK_TIMEOUT . ' seconds - updating it without the lock');
                return null;
            }
            $this->_waitForUpdateLock();
        }

        return $lock;
    }

    /**
     * waits a moment for the lock of another process
     */
    protected function _waitForUpdateLock(): void
    {
        usleep(100000);
    }
    
    /**
     * get folders from imap
     * 
     * @param Felamimail_Model_Account $_account
     * @param string $_folderName
     * @return array
     */
    protected function _getFoldersFromIMAP(Felamimail_Model_Account $_account, $_folderName)
    {
        if (empty($_folderName)) {
            $folders = $this->_getRootFolders($_account);
        } else {
            $folders = $this->_getSubfolders($_account, $_folderName);
        }
        
        return $folders;
    }
    
    /**
     * get root folders and check account capabilities and system folders
     * 
     * @param Felamimail_Model_Account $_account
     * @return array of folders
     */
    protected function _getRootFolders(Felamimail_Model_Account $_account)
    {
        $imap = Felamimail_Backend_ImapFactory::factory($_account);
        
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . ' Get subfolders of root for account ' . $_account->getId());
        $result = $imap->getFolders('', '%');
        
        return $result;
    }
    
    /**
     * get subfolders
     * 
     * @param $_account
     * @param $_folderName
     * @return array of folders
     */
    protected function _getSubfolders(Felamimail_Model_Account $_account, $_folderName)
    {
        $result = array();
        
        try {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ 
                . ' trying to get subfolders of ' . $_folderName . $this->_delimiter);

            $imap = Felamimail_Backend_ImapFactory::factory($_account);
            $result = $imap->getFolders(Felamimail_Model_Folder::encodeFolderName($_folderName) . addslashes($this->_delimiter), '%');
            
            // remove folder if self
            if (in_array($_folderName, array_keys($result))) {
                unset($result[$_folderName]);
            }        
        } catch (Zend_Mail_Storage_Exception $zmse) {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ 
                . ' No subfolders of ' . $_folderName . ' found.');
        }
        
        return $result;
    }
    
    /**
     * update has children flag
     * 
     * @param string|Felamimail_Model_Account $_accountId
     * @param string $_folderName
     * @param boolean $_hasChildren
     */
    protected function _updateHasChildren($_accountId, $_folderName, $_hasChildren)
    {
        if (empty($_folderName)) {
            return;
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . ' checking parent folder of: ' . $_folderName);
        
        $parentFolder = Felamimail_Controller_Folder::getInstance()->getByBackendAndGlobalName($_accountId, $_folderName);
        if ($_hasChildren != $parentFolder->has_children) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ 
                . ' Update has_children = ' . $_hasChildren . ' for folder ' . $parentFolder->globalname);
            $parentFolder->has_children = $_hasChildren;
            $this->_updateFolderFields($parentFolder, ['has_children']);
        }
    }

    /**
     * update only the given fields of a folder in a short transaction
     *
     * - the folder row is read again with SELECT ... FOR UPDATE: the write lock is held from the start
     * - only the given fields are copied: concurrent changes of other fields (cache_*) are kept
     * - no write if no value changed
     *
     * @param Felamimail_Model_Folder $_folder
     * @param array $_fields
     * @return Felamimail_Model_Folder|null null if the folder is not in the cache anymore
     */
    protected function _updateFolderFields(Felamimail_Model_Folder $_folder, array $_fields): ?Felamimail_Model_Folder
    {
        $transaction = Tinebase_RAII::getTransactionManagerRAII();
        $selectForUpdate = Tinebase_Backend_Sql_SelectForUpdateHook::getRAII($this->_backend);

        try {
            /** @var Felamimail_Model_Folder $currentFolder */
            $currentFolder = $this->_backend->get($_folder->getId());
        } catch (Tinebase_Exception_NotFound) {
            // folder was removed from cache concurrently
            $transaction->release();
            return null;
        }
        unset($selectForUpdate);

        $changed = false;
        foreach ($_fields as $field) {
            if ($currentFolder->{$field} != $_folder->{$field}) {
                $currentFolder->{$field} = $_folder->{$field};
                $changed = true;
            }
        }

        if ($changed) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                    . ' Update folder ' . $currentFolder->globalname);
            }
            $currentFolder = $this->_backend->update($currentFolder);
        }

        $transaction->release();

        return $currentFolder;
    }
    
    /**
     * do recursive update
     * 
     * @param Felamimail_Model_Account $_account
     * @param Tinebase_Record_RecordSet $_folderResult
     */
    protected function _updateRecursive(Felamimail_Model_Account $_account, Tinebase_Record_RecordSet $_folderResult)
    {
        foreach ($_folderResult as $folder) {
            if ($folder->has_children) {
                $this->update($_account, $folder->globalname, TRUE);
            } else {
                $this->_removeFromCache($_account, $folder->globalname);
            }
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' about to update folder ' . $folder->globalname);
            // $folder was read before the (slow) recursion -> only write the fields that come from IMAP
            $this->_updateFolderFields($folder, [
                'is_selectable',
                'supports_condstore',
                'imap_status',
                'has_children',
                'parent',
            ]);
        }
    }
    
    /**
     * delete folder(s) from cache
     * 
     * @param string|array $_id
     */
    public function delete($_id)
    {
        $this->_backend->delete($_id);
    }
    
    /**
     * get folder status/values from imap server and update folder cache record in database
     * 
     * @param Felamimail_Model_Folder $_folder
     * @param Felamimail_Backend_Imap|boolean $_imap
     * @return Felamimail_Model_Folder
     */
    public function getIMAPFolderCounter(Felamimail_Model_Folder $_folder)
    {
        $folder = ($_folder instanceof Felamimail_Model_Folder) ? $_folder : Felamimail_Controller_Folder::getInstance()->get($_folder);
        
        $imap = Felamimail_Backend_ImapFactory::factory($folder->account_id);
        
        // get folder values / status from imap server
        $counter = $imap->examineFolder(Felamimail_Model_Folder::encodeFolderName($folder->globalname));
        
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ .  ' ' . print_r($counter, TRUE));
        
        // check validity
        $folder->cache_uidvalidity = $folder->imap_uidvalidity;
        $folder->imap_uidvalidity  = $counter['uidvalidity'];
        $folder->imap_totalcount   = $counter['exists'];
        $folder->imap_status       = Felamimail_Model_Folder::IMAP_STATUS_OK;
        $folder->imap_timestamp    = Tinebase_DateTime::now();
        
        return $folder;
    }
    
    /**
     * get folder cache counts from database
     * 
     * @param Felamimail_Model_Folder $_folder
     * @param Felamimail_Backend_Imap|boolean $_imap
     * @return array  counters of totcal count and unread count
     */
    public function getCacheFolderCounter(Felamimail_Model_Folder $_folder)
    {
        $result = $this->_backend->getFolderCounter($_folder);
        
        return $result;
    }
    
    /**
     * clear all folders of account
     * 
     * @param mixed $_accountId
     */
    public function clear($_accountId)
    {
        $account = ($_accountId instanceof Felamimail_Model_Account) ? $_accountId : Felamimail_Controller_Account::getInstance()->get($_accountId);
        
        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Clearing folder cache of account ' . $account->name);
        
        $this->_removeFromCache($account);
    }
    
    /***************************** protected funcs *******************************/
    
    /**
     * create new folders or get existing folders from db and return record set
     *
     * @param array $_folders
     * @param Felamimail_Model_Account $_account
     * @param string $_parentFolder
     * @return Tinebase_Record_RecordSet of Felamimail_Model_Folder
     * 
     * @todo    move delete sync to extra function
     */
    protected function _getOrCreateFolders(array $_folders, $_account, $_parentFolder)
    {
        $parentFolder = ($_parentFolder !== NULL) ? $_parentFolder : '';
        $result = new Tinebase_Record_RecordSet('Felamimail_Model_Folder');
        $systemFolders = Felamimail_Controller_Folder::getInstance()->getSystemFolders($_account);
        
        // get configured account standard folders here
        if (strtolower($_account->sent_folder) != $systemFolders[2]) {
            $systemFolders[2] = strtolower($_account->sent_folder);
        }
        if (strtolower($_account->trash_folder) != $systemFolders[5]) {
            $systemFolders[5] = strtolower($_account->trash_folder);
        }
        
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . ' ' . print_r($_folders, TRUE));
        
        // do some mapping and save folder in db (if it doesn't exist
        foreach ($_folders as $folderData) {
            try {
                $folderData['localName'] = Felamimail_Model_Folder::decodeFolderName($folderData['localName']);
                $folderData['globalName'] = Felamimail_Model_Folder::decodeFolderName($folderData['globalName']);
                
                $isSelectable      = $this->_isSelectable($folderData, $_account);
                
                $folder = Felamimail_Controller_Folder::getInstance()->getByBackendAndGlobalName($_account->getId(), $folderData['globalName']);
                
                $folder->is_selectable      = $isSelectable;
                $folder->supports_condstore = Felamimail_Controller_Folder::getInstance()->supportsCondStore($folder, $_account);
                $folder->imap_status        = Felamimail_Model_Folder::IMAP_STATUS_OK;
                $folder->has_children       = ($folderData['hasChildren'] == '1');
                $folder->parent             = $parentFolder;
                
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Update cached folder ' . $folderData['globalName']);
                
            } catch (Tinebase_Exception_NotFound $tenf) {
                // create new folder
                if (empty($folderData['localName'])) {
                    // skip
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Do not add folder ' . $folderData['globalName'] 
                        . '. Localname is empty.');
                    continue;
                    
                } else {
                    $delimiter = (strlen((string)$folderData['delimiter']) === 1) ? $folderData['delimiter'] : '';
                    
                    $folder = new Felamimail_Model_Folder(array(
                        'localname'          => $folderData['localName'],
                        'globalname'         => $folderData['globalName'],
                        'is_selectable'      => $isSelectable,
                        'supports_condstore' => Felamimail_Controller_Folder::getInstance()->supportsCondStore(
                            $folderData['globalName'], $_account),
                        'has_children'       => ($folderData['hasChildren'] == '1'),
                        'account_id'         => $_account->getId(),
                        'imap_timestamp'     => Tinebase_DateTime::now(),
                        'imap_status'        => Felamimail_Model_Folder::IMAP_STATUS_OK,
                        'user_id'            => Tinebase_Core::getUser()->getId(),
                        'parent'             => $parentFolder,
                        'system_folder'      => in_array(strtolower((string)$folderData['localName']), $systemFolders),
                        'delimiter'          => $delimiter,
                    ));
                    
                    // update delimiter setting of account
                    if ($folder->delimiter && $folder->delimiter !== $_account->delimiter && $folder->localname === 'INBOX') {
                        $_account->delimiter = $folder->delimiter;
                        $_account = Felamimail_Controller_Account::getInstance()->update($_account);
                    }
                    
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Adding new folder ' . $folderData['globalName'] . ' to cache.');
                    if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . print_r($folder->toArray(), true));
                    
                    $folder = $this->_backend->create($folder);
                }
            }
            
            $result->addRecord($folder);
        }
        
        if (count($_folders) > 0) {
            $this->_removeFromCache($_account, $parentFolder, $result->getArrayOfIds());
        }
        
        return $result;
    }
    
    /**
     * check if folder is selectable: try to select folder on imap server if isSelectable is false/not set
     * - courier imap servers subfolder have isSelectable = 0 but they still can be selected 
     *   @see http://www.tine20.org/bugtracker/view.php?id=2736
     * 
     * @param array $_folderData
     * @param Felamimail_Model_Account $_account
     * @return boolean
     */
    protected function _isSelectable($_folderData, $_account)
    {
        $result = TRUE;
        
        if (! $_folderData['isSelectable'] == '1') {
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
                __METHOD__ . '::' . __LINE__ . ' Folder ' . $_folderData['globalName'] . ' is not selectable.');
            
            $imap = Felamimail_Backend_ImapFactory::factory($_account);
            
            try {
                $folderData = $imap->examineFolder(Felamimail_Model_Folder::encodeFolderName($_folderData['globalName']));
            } catch (Zend_Mail_Storage_Exception $zmse) {
                if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(
                    __METHOD__ . '::' . __LINE__ . ' Could not select folder. Skipping it.');
                $result = FALSE;
            }
        }
        
        return $result;
    }
    
    /**
     * remove folders from cache that no longer exist on the imap server
     * 
     * @param Felamimail_Model_Account $_account
     * @param string $_parentFolder
     * @param array $_imapFolderIds if empty, remove all found cached folders
     */
    protected function _removeFromCache(Felamimail_Model_Account $_account, $_parentFolder = NULL, $_imapFolderIds = array())
    {
        $filterData = array(array('field' => 'account_id',  'operator' => 'equals', 'value' => $_account->getId()));
        if ($_parentFolder !== NULL) {
            $filterData[] = array('field' => 'parent',      'operator' => 'equals', 'value' => $_parentFolder);
        } 
        $filter = new Felamimail_Model_FolderFilter($filterData);
        $cachedFolderIds = $this->_backend->search($filter, NULL, TRUE);
        if (count($cachedFolderIds) > count($_imapFolderIds)) {
            // remove folders from cache
            $idsToRemove = array_diff($cachedFolderIds, $_imapFolderIds);
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ 
                . ' Removing ' . count($idsToRemove) . ' folders from cache.');
            $this->delete($idsToRemove);
        }
    }
    
    /**
     * check if folder cache is updating atm
     * 
     * @param Felamimail_Model_Folder $_folder
     * @param boolean $_lockFolder
     * @return boolean
     * 
     * @todo we should check the time of the last update to dynamically decide if process could have died
     */
    public function updateAllowed(Felamimail_Model_Folder $_folder, $_lockFolder = TRUE)
    {
        // if cache status is CACHE_STATUS_UPDATING and timestamp is less than 5 minutes ago, don't update
        if ($_folder->cache_status == Felamimail_Model_Folder::CACHE_STATUS_UPDATING &&
            (
                is_object($_folder->cache_timestamp) 
                && $_folder->cache_timestamp instanceof Tinebase_DateTime 
                && $_folder->cache_timestamp->compare(Tinebase_DateTime::now()->subMinute(5)) == 1
            )
        ) {
            return false;
        }

        try {
            $result = ($_lockFolder) ? $this->_backend->lockFolder($_folder) : TRUE;
        } catch (Zend_Db_Statement_Exception $zdse) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                . ' Could not lock folder: ' . $zdse->getMessage());
            return false;
        }
        
        return $result;
    }
    
}
