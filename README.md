# Your Mom CMS

A small, file-based PHP CMS by Jack Anderson, extracted from jackanderson.net. Originally written 11 years ago, it worked with PHP 7.3 and was designed to be as simple as humanly possible. No database or Composer install is required.

## Run locally

Requires PHP 8.4 with the GD extension enabled (for CAPTCHA and images). The frontend also loads YUI, jQuery 1.6.2, and jQuery UI 1.8.14 from external CDNs, so internet access is required for the original layout and interactions.

1. Copy `config.example.ini` to `config.ini` if it does not already exist.
2. Set `adminpass` to a unique password and `cryptpass` to a unique random salt. Customize the site name, welcome text, and administrator name.
3. From this directory, run:

   ```sh
   php -S 127.0.0.1:8080 router.php
   ```

4. Open http://127.0.0.1:8080. Stop the server with Ctrl+C.

The initial local extraction includes an ignored `config.ini` with generated credentials. It is not committed. Clones must create their own configuration. Open `/admin` to sign in using the password from your configuration.

For Apache, enable PHP, `mod_rewrite`, and `.htaccess` overrides. Keep configuration, metadata, logs, and Git internals inaccessible over HTTP; the included router and `.htaccess` block these paths.

## Content

Directories prefixed with `_` become sections. `_thoughts` is the default section. Each section can have `section.ini` with an `order` value. Posts are `.post` files containing HTML. Companion `.meta` files hold titles, ordering, and comments. A sample post is included. The PHP process needs write access to content metadata for comments and ordering changes.

Theme/template files are `index.php`, `site.css`, `site.js`, and `img/`. The original theme and portrait are retained; replace them for a different site. `mime.types` supports content downloads. Required bundled frontend libraries are under `3rdparty/`.

## Extraction changes and limits

- Removed the unrelated `/tinyc` reverse proxy and its hardcoded backend.
- Replaced `create_function()` with a closure and normalized Windows-generated URLs.
- Added a portable development router, sample configuration/content, and Git exclusions.
- Excluded the original credentials, personal posts/media, logs, deployment webhooks, unrelated projects, and unused getID3 library.
- Preserved the legacy Flash players for source completeness. Flash playback does not work in modern browsers; direct media links remain available. Modernizing playback is separate work.

This is a legacy CMS prepared for local development, not a security-modernized production release. Authentication, comments, and old frontend dependencies need review before public hosting.

## Upload to GitHub

Create an empty GitHub repository, then run in this folder:

```sh
git remote add origin https://github.com/YOUR_USERNAME/YOUR_REPOSITORY.git
git push -u origin main
```

Only tracked files are uploaded. `config.ini` and logs are ignored. The sample content is tracked; review future content before committing it.

## Licensing

No new license has been assigned to the original CMS or artwork. Choose your desired license before inviting reuse. Bundled third-party files retain their original notices and terms; see `THIRD_PARTY.md`.
