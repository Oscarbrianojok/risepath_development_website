# Security and private data

Report website security concerns privately to info@risepathdevelopment.org. Do not include passwords, private inquiry details or authentication secrets in GitHub issues.

- Only `public_html/` is a web document root. The CMS logic, shell, configuration templates, real configuration, runtime records and backups must be outside every publicly served directory.
- Copy the blank configuration examples into private actual files on the host. Never commit the real files, setup token, administrator credentials, content.json, private backups or mail logs.
- Use HTTPS; the admin endpoint requires it, establishes a secure SameSite Strict HttpOnly session, requires a CSRF token for POST actions and throttles repeated login attempts. The password is hashed using PHP's password API. Changing the password invalidates other active sessions on their next request.
- Public content is escaped for HTML rendering and draft records are not included in public feeds or the dynamic sitemap. The partnership form validates input, checks request origin, limits size/frequency and saves inquiries into a private locked data store before attempting mail notification.
- Keep the host patched and back up private records securely. The included tests are isolated development tests and not a substitute for hosting-specific security validation.
- The dashboard is designed for a single trusted administrator. The hosting account owner has access to private files. Do not install the test router on a live site.
