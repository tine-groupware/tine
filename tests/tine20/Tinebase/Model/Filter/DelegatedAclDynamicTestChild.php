<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Filter
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.wulff@metaways.de>
 */

declare(strict_types=1);

/**
 * test model delegating its acl to a record of Tinebase_Model_Filter_DelegatedAclDynamicTestRecord, which delegates
 * its acl to a dynamic record (nested delegation)
 *
 * @property string|Tinebase_Model_Filter_DelegatedAclDynamicTestRecord $record_id
 * @property string $name
 */
class Tinebase_Model_Filter_DelegatedAclDynamicTestChild extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Filter_DelegatedAclDynamicTestChild';
    public const TABLE_NAME = 'test_delegated_acl_dynamic_child';

    public const FLD_RECORD_ID = 'record_id';
    public const FLD_NAME = 'name';

    protected static $_modelConfiguration = [
        self::APP_NAME                  => Tinebase_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::DELEGATED_ACL_FIELD       => self::FLD_RECORD_ID,

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
        ],

        self::FIELDS                    => [
            self::FLD_RECORD_ID             => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::CONFIG                    => [
                    self::APP_NAME                  => Tinebase_Config::APP_NAME,
                    self::MODEL_NAME                =>
                        Tinebase_Model_Filter_DelegatedAclDynamicTestRecord::MODEL_NAME_PART,
                ],
            ],
            self::FLD_NAME                  => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
            ],
        ],
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;
}
