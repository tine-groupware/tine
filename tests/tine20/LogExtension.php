<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2012-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Logs start, end and time of each test, see scripts/test/phpunitTestRuntimeLogAnalyzer.php
 */
class LogExtension implements Extension
{
    public ?float $startTime = null;

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $facade->registerSubscribers(
            new class ($this) implements PreparationStartedSubscriber {
                public function __construct(private readonly LogExtension $extension)
                {
                }

                public function notify(PreparationStarted $event): void
                {
                    $this->extension->startTime = microtime(true);
                    Tinebase_Core::getLogger()->info('LogExtension [PHPUnit] Starting test: '
                        . $event->test()->name());
                }
            },
            new class ($this) implements FinishedSubscriber {
                public function __construct(private readonly LogExtension $extension)
                {
                }

                public function notify(Finished $event): void
                {
                    Tinebase_Core::getLogger()->info('LogExtension [PHPUnit] End test: '
                        . $event->test()->name() . ' / Time: ' . (microtime(true) - $this->extension->startTime));
                }
            },
        );
    }
}
