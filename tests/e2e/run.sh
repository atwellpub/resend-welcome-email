#!/usr/bin/env bash
# End-to-end checks against a real WordPress started by `wp-env start`.
#
# Replays the December 2026 CSRF report over HTTP, then checks the row action,
# the one-time notices, the throttle, the profile row, the REST route, the bulk
# action, an editor's view, and uninstall.
# Mail is captured by tests/e2e/mail-log.php, never sent.

set -euo pipefail

base="http://localhost:8888"
admin_jar="$(mktemp)"
editor_jar="$(mktemp)"
failures=0

# Status lines from wp-env go to stderr and stay visible in the CI log.
wp() { wp-env run cli wp "$@" | tr -d '\r' | sed '/^[[:space:]]*$/d'; }

pass() { echo "PASS  $1"; }
fail() { echo "FAIL  $1"; failures=$((failures + 1)); }
check() { if [ "$2" = "$3" ]; then pass "$1"; else fail "$1 (expected '$3', got '$2')"; fi; }

mail_count() {
	(wp option get resend_welcome_email_e2e_mail_log --format=json || echo '[]') | jq 'length'
}

login() {
	curl -s -o /dev/null -c "$3" -b "$3" "$base/wp-login.php"
	curl -s -o /dev/null -c "$3" -b "$3" \
		--data-urlencode "log=$1" --data-urlencode "pwd=$2" \
		-d "wp-submit=Log+In" -d "testcookie=1" "$base/wp-login.php"
}

# Prints "<status> <redirect>" for an admin URL, sent with a Users-screen referer.
request() {
	curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -b "$1" \
		-e "$base/wp-admin/users.php" "$base/wp-admin/$2"
}

echo "WordPress $(wp core version), PHP $(wp eval 'echo PHP_VERSION;')"
wp plugin is-active resend-welcome-email && pass "plugin is active" || fail "plugin is active"

jane_id="$(wp user create jane jane@example.test --role=subscriber --user_pass=jane-pass --porcelain)"
wp user create ed ed@example.test --role=editor --user_pass=ed-pass --porcelain > /dev/null
wp option delete resend_welcome_email_e2e_mail_log > /dev/null || true

login admin password "$admin_jar"
login ed ed-pass "$editor_jar"

users_html="$(curl -s -b "$admin_jar" "$base/wp-admin/users.php")"
link="$(grep -oE "admin-post\.php\?action=resend_welcome_email&#038;user_id=${jane_id}&#038;_wpnonce=[0-9a-f]+" <<< "$users_html" | head -n 1 | sed 's/&#038;/\&/g')"
[ -n "$link" ] && pass "Users screen shows a nonced resend link" || fail "Users screen shows a nonced resend link"
grep -q 'aria-label="Resend welcome email to jane"' <<< "$users_html" && pass "row action has an accessible label" || fail "row action has an accessible label"
grep -qE 'Fatal error|Warning:|Notice:|Deprecated:' <<< "$users_html" && fail "Users screen prints PHP errors" || pass "Users screen prints no PHP errors"

check "report step 1: no nonce is refused" \
	"$(request "$admin_jar" "admin-post.php?action=resend_welcome_email&user_id=${jane_id}")" "403 "
check "report step 2: invalid nonce is refused" \
	"$(request "$admin_jar" "admin-post.php?action=resend_welcome_email&user_id=${jane_id}&_wpnonce=0000000000")" "403 "
check "report step 3: an editor replaying the admin's link is refused" \
	"$(request "$editor_jar" "$link")" "403 "
check "1.x URL on the dashboard does nothing" \
	"$(request "$admin_jar" "?action=resend_welcome_email&user_id=${jane_id}")" "200 "
check "no mail sent by any refused request" "$(mail_count)" "0"

redirect="$(request "$admin_jar" "$link")"
notice_re="^302 $base/wp-admin/users\.php\?resend_welcome_email_notice=[0-9a-f-]{36}$"
grep -qE "$notice_re" <<< "$redirect" && pass "valid link sends and returns with a one-time notice key" || fail "valid link sends and returns with a one-time notice key (got '$redirect')"
check "one mail, to the user only" "$(mail_count)" "1"
mail_log="$(wp option get resend_welcome_email_e2e_mail_log --format=json)"
check "user's mail carries a password reset link" \
	"$(jq -r '[.[] | select(.to == "jane@example.test" and .reset)] | length' <<< "$mail_log")" "1"

# Pages are captured before grepping: `curl | grep -q` under pipefail fails
# whenever grep matches early and curl is cut off mid-write.
notice_url="${redirect#302 }"
notice_html="$(curl -s -b "$admin_jar" "$notice_url")"
grep -q 'Welcome email sent to jane (jane@example.test). Its link to set a password works for 24 hours' <<< "$notice_html" && pass "success notice names the recipient" || fail "success notice names the recipient"
replay_html="$(curl -s -b "$admin_jar" "$notice_url")"
grep -q 'Welcome email sent to' <<< "$replay_html" && fail "notice shows only once" || pass "notice shows only once"
forged_html="$(curl -s -b "$admin_jar" "$base/wp-admin/users.php?resend_welcome_email_notice=sent&resend_welcome_email_status=sent")"
grep -qE 'Welcome email sent' <<< "$forged_html" && fail "a crafted URL shows no notice" || pass "a crafted URL shows no notice"

redirect="$(request "$admin_jar" "$link")"
check "throttled click sends nothing" "$(mail_count)" "1"
throttled_html="$(curl -s -b "$admin_jar" "${redirect#302 }")"
grep -q 'jane got a welcome email moments ago, so another was not sent' <<< "$throttled_html" && pass "second click inside a minute is throttled, with a warning" || fail "second click inside a minute is throttled, with a warning"

# Profile: the row, its last-sent line, and the script that moves it.
profile_html="$(curl -s -b "$admin_jar" "$base/wp-admin/user-edit.php?user_id=${jane_id}")"
grep -q 'id="resend-welcome-email-row"' <<< "$profile_html" && pass "profile shows the Welcome Email row" || fail "profile shows the Welcome Email row"
grep -q 'Last sent just now by admin.' <<< "$profile_html" && pass "profile shows who sent it last" || fail "profile shows who sent it last"
grep -q 'resend-welcome-email/assets/js/profile.js' <<< "$profile_html" && pass "profile loads the script" || fail "profile loads the script"
script_status="$(curl -s -o /dev/null -w '%{http_code}' "$base/wp-content/plugins/resend-welcome-email/assets/js/profile.js")"
check "script is served" "$script_status" "200"
grep -q '<tr class="user-resend-welcome-email-wrap">' <<< "$profile_html" && fail "the 1.x Personal Options row is gone" || pass "the 1.x Personal Options row is gone"

# REST route, as the profile script calls it.
rest_nonce="$(grep -oE 'createNonceMiddleware\( "[0-9a-f]+" \)' <<< "$profile_html" | grep -oE '[0-9a-f]{10}' | head -n 1)"
[ -n "$rest_nonce" ] && pass "profile carries a REST nonce" || fail "profile carries a REST nonce"
rest() {
	local headers=()
	if [ -n "$2" ]; then headers=(-H "X-WP-Nonce: $2"); fi
	curl -s -o /dev/null -w '%{http_code}' -X POST -b "$1" "${headers[@]}" "$base/?rest_route=/resend-welcome-email/v1/users/$3/send"
}
check "REST without a nonce is refused" "$(rest "$admin_jar" "" "$jane_id")" "401"
check "REST inside the window is throttled" "$(rest "$admin_jar" "$rest_nonce" "$jane_id")" "429"
wp user meta delete "$jane_id" resend_welcome_email_last_sent > /dev/null
check "REST sends" "$(rest "$admin_jar" "$rest_nonce" "$jane_id")" "200"
check "REST send mails the user" "$(mail_count)" "2"
editor_nonce="$(curl -s -b "$editor_jar" "$base/wp-admin/admin-ajax.php?action=rest-nonce")"
wp user meta delete "$jane_id" resend_welcome_email_last_sent > /dev/null
check "REST refuses an editor" "$(rest "$editor_jar" "$editor_nonce" "$jane_id")" "403"
check "no mail from refused REST calls" "$(mail_count)" "2"

# Bulk action on the Users screen.
users_html="$(curl -s -b "$admin_jar" "$base/wp-admin/users.php")"
grep -q '<option value="resend_welcome_email">Resend welcome email</option>' <<< "$users_html" && pass "Bulk actions menu offers the resend" || fail "Bulk actions menu offers the resend"
grep -q '>Resend welcome email</a>' <<< "$users_html" && pass "row action reads in sentence case" || fail "row action reads in sentence case"
core_nonce="$(grep -oE 'name="_wpnonce" value="[0-9a-f]+"' <<< "$users_html" | head -n 1 | grep -oE '[0-9a-f]{10}')"
bulk_nonce="$(grep -oE 'name="resend_welcome_email_bulk_nonce" value="[0-9a-f]+"' <<< "$users_html" | grep -oE '[0-9a-f]{10}' || true)"
check "Users form carries the plugin's bulk nonce once" "$(grep -o 'name="resend_welcome_email_bulk_nonce"' <<< "$users_html" | wc -l | tr -d ' ')" "1"
ed_id="$(wp user get ed --field=ID)"
bulk_html="$(mktemp)"
# Submits the Users form as a browser does: a GET carrying core's nonce and
# referer field, which users.php strips in a redirect before it hands an
# unknown bulk action to plugins. Prints the final status and URL.
bulk() {
	curl -s -L -o "$bulk_html" -w '%{http_code} %{url_effective}' -b "$admin_jar" -e "$base/wp-admin/users.php" -G \
		--data-urlencode "_wpnonce=$core_nonce" --data-urlencode "_wp_http_referer=/wp-admin/users.php" \
		--data-urlencode "resend_welcome_email_bulk_nonce=$1" -d "action=resend_welcome_email" -d "action2=-1" \
		-d "users[]=$jane_id" -d "users[]=$ed_id" "$base/wp-admin/users.php"
}
check "bulk with core's nonce alone is refused" "$(bulk "" | cut -d' ' -f1)" "403"
check "bulk with a forged plugin nonce is refused" "$(bulk 0000000000 | cut -d' ' -f1)" "403"
check "no mail from the refused bulk requests" "$(mail_count)" "2"
landed="$(bulk "$bulk_nonce")"
grep -qE "^200 $base/wp-admin/users\.php\?resend_welcome_email_notice=[0-9a-f-]{36}$" <<< "$landed" && pass "bulk resend lands on the Users list with a notice key" || fail "bulk resend lands on the Users list with a notice key (got '$landed')"
check "bulk resend mails both users" "$(mail_count)" "4"
grep -q 'Welcome email sent to 2 users: jane and ed.' "$bulk_html" && pass "bulk notice lists both users" || fail "bulk notice lists both users"
bulk "$bulk_nonce" > /dev/null
grep -q 'jane and ed got welcome emails moments ago, so those were skipped.' "$bulk_html" && pass "repeat bulk resend skips both" || fail "repeat bulk resend skips both"
check "repeat bulk resend sends nothing" "$(mail_count)" "4"

editor_html="$(curl -s -b "$editor_jar" "$base/wp-admin/profile.php")"
grep -q 'Personal Options' <<< "$editor_html" && pass "editor reaches their own profile" || fail "editor reaches their own profile"
grep -q 'resend-welcome-email-row' <<< "$editor_html" && fail "editor's own profile hides the row" || pass "editor's own profile hides the row"

# Uninstall removes the last-sent records. Run in place: `wp plugin uninstall`
# would delete the plugin folder, which is this checkout.
check "last-sent records exist before uninstall" \
	"$(wp eval 'echo count( get_users( array( "meta_key" => "resend_welcome_email_last_sent", "fields" => "ID" ) ) );')" "2"
wp eval 'define( "WP_UNINSTALL_PLUGIN", "resend-welcome-email/resend-welcome-email.php" ); include WP_PLUGIN_DIR . "/resend-welcome-email/uninstall.php";' > /dev/null
check "uninstall removes every last-sent record" \
	"$(wp eval 'echo count( get_users( array( "meta_key" => "resend_welcome_email_last_sent", "fields" => "ID" ) ) );')" "0"

echo
if [ "$failures" -gt 0 ]; then
	echo "$failures check(s) failed."
	exit 1
fi
echo "All end-to-end checks passed."
