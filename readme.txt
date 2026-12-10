=== Resend Welcome Email ===
Contributors: adbox, ramiy, jazbek, afragen, titus, tbnv
Donate link: hudson.atwell@gmail.com
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Tags: users, welcome-email, user-management, support
Requires at least: 5.3
Tested up to: 7.2
Stable Tag: 2.0.0
Requires PHP: 7.4

Quickly send a new welcome email and password reset link for a user through the user's profile edit area.

== Description ==

This tool was developed to quickly send a user a new password reset link via email when they are having trouble logging in.

The link appears in each user's row on the Users screen (single site and network) and as "Welcome Email: Send New" in the Personal Options section of a user's profile. Only users who can edit that user see it.

= Developers & Designers =

This extension has a public GitHub page where users can contribute fixes and improvements.

Two hooks are available:

* `resend_welcome_email_sent` (action) fires after a welcome email is resent, with the recipient's `WP_User` and the sender's user ID. Use it for audit logging.
* `resend_welcome_email_throttle_seconds` (filter) sets how long to wait before the same user can be sent another welcome email. The default is 60 seconds; return 0 to turn the wait off.

[Follow Development on GitHub](https://github.com/atwellpub/resend-welcome-email "Follow & Contribute to core development on GitHub")

[Follow Developer on Twitter](https://twitter.com/atwellpub "Follow the developer on Twitter")

= Contributors =

[Tibor Repček](https://github.com/tiborepcek/ "Tibor Repček on GitHub") - translation into slovak language (slovenčina)
[Thibaut Ninove](https://twitter.com/tbnv "Thibaut Ninove on Twitter") - French translation

== Installation ==

1. Upload `resend-welcome-email` folder to the `/wp-content/plugins/` directory
1. Activate the plugin through the 'Plugins' menu in WordPress

== Frequently Asked Questions ==

= Do you provide support for this plugin =

Please open a issue on GitHub if you run into an issue. I am accepting pull requests too, so fire away.

== Upgrade Notice ==

= 2.0.0 =
Security release, and a rewrite. Fixes a cross-site request forgery issue in the resend link. Requires PHP 7.4 or later.

= 1.2.0 =
Security release. Fixes a cross-site request forgery issue in the resend link. Update as soon as possible.

== Changelog ==

= 2.0.0 =
* Security: Includes the CSRF fix from 1.2.0. The resend link carries a nonce bound to the recipient, and the request is refused with a 403 unless the nonce, the recipient and the sender's permissions all check out.
* Security: A second resend to the same user within 60 seconds is skipped, so a double click no longer invalidates the reset link that was just sent.
* Rewritten as namespaced, object-oriented PHP following the WordPress Coding Standards, with PHPCS, PHPStan and PHPUnit run in CI.
* The resend request now goes through admin-post.php and returns to the screen it came from, so reloading the page no longer sends another email.
* Adds the link to the network admin Users screen on multisite.
* Adds the `resend_welcome_email_sent` action and the `resend_welcome_email_throttle_seconds` filter.
* Bundled translations now load on `init`, as WordPress 6.7 and later expect.
* Requires PHP 7.4 and WordPress 5.3 or later.
* Removed: the global `Resend_Welcome_Email` class, the `Load_Resend_Welcome_Email()` function and the `RESEND_WELCOME_EMAIL_*` constants. Code that used them should use the hooks above.

= 1.2.0 =
* Security: The resend action now verifies its nonce, so a link or image on another site can no longer make a logged-in administrator's browser send a welcome email (CSRF).
* Security: The resend action now checks that the current user can edit the target user, and the link is only shown when they can.
* Updating 'Tested up to' to 7.2

= 1.1.9 =
* Adding fr_FR translations (shoutout to Thibaut Ninove)
* Fixing i18n support

= 1.1.8 =
* Improving labels
* Removing commented code

= 1.1.3 =
* Updating 'Tested up to' in readme.txt

= 1.1.2 =
* Adding language files sk_SK.po, sk_SK.mo

= 1.1.1 =
* Adding resend welcome email to user row action link.
* Converting edit_user to edit_users to fix soft error.

= 1.1.0 =
* Security: Escape translated strings.
* Refactor.
* Fix: Logic in notice.
* Add: Multisite compatibility.

= 1.0.3 =
* Security: Prevent direct access to php files.
* Security: Prevent direct access to directories.
* i18n: Use [translate.wordpress.org](https://translate.wordpress.org/) to translate the plugin to other languages.

= 1.0.2 =

* wp_new_user_notification() stopped sending passwords via email, and instead it sends a reset password link.

= 1.0.1 =

* Initial release.
