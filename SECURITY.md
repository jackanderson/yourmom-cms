# Security hardening

This revision addresses the findings in the initial source review: credential exposure through GET, unsafe administrator cookies, comment XSS and missing authorization/CSRF checks, HTTP-loaded scripts, unsafe username rendering, unbounded thumbnails, and PHP 8 comment failures. It also contains file access within an allowlisted section, removes arbitrary redirects, filters private comment fields, and moves writable data outside the web root.

## Verification

The disposable integration suite exercises successful login, session rotation, logout and revocation, password-change revocation, visitor CAPTCHA success/failure/replay, authenticated comments, JSON/text encoding, CSRF and method restrictions, login/comment throttling, private-file and traversal rejection, and bounded image previews. The local browser was checked for comment controls, the CAPTCHA dialog, and the login form without console errors.

The suite uses synthetic credentials only. It reads a disposable session fixture to test the valid CAPTCHA path; production contains no testing endpoint or challenge-retrieval API. No denial-of-service stress testing or production probing is performed.

## Deployment boundaries

- Tested with PHP 8.4 and its development server on Windows. Apache, TLS termination, and reverse-proxy configurations require deployment-specific verification.
- HTTPS is required outside localhost. Do not publish PHP's development server.
- Keep configuration outside the public web root in production (`CMS_CONFIG`). Keep private state outside it (`CMS_DATA_DIR`) and restrict its filesystem permissions.
- `.post` and `.html` content is trusted author-controlled HTML. Comments cannot write these files. Do not grant public content upload/write access.
- Application rate limits and the CAPTCHA reduce abuse but do not replace request/body limits, monitoring, backups, and moderation for a public site.
- Removing old libraries from the current tree does not remove them from historical Git commits.

The original Desktop website has not been changed by this hardening work. Apply and test a migration separately before replacing it.
