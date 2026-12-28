<?php declare(strict_types=1);

/**
 * holds information about the requested data
 *
 * @package     Tinebase
 * @subpackage  Record
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2023-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 * @property Tinebase_Record_RecordSet $ids;
 */
class Tinebase_Record_Expander_DataRequest_AccountGrants extends Tinebase_Record_Expander_DataRequest
{
    protected static array $_containerCache = [];
    protected static array $_funcCache = [];

    public function __construct($prio, $controller, $ids, protected Tinebase_ModelConfiguration $parentMC, $callback, $getDeleted = false)
    {
        parent::__construct($prio, $controller, $ids, $callback, $getDeleted);
    }


    public function merge(Tinebase_Record_Expander_DataRequest $_dataRequest)
    {
        $this->ids->mergeById($_dataRequest->ids);
        $this->_merged = true;
    }

    public function getKey(): string
    {
        return 'AccountGrants#' . parent::getKey();
    }

    public function getData()
    {
        $func = function (Tinebase_Record_Interface $record, callable $func) {
            $mc = $record::getConfiguration();
            if ($mc->delegateAclField) {
                if (empty($delegateRecord = $record->{$mc->delegateAclField})) {
                    // the delegate is gone, e.g. another request deleted the record after this request read it, and
                    // then its delegate was read: the record gets no grants, and the other records of a search keep
                    // theirs (the search doesn't fail)
                    return null;
                }
                if ($delegateRecord instanceof Tinebase_Record_RecordSet) {
                    $grants = null;
                    foreach ($delegateRecord as $delegate) {
                        if (null === ($newGrants = $func($delegate, $func))) {
                            continue;
                        }
                        if (null === $grants) {
                            $grants = $newGrants;
                        } else {
                            foreach ($newGrants::getAllGrants() as $grant) {
                                // decide and / or ... ?! for now we or them
                                $grants->{$grant} = $grants->{$grant} || $newGrants->{$grant};
                            }
                        }
                    }
                    if ($grants) {
                        $record->setAccountGrants($grants);
                    }
                    return $record->{Tinebase_ModelConfiguration::FLD_ACCOUNT_GRANTS};
                } elseif (!$delegateRecord instanceof Tinebase_Record_Interface) {
                    if (!isset(static::$_funcCache[$delegateRecord])) {
                        static::$_funcCache[$delegateRecord] = $mc->fields[$mc->delegateAclField][Tinebase_Record_Abstract::CONFIG][Tinebase_Record_Abstract::CONTROLLER_CLASS_NAME]::getInstance()->get($delegateRecord, null, true, true);
                    }
                    $delegateRecord = static::$_funcCache[$delegateRecord];
                } elseif (!isset(static::$_funcCache[$delegateRecord->getId()])) {
                    static::$_funcCache[$delegateRecord->getId()] = $delegateRecord;
                }
                // see comment below
                if (null === ($grants = $func($delegateRecord, $func))) {
                    return null;
                }
                $record->setAccountGrants($grants);
            } else {
                // this is important, we allow the record to process the account grants here and then inherit that processed grants down the line
                // the model down the line do not need to know how to process the grants. HR: Division -> Employee (process grants) -> FreeTime (does not need to know!)
                $grants = Tinebase_Container::getInstance()->getGrantsOfAccount(
                    Tinebase_Core::getUser(),
                    $record->{$mc->getContainerProperty()}
                );
                if (!$record->has(Tinebase_ModelConfiguration::FLD_ACCOUNT_GRANTS)) {
                    // the delegate of a delegated acl field whose model doesn't know about account grants (a model with
                    // container, but without grants model of its own, e.g. the events of EventManager)
                    return $grants;
                }
                $record->setAccountGrants($grants);
            }
            return $record->{Tinebase_ModelConfiguration::FLD_ACCOUNT_GRANTS};
        };
        /** @var Tinebase_Record_Interface $record */
        foreach ($this->ids as $record) {
            if (!$record->{Tinebase_Record_Abstract::FLD_ACCOUNT_GRANTS}) {
                if (($delAclFld = $this->parentMC->delegateAclField) && $record->{$delAclFld} instanceof Tinebase_Record_RecordSet) {
                    $containerId = (string)$record->getId();
                } else {
                    // empty for a record whose delegate is gone (null as array offset is deprecated since PHP 8.5)
                    $containerId = (string)$record->getIdFromProperty(
                        $delAclFld ?: $this->parentMC->getContainerProperty()
                    );
                }
                if (!isset(static::$_containerCache[$containerId])) {
                    static::$_containerCache[$containerId] = $func($record, $func);
                }
                if (static::$_containerCache[$containerId]) {
                    $record->setAccountGrants(static::$_containerCache[$containerId]);
                }
            }
        }

        // TODO add sub expanding!
    }

    public static function clearCache()
    {
        static::$_containerCache = [];
        static::$_funcCache = [];
    }
}
