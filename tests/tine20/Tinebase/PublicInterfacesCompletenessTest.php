<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

declare(strict_types=1);

use Tinebase_Expressive_RouteHandler as RouteHandler;

/**
 * keeps the register of the public interfaces (Tinebase_PublicInterfaces) complete: fails for an interface that can be
 * called without a login but is not declared, and for a public handler that changes the user or switches the ACL off
 * without declaring it
 *
 * the routes themselves are checked by Tinebase_PublicInterfacesTest::testAllPublicRoutesAreDocumented
 *
 * @package     Tinebase
 */
class Tinebase_PublicInterfacesCompletenessTest extends TestCase
{
    /**
     * the public methods of the *_Frontend_JsonPublic classes (incl. the inherited ones - Zend_Json_Server offers them
     * all). A new one: make sure it may be called without the run right of its application, then add it here.
     */
    protected const JSON_PUBLIC_METHODS = [
        'CrewScheduling_Frontend_JsonPublic' => [
            'addFilterModelPlugin',
            'getModelsConfiguration',
            'getRegistryData',
            'getRelatableModels',
            'getTemplates',
            'getTwigInUserContext',
            'resolveContainersAndTags',
            'searchEvents',
        ],
    ];

    /**
     * the plugins of the server (Tinebase_Core::getDispatchServer()): each one is a way into tine. A new one: add its
     * anonymous entry points to the register of the public interfaces, then add it here.
     */
    protected const SERVER_PLUGINS = [
        'Cli.php',
        'Cors.php',
        'Expressive.php',
        'Http.php',
        'Interface.php',
        'Json.php',
        'WebDAV.php',
        'WebDAVCatchAll.php',
    ];

    /**
     * the php files in the root of tine20 - the ones a web server can call directly. A new one: add its anonymous
     * entry points to the register of the public interfaces, then add it here.
     */
    protected const ROOT_PHP_FILES = [
        'bootstrap.php',
        'config.inc.github.php',
        'index.php',
        'langHelper.php',
        'setup.php',
        'status.php',
        'tine20.php',
        'worker.php',
    ];

    /**
     * the users a public handler may switch to - the anonymous system user is always allowed
     */
    protected const ACTS_AS_A_USER = [
        RouteHandler::ACTS_AS_TOKEN_USER,
        RouteHandler::ACTS_AS_LINK_CREATOR,
        RouteHandler::ACTS_AS_URL_OWNER,
    ];

    /**
     * the root of tine20 (the directory of the applications)
     *
     * @return string
     */
    protected function _getRoot(): string
    {
        return dirname((new ReflectionClass(Tinebase_Core::class))->getFileName(), 2);
    }

    /**
     * the source code of a method
     *
     * @param ReflectionMethod $method
     * @return string
     */
    protected function _getSource(ReflectionMethod $method): string
    {
        $lines = file($method->getFileName());
        $length = $method->getEndLine() - $method->getStartLine() + 1;
        return implode('', array_slice($lines, $method->getStartLine() - 1, $length));
    }

    /**
     * Tinebase_Frontend_Http and Filemanager_Frontend_Download are offered without a login: every public method either
     * calls checkAuth() or is declared in ANONYMOUS_METHODS
     */
    public function testHttpFrontendsDeclareTheirAnonymousMethods(): void
    {
        foreach ([Tinebase_Frontend_Http::class, Filemanager_Frontend_Download::class] as $class) {
            $declared = $class::ANONYMOUS_METHODS;
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $name = $method->getName();
                if (str_starts_with($name, '__')) {
                    continue;
                }
                $callsCheckAuth = str_contains($this->_getSource($method), '$this->checkAuth()');
                if (in_array($name, $declared)) {
                    $this->assertFalse($callsCheckAuth, $class . '::' . $name
                        . ' calls checkAuth(): remove it from ' . $class . '::ANONYMOUS_METHODS');
                } else {
                    $this->assertTrue($callsCheckAuth, $class . '::' . $name . ' can be called without a login:'
                        . ' call $this->checkAuth() or declare it in ' . $class . '::ANONYMOUS_METHODS');
                }
            }
            foreach ($declared as $name) {
                $this->assertTrue(method_exists($class, $name), $class . '::ANONYMOUS_METHODS: no method ' . $name);
            }
        }
    }

    /**
     * no new *_Frontend_JsonPublic class / method without a look at it
     */
    public function testJsonPublicMethodsAreKnown(): void
    {
        $found = [];
        foreach (glob($this->_getRoot() . '/*/Frontend/JsonPublic.php') as $file) {
            $class = basename(dirname($file, 2)) . '_Frontend_JsonPublic';
            $methods = [];
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (!str_starts_with($method->getName(), '__')) {
                    $methods[] = $method->getName();
                }
            }
            sort($methods);
            $found[$class] = $methods;
        }
        ksort($found);

        $this->assertEquals(self::JSON_PUBLIC_METHODS, $found, 'the public JSON methods changed: make sure they may be'
            . ' called without the run right of their application, then update ' . self::class
            . '::JSON_PUBLIC_METHODS');
    }

    /**
     * no new server plugin and no new php file in the root of tine20 without a look at it
     */
    public function testEntryPointsAreKnown(): void
    {
        $root = $this->_getRoot();

        $plugins = array_map('basename', glob($root . '/Tinebase/Server/Plugin/*.php'));
        sort($plugins);
        $this->assertEquals(self::SERVER_PLUGINS, $plugins, 'the server plugins changed: add their anonymous entry'
            . ' points to the register of the public interfaces, then update ' . self::class . '::SERVER_PLUGINS');

        // the config of the installation is no entry point
        $files = array_map('basename', glob($root . '/*.php'));
        $files = array_values(array_filter($files, fn(string $file) => !str_starts_with($file, 'config.inc.php')));
        sort($files);
        $this->assertEquals(self::ROOT_PHP_FILES, $files, 'the php files in the root of tine20 changed: add their'
            . ' anonymous entry points to the register of the public interfaces, then update ' . self::class
            . '::ROOT_PHP_FILES');
    }

    /**
     * a public route handler that switches to a user declares as whom it acts, and one that checks a password itself
     * declares that it is secured by credentials
     *
     * only the handler method itself is checked, not the methods it calls. Switching to the anonymous system user and
     * back to the user of the request are always allowed.
     */
    public function testPublicHandlersDeclareHowTheyAct(): void
    {
        $failures = [];
        foreach (Tinebase_PublicInterfaces::getInstance()->getInterfaces() as $entry) {
            if (Tinebase_PublicInterfaces::TYPE_ROUTE !== $entry[Tinebase_PublicInterfaces::FLD_TYPE]) {
                continue;
            }
            [$class, $methodName] = explode('::', $entry[Tinebase_PublicInterfaces::FLD_HANDLER]);
            $source = $this->_getSource(new ReflectionMethod($class, $methodName));
            $name = $entry[Tinebase_PublicInterfaces::FLD_NAME] . ' (' . $class . '::' . $methodName . ')';

            $switch = $this->_getUserSwitch($source);
            if ($switch && !array_intersect(self::ACTS_AS_A_USER, $entry[Tinebase_PublicInterfaces::FLD_ACTS_AS])) {
                $failures[] = $name . ' switches the user ("' . $switch . '") but declares to act as "'
                    . implode(', ', $entry[Tinebase_PublicInterfaces::FLD_ACTS_AS]) . '"';
            }
            $checksPassword = str_contains($source, 'Tinebase_Auth::getInstance()->authenticate(');
            $securedBy = $entry[Tinebase_PublicInterfaces::FLD_SECURED_BY];
            if ($checksPassword && !in_array(RouteHandler::SECURED_BY_CREDENTIALS, $securedBy)) {
                $failures[] = $name . ' checks a password but is not declared as secured by credentials';
            }
        }
        $this->assertEmpty($failures, implode("\n", $failures));
    }

    /**
     * the first switch of the user in the source code, but not to the anonymous system user and not back to the user
     * of the request ("$currentUser = Tinebase_Core::getUser(); … Tinebase_Core::setUser($currentUser)")
     *
     * @param string $source
     * @return string|null
     */
    protected function _getUserSwitch(string $source): ?string
    {
        $pattern = '/Tinebase_Core::(?:setUser\(|set\(\s*Tinebase_Core::USER\s*,)\s*([^;]*);/';
        preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $argument = trim($match[1]);
            if (str_contains($argument, 'SYSTEM_USER_ANONYMOUS')) {
                continue;
            }
            $isRestore = preg_match('/^(\$\w+)\)$/', $argument, $variable)
                && preg_match('/' . preg_quote($variable[1], '/') . '\s*=\s*Tinebase_Core::getUser\(\)/', $source);
            if ($isRestore) {
                continue;
            }
            return trim($match[0]);
        }
        return null;
    }

    /**
     * assertPublicUsage() returns the closure that switches the ACL on again: a caller that drops it leaves the ACL off
     * for the rest of the request
     */
    public function testResultOfAssertPublicUsageIsUsed(): void
    {
        $root = $this->_getRoot();
        $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            fn(SplFileInfo $file) => !in_array($file->getFilename(), ['vendor', 'library', 'node_modules', 'js'])
        ));
        $failures = [];
        foreach ($iterator as $file) {
            if ('php' !== $file->getExtension()) {
                continue;
            }
            $source = file_get_contents($file->getPathname());
            if (!str_contains($source, 'assertPublicUsage()')) {
                continue;
            }
            // the call is a statement of its own: "$controller->assertPublicUsage();"
            if (preg_match_all('/(?:^|[;{}])\s*[$\w:>()\-]*->assertPublicUsage\(\)\s*;/m', $source, $matches)) {
                $failures[] = substr($file->getPathname(), strlen($root) + 1) . ': ' . trim($matches[0][0], " \n;{}");
            }
        }
        $this->assertEmpty($failures, 'the result of assertPublicUsage() is dropped: ' . implode(', ', $failures));
    }
}
