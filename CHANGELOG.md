# Changelog

All notable changes are documented here. Versions follow [Semantic Versioning](https://semver.org);
this file is maintained by [release-please](https://github.com/googleapis/release-please) from
Conventional Commits.

## [2.0.0-rc.3](https://github.com/middag-io/wp-plugin-middag-boilerplate/compare/v2.0.0-rc.2...v2.0.0-rc.3) (2026-12-14)


### Bug Fixes

* **deps:** raise the framework floor to 2.0.0-rc.24 and react to 0.68 ([f2adf16](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/f2adf16ed7770c7da0852907022cec2f5f80b3c6))
* **deps:** restore the nested react dependencies in the UI lock file ([fad964d](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/fad964d937e407b6358e19a020e9fabfc2ed894c))
* **release:** attach the plugin ZIP with the built UI to each release ([bfb2290](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/bfb229088008de7b9a563c82cd0ba2f12ae2b6d2))
* **release:** refuse a dirty runtime tree when building the plugin ZIP ([9310ff7](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/9310ff758386f6059c2206fa5644ec3e83ea21eb))

## [2.0.0-rc.2](https://github.com/middag-io/wp-plugin-middag-boilerplate/compare/v2.0.0-rc.1...v2.0.0-rc.2) (2026-12-08)


### Bug Fixes

* **deps:** require framework ^2.0.0-rc.23, ui ^2.0.0-rc.9, wordpress ^2.0.0-rc.13 and @middag-io/react ^0.59.0 ([01b8fa9](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/01b8fa94bb65c83d6b83295aaa42e01d219bac90))
* **repository:** hand the widget repository's logical table name to the query builder ([afc87e9](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/afc87e976dae03e2e495d2e9c0267b653410549a))

## [2.0.0-rc.1](https://github.com/middag-io/wp-plugin-middag-boilerplate/compare/v1.0.0...v2.0.0-rc.1) (2026-12-07)


### Features

* boot through a product Kernel on the adapter's WpKernel ([20e65c7](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/20e65c75ec26aff1c63a1ccf9598c5fdf7d89c73))
* compose the plugin on middag-io/wordpress 2.0.0-rc.10 ([c4c1e3d](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/c4c1e3dddcdca48f4dc5aed30601d2bab3ae78fc))
* dispatch a WidgetCreated event to an #[AsEventListener] example ([5647b15](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/5647b15d7357f721ce4f50fe2bbfa900caba9408))
* map the admin store input with #[MapRequestPayload] ([2835e9c](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/2835e9c46f4789336d931f5207f7ad1b24cfe74c))
* redirect the admin store through generateUrl ([dcb964a](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/dcb964aaace34805103f733b52412255c816d157))
* render the admin 404 through the library's AdminPageFallbackInterface ([9096c66](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/9096c66b82d8279e8993ab0e0b34e6f9f868cee1))
* require middag-io/wordpress ^2.0.0-rc.5 and serve the admin page through its admin entry ([e5694d0](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/e5694d015d12ddd0234d98b8e26d996a39d714b2))


### Bug Fixes

* build the settings page registrar without the library's internal SettingsRegistrar ([0e0087d](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/0e0087d151968f86e426aed21440364da7efac5d))
* **deps:** bump vitest to ^4.1.12 ([6a6517b](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/6a6517b07f423af9f62235a6618051f09031db19))
* **deps:** require middag-io/framework ^2.0.0-rc.21 and middag-io/wordpress ^2.0.0-rc.10 ([a843fdf](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/a843fdfa5887694c122b9835545adcb8f31fbbf1))
* **deps:** require middag-io/wordpress ^2.0.0-rc.11 ([eefc756](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/eefc75688af1a838e82a63571c28c51231fd2681))
* **deps:** update cross-spawn to 7.1.2 and minimatch to 11.0.11 in the UI's dev tools ([81e9509](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/81e950971d55c46a2ab4c41261ff8b580a854358))
* **deps:** update vulnerable ui dev dependencies in lockfile ([5c597b6](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/5c597b6e73421d6ee2672f98f69a2203b8737efa))
* **deps:** write the UI lock with npm 10, as CI runs it ([9749e69](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/9749e69e4891fee9f16878f66161d1b26818e652))
* hook examples call add_filter and do_action, not the library's internal HookSupport ([b221cbc](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/b221cbc43cf31650e12e5698edf3c6d99c429ab4))
* init --minimal removes the listener example and keeps the admin infrastructure under src/UI ([9882d6a](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/9882d6a9de8639a0cc8203fcf4f285b2d646a604))
* let the adapter run the lifecycle on every site of a network ([6efcd85](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/6efcd85cd3ac15ff0f4a72e08299682d07742be2))
* link the admin 404 fallback to the page base, not to an example route ([e8bc821](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/e8bc821e7fb6881325262b76753c2ac4c30c074e))
* require the plugin capability for writes and the admin page, add the required CI context and a lock npm 10 can install ([14fc79c](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/14fc79c4a2a51e5a443c49a57a75f18f06014677))
* send the page nonce as X-WP-Nonce from the SPA and move to the current React package ([94a8b2f](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/94a8b2fd1638e1d20d5acb1f43bf1fdd05e480b4))
* serve the admin page through the WordPress HTTP kernel and register hooks by namespace map ([1c16fe4](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/1c16fe4cddbc3b95f3c6875d135d94a33327daa6))
* uninstall.php tolerates a checkout without the Composer autoloader ([12404b2](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/12404b2081143a043dd768d09fbf52e1c9c6be6e))

## [1.0.0](https://github.com/middag-io/wp-plugin-middag-boilerplate/compare/v0.1.0...v1.0.0) (2026-07-14)


### Features

* **api:** Widget REST controller over AbstractWpRestController ([50b7eb9](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/50b7eb9e39c13975c6e7e9617a3f3ef6642f9847))
* **core:** composition root — AppBootstrap, AppServiceProvider, Plugin boot ([11e143a](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/11e143a249213921c669683824f092b830f12174))
* **cron:** scheduled widget sync via typed CronInterval + CronHandler ([04742d7](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/04742d7a3ffd05c341a9e39625ed182e7542a5a2))
* **domain:** Widget aggregate — pure POPO + schema descriptor + service ([805d722](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/805d7220ace9c1083a94d82dea4eee219c5d3b05))
* **integration:** add Integration layer with hand-wired client and optional-vendor glue ([6bb3647](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/6bb3647a9c0a406fa7f86d64ca668ccbd48b32ee))
* **lifecycle:** grant a custom capability and add a preservation-first uninstall ([d2a53a1](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/d2a53a1b66da2a8d24b4448df9b1f9b19929e871))
* **scaffold:** composer create-project initializer + Packagist metadata ([bc2cdd9](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/bc2cdd9b7bab1f8a7efa889dbd2cae55876ab869))
* **settings:** native WordPress settings page (non-React) ([a265549](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/a265549018f9e7c58d274fe5b5b55bc1344220a4))
* **ui:** Inertia admin page via server-built PageContract + CSRF ([5a97336](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/5a9733649b7905ea2d38a26d68cfc47788deebcf))
* **ui:** React 19 + Inertia v3 IIFE build + selective registration ([7f8525a](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/7f8525a22624151d3a637198bcc6d8ff4302a1b6))
* **wordpress:** Widget persistence via framework SchemaBuilder + hooks + CPT ([376bb51](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/376bb51541567d4b0c4fd9580018aa25b958c130))


### Bug Fixes

* **ci:** green PHP + UI jobs on declared PHP 8.2 and public npm ([e60f86d](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/e60f86db89bb40224ab55dda1419979e382c885c))
* **ci:** keep the optional-vendor string guard from tripping rector ([1d1fa06](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/1d1fa066a61e85f1fff941b28ee86e7081b3b4b5))
* **release:** bump WordPress Version: header via block markers ([502f958](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/502f95829d43bcf12cadf51cd18961beea1e1146))


### Miscellaneous Chores

* release 1.0.0 ([79b005a](https://github.com/middag-io/wp-plugin-middag-boilerplate/commit/79b005aa9084ac41aee3689d5dcfba75ce610690))

## 0.1.0

- Initial reference architecture: composition root over the OSS
  framework/wordpress/ui libraries, Widget domain persisted through the framework
  schema builder, REST API, typed cron, an Inertia/React admin page and a native
  WordPress settings page, with a green PHP + UI quality gate and CI.
