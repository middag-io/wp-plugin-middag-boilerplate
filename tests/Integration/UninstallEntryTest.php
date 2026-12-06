<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * uninstall.php on a checkout without `composer install`: deleting the plugin
 * must not fatal on the missing autoloader, and the derived state (the
 * scheduled sync) is still cleared, as the main file tolerates the same
 * checkout with an admin notice.
 */
final class UninstallEntryTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        setUp();

        $this->dir = sys_get_temp_dir() . '/mdgbp-uninstall-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        copy(\dirname(__DIR__, 2) . '/uninstall.php', $this->dir . '/uninstall.php');
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/uninstall.php');
        @rmdir($this->dir);
        tearDown();
        parent::tearDown();
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWithoutTheAutoloaderUninstallClearsTheScheduledSyncAndDoesNotFatal(): void
    {
        \define('WP_UNINSTALL_PLUGIN', 'middag-boilerplate/middag-boilerplate.php');

        expect('wp_clear_scheduled_hook')->once()->with('mdgbp_sync');

        require $this->dir . '/uninstall.php';

        self::assertFalse(is_file($this->dir . '/vendor/autoload.php'));
    }
}
