<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\WordPress\Settings;

use Middag\Framework\Http\Attribute\Auth;
use Middag\WordPress\Settings\Enum\FieldType;
use Middag\WordPress\Settings\Field;
use Middag\WordPress\Settings\Section;
use Middag\WordPress\Settings\SettingsPageRegistrar;
use Middag\WordPress\Settings\Tab;
use Middag\WpBoilerplate\Core\Kernel;

/**
 * A native WordPress settings page: server-rendered, no React.
 *
 * Proves the boilerplate is not only React: the adapter's Settings API layer
 * (Tab, Section, Field and FieldType) wires `register_setting()`,
 * `add_settings_section()` and `add_settings_field()` and renders fields
 * through the library's FieldRenderer. It lives under the same plugin menu as
 * the Inertia "Widgets" page: one plugin, two admin idioms.
 *
 * Access is the plugin's `widgets.manage` key, declared on this class with
 * `#[Auth]`. The library's {@see SettingsPageRegistrar} (from the container)
 * makes the `options.php` save check the mapped capability, gives it to the
 * menu, and calls the framework gate before {@see renderPage()} renders.
 * The option group and its options are the plugin's own; the registrar
 * refuses WordPress's groups and options.
 *
 * Fields declare the persisted option name, the control type and, for a
 * Select, the choices; the type's default sanitizer runs on save.
 */
#[Auth(capabilities: [Kernel::MANAGE_KEY])]
final readonly class WidgetSettings
{
    public const string PAGE = 'middag-boilerplate-settings';

    public const string OPTION_GROUP = 'middag_boilerplate';

    /** The options the page stores; the opt-in uninstall purge removes them. */
    public const array OPTIONS = ['mdgbp_enabled', 'mdgbp_api_key', 'mdgbp_sync_interval'];

    private const string TAB = 'general';

    public function __construct(private SettingsPageRegistrar $registrar) {}

    /**
     * @return list<Tab>
     */
    public function tabs(): array
    {
        return [
            new Tab(self::TAB, 'General', [
                new Section('mdgbp_general', 'General', [
                    new Field('mdgbp_enabled', 'Enable widgets', FieldType::Checkbox, default: '0'),
                    new Field('mdgbp_api_key', 'API key', FieldType::Password),
                    new Field('mdgbp_sync_interval', 'Sync interval', FieldType::Select, default: 'hourly', options: [
                        'hourly' => 'Hourly',
                        'twicedaily' => 'Twice daily',
                        'daily' => 'Daily',
                    ]),
                ]),
            ]),
        ];
    }

    /**
     * Register the settings and fields with WordPress. Wire on `admin_init`.
     */
    public function register(): void
    {
        $this->registrar->register(self::PAGE, self::OPTION_GROUP, $this->tabs(), Kernel::MANAGE_KEY);
    }

    /**
     * Add the page under the plugin's menu. Wire on `admin_menu`.
     */
    public function addPage(string $parentSlug): void
    {
        $this->registrar->addPage(
            $parentSlug,
            self::PAGE,
            __('MIDDAG Boilerplate Settings', 'middag-boilerplate'),
            __('Settings', 'middag-boilerplate'),
            Kernel::MANAGE_KEY,
            self::class,
            'renderPage',
            $this->renderPage(...),
        );
    }

    /**
     * The page: the standard WordPress options form. The registrar already
     * added the sections and fields under the tab's page slug, and the gate
     * granted `widgets.manage` before this runs.
     */
    public function renderPage(): void
    {
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('MIDDAG Boilerplate Settings', 'middag-boilerplate') . '</h1>';
        echo '<form method="post" action="options.php">';
        settings_fields(self::OPTION_GROUP);
        do_settings_sections(self::PAGE . '-' . self::TAB);
        submit_button();
        echo '</form>';
        echo '</div>';
    }
}
