<?php declare(strict_types=1);

/**
 * class to hold RelyingParty data
 *
 * @package     SSO
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2021-2023 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * class to hold RelyingParty data
 *
 * @package     SSO
 * @subpackage  Model
 */
class SSO_Model_RelyingParty extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'RelyingParty';
    public const TABLE_NAME = 'sso_relying_party';

    public const FLD_CONFIG = 'config';
    public const FLD_CONFIG_CLASS = 'config_class';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_LABEL = 'label';
    public const FLD_LOGO_DARK = 'logo_dark';
    public const FLD_LOGO_LIGHT = 'logo_light';
    public const FLD_NAME = 'name';
    public const FLD_ACCESS_TOKEN_TTL = 'access_token_ttl';

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION => 5,
        self::RECORD_NAME => 'Relying Party',
        self::RECORDS_NAME => 'Relying Parties', // ngettext('Relying Party', 'Relying Parties', n)
        self::TITLE_PROPERTY => self::FLD_NAME,
        self::MODLOG_ACTIVE => true,
        self::HAS_DELETED_TIME_UNIQUE => true,
        self::EXPOSE_JSON_API => true,

        self::CREATE_MODULE => false,
        self::APP_NAME => SSO_Config::APP_NAME,
        self::MODEL_NAME => self::MODEL_NAME_PART,

        self::TABLE => [
            self::NAME => self::TABLE_NAME,
            self::UNIQUE_CONSTRAINTS => [
                'name' => [
                    self::COLUMNS => ['name', 'deleted_time']
                ]
            ]
        ],

        self::FIELDS => [
            self::FLD_NAME              => [
                self::TYPE                  => self::TYPE_STRING,
                self::LENGTH                => 255,
                self::QUERY_FILTER          => true,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED
                ],
                self::LABEL                 => 'Name', // _('Name')
            ],
            self::FLD_LABEL             => [
                self::TYPE                  => self::TYPE_STRING,
                self::LENGTH                => 255,
                self::QUERY_FILTER          => true,
                self::NULLABLE              => true,
                self::LABEL                 => 'Label', // _('Label')
            ],
            self::FLD_DESCRIPTION       => [
                self::TYPE                  => self::TYPE_TEXT,
                self::QUERY_FILTER          => true,
                self::NULLABLE              => true,
                self::LABEL                 => 'Description', // _('Description')
            ],
            self::FLD_LOGO_DARK         => [
                self::TYPE                  => self::TYPE_BLOB,
                self::NULLABLE              => true,
                self::LABEL                 => 'Logo Dark', // _('Logo Dark')
            ],
            self::FLD_LOGO_LIGHT              => [
                self::TYPE                  => self::TYPE_BLOB,
                self::NULLABLE              => true,
                self::LABEL                 => 'Logo', // _('Logo')
            ],
            self::FLD_CONFIG_CLASS      => [
                self::LABEL                 => 'Specific Type', // _('Specific Type')
                self::TYPE                  => self::TYPE_MODEL,
                self::FILTER_DEFINITION     => [self::FILTER => Tinebase_Model_Filter_Text::class],
                self::CONFIG                => [
                    self::AVAILABLE_MODELS      => [
                        SSO_Model_OAuthOIdRPConfig::class,
                        SSO_Model_Saml2RPConfig::class,
                    ],
                ],
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                    [Zend_Validate_InArray::class, [
                        SSO_Model_OAuthOIdRPConfig::class,
                        SSO_Model_Saml2RPConfig::class,
                    ]],
                ],
            ],
            self::FLD_CONFIG            => [
                self::LABEL                 => 'Specific Configuration', // _('Specific Configuration')
                self::TYPE                  => self::TYPE_DYNAMIC_RECORD,
                self::CONFIG                => [
                    self::REF_MODEL_FIELD       => self::FLD_CONFIG_CLASS,
                    self::PERSISTENT            => true,
                ],
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                    [Tinebase_Record_Validator_SubValidate::class],
                ],
            ],
            self::FLD_ACCESS_TOKEN_TTL  => [
                self::TYPE                  => self::TYPE_INTEGER,
                self::SPECIAL_TYPE          => self::SPECIAL_TYPE_MINUTES,
                self::NULLABLE              => true,
                self::LABEL                 => 'Access Token TTL',
            ],
        ]
    ];

    public function validateSecret(string $secret): bool
    {
        // TODO fixme this is OAuth and should be moved to oauth config class
        $config = $this->{self::FLD_CONFIG};
        if (! $config instanceof SSO_Model_OAuthOIdRPConfig || '' === $secret) {
            return false;
        }
        $rpSecret = $config->getSecret();
        return is_string($rpSecret) && '' !== $rpSecret && hash_equals($rpSecret, $secret);
    }
}
