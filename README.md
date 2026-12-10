# Resend Welcome Email

[![CI](https://github.com/atwellpub/resend-welcome-email/actions/workflows/ci.yml/badge.svg)](https://github.com/atwellpub/resend-welcome-email/actions/workflows/ci.yml)

A WordPress plugin that resends a user's welcome email, with a fresh link to set their password, from the Users screen or their profile. Install it from [WordPress.org](https://wordpress.org/plugins/resend-welcome-email/).

## What the plugin adds

- **Users screen:** a "Resend welcome email" row action, and a bulk action of the same name. Both work on single sites and on the network Users screen.
- **Edit User screen:** a "Resend Welcome Email" button under core's "Send Reset Link". It sends without leaving the page and shows when the email was last sent, and by whom.

Only people who can edit a user see the controls for that user. The email goes to the user only. Each send makes a new link and earlier links stop working, so a second send to the same user within 60 seconds is skipped.

Requires WordPress 5.3 and PHP 7.4 or later.

## Hooks and REST route

| Hook | Type | Use |
|---|---|---|
| `resend_welcome_email_sent` | action | Fires after a send, with the recipient's `WP_User` and the sender's user ID. |
| `resend_welcome_email_notify` | filter | Who receives the email: `'user'` (default), or `'both'` to copy the site administrator as 1.x did. |
| `resend_welcome_email_throttle_seconds` | filter | Seconds before the same user can be sent another. Default 60; `0` turns the wait off. |

```php
// Send the administrator a copy of each resend, as 1.x did.
add_filter( 'resend_welcome_email_notify', fn() => 'both' );
```

The Edit User screen sends through `POST /wp-json/resend-welcome-email/v1/users/{id}/send`, which needs the same permissions as the buttons. Cookie requests also need a `wp_rest` nonce in the `X-WP-Nonce` header. It answers 200 when sent, 403 when not allowed, 429 with `retry_after` when the user was sent one moments ago, and 500 when WordPress could not send the email.

## Development

```bash
composer install
composer check    # line cap, PHPCS, PHPStan and PHPUnit
```

`composer lint`, `composer analyse` and `composer test` run the steps one at a time. No source file may pass 900 lines; `bin/check-file-size.sh` enforces it.

The end-to-end checks run against a real WordPress in Docker through [wp-env](https://www.npmjs.com/package/@wordpress/env):

```bash
npm install --global @wordpress/env
wp-env start
bash tests/e2e/run.sh
```

CI runs all of this on every push, plus a check that `languages/resend-welcome-email.pot` lists every translatable string. To refresh the POT file:

```bash
wp-env run cli --env-cwd=wp-content/plugins/resend-welcome-email \
	wp i18n make-pot . languages/resend-welcome-email.pot --exclude=tests,vendor,bin,assets --skip-js
```

Classes live in `src/`, one per file, named the WordPress way: `Admin\Resend_Action` is `src/admin/class-resend-action.php`. `.distignore` and `.gitattributes` list what stays out of the WordPress.org package.

## Reporting a security issue

Please report security issues privately, not in a public issue. Use **Report a vulnerability** on this repository's Security tab.

## Credits

- [Arlyansyah707](https://github.com/Arlyansyah707) responsibly reported the cross-site request forgery issue fixed in 1.2.0.
- [Tibor Repček](https://github.com/tiborepcek/) translated the plugin into Slovak.
- [Thibaut Ninove](https://twitter.com/tbnv) translated it into French.

## License

GPL-2.0-or-later. See the plugin header in `resend-welcome-email.php`.
