<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Integration\Core;

use Middag\WpBoilerplate\Core\Kernel;
use Middag\WpBoilerplate\Tests\Support\KernelHarness;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use wpdb;

use function Brain\Monkey\Functions\expect;
use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The plugin's lifecycle entries, without a container: activation grants the
 * capability, deactivation clears the scheduled sync and revokes the
 * capability, and uninstall removes production data only when the site owner
 * opts in, on every site of a network.
 */
final class KernelLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();
        KernelHarness::setUp();
    }

    protected function tearDown(): void
    {
        KernelHarness::tearDown();
        tearDown();
        parent::tearDown();
    }

    public function testActivateGrantsTheCapabilityToAdministratorsAndResetsTheRewriteRules(): void
    {
        KernelHarness::$options['rewrite_rules'] = ['stale' => 'rule'];

        $administrator = $this->role();
        $administrator->shouldReceive('add_cap')->once()->with(Kernel::MANAGE_CAPABILITY, true);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::activate();

        self::assertArrayNotHasKey('rewrite_rules', KernelHarness::$options);
    }

    public function testDeactivateClearsTheScheduledSyncAndRevokesTheCapability(): void
    {
        KernelHarness::$options['rewrite_rules'] = ['stale' => 'rule'];

        expect('wp_clear_scheduled_hook')->once()->with(Kernel::SYNC_HOOK);

        $administrator = $this->role();
        $administrator->shouldReceive('remove_cap')->once()->with(Kernel::MANAGE_CAPABILITY);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::deactivatePlugin();

        self::assertArrayNotHasKey('rewrite_rules', KernelHarness::$options);
    }

    public function testUninstallWithoutTheOptInKeepsTheDataAndTheCapability(): void
    {
        KernelHarness::$options['mdgbp_enabled'] = '1';

        expect('wp_clear_scheduled_hook')->once()->with(Kernel::SYNC_HOOK);
        expect('get_role')->never();
        expect('get_posts')->never();

        Kernel::uninstall();

        self::assertSame('1', KernelHarness::$options['mdgbp_enabled']);
        self::assertSame([], $this->wpdb()->queries);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUninstallWithTheOptInPurgesEverySiteOfTheNetwork(): void
    {
        \define('MDGBP_UNINSTALL_PURGE', true);

        foreach (['mdgbp_enabled', 'mdgbp_api_key', 'mdgbp_sync_interval'] as $option) {
            KernelHarness::$options[$option] = 'set';
        }

        when('is_multisite')->justReturn(true);
        when('get_sites')->justReturn([1, 2]);

        /** @var list<int> $switched */
        $switched = [];
        when('switch_to_blog')->alias(static function (int $blogId) use (&$switched): bool {
            $switched[] = $blogId;

            return true;
        });
        expect('restore_current_blog')->twice()->andReturn(true);

        expect('wp_clear_scheduled_hook')->twice()->with(Kernel::SYNC_HOOK);
        when('get_posts')->justReturn([11]);
        expect('wp_delete_post')->twice()->with(11, true);

        $administrator = $this->role();
        $administrator->shouldReceive('remove_cap')->twice()->with(Kernel::MANAGE_CAPABILITY);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::uninstall();

        self::assertSame([1, 2], $switched);
        self::assertSame(
            ['DROP TABLE IF EXISTS `wp_mdgbp_widget`', 'DROP TABLE IF EXISTS `wp_mdgbp_widget`'],
            $this->wpdb()->queries,
        );
        foreach (['mdgbp_enabled', 'mdgbp_api_key', 'mdgbp_sync_interval', 'mdgbp_schema_version'] as $option) {
            self::assertArrayNotHasKey($option, KernelHarness::$options);
        }
    }

    /**
     * @return MockInterface&object
     */
    private function role(): MockInterface
    {
        return Mockery::mock('WP_Role');
    }

    private function wpdb(): wpdb
    {
        $wpdb = $GLOBALS['wpdb'];
        self::assertInstanceOf(wpdb::class, $wpdb);

        return $wpdb;
    }
}
