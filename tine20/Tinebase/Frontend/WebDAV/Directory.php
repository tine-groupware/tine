<?php
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2010-2020 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 *
 */

/**
 * class to handle webdav requests for Tinebase
 *
 * @package     Tinebase
 */
class Tinebase_Frontend_WebDAV_Directory extends Tinebase_Frontend_WebDAV_Node implements Sabre\DAV\ICollection
{
    /**
    * webdav file class
    *
    * @var string
    */
    protected $_fileClass = 'Tinebase_Frontend_WebDAV_File';

    /**
     * webdav directory class
     *
     * @var string
     */
    protected $_directoryClass = 'Tinebase_Frontend_WebDAV_Directory';

    /**
     * return list of children
     * @return array list of children
     */
    public function getChildren()
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' path: ' . $this->_path);
        }

        $children = array();

        // Loop through the directory, and create objects for each node
        try {
            foreach (Tinebase_FileSystem::getInstance()->scanDir($this->_path) as $node) {
                if (Tinebase_Core::getUser()->hasGrant($node, Tinebase_Model_Grants::GRANT_READ) &&
                        Tinebase_Core::getUser()->hasGrant($node, Tinebase_Model_Grants::GRANT_SYNC) &&
                    ($node instanceof Tinebase_Model_Tree_Node && !$node->isHiddenByAvScan())) {
                    $children[] = $this->getChild($node->name);
                }
            }
        } catch (Tinebase_Exception_NotFound) {
            throw new Sabre\DAV\Exception\NotFound('path not found: ' . $this->_path);
        }

        return $children;
    }

    /**
     * get child by name
     *
     * @param  string $name
     * @throws Sabre\DAV\Exception\NotFound
     * @return Tinebase_Frontend_WebDAV_Directory|Tinebase_Frontend_WebDAV_File
     */
    public function getChild($name)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE))
            Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . ' path: ' . $this->_path . '/' . $name);

        // OwnCloud chunked file upload
        if ($_SERVER['HTTP_OC_CHUNKED'] ?? false) {
            $chunkInfo = [];
            if (static::getOwnCloudChunkInfo($name, $chunkInfo)) {
                $name = $chunkInfo['name'];
            }
        }

        Tinebase_Frontend_WebDAV_Node::checkForbiddenFile($name);

        try {
            $childNode = Tinebase_FileSystem::getInstance()->stat($this->_path . '/' . $name);
        } catch (Tinebase_Exception_NotFound) {
            throw new Sabre\DAV\Exception\NotFound('file not found: ' . $this->_path . '/' . $name);
        }
        if ($childNode->isHiddenByAvScan()) {
            throw new Sabre\DAV\Exception\NotFound('file not found: ' . $this->_path . '/' . $name);
        }

        if ($childNode->type == Tinebase_Model_Tree_FileObject::TYPE_FOLDER) {
            return new $this->_directoryClass($this->_path . '/' . $name);
        } else {
            return new $this->_fileClass($this->_path . '/' . $name);
        }
    }

    public function childExists($name)
    {
        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE))
            Tinebase_Core::getLogger()->trace(__METHOD__ . ' ' . __LINE__ . ' exists: ' . $this->_path . '/' . $name);

        Tinebase_Frontend_WebDAV_Node::checkForbiddenFile($name);

        return Tinebase_FileSystem::getInstance()->fileExists($this->_path . '/' . $name);
    }

    /**
     * Creates a new file in the directory
     *
     * @param string $name Name of the file
     * @param resource $data Initial payload, passed as a readable stream resource.
     * @throws Sabre\DAV\Exception\Forbidden
     * @throws Sabre\DAV\Exception\NotFound
     * @throws Sabre\DAV\Exception\InsufficientStorage
     * @throws Sabre\DAV\Exception
     * @return string
     */
    public function createFile($name, $data = null)
    {
        Tinebase_Frontend_WebDAV_Node::checkForbiddenFile($name);

        $pathRecord = Tinebase_Model_Tree_Node_Path::createFromStatPath($this->_path);
        if (!Tinebase_FileSystem::getInstance()->checkPathACL(
            $pathRecord,
            'add',
            true, false
        )) {
            throw new Sabre\DAV\Exception\Forbidden('Forbidden to create file: ' . $this->_path . '/' . $name);
        }

        $quotaChecked = false;
        $completeFile = null;
        $path = null;
        // OwnCloud chunked file upload
        try {
            if (isset($_SERVER['HTTP_OC_CHUNKED']) && is_resource($data)) {
                static::checkQuota($pathRecord->getNode());
                $quotaChecked = true;

                $name = rawurldecode(basename(ltrim(parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH), '/')));
                $completeFile = static::handleOwnCloudChunkedFileUpload($name, $data);

                if (!$completeFile instanceof Tinebase_Model_TempFile) {
                    return null;
                }

                $name = $completeFile->name;
                if (false === ($data = fopen($completeFile->path, 'r'))) {
                    throw new Sabre\DAV\Exception('fopen on temp file path failed ' . $completeFile->path);
                }
                $_SERVER['HTTP_OC_CHUNKED'] = false;
            }

            if ($this->childExists($name)) {
                return $this->getChild($name)->put($data);
            }

            if (!$quotaChecked) {
                static::checkQuota($pathRecord->getNode());
            }

            $path = $this->_path . '/' . $name;

            if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) {
                Tinebase_Core::getLogger()->trace(__METHOD__ . '::' . __LINE__ . ' PATH: ' . $path);
            }

            if (false === ($handle = Tinebase_FileSystem::getInstance()->fopen($path, 'x'))) {
                throw new Tinebase_Exception_Backend('Tinebase_FileSystem::fopen failed for path ' . $path);
            }

            if (is_resource($data)) {
                if (false === stream_copy_to_stream($data, $handle)) {
                    throw new Sabre\DAV\Exception('stream_copy_to_stream failed');
                }
            }

            Tinebase_FileSystem::getInstance()->queueAVScan(true);

            if (true !== Tinebase_FileSystem::getInstance()->fclose($handle)) {
                throw new Sabre\DAV\Exception('Tinebase_FileSystem::fclose failed for path ' . $path);
            }

            $etag = Tinebase_FileSystem::getInstance()->getETag($path);

        } catch (Exception $e) {
            if ($path) {
                Tinebase_FileSystem::getInstance()->unlink($path);
            }
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $e);
            }
            if ($e instanceof Tinebase_Exception_QuotaExceeded) {
                if (isset($_SERVER['HTTP_OC_CHUNKED']) && is_resource($data)) {
                    $chunkInfo = [];
                    $name = rawurldecode(basename(ltrim(parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH), '/')));
                    static::getOwnCloudChunkInfo($name, $chunkInfo);

                    if (isset($chunkInfo['name']) && isset($chunkInfo['tempId'])) {
                        $tempFileName = sha1(Tinebase_Core::getUser()->accountId . $chunkInfo['name'] . $chunkInfo['tempId']);
                        $uploadedChunks = Tinebase_TempFile::getInstance()->search(
                            new Tinebase_Model_TempFileFilter(array(
                                array('field' => 'name', 'operator' => 'equals', 'value' => $tempFileName)
                            )),
                            new Tinebase_Model_Pagination(array('sort' => 'type', 'dir' => 'ASC'))
                        );
                        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . 'chunked file with name : ' . $chunkInfo['name'] . ' exceeded quota, removing ' . count($uploadedChunks) . ' tempFiles');
                        }
                        foreach ($uploadedChunks as $tempFile) {
                            Tinebase_TempFile::getInstance()->deleteTempFile($tempFile);
                        }
                    }
                }
                throw new Sabre\DAV\Exception\InsufficientStorage($e->getMessage());
            } else if ($e instanceof Tinebase_Exception_NotFound) {
                throw new Sabre\DAV\Exception\NotFound($e->getMessage());
            } else {
                throw new Sabre\DAV\Exception($e->getMessage());
            }
        } finally {
            Tinebase_FileSystem::getInstance()->queueAVScan(false);

            if ($completeFile) {
                Tinebase_TempFile::getInstance()->deleteTempFile($completeFile);
            }
        }

        return '"' . $etag . '"';
    }

    /**
     * estimate content length and check quota
     *
     * @param Tinebase_Model_Tree_Node $node
     * @return void
     * @throws \Sabre\DAV\Exception\InsufficientStorage
     */
    static public function checkQuota(Tinebase_Model_Tree_Node $node): void
    {
        $length = 0;
        if (parent::$_CONTENT_LENGTH === false) {
            Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                . ' CONTENT_LENGTH header missing - cannot check quota before PUT!');
        } else {
            $length = parent::$_CONTENT_LENGTH;
        }
        if (($_SERVER['HTTP_OC_CHUNKED'] ?? false) && ($ocLen = $_SERVER['HTTP_OC_TOTAL_LENGTH'] ?? 0)
            && $ocLen > $length
        ) {
            $length = $ocLen;
        }
        if ($length > 0) {
            $quotas = Tinebase_FileSystem::getInstance()->getEffectiveAndLocalQuota($node);
            if ($quotas['effectiveQuota'] > 0 && $quotas['effectiveFree'] < $length) {
                throw new Tinebase_Exception_QuotaExceeded();
            }
        }
    }

    /**
     * Creates a new subdirectory
     *
     * @param string $name
     * @throws Sabre\DAV\Exception\Forbidden
     * @return void
     */
    public function createDirectory($name)
    {
        Tinebase_Frontend_WebDAV_Node::checkForbiddenFile($name);

        $pathRecord = Tinebase_Model_Tree_Node_Path::createFromStatPath($this->_path);
        if (! Tinebase_FileSystem::getInstance()->checkPathACL(
            $pathRecord,
            'add',
            true, false
        )) {
            throw new Sabre\DAV\Exception\Forbidden('Forbidden to create folder: ' . $name);
        }

        $path = $this->_path . '/' . $name;

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' create directory: ' . $path);

        $statpath = Tinebase_Model_Tree_Node_Path::createFromStatPath($path);
        if ($statpath->isDefaultACLsPath()) {
            Tinebase_FileSystem::getInstance()->createAclNode($path, $statpath->getDefaultAcls());
        } else {
            try {
                Tinebase_FileSystem::getInstance()->mkdir($path);
            } catch (Tinebase_Exception_Record_Validation $terv) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE))
                    Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $terv->getMessage());
                throw new Sabre\DAV\Exception\Forbidden('Forbidden to create directory: ' . $path);
            }  catch (Zend_Db_Statement_Exception $zdse) {
                if (Tinebase_Exception::isDbDuplicate($zdse)) {
                    throw new Sabre\DAV\Exception\Forbidden('Directory already exists: ' . $path);
                } else {
                    throw $zdse;
                }
            }
        }
    }

    /**
     * Deleted the current node
     *
     * @todo   use filesystem controller to delete directories recursive
     * @throws Sabre\DAV\Exception\Forbidden
     * @return void
     */
    public function delete()
    {
        $pathRecord = Tinebase_Model_Tree_Node_Path::createFromStatPath($this->_path);
        if (! Tinebase_FileSystem::getInstance()->checkPathACL(
            $pathRecord,
            'delete',
            true, false
        )) {
            throw new Sabre\DAV\Exception\Forbidden('Forbidden to delete directory: ' . $this->_path, Tinebase_Model_WebDavIssue::CODE_DELETE);
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' delete directory: ' . $this->_path);

        foreach ($this->getChildren() as $child) {
            try {
                $child->delete();
            } catch (Tinebase_Exception_NotFound $tenf) {
                if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE))
                    Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' ' . $tenf->getMessage());
            }
        }

        try {
            if (!Tinebase_FileSystem::getInstance()->rmdir($this->_path)) {
                throw new Sabre\DAV\Exception\Forbidden('Permission denied to delete node', Tinebase_Model_WebDavIssue::CODE_DELETE);
            }
        } catch (Tinebase_Exception_InvalidArgument $teia) {
            // directory not empty ...
            throw new Sabre\DAV\Exception\Forbidden($teia->getMessage());
        } catch (Tinebase_Exception_NotFound $tenf) {
            // directory not found ...
            throw new Sabre\DAV\Exception\NotFound($tenf->getMessage());
        }
    }

    public static function getOwnCloudChunkInfo(string $name, array &$chunkInfo): bool
    {
        return preg_match('/(?P<name>.*)-chunking-(?P<tempId>\d+)-(?P<totalCount>\d+)-(?P<chunkId>\d+)/', $name, $chunkInfo);
    }

    /**
     * handle chunked upload
     *
     * @param string $name Name of the file
     * @param resource $data payload, passed as a readable stream resource.
     * @throws \Sabre\DAV\Exception\BadRequest
     * @return boolean|Tinebase_Model_TempFile
     */
    public static function handleOwnCloudChunkedFileUpload($name, $data)
    {
        if (parent::$_CONTENT_LENGTH === false) {
            throw new \Sabre\DAV\Exception\BadRequest('CONTENT_LENGTH header missing!');
        }

        $chunkInfo = [];
        if (!static::getOwnCloudChunkInfo($name, $chunkInfo)) {
            throw new \Sabre\DAV\Exception\BadRequest('bad filename provided: ' . $name);
        }

        // copy chunk to temp file
        $path = Tinebase_TempFile::getTempPath();

        $tempfileHandle = fopen($path, "w");

        if (! $tempfileHandle) {
            throw new Tinebase_Exception_Backend('Could not open tempfile while uploading! ');
        }

        if (false === stream_copy_to_stream($data, $tempfileHandle)) {
            throw new Tinebase_Exception_Backend('stream_copy_to_stream failed');
        }

        $stat = fstat($tempfileHandle);

        if (parent::$_CONTENT_LENGTH != $stat['size']) {
            throw new \Sabre\DAV\Exception\BadRequest('uploaded part incomplete! expected size of: '
                . parent::$_CONTENT_LENGTH . ' got: ' . $stat['size']);
        }

        fclose($tempfileHandle);

        $tempFileName = sha1(Tinebase_Core::getUser()->accountId . $chunkInfo['name'] . $chunkInfo['tempId']);

        $number = $chunkInfo['chunkId'] + 1;
        $index = str_pad($number, strlen((string)$chunkInfo['totalCount']), '0', STR_PAD_LEFT);
        // TODO we should not abuse the type param for the index... why can't we add it to the filename?
        Tinebase_TempFile::getInstance()->createTempFile($path, $tempFileName, $index);

        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) {
            Tinebase_Core::getLogger()->trace(
                __METHOD__ . '::' . __LINE__ . ' path: ' . $path . ' name: ' . $tempFileName . ' index: '
                . $index . ' chunk info: ' . print_r($chunkInfo, true)
            );
        }

        // check if the client sent all chunks
        $uploadedChunks = Tinebase_TempFile::getInstance()->search(
            new Tinebase_Model_TempFileFilter(array(
                array('field' => 'name', 'operator' => 'equals', 'value' => $tempFileName)
            )),
            new Tinebase_Model_Pagination(array('sort' => 'type', 'dir' => 'ASC'))
        );

        if (Tinebase_Core::isLogLevel(Zend_Log::TRACE)) {
            Tinebase_Core::getLogger()->trace(
                __METHOD__ . '::' . __LINE__ . ' uploaded chunks: '
                . print_r($uploadedChunks->toArray(), true)
            );
        }

        if ($uploadedChunks->count() < $chunkInfo['totalCount']) {
            return false;
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            Tinebase_Core::getLogger()->debug(
                __METHOD__ . '::' . __LINE__ . ' Chunks: ' . print_r($uploadedChunks->path, true));
        }

        // combine all chunks to one file
        $joinedFile = Tinebase_TempFile::getInstance()->joinTempFiles($uploadedChunks, false);
        $joinedFile->name = $chunkInfo['name'];

        return $joinedFile;
    }

    public function getPath()
    {
        return $this->_path;
    }
}
