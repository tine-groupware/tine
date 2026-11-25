<?php
/**
 * Tine 2.0
 *
 * @package     HumanResources
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 * @copyright   Copyright (c) 2012-2019 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */


/**
 * working time schema
 *
 * @package     HumanResources
 * @subpackage  Model
 *
 * @property Tinebase_Record_RecordSet      blpipe
 */
class HumanResources_Model_WorkingTimeScheme extends Tinebase_Record_NewAbstract
{
    const MY_VERSION = 4;
    const MODEL_NAME_PART = 'WorkingTimeScheme';

    public const TABLE_NAME = 'humanresources_workingtime';

    const TYPES_TEMPLATE = 'template';
    const TYPES_INDIVIDUAL = 'individual';
    const TYPES_SHARED = 'shared';

    const FLDS_TITLE = 'title';
    const FLDS_TYPE = 'type';
    const FLDS_JSON = 'json';
    const FLDS_BLPIPE = 'blpipe';
    const FLDS_VERSIONS = 'versions';
    const FLDS_CHANGEABLE_FROM = 'changeable_from';

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = NULL;

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = array(
        self::VERSION               => self::MY_VERSION,
        self::RECORD_NAME           => 'Working time scheme', // gettext('GENDER_Working time scheme')
        self::RECORDS_NAME          => 'Working time schemes', // ngettext('Working time scheme', 'Working time schemes', n)
        self::MODLOG_ACTIVE         => TRUE,
        self::IS_DEPENDENT          => TRUE,
        self::TITLE_PROPERTY        => '{{ title }} ({{ type }})',
        self::DEFAULT_SORT_INFO     => [self::FIELD => self::FLDS_TITLE],
        self::APP_NAME              => HumanResources_Config::APP_NAME,
        self::MODEL_NAME            => self::MODEL_NAME_PART,
        self::EXPOSE_JSON_API       => true,
        self::JSON_EXPANDER         => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLDS_VERSIONS         => [],
            ],
        ],

        self::TABLE                 => [
            self::NAME                  => self::TABLE_NAME,
        ],


        self::FIELDS                => [
            self::FLDS_TITLE            => [
                self::TYPE                  => self::TYPE_STRING,
                self::LABEL                 => 'Title', // _('Title')
                self::QUERY_FILTER          => true,
                self::LENGTH                => 255,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLDS_TYPE             => [
                self::TYPE                  => self::TYPE_STRING,
                self::LABEL                 => 'Type', // _('Type')
                self::LENGTH                => 40,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY      => false,
                    Zend_Filter_Input::DEFAULT_VALUE    => self::TYPES_TEMPLATE,
                    [Zend_Validate_InArray::class, [self::TYPES_INDIVIDUAL, self::TYPES_TEMPLATE, self::TYPES_SHARED]],
                ],
                self::DEFAULT_VAL           => self::TYPES_TEMPLATE,
            ],
            self::FLDS_JSON             => [
                self::TYPE                  => self::TYPE_JSON,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY      => false,
                    Zend_Filter_Input::DEFAULT_VALUE    => [['days' => [0,0,0,0,0,0,0]]],
                    Tinebase_Record_Validator_Json::class,
                ],
            ],
            self::FLDS_BLPIPE           => [
                self::TYPE                  => self::TYPE_RECORDS,
                self::NULLABLE              => true,
                self::CONFIG                => [
                    self::APP_NAME              => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME            => HumanResources_Model_BLDailyWTReport_Config::MODEL_NAME_PART,
                    self::STORAGE               => self::TYPE_JSON,
                ],
            ],
            self::FLDS_VERSIONS         => [
                self::TYPE                  => self::TYPE_RECORDS,
                self::LABEL                 => 'Versions', // _('Versions')
                self::CONFIG                => [
                    self::APP_NAME              => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME            => HumanResources_Model_WorkingTimeSchemeVersion::MODEL_NAME_PART,
                    self::REF_ID_FIELD          => HumanResources_Model_WorkingTimeSchemeVersion::FLD_WORKING_TIME_SCHEME_ID,
                    self::DEPENDENT_RECORDS     => true,
                    self::PAGING                => [
                        'sort' => HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM,
                        'dir' => 'ASC',
                    ],
                ],
            ],
            // the data can be changed (with a version) from this date on, null: no restriction - resolved for single
            // records only, see HumanResources_Convert_WorkingTimeScheme_Json
            self::FLDS_CHANGEABLE_FROM  => [
                self::TYPE                  => self::TYPE_VIRTUAL,
                self::CONFIG                => [
                    self::TYPE                  => self::TYPE_DATE,
                ],
            ],
        ]
    );

    /**
     * returns the working time scheme as valid at the given date: the data of the last version valid from this date
     * on, or the data of the scheme itself if there is no such version
     *
     * @param Tinebase_DateTime $date
     * @return HumanResources_Model_WorkingTimeScheme
     */
    public function getVersionAt(Tinebase_DateTime $date): HumanResources_Model_WorkingTimeScheme
    {
        $version = $this->getVersionRecordAt($date);
        if (null === $version) {
            return $this;
        }

        $wts = clone $this;
        $wts->{self::FLDS_JSON} = $version->{self::FLDS_JSON};
        $wts->{self::FLDS_BLPIPE} = $version->{self::FLDS_BLPIPE};
        return $wts;
    }

    /**
     * @param Tinebase_DateTime $date
     * @return HumanResources_Model_WorkingTimeSchemeVersion|null the version valid at the given date
     */
    public function getVersionRecordAt(Tinebase_DateTime $date): ?HumanResources_Model_WorkingTimeSchemeVersion
    {
        $date = $date->getClone();
        $date->hasTime(false);
        $result = null;
        /** @var HumanResources_Model_WorkingTimeSchemeVersion $version */
        foreach ($this->getVersions() as $version) {
            $validFrom = $version->{HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM};
            $isLater = null === $result ||
                $validFrom->isLater($result->{HumanResources_Model_WorkingTimeSchemeVersion::FLD_VALID_FROM});
            if ($validFrom->isEarlierOrEquals($date) && $isLater) {
                $result = $version;
            }
        }
        return $result;
    }

    /**
     * @return Tinebase_Record_RecordSet of HumanResources_Model_WorkingTimeSchemeVersion, fetched if not resolved yet
     */
    public function getVersions(): Tinebase_Record_RecordSet
    {
        if (!$this->{self::FLDS_VERSIONS} instanceof Tinebase_Record_RecordSet) {
            if (is_array($this->{self::FLDS_VERSIONS})) {
                $this->{self::FLDS_VERSIONS} = new Tinebase_Record_RecordSet(
                    HumanResources_Model_WorkingTimeSchemeVersion::class,
                    $this->{self::FLDS_VERSIONS}
                );
            } elseif (!$this->getId()) {
                $this->{self::FLDS_VERSIONS} = new Tinebase_Record_RecordSet(
                    HumanResources_Model_WorkingTimeSchemeVersion::class
                );
            } else {
                $ctrl = HumanResources_Controller_WorkingTimeSchemeVersion::getInstance();
                $raii = new Tinebase_RAII($ctrl->assertPublicUsage());
                $this->{self::FLDS_VERSIONS} = $ctrl->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                    HumanResources_Model_WorkingTimeSchemeVersion::class,
                    [[
                        'field' => HumanResources_Model_WorkingTimeSchemeVersion::FLD_WORKING_TIME_SCHEME_ID,
                        'operator' => 'equals',
                        'value' => $this->getId(),
                    ]]
                ));
                unset($raii);
            }
        }
        return $this->{self::FLDS_VERSIONS};
    }
}
