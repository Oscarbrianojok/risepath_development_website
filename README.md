# RisePath Development Limited

Official website source for RisePath Development Limited, Uganda. Domain: **https://risepathdevelopment.org**.

This repository contains the complete frontend, PHP content management system, partnership inquiry backend, local images, SEO metadata and automated quality checks. It is configured for conventional PHP hosting (especially Namecheap cPanel), with no database or build system required.

## What is included

- Responsive institutional homepage, About, six detailed thematic pages, work directory, partnerships, contact, privacy notice and custom 404 page.
- Dynamic projects, news and publications directory, individual articles, homepage updates, searchable published content and dynamic XML sitemap.
- Password-protected administrator at `/admin.php`: create, edit, publish, unpublish or delete content. Review and delete incoming partnership inquiries in a private inbox.
- AJAX partnership form with strict validation, honeypot, rate limiting, durable private storage and best-effort email notifications.
- Local WebP/JPEG imagery, responsive navigation, keyboard-accessible search, reduced-motion support and official domain/email metadata.
- Source validation and isolated PHP integration tests and browser regression tests under `tests/`.

## Repository structure

```text
public_html/                   # The ONLY public website directory
  index.html                    # Homepage entry point
  about.html, work.html, ...    # Institutional pages
  updates.php                   # Public posts and articles
  admin.php                     # Private admin authentication and dashboard
  send-partnership.php          # Validated form handler
  content-feed.php, sitemap.php # Published-content endpoints
  assets/                      # CSS, JavaScript, images and logo
  .htaccess                    # Apache web-root settings
risepath-cms-core.php           # Private CMS/storage logic
risepath-cms-shell.php          # Shared public PHP header/footer
risepath-cms-config.example.php # Safe blank setup configuration template
risepath-mail-config.example.php# Official email configuration template
tests/                         # Development-only checks
.github/workflows/quality.yml  # CI, no production credentials or deployment
DEPLOYMENT.md                   # Installation, configuration and launch checklist
SECURITY.md                     # Safe handling of credentials and private data
.gitignore                      # Excludes local configurations and runtime records
```

## Upload the source to GitHub

1. Extract the ZIP into a new folder. Do not put the ZIP itself into the repository.
2. Create a new GitHub repository. A private repository is recommended until RisePath approves its public release and confirms asset rights.
3. Upload the extracted files and folders, including hidden files (`.gitignore`, `.github`, `public_html/.htaccess`). Alternatively, in the extracted folder run:

```sh
git init
git add .
git commit -m "Finalize RisePath Development Limited website"
git branch -M main
git remote add origin https://github.com/YOUR-ACCOUNT/YOUR-REPOSITORY.git
git push -u origin main
```

Use your actual repository URL. Do not commit live private configuration, the runtime data directory or backup files. The quality workflow runs on pushes and pull requests. Check the Actions tab for the result.

**GitHub is source control, not the PHP hosting server.** GitHub Pages and static hosting do not execute PHP, so they cannot run the CMS, dynamic articles or form handler. Never enable GitHub Pages on the repository root or expose PHP source/configuration as downloadable files. For the complete website use a PHP host and follow DEPLOYMENT.md.

## Local checks

```sh
python3 tests/check_source.py
node --check public_html/assets/main.js
node --check public_html/assets/search-index.js
find . -type f -name '*.php' -exec php -l {} \;
python3 tests/smoke_php.py
```

PHP 8.1+ and Python 3 are required for the PHP integration tests. PHP 8.3+ is recommended on the production host. The integration test creates a disposable local administrator, writes only into a temporary directory, and uses a deliberately failing mail transport; no actual messages are sent. It does not require real credentials.

The browser tests can also run locally after installing Playwright 1.55.0 and its Chromium runtime; see the repository CI workflow. They use mocked form responses and test five viewport widths.

For a local public preview, run `php -S 127.0.0.1:8000 -t public_html` and open http://127.0.0.1:8000. The real administrator intentionally rejects HTTP. The test-only router emulates HTTPS for integration tests and must never be used in deployment.

## Release status

The static source validation and JavaScript syntax checks were run during preparation. The PHP CLI and full browser runtime were unavailable in the preparation environment; the CI workflow is included for PHP lint, functional integration testing and browser regression checks. Run the workflow and live hosting checks before accepting the production release.

The logo is provisional and the photographs are illustrative. Replace or approve them before launch. No project, publication, impact figure, street address, legal registration status or social profile has been invented. The initial content library is empty until an administrator publishes actual material. The website privacy notice describes the included implementation; RisePath should confirm its actual data handling and retention practices before publication.
