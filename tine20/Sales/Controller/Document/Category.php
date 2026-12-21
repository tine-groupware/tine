<?php declare(strict_types=1);

/**
 * Category controller for Sale Documents
 *
 * @package     Sales
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2023 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * Address controller for Sale Documents
 *
 * @package     Sales
 * @subpackage  Controller
 */
class Sales_Controller_Document_Category extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Sales_Controller_Document_Category> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Sales_Config::APP_NAME;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql_Abstract::MODEL_NAME => Sales_Model_Document_Category::class,
            Tinebase_Backend_Sql_Abstract::TABLE_NAME => Sales_Model_Document_Category::TABLE_NAME,
            Tinebase_Backend_Sql_Abstract::MODLOG_ACTIVE => true,
        ]);
        $this->_modelName = Sales_Model_Document_Category::class;
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
    }

    /**
     * the division of a category in use can't be changed: the documents keep the debitor of the old division, they
     *   couldn't be saved anymore
     *
     * @param Sales_Model_Document_Category $_record
     * @param Sales_Model_Document_Category $_oldRecord
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);

        $divisionChanged = $_record->getIdFromProperty(Sales_Model_Document_Category::FLD_DIVISION_ID) !==
            $_oldRecord->getIdFromProperty(Sales_Model_Document_Category::FLD_DIVISION_ID);
        if ($divisionChanged && ($count = $this->_countDocuments($_record->getId())) > 0) {
            $translate = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME);
            throw new Tinebase_Exception_SystemGeneric(sprintf(
                $translate->_('The division of the category "%1$s" can\'t be changed as documents use it (%2$d): please create a new category for the other division.'),
                $_oldRecord->{Sales_Model_Document_Category::FLD_NAME},
                $count
            ));
        }
    }

    /**
     * the documents of all types (also those the user may not see) with the category
     */
    protected function _countDocuments(string $categoryId): int
    {
        $count = 0;
        $models = array_merge(
            Sales_Controller_Document_Abstract::getDocumentModels(),
            [Sales_Model_Document_Credit::class]
        );
        foreach ($models as $model) {
            if (!$model::getConfiguration()->hasField(Sales_Model_Document_Abstract::FLD_DOCUMENT_CATEGORY)) {
                continue;
            }
            /** @var Tinebase_Controller_Record_Abstract $ctrl */
            $ctrl = Tinebase_Core::getApplicationInstance($model);
            $oldAclCheck = $ctrl->doContainerACLChecks(false);
            try {
                $count += $ctrl->searchCount(Tinebase_Model_Filter_FilterGroup::getFilterForModel($model, [
                    ['field' => Sales_Model_Document_Abstract::FLD_DOCUMENT_CATEGORY, 'operator' => 'equals',
                        'value' => $categoryId],
                ]));
            } finally {
                $ctrl->doContainerACLChecks($oldAclCheck);
            }
        }
        return $count;
    }
}
