# Famewoven

Famewoven's web platform and internal Command Center combines a public agency website, creator and brand intake, multi-portal authentication, and an operations workspace built with Laravel 13 and Tailwind CSS 4.


---

## Key Capabilities

### Public Website & Intake
- **Agency Pages**: Home, About, Services (14 specialized creator & X campaign service pages), Work & Case Studies, Insights, Contact, Collaboration for brands and creators, and legal pages (Privacy, Terms, Cookies).
- **Lead & Creator Intake**: Strategy call booking (`strategy_calls`), creator vetting applications (`creator_applications`), newsletter subscriptions (`newsletter_subscriptions`), and custom public forms.
- **Privacy-First Analytics**: Consent-gated public traffic collection (`visitor_traffic`), bot/internal classification, masked IP storage, daily aggregation, retention purging, and data access/erasure endpoints.

### Multi-Portal Workspace & Admin Command Center
- **Four Isolated Portals**: `admin` (Staff Command Center), `client`, `partner` (`business_partner`), and `influencer`, each with scoped login, session tracking, and role enforcement.
- **Real-Time Admin Dashboard**: Role-scoped KPI cards with 7-day sparklines, 14-day dual-series pipeline & traffic activity chart, report date filtering, recent strategy inquiries & creator applications, calendar widget, and versioned caching (`DashboardCache`).
- **Operations & Collaboration**:
  - **Projects & Tasks**: Task workflows, review states, subtasks, dependencies, recurrences, checklists, comments, presence tracking, and client-scoped task visibility.
  - **Billing & Finance**: Invoicing workspace, templates, draft autosave/conflict resolution, payment/credit/refund lifecycle, journals, expenses, and financial exports.
- **Profile & Security Management**:
  - **Profile Photo Upload**: Authenticated avatar upload, removal, and serving (`admin.profile.avatar.*`) displayed in the topbar and profile settings.
  - **Governance & Audit**: Activity audit logs, login attempt history, IP allowlist/blocklist rules, suspicious-IP detection, staff access reviews, general settings, and administrator-only God Mode with password verification for advanced settings.

### Security Architecture
- **Multi-Factor & Passkeys**: WebAuthn passkeys (`laravel/passkeys`) and recovery codes for privileged accounts.
- **Single-Device & One-IP Protection**:
  - `single_device_login`: Enforces one active session per account at sign-in.
  - `single_ip_session`: Binds active portal sessions to the sign-in IP and terminates sessions if the IP changes mid-session.
  - `allowed_login_ip`: Per-account One-IP lock configurable from the staff Profile page.
- **Hardening**: Strict security headers (CSP, `X-Frame-Options: DENY`, `nosniff`), origin/CSRF verification, password throttling, and no self-service password reset on the `/admin/login` portal.

---

## Tech Stack

- **Backend**: PHP `8.4.1+` for the committed lockfile, Laravel `^13.0`, `laravel/passkeys`, `brick/math`, `league/commonmark`, and `symfony/html-sanitizer`
- **Frontend**: Blade, Tailwind CSS `^4.0`, Vite `^7.0`, GSAP, and local variable fonts. Use Node.js 22.12+ in a supported release line for asset builds.
- **Database & Testing**: MySQL (production/local) and SQLite (`:memory:` in PHPUnit), PHPUnit `^12.5`

---

## Local Setup

1. **Install dependencies & initialize environment**:
   ```bash
   composer run setup
   ```
   Or manually:
   ```bash
   composer install
   php scripts/setup-environment.php
   php artisan migrate --force
   npm ci
   npm run build
   ```
   The setup script initializes a missing environment file and preserves an existing application key. Configure the intended local database before running migrations.

2. **Start development servers**:
   ```bash
   composer run dev
   ```
   This starts `php artisan serve`, queue worker (`queue:listen`), `pail` logs, and `npm run dev`.

   Use the address printed by Artisan. In local development with a loopback `APP_URL`, Famewoven accepts the active loopback port for cookie preferences and other protected forms. The browser still needs the matching session token. Production uses the origins configured in `APP_URL` and `APP_TRUSTED_ORIGINS`. Google redirects must match the registered callback URL.

### Launch planner

Edit `config/launch.php` to change the USD planning estimates, creator counts, monthly distribution discount and delivery options. The homepage calculator and the inquiry form use the same rate settings. A quote request creates a normal inquiry. It does not start a subscription or charge a payment method.

### Collaboration and sign-in

The public page is `/collaboration`. Older links to `/creators` redirect there. Creator applications appear in the admin creator list. Brand briefs from `/collaboration?for=brands` appear under Clients. The separate `/contact` form is for requesting a call or quote.

| Audience | Signup after submission | Sign in after approval |
| --- | --- | --- |
| Creator | `/influencer/signup` | `/influencer/login` |
| Brand | `/client/signup` | `/client/login` |

The signup page receives the submitted name and email through the session. The applicant requests an email link, verifies the account and waits for an administrator to grant access. Saving a brief alone grants no workspace access. If God Mode makes signup unavailable, the form still confirms receipt and skips the signup redirect.

### Local performance preview

Use the production-built styles and a loopback PHP server with Zend OPcache enabled when available.

```bash
npm run build
composer run serve:fast
node scripts/performance-audit.mjs http://127.0.0.1:8000 4g 3 --check-public-assets
```

Pass a different port with `composer run serve:fast -- 8021` if port 8000 is busy. The preview revalidates PHP files on each request so edits remain visible.

### Production deployment

Document root must be `public/`. Use HTTPS, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the canonical HTTPS origin, and `SESSION_SECURE_COOKIE=true`. Preserve the application key and back up the database and private files before releasing. Configure writable `storage/` and `bootstrap/cache/`. Keep `storage/app/private/` outside the public asset tree. If using a TLS-terminating proxy, validate trusted proxy configuration in the deployment so HTTPS and per-IP login policies use the actual request scheme and client address.

Install from the lockfiles with `composer install --no-dev --optimize-autoloader --no-interaction` and `npm ci`, then run `npm run build`. Ship `public/build/` together with the generated files in `public/css/`, `public/js/vendor/`, and `public/fonts/`. Set up mail delivery with a verified sender. Run `php artisan migrate --force` against the release database, followed by `php artisan optimize`. Enable Zend OPcache on web workers and reload them when switching releases if timestamp validation is disabled.

Run a supervised queue worker and restart it after deployment with `php artisan queue:restart`. Set the worker timeout below the queue visibility or retry interval. Run `php artisan schedule:run` once a minute on the designated scheduler host. Check `/up` for application boot and verify database access, mail, queue delivery, and private file downloads separately.

If Redis is available, set `SESSION_BLOCK_STORE=redis` on all web instances to move session locks off the SQL database. Keep the lock store shared across instances. The session driver can be configured independently.

---

## English content and search indexing

Use English for public pages, portal messages, emails, PDF labels, fixtures and project documentation. The application defaults to English. Workspaces can choose US or UK English for formatting. The automated text check flags non-Latin scripts in project files. Review the wording of new copy as well, since other languages also use the Latin alphabet.

The [public page list](app/Support/PublicSeo.php) drives canonical links, structured data and `/sitemap.xml`. The sitemap includes published services, case studies and articles from the configuration catalogs. Keep `public/sitemap.xml` out of the release so the web server forwards requests to Laravel. The sitemap in [robots.txt](public/robots.txt) and the public origin use `https://famewoven.com`.

## Google sign-in and two-step verification

The password form stays available on all four portals. [Google sign-in setup](GOOGLE_AUTH.md) covers the optional OAuth client, passkeys, authenticator apps, recovery codes and release checks.

## Workspace access and page availability

The two internal roles are Admin and Staff. Client, partner and influencer accounts use separate portals.

1. Open **Staff directory** and invite each person as Staff. The recipient verifies their email.
2. Open **Manage access** for that person. Enter a title such as CMO or COO, select their pages and save. Titles have no effect on permissions. New staff can use their account and security pages before you assign other pages.
3. Open **God Mode** in the sidebar. Pick a status and save it, or use a row switch to hide a page or make it live. Turn on the master switch to apply the choices. Turning it off pauses them and keeps individual staff restrictions in place.
4. Use **Advanced settings** for sensitive changes. These require a recent password check and a second administrator’s approval when multiple active administrators exist.

Hidden pages return 404. Maintenance returns 503 with a retry time. Coming soon displays a notice and rejects submissions. Disabled pages return 403. A section restriction takes precedence over its child pages. Sign-in, account recovery, security and God Mode remain available. An administrator can always open /admin/god-mode directly.

### Upgrading existing installations

Back up the database and private files before upgrading. Deploy the complete code tree including deletions, rebuild the Composer autoloader and clear stale Laravel caches. Run the migrations before reopening the site.

    composer install --no-dev --optimize-autoloader
    php artisan optimize:clear
    php artisan migrate --force

The December 28 migrations permanently remove the retired workbook, form builder and document tables and their private attachments. They merge permanent super administrators into Admin and convert editors and viewers to Staff with corresponding page grants. Review admin assignments before upgrading because each Admin gains access to God Mode and finance. Check temporary elevations and reissue access as needed. Restoring the previous data requires the backup.

## Running Tests

Clear cached configuration and run the full PHPUnit test suite:

```bash
composer run test
```

Or run targeted suites directly:

```bash
php artisan test tests/Feature/AdminAuthTest.php
php artisan test tests/Feature/AdminEnhancementsTest.php
php artisan test tests/Feature/InquiryAndExportRegressionTest.php tests/Feature/LaunchPlannerTest.php
php artisan test tests/Feature/RequestForgeryTest.php tests/Feature/PageAccessTest.php
node tests/Browser/public-pages.mjs
node tests/Browser/collaboration.mjs
node tests/Browser/responsive-pages.mjs
node tests/Browser/cookie-preferences.mjs
node tests/Browser/google-auth.mjs
```

The browser checks use Chrome and isolated SQLite databases. The public page check exercises eight viewport sizes and simulated form failures. The responsive check covers public pages and signed-in portals at six sizes, with sample invoices, projects and tasks. The cookie check starts a temporary PHP server on an alternate port, exercises expired sessions and conflicting cookies, then submits a test launch estimate. The authentication check uses test credentials and a simulated Google cancellation.

---

## Project Contacts

- **Brand**: Famewoven
- **Email**: [connect@famewoven.com](mailto:connect@famewoven.com)
- **Leadership**:
  - **Zayven Knox** — Founder
  - **Cyrus Rex** — Creative Director
  - **Munthasir Rahman** — CTO
  - **Irfan S. Mahi** — COO
