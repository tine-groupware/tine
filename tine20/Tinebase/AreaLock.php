<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Adapter
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2018-2021 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * AreaLock facility
 *
 * - handles locking/unlocking of certain "areas" (could be login, apps, data safe, ...)
 * - areas can be locked with Tinebase_Auth_AreaLock_*
 * - @todo add more doc
 *
 * @package     Tinebase
 * @subpackage  AreaLock
 */
class Tinebase_AreaLock implements Tinebase_Controller_Interface
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_AreaLock> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * @var array<Tinebase_Record_RecordSet<Tinebase_Model_AreaLockConfig>>
     */
    protected $_locks = [];

    /**
     * @var Tinebase_Config_KeyField|null
     */
    protected $_config;

    /**
     * @var bool
     */
    protected $_activatedByFE = false;

    /**
     * @var Tinebase_Model_AreaLockConfig|null
     */
    protected $_lastAuthFailedAreaConfig = null;

    /**
     * areas that have to be unlocked again in this request although the session has a valid authentication for them
     * (see requireReauthentication())
     *
     * @var array<string, true>
     */
    protected array $_reauthenticationAreas = [];

    public function _getConfig(): Tinebase_Config_KeyField
    {
        if (null === $this->_config) {
            $this->_config = Tinebase_Config::getInstance()->{Tinebase_Config::AREA_LOCKS};
            if (null === $this->_config->records) {
                $this->_config->records = new Tinebase_Record_RecordSet(Tinebase_Model_AreaLockConfig::class);
            }
        }
        return $this->_config;
    }

    /**
     * @return Tinebase_Record_RecordSet<Tinebase_Model_AreaLockConfig>
     */
    public function getAreaConfigs(string $area): Tinebase_Record_RecordSet
    {
        if (isset($this->_locks[$area])) {
            return $this->_locks[$area];
        }
        $this->_locks[$area] = $this->_getConfig()->records->filter(
            function(Tinebase_Model_AreaLockConfig $val) use ($area) {
                if ($val->areaMatch($area)) return true;
                return false;
            });

        return $this->_locks[$area];
    }

    /**
     * @param string $area
     * @return bool
     */
    public function hasLock($area)
    {
        if ($this->getAreaConfigs($area)->count() > 0) {
            return true;
        }
        return false;
    }

    public function isLocked(string $area): bool
    {
        return !$this->_hasValidAuth($area);
    }

    /**
     * the valid authentication of the session doesn't count for the area in this request: it is locked until it is
     * unlocked again (e.g. the second factor of a re-authentication requested by an OpenID Connect client with
     * prompt=login). Only in memory: the session keeps its state, so a re-authentication the user cancels doesn't
     * lock the other tabs of the session. A successful unlock saves the new validity in the session as usual.
     */
    public function requireReauthentication(string $area, bool $value = true): void
    {
        if ($value) {
            $this->_reauthenticationAreas[$area] = true;
        } else {
            unset($this->_reauthenticationAreas[$area]);
        }
    }

    /**
     * valid authentication of the area lock in this request (see requireReauthentication())
     */
    public function hasValidAuthOf(Tinebase_Model_AreaLockConfig $config): bool
    {
        foreach (array_keys($this->_reauthenticationAreas) as $area) {
            if ($config->areaMatch($area)) {
                return false;
            }
        }
        return $config->getBackend()->hasValidAuth();
    }

    /**
     * the areas of the area lock config are authenticated again in this request
     */
    protected function _reauthenticated(Tinebase_Model_AreaLockConfig $config): void
    {
        foreach (array_keys($this->_reauthenticationAreas) as $area) {
            if ($config->areaMatch($area)) {
                unset($this->_reauthenticationAreas[$area]);
            }
        }
    }

    public function isAreaLockLocked(string $areaLockName): bool
    {
        if (null === ($areaLockCfg = $this->_getConfig()->records->find(Tinebase_Model_AreaLockConfig::FLD_AREA_NAME, $areaLockName))) {
            throw new Tinebase_Exception_NotFound('no area ' . $areaLockName . ' found');
        }
        return !$this->hasValidAuthOf($areaLockCfg);
    }

    /**
     * returns area lock status
     */
    public function getStatus(): array
    {
        $status = [
            'active' => false,
            'problems' => [],
        ];

        $status['active'] = $this->_getConfig()->records->count() > 0;

        // @todo check configs + backends

        return $status;
    }

    /**
     * @param string $areaLockName
     * @return Tinebase_Model_AreaLockState
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    public function lock(string $areaLockName): Tinebase_Model_AreaLockState
    {
        if (null === ($areaLockCfg = $this->_getConfig()->records->find(Tinebase_Model_AreaLockConfig::FLD_AREA_NAME, $areaLockName))) {
            throw new Tinebase_Exception_NotFound('no area ' . $areaLockName . ' found');
        }
        if ($areaLockCfg->getBackend()->hasValidAuth()) {
            try {
                $areaLockCfg->getBackend()->resetValidAuth();
            } catch (Zend_Session_Exception $zse) {
                throw new Tinebase_Exception_AccessDenied($zse->getMessage());
            }
        }

        return Tinebase_Model_AreaLockState::expired($areaLockName);
    }

    /**
     * @param string $areaLockName
     * @param string $userMfaId
     * @param null|string $password
     * @param Tinebase_Model_FullUser $identity
     * @return Tinebase_Model_AreaLockState
     * @throws Tinebase_Exception
     * @throws Tinebase_Exception_AreaUnlockFailed
     * @throws Tinebase_Exception_Backend
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     * @throws Zend_Session_Exception
     */
    public function unlock(string $areaLockName, string $userMfaId, ?string $password, Tinebase_Model_FullUser $identity): Tinebase_Model_AreaLockState
    {
        /** @var Tinebase_Model_AreaLockConfig $areaConfig */
        $areaConfig = $this->_getConfig()->records
            ->find(Tinebase_Model_AreaLockConfig::FLD_AREA_NAME, $areaLockName);
        if (null === $areaConfig) {
            throw new Tinebase_Exception('Config for area lock "' . $areaLockName . '" not found');
        }
        /** @var Tinebase_Model_MFA_UserConfig $userCfg */
        $userCfg = Tinebase_Auth_MFA::getAccountsMFAUserConfig($userMfaId, $identity);
        if (null === $userCfg) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                Tinebase_Core::getLogger()->debug(
                    __METHOD__ . '::' . __LINE__ . ' user: ' . print_r($identity->toArray(), true));
            }
            throw new Tinebase_Exception('User has no mfa configuration for id ' . $userMfaId);
        }
        if (!in_array($userCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID},
                $areaConfig->{Tinebase_Model_AreaLockConfig::FLD_MFAS})) {
            throw new Tinebase_Exception('No MFA with id "' .
                $userCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID} . '" for area "' . $areaLockName . '" found');
        }

        if ($this->hasValidAuthOf($areaConfig)) {
            $expires = $areaConfig->getBackend()->getAuthValidity();
        } else {
            $teauf = new Tinebase_Exception_AreaUnlockFailed('Invalid authentication'); //_('Invalid authentication')
            $teauf->setArea($areaConfig->{Tinebase_Model_AreaLockConfig::FLD_AREA_NAME});
            $teauf->setMFAUserConfigs($areaConfig->getUserMFAIntersection($identity));
            $mfa = Tinebase_Auth_MFA::getInstance($userCfg->{Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID});
            if ($mfa->validate($password, $userCfg)) {
                try {
                    $expires = $areaConfig->getBackend()->saveValidAuth();
                    $this->_reauthenticated($areaConfig);
                } catch (Zend_Session_Exception $zse) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                        Tinebase_Core::getLogger()->notice(
                            __METHOD__ . '::' . __LINE__ . ' ' . $zse->getMessage());
                    }
                    throw $teauf;
                }
            } else {
                throw $teauf;
            }
        }

        return new Tinebase_Model_AreaLockState([
            'area' => $areaConfig->{Tinebase_Model_AreaLockConfig::FLD_AREA_NAME},
            'expires' => $expires
        ]);
    }

    public function forceUnlock(string $area): void
    {
        if (($configs = $this->getAreaConfigs($area))->count() === 0) {
            throw new Tinebase_Exception('Config for area lock "' . $area . '" not found');
        }
        /** @var Tinebase_Model_AreaLockConfig $config */
        foreach($configs as $config) {
            $config->getBackend()->saveValidAuth();
            $this->_reauthenticated($config);
        }
    }

    /**
     * @return Tinebase_Record_RecordSet of Tinebase_Model_AreaLockState
     */
    public function getAllStates(): Tinebase_Record_RecordSet
    {
        $states = [];
        foreach ($this->_getConfig()->records as $areaConfig) {
            $states = array_merge($states, $this->_getAuthValidity(
                current($areaConfig->{Tinebase_Model_AreaLockConfig::FLD_AREAS})
            ));
        }

        $result = new Tinebase_Record_RecordSet(Tinebase_Model_AreaLockState::class);
        foreach ($states as $areaName => $expires) {
            $result->addRecord(new Tinebase_Model_AreaLockState([
                'area' => $areaName,
                'expires' => $expires ?: new Tinebase_DateTime(Tinebase_Model_AreaLockState::EXPIRED_DATE)
            ]));
        }

        return $result;
    }

    /**
     * @return Tinebase_Record_RecordSet of Tinebase_Model_AreaLockState
     */
    public function getState(string $area): Tinebase_Record_RecordSet
    {
        $result = new Tinebase_Record_RecordSet(Tinebase_Model_AreaLockState::class);
        foreach ($this->_getAuthValidity($area) as $areaName => $expires) {
            $result->addRecord(new Tinebase_Model_AreaLockState([
                'area' => $areaName,
                'expires' => $expires ?: new Tinebase_DateTime(Tinebase_Model_AreaLockState::EXPIRED_DATE)
            ]));
        }

        return $result;
    }

    public function getLastAuthFailedAreaConfig(): ?Tinebase_Model_AreaLockConfig
    {
        return $this->_lastAuthFailedAreaConfig;
    }

    protected function _hasValidAuth(string $area): bool
    {
        if (($configs = $this->getAreaConfigs($area))->count() === 0) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) Tinebase_Core::getLogger()->warn(__METHOD__ . '::'
                . __LINE__ . ' Config not found for area ' . $area);
            return false;
        }

        if (Tinebase_Auth_MFA::checkMFABypass()) {
            return true;
        }

        /** @var Tinebase_Model_AreaLockConfig $config */
        foreach($configs as $config) {
            if (!$this->hasValidAuthOf($config)) {
                $this->_lastAuthFailedAreaConfig = $config;
                return false;
            }
        }
        return true;
    }

    /**
     * @param string $area
     * @return array<Tinebase_DateTime>
     */
    protected function _getAuthValidity(string $area): array
    {
        $bypass = Tinebase_Auth_MFA::checkMFABypass();
        $result = [];
        foreach ($this->getAreaConfigs($area) as $config) {
            $result[$config->{Tinebase_Model_AreaLockConfig::FLD_AREA_NAME}] = $bypass
                ? Tinebase_DateTime::now()->addYear(1)
                : $config->getBackend()->getAuthValidity();
        }
        return $result;
    }

    public function resetValidAuth(string $area): void
    {
        foreach ($this->getAreaConfigs($area) as $config) {
            $config->getBackend()->resetValidAuth();
        }
    }

    public function activatedByFE(bool $value = true): void
    {
        $this->_activatedByFE = $value;
    }

    public function isActivatedByFE(): bool
    {
        return $this->_activatedByFE;
    }
}
