<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the evaluation of the answers of a form of the app as csv (Forms_Controller_Evaluation): per question the number of
 * its answers and the rows of its evaluation
 *
 * @package     Forms
 * @subpackage  Export
 */
class Forms_Export_EvaluationCsv extends Forms_Export_AnswersCsv
{
    protected function _getRows(Forms_Model_Form $form, Tinebase_Record_RecordSet $responses, string $language): array
    {
        return $this->_getEvaluationRows($form, $responses, $language);
    }

    protected function _getDownloadFilenamePrefix(): string
    {
        return $this->_translate->_('Evaluation');
    }
}
