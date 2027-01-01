# Deploy RisePath Development Limited

This release is designed for a GitHub source repository and a PHP-capable host such as Namecheap cPanel. The archive contains no secrets. Production deployment is described below.

## 1. Verify before launch

- Confirm domain `risepathdevelopment.org` resolves to the correct hosting account and SSL is available.
- Confirm the general mailbox `info@risepathdevelopment.org` and partnership mailbox `partnerships@risepathdevelopment.org` exist, receive messages and have SPF/DKIM correctly configured. Configure DMARC as appropriate for the organisation.
- Confirm the legal organisation classification, actual contact information, authorised logo and imagery. Schema currently uses Organization, not NGO, because NGO status has not been verified.
- Review the website's privacy notice with the organisation and specify an approved process for inquiry retention, mailbox copies and backup deletion. No statutory compliance claim has been made.
- Enable PHP 8.1 or newer (prefer 8.3+ where supported), with sessions, JSON, password hashing, file locking and local mail transport. No MySQL required.

## 2. Put the correct files in the correct places

Use cPanel File Manager or your normal secure deployment method. Back up any existing site and private data first.

The primary domain may use `/home/ACCOUNT/public_html`. Confirm the actual document root in cPanel > Domains before copying.

1. Upload the **contents of this repository's public_html/** into the domain document root, including `.htaccess` and the assets folder. Preserve relative paths. Do not put the repository root, tests, Git history, private config or ZIP itself into the public directory.
2. In a private directory immediately ABOVE the document root, copy the risepath-phpmailer directory and these private files:
   - `risepath-cms-core.php`
   - `risepath-cms-shell.php`
   - risepath-editor.php, risepath-team.php, risepath-studio.php and risepath-studio-view.php
   - `risepath-cms-config.example.php`
   - `risepath-mail-config.example.php`
3. Copy the two example files to `risepath-cms-config.php` and `risepath-mail-config.php` in that SAME private directory. Do not rename/remove the examples: safe defaults are read from them if an actual config is absent. Keep actual configs out of Git. Use owner-only read/write permissions where the host permits (600 for configs, 700 for the runtime data folder).
4. The PHP endpoints assume the private files are directly above the website document root. If the parent directory is served by any domain, DO NOT place private files there. Ask your hosting administrator to use a genuinely non-public directory and adjust the shared PHP require/config paths before launching.
5. The PHP process must be able to create `risepath-private-data/` outside every public document root. Verify the folder and its contents cannot be accessed through any URL. Never move its data into public_html.
6. Review `.htaccess`. It adds security headers, custom 404 and disables directory listing. If your particular host denies `Options -Indexes`, ask its administrator to disable directory indexing using its supported settings and remove only that incompatible directive if necessary. Install SSL for both hostnames first. The included rewrite handles HTTPS and www; avoid competing redirects. The site metadata and origin check use that exact domain.

**If upgrading an existing site:** do not overwrite a configured private config, runtime data or existing content.json. Back up all of them first. The new CMS uses the previous content store format and adds inbox fields when needed. Remove any obsolete or publicly accessible legacy config/backups after verifying the new deployment. Never commit actual setup tokens, password hashes, inquiry records or mail logs.

## 3. Set up the administrator

1. In your privately copied `risepath-cms-config.php`, set `setup_token` to a unique random secret of at least 32 characters, generated in a password manager. Leave `site_url` set to the official HTTPS domain.
2. Visit **https://risepathdevelopment.org/admin.php** over HTTPS.
3. Enter the private token, choose a username and create a strong 14–72-byte administrator password. Once the administrator exists, immediately remove the setup token from the private config (set it back to an empty string).
4. The dashboard manages projects, news and publications. Choose a type, thematic area (optional), title, summary and full body; optionally add an HTTPS resource URL. Draft items are private. Published entries appear in Updates, individual article pages, the latest three homepage updates, site-wide search (latest 200 published entries) and the dynamic sitemap.
5. Open **Partnership inbox** to view, mark reviewed or delete submissions. Notification status is pending, accepted by the configured mail transport, or failed. Accepted does not guarantee delivery. The inbox is limited to 500 records; routinely review and remove entries under the organisation's retention policy.
6. Use the password change feature and sign out when finished. Admin sessions expire after 30 minutes of inactivity; changing the password invalidates other sessions on their next request. No public registration or self-service password reset is included. A trusted hosting administrator can assist with controlled recovery. Do not send your credentials in chat or email.

## 4. Configure mail and verify inquiries

The private mail config is prefilled with the approved partnership address as recipient and sender, and the official domain as origin. The visitor's validated email is the Reply-To address. The form saves the validated inquiry to the private inbox BEFORE attempting a notification. If local mail fails, the inquiry remains available in the dashboard.

- Verify PHP mail() is supported and authorised by the host to send from `partnerships@risepathdevelopment.org`. Check the recipient mailbox and spam folder using a harmless, clearly labelled test submission.
- If local mail is disabled or unreliable, the inbox remains usable, but switch to the bundled authenticated SMTP option below before relying on notification delivery. No SMTP passwords or third-party mail service credentials are in this repository.
- Do not add mail passwords in HTML, JavaScript, GitHub or publicly visible configuration.
- Test valid inquiry, invalid email, missing inputs, too-short proposal, honeypot, direct GET (405), cross-site POST (403), and throttling (429 after five valid submissions per client during a 15-minute window). Confirm records remain private and can be reviewed/deleted.

## 5. Launch acceptance checks

- Run GitHub Actions → Website quality checks. The workflow runs link/schema validation, JavaScript syntax checks, PHP lint, isolated CMS/inquiry integration tests and automated browser checks across five widths. Resolve failures before deploying.
- Confirm HTTPS, canonical domain, no directory listing, and custom 404 status on a nonexistent URL.
- Verify no private source, config, runtime directory, backups or test router can be requested from the public site.
- Check all navigation, search (Ctrl/Cmd+K and Escape), thematic filtering, mobile navigation, tab focus visibility and the context-aware partnership form at 320, 375, 768, 1024 and desktop widths. Reduced motion must work.
- Create a harmless CMS draft; verify it is absent from public article pages, search feed and sitemap. Publish it, verify display, then unpublish and delete it.
- Test that an inquiry is visible in the private dashboard and that email notification works; verify Reply-To and remove test records.
- Check official social preview image, title and description on sharing platforms. Submit **https://risepathdevelopment.org/sitemap.xml** to Google Search Console. The XML route includes published articles and the tracked XML is its static fallback. Robots.txt references the dynamic sitemap; search engines decide ranking independently.
- Replace/approve provisional branding and illustrative photography, and verify privacy practices before public launch. No fake partners, projects, results or impact statistics should be added.

## 6. Ongoing maintenance

Store backups of private configuration and `risepath-private-data/` in restricted, non-public storage. The content.json file includes the administrator hash, private drafts, inquiries and rate-limit records; never upload it to GitHub or share it. Keep the PHP runtime patched, periodically review the inbox, test backup restoration and monitor rejected email notifications. Preserve the data directory when upgrading source files.

## 7. GitHub vs hosting

GitHub repositories store source code and run the included CI checks; they are not the PHP host. GitHub Pages does not execute this backend. Use cPanel or another fully configured PHP host. Static-only hosts such as GitHub Pages or an unadapted Vercel deployment will not run the CMS/inquiry endpoints. Do not publish private PHP templates or actual config files as static assets.

This package was not connected to the real domain or mailbox. Live admin setup, server compatibility, mail delivery and actual responsive-browser verification must be performed as part of acceptance.

## Namecheap first installation ? exact procedure

Run the following from the project root on the prepared Windows workstation (PowerShell):
~~~powershell
$env:Path="C:\mycodes\IDEAS\innovate2day_website\.runtime;$env:Path"; $env:PYTHONPATH="$env:TEMP\rp-browser"; python tests/verify.py
~~~
On another workstation install PHP CLI, Node, Python and Playwright (python -m pip install playwright then python -m playwright install chromium); run python tests/verify.py. Never upload tests.

1. In cPanel ? Domains verify the document root is exactly /home/ACCOUNT/public_html and the parent is private. Point the apex A to the assigned hosting IP and www CNAME to risepathdevelopment.org; check for stale AAAA records. Use the authoritative DNS provider. In SSL/TLS Status or Namecheap SSL, verify a valid certificate covering both names before enabling the redirect. Select PHP 8.3 or newer with sessions and OpenSSL; turn display_errors off and log_errors on. PHP must run as the account owner.
2. Back up the account first. Upload risepath-release.zip to the HOME directory, never the web root. In cPanel Terminal use the following Bash block for a fresh or dedicated root. It backs up existing public files and private code, preserves existing configs and data, and does not delete unrelated files. Inspect any existing .htaccess before replacing it; merge cPanel-generated PHP handlers or other required site rules into the staged .htaccess first. Do not install over another application.
~~~bash
(
set -eu
cd "$HOME"
umask 077
test -d public_html
stage=$(mktemp -d "$HOME/rp-stage.XXXXXXXX")
unzip -q risepath-release.zip -d "$stage"
test -f "$stage/public_html/.htaccess"
backup=$(mktemp -d "$HOME/rp-backup.XXXXXXXX")
echo "Backup: $backup"
cp -a public_html "$backup/"
for file in risepath-*.php risepath-phpmailer risepath-private-data; do
  if [ -e "$file" ]; then cp -a "$file" "$backup/"; fi
done
for file in "$stage"/*.php; do
  name=$(basename "$file")
  case "$name" in *-config.php) if [ -e "$name" ]; then continue; fi;; esac
  install -m 600 "$file" "$name"
done
mkdir -p risepath-private-data risepath-phpmailer
chmod 700 risepath-private-data risepath-phpmailer
chmod 600 risepath-{cms,mail}-config.php
for file in "$stage"/risepath-phpmailer/*; do install -m 600 "$file" risepath-phpmailer/; done
find risepath-private-data -type f -exec chmod 600 {} +
find "$stage/public_html" -type f -exec chmod 644 {} +
find "$stage/public_html" -mindepth 1 -type d -exec chmod 755 {} +
cp -R "$stage/public_html/." public_html/
chmod 755 public_html/assets
find public_html/assets -type f -exec chmod 644 {} +
chmod 644 public_html/.htaccess public_html/*.html public_html/*.php public_html/robots.txt public_html/sitemap.xml
php -l risepath-cms-config.php
php -l risepath-mail-config.php
)
~~~
Without Terminal: File Manager ? Settings ? Show Hidden Files. Extract in an empty private staging folder in Home. Copy all root PHP files from the release and risepath-phpmailer into Home (preserve existing private configs), create risepath-private-data in Home, and copy the contents of staged public_html including .htaccess into the actual document root. Use Change Permissions as above. Keep cPanel's own document-root permissions. Remove the staging copy and archive after verification. To roll back, restore the saved public files and matching code/configs from the private backup; preserve new inquiries and reconcile any data changes before restoring storage.

3. The prelaunch lookup showed Namecheap BasicDNS and eforward MX records. Inventory forwarding aliases and recreate required destinations first. In Namecheap Domain List ? Manage ? Advanced DNS ? Mail Settings switch Email Forwarding to Custom MX using the hosting account values when the new mailboxes are ready. Recheck DNS before making changes. Edit TXT records under Host Records; replace forwarding-only SPF when forwarding is retired.

Email Accounts ? Create info, partnerships and edmond.bradley under risepathdevelopment.org. Set independent strong passwords. For these cPanel-hosted mailboxes only, Email Routing ? select domain ? Local Mail Exchanger ? Change. In Zone Editor or authoritative external DNS, use Namecheap's assigned hosting MX target and priority (not an IP or CNAME); verify its A record. Do not switch an existing external mail provider without migrating mail first.
4. Email Deliverability ? Manage ? copy the exact suggested SPF TXT at the apex and DKIM TXT at the displayed selector (usually default._domainkey). Use Repair only where cPanel controls DNS. Merge authorised senders into ONE SPF record; never publish a second SPF. DKIM keys and SPF addresses depend on the account. Both mailboxes share these records. Add one TXT at _dmarc (TTL 3600) if absent:
~~~text
v=DMARC1; p=none; rua=mailto:info@risepathdevelopment.org; adkim=r; aspf=r
~~~
Do not weaken existing enforcement. Monitor reports, verify alignment for every sender, then move to quarantine and finally reject. Test inbound and outbound for both addresses with an external mailbox and inspect Authentication-Results for SPF, DKIM and DMARC.
5. Default transport is PHP mail. For SMTP open Email Accounts ? partnership ? Connect Devices ? Secure SSL/TLS Settings. In the private risepath-mail-config.php change transport to smtp, smtp_host to the secure outgoing hostname only, and smtp_password to the mailbox password. Keep smtp_username as the full partnership address. Escape backslashes and single quotes in PHP single-quoted values. Run php -l after saving. The included PHPMailer uses implicit TLS 465 with certificate verification. This is a manual switch, not a retry that could duplicate mail. Update the bundled PHPMailer files together from official releases.
6. Generate the one-time token privately in Terminal:
~~~bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
~~~
Paste it into the empty setup_token string in the private CMS config. Follow section 3, clear it immediately after setup, lint again, sign out and verify login. Submit a labelled inquiry from the live partnership page. Check the dashboard, partnership mailbox and Reply-To using a controlled external address; delete the test. A failed notification does not resend automatically.
7. Verify redirects retain path and query (308 then 200), a missing page returns 404, private URLs return 403/404, and the sitemap returns XML:
~~~bash
curl -IL 'http://www.risepathdevelopment.org/work.html?category=community'
curl -IL https://www.risepathdevelopment.org/
curl -I https://risepathdevelopment.org/not-a-page
curl -I https://risepathdevelopment.org/risepath-private-data/content.json
curl -I https://risepathdevelopment.org/risepath-cms-config.php
curl -fsS https://risepathdevelopment.org/sitemap.xml
~~~
In Google Search Console add the Domain property risepathdevelopment.org, publish Google's exact verification TXT at the apex alongside SPF, verify ownership, then Sitemaps ? Add a new sitemap ? https://risepathdevelopment.org/sitemap.xml ? Submit. Check Success and inspect the homepage. Leave the verification TXT in place.

## GitHub updates and optional administrator verification

Push reviewed changes to Oscarbrianojok/risepath_development_website on main.
After both test jobs pass, download the risepath-cpanel artifact from GitHub Actions.
Unpack the outer artifact locally; upload only the inner release ZIP to cPanel Home.
Use this archive for manual recovery only. Preserve existing private configuration.
Run python tests/package_release.py to build the same ZIP locally.

To require a Brevo SMS after the administrator password, enable PHP cURL and
activate transactional SMS with sufficient credits and an approved sender in Brevo.
In the private risepath-cms-config.php only, enter brevo_api_key, brevo_admin_phone
(country code and digits without +), and brevo_sender, then set brevo_sms_enabled
to true. Never put real values into the tracked example. Test in a new browser
session with cPanel recovery access available. Codes expire after five minutes
and allow five guesses. SMS requests use the existing eight-attempt per-IP limit
over 15 minutes. Delivery failures block new logins when enabled. To recover
through cPanel, set the flag to false privately, correct the settings and re-enable.
SMS is separate from partnership mail. No visitor phone numbers go to Brevo.

## Visual website editor

Enable PHP DOM and GD. Keep the release rewrite rules for / and .html pages.
Sign in at /admin.php and choose Edit website. Pick a page and select a field
in the preview or sidebar. Use Links to edit destinations separately from labels.
Use Sections to hide or show top-level sections or change their backgrounds.
The editor previews layout without scripts; test interactive behaviour on the live page.
Photo replacements are re-encoded as JPEG (opaque white behind transparency).
Save draft is private. Publish includes site-wide header, footer and palette drafts.
Load previous version creates a draft for the page and shared settings; review it
before publishing. Drafts, published values and history are stored with CMS data.
Back up the whole private directory including images. Source updates must preserve
the original template text for field matching; check edited pages after template changes.

## Team accounts and approvals

The initial account retains full access as a super admin. Sign in again after the upgrade.
On the dashboard, expand Manage administrators to add an Admin or Super admin.
Use a unique password per person and deliver it privately. Each person changes their own
password on the dashboard. Every super admin has the same publishing and account powers.
Only super admins can access inquiries or delete published content.

Admins save personal drafts or submit entries and visual edits for approval. For articles,
choose Submit for approval under Status and save. For pages, use Submit for approval in
the editor. Saving as a draft again removes the work from review. Super admins expand an
item under Awaiting approval, then approve and publish or return it with a note.
Submissions include shared changes for that page. Stale approvals are refused. Resolve
conflicting super-admin drafts before approving. If the live original changed, copy the
proposed changes, discard the outdated submission and reapply them to the new version.
The optional Brevo setting uses one shared phone, not individual factors for team members.

## Production bridge

Push to main. After source, browser, CMS and packaging checks pass, GitHub Actions
fast-forwards production to the tested commit using its built-in GITHUB_TOKEN.
Keep this branch restricted to releases; do not push to it manually.
Namecheap runs the private copy of [ops/deploy.php](ops/deploy.php) every five minutes.
It reads the public GitHub production ref and downloads the matching commit over
verified HTTPS. No SSH, FTP, personal GitHub token or cPanel secret is stored in CI.
Changing repository visibility or disabling Actions write access stops promotion.
The live job compares /risepath-version.txt to the commit and checks robots,
sitemap, pages and bot access. Run python tests/live_crawl.py for a one-off check.

The server owns credentials, CMS records, media and host PHP directives.
Use Git for code changes, not File Manager: drift in managed files is repaired
by the next run. Use python tests/sitemap.py after adding or removing HTML pages.
Search Console should use https://risepathdevelopment.org/sitemap.xml.
Private admin, missing pages and form result screens intentionally remain noindex.

To reinstall, copy ops/deploy.php to ~/rp-deploy/deploy.php (700 directory, 600 file)
outside public_html. Use PHP CLI with zip and curl, /usr/bin/git, and a five-minute
cron running php /home/risezeif/rp-deploy/deploy.php. The private deploy runner
is not self-updating: install reviewed runner changes separately. Check the private
manifest.json for deployed hashes and backup-* for changed files. Retain recent
backups outside the web root and monitor account disk usage. For rollback, revert
the source change on main and let CI promote the revert. Pause cron before manual
restoration, otherwise drift repair will restore production. Never restore over
current CMS data or private settings. An unknown PHP handler stops publication
rather than silently replacing it.
