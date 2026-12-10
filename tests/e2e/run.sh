#!/usr/bin/env bash
# End-to-end checks against a real WordPress started by `wp-env start`.
#
# Replays the December 2026 CSRF report over HTTP, then checks the happy
# path, the throttle, the notice, the profile row and an editor's view.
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

check "valid link sends and returns to the Users screen" \
	"$(request "$admin_jar" "$link")" "302 $base/wp-admin/users.php?resend_welcome_email_status=sent"
check "two mails: user and administrator" "$(mail_count)" "2"
mail_log="$(wp option get resend_welcome_email_e2e_mail_log --format=json)"
check "user's mail carries a password reset link" \
	"$(jq -r '[.[] | select(.to == "jane@example.test" and .reset)] | length' <<< "$mail_log")" "1"

check "second click inside a minute is throttled" \
	"$(request "$admin_jar" "$link")" "302 $base/wp-admin/users.php?resend_welcome_email_status=throttled"
check "throttled click sends nothing" "$(mail_count)" "2"

# Pages are captured before grepping: `curl | grep -q` under pipefail fails
# whenever grep matches early and curl is cut off mid-write.
notice_html="$(curl -s -b "$admin_jar" "$base/wp-admin/users.php?resend_welcome_email_status=sent")"
grep -q 'Welcome email sent!' <<< "$notice_html" && pass "success notice is shown" || fail "success notice is shown"
profile_html="$(curl -s -b "$admin_jar" "$base/wp-admin/user-edit.php?user_id=${jane_id}")"
grep -q 'user-resend-welcome-email-wrap' <<< "$profile_html" && pass "profile shows the Welcome Email row" || fail "profile shows the Welcome Email row"
editor_html="$(curl -s -b "$editor_jar" "$base/wp-admin/profile.php")"
grep -q 'Personal Options' <<< "$editor_html" && pass "editor reaches their own profile" || fail "editor reaches their own profile"
grep -q 'user-resend-welcome-email-wrap' <<< "$editor_html" && fail "editor's own profile hides the row" || pass "editor's own profile hides the row"

echo
if [ "$failures" -gt 0 ]; then
	echo "$failures check(s) failed."
	exit 1
fi
echo "All end-to-end checks passed."
