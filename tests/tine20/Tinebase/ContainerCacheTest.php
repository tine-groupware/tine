<?php

/**
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

use Psr\Http\Message\RequestInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;

/**
 * Test class for Tinebase_ContainerCache
 */
class Tinebase_ContainerCacheTest extends TestCase
{
    protected string $_directory;
    protected string $_file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->_directory = Tinebase_Core::getTempDir() . '/' . Tinebase_Record_Abstract::generateUID();
        $this->_file = $this->_directory . '/cachedTine20Container.php';
        mkdir($this->_directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->_directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->_directory);
        parent::tearDown();
    }

    public function testContainerOfTheInstallation(): void
    {
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->compile();
        $this->assertNull($this->_getCache()->load(), 'nothing is cached yet');

        $this->_getCache()->save($container);

        $cached = $this->_getCache()->load();
        $this->assertNotNull($cached);
        $this->assertNotInstanceOf(ContainerBuilder::class, $cached, 'the compiled code is used');
        foreach ($container->getServiceIds() as $id) {
            $this->assertTrue($cached->has($id), $id);
        }
        $this->assertInstanceOf(RequestInterface::class, $cached->get(RequestInterface::class));
        $this->assertSame([$this->_file], glob($this->_directory . '/*'), 'one single file');
    }

    /**
     * an update, and an application that is installed, removed, enabled or disabled, may change the services
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getOtherInstallations')]
    public function testFileOfAnotherInstallationIsReplaced(string $release, array $applications): void
    {
        $container = new ContainerBuilder();
        $container->compile();
        $this->_getCache()->save($container);

        $this->assertNull($this->_getCache('Other', $release, $applications)->load());

        $this->_getCache('New', $release, $applications)->save($container);
        $this->assertSame([$this->_file], glob($this->_directory . '/*'), 'one single file');
        $this->assertNotNull($this->_getCache('New', $release, $applications)->load());
    }

    public static function getOtherInstallations(): array
    {
        return [
            'release' => ['2', ['Addressbook', 'Tinebase']],
            'applications' => ['1', ['Addressbook', 'Crm', 'Tinebase']],
        ];
    }

    public function testOrderOfTheApplicationsDoesNotMatter(): void
    {
        $container = new ContainerBuilder();
        $container->compile();
        $this->_getCache()->save($container);

        $this->assertNotNull($this->_getCache(applications: ['Tinebase', 'Addressbook'])->load());
    }

    /**
     * a file of the releases before, without a key
     */
    public function testFileWithoutKeyIsNotUsed(): void
    {
        $container = new ContainerBuilder();
        $container->compile();
        file_put_contents($this->_file, (new PhpDumper($container))->dump(['class' => $this->_getClass()]));

        $this->assertNull($this->_getCache()->load());
    }

    public function testClearCacheDir(): void
    {
        $file = rtrim(Tinebase_Core::getCacheDir(), '/') . '/cachedTine20Container.php';
        $container = new ContainerBuilder();
        $container->compile();
        Tinebase_ContainerCache::getForInstallation('unittest')->save($container);
        $this->assertFileExists($file);

        Setup_Controller::getInstance()->clearCacheDir();

        $this->assertFileDoesNotExist($file);
    }

    /**
     * a class can't be loaded twice: each test has classes of its own
     */
    protected function _getClass(string $name = ''): string
    {
        return 'Tine20Container' . basename($this->_directory) . $name;
    }

    /**
     * @param array<string> $applications
     */
    protected function _getCache(
        string $className = '',
        string $release = '1',
        array $applications = ['Addressbook', 'Tinebase']
    ): Tinebase_ContainerCache {
        return new Tinebase_ContainerCache(
            $this->_directory,
            $release,
            $applications,
            $this->_getClass($className)
        );
    }
}
