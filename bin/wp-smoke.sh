#!/usr/bin/env bash
#
# Smoke test of the plugin on a real WordPress and a real MySQL or MariaDB.
#
# Usage: bin/wp-smoke.sh <wordpress-major> [target-dir]
#
# Downloads the newest patch release of the WordPress major (checksum
# verified), installs a fresh site on the database named by WORDPRESS_DB_HOST,
# WORDPRESS_DB_NAME, WORDPRESS_DB_USER and WORDPRESS_DB_PASSWORD, links this
# checkout into wp-content/plugins, then proves over HTTP against the PHP
# built-in server:
#   1. the plugin activates and creates its tables (widgets and the
#      messenger failure table) and its recurring schedule;
#   2. the admin page answers with the Inertia mount node and the widget list
#      contract; its XHR refuses a POST without the nonce, answers 405 to a
#      method the route does not declare, renders the plugin's 404 fallback
#      for a path no route answers, stores a form-urlencoded O'Brien as
#      O'Brien (not O\'Brien) and stores a JSON POST;
#   3. REST: an anonymous read and write answer 401, a Subscriber 403, a
#      cookie request without the wp_rest nonce 401 (WordPress treats it as
#      anonymous), the administrator reads and writes;
#   4. the native settings page renders for the administrator, saves through
#      options.php, and is refused to a Subscriber;
#   5. the queue: the recurring WP-Cron event enqueues the sync on the async
#      transport, the queued run records its result, `wp mdgbp recurring run
#      SyncWidgets` runs it now, and the failure table is empty.
#
# With SMOKE_PLUGIN_ZIP set to the ZIP of bin/build-zip.sh, the plugin is
# installed from that ZIP instead of linked from this checkout, and the smoke
# also proves that the admin page enqueues the built UI and that WordPress
# serves both of its files: the release artifact is what runs.
#
# The database is installed from scratch: point it at a database used for
# nothing else. Needs php, curl, unzip and wp-cli (`wp`) on the PATH, and,
# without SMOKE_PLUGIN_ZIP, `composer install` already run in this checkout.

set -euo pipefail

die() {
    echo "wp-smoke: $*" >&2
    exit 1
}

major="${1:-}"
[[ "$major" =~ ^[0-9]+\.[0-9]+$ ]] || die "usage: $0 <wordpress major, for example 7.1> [target-dir]"
for name in WORDPRESS_DB_HOST WORDPRESS_DB_NAME WORDPRESS_DB_USER; do
    [[ -n "${!name:-}" ]] || die "$name is not set; refusing to guess the database."
done
for tool in php curl unzip wp; do
    command -v "$tool" >/dev/null || die "$tool is required"
done

plugin_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
plugin_zip="${SMOKE_PLUGIN_ZIP:-}"
if [[ -n "$plugin_zip" ]]; then
    [[ -f "$plugin_zip" ]] || die "SMOKE_PLUGIN_ZIP is not a file: $plugin_zip"
    plugin_zip="$(cd "$(dirname "$plugin_zip")" && pwd)/$(basename "$plugin_zip")"
else
    [[ -f "$plugin_dir/vendor/autoload.php" ]] || die 'run composer install first'
fi

target="${2:-$plugin_dir/.wordpress/$major}"
port="${SMOKE_PORT:-8089}"
base="http://127.0.0.1:$port"
cookies="$(mktemp)"
server_log="$(mktemp)"
server_pid=''

cleanup() {
    [[ -z "$server_pid" ]] || kill "$server_pid" 2>/dev/null || true
    rm -f "$cookies"
}
trap cleanup EXIT

fail() {
    echo "wp-smoke: FAIL: $*" >&2
    echo '--- server log (tail) ---' >&2
    tail -n 30 "$server_log" >&2 || true
    exit 1
}

# 1. WordPress tree: newest patch release of the major, checksum verified.
version="$(curl -fsSL https://api.wordpress.org/core/stable-check/1.0/ | php -r '
    $major = $argv[1];
    $releases = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $matches = array_filter(
        array_map("strval", array_keys($releases)),
        static fn (string $v): bool => preg_match("/^" . preg_quote($major, "/") . "(\\.\\d+)?$/", $v) === 1,
    );
    usort($matches, "version_compare");
    echo end($matches) ?: "";
' "$major")"
[[ -n "$version" ]] || die "no WordPress release found for major $major"

work="$(mktemp -d)"
curl -fsSL -o "$work/wp.zip" "https://wordpress.org/wordpress-$version.zip"
expected="$(curl -fsSL "https://wordpress.org/wordpress-$version.zip.sha1" | tr -d '[:space:]')"
actual="$(php -r 'echo sha1_file($argv[1]);' "$work/wp.zip")"
[[ -n "$expected" && "$expected" == "$actual" ]] || die "SHA-1 mismatch for wordpress-$version.zip"
unzip -q "$work/wp.zip" -d "$work"
rm -rf "$target"
mkdir -p "$(dirname "$target")"
mv "$work/wordpress" "$target"
rm -rf "$work"
echo "wp-smoke: WordPress $version in $target"

# 2. Fresh site on the given database.
wp_cli() { wp --path="$target" --allow-root "$@"; }

wp_cli config create \
    --dbname="$WORDPRESS_DB_NAME" --dbuser="$WORDPRESS_DB_USER" \
    --dbpass="${WORDPRESS_DB_PASSWORD:-}" --dbhost="$WORDPRESS_DB_HOST" \
    --skip-check --force >/dev/null
wp_cli config set WP_DEBUG true --raw >/dev/null
wp_cli config set WP_DEBUG_DISPLAY false --raw >/dev/null
wp_cli config set DISABLE_WP_CRON true --raw >/dev/null
wp_cli db reset --yes >/dev/null
wp_cli core install --url="$base" --title='Smoke' --admin_user=admin \
    --admin_password=smoke-password --admin_email=smoke@example.test --skip-email >/dev/null

# 3. The plugin: linked (or installed from the ZIP), activated, table created.
if [[ -n "$plugin_zip" ]]; then
    wp_cli plugin install "$plugin_zip" >/dev/null || fail "the plugin ZIP did not install: $plugin_zip"
    [[ -f "$target/wp-content/plugins/middag-boilerplate/middag-boilerplate.php" ]] \
        || fail 'the plugin ZIP did not install into wp-content/plugins/middag-boilerplate'
    echo "wp-smoke: ok the plugin installs from $(basename "$plugin_zip")"
else
    ln -sfn "$plugin_dir" "$target/wp-content/plugins/middag-boilerplate"
fi
wp_cli plugin activate middag-boilerplate >/dev/null || fail 'the plugin did not activate'
[[ "$(wp_cli db query "SHOW TABLES LIKE 'wp_mdgbp_widget'" --skip-column-names)" == 'wp_mdgbp_widget' ]] \
    || fail 'activation did not create wp_mdgbp_widget'
[[ "$(wp_cli db query "SHOW TABLES LIKE 'wp_mdgbp_messenger_failures'" --skip-column-names)" == 'wp_mdgbp_messenger_failures' ]] \
    || fail 'activation did not create wp_mdgbp_messenger_failures'
echo 'wp-smoke: ok activation creates the widget and failure tables'

# 4. HTTP server.
php -S "127.0.0.1:$port" -t "$target" >"$server_log" 2>&1 &
server_pid=$!
for _ in $(seq 1 30); do
    curl -fsS -o /dev/null "$base/wp-login.php" 2>/dev/null && break
    sleep 1
done
curl -fsS -o /dev/null "$base/wp-login.php" || fail 'the PHP server did not start'

# 5. Admin page: log in, open the page, read the embedded page object.
curl -sS -c "$cookies" -b 'wordpress_test_cookie=WP%20Cookie%20check' -o /dev/null \
    --data-urlencode 'log=admin' --data-urlencode 'pwd=smoke-password' \
    --data-urlencode "redirect_to=$base/wp-admin/" --data-urlencode 'testcookie=1' \
    "$base/wp-login.php"

page="$(curl -fsS -b "$cookies" "$base/wp-admin/admin.php?page=middag-boilerplate")"
grep -q 'id="middag-boilerplate-app"' <<<"$page" || fail 'the admin page has no Inertia mount node'
grep -q 'Widgets/Index' <<<"$page" || fail 'the admin page does not carry the Widgets/Index component'
echo 'wp-smoke: ok the admin page renders the Inertia mount node'

# From the ZIP, the built UI ships with the plugin: the page enqueues it and
# WordPress serves both files.
if [[ -n "$plugin_zip" ]]; then
    assets="wp-content/plugins/middag-boilerplate/assets/dist"
    grep -q "$assets/app.js" <<<"$page" || fail 'the admin page does not enqueue assets/dist/app.js'
    grep -q "$assets/style.css" <<<"$page" || fail 'the admin page does not enqueue assets/dist/style.css'
    for asset in app.js style.css; do
        size="$(curl -fsS -o /dev/null -w '%{size_download}' "$base/$assets/$asset")" \
            || fail "WordPress does not serve $assets/$asset"
        [[ "$size" -gt 0 ]] || fail "$assets/$asset is empty"
    done
    echo 'wp-smoke: ok the admin page enqueues the built UI and WordPress serves it'
fi

nonce="$(php -r '
    preg_match("/data-page=\"([^\"]*)\"/", (string) stream_get_contents(STDIN), $m);
    $page = json_decode(html_entity_decode($m[1] ?? ""), true);
    echo is_array($page) ? ($page["props"]["csrfToken"] ?? "") : "";
' <<<"$page")"
[[ -n "$nonce" ]] || fail 'the page object carries no csrfToken'

# A POST without the nonce is refused; with the nonce it is accepted.
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' -H 'X-Inertia: true' \
    --data-urlencode 'name=Smoke widget' \
    "$base/wp-admin/admin.php?page=middag-boilerplate&route=/widgets")"
[[ "$status" == '403' ]] || fail "a POST without the nonce answered $status, expected 403"
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' -H 'X-Inertia: true' -H "X-WP-Nonce: $nonce" \
    --data-urlencode 'name=Smoke widget' \
    "$base/wp-admin/admin.php?page=middag-boilerplate&route=/widgets")"
[[ "$status" =~ ^(303|302|409)$ ]] || fail "a POST with the nonce answered $status, expected a redirect"
[[ "$(wp_cli db query "SELECT COUNT(*) FROM wp_mdgbp_widget WHERE name='Smoke widget'" --skip-column-names)" == '1' ]] \
    || fail 'the accepted POST did not store the widget'
echo 'wp-smoke: ok the admin POST needs the nonce and stores the widget'

# A method the route does not declare answers 405 with Allow, not a 200.
headers="$(curl -sS -b "$cookies" -o /dev/null -D - -H 'X-Inertia: true' -H "X-WP-Nonce: $nonce" \
    "$base/wp-admin/admin.php?page=middag-boilerplate&route=/widgets")"
status="$(head -n 1 <<<"$headers" | awk '{print $2}')"
[[ "$status" == '405' ]] || fail "a GET of the POST-only admin route answered $status, expected 405"
grep -qi '^allow: POST' <<<"$headers" || fail 'the 405 of the admin route carries no Allow: POST'
echo 'wp-smoke: ok a wrong method on the admin route answers 405 with Allow'

# A path of the page that no route answers renders the plugin's fallback: 404.
fallback="$(curl -sS -b "$cookies" -w '\n%{http_code}' \
    "$base/wp-admin/admin.php?page=middag-boilerplate&route=/nothing-here")"
status="$(tail -n 1 <<<"$fallback")"
[[ "$status" == '404' ]] || fail "an unknown admin path answered $status, expected 404"
grep -q 'This page does not exist.' <<<"$fallback" || fail 'the 404 of an unknown admin path is not the plugin fallback'
echo 'wp-smoke: ok an unknown admin path renders the plugin fallback with 404'

# Form-urlencoded with an apostrophe: WordPress slashes the superglobals, the
# request factory unslashes them once, #[MapRequestPayload] maps the DTO.
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' -H 'X-Inertia: true' -H "X-WP-Nonce: $nonce" \
    --data-urlencode "name=O'Brien" \
    "$base/wp-admin/admin.php?page=middag-boilerplate&route=/widgets")"
[[ "$status" == '303' ]] || fail "the form POST of O'Brien answered $status, expected 303"
stored="$(wp_cli db query "SELECT name FROM wp_mdgbp_widget WHERE name LIKE 'O%Brien'" --skip-column-names)"
[[ "$stored" == "O'Brien" ]] || fail "the form POST stored '$stored', expected O'Brien"
echo "wp-smoke: ok a form POST of O'Brien stores O'Brien"

# A JSON body is mapped by the same #[MapRequestPayload].
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' -H 'X-Inertia: true' -H "X-WP-Nonce: $nonce" \
    -H 'Content-Type: application/json' -d '{"name":"JSON widget"}' \
    "$base/wp-admin/admin.php?page=middag-boilerplate&route=/widgets")"
[[ "$status" == '303' ]] || fail "the JSON POST answered $status, expected 303"
[[ "$(wp_cli db query "SELECT COUNT(*) FROM wp_mdgbp_widget WHERE name='JSON widget'" --skip-column-names)" == '1' ]] \
    || fail 'the JSON POST did not store the widget'
echo 'wp-smoke: ok a JSON POST stores the widget'

# 6. REST: every route needs the widgets.manage capability.
rest="$base/index.php?rest_route=/middag-boilerplate/v1/widgets"
status="$(curl -sS -o /dev/null -w '%{http_code}' "$rest")"
[[ "$status" == '401' ]] || fail "an anonymous REST read answered $status, expected 401"
status="$(curl -sS -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' -d '{"name":"anon"}' "$rest")"
[[ "$status" == '401' ]] || fail "an anonymous REST write answered $status, expected 401"
echo 'wp-smoke: ok an anonymous REST read and write answer 401'

wp_cli user create subscriber subscriber@example.test --role=subscriber \
    --user_pass=subscriber-password >/dev/null
sub_cookies="$(mktemp)"
trap 'rm -f "$sub_cookies"; cleanup' EXIT
curl -sS -c "$sub_cookies" -b 'wordpress_test_cookie=WP%20Cookie%20check' -o /dev/null \
    --data-urlencode 'log=subscriber' --data-urlencode 'pwd=subscriber-password' \
    --data-urlencode "redirect_to=$base/wp-admin/" --data-urlencode 'testcookie=1' \
    "$base/wp-login.php"

sub_nonce="$(curl -fsS -b "$sub_cookies" "$base/wp-admin/admin-ajax.php?action=rest-nonce")"
admin_nonce="$(curl -fsS -b "$cookies" "$base/wp-admin/admin-ajax.php?action=rest-nonce")"
[[ -n "$sub_nonce" && -n "$admin_nonce" ]] || fail 'could not get the wp_rest nonces'

status="$(curl -sS -b "$sub_cookies" -o /dev/null -w '%{http_code}' -H "X-WP-Nonce: $sub_nonce" "$rest")"
[[ "$status" == '403' ]] || fail "a Subscriber REST read answered $status, expected 403"
status="$(curl -sS -b "$sub_cookies" -o /dev/null -w '%{http_code}' -H "X-WP-Nonce: $sub_nonce" \
    -H 'Content-Type: application/json' -d '{"name":"subscriber widget"}' "$rest")"
[[ "$status" == '403' ]] || fail "a Subscriber REST write answered $status, expected 403"
[[ "$(wp_cli db query "SELECT COUNT(*) FROM wp_mdgbp_widget WHERE name='subscriber widget'" --skip-column-names)" == '0' ]] \
    || fail 'the refused Subscriber write stored a widget'

status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' \
    -H 'Content-Type: application/json' -d '{"name":"no nonce widget"}' "$rest")"
# WordPress drops a login cookie that comes without the wp_rest nonce: the
# request is anonymous.
[[ "$status" == '401' ]] || fail "an administrator cookie write without the nonce answered $status, expected 401"

body="$(curl -fsS -b "$cookies" -H "X-WP-Nonce: $admin_nonce" "$rest")" || fail 'the administrator REST read failed'
grep -q 'Smoke widget' <<<"$body" || fail 'the REST list does not carry the stored widget'
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' -H "X-WP-Nonce: $admin_nonce" \
    -H 'Content-Type: application/json' -d '{"name":"admin widget"}' "$rest")"
[[ "$status" == '201' ]] || fail "an administrator REST write answered $status, expected 201"
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' -H "X-WP-Nonce: $admin_nonce" \
    -H 'Content-Type: application/json' -d '{"name":"  "}' "$rest")"
[[ "$status" == '422' ]] || fail "a blank REST write answered $status, expected 422"
echo 'wp-smoke: ok REST refuses a Subscriber and a write without the nonce, the administrator reads and writes'

sub_page="$(curl -sS -b "$sub_cookies" -w '\n%{http_code}' "$base/wp-admin/admin.php?page=middag-boilerplate" || true)"
status="$(tail -n 1 <<<"$sub_page")"
[[ "$status" == '403' ]] || fail "a Subscriber opening the admin page got $status, expected 403"
! grep -q 'id="middag-boilerplate-app"' <<<"$sub_page" || fail 'a Subscriber was served the admin page'
echo 'wp-smoke: ok a Subscriber is refused on the admin page'

# 7. The native settings page: rendered, saved through options.php, refused
# to a Subscriber.
settings="$(curl -fsS -b "$cookies" "$base/wp-admin/admin.php?page=middag-boilerplate-settings")" \
    || fail 'the settings page did not answer the administrator'
grep -q 'name="mdgbp_sync_interval"' <<<"$settings" || fail 'the settings page has no sync interval field'
form_nonce="$(php -r 'preg_match("/name=\"_wpnonce\" value=\"([^\"]+)\"/", (string) stream_get_contents(STDIN), $m); echo $m[1] ?? "";' <<<"$settings")"
[[ -n "$form_nonce" ]] || fail 'the settings form carries no _wpnonce'
status="$(curl -sS -b "$cookies" -o /dev/null -w '%{http_code}' \
    --data-urlencode 'option_page=middag_boilerplate' --data-urlencode 'action=update' \
    --data-urlencode "_wpnonce=$form_nonce" --data-urlencode 'mdgbp_sync_interval=daily' \
    --data-urlencode 'mdgbp_enabled=1' \
    --data-urlencode '_wp_http_referer=/wp-admin/admin.php?page=middag-boilerplate-settings' \
    "$base/wp-admin/options.php")"
[[ "$status" == '302' ]] || fail "the settings save answered $status, expected 302"
[[ "$(wp_cli option get mdgbp_sync_interval)" == 'daily' ]] || fail 'the settings save did not store the sync interval'
sub_settings="$(curl -sS -b "$sub_cookies" -w '\n%{http_code}' "$base/wp-admin/admin.php?page=middag-boilerplate-settings" || true)"
status="$(tail -n 1 <<<"$sub_settings")"
[[ "$status" == '403' ]] || fail "a Subscriber opening the settings page got $status, expected 403"
! grep -q 'name="mdgbp_sync_interval"' <<<"$sub_settings" || fail 'a Subscriber was served the settings page'
# A Subscriber posting the form with the administrator's form nonce is
# refused by the capability check of options.php, and nothing is saved.
status="$(curl -sS -b "$sub_cookies" -o /dev/null -w '%{http_code}' \
    --data-urlencode 'option_page=middag_boilerplate' --data-urlencode 'action=update' \
    --data-urlencode "_wpnonce=$form_nonce" --data-urlencode 'mdgbp_sync_interval=hourly' \
    "$base/wp-admin/options.php")"
[[ "$status" == '403' ]] || fail "a Subscriber settings save answered $status, expected 403"
[[ "$(wp_cli option get mdgbp_sync_interval)" == 'daily' ]] || fail 'a Subscriber settings save changed the sync interval'
# The save checks the plugin's capability, not manage_options: an Editor
# granted mdgbp_manage saves, without manage_options.
wp_cli user create editor editor@example.test --role=editor --user_pass=editor-password >/dev/null
wp_cli cap add editor mdgbp_manage >/dev/null
editor_cookies="$(mktemp)"
trap 'rm -f "$sub_cookies" "$editor_cookies"; cleanup' EXIT
curl -sS -c "$editor_cookies" -b 'wordpress_test_cookie=WP%20Cookie%20check' -o /dev/null \
    --data-urlencode 'log=editor' --data-urlencode 'pwd=editor-password' \
    --data-urlencode "redirect_to=$base/wp-admin/" --data-urlencode 'testcookie=1' \
    "$base/wp-login.php"
editor_settings="$(curl -fsS -b "$editor_cookies" "$base/wp-admin/admin.php?page=middag-boilerplate-settings")" \
    || fail 'the settings page did not answer an Editor holding mdgbp_manage'
editor_nonce="$(php -r 'preg_match("/name=\"_wpnonce\" value=\"([^\"]+)\"/", (string) stream_get_contents(STDIN), $m); echo $m[1] ?? "";' <<<"$editor_settings")"
status="$(curl -sS -b "$editor_cookies" -o /dev/null -w '%{http_code}' \
    --data-urlencode 'option_page=middag_boilerplate' --data-urlencode 'action=update' \
    --data-urlencode "_wpnonce=$editor_nonce" --data-urlencode 'mdgbp_sync_interval=twicedaily' \
    --data-urlencode '_wp_http_referer=/wp-admin/admin.php?page=middag-boilerplate-settings' \
    "$base/wp-admin/options.php")"
[[ "$status" == '302' && "$(wp_cli option get mdgbp_sync_interval)" == 'twicedaily' ]] \
    || fail "an Editor holding mdgbp_manage could not save the settings ($status)"
echo 'wp-smoke: ok the settings page renders and saves through options.php with mdgbp_manage; a Subscriber gets 403 on the page and on the save'

# 8. The queue and the recurring command. The schedule is on WP-Cron: its
# event dispatches the command, the routing sends it to the async transport
# (WP-Cron single events without Action Scheduler), and the queued run
# records the sync. `wp mdgbp recurring run` is the operator's run, inline.
expected="$(wp_cli db query "SELECT COUNT(*) FROM wp_mdgbp_widget WHERE status='active'" --skip-column-names)"
last_active() {
    wp_cli option get mdgbp_last_sync --format=json 2>/dev/null \
        | php -r '$v = json_decode((string) stream_get_contents(STDIN), true); echo is_array($v) ? ($v["active"] ?? "") : "";'
}
# Activation schedules the hourly reconcile, which writes the plan to WP-Cron
# (never on a front, admin or REST request).
wp_cli cron event list --fields=hook --format=csv | grep -q '^middag-boilerplate_recurring_reconcile$' \
    || fail 'activation did not schedule the recurring reconcile'
wp_cli cron event run middag-boilerplate_recurring_reconcile >/dev/null || fail 'the recurring reconcile failed'
recurring_hook="$(wp_cli cron event list --fields=hook --format=csv | grep '^middag-boilerplate_recurring_' | grep -v '_reconcile$' | head -n 1)"
[[ -n "$recurring_hook" ]] || fail 'no recurring event of the plugin is scheduled on WP-Cron'
wp_cli option delete mdgbp_last_sync >/dev/null 2>&1 || true
wp_cli cron event run "$recurring_hook" >/dev/null || fail "the recurring event $recurring_hook failed"
[[ -z "$(last_active)" ]] || fail 'the scheduled sync ran inline; it should only be queued'
wp_cli cron event list --fields=hook --format=csv | grep -q '^middag-boilerplate_messenger_envelope' \
    || fail 'the scheduled sync was not queued on the async transport'
wp_cli cron event run middag-boilerplate_messenger_envelope >/dev/null || fail 'the queued run failed'
[[ "$(last_active)" == "$expected" ]] || fail "the queued sync recorded '$(last_active)' active widgets, expected $expected"
echo 'wp-smoke: ok the recurring event queues the sync and the queued run records it'

wp_cli option delete mdgbp_last_sync >/dev/null 2>&1 || true
wp_cli mdgbp recurring run SyncWidgets >/dev/null || fail 'wp mdgbp recurring run SyncWidgets failed'
[[ "$(last_active)" == "$expected" ]] || fail 'wp mdgbp recurring run did not run the sync'
wp_cli mdgbp failed show >/dev/null || fail 'wp mdgbp failed show failed'
[[ "$(wp_cli db query 'SELECT COUNT(*) FROM wp_mdgbp_messenger_failures' --skip-column-names)" == '0' ]] \
    || fail 'the failure table is not empty'
echo 'wp-smoke: ok wp mdgbp recurring run runs the sync now and the failure table is empty'

echo 'wp-smoke: passed'
