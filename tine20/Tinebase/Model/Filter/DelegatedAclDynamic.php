<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Filter
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use Tinebase_ModelConfiguration_Const as TMCC;

/**
 * acl filter for models delegating their acl to a dynamic record field (refModelField + refId)
 *
 * the delegate model differs per record, so the acl of each available model is applied by its own controller
 * (search with only ids for the action), including its own logic (rights, own data, default filters, ...) and its
 * own required grants for the action:
 *
 * (<refModelField> = 'A' AND <field> IN (<ids of A the controller of A returns>)) OR (<refModelField> = 'B' AND ...)
 *
 * A model with container fallback (Tinebase_ModelConfiguration::hasDelegateAclContainerFallback()) also gets its
 * records without delegate in a container with the required grants:
 *
 * ... OR (<container> IN (<containers with the required grants>) AND <field> is empty)
 *
 * The filter works on the table of the model (option tablename, e.g. the joined table of a nested delegation, see
 * Tinebase_Model_Filter_DelegatedAcl).
 *
 * @package     Tinebase
 * @subpackage  Filter
 */
class Tinebase_Model_Filter_DelegatedAclDynamic extends Tinebase_Model_Filter_Abstract implements
    Tinebase_Model_Filter_AclFilter
{
    protected $_operators = [
        'equals',
    ];

    protected ?array $_requiredGrants = null;
    protected ?string $_aclAction = null;

    /**
     * the grants are defined by the controllers of the delegate models, we only need to know if acl is required
     */
    public function setRequiredGrants(array $_grants)
    {
        $this->_requiredGrants = $_grants;
    }

    /**
     * the action (get|update|export|sync) the controllers of the delegate models apply their acl for
     */
    public function setAclAction(string $_action): void
    {
        $this->_aclAction = $_action;
    }

    public function appendFilterSql($_select, $_backend)
    {
        if (empty($this->_requiredGrants)) {
            return;
        }
        if (null === $this->_aclAction) {
            throw new Tinebase_Exception_Backend('acl action needs to be set');
        }

        /** @var Tinebase_Record_Interface $model */
        $model = $this->_options['modelName'];
        $mc = $model::getConfiguration();
        $refModelField = $mc->getFields()[$this->_field][TMCC::CONFIG][TMCC::REF_MODEL_FIELD];
        $db = $_backend->getAdapter();
        $tableName = $this->_options['tablename'] ?? $_backend->getTableName();
        $quotedRefModelField = $db->quoteIdentifier($tableName . '.' . $refModelField);
        $quotedField = $this->_getQuotedFieldName($_backend);

        $conditions = [];
        foreach ($mc->getDelegateAclAvailableModels() as $refModel) {
            /** @var Tinebase_Controller_Record_Abstract $ctrl */
            $ctrl = Tinebase_Core::getApplicationInstance($refModel, '', true);
            $ids = $ctrl->search(_onlyIds: true, _action: $this->_aclAction);
            if (empty($ids)) {
                continue;
            }

            $conditions[] = '(' . $db->quoteInto($quotedRefModelField . ' = ?', $refModel) . ' AND ' .
                $db->quoteInto($quotedField . ' IN (?)', $ids) . ')';
        }
        if ($mc->hasDelegateAclContainerFallback()) {
            $condition = $this->_getContainerCondition(
                $db,
                $model,
                $tableName . '.' . $mc->getContainerProperty(),
                $quotedField
            );
            if (null !== $condition) {
                $conditions[] = $condition;
            }
        }

        $_select->where(empty($conditions) ? '1 = 0' : '(' . implode(' OR ', $conditions) . ')');
    }

    /**
     * records without delegate in a container with the required grants (container fallback), null: no container
     */
    protected function _getContainerCondition(
        Zend_Db_Adapter_Abstract $db,
        string $model,
        string $containerField,
        string $quotedField
    ): ?string {
        $user = Tinebase_Core::getUser();
        if (!$user instanceof Tinebase_Model_User) {
            return null;
        }
        $containerIds = Tinebase_Container::getInstance()->getContainerByACL(
            $user,
            $model,
            $this->_requiredGrants,
            true
        );
        if (empty($containerIds)) {
            return null;
        }
        return '(' . $db->quoteInto($db->quoteIdentifier($containerField) . ' IN (?)', $containerIds) . ' AND (' .
            $quotedField . ' IS NULL OR ' . $quotedField . " = ''))";
    }

    protected function _setOptions(array $_options)
    {
        parent::_setOptions($_options);
        if (!isset($this->_options['modelName'])) {
            throw new Tinebase_Exception_Backend('modelName options is required');
        }
        if (isset($this->_options['aclAction'])) {
            $this->_aclAction = $this->_options['aclAction'];
        }
    }
}
