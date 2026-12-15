<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the grants of file system nodes (tree_node_acl): a node takes the grants of its acl_node - itself or the nearest
 * folder above with own grants (inherited)
 *
 * Not here (rules, R5): the owner of a personal folder, the admin right of the application on /shared.
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Provider_Node extends Tinebase_Acl_Provenance_Provider_RecordGrants
{
    public const OBJECT_TYPE = 'node';

    public function __construct()
    {
        parent::__construct(self::OBJECT_TYPE, Tinebase_Tree_NodeGrants::class, 'tree_node_acl');
    }

    /**
     * the recipients of the grants of the node - stored at its acl_node
     */
    public function forObject(string $objectType, string $objectId): array
    {
        $fs = Tinebase_FileSystem::getInstance();
        $node = $fs->get($objectId);
        if (empty($node->acl_node)) {
            return [];
        }
        $inheritedFrom = null;
        if ($node->acl_node !== $node->getId()) {
            $aclNode = $fs->get($node->acl_node);
            $inheritedFrom = ['type' => self::OBJECT_TYPE, 'id' => (string)$aclNode->getId(),
                'name' => $this->_getNodePath($aclNode)];
        }

        $result = $this->_forAclRecord((string)$node->acl_node, $inheritedFrom, $this->_getNodeObject($node));
        if (!empty($node->pin_protected_node)) {
            foreach ($result as $permission) {
                // Tinebase_FileSystem::hasGrant() is false until the area lock (PIN) is unlocked in the session
                $permission->addCondition('area_lock', 'The node is protected by an area lock (PIN)', false);
            }
        }
        return $result;
    }

    protected function _getObjects(array $recordIds): array
    {
        $objects = [];
        foreach ($recordIds as $id) {
            try {
                $node = Tinebase_FileSystem::getInstance()->get($id);
            } catch (Tinebase_Exception_NotFound) {
                continue;
            }
            $objects[$id] = $this->_getNodeObject($node);
        }
        return $objects;
    }

    protected function _getNodeObject(Tinebase_Model_Tree_Node $node): array
    {
        return [
            'type'  => self::OBJECT_TYPE,
            'id'    => (string)$node->getId(),
            'name'  => $this->_getNodePath($node),
            'model' => Tinebase_Model_Tree_Node::class,
        ];
    }

    protected function _getNodePath(Tinebase_Model_Tree_Node $node): string
    {
        try {
            return Tinebase_FileSystem::getInstance()->getPathOfNode($node, true);
        } catch (Exception) {
            return (string)$node->name;
        }
    }
}
