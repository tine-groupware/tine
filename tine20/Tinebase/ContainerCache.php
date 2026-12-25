<?php

/**
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;

/**
 * the compiled DI container as a file with PHP code in the cache directory (kept by the opcache)
 *
 * There is one single file. It returns the key of the release and the applications it was made for: other ones may
 * have other services, it is replaced then. The setup removes it with the other caches
 * (Setup_Controller::clearCacheDir).
 *
 * @package     Tinebase
 */
class Tinebase_ContainerCache
{
    public const FILE_NAME = 'cachedTine20Container.php';
    public const CLASS_NAME = 'Tine20Container';

    protected string $_file;
    protected string $_key;

    /**
     * @param string $directory
     * @param string $release of the code
     * @param array<string> $applications
     * @param string $_class of the container in the file
     */
    public function __construct(
        string $directory,
        string $release,
        array $applications,
        protected string $_class = self::CLASS_NAME
    ) {
        sort($applications);
        $this->_file = rtrim($directory, '/') . '/' . self::FILE_NAME;
        $this->_key = sha1(json_encode([$release, $applications], JSON_THROW_ON_ERROR));
    }

    /**
     * @param string $release of the code
     * @return self|null null if Tinebase is not installed yet
     */
    public static function getForInstallation(string $release): ?self
    {
        try {
            $applications = Tinebase_Application::getInstance()->getApplications();
        } catch (Exception) {
            return null;
        }

        $directory = Tinebase_Core::getCacheDir();
        $names = [];
        /** @var Tinebase_Model_Application $application */
        foreach ($applications as $application) {
            $names[] = $application->name . ' ' . $application->version . ' ' . $application->status;
        }

        return new self(is_writable($directory) ? $directory : Tinebase_Core::getTempDir(), $release, $names);
    }

    /**
     * @return ContainerInterface|null null if there is none for this release and these applications
     */
    public function load(): ?ContainerInterface
    {
        // NOTE: a class can't be loaded twice. The file may be deleted at any time, also between is_file and include
        if (class_exists($this->_class, false) || !is_file($this->_file) || $this->_key !== @include $this->_file) {
            return null;
        }

        return new $this->_class();
    }

    /**
     * replaces the file
     *
     * @param ContainerBuilder $container has to be compiled
     */
    public function save(ContainerBuilder $container): void
    {
        $code = (new PhpDumper($container))->dump(['class' => $this->_class]) . "\nreturn '" . $this->_key . "';\n";
        // other requests must never include a part of the file
        $tempFile = $this->_file . '.' . Tinebase_Record_Abstract::generateUID();
        if (false === file_put_contents($tempFile, $code) || !rename($tempFile, $this->_file)) {
            @unlink($tempFile);
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN)) {
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                    . ' Could not write the DI container to ' . $this->_file);
            }
            return;
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($this->_file, true);
        }
    }
}
