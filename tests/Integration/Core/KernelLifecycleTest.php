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
 * capability, deactivation revokes it (on every site for a network
 * deactivation), and uninstall removes the plugin's data only when the site
 * owner opts in, on every site of a network. The adapter's own cleanup (the
 * queue, the recurring schedule, the failure table) is the library's and is
 * proven there; the smoke proves it on a real site.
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

    public function testDeactivateRevokesTheCapability(): void
    {
        KernelHarness::$options['rewrite_rules'] = ['stale' => 'rule'];

        expect('get_sites')->never();

        $administrator = $this->role();
        $administrator->shouldReceive('remove_cap')->once()->with(Kernel::MANAGE_CAPABILITY);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::deactivate();

        self::assertArrayNotHasKey('rewrite_rules', KernelHarness::$options);
    }

    public function testANetworkDeactivationRevokesTheCapabilityOnEverySite(): void
    {
        when('is_multisite')->justReturn(true);
        // Every site, past get_sites()'s default page of 100.
        expect('get_sites')->once()->with(['fields' => 'ids', 'number' => 0, 'network_id' => 1])->andReturn(['1', '2', '101']);

        /** @var list<int> $switched */
        $switched = [];
        when('switch_to_blog')->alias(static function (int $blogId) use (&$switched): bool {
            $switched[] = $blogId;

            return true;
        });
        expect('restore_current_blog')->times(3)->andReturn(true);

        $administrator = $this->role();
        $administrator->shouldReceive('remove_cap')->times(3)->with(Kernel::MANAGE_CAPABILITY);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::deactivate(true);

        self::assertSame([1, 2, 101], $switched);
    }

    public function testASiteDeactivationOnANetworkCleansTheCurrentSiteOnly(): void
    {
        when('is_multisite')->justReturn(true);
        expect('get_sites')->never();
        expect('switch_to_blog')->never();

        $administrator = $this->role();
        $administrator->shouldReceive('remove_cap')->once()->with(Kernel::MANAGE_CAPABILITY);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::deactivate(false);

        $this->addToAssertionCount(Mockery::getContainer()->mockery_getExpectationCount());
    }

    public function testUninstallWithoutTheOptInKeepsTheDataAndTheCapability(): void
    {
        KernelHarness::$options['mdgbp_enabled'] = '1';
        KernelHarness::$options['mdgbp_last_sync'] = ['active' => 1, 'at' => '2026-12-07 00:00:00'];

        expect('get_role')->never();
        expect('get_posts')->never();

        Kernel::uninstall();

        self::assertSame('1', KernelHarness::$options['mdgbp_enabled']);
        self::assertArrayHasKey('mdgbp_last_sync', KernelHarness::$options);
        foreach ($this->wpdb()->queries as $query) {
            self::assertStringNotContainsString('mdgbp_widget', $query);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUninstallWithTheOptInPurgesEverySiteOfTheNetwork(): void
    {
        \define('MDGBP_UNINSTALL_PURGE', true);

        foreach (['mdgbp_enabled', 'mdgbp_api_key', 'mdgbp_sync_interval', 'mdgbp_last_sync'] as $option) {
            KernelHarness::$options[$option] = 'set';
        }

        when('is_multisite')->justReturn(true);
        expect('get_sites')->once()->with(['fields' => 'ids', 'number' => 0])->andReturn([1, 2]);

        /** @var list<int> $switched */
        $switched = [];
        when('switch_to_blog')->alias(static function (int $blogId) use (&$switched): bool {
            $switched[] = $blogId;

            return true;
        });
        expect('restore_current_blog')->twice()->andReturn(true);

        when('get_posts')->justReturn([11]);
        expect('wp_delete_post')->twice()->with(11, true);

        $administrator = $this->role();
        $administrator->shouldReceive('remove_cap')->twice()->with(Kernel::MANAGE_CAPABILITY);
        when('get_role')->alias(static fn (string $role): ?object => $role === 'administrator' ? $administrator : null);

        Kernel::uninstall();

        self::assertSame([1, 2], $switched);
        self::assertSame(
            ['DROP TABLE IF EXISTS `wp_mdgbp_widget`', 'DROP TABLE IF EXISTS `wp_mdgbp_widget`'],
            array_values(array_filter($this->wpdb()->queries, static fn (string $query): bool => str_contains($query, 'mdgbp_widget'))),
        );
        foreach (['mdgbp_enabled', 'mdgbp_api_key', 'mdgbp_sync_interval', 'mdgbp_last_sync', 'mdgbp_schema_version'] as $option) {
            self::assertArrayNotHasKey($option, KernelHarness::$options);
        }
    }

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
