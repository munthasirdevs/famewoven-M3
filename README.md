# Famewoven

Famewoven's web platform and internal Command Center — combining the public agency website, creator and brand intake workflows, multi-portal authentication, and operations workspace built with Laravel 13, PHP 8.3+, and Tailwind CSS 4.

---

## Key Capabilities

### Public Website & Intake
- **Agency Pages**: Home, About, Services (14 specialized creator & X campaign service pages), Work & Case Studies, Insights, Contact, Creators application, and legal pages (Privacy, Terms, Cookies).
- **Lead & Creator Intake**: Strategy call booking (`strategy_calls`), creator vetting applications (`creator_applications`), newsletter subscriptions (`newsletter_subscriptions`), and custom public forms.
- **Privacy-First Analytics**: Consent-gated public traffic collection (`visitor_traffic`), bot/internal classification, masked IP storage, daily aggregation, retention purging, and data access/erasure endpoints.

### Multi-Portal Workspace & Admin Command Center
- **Four Isolated Portals**: `admin` (Staff Command Center), `client`, `partner` (`business_partner`), and `influencer`, each with scoped login, session tracking, and role enforcement.
- **Real-Time Admin Dashboard**: Role-scoped KPI cards with 7-day sparklines, 14-day dual-series pipeline & traffic activity chart, report date filtering, recent strategy inquiries & creator applications, calendar widget, and versioned caching (`DashboardCache`).
- **Operations & Collaboration**:
  - **Projects & Tasks**: Task workflows, review states, subtasks, dependencies, recurrences, checklists, comments, presence tracking, and client-scoped task visibility.
  - **Sheets, Forms & Documents**: Collaborative spreadsheet workbooks with formula engine & CSV import/export, dynamic form builder, and revisioned rich-text documents with PDF export.
  - **Billing & Finance**: Invoicing workspace, templates, draft autosave/conflict resolution, payment/credit/refund lifecycle, journals, expenses, and financial exports.
- **Profile & Security Management**:
  - **Profile Photo Upload**: Authenticated avatar upload, removal, and serving (`admin.profile.avatar.*`) displayed in the topbar and profile settings.
  - **Governance & Audit**: Activity audit logs, login attempt history, IP allowlist/blocklist rules, suspicious-IP detection, staff access reviews, general settings, and owner-gated God Settings with re-authentication.

### Security Architecture
- **Multi-Factor & Passkeys**: WebAuthn passkeys (`laravel/passkeys`) and recovery codes for privileged accounts.
- **Single-Device & One-IP Protection**:
  - `single_device_login`: Enforces one active session per account at sign-in.
  - `single_ip_session`: Binds active portal sessions to the sign-in IP and terminates sessions if the IP changes mid-session.
  - `allowed_login_ip`: Per-account One-IP lock configurable from the staff Profile page.
- **Hardening**: Strict security headers (CSP, `X-Frame-Options: DENY`, `nosniff`), origin/CSRF verification, password throttling, and no self-service password reset on the `/admin/login` portal.

---

## Tech Stack

- **Backend**: PHP `^8.3`, Laravel `^13.0`, `laravel/passkeys`, `brick/math`, `league/commonmark`, `symfony/html-sanitizer`
- **Frontend**: Blade, Tailwind CSS `^4.0`, Vite `^7.0`, GSAP, local variable fonts (`Inter`, `Space Grotesk`, `JetBrains Mono`)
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
   cp .env.example .env
   php artisan key:generate
   php artisan migrate --force
   npm install
   npm run build
   ```

2. **Start development servers**:
   ```bash
   composer run dev
   ```
   This starts `php artisan serve`, queue worker (`queue:listen`), `pail` logs, and `npm run dev`.

### Local performance preview

Use the production-built styles and a loopback PHP server with Zend OPcache enabled when available.

```bash
npm run build
composer run serve:fast
node scripts/performance-audit.mjs http://127.0.0.1:8000 4g 3 --check-public-assets
```

Pass a different port with `composer run serve:fast -- 8021` if port 8000 is busy. The preview revalidates PHP files on each request so edits remain visible.

### Production performance

Enable Zend OPcache in the PHP runtime that serves requests. Run `php artisan optimize` after installing the release and its environment configuration. Reload the PHP workers when switching releases if timestamp validation is disabled. Deploy the generated `public/css/site.css` with the Vite build.

If Redis is available, set `SESSION_BLOCK_STORE=redis` on all web instances to move session locks off the SQL database. Keep the lock store shared across instances. The session driver can be configured independently.

---

## Running Tests

Clear cached configuration and run the full PHPUnit test suite:

```bash
composer run test
```

Or run targeted suites directly:

```bash
php artisan test tests/Feature/AdminAuthTest.php
php artisan test tests/Feature/AdminEnhancementsTest.php
```

---

## Project Contacts

- **Brand**: Famewoven
- **Email**: [connect@famewoven.com](mailto:connect@famewoven.com)
- **Leadership**:
  - **Zayven Knox** — Founder
  - **Cyrus Rex** — Creative Director
  - **Munthasir Rahman** — CTO
  - **Irfan S. Mahi** — COO
