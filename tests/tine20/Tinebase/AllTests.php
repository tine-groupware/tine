<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Matthias Greiling <m.greiling@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Tinebase_AllTests
 *
 * @package     Tinebase
 */
class Tinebase_AllTests
{
    /**
     * suite
     *
     * @param int|string $part 0: all tests, 1 / 2: only that part (see estimatedRunTimeOfParts()). NOTE: phpunit
     *                         passes the class name when it runs this file directly (phpunit Tinebase/AllTests.php,
     *                         CI job php-unit-tinebase-tests-built) - that means all tests
     */
    public static function suite(int|string $part = 0)
    {
        $part = is_int($part) ? $part : 0;
        $name = 'Tine 2.0 Tinebase All Tests' . ($part ? ' (part ' . $part . ')' : '');
        $suite = new \PHPUnit\Framework\TestSuite($name);
        if (2 !== $part) {
            self::_addPart1($suite);
        }
        if (1 !== $part) {
            self::_addPart2($suite);
        }

        return $suite;
    }

    protected static function _addPart1(\PHPUnit\Framework\TestSuite $suite): void
    {
        $suite->addTestSuite(Tinebase_ActionQueue_Test::class);
        $suite->addTestSuite(Tinebase_ActionQueue_Backend_RedisTest::class);
        $suite->addTestSuite(Tinebase_Auth_MFATest::class);
        $suite->addTestSuite(Tinebase_AccessLogTest::class);
        $suite->addTestSuite(Tinebase_AccountTest::class);
        $suite->addTestSuite(Tinebase_AuthTest::class);
        $suite->addTestSuite(Tinebase_CacheTest::class);
        $suite->addTestSuite(Tinebase_MunicipalityKey_ImportTest::class);
        $suite->addTestSuite(Tinebase_MunicipalityKey_ControllerTest::class);
        $suite->addTestSuite(Tinebase_ContainerCacheTest::class);
        $suite->addTestSuite(Tinebase_CoreTest::class);
        $suite->addTestSuite(Tinebase_DateTimeTest::class);
        $suite->addTestSuite(Tinebase_ExceptionTest::class);
        $suite->addTestSuite(Tinebase_TestCleanupTest::class);
        $suite->addTestSuite(Tinebase_LdapTest::class);
        $suite->addTestSuite(Tinebase_ModelConfigurationTest::class);
        $suite->addTestSuite(Tinebase_UserTest::class);
        $suite->addTestSuite(Tinebase_GroupTest::class);
        $suite->addTestSuite(Tinebase_ZendFilterTest::class);
        $suite->addTestSuite(Tinebase_ContainerTest::class);
        $suite->addTestSuite(Tinebase_ContainerPersistentCacheTest::class);
        $suite->addTestSuite(Tinebase_ConfigTest::class);
        $suite->addTestSuite(Tinebase_CustomFieldTest::class);
        $suite->addTestSuite(Tinebase_ImageHelperTest::class);
        $suite->addTestSuite(Tinebase_ImportExportDefinitionTest::class);
        $suite->addTestSuite(Tinebase_Import_DbTest::class);
        $suite->addTestSuite(Tinebase_PreferenceTest::class);
        $suite->addTestSuite(Tinebase_ApplicationTest::class);
        $suite->addTestSuite(Tinebase_Relation_AllTests::class);
        $suite->addTestSuite(Tinebase_NotesTest::class);
        $suite->addTestSuite(Tinebase_TransactionManagerTest::class);
        $suite->addTestSuite(Tinebase_TranslationTest::class);
        $suite->addTestSuite(Tinebase_PublicInterfacesTest::class);
        $suite->addTestSuite(Tinebase_PublicInterfacesCompletenessTest::class);
        $suite->addTestSuite(Tinebase_HelperTests::class);
        $suite->addTestSuite(Tinebase_ExternalResourceTest::class);
        $suite->addTestSuite(Tinebase_FileSystem_StreamWrapperTest::class);
        $suite->addTestSuite(Tinebase_FileSystem_RecordAttachmentsTest::class);
        $suite->addTestSuite(Tinebase_FileSystemTest::class);
        $suite->addTestSuite(Tinebase_ControllerTest::class);
        $suite->addTestSuite(Tinebase_MailTest::class);
        $suite->addTestSuite(Tinebase_NotificationTest::class);
        $suite->addTestSuite(Tinebase_Model_Filter_TextTest::class);
        $suite->addTestSuite(Tinebase_Model_PaginationTest::class);
        $suite->addTestSuite(Tinebase_TagsTest::class);
        $suite->addTestSuite(Tinebase_Log_AllTests::class);
        $suite->addTestSuite(Tinebase_TempFileTest::class);
        $suite->addTestSuite(Tinebase_Server_AllTests::class);
        $suite->addTestSuite(Tinebase_LockTest::class);
        $suite->addTestSuite(Tinebase_License_BusinessEditionTest::class);
    }

    protected static function _addPart2(\PHPUnit\Framework\TestSuite $suite): void
    {
        $suite->addTestSuite(Tinebase_Delegators_DelegateTest::class);
        $suite->addTestSuite(Tinebase_DaemonTest::class);
        $suite->addTestSuite(Tinebase_FullTextTest::class);
        $suite->addTestSuite(Tinebase_Helper_AllTests::class);
        $suite->addTestSuite(Tinebase_Export_DocTest::class);
        $suite->addTestSuite(Tinebase_Export_XlsxTest::class);
        $suite->addTestSuite(Tinebase_AreaLockTest::class);
        $suite->addTestSuite(Tinebase_StateTest::class);
        $suite->addTestSuite(Tinebase_FilterSyncTokenTest::class);
        $suite->addTestSuite(Tinebase_Frontend_AutodiscoverTests::class);
        $suite->addTestSuite(Tinebase_FileSystem_PreviewTest::class);
        $suite->addTestSuite(Tinebase_FileSystem_Preview_ServiceV2LiveTest::class);
        $suite->addTestSuite(Tinebase_FileSystem_Preview_ServiceV2Test::class);
        $suite->addTestSuite(Tinebase_FileLocationTest::class);


        $suite->addTest(Tinebase_User_AllTests::suite());
        $suite->addTest(Tinebase_Group_AllTests::suite());
        $suite->addTest(Tinebase_Timemachine_AllTests::suite());
        $suite->addTest(Tinebase_Frontend_AllTests::suite());
        $suite->addTest(Tinebase_Acl_AllTests::suite());
        $suite->addTest(Tinebase_Tree_AllTests::suite());
        $suite->addTest(Tinebase_Record_AllTests::suite());
        $suite->addTest(Tinebase_WebDav_AllTests::suite());
        //$suite->addTest(OpenDocument_AllTests::suite());
    }

    public static function estimatedRunTime()
    {
        return 700;
    }

    /**
     * The Tinebase tests alone took longer than all tests of any other CI node (php-unit-all-tests-source-parallel),
     * so AllTests.php runs the two parts as separate units, which can go to different nodes.
     * The times are from the junit reports of main (2026-12), the branch with the most Tinebase tests.
     *
     * @return array<int, int> part => estimated run time in seconds
     */
    public static function estimatedRunTimeOfParts(): array
    {
        return [1 => 345, 2 => 275];
    }
}
