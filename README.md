# wp-plugin-middag-boilerplate

**MIDDAG's proposed architecture for a WordPress plugin.** It is an installable,
testable reference — not a prescriptive framework. It shows, end to end, how to
compose MIDDAG's OSS libraries (`framework` + `wordpress` + `ui` +
`@middag-io/react`) into a real plugin. You are free to follow all of it, take a
single layer, or ignore React entirely.

Example domain: **Widget** — a minimal aggregate persisted in its own table,
exposed over REST, listed on an Inertia/React page and configured through a
native WordPress settings page.

---

## Start a new plugin

Clone the repository and let the initializer rebrand it:

```bash
git clone https://github.com/middag-io/wp-plugin-middag-boilerplate.git my-plugin
cd my-plugin
composer install
composer init-plugin
```

`composer init-plugin` runs `bin/init.php`: it prompts for the plugin's
identity, rewrites every token across the tree, renames the main file,
normalizes code style, and then deletes itself so the new project carries no
scaffolding residue. The OSS library dependencies are left intact: the
generated plugin keeps consuming them. Start a fresh history afterwards
(`rm -rf .git && git init`) if the plugin is a new project.

The initializer is idempotent-safe and, in a non-TTY shell with no `--answers`,
prints a notice and does nothing, so an unattended `composer install` never hangs.

---

## Installation (fresh clone, no MIDDAG credentials)

The OSS libraries resolve from the **public Packagist** — no `auth.json`, no Satis.

```bash
composer install          # framework + wordpress (+ ui transitive) from Packagist
cd ui && npm install       # React 19 + Inertia v3 + @middag-io/react
npm run build:wp           # generates ../assets/dist/app.js + style.css (IIFE)
```

Activate the plugin in wp-admin: the `wp_mdgbp_widget` table is created on
activation, and the "MIDDAG Boilerplate" menu appears with the **Widgets**
(React) and **Settings** (native) pages.

Quality:

```bash
composer check   # php-cs-fixer + rector + phpstan (level 6, no baseline)
composer test    # phpunit — Unit + Integration
cd ui && npm run typecheck && npm run lint && npm run test
```

Requirements: PHP 8.3 or newer; `middag-io/wordpress` `^2.0.0-rc.13`, `middag-io/framework` `^2.0.0-rc.24` and `middag-io/ui` `^2.0.0-rc.9` during the 2.0 release candidates (stable `^2.0` once they ship), and `@middag-io/react` `^0.68.0` for the admin UI (floors in `composer.json` and `ui/package.json`); WordPress 7.0 or 7.1, on MySQL or MariaDB. Action Scheduler is optional: without it the queue runs on WP-Cron.

Smoke test on a real WordPress and a real database (the suites above run on mocks):

```bash
WORDPRESS_DB_HOST=127.0.0.1:3306 WORDPRESS_DB_NAME=wordpress \
WORDPRESS_DB_USER=wordpress WORDPRESS_DB_PASSWORD=wordpress \
bin/wp-smoke.sh 7.1
```

It needs `php`, `curl`, `unzip` and `wp-cli`, and a database used for nothing else (it is reset). The script installs the newest patch release of the WordPress major, links this checkout and activates the plugin. Then it proves, over HTTP and WP-CLI:

- the admin page: a widget posted with and without the nonce (form-urlencoded with an apostrophe, and JSON), 405 for a wrong method, the plugin's 404 fallback for an unknown admin path;
- REST: 401 for an anonymous caller, 403 for a Subscriber, 401 for a cookie request without the `wp_rest` nonce, 201 and the list for an administrator;
- the settings page: rendered, saved through `options.php`, refused to a Subscriber;
- the queue: the recurring WP-Cron event enqueues the sync, the queued run records it, `wp mdgbp recurring run SyncWidgets` runs it now, and the failure table stays empty.

With `SMOKE_PLUGIN_ZIP=<path>` it installs the plugin from that ZIP (see
[Release](#release)) instead of linking this checkout, and also checks that the
admin page enqueues the built UI and that WordPress serves it. CI runs it that
way, on the ZIP of `bin/build-zip.sh`, on WordPress 7.0 and 7.1, on MySQL 8.4
and MariaDB 11.4.

---

## The identity knobs (what `bin/init.php` rewrites)

Rebranding the plugin means changing **five** independent identities. `bin/init.php`
does all of it; the table is the map of what changes if you ever do it by hand.

| Knob | Value here | Kind | Derives / appears in |
|---|---|---|---|
| **slug** (kebab) | `middag-boilerplate` | chosen | `extra.installer-name` → installed folder, text domain, main filename `<slug>.php`, REST namespace (`<slug>/v1`), React mount id (`<slug>-app`), `ui` package name, `.pot` target, and the const prefix `MIDDAG_BOILERPLATE` = `upper(slug)` |
| **PSR-4 namespace** (PascalCase) | `Middag\WpBoilerplate\` → `src/` | chosen | every class; and the Vite IIFE global (`MiddagWpBoilerplate` = the namespace concatenated) |
| **short prefix** (snake) | `mdgbp` | chosen (abbrev.) | tables `mdgbp_widget` and `mdgbp_messenger_failures`, CPT `mdgbp_note`, capability `mdgbp_manage`, option keys, the WP-CLI root (`wp mdgbp ...`), and the uninstall const `MDGBP_UNINSTALL_PURGE` = `upper(prefix)` |
| **display name** | `MIDDAG Boilerplate` | chosen | Plugin header name, admin menu + page titles |
| **Composer package** | `middag-io/wp-boilerplate` | chosen | `composer.json` name, release-please config |

> The namespace and the short prefix are **NOT derivable** from the slug — both are
> free choices, which is why a naive find-and-replace on the slug alone leaves the
> `mdgbp_*` table/option/cap tokens and the `MiddagWpBoilerplate` Vite global behind.
> Use `bin/init.php`; it covers all five (plus the repo URL and optional author/description).

The **repository** name (`wp-plugin-middag-boilerplate`) ≠ the **installed folder**
(`middag-boilerplate`): the `wp-plugin-` prefix disambiguates the repo within the
org, and `installer-name` governs the install path.

> The OSS library identities (`middag-io/framework`, `middag-io/wordpress`,
> `@middag-io/react`, and the `Middag\Framework\*` / `Middag\WordPress\*`
> namespaces) are **distinct** from the boilerplate's own tokens and are never
> rewritten — the generated plugin keeps depending on them.

---

## The rule: `src/` (PHP) vs `ui/` (visual)

- **`src/`** — ALL the PHP, subdivided **by LAYER** (never `includes/admin/public`):
  - `Core/` — composition root. `final class Kernel extends WpKernel` (the
    adapter's base kernel) supplies the plugin's values: `WpPluginOptions`
    (plugin file, component name, table prefix, schema version, capability
    map), the `PluginFacade`, `PluginHookFacade` and `PluginModel` slots, the
    module row the framework's `ServiceDiscovery` reads, the explicit
    definitions of `services()` and the entry hooks of `wire()`. The base kernel
    owns the boot, the container, the failure boundary and the lifecycle.
  - `Domain/` — pure DDD, **zero WordPress**. Entity + enum + DTO + service +
    schema descriptor (`#[Table]`/`#[Column]`), and the commands of the bus
    (`Command/SyncWidgets`, a `#[RecurringCommand]`).
  - `WordPress/` — the ONLY namespace that touches the WP API/`$wpdb`: repository
    (built on the framework's `AbstractRepository`), mapper, hook classes
    (`HookRegisterInterface`, registered at boot by the adapter), event
    listeners, message handlers (`Message/`), settings.
  - `Api/V1/` — REST controllers built on `AbstractWpRestController`: they
    list their routes and declare their access with `#[Auth]`.
  - `Integration/<Vendor>/` — outbound third-party integrations. A client
    sits behind an interface that discovery aliases to it and takes the HTTP
    port by injection (Symfony's `HttpClientInterface`, which the adapter binds
    to the framework's guarded client over the WordPress HTTP API; no SDK, no
    `new` of a client); a service maps the result into the domain. The `OptionalVendor/` subtree
    shows the guarded pattern for glue that `extends` a base only present when a
    third-party plugin is active (see "Lifecycle & data").
  - `UI/` — Inertia page controllers (they build the `PageContract` in PHP),
    their request DTOs and the admin fallback.

Every class under `src/` is a service found by the framework's
`ServiceDiscovery` (autowired and autoconfigured, as Symfony's resource loader
does), except the `exclude` globs of `Kernel::moduleDirectories()`: the
framework's defaults (`Entity`, `Dto`, `Domain/Model`), `Core/`, `Event/`
directories and `Integration/OptionalVendor/`. An interface with one
implementation is aliased to it. No class name suffix decides anything.
- **`ui/`** — React + Inertia + `@middag-io/react` + Vite → IIFE in `assets/dist/`.

**The UI is optional.** A plugin WITHOUT a rich interface has neither `ui/` nor
`src/UI/` — delete both folders and the plugin stays valid (Domain + WordPress + Api).

---

## Two UIs, one menu (it is not 100% React)

The boilerplate shows both WordPress admin worlds under the same menu:

- **Widgets** — an Inertia/React SPA. The PHP (`WidgetPageController` + the `ui`
  lib's `PageBuilder`) builds the entire `PageContract`; the React `<ContractPage>`
  renders it. Single flow (no separate `contractKey`/`contractData`). The React
  side registers ONLY the shell + the blocks it uses (`registerBlock`), never
  `registerDefaults()` — forbidden in the IIFE build.
- **Settings** — a native WordPress page (Settings API), server-rendered, ZERO
  React, via `Middag\WordPress\Settings` (Tab → Section → Field).

---

## Open source only, and where a plugin plugs in

The boilerplate depends only on the open-source `middag-io/framework`,
`middag-io/wordpress` and `middag-io/ui` (plus their Symfony and PSR
dependencies) and uses no generated facades: it stays installable by any
developer from the public Packagist. The CI's OSS purity job enforces it with
an allowlist: `composer.json`, every runtime package of the committed
`composer.lock` and every import under `src/` must be the plugin's own, PHP
core or an allowed package, and a red fixture proves the gate fails outside
it. `NoInternalLibraryApiTest` adds that every library class `src/` names is
`@api`.

A plugin built from it adds its own services at two points, without touching
the rest of the architecture:

- **Access.** Every admin and REST route declares `#[Auth]`; the framework's
  access gate decides login, then capability, then the nonce, and the adapter
  answers 401 or 403. The capability is a domain key (`widgets.manage`) of the
  kernel's capability map, which turns it into the WordPress capability
  `mdgbp_manage`; the map's capabilities come from the `CapabilityRegistrar`
  that grants them (`declared()`), so the two cannot drift. A plugin that
  accepts bearer tokens sets `bearerTokenCheck` in `WpPluginOptions`; a public
  route declares `#[Auth(login: false)]` on its action. The boilerplate has
  none: the widget list is the plugin's data.
- **Composition.** `Kernel::services()` is where a plugin registers its own
  explicit definitions; they win over discovery.

The admin surface is the library's; the plugin supplies only its values:

- **The admin page.** The library registers the router and the admin entry
  (`AdminRouteRegistrar`) itself, on the plugin's HTTP kernel and its access
  gate, and refuses a definition that points it elsewhere. `wire()` only adds
  the menu page on `admin_menu`, with the domain capability key
  `widgets.manage`, and calls `Kernel::handle()` on `admin_init`. A plugin
  changes what a path of its page that no route answers renders by binding its
  own `AdminPageFallbackInterface` in `services()`, as the boilerplate does
  with `UI/AdminPageFallback`. Its 404 appears without the admin shell: the
  entry wraps only a 200 HTML response, so the fallback's body is the whole
  page.
- **The nonce on the admin page.** The adapter shares it as the page's
  `csrfToken` prop once the gate granted the page; the SPA sends it back in
  `X-WP-Nonce`.
- **The settings page.** The library's `SettingsPageRegistrar` makes the
  `options.php` save check the plugin's capability, gives it to the menu, and
  asks the gate before the page renders.

The boundary is a dependency-injection seam, not a fork.

---

## Vendor isolation (a concern of a shipped plugin, not demonstrated here)

This boilerplate **does not run Strauss**. Prefixing only Symfony DI would be
incoherent: `middag-io/framework` exposes Symfony DI types in its public API
(`BootstrapInterface::configure(ContainerBuilder)`) and is not prefixed along with
them, so an app that prefixed only the DI would break the interface implementation.

Isolating the vendor for real (to coexist with other plugins that bundle a
different Symfony) means scoping the **entire graph** — `framework` + Symfony +
PSR — with **PHP-Scoper** in the plugin's build. That is a build concern,
deliberately out of scope for this reference to keep it coherent and simple.

> **`Middag\Framework` collision across multiple plugins:** same case — resolved
> by PHP-Scoper in the plugin's build, documented here, not demonstrated.

---

## Demonstrates vs. Freedom

**The boilerplate DEMONSTRATES:** one plugin `Kernel` on the adapter's
`WpKernel`; service discovery with `exclude` globs and single-interface
aliases; hook classes registered at boot; an event object dispatched to an
`#[AsEventListener]` (beside a `HookManager` string hook and a WordPress
action); a table created and upgraded from `#[Table]` by the kernel's schema
version; admin routes declared with `#[Route]` (methods always declared),
dispatched through the kernel with `#[Auth]` and the nonce checked by its
access gate, input mapped by `#[MapRequestPayload]`, the library's 405 for a
wrong method and the plugin's `AdminPageFallbackInterface` 404 for a path no
route answers, and redirects built with `generateUrl()`; REST routes whose
access is the same gate, read from `#[Auth]`; a recurring command on the bus
(`#[RecurringCommand]`), routed to the async transport with a durable failure
table and the `wp mdgbp failed|recurring` operator commands; an injected HTTP
client; SELECTIVE block registration; a native settings page behind the gate;
an `Integration/` layer with a guarded optional-vendor glue class; custom
capabilities; a preservation-first uninstall.

**You are FREE to:** choose the module rows and their `exclude` globs; which blocks/shells to register;
add a bearer token check; route more commands to the queue or run them inline;
add CPTs/routes/pages; or ignore Inertia/React and use a single layer. The
libraries are a menu, not a mandate.

---

## Lifecycle & data: activation, capabilities, uninstall

The main file registers three entries and nothing else: `Kernel::init` on
`plugins_loaded`, `Kernel::activate` as the activation hook and
`Kernel::deactivate` as the deactivation hook; `uninstall.php` calls
`Kernel::uninstall()`. None of them builds the container in the activation or
uninstall request. On multisite the adapter runs each one on every site the
plugin is on: a network activation installs every site of the network (and a
site created later), a network deactivation deactivates them (a site that
activated the plugin by itself keeps it), and the uninstall cleans every site.
The plugin's `onActivate()`, `onDeactivate()` and `onUninstall()` run once per
site and loop over none.

- **Schema.** The kernel brings the `widget` table (`wp_mdgbp_widget`) up to the
  schema version on activation and at boot, from the `#[Table]` class listed in
  `schemaClasses()`. Raise the version with every schema change.
- **Capabilities.** `onActivate()` grants the plugin's capability through the
  adapter's `CapabilityRegistrar`, from one role map; `onDeactivate()` revokes
  it. The capability map of `WpPluginOptions` turns the `widgets.manage` key an
  `#[Auth]` names into that capability.
- **The queue and the schedule.** Activation schedules the hourly reconcile
  that writes the recurring plan to WP-Cron; deactivation parks the queued
  messages and clears the schedule; activation restores them.
- **A failed boot** leaves the plugin inert, writes one critical log line and
  shows an administrator notice; WordPress keeps running.
- **Uninstall** (run only on DELETE) is PRESERVATION-FIRST: by default it removes
  only derived state (the container dump, the queued messages, the recurring
  schedule and the failure table, all removed by the adapter), and destroys
  the plugin's data (the widget table, the notes, the options, the capability)
  ONLY when the owner opts in with `define('MDGBP_UNINSTALL_PURGE', true)`. On
  multisite both run on every site. The purge needs no service, so it runs in
  `onUninstall()` without booting; a plugin whose uninstall needs its services
  lists the adapter's `PluginUninstallInterface` in `hostEntries()`.
- **Container dump.** The compiled container is cached as PHP under
  `wp-content/uploads/middaglib-cache/`. The library writes an `ABSPATH` guard
  and deny files (`index.php`, `.htaccess`, `web.config`) there, which covers
  Apache and IIS. nginx reads none of them; add the rule to the site's server
  block:

  ```nginx
  location ~* /wp-content/uploads/middaglib-cache/ {
      deny all;
      return 403;
  }
  ```

---

## i18n: English-first

Every user-facing string is wrapped in a WordPress i18n call
(`__()` / `esc_html__()`, text domain `middag-boilerplate` = the slug) and the
**msgid IS the English text** — never a pre-translated literal. Translations live
in `languages/` as `.po` / `.mo`; regenerate the `.pot` with `composer i18n:pot`.
English-first keeps msgids stable across locales and lets any translator start
from the source string.

---

## Release

`release-please` maintains `CHANGELOG.md` and the version from Conventional
Commits, bumping two places in the main plugin file in the release PR:

- `MIDDAG_BOILERPLATE_VERSION` — annotated inline with `// x-release-please-version`.
- The WordPress `Version:` header — wrapped in `x-release-please-start-version`
  / `x-release-please-end` block markers on their own lines.

The header needs the block-marker form, not an inline comment. WordPress parses
the header literally — `_cleanup_header_comment()` strips only a trailing `*/`
or `?>`, never `//` — so an inline `// x-release-please-version` would corrupt
the version to `1.2.3 // x-release-please-version` in the admin plugin list and
update checks. `PluginHeaderTest` guards this: it parses the header exactly like
WordPress and fails if it is not a clean semver matching the const.

### The plugin ZIP of a release

Every GitHub release from 2.0.0-rc.3 on carries an installable plugin ZIP,
`middag-boilerplate-<version>.zip`, attached by the `plugin-zip` job of the
release workflow (earlier releases have no ZIP). It holds the built admin UI (`assets/dist/app.js` and
`style.css`) and the production `vendor/` tree, under one `middag-boilerplate/`
folder: upload it in wp-admin (Plugins → Add New → Upload) or run
`wp plugin install middag-boilerplate-<version>.zip --activate`. No Composer or
Node.js is needed on the site. Sources, tests and dev tools are not in it.

Build the same ZIP yourself with the script the release uses:

```bash
bin/build-zip.sh            # writes dist/middag-boilerplate-<version>.zip
bin/build-zip.sh /tmp/out   # or into another folder
```

It needs `php`, `git`, `composer`, `node`/`npm`, `zip` and `unzip`. It builds
`ui/` (`npm ci` + `npm run build:wp`), copies the tracked runtime files of the
checkout, runs `composer install --no-dev --optimize-autoloader` in a staging
folder (your own `vendor/` is left alone) and prints the ZIP path.
Only tracked files are shipped, so it stops when `src/`, `templates/`,
`languages/` or another runtime file has uncommitted changes or untracked
files; commit them first, or set `ALLOW_DIRTY=1` to build anyway (untracked
files are then left out of the ZIP).

---

## Roadmap

- **WordPress.org publishing — for plugins built from it, not this boilerplate.** The release
  path a plugin needs (release-please + the `Version:` / `readme.txt`
  `Stable tag` bump mechanism above, a `readme.txt` in WordPress.org format, and
  an SVN deploy step — e.g. `10up/action-wordpress-plugin-deploy` — with an
  `assets/` dir for banner, icon and screenshots) is the pattern plugins
  generated from this boilerplate inherit for their own WordPress.org submission.
  This boilerplate stays installable (zip / `git clone`) as a live
  demo of the MIDDAG framework, but it is **not** itself a directory candidate:
  WordPress.org review rejects reference-architecture / framework plugins that
  provide no standalone end-user value. Ship it as a demo; list the real
  plugins.

---

## Contacts

- Questions about the open-source libraries and this boilerplate, and conduct
  reports: **opensource@middag.io**.
- Professional services (custom plugins, support): **services@middag.io**.
- Vulnerabilities: see [`SECURITY.md`](SECURITY.md) (**security@middag.io**);
  never a public issue.

Contributions: [`CONTRIBUTING.md`](CONTRIBUTING.md) and the
[Code of Conduct](CODE_OF_CONDUCT.md).

---

## License

Apache-2.0: see [`LICENSE`](LICENSE). The same license is declared in the
plugin header and in `composer.json`. Versions already distributed under
GPL-3.0-or-later stay under it for those who received them.

A plugin generated from this boilerplate sets its own license. Apache-2.0 is
compatible with GPL-3.0 (not with GPL-2.0), so a plugin bound for the
WordPress.org directory can be released under GPL-3.0-or-later.
