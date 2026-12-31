<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2020-2020 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Tinebase_ImportExportDefinition
 */
class Tinebase_ImportExportDefinitionTest extends TestCase
{
    public function testPluginOptionsDefinitionConverter()
    {
        $definition = Tinebase_ImportExportDefinition::getInstance()->getByName('cal_default_vcalendar_report');

        $converter = Tinebase_Convert_Factory::factory(Tinebase_Model_ImportExportDefinition::class);
        $jsonRecord = $converter->fromTine20Model($definition);
        self::assertTrue(isset($jsonRecord['plugin_options_definition']));
        self::assertEquals([
            'sources' => [
                'label' => 'Calendars to export',
                'type' => 'containers',
                'config' => [
                    'appName' => 'Calendar',
                    'modelName' => 'Event',
                ]
            ],
            'target' => [
                'label' => 'Export target',
                'type' => 'filelocation',
                'config' => [
                    'mode' => 'target',
                    'locationTypesEnabled' => 'fm_node,download',
                    'allowMultiple' => false,
                    'constraint' => 'folder'
                ]
            ]
        ], $jsonRecord['plugin_options_definition']);
    }

    /**
     * definitions name the plugin class of imports / exports of all users:
     * users without the admin right must not create, change or delete them
     */
    public function testWriteAccessNeedsAdminRight()
    {
        $controller = Tinebase_ImportExportDefinition::getInstance();
        $existing = $controller->getByName('adb_default_vcard');

        Tinebase_Core::setUser($this->_personas['jsmith']);
        try {
            // reading (needed for imports / exports) is still allowed
            self::assertEquals($existing->getId(), $controller->get($existing->getId())->getId());

            try {
                $controller->create($this->_getDefinition());
                self::fail('user without admin right created a definition');
            } catch (Tinebase_Exception_AccessDenied) {
            }

            try {
                $changed = clone $existing;
                $changed->description = 'changed by user without admin right';
                $controller->update($changed);
                self::fail('user without admin right changed a definition');
            } catch (Tinebase_Exception_AccessDenied) {
            }

            try {
                $controller->delete([$existing->getId()]);
            } catch (Tinebase_Exception_AccessDenied) {
            }
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        $current = $controller->get($existing->getId());
        self::assertEquals($existing->description, $current->description);
        self::assertEquals(0, (int) $current->is_deleted);
    }

    public function testAdminCanCreateDefinition()
    {
        $definition = Tinebase_ImportExportDefinition::getInstance()->create($this->_getDefinition());
        self::assertEquals('Addressbook_Export_Csv', $definition->plugin);
    }

    /**
     * the plugin is instantiated by the import / export code: only import / export classes are accepted
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideInvalidPlugins')]
    public function testPluginNeedsToBeImportOrExportClass(string $plugin)
    {
        $this->expectException(Tinebase_Exception_Record_Validation::class);
        Tinebase_ImportExportDefinition::getInstance()->create($this->_getDefinition($plugin));
    }

    public static function provideInvalidPlugins(): array
    {
        return [
            'no import / export class' => ['Tinebase_Core'],
            'class does not exist'     => ['Tinebase_Export_DoesNotExist'],
            'no class name'            => ['Addressbook_Export_Csv::foo'],
        ];
    }

    protected function _getDefinition(string $plugin = 'Addressbook_Export_Csv'): Tinebase_Model_ImportExportDefinition
    {
        return new Tinebase_Model_ImportExportDefinition([
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'name'           => 'unittest_definition_' . Tinebase_Record_Abstract::generateUID(8),
            'type'           => 'export',
            'model'          => Addressbook_Model_Contact::class,
            'plugin'         => $plugin,
            'plugin_options' => '<?xml version="1.0" encoding="UTF-8"?><config></config>',
        ]);
    }
}
