<?php declare(strict_types=1);

/**
 * class to hold RelyingParty (SP) config for oauth2 open id connect
 *
 * @package     SSO
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * class to hold RelyingParty data
 *
 * @package     SSO
 * @subpackage  Model
 */
class SSO_Model_OAuthOIdRPConfig extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'OAuthOIdRPConfig';

    public const FLD_REDIRECT_URLS = 'redirect_urls';
    public const FLD_SECRET = 'secret';
    public const FLD_SECRET_CCID = 'secret_ccid';
    public const FLD_IS_CONFIDENTIAL = 'is_confidential';
    public const FLD_OAUTH2_GRANTS = 'oauth2_grants';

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
        self::CREATE_MODULE => false,
        self::APP_NAME => SSO_Config::APP_NAME,
        self::MODEL_NAME => self::MODEL_NAME_PART,
        self::RECORD_NAME => 'OAuth2 Relying Party Config',
        self::RECORDS_NAME => 'OAuth2 Relying Party Configs', // ngettext('OAuth2 Relying Party Config', 'OAuth2 Relying Party Configs', n)

        self::JSON_EXPANDER             => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_OAUTH2_GRANTS
            ]
        ],

        self::FIELDS => [
            self::FLD_REDIRECT_URLS     => [
                self::TYPE                  => self::TYPE_JSON,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED
                ],
                self::LABEL                 => 'Redirect URLs', // _('Redirect URLs')
            ],
            // the secret is stored encrypted in the shared credential cache (Tinebase_Model_Converter_Password), the
            // record keeps only the reference - it is required on create, an update without a secret keeps it
            // (SSO_Controller_RelyingParty)
            self::FLD_SECRET            => [
                self::TYPE                  => self::TYPE_PASSWORD,
                self::CONFIG                => [
                    self::CREDENTIAL_CACHE      => 'shared',
                    self::REF_ID_FIELD          => self::FLD_SECRET_CCID,
                ],
                self::LENGTH                => 255,
                self::NULLABLE              => true,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                ],
                self::LABEL                 => 'Secret', // _('Secret')
                // _('Not shown: leave it empty to keep it, enter a new one to change it. The context menu reveals it.')
                self::DESCRIPTION           =>
                    'Not shown: leave it empty to keep it, enter a new one to change it. The context menu reveals it.',
            ],
            self::FLD_SECRET_CCID       => [
                self::TYPE                  => self::TYPE_STRING,
                self::DISABLED              => true,
                self::NULLABLE              => true,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                ],
            ],
            self::FLD_IS_CONFIDENTIAL   => [
                self::TYPE                  => self::TYPE_BOOLEAN,
                self::INPUT_FILTERS         => [
                    Tinebase_Record_Filter_NotSetDefault::class => true,
                ],
                self::LABEL                 => 'Confidential', // _('Confidential')
                self::DESCRIPTION           => 'Secret will only be validated for confidential relying parties', // _('Secret will only be validated for confidential relying parties')
            ],
            self::FLD_OAUTH2_GRANTS     => [
                self::TYPE                  => self::TYPE_RECORDS,
                self::VALIDATORS            => [
                    Zend_Filter_Input::DEFAULT_VALUE =>  [[Tinebase_Core::class, 'createInstance'], Tinebase_Record_RecordSet::class, SSO_Model_OAuthGrant::class, [
                        [SSO_Model_OAuthGrant::FLD_GRANT => SSO_Config::OAUTH2_GRANTS_AUTHORIZATION_CODE],
                    ]],
                    [Tinebase_Record_Validator_SubValidate::class],
                ],
                self::CONFIG                => [
                    self::APP_NAME                  => SSO_Config::APP_NAME,
                    self::MODEL_NAME                => SSO_Model_OAuthGrant::MODEL_NAME_PART,
                    self::STORAGE                   => self::TYPE_JSON,
                ],
                self::UI_CONFIG             => [
                    ''
                ],
            ],
        ]
    ];

    public function getSecret(): ?string
    {
        return $this->getPasswordFromProperty(self::FLD_SECRET);
    }
}
