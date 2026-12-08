<?php

/**
 * tine Groupware
 *
 * @package     Felamimail
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2027.11 (ONLY!)
 */
class Felamimail_Setup_Update_20 extends Setup_Update_Abstract
{
    protected const RELEASE020_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE020_UPDATE001 = __CLASS__ . '::update001';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE => [
            self::RELEASE020_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE020_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '20.0', self::RELEASE020_UPDATE000);
    }

    public function update001()
    {
        Tinebase_TransactionManager::getInstance()->rollBack();
        if (! $this->_backend->columnExists('contact_ids', 'felamimail_sieve_vacation')) {
            $this->_backend->addCol('felamimail_sieve_vacation', new Setup_Backend_Schema_Field_Xml(
                '<field>
                    <name>contact_ids</name>
                    <type>text</type>
                </field>'));
        }

        if (! $this->_backend->columnExists('template_id', 'felamimail_sieve_vacation')) {
            $this->_backend->addCol('felamimail_sieve_vacation', new Setup_Backend_Schema_Field_Xml(
                '<field>
                    <name>template_id</name>
                    <type>text</type>
                    <length>255</length>
                </field>'));
        }

        if ($this->getTableVersion('felamimail_sieve_vacation') < 6) {
            $this->setTableVersion('felamimail_sieve_vacation', 6);
        }

        try {
            Felamimail_Controller::getInstance()->convertVacationTemplates(false);
        } catch (Throwable $e) {
            Tinebase_Exception::log($e);
        }

        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
    }
}
