<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Exception
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the answers of a response are not valid: one (translated) error message per form item, shown by the client at
 * the item
 *
 * @package     Forms
 * @subpackage  Exception
 */
class Forms_Exception_Validation extends Tinebase_Exception_SystemGeneric
{
    /**
     * @var string _('Please check your answers')
     */
    protected $_title = 'Please check your answers';

    /**
     * @var array<string, string> item id => error message
     */
    protected array $_errors;

    /**
     * @param array<string, string> $errors item id => error message (translated)
     */
    public function __construct(array $errors)
    {
        $this->_errors = $errors;
        parent::__construct(implode("\n", $errors), 600, Forms_Config::APP_NAME);
    }

    /**
     * @return array<string, string> item id => error message
     */
    public function getErrors(): array
    {
        return $this->_errors;
    }

    public function toArray()
    {
        $data = parent::toArray();
        // the messages are translated already
        $data['message'] = $this->getMessage();
        $data['errors'] = $this->_errors;
        return $data;
    }
}
