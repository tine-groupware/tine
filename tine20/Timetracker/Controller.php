<?php
/**
 * Tine 2.0
 * 
 * @package     Timetracker
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2010 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * Timetracker Controller
 * 
 * @package     Timetracker
 * @subpackage  Controller
 */
class Timetracker_Controller extends Tinebase_Controller_Abstract
{
    /**
     * application name
     *
     * @var string
     */
    protected $_applicationName = 'Timetracker';
    
    /**
     * holds the default Model of this application
     * @var string
     */
    protected static $_defaultModel = 'Timetracker_Model_Timeaccount';
    
    /**
     * the constructor
     *
     * don't use the constructor. use the singleton 
     */
    protected function __construct() {
    }
    
    /**
     * don't clone. Use the singleton.
     *
     */
    protected function __clone()
    {
    }
    
    /**
     * holds self
     * @var Timetracker_Controller
     */
    private static $_instance = NULL;
    
    /**
     * singleton
     *
     * @return Timetracker_Controller
     */
    public static function getInstance() 
    {
        if (self::$_instance === NULL) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }
    
    /**
     * calls Timetracker_Controller_Timesheet::findTimesheetsByTimeaccountAndPeriod arguments suitable for async job
     * returns true if cache could be saved.
     * 
     * @param array $args
     * @return boolean
     *
     * @deprecated can be removed?
     */
    public function findTimesheetsForReport(array $args)
    {
        $cache = Tinebase_Core::getCache();
        $results = Timetracker_Controller_Timesheet::getInstance()->findTimesheetsByTimeaccountAndPeriod($args['timeaccountId'], $args['startDate'], $args['endDate'], $args['destination'], $args['taCostCenter']);
        $m = str_replace('-','', $args['month']);
        return $cache->save(array('results' => $results), $args['cacheId'], array($args['cacheId'] . '_' . $m));
    }

    /**
     * the rules of the origin of rights and grants (Tinebase_Acl_Provenance): permissions that come from the data of
     * the records, from rights or from special logic - not from grants
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    public function getAclProvenanceRules(): array
    {
        return [
            new Tinebase_Acl_Provenance_Rule(
                'Timetracker.ownTimesheets',
                'Timetracker',
                'Own timesheets', // _('Own timesheets')
                'Users read, request and book their own timesheets with the "own" grants of the timeaccount.', // _('Users read, request and book their own timesheets with the "own" grants of the timeaccount.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA,
                Timetracker_Model_Timesheet::class,
                [Timetracker_Model_TimeaccountGrants::READ_OWN, Timetracker_Model_TimeaccountGrants::REQUEST_OWN,
                    Timetracker_Model_TimeaccountGrants::BOOK_OWN],
                'The timesheet belongs to the user.' // _('The timesheet belongs to the user.')
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Timetracker.manageTimeaccounts',
                'Timetracker',
                'Manage timeaccounts', // _('Manage timeaccounts')
                'All grants on all timeaccounts and timesheets.', // _('All grants on all timeaccounts and timesheets.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                Timetracker_Model_Timeaccount::class,
                requiredRight: ['Timetracker', Timetracker_Acl_Rights::MANAGE_TIMEACCOUNTS]
            ),
        ];
    }
}
