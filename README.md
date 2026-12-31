# Your Mom CMS

A small, file-based PHP CMS by Jack Anderson, extracted from jackanderson.net. Originally written in 2015, it worked with PHP 7.3 and was designed to be as simple as humanly possible. No database or Composer install is required.

This revision hardens the legacy CMS for PHP 8.4 and uses native browser controls instead of the original frontend libraries.

## Run locally

Requires PHP 8.4 with GD enabled. There are no remote JavaScript or stylesheet dependencies.

From this directory:

```sh
php tools/setup.php
php -S 127.0.0.1:8080 router.php
```

The setup tool prompts for an administrator password (12–72 bytes); input may be visible in your terminal. It stores only a password hash in ignored `config.ini`. It also creates configuration from `config.example.ini` when needed. Do not pass passwords in URLs or command-line arguments. The local extraction's existing generated password has already been migrated to a hash; run setup to choose a password you know.

Open http://127.0.0.1:8080. If that port is occupied, use another, such as `8765`. Stop the server with Ctrl+C. Visit `/admin` to log in or log out. Running setup again changes the password and invalidates existing administrator sessions. To migrate another legacy configuration without changing its existing strong password, use `php tools/setup.php --migrate`.

## Private storage and production setup

The default writable data directory is a sibling of this repository named `.cms-data-<site-id>`, outside the document root. It contains sessions, comment JSON, locks, and bounded rate-limit state. Back it up with your content. The PHP process needs write access to that directory; the content folders can remain read-only.

Set `CMS_DATA_DIR` to an absolute private directory to choose its location. Set `CMS_CONFIG` to an absolute configuration file outside the document root for production. Both are environment variables configured by your server administrator. The app refuses a data directory inside its document root.

Public deployments require HTTPS. Plain HTTP is accepted only when both the client address and Host header identify localhost. Forwarded HTTPS headers are deliberately not trusted. Behind a reverse proxy, configure your trusted web server/FastCGI layer to set the actual PHP `HTTPS` value correctly; do not pass through client-supplied forwarding headers blindly.

## Content and comments

Directories prefixed with `_` become sections; `_thoughts` is the default. Section names must contain only letters, digits, underscores, and hyphens. `section.ini` can contain `name` and `order`. `.post` and `.html` files are trusted, site-owner-authored HTML; do not let untrusted people upload or edit them. The CSP blocks inline scripts, external assets, and plugins. Inline event handlers and inline styles in old posts need migration.

Companion `.meta` files supply `title`, `description`, and `order`. These fields are rendered as text. Edit content and metadata on disk; the obsolete drag/edit UI is not included. Legacy comments in `.meta` files remain readable and are imported into private JSON storage on the first new comment. Author IP addresses are not returned by the public comments API.

Visitors authenticate with a server-held, five-minute, single-use CAPTCHA, then can comment for 30 minutes. Comments and names are plain text. The server chooses the author from the authenticated session, requires a CSRF token and POST, and enforces length, frequency, and per-post limits. The CAPTCHA is a lightweight spam check, not a substitute for moderation or edge abuse controls.

Native audio/video players support browser-compatible media such as MP3 and MP4; no Flash or remote player scripts are loaded. Image previews use one allowed size, 200 × 150, with source size/pixel limits and no disk thumbnail cache. Direct content links enforce section containment and allowed extensions. Raw `.post`/`.html` downloads are served as plain text.

## Security changes

- Password hashes and server-side sessions replace password-derived admin cookies.
- Sessions expire after 30 minutes idle or 8 hours total, rotate at authentication, and are revoked on logout. Password changes revoke administrator authorization.
- Session cookies are HttpOnly and SameSite=Strict, and Secure on HTTPS.
- Mutations require POST and a session CSRF token. Rate limits are stored server-side and do not reset when a client changes its cookie.
- Visitor text uses safe DOM/text rendering. JSON has its own content type; there is no `eval()`.
- Content paths, extensions, symlinks, and thumbnail dimensions are validated. Public redirects cannot target arbitrary destinations.
- Comment updates use a lock covering the entire read/modify/atomic-replace operation. Comment author IPs are not stored in new comments.
- Removed old third-party scripts, external HTTP assets, Flash, and the unrelated `/tinyc` proxy.

See `SECURITY.md` for scope and verification. These changes do not constitute an independent security audit or a guarantee against all vulnerabilities.

## Tests

Requires Python 3.10+ as well as PHP/GD:

```sh
python tests/security_regression.py --php /path/to/php --ini /path/to/php.ini
```

The test suite starts a local server on port 8765 (override with `--port`), uses a temporary copy with disposable credentials and data, and removes it afterward. It does not modify your real content or configuration.

## Licensing

See [LICENSE](LICENSE) for the MIT license. Previous commits contain historical third-party libraries and their notices.
