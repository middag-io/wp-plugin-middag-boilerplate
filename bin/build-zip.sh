#!/usr/bin/env bash
#
# Builds the installable plugin ZIP: the PHP runtime files, the production
# Composer vendor tree and the built admin UI, under one top folder named
# after the plugin slug.
#
# Usage: bin/build-zip.sh [output-dir]
#
# The release workflow runs this script on the release tag and attaches the
# ZIP to the GitHub release; CI runs it on every change and installs the ZIP
# on a real WordPress. Run it the same way to build the ZIP yourself.
#
# Steps:
#   1. builds ui/ (npm ci + npm run build:wp) into assets/dist/;
#   2. copies the tracked runtime files of this checkout (the main plugin
#      file, uninstall.php, src/, templates/, languages/, composer.json,
#      composer.lock, LICENSE, README.md, CHANGELOG.md) and assets/dist/ into
#      a staging folder;
#   3. runs `composer install --no-dev --optimize-autoloader` in the staging
#      folder, so the vendor tree of this checkout (with its dev tools) is
#      never shipped and never changed;
#   4. zips the staging folder as <output-dir>/<slug>-<version>.zip and prints
#      its path, the only line written to stdout (build logs go to stderr).
#
# The slug is extra.installer-name of composer.json (the installed folder
# name); the version is the Version: header of <slug>.php. Needs php, git,
# composer, node, npm, zip and unzip on the PATH. Set SKIP_UI_BUILD=1 to
# reuse an existing assets/dist/ build.
#
# Only tracked files are shipped, so the script stops when a runtime path has
# uncommitted changes or untracked files: a new class left out of `git add`
# would be missing from the ZIP and fatal on autoload. Commit them first, or
# set ALLOW_DIRTY=1 to build anyway.

set -euo pipefail

die() {
    echo "build-zip: $*" >&2
    exit 1
}

for tool in php composer zip unzip git; do
    command -v "$tool" >/dev/null || die "$tool is required"
done

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
out_dir="${1:-$root/dist}"

slug="$(php -r '
    $composer = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
    echo $composer["extra"]["installer-name"] ?? "";
' "$root/composer.json")"
[[ "$slug" =~ ^[a-z0-9]+(-[a-z0-9]+)*$ ]] || die "composer.json extra.installer-name is not a slug: '$slug'"
main_file="$slug.php"
[[ -f "$root/$main_file" ]] || die "the main plugin file $main_file does not exist"

version="$(php -r '
    $header = (string) file_get_contents($argv[1], false, null, 0, 8192);
    if (preg_match("/^[ \t\/*#@]*Version:(.*)$/mi", $header, $m) === 1) {
        echo trim($m[1]);
    }
' "$root/$main_file")"
[[ "$version" =~ ^[0-9A-Za-z.+-]+$ ]] || die "the Version: header of $main_file is not a version: '$version'"

runtime_paths=(
    "$main_file" uninstall.php src templates languages
    composer.json composer.lock LICENSE README.md CHANGELOG.md
)

# The ZIP holds tracked files only (step 2): refuse a working tree whose
# runtime paths differ from what is committed, unless told otherwise.
dirty="$(cd "$root" && git status --porcelain --untracked-files=all -- "${runtime_paths[@]}")"
if [[ -n "$dirty" ]]; then
    if [[ "${ALLOW_DIRTY:-0}" == '1' ]]; then
        echo "build-zip: ALLOW_DIRTY=1, building with uncommitted runtime changes (untracked files are left out):" >&2
        echo "$dirty" >&2
    else
        echo "$dirty" >&2
        die 'runtime files have uncommitted changes or untracked files (listed above); commit them or set ALLOW_DIRTY=1'
    fi
fi

# 1. The admin UI. The PHP side enqueues assets/dist/app.js and style.css.
if [[ "${SKIP_UI_BUILD:-0}" != '1' ]]; then
    command -v npm >/dev/null || die 'npm is required (or set SKIP_UI_BUILD=1)'
    (cd "$root/ui" && npm ci --no-audit --no-fund && npm run build:wp) >&2
fi
for asset in app.js style.css; do
    [[ -s "$root/assets/dist/$asset" ]] || die "assets/dist/$asset is missing; the UI build did not run"
done

# 2. Staging: only tracked runtime files, as they are in the working tree.
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
stage="$work/$slug"
mkdir -p "$stage"

(
    cd "$root"
    git ls-files -z -- "${runtime_paths[@]}" | while IFS= read -r -d '' file; do
        [[ -e "$file" ]] || continue
        mkdir -p "$stage/$(dirname "$file")"
        cp -p "$file" "$stage/$file"
    done
)
mkdir -p "$stage/assets/dist"
cp -p "$root/assets/dist/app.js" "$root/assets/dist/style.css" "$stage/assets/dist/"

# 3. Production dependencies. A WordPress plugin ships its vendor tree: the
# main plugin file requires vendor/autoload.php.
(
    cd "$stage"
    composer install --no-dev --optimize-autoloader \
        --no-interaction --prefer-dist --no-progress --no-scripts
) >&2
[[ -f "$stage/vendor/autoload.php" ]] || die 'composer install did not write vendor/autoload.php'
# Placeholders of empty folders are not runtime files.
find "$stage" -name '.gitkeep' -type f -delete

# 4. The ZIP, with the slug as its top folder.
mkdir -p "$out_dir"
out_dir="$(cd "$out_dir" && pwd)"
zip_file="$out_dir/$slug-$version.zip"
rm -f "$zip_file"
(cd "$work" && zip -rqX "$zip_file" "$slug")

echo "build-zip: $(unzip -Z1 "$zip_file" | wc -l | tr -d ' ') entries in $zip_file" >&2
echo "$zip_file"
