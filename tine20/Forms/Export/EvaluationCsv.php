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
    protected function _writeFormRows(Forms_Model_Form $form, string $language): int
    {
        // the generic words in the language of the export, the texts of the form in $language
        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate($form, $this->_getRequestedLanguage());
        $this->_writeRows($this->_getEvaluationRows($evaluation), true);
        return $evaluation['responses'];
    }

    protected function _getDownloadFilenamePrefix(): string
    {
        return $this->_translate->_('Evaluation');
    }
}
