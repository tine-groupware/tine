<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * all Forms tests
 *
 * @package     Forms
 */
class Forms_AllTests
{
    public static function suite()
    {
        $suite = new \PHPUnit\Framework\TestSuite('Forms All Tests');
        if (Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            $suite->addTestSuite(Forms_Controller_FormTest::class);
            $suite->addTestSuite(Forms_Controller_AclTest::class);
            $suite->addTestSuite(Forms_Controller_FormResponseTest::class);
            $suite->addTestSuite(Forms_Frontend_JsonTest::class);
            $suite->addTestSuite(Forms_Controller_PublicApiTest::class);
            $suite->addTestSuite(Forms_Controller_EvaluationTest::class);
            $suite->addTestSuite(Forms_Export_AnswersTest::class);
            $suite->addTestSuite(Forms_Setup_DemoDataTest::class);
        }
        return $suite;
    }

    public static function estimatedRunTime()
    {
        return 60;
    }
}
