# Contributing

Thanks for your interest in contributing to `middag-io/wp-boilerplate`, MIDDAG's
reference WordPress plugin built on the OSS libraries
([`middag-io/framework`](https://github.com/middag-io/middag-php-framework),
[`middag-io/wordpress`](https://github.com/middag-io/middag-php-wordpress) and
`middag-io/ui`).

## Getting started

Requirements: PHP 8.3+, Composer 2 and, for the React page, Node.js.

```bash
git clone https://github.com/middag-io/wp-plugin-middag-boilerplate
cd wp-plugin-middag-boilerplate
composer install
```

All dependencies resolve from Packagist and npm; no private infrastructure or
credentials are required. `composer.lock` is committed, so CI and contributors
install the same resolution.

## Quality gates

Every change must pass:

```bash
composer check   # PHP-CS-Fixer (dry-run) + Rector (dry-run) + PHPStan
composer test    # PHPUnit
```

Auto-fix style and Rector findings with `composer fix`.

CI also runs the OSS purity check of `middag-io/actions`: `composer.json`, the
runtime packages of `composer.lock` and every import under `src/` must be the
plugin's own, PHP core or an allowed OSS package. A red fixture under
`tests/fixtures/purity-outside-allowlist` proves the check fails.

## Commit and PR conventions

- [Conventional Commits](https://www.conventionalcommits.org/): `type(scope): description`.
  Types: `feat`, `fix`, `chore`, `docs`, `style`, `refactor`, `perf`, `test`,
  `build`, `ci`, `revert`.
- Keep pull requests focused. Update tests and docs alongside code.
- Releases are automated by [release-please](https://github.com/googleapis/release-please)
  from commits merged to `main`, never by a manual tag.

## Contacts

- Open source questions: **opensource@middag.io**.
- Professional services (custom plugins, support): **services@middag.io**.
- Vulnerabilities: see [SECURITY.md](SECURITY.md) (**security@middag.io**).

## Code of conduct

This project has a [Code of Conduct](CODE_OF_CONDUCT.md). By participating you
agree to uphold it; the reporting contact is listed there.
