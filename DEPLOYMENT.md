# Deploy RisePath Development Limited

This release is designed for a GitHub source repository and a PHP-capable host such as Namecheap cPanel. It does not deploy itself or include secrets.

## 1. Verify before launch

- Confirm domain `risepathdevelopment.org` resolves to the correct hosting account and SSL is available.
- Confirm the general mailbox `info@risepathdevelopment.org` and partnership mailbox `partnership@risepathdevelopment.org` exist, receive messages and have SPF/DKIM correctly configured. Configure DMARC as appropriate for the organisation.
- Confirm the legal organisation classification, actual contact information, authorised logo and imagery. Schema currently uses Organization, not NGO, because NGO status has not been verified.
- Review the website's privacy notice with the organisation and specify an approved process for inquiry retention, mailbox copies and backup deletion. No statutory compliance claim has been made.
- Enable PHP 8.1 or newer (prefer 8.3+ where supported), with sessions, JSON, password hashing, file locking and local mail transport. No MySQL required.

## 2. Put the correct files in the correct places

Use cPanel File Manager or your normal secure deployment method. Back up any existing site and private data first.

The primary domain may use `/home/ACCOUNT/public_html`. Confirm the actual document root in cPanel > Domains before copying.

1. Upload the **contents of this repository's public_html/** into the domain document root, including `.htaccess` and the assets folder. Preserve relative paths. Do not put the repository root, tests, Git history, private config or ZIP itself into the public directory.
2. In a private directory immediately ABOVE the document root, copy these four files:
   - `risepath-cms-core.php`
   - `risepath-cms-shell.php`
   - `risepath-cms-config.example.php`
   - `risepath-mail-config.example.php`
3. Copy the two example files to `risepath-cms-config.php` and `risepath-mail-config.php` in that SAME private directory. Do not rename/remove the examples: safe defaults are read from them if an actual config is absent. Keep actual configs out of Git. Use owner-only read/write permissions where the host permits (600 for configs, 700 for the runtime data folder).
4. The PHP endpoints assume the private files are directly above the website document root. If the parent directory is served by any domain, DO NOT place private files there. Ask your hosting administrator to use a genuinely non-public directory and adjust the shared PHP require/config paths before launching.
5. The PHP process must be able to create `risepath-private-data/` outside every public document root. Verify the folder and its contents cannot be accessed through any URL. Never move its data into public_html.
6. Review `.htaccess`. It adds security headers, custom 404 and disables directory listing. If your particular host denies `Options -Indexes`, ask its administrator to disable directory indexing using its supported settings and remove only that incompatible directive if necessary. Enable the host's SSL / Force HTTPS feature and canonical redirect from www to non-www (https://risepathdevelopment.org). The site metadata and origin check use that exact domain.

**If upgrading an existing site:** do not overwrite a configured private config, runtime data or existing content.json. Back up all of them first. The new CMS uses the previous content store format and adds inbox fields when needed. Remove any obsolete or publicly accessible legacy config/backups after verifying the new deployment. Never commit actual setup tokens, password hashes, inquiry records or mail logs.

## 3. Set up the administrator

1. In your privately copied `risepath-cms-config.php`, set `setup_token` to a unique random secret of at least 32 characters, generated in a password manager. Leave `site_url` set to the official HTTPS domain.
2. Visit **https://risepathdevelopment.org/admin.php** over HTTPS.
3. Enter the private token, choose a username and create a strong 14–72-byte administrator password. Once the administrator exists, immediately remove the setup token from the private config (set it back to an empty string).
4. The dashboard manages projects, news and publications. Choose a type, thematic area (optional), title, summary and full body; optionally add an HTTPS resource URL. Draft items are private. Published entries appear in Updates, individual article pages, the latest three homepage updates, site-wide search (latest 200 published entries) and the dynamic sitemap.
5. Open **Partnership inbox** to view, mark reviewed or delete submissions. Notification status is pending, accepted by the local mail transport, or failed. Accepted does not guarantee delivery. The inbox is limited to 500 records; routinely review and remove entries under the organisation's retention policy.
6. Use the password change feature and sign out when finished. Admin sessions expire after 30 minutes of inactivity; changing the password invalidates other sessions on their next request. No public registration, multi-user roles, media upload or self-service password reset is included. A trusted hosting administrator can assist with controlled recovery. Do not send your credentials in chat or email.

## 4. Configure mail and verify inquiries

The private mail config is prefilled with the approved partnership address as recipient and sender, and the official domain as origin. The visitor's validated email is the Reply-To address. The form saves the validated inquiry to the private inbox BEFORE attempting a notification. If local mail fails, the inquiry remains available in the dashboard.

- Verify PHP mail() is supported and authorised by the host to send from `partnership@risepathdevelopment.org`. Check the recipient mailbox and spam folder using a harmless, clearly labelled test submission.
- If local mail is disabled or unreliable, the inbox remains usable, but set up an authenticated SMTP transport with your hosting administrator before relying on notification delivery. No SMTP passwords or third-party mail service credentials are in this repository.
- Do not add mail passwords in HTML, JavaScript, GitHub or publicly visible configuration.
- Test valid inquiry, invalid email, missing inputs, too-short proposal, honeypot, direct GET (405), cross-site POST (403), and throttling (429 after five valid submissions per client during a 15-minute window). Confirm records remain private and can be reviewed/deleted.

## 5. Launch acceptance checks

- Run GitHub Actions → Website quality checks. The workflow runs link/schema validation, JavaScript syntax checks, PHP lint, isolated CMS/inquiry integration tests and automated browser checks across five widths. Resolve failures before deploying.
- Confirm HTTPS, canonical domain, no directory listing, and custom 404 status on a nonexistent URL.
- Verify no private source, config, runtime directory, backups or test router can be requested from the public site.
- Check all navigation, search (Ctrl/Cmd+K and Escape), thematic filtering, mobile navigation, tab focus visibility and the context-aware partnership form at 320, 375, 768, 1024 and desktop widths. Reduced motion must work.
- Create a harmless CMS draft; verify it is absent from public article pages, search feed and sitemap. Publish it, verify display, then unpublish and delete it.
- Test that an inquiry is visible in the private dashboard and that email notification works; verify Reply-To and remove test records.
- Check official social preview image, title and description on sharing platforms. Submit **https://risepathdevelopment.org/sitemap.php** to Google Search Console. The static sitemap.xml is only a fallback and does not include future articles. Robots.txt references the dynamic sitemap; search engines decide ranking independently.
- Replace/approve provisional branding and illustrative photography, and verify privacy practices before public launch. No fake partners, projects, results or impact statistics should be added.

## 6. Ongoing maintenance

Store backups of private configuration and `risepath-private-data/` in restricted, non-public storage. The content.json file includes the administrator hash, private drafts, inquiries and rate-limit records; never upload it to GitHub or share it. Keep the PHP runtime patched, periodically review the inbox, test backup restoration and monitor rejected email notifications. Preserve the data directory when upgrading source files.

## 7. GitHub vs hosting

GitHub repositories store source code and run the included CI checks; they are not the PHP host. GitHub Pages does not execute this backend. Use cPanel or another fully configured PHP host. Static-only hosts such as GitHub Pages or an unadapted Vercel deployment will not run the CMS/inquiry endpoints. Do not publish private PHP templates or actual config files as static assets.

This package was not connected to the real domain or mailbox. Live admin setup, server compatibility, mail delivery and actual responsive-browser verification must be performed as part of acceptance.
