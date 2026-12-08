<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * controller for TwigTemplate
 *
 * @package     Tinebase
 * @subpackage  Controller
 *
 * @extends Tinebase_Controller_Record_Abstract<Tinebase_Model_TwigTemplate>
 */
class Tinebase_Controller_TwigTemplate extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_Controller_TwigTemplate> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Tinebase_Config::APP_NAME;
        $this->_modelName = Tinebase_Model_TwigTemplate::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::TABLE_NAME        => Tinebase_Model_TwigTemplate::TABLE_NAME,
            Tinebase_Backend_Sql::MODEL_NAME        => Tinebase_Model_TwigTemplate::class,
            Tinebase_Backend_Sql::MODLOG_ACTIVE     => true,
        ]);
        $this->_purgeRecords = false;
    }

    protected function _checkGrant($_record, $_action, $_throw = TRUE, $_errorMessage = null,
        /** @noinspection PhpUnusedParameterInspection */ $_oldRecord = NULL)
    {
        if (!$this->_doContainerACLChecks) {
            return true;
        }
        if (Tinebase_Core::getUser()->hasRight($_record->{Tinebase_Model_TwigTemplate::FLD_APPLICATION_ID}, Tinebase_Acl_Rights::MANAGE_TEMPLATES)) {
            return true;
        }

        if ($_throw) {
            if (!$_errorMessage) {
                $_errorMessage = $this->_getTranslatedNoPermissionMessage($_action);
            }
            throw new Tinebase_Exception_AccessDenied($_errorMessage);
        }
        return false;
    }

    /**
     * DB templates plus the original twig files from the apps' views folders
     *
     * @param bool $checkManageTemplatesRight false: scan the originals of all enabled apps, not only of apps
     *                                        the current user has the MANAGE_TEMPLATES right for
     */
    public function searchWithOriginals(
        Tinebase_Model_Filter_FilterGroup $filter,
        ?Tinebase_Model_Pagination $pagination = null,
        $getRelations = false,
        bool $checkManageTemplatesRight = true
    ): Tinebase_Record_RecordSet {
        $pathFilter = $filter->findFilterWithoutOr(Tinebase_Model_TwigTemplate::FLD_PATH);
        $appFilter = $filter->findFilterWithoutOr(Tinebase_Model_TwigTemplate::FLD_APPLICATION_ID);

        if (false === $pathFilter || false === $appFilter) {
            throw new Tinebase_Exception_SystemGeneric('there may only be one path and one application filter, which must not be ORd');
        }

        if (null !== $appFilter) {
            $apps = Tinebase_Application::getInstance()->_getBackend()->search(new Tinebase_Model_ApplicationFilter([
                ['field' => 'id', 'operator' => $appFilter->getOperator(), 'value' => $appFilter->getValue()],
            ]))->filter('status', Tinebase_Application::ENABLED);
        } else {
            $apps = Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::ENABLED);
        }

        if ($checkManageTemplatesRight) {
            $apps = $apps->filter(fn($app) => Tinebase_Core::getUser()->hasRight($app, Tinebase_Acl_Rights_Abstract::MANAGE_TEMPLATES));
        }

        $pathFilterValue = $pathFilter?->getValue();
        $pathFilter = match($pathFilter?->getOperator()) {
            null => fn() => true,
            'equals' => fn($path) => $path === $pathFilterValue,
            'contains' => fn($path) => false !== strpos($path, $pathFilterValue),
            default => throw new Tinebase_Exception_UnexpectedValue('path filter operator ' . $pathFilter?->getOperator() . ' not supported'),
        };

        $records = $this->search($filter, null, $getRelations);

        $foundPaths = [];
        $tineRoot = realpath(dirname(__DIR__, 2)) . '/';
        /** @var Tinebase_Model_TwigTemplate $twigTmpl */
        foreach ($records as $twigTmpl) {
            $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_IS_ORIGINAL} = false;
            $templatePath = realpath($tineRoot . $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_PATH});
            if ($templatePath && !str_starts_with($templatePath, $tineRoot)) {
                Tinebase_Exception::log(new Tinebase_Exception('potentially malicious twig template path: ' . $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_PATH}));
                $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_HAS_ORIGINAL} = false;
            } elseif ($templatePath) {
                $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_HAS_ORIGINAL} = true;
                $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_ORIGINAL_TWIG} = file_get_contents($templatePath);
            } else {
                $twigTmpl->{Tinebase_Model_TwigTemplate::FLD_HAS_ORIGINAL} = false;
            }
            $foundPaths[$twigTmpl->{Tinebase_Model_TwigTemplate::FLD_PATH}] = true;
        }

        $iterateDirsFun = function(string $path, string $appId, Closure $fun) use($foundPaths, $records, $tineRoot, $pathFilter) {
            if (!is_dir($tineRoot . $path)) return;
            foreach (scandir($tineRoot . $path) as $dirItem) {
                if ('.' === $dirItem || '..' === $dirItem) continue;
                $currentPath = $path . '/' . $dirItem;
                if (is_dir($tineRoot . $currentPath)) {
                    $fun($currentPath, $appId, $fun);
                } elseif (!($foundPaths[$currentPath] ?? false) && str_ends_with($currentPath, '.twig') && $pathFilter($currentPath)) {
                    $twigTmpl = file_get_contents($tineRoot . $currentPath);
                    $twigTmpl = new Tinebase_Model_TwigTemplate([
                        Tinebase_Model_TwigTemplate::FLD_APPLICATION_ID => $appId,
                        Tinebase_Model_TwigTemplate::FLD_PATH => $currentPath,
                        Tinebase_Model_TwigTemplate::FLD_TWIG_TEMPLATE => $twigTmpl,
                        Tinebase_Model_TwigTemplate::FLD_IS_ORIGINAL => true,
                        Tinebase_Model_TwigTemplate::FLD_HAS_ORIGINAL => true,
                    ]);
                    $records->addRecord($twigTmpl);
                }
            }
        };

        foreach ($apps as $app) {
            $iterateDirsFun($app->name . '/views', $app->getId(), $iterateDirsFun);
        }

        if ($pagination && is_string($pagination->sort) && $records->count() > 0) {
            $records->sort($pagination->sort, $pagination->dir ?: 'ASC');
        }

        return $records;
    }

    /**
     * Removes containers where current user has no access to
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if (!$this->_doContainerACLChecks) {
            return;
        }

        if ($_filter->getCondition() !== Tinebase_Model_Filter_FilterGroup::CONDITION_AND) {
            $_filter->andWrapItself();
        }

        $appIds = [];
        foreach (Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::ENABLED) as $app) {
            if (Tinebase_Core::getUser()->hasRight($app, Tinebase_Acl_Rights_Abstract::MANAGE_TEMPLATES)) {
                $appIds[] = $app->getId();
            }
        }

        $_filter->addFilter($_filter->createFilter(
            Tinebase_Model_TwigTemplate::FLD_APPLICATION_ID,
            'in',
            $appIds
        ));
    }

    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
    }

    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
    }

    public function getByPath(string $path, bool $skipAcl = false): ?Tinebase_Model_TwigTemplate
    {
        $oldAcl = null;
        if ($skipAcl) {
            $oldAcl = $this->doContainerACLChecks(false);
        }
        try {
            return $this->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel($this->_modelName, [
                [TMFA::FIELD => Tinebase_Model_TwigTemplate::FLD_PATH, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $path],
            ]))->getFirstRecord();
        } finally {
            if (null !== $oldAcl) {
                $this->doContainerACLChecks($oldAcl);
            }
        }
    }
}