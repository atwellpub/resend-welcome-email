=== Resend Welcome Email ===
Contributors: adbox, ramiy, jazbek, afragen, titus, tbnv
Donate link: hudson.atwell@gmail.com
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Tags: users, welcome-email, user-management, password-reset
Requires at least: 5.3
Tested up to: 7.2
Stable Tag: 2.0.0
Requires PHP: 7.4

Resend a user's welcome email, with a fresh link to set their password, from the Users screen or their profile.

== Description ==

When a user is having trouble logging in, or never set a password, this plugin sends them WordPress's own welcome email again, the one with their login details and a fresh link to set their password.

It sits beside WordPress's own password reset controls:

* **Users screen:** "Resend welcome email" in each user's row, and in the Bulk actions menu to send to several users at once. Works on single sites and on the network Users screen.
* **Edit User screen:** a "Resend Welcome Email" button under "Send Reset Link" in Account Management. It sends without leaving the page and shows when the email was last sent, and by whom.

After each send, a notice names the recipient and says how long the new link works. Earlier links stop working. Only people who can edit that user see the controls.

The email goes to the user only. A second send to the same user within a minute is skipped, so a double click cannot break the link that was just sent.

= For developers =

The plugin is developed on GitHub, where you can report issues and send pull requests. Three hooks are available:

* `resend_welcome_email_sent` (action) fires after a welcome email is resent, with the recipient's `WP_User` and the sender's user ID. Use it for audit logging.
* `resend_welcome_email_notify` (filter) sets who receives the email: `'user'` (the default) or `'both'` to copy the site administrator, as 1.x did.
* `resend_welcome_email_throttle_seconds` (filter) sets how long to wait before the same user can be sent another welcome email. The default is 60 seconds; return 0 to turn the wait off.

The Edit User screen sends through a REST route, `POST /wp-json/resend-welcome-email/v1/users/{id}/send`, which needs the same permissions as the buttons.

[Follow Development on GitHub](https://github.com/atwellpub/resend-welcome-email "Follow and contribute on GitHub")

[Follow Developer on Twitter](https://twitter.com/atwellpub "Follow the developer on Twitter")

= Credits =

* [Arlyansyah707](https://github.com/Arlyansyah707) responsibly reported the cross-site request forgery issue fixed in 1.2.0.
* [Tibor Repček](https://github.com/tiborepcek/ "Tibor Repček on GitHub") translated the plugin into Slovak (slovenčina).
* [Thibaut Ninove](https://twitter.com/tbnv "Thibaut Ninove on Twitter") translated it into French.

== Installation ==

1. Upload the `resend-welcome-email` folder to the `/wp-content/plugins/` directory, or install the plugin from the Plugins screen in WordPress.
1. Activate it on the Plugins screen.

== Frequently Asked Questions ==

= Do you provide support for this plugin? =

Please [open an issue on GitHub](https://github.com/atwellpub/resend-welcome-email/issues) if you run into a problem. I am accepting pull requests too, so fire away.

== Upgrade Notice ==

= 2.0.0 =
Security release, and a rewrite. Fixes a cross-site request forgery issue in the resend link. The site administrator no longer gets a copy of each resend; the resend_welcome_email_notify filter brings it back. Requires PHP 7.4 or later.

= 1.2.0 =
Security release. Fixes a cross-site request forgery issue in the resend link. Update as soon as possible.

== Changelog ==

= 2.0.0 =
* Security: Includes the CSRF fix from 1.2.0. The resend link carries a nonce bound to the recipient, and the request is refused with a 403 unless the nonce, the recipient and the sender's permissions all check out.
* A second resend to the same user within 60 seconds is skipped, so a double click no longer invalidates the reset link that was just sent.
* The resend control now sits beside WordPress's own password reset controls. On the Edit User screen it is a button under "Send Reset Link" in Account Management, replacing the "Send New" link in Personal Options, and it sends without leaving the page.
* Adds a "Resend welcome email" bulk action to the Users screen.
* Notices now name the recipient, say how long the new link works, and report users who were skipped. They show once and cannot be faked with a crafted URL.
* The Edit User screen shows when the welcome email was last sent, and by whom. Deleting the plugin removes these records.
* The site administrator no longer receives a "New User Registration" copy of each resend, as the user is not new. Use the `resend_welcome_email_notify` filter to keep it.
* Users whose password may not be reset are no longer offered a resend, since the email's link could not be created.
* If WordPress cannot send the email, the screen now says so instead of reporting success.
* Labels now use sentence case to match WordPress ("Resend welcome email"). The bundled French and Slovak translations cover the 1.x strings only, so the new strings show in English until they are translated on translate.wordpress.org.
* Rewritten as namespaced, object-oriented PHP following the WordPress Coding Standards, with PHPCS, PHPStan, PHPUnit and end-to-end tests against the latest WordPress run in CI.
* The resend request now goes through admin-post.php and returns to the screen it came from, so reloading the page no longer sends another email.
* Adds the link to the network admin Users screen on multisite.
* Adds the `resend_welcome_email_sent` action and the `resend_welcome_email_notify` and `resend_welcome_email_throttle_seconds` filters, and a REST route for the Edit User screen.
* Bundled translations now load on `init`, as WordPress 6.7 and later expect.
* Requires PHP 7.4 and WordPress 5.3 or later.
* Removed: the global `Resend_Welcome_Email` class, the `Load_Resend_Welcome_Email()` function and the `RESEND_WELCOME_EMAIL_*` constants. Code that used them should use the hooks above.

= 1.2.0 =
* Security: The resend action now verifies its nonce, so a link or image on another site can no longer make a logged-in administrator's browser send a welcome email (CSRF).
* Security: The resend action now checks that the current user can edit the target user, and the link is only shown when they can.
* Thanks to [Arlyansyah707](https://github.com/Arlyansyah707) for reporting the CSRF issue responsibly.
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
