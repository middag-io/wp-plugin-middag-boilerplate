# AGENTS.md — wp-plugin-middag-boilerplate

MIDDAG's proposed architecture for a WordPress plugin — an installable, testable REFERENCE (not a prescriptive framework) showing end to end how to compose the OSS libraries (`framework` + `wordpress` + `ui` + `@middag-io/react` via Inertia) into a real plugin. Example domain: **Widget** (own table, REST, Inertia/React page, native settings page).

**What this repo is NOT:**

- The libraries themselves live in `middag-php-framework` / `middag-php-wordpress` / `middag-php-ui` / `middag-react`.
- A plugin built from it lives in its own repository; this repo names no other plugin.

## Git

- Conventional Commits; **never** `Co-Authored-By`.
- Base branch: `main` trunk-based; releases via release-please.

## Language

Docs and commits in EN (public repo).

## Quality gates

Green before delivering: `composer check` (style + rector + stan) and the test suite (`phpunit.xml`). Fixers: `composer fix`.

## NOT in scope / do not do without permission

- Cutting releases (release-please owns versioning/changelog).
- Adding references to a specific plugin or to a proprietary package: this is the public, brand-free reference.

## Gotchas — READ before touching

1. `bin/init.php` (`composer init-plugin`) renames the plugin skeleton of a fresh clone — keep placeholders it rewrites intact.
2. This repo is didactic surface: its structure and naming are what it teaches; prefer clarity over cleverness.
