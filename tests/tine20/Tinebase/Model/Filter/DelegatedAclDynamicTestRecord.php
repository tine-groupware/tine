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

/**
 * test model delegating its acl to a dynamic record (contact or employee) - a record without holder has the acl of
 * its folder (container fallback)
 *
 * @property string $holder_model
 * @property string|Tinebase_Record_Interface $holder_id
 * @property string|Tinebase_Model_Container $container_id
 */
class Tinebase_Model_Filter_DelegatedAclDynamicTestRecord extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Filter_DelegatedAclDynamicTestRecord';
    public const TABLE_NAME = 'test_delegated_acl_dynamic';

    public const FLD_HOLDER_MODEL = 'holder_model';
    public const FLD_HOLDER_ID = 'holder_id';
    public const FLD_CONTAINER_ID = 'container_id';

    protected static $_modelConfiguration = [
        self::APP_NAME                  => Tinebase_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::DELEGATED_ACL_FIELD       => self::FLD_HOLDER_ID,
        self::CONTAINER_PROPERTY        => self::FLD_CONTAINER_ID,
        self::HAS_PERSONAL_CONTAINER    => false,
        self::CONTAINER_NAME            => 'Folder',
        self::CONTAINERS_NAME           => 'Folders',

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
        ],

        self::FIELDS                    => [
            self::FLD_HOLDER_MODEL          => [
                self::TYPE                      => self::TYPE_MODEL,
                self::CONFIG                    => [
                    self::AVAILABLE_MODELS          => [
                        Addressbook_Model_Contact::class,
                        HumanResources_Model_Employee::class,
                    ],
                ],
            ],
            self::FLD_HOLDER_ID             => [
                self::TYPE                      => self::TYPE_DYNAMIC_RECORD,
                self::LENGTH                    => 40,
                self::CONFIG                    => [
                    self::REF_MODEL_FIELD           => self::FLD_HOLDER_MODEL,
                    self::PERSISTENT                => Tinebase_Model_Converter_DynamicRecord::REFID,
                ],
            ],
            // the grants of the current user (Tinebase_Record_Expander::PROPERTY_CLASS_ACCOUNT_GRANTS)
            self::FLD_ACCOUNT_GRANTS        => [
                self::TYPE                      => self::TYPE_VIRTUAL,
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
