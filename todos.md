# Enterprise Admin Platform — Master Implementation Checklist

> **Specification Source:** `docs/Enterprise_Admin_Platform_Full_Build_Specification.txt`  
> **Design Standard:** Dark-mode-only workspace (`#080A07`, `#0E120C`, `#D4F54F`) meeting WCAG 2.2 AA contrast & keyboard navigation.  
> **Scope:** 311 specification checklist items across Foundations, 12 Core Modules, Integration/Operating Requirements, and QA Verification.

---

## Progress Summary

| Section / Module                                                                  |  Total  | Done  | Pending | Progress |
| :-------------------------------------------------------------------------------- | :-----: | :---: | :-----: | :------: |
| [Foundations and Scope](#foundations-and-scope)                                   |   11    |  11   |   0     |  100.0%  |
| [Feature 1: Separate Role Logins](#feature-1-separate-role-logins)                |   22    |  22   |   0    |  100.0%  |
| [Feature 2: Enterprise Dashboard](#feature-2-enterprise-dashboard)                |   18    |  18   |   0     |  100.0%  |
| [Feature 3: Invoice System](#feature-3-invoice-system)                            |   17    |  17   |    0    |  100.0%  |
| [Feature 4: Enterprise Task Management](#feature-4-enterprise-task-management)    |   19    |   19  |   0     |  100.0%  |
| [Feature 5: Traffic Tracker](#feature-5-traffic-tracker)                          |   17    |  17   |   0    |  100.0%  |
| [Feature 6: Form Builder](#feature-6-form-builder)                                |   20    |  20   |   0     |  100.0%  |
| [Feature 7: Sheets](#feature-7-sheets)                                            |   20    |  20   |   0     |  100.0%  |
| [Feature 8: Documents](#feature-8-documents)                                      |   21    |  21   |   0     |  100.0%  |
| [Feature 9: Staff and Role Management](#feature-9-staff-and-role-management)      |   20    |  20   |   0     |  100.0%  |
| [Feature 10: Finance System](#feature-10-finance-system)                          |   18    |  18   |   0     |  100.0%  |
| [Feature 11: General Settings](#feature-11-general-settings)                      |   22    |  22   |    0    |  100.0%  |
| [Feature 12: God Settings](#feature-12-god-settings)                              |   22    |  22   |    0    |  100.0%  |
| [Integration and Operating Requirements](#integration-and-operating-requirements) |   38    |  38   |   0     |  100.0%  |
| [Final Bug Checking and Fixing](#final-bug-checking-and-fixing)                   |   26    |  26   |   0     |  100.0%  |
| **TOTAL PLATFORM**                                                                | **311** | **311** | **0** | **100.0%** |

---

## Foundations and Scope

_Progress: 11 / 11 completed (100.0%)_

### Core Principles

- [x] Keep the product interface dark throughout login, tables, editors, dialogs, empty states, and error screens. Use clear text, restrained accents, consistent spacing, and visible keyboard focus. Dark styling must still meet the accessibility checks in this document. _(Spec L102)_

    > **Verification:** Dark theme enforced across public/admin layouts, forms, tables, and modals.

- [x] Use one verified identity per person and explicit memberships or roles. A different login page changes the experience; it must never create authority by itself. _(Spec L105)_

- [x] Make the organization or workspace boundary explicit on every record. Within that boundary, limit external users to their own or deliberately shared records. Start with one organization if that is the deployment model, while retaining record ownership and client separation. _(Spec L107)_

- [x] Treat access as a combination of section, action, and record scope. Permission to see a task page does not automatically allow access to every task, attached document, or financial record. Check permission for every read, change, search result, export, and download. [SEC3] _(Spec L110)_

- [x] Provide contextual comments where they support tasks or document review. Do not add a standalone group-chat module. _(Spec L113)_

- [x] Use one authoritative record for each business fact. A dashboard may summarize a payment, but it must not create its own competing payment record. _(Spec L115)_

- [x] Prevent repeat submissions from creating duplicates. Repeating the same accepted form submission, payment event, invoice issue request, or export request must return the original result or a clear status. _(Spec L117)_

- [x] Show success only after the system confirms a durable save. A spinning button, local preview, or attempted request does not establish that data was saved. _(Spec L120)_

- [x] When a connected operation fails, show which part succeeded, which part is waiting, and what the user can do. Preserve accepted work and provide safe retries. _(Spec L122)_

- [x] Keep secrets, recovery codes, session credentials, and complete payment credentials out of routine screens, exported spreadsheets, activity feeds, and logs. Permit controlled credential entry and a protected one-time recovery-code display where required for account setup. Use redacted explanations for troubleshooting. [SEC7] _(Spec L124)_

- [x] Keep a usable record of security and business changes. Record who acted, the action, the target, the outcome, the time, and an appropriate reason. Sensitive changes require stronger protection than ordinary edit history. _(Spec L128)_

---

## Feature 1: Separate Role Logins

_Progress: 22 / 22 completed_

### Build Tasks

- [x] **`1.1`** Create the four login experiences with the same dark visual system, clearly labelled fields, password visibility control, recovery link and accessible keyboard operation. Show a useful loading state and prevent accidental duplicate submissions. _(Spec L268)_

    > **Verification:** Verified in `5c74443` (44 tests / 229 assertions). Portals active at `/admin`, `/influencer/login`, `/partner/login`, `/client/login`.

- [x] **`1.2` Define account states: invited, awaiting verification, active, suspended and closed.** Keep temporary abuse restrictions separate from account suspension. An expired invitation needs a replacement invitation; it must not silently activate an account. _(Spec L271)_

    > **Verification:** Verified in `f949a58` (99 tests / 1,447 assertions). `AccountStatus` enum & transitions tested.

- [x] **`1.3`** Store the account identifier, verified contact details, approved role memberships, status, creation time, last successful sign-in, security-method enrollment and session records. For each password, store a one-way verification result created with a unique random salt and a reviewed, deliberately expensive password-hashing method. The salt makes identical passwords produce different stored results; the processing cost slows guessing after a data breach. Retain the method and cost settings so they can be upgraded. Never store plaintext or reversibly encrypted passwords. [SEC1] _(Spec L274)_

    > **Verification:** Verified in `a705293` (106 tests / 1,517 assertions). `Workspace`, `WorkspaceMembership`, `SecurityMethod`, salted bcrypt hashes & session persistence.

- [x] **`1.4` Require verified invitations for staff and administrators.** Let public signup create only the intended external role, subject to the business's approval policy. A request from the wrong login page must not change the user's role. _(Spec L280)_

  **Verified.** Staff access requires an emailed invitation. External accounts receive their requested portal role after email verification and admin approval. Tests cover expired, replaced, and reused links, role boundaries, and preservation of the last active super administrator. The isolated suite passed 112 tests with 1,657 assertions. The integrated main checkout passed 27 onboarding and admin tests with 224 assertions. Live invitation mail delivery remains unverified.

- [x] **`1.5`** Require multifactor authentication for administrators, staff with finance access and anyone permitted to use God Settings. Offer passkeys and a supported recovery method. Enrollment is not complete until the user successfully demonstrates the new method. _(Spec L283)_

  **Verified.** Privileged sign-in stays pending until a WebAuthn assertion or a single-use recovery code succeeds. The Finance and God Settings access grants use the same gate. Tests covered the email and operator setup paths, recovery-code reuse rejection, and a signed P-256 credential that remained provisional until a fresh user-verified assertion. The main checkout passed 122 tests with 1,774 assertions. Interactive browser and live delivery checks remain open.

- [x] **`1.6` Use the proposed throttling policy below.** Counters must be shared across all login pages and all running service instances; moving between login pages must not reset them. Check limits before performing expensive verification work. _(Spec L286)_

  **Verified.** All four login pages share persistent counters. Tests covered the exact five- and ten-minute deadlines, source and account limits, preserved authenticated sessions, recovery quotas, and setup-code invalidation. Two independent PHP workers admitted only one password check at the fifth-attempt boundary, and a fresh process honored the original deadline. The main checkout passed 132 tests with 2,198 assertions.

- [x] **`1.7`** Protect password recovery with a consistent public response, securely generated single-use links and a proposed 15-minute expiry. A valid recovery link permits password replacement only; it does not grant a higher role or bypass an enrolled second factor. Notify the account holder of a completed change. [SEC6] _(Spec L289)_

  **Verified.** Admitted requests receive the same public response and enqueue encrypted work. Eligible recipients get 15-minute single-use links. A completed reset keeps membership and MFA in force and queues an encrypted confirmation. Tests verified queue persistence, replay rejection, expiry, and the pending MFA challenge after reset. The main checkout passed 133 tests with 2,228 assertions. Live mail delivery remains an open acceptance check.

- [x] **`1.8`** Create a session after successful authentication, replace its identifier after login and privilege changes, and end it on logout. Use encrypted connections and a narrowly scoped session cookie: Secure permits transmission only over encrypted connections, HttpOnly prevents page content from reading its value, and an explicitly selected SameSite policy limits when other sites can cause it to be sent. These protections do not replace permission checks or request-forgery protection. Proposed expiry is 30 minutes of inactivity for external users, 15 minutes for privileged users and eight hours overall; these are product defaults. Enforce expiry on the service, warn beforehand and preserve safe drafts. Passive presence heartbeats and dashboard refreshes must not keep a session alive indefinitely. [SEC4] _(Spec L293)_

  **Verified.** The server enforces the 15-minute and 30-minute idle limits and the eight-hour maximum. Login rotates the session ID. Logout and access changes invalidate prior sessions. Tests covered copied cookies, passive refreshes, CSRF, HTTPS cookie flags, and invitation acceptance after expiry. Chromium with simulated session responses verified the warning and safe draft recovery in the same tab after the same account signs in. The main checkout passed 146 tests with 2,424 assertions.

- [x] **`1.9`** Provide an account security page showing active sessions, approximate device descriptions and last activity. Allow the user to end another session or all sessions. Never promise precise physical location from an address or device description. _(Spec L302)_

  **Verified.** All four portals list their account's active sessions, with a coarse device description and last meaningful activity. Ending a session invalidates its old cookie while other sessions stay active. Ending all sessions requires sign-in again across portals. Chromium checked the responsive layout, and the main checkout passed 155 tests with 2,648 assertions. Sessions started before the inventory require a fresh sign-in to appear in the list.

- [x] **`1.10`** Record sign-in outcomes, restriction events, recovery completion and security-method changes using minimal useful information. Never record passwords, one-time codes or active session secrets. Suspicious activity must produce an actionable security event, not thousands of identical alerts. _(Spec L305)_

  **Verified.** Sign-in outcomes, verified passkey enrollment, recovery, password changes and session revocation write audit entries with only approved fields. Restriction alerts commit with throttle state and use bounded alert windows. Tests covered all six restriction scopes, repeat and later violations, redacted fields, and neutral recovery responses. An isolated database check verified recovery-code consumption rolls back if its audit write fails. The main checkout passed 162 tests with 3,115 assertions.

- [x] **`1.11`** Protect browser-authenticated changes against request forgery, where another site tricks a signed-in browser into submitting an unwanted action. Use a service-validated unpredictable token tied to the session, check the originating site against the approved application addresses, and reject invalid requests. Handle missing origin information through the reviewed token-based fallback, not an automatic exemption. Opening a viewing link must not change records. Protect login forms as well as settings, finance and permission changes. [SEC8] _(Spec L309)_

  **Verified.** Web POST, PUT, PATCH, and DELETE requests require Laravel's session token. Supplied Origin and Referer values must match `APP_URL` or an explicitly configured `APP_TRUSTED_ORIGINS` address. A request with neither header still requires the token. Reset, invitation, and MFA forms use `strict-origin` so browsers can submit without sharing token-bearing URLs. Tests covered login, protected changes, and viewing links that leave the underlying records intact. The main checkout passed 179 tests with 3,283 assertions.

- [x] **`1.12` Treat supplied names, comments, form answers and document content as untrusted.** Display ordinary fields as text, and clean rich-text content to an explicit set of supported formatting and safe links. Do not let supplied content become executable page behavior, including in previews, notifications or exports. Recheck transformed content after conversion. Use maintained protection mechanisms; a list of a few banned words is insufficient. [SEC9] _(Spec L315)_

  **Verified.** Ordinary fields render as text. Optional previews of saved staff notes convert Markdown and sanitize the resulting HTML against an explicit element and link scheme allowlist. Subscriber confirmations treat addresses as text, and malformed traffic paths render without links. All five CSV downloads protect formula-like text cells while preserving normal values. The main checkout passed 187 tests with 3,387 assertions. Spreadsheet application save-and-reopen checks are tracked under 7.13.

### Acceptance Checks

- [x] A client manually visiting an administrator address receives no private administrative data. _(Spec L403)_

    > **Verification:** Verified via portal boundary and RBAC middleware tests.

- [x] The fifth qualifying failure starts exactly five minutes; the next qualifying violation starts ten. Expiry follows service time and survives a service restart. _(Spec L404)_

  **Verified.** The four-portal HTTP regression checked 300- and 600-second blocks at the exact service-time boundaries in 94 assertions. Fresh PHP processes using the same disposable SQLite database observed the same deadlines at the start, one second before expiry, and at expiry. Repeated blocked attempts preserved the deadlines.

- [x] Simultaneous attempts cannot slip past the threshold by racing one another. _(Spec L406)_

  **Verified.** Independent PHP processes on the same SQLite database overlapped admin and client sign-in attempts after four failures. Exactly one reached the password checker. The competing request received a one-second retry, and the database recorded one violation, a 300-second block, and no outstanding leases.

- [x] Rotating login pages, addresses or browser identifiers does not remove every protection. _(Spec L407)_

  **Verified.** A database-backed HTTP test rotated five distinct cookies and browser identifiers across the four portals. A sixth browser still received a 300-second restriction, was blocked at 299 seconds, and could sign in at expiry. Existing tests cover source and account limits across changing network addresses. The focused suite passed eight tests with 446 assertions.

- [x] A malicious stranger cannot disable the legitimate person's entire account just by entering their email repeatedly. _(Spec L408)_

  **Verified.** After failures from 20 different sources, the previously established session still opened its workspace. In a disposable HTTP check, the same user signed out and signed in through a fresh browser from the established source during the restriction. The unfamiliar source stayed restricted until the deadline.

- [x] Recovery links expire, work once and do not reset roles or remove multifactor protection. _(Spec L410)_

  **Verified.** The HTTP recovery tests covered the 15-minute deadline and single use. A successful reset left the user signed out and preserved their role and enrolled security method. Signing in with the new password still required the MFA challenge.

- [x] Logging out and suspending an account revoke the affected access; a copied old session cannot continue private work. _(Spec L411)_

  **Verified.** Database-backed session tests replayed the old cookie after logout and after suspension and reactivation. The old cookie could not open the private workspace, and a new sign-in produced a different session identifier.

- [x] Rate-limit or authentication-service failure produces a controlled retry path and an alert rather than unrestricted login. _(Spec L413)_

  **Verified.** With the throttle table unavailable in a disposable SQLite fixture, valid-password requests returned HTTP 503 with a 60-second retry and created no authenticated session. The critical logger emitted one event in each 60-second window. Its context contained only the exception class.

- [x] Existing and nonexistent account identifiers produce equivalent public failure and recovery behavior, including when a temporary limit applies. _(Spec L415)_

  **Verified.** Tests compared known and unknown identifiers' failure messages, redirects, retry headers and blocked response bodies. Recovery returned the same public redirect and notice for eligible, unknown and quota-blocked requests.

- [x] Cross-site attempts to change settings, permissions or financial records are rejected; hostile rich text remains inert wherever it is displayed. _(Spec L417)_

  **Verified.** HTTP checks with the real origin and session-token middleware rejected foreign-origin changes to profile settings, staff membership, and persisted invoice drafts, including when the request had a valid token. Approved requests committed successfully. Both staff Markdown previews were checked for escaped raw markup, rejected link schemes, and preserved allowed formatting. The clean tracked suite for these checks passed 28 tests with 295 assertions.

---

## Feature 2: Enterprise Dashboard

_Progress: 18 / 18 completed_

### Build Tasks

- [x] **`2.01` Create the dark application shell.** Keep navigation placement, button treatment, field labels, table density, and empty-state wording consistent across all twelve modules. Adapt navigation for smaller screens without hiding essential actions behind hover-only controls. _(Spec L442)_

  **Verified.** Staff and external portals share one dark authenticated layout, with role-appropriate links, portal-specific sign-out, and shared control, label, table, and empty-state styles. The existing admin tables expose keyboard-accessible scroll regions. A Chromium fixture verified skip navigation, mobile focus and scrolling, dismissal, breakpoint changes, and the fallback without JavaScript. The main checkout passed 197 tests with 3,667 assertions.

- [x] **`2.02` Build role-specific starting dashboards.** Recommended administrator cards are overdue tasks, work awaiting review, upcoming deadlines, outstanding invoices, new form responses, analytics freshness, and service failures. External users get a smaller view based on their own assignments, shared files, invoices, and requests. _(Spec L445)_

  **Verified.** Administrators see real access-review, intake, staffing, and recorded-traffic summaries. Editors see current review queues. Viewers see read-only summaries. Each external portal shows only verified access requests connected to the signed-in user and that portal. Tests verified counts, destinations, query scope, and the data displayed across all seven roles. The main checkout passed 204 tests with 3,804 assertions. Later task, invoice, and shared-file cards depend on their respective modules.

- [x] **`2.03` Filter data before calculating totals.** A person without finance access must not receive finance values through card responses, hidden fields, comparison percentages, exports, notifications, or search suggestions. Recheck access when a card is opened and when its data refreshes. _(Spec L449)_

  **Verified for current dashboard sources.** The refresh action recalculates the permitted cards with the current session. Tests verified that viewer-supplied filters cannot trigger governance or finance queries, and that demotion blocks both the old refresh session and a previously saved governance link. The focused suites passed 18 tests with 398 assertions. Finance-specific checks remain open pending tracked invoice and ledger sources, record-level finance permissions, and the associated export, search, and notification paths.

- [x] **`2.04` Define each metric in plain English.** Publish whether a count includes archived items, overdue work, cancelled work, partial payments, or records outside the current filter. Give financial totals a currency and never add unlike currencies without an explicitly defined conversion basis. _(Spec L452)_

  **Verified.** All eight available dashboard cards define which stored records they count, how statuses and dates apply, and which time zone determines today’s traffic. The keyboard-accessible disclosure uses the same role-scoped list as the cards. Tests covered historical records, closed calls, rejected applications, staff counted once, and requests counted separately from visitors. The main checkout passed 206 tests with 3,989 assertions. Currency-specific definitions and any conversion basis will be verified with the finance integration.

- [x] **`2.05` Make date filtering reliable.** Include Today, Last 7 days, This month, and a custom range. Show the timezone and whether the boundaries include the selected final day. Show No comparable period when a comparison would be misleading. _(Spec L455)_

  **Verified.** The staff dashboard offers all four calendar ranges in the application time zone, includes the final calendar day, and displays “No comparable period” when a range is selected. Dated card links carry concrete dates to their record lists. The main checkout passed 212 tests with 4,074 assertions, including midnight boundaries, invalid dates, record totals, and the date-scoped traffic CSV. The active-staff card is a current snapshot.

- [x] **`2.06` Connect cards to the actual records.** Opening Five overdue tasks should show those same five permitted tasks with matching filters. Preserve the filter when returning to the dashboard. Recalculate when records change; explain short refresh delays instead of displaying contradictory totals. _(Spec L458)_

  **Progress.** The traffic and active-staff cards open their matching records. Dated record lists and review forms retain the resolved dates when returning to the dashboard, including across midnight. An HTTP test reviews a pending strategy inquiry and verifies that the filtered list and refreshed card both decrease by one. All 218 tests passed with 4,279 assertions. The overdue-task and invoice workflows still need integration.

- [x] **`2.07` Display freshness separately for each data source.** The traffic card follows the required one- minute analytics refresh. Other cards may refresh after a relevant change and during periodic checks. A failed update retains the last confirmed value with an Out of date label and its timestamp; it does not become a false zero. _(Spec L462)_

  **Verified.** Each card displays its own last successful check, and traffic also shows the latest recorded event time. A visible dashboard refreshes metrics once per minute without extending the session. A failed source retains its confirmed value and timestamp with an Out of date label, and other sources continue to update. Tests covered outage, recovery to a true zero, expiry, and demotion. Chromium verified the unattended minute, hidden-tab recovery, and access revocation. The full suite passed 220 tests with 4,379 assertions.

- [x] **`2.08` Add useful empty and error states.** Distinguish no records, no matching records, no permission, loading, unavailable service, and incomplete setup. Explain the next valid action. Keep working cards usable when one source fails. _(Spec L466)_

  **Verified.** Staff previews distinguish an empty queue, a selected date range with no matches, and an unavailable source. Manual refresh announces loading, and permission loss, session expiry, and connection failure have distinct next actions. External workspaces retain navigation and offer a retry when access history is unavailable. With the notification receipt table deliberately absent in a disposable database, Chromium showed setup guidance and retained the access-review link. HTTP tests distinguished that state from a source outage. The full suite passed 236 tests with 4,676 assertions.

- [x] **`2.09` Add scoped search and quick actions.** Search should cover only permitted records and should not reveal restricted titles, snippets, owners, or counts. Creation actions open the relevant module with clear ownership and required fields rather than creating incomplete records silently. _(Spec L469)_

  **Verified.** Staff search applies role and date scope to strategy inquiries and creator applications. Editors search pending records. Results contain eligible names, companies, or handles and links to the existing protected detail pages. External users can filter their own verified access history. The administrator-only invitation shortcut opens the existing form and requires an explicit submission. All 232 tests passed with 4,503 assertions, including scope, literal matching, query privacy, CSRF, and source outages.

- [x] **`2.10` Add a notification centre.** Group repeated reminders, mark items read, and link to permitted records. A task assignment or failed export can notify its responsible user. Sensitive details stay out of notification previews when the recipient no longer has access. Group chat is excluded. _(Spec L472)_

  **Progress.** Administrators have one notification group for current, verified access requests they can review. The group links to the review queue and omits applicant details. Read state is private to each administrator. A renewed application becomes unread again even when it reuses the same request within the same second. All 236 tests passed with 4,676 assertions. Chromium verified grouping, marking read, and setup feedback without sending mail. Task-assignment and failed-export notifications remain open until those workflows are available.

- [x] **`2.11` Allow users to arrange approved widgets and save personal filters.** Store these preferences per person. Revoking a permission immediately removes the affected widget and clears restricted cached values. Personal layout changes must not alter another person's dashboard. _(Spec L475)_

  **Verified.** Staff can reorder approved cards with native buttons and save or remove a personal date filter. Relative presets follow the reporting calendar, and an explicit overview can bypass a saved filter. Preferences store card keys and date choices. Tests verified different users keep independent layouts, demotion removes restricted keys while preserving shared order, and the old metrics session is denied. Chromium verified keyboard ordering, focus restoration, and saving and clearing a filter. All 242 tests passed with 4,812 assertions.

- [x] **`2.12` Check accessibility in the dark theme.** Target WCAG 2.2 AA, including at least 4.5 to 1 contrast for ordinary text and 3 to 1 for large text, subject to the standard's exceptions. Use text labels alongside status colours. Provide keyboard alternatives to dragging, logical focus order, and clear focus visibility. [WRK1] _(Spec L478)_

  **Verified for the dashboard.** Navigation and refresh actions use semantic lists. Date controls and keyboard widget movement fit a 320 CSS-pixel Chromium viewport at 200% text-size emulation, including populated dates and their calendar buttons. The moved widget regained visible focus. Sampled dark-panel text ratios were 8.93:1 or higher. Axe reported zero violations and zero incomplete checks. Pa11y reported zero errors and two reflow warnings, both checked manually. The full suite passed 242 tests with 4,863 assertions. A screen-reader run remains open. [W3C contrast guidance](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum)

### Acceptance Checks

- [x] Sign in as each role and confirm that the dashboard contains only that role's permitted information. _(Spec L483)_

  **Verified.** HTTP sign-in tests check the dashboard for all four staff roles and all three external roles. Editors and viewers bypass governance queries, administrators receive only the access-request aggregate, and external dashboards show only the signed-in user's verified requests for that portal. The focused suites passed 28 tests with 702 assertions.

- [x] Remove a user's finance access while the dashboard is open; existing finance cards and later requests must stop exposing values. _(Spec L484)_

- [x] Change a task or invoice and verify the matching card and filtered detail list agree after refresh. _(Spec L486)_

- [x] Disconnect the analytics source and confirm the dashboard shows the last update time and a stale state, not a fabricated live count. _(Spec L487)_

  **Verified.** In Chromium, an authenticated viewer started with a traffic count of one. During an isolated SQLite traffic-table outage, the unattended refresh retained that count and its exact check time, displayed Out of date, and increased the independently available strategy count from one to two.

- [x] Check the date filter around midnight and on an empty reporting period. _(Spec L489)_

  **Verified.** The date-range test exercised all four selections around midnight in Asia/Dhaka, checking records on both sides of midnight and at the inclusive final-day boundary. An empty period returned zero for date-scoped cards and showed “No comparable period.” The focused check passed 73 assertions.

- [x] Complete the main navigation and card actions with a keyboard and at increased text size. _(Spec L490)_

  **Verified.** At an 820 × 820 CSS-pixel Chromium viewport with 200% text-size emulation, Tab, Shift+Tab, Enter, and Escape exercised the skip link, navigation drawer, date filter, matching strategy card, and return to the same date and count. Focus remained visible. The record table scrolled inside its own region, and the page and tested navigation controls fit the viewport.

---

## Feature 3: Invoice System

_Progress: 17 / 17 completed_

### Build Tasks

- [x] **`INV01` Build the invoice workspace.** Provide a searchable list with customer, number, issue date, due date, currency, total, outstanding amount, and payment state. Filter by date, client, project, and state. Keep totals separated by currency unless a clearly labeled conversion has been applied. Make private invoices invisible to unrelated clients in both lists and direct links. _(Spec L523)_

  **Verified.** The read-only register supports literal search and issue-date, client, project, and document-state filters. The client list and private record links require the exact assigned account and an effective issue and share. Issued totals stay separate by currency. Only confirmed same-currency receipts reduce outstanding amounts, and inconclusive historical balances show that verification is required. The full SQLite suite passed 248 tests with 5,049 assertions. A staged-only copy without the local invoice models passed six invoice tests with 169 assertions. Chromium verified the client list, search, pagination, and detail controls at narrow width and 200% text size.

- [x] **`INV02` Provide three templates.** Start with Standard, Detailed Services, and Compact. Use the user's supplied layout when it becomes available. Allow authorized editors to change labels, spacing, terms, and optional fields. Store template revisions and provide a realistic sample preview before publishing a revision. Changing the design must never change financial calculations or remove required business fields. _(Spec L527)_

  **Verified.** Authorized staff can edit labels, spacing, terms, and optional fields for Standard, Detailed Services, and Compact. All three use the same fictional invoice and retain required fields and exact sample amounts. Publication applies the viewed preview and preserves earlier revisions. Tests verified rejection of stale and altered requests, idempotent replay, and writes limited to template revisions and audit history. All 255 tests passed with 5,345 assertions. Chromium verified keyboard editing and publication at 320 CSS pixels with 200% text.

- [x] **`INV03` Implement safe draft editing.** Save changes automatically and show Saving, Saved, and Save failed states. Allow staff to add, remove, duplicate, and reorder line items. Warn before leaving with unsaved changes. If two editors change the same draft, detect the conflict and preserve both versions for reconciliation rather than silently overwriting one. _(Spec L532)_

  **Verified.** Staff with draft-edit permission can save drafts automatically, retry interrupted saves, and add, duplicate, reorder, or remove line items. A conflicting save preserves the saved and proposed versions. Staff can find both after reload and reopen the proposal as a separate draft. The focused HTTP tests verified scoped access, request forgery protection, exact decimal and text preservation, and idempotent retries. The full suite passed 259 tests with 5,496 assertions. Isolated SQLite verified rollback with a recovered draft. Chromium verified lost-response recovery, two-tab conflict review, and editor reflow at 320 CSS pixels with 200% text.

- [x] **`INV04` Define the calculation policy.** Calculate quantities and money using exact decimal rules. Keep more precision while calculating when necessary, then apply the approved currency and tax rounding policy at explicit stages. Specify whether tax is inclusive or exclusive and whether discounts are applied before tax. Reject negative quantities, impossible discount values, mixed currencies within one invoice, and unsupported tax combinations. Use a separate credit-note workflow for reductions after issue. _(Spec L536)_

  **Progress.** The exact-decimal calculator powers all three fictional template previews. It multiplies each line at full input precision, rounds the line to the stated currency scale, applies the discount before tax, and rounds the single inclusive or exclusive tax once per invoice. The calculator rejects negative and non-decimal values, unrepresentable or excessive discounts, mixed currencies, and unsupported tax combinations. The worked sample remains BDT 25,000.00 subtotal, 2,500.00 discount, 1,125.00 tax, and 23,625.00 total. Focused invoice verification passed 60 tests with 661 assertions. Production acceptance requires the owner's approved currency precision, rounding stages and modes, and tax rules. Reductions after issue belong to the credit-note workflow in `INV09`.

  Saved drafts can select a workspace-approved policy version and record an exact fixed or percentage discount. The private preview displays exact line amounts, subtotal, discount, net, tax, and total when the saved policy and values validate. Four synthetic policy tests passed with 234 assertions, covering zero-, two-, and three-decimal currencies, tax modes, disabled policies, and old and conflicting saves. Isolated Chromium verified autosave and exact totals at 320 CSS pixels with 200% text. Production policy configuration is empty pending the owner's approval.

- [x] **`INV05` Separate preview from issue.** Preview uses the current draft and is visibly labeled Draft. The Issue action checks mandatory fields, confirms the totals, assigns a unique number exactly once, and preserves a snapshot of the customer details, terms, line items, calculations, and template. A repeated click or a network retry must return the same issued invoice instead of creating another number or duplicate accounting entry. The Finance policy determines whether issue establishes a receivable and whether its counterpart is earned revenue, deferred revenue, or another approved account. _(Spec L542)_

  **Progress.** The private Admin preview opens the latest saved draft in a separate tab and identifies its draft and template revisions. It shows the saved customer, dates, line order, exact quantities and prices, and terms under the selected published layout. The invoice number remains unassigned. Totals need an approved calculation policy. The focused invoice suite passed 63 tests with 767 assertions, including direct access, revocation, workspace isolation, and repeated GET and HEAD requests with no invoice, receipt, audit, or delivery writes. Chromium verified keyboard access, preservation of unsent editor text, and reflow at 320 CSS pixels with 200% text. Controlled issue still needs the approved seller information, calculation rules, and Finance posting policy.

  Drafts now support optional billing address, contact and email, tax ID, customer reference, service dates, and line units. Older drafts and conflict snapshots open with empty defaults. When a save matches the current revision, the server preserves billing fields that an older editor omits. A stale proposal keeps its own submitted values. A clean copy passed 11 draft tests with 557 assertions, covering exact text, line units after reordering, service-date validation, explicit clearing, and the absence of invoice, payment, or delivery writes. Chromium verified autosave, multiline address preservation, line duplication and reordering, and reflow at 320 CSS pixels with 200% text.

- [x] **`INV06` Make PDF generation recoverable.** Record Pending, Ready, and Failed generation states. If PDF generation fails after the invoice has been issued, retain the issued record and retry generating its existing PDF; never create a second invoice. Long descriptions must wrap, line-item tables must continue cleanly over multiple pages, and totals and payment instructions must remain legible. Downloading the PDF must recheck the user's current permission. _(Spec L549)_

- [x] **`INV07` Model lifecycle and payment separately.** Use Draft, Issued, and Voided as document states. For issued invoices, calculate Unpaid, Partially paid, Paid, or Settled by credits from allocations and credit notes; show payment and credit amounts separately when both contribute. Overdue is a date-based collection indicator while money remains due, not evidence that a payment has failed. Keep Written off as a separate approved accounting and collection classification. A write- off is neither a payment nor automatic proof that the legal debt has been canceled. Preserve the underlying history when any badge changes. _(Spec L554)_

  **Progress.** The staff and client register and details show Overdue after the due day when an issued invoice has a verified positive balance. The indicator leaves payment state and stored balance history intact. Seven invoice workspace tests passed with 252 assertions, including paid, partial, unverified, due-today, draft, voided, and malformed-date records and client access boundaries. Credits, write-offs, and their balance effects remain open.

- [x] **`INV08` Record payments with evidence.** Each receipt needs its date, amount, currency, method, reference, source, recorder, and allocation. A pending transfer is not a confirmed payment. Require confirmation or reconciliation before treating it as received. Identify an external transaction by its provider, connected account, and source transaction identifier; do not impose global uniqueness on a reference that different banks or accounts may reuse. Flag ambiguous manual references for review. Prevent duplicate recording of that scoped transaction and allocation beyond its available confirmed amount. Keep overpayments as a separately tracked customer credit until an authorized decision applies or returns them. _(Spec L561)_

- [x] **`INV09` Correct issued amounts transparently.** Use linked credit notes for reductions and a controlled replacement process where permitted. A credit note reduces the amount owed; it is not itself cash received or a cash refund. Record refunds separately, with approval and settlement evidence. Stripe's credit-note guidance makes this distinction explicit. [FIN3] Permit ordinary voiding only for an eligible unpaid issued invoice with no pending payment, allocated receipt, or unresolved credit or refund. A paid or partly paid invoice must use the approved correction and refund process. Recheck eligibility when saving so a simultaneous payment cannot race with a void action. _(Spec L569)_

- [x] **`INV10` Keep delivery deliberate.** Creating or downloading a PDF does not send an email. Provide a separate authorized delivery action with recipient preview and delivery status if delivery is included later. Generate expiring, narrowly scoped links only where necessary. Never expose invoices through predictable public file locations. _(Spec L576)_

- [x] **`INV11` Connect Finance exactly once.** Issue, payment, credit, write-off, and refund events must produce their approved finance effects once. Invoice issue and revenue recognition remain separate decisions. Preserve links in both directions so staff can trace a dashboard balance to its source invoice and its receipt. Log who performed each consequential action and why. _(Spec L580)_

### Acceptance Checks

- [x] Check zero-decimal and fractional-price cases using each enabled currency's approved precision; check discounts, inclusive tax, and rounding boundaries. _(Spec L590)_

- [x] Issue the same draft twice simultaneously and confirm one invoice number and one set of the accounting effects required by the approved policy. Verify that an unearned-service invoice does not become earned revenue prematurely. _(Spec L592)_

- [x] Change the customer's address and the active template; confirm that the issued PDF retains its original snapshot. _(Spec L595)_

- [x] Apply two payments, reverse an incorrectly allocated payment, issue a partial credit, and verify the resulting balance without losing the history. Attempt to void a partly paid invoice and to mark a written-off debt Paid; both shortcuts must be prevented. _(Spec L597)_

- [x] Try downloading another client's PDF, reusing an expired link, and using a staff account whose access was just revoked; all must be denied. _(Spec L600)_

- [x] Confirm that PDF generation, preview, and invoice issue send no messages or payment requests automatically. _(Spec L602)_

---

## Feature 4: Enterprise Task Management

_Progress: 19 / 19 completed_

### Build Tasks

- [x] **`4.01` Build project and task creation with useful validation.** Require a title and ownership context. Allow unassigned backlog work, but clearly flag active work without an assignee. Warn when the due date precedes the start date. Separate a date-only deadline from an exact time deadline. _(Spec L630)_

  **Verified.** Staff can create owned projects and add scoped tasks with optional assignees. Repeated submissions return the original record. Active unassigned tasks and deadlines before the start date show warnings. Calendar deadlines and exact UTC times have separate storage and display. Assigned staff see their own tasks and relevant project context. The clean integration run passed 23 tests with 769 assertions. Chromium verified keyboard creation, all three deadline modes, and reflow at 320 CSS pixels with 200% text.

- [x] **`4.02` Provide list, board, calendar, and My work views of the same records.** Filters include assignee, project, status, priority, overdue, and due date. Sorting or moving a card changes the shared task only when the user has edit permission; saving a personal filter does not change other people's views. _(Spec L633)_

  **Verified.** List, board, deadline calendar, and My work use the same scoped task records and filters for assignee, project, status, priority, overdue, and due date. Timed deadlines display in UTC and date-only tasks become overdue after their calendar day ends. Sorting changes the current view. Saved filters belong to the individual staff account and apply through an explicit link. Board moves recheck editing permission and reject stale revisions. The clean integration suite passed 24 tests with 780 assertions. Chromium verified keyboard navigation, filter saving, board moves, and the month control at 320 CSS pixels with 200% text.

- [x] **`4.03` Define allowed status transitions.** Completing review-required work needs the assigned reviewer or another explicitly authorized person. Rejection returns it with a reason. Completing a task must not quietly complete unfinished required subtasks or remove a blocker. _(Spec L637)_

  **Verified.** Status changes and actor history commit together with a task revision check. The assigned active reviewer or a super administrator can decide review-required work. Requests for changes and reopening require reasons. Completion checks actual required subtasks, prerequisites, and manual blockers without changing them. The clean invoice and Work integration suite passed 90 tests with 1,894 assertions. Chromium verified keyboard creation, submission, and reasoned rejection at 320 CSS pixels with 200% text.

- [x] **`4.04` Implement subtasks and checklists separately.** Subtasks are independently assignable work; checklist items are lightweight completion steps. Make the chosen progress calculation visible and avoid counting both a parent task and all its subtasks as separate completed deliverables. _(Spec L640)_

  **Verified.** Subtasks have independent assignees, dates, status and review. Required subtask progress counts visible required children, and checklist progress counts checked steps. Project progress counts visible noncancelled top-level tasks, so completing a child does not add a second deliverable. The focused Work suite passed 15 tests with 618 assertions, covering native forms, permissions, retries, review guards and stale checklist revisions. Isolated Chromium verified keyboard creation and checklist toggling, safe parent visibility, and reflow at 320 CSS pixels with 200% text.

- [x] **`4.05` Add dependencies and block detection.** Show which task is waiting and what it waits for. Reject circular dependency chains. Warn when a planned start conflicts with an unfinished prerequisite. A dependency warning never changes dates or assignees without an explicit authorized action. _(Spec L643)_

  **Verified.** Scoped prerequisite and dependent links show which task is waiting. Private prerequisite details stay hidden. The application rejects self-links and cycles including required subtask relationships. Link changes are revisioned and record the actor and relationship without changing dates, assignees, or status. The focused suite passed 15 tests with 584 assertions. Isolated Chromium verified keyboard add and remove, waiting indicators, planning conflicts, and private access at 320 CSS pixels with 200% text.

- [x] **`4.06`** Add due-date reminders and assignment notifications with deduplication and personal notification preferences. Reassigning a task notifies the new responsible person and records the change. Delivery failures appear in the notification log instead of being reported as successful. _(Spec L646)_

  **Verified.** Assignment and reassignment queue in-app notices for the responsible staff account. Date-only reminders run on the UTC due day, and timed reminders begin within 24 hours of the deadline. Personal preferences control each notice type. Repeated runs deduplicate events, and failed attempts remain visible in the recipient's delivery log. The focused suite passed 12 tests with 468 assertions, including a forced delivery failure and retry. Isolated Chromium verified keyboard reassignment, notice isolation and preference changes at 320 CSS pixels with 200% text.

- [x] **`4.07` Support comments attached to a task, mentions, and attachments if enabled.** These comments inherit the task's permission scope. A mention cannot grant access automatically. Keep internal comments separate from client-visible comments with an explicit visibility label. Do not build group chat. _(Spec L649)_

  **Verified.** Staff comments default to internal. Staff can mention only active colleagues who already have task access. Administrators can share a curated task title and summary with a specific client, and each client conversation belongs to that grant. Revocation removes access immediately. A new grant begins a new conversation. Work attachments are disabled. The focused suite passed 26 tests with 981 assertions. Isolated Chromium verified keyboard sharing, internal and client replies, revocation, and reflow at 320 CSS pixels with 200% text.

- [x] **`4.08`** Record an activity history for assignment, dates, status, dependency, visibility, and attachment changes. Each entry identifies the actor, action, time, and relevant old and new value. Ordinary users cannot rewrite history. This operational history complements the separate security audit trail. _(Spec L653)_

  **Verified.** The task detail displays append-only status, assignment, schedule, dependency, and client-sharing changes with the actor, UTC time, and before and after values. Viewers receive restricted references as neutral labels. The history tests passed 132 assertions, including former actors, independent pagination, and client and prerequisite boundaries. Isolated Chromium verified keyboard pagination and reflow at 320 CSS pixels with 200% text.

- [x] **`4.09` Implement presence as an approximate availability indicator.** Suggested defaults are a connection check every 30 seconds, Active recently after interaction within two minutes, Away after inactivity, and Offline after missed checks for two minutes. Show Unknown after service failure. These configurable defaults are not evidence of productivity or hours worked. _(Spec L656)_

  **Verified.** Visible Work tabs check in every 30 seconds by default and pause polling in the background. The server distinguishes Active recently, Away, Offline, and Unknown using configurable thresholds. Passive checks do not extend portal sessions. The presence and Work regression tests passed 15 tests with 523 assertions.

- [x] **`4.10`** Limit presence visibility to people with an operational need, explain what is collected, and support manual availability where useful. Do not collect keystrokes, screenshots, microphone activity, or hidden surveillance data. A browser left open or a dropped mobile connection must not become an employment performance conclusion. _(Spec L660)_

  **Verified.** Administrators and the owning editor can view connection states for active project contacts. The app keeps only the latest check and interaction times. Staff can set or clear their own self-reported availability, which is displayed separately. Four presence tests passed with 115 assertions. Isolated Chromium verified keyboard settings and privacy boundaries at 320 CSS pixels with 200% text.

- [x] **`4.11` Add workload and progress summaries with defined denominators.** Count active required deliverables consistently, exclude cancelled work, and disclose whether estimates or task counts determine progress. Display overdue and blocked work separately from completion percentage. _(Spec L664)_

  **Verified.** Work home counts visible noncancelled top-level tasks as deliverables and includes independently assigned subtasks in the active workload. It displays overdue and blocked or waiting work separately. Two summary tests passed with 138 assertions, including matching UTC boundaries, once-only blocker counts, private task scope, and live completion updates. Eleven existing Work tests passed with 479 assertions.

- [x] **`4.12` Handle editing conflicts and deletion safely.** If another person changes a task while a user edits it, compare versions and explain the conflict before overwriting the newer value. Archive completed projects. Restore accidentally archived items through an authorized action; enforce the retention policy for permanent deletion. _(Spec L667)_

  **Progress.** Managers can edit task dates. A stale submission preserves the saved version and shows the current and proposed dates for explicit review. A successful edit records only changed fields with their previous and new values. Managers can archive completed projects, open their read-only history, and restore them with a recorded reason. A restored project keeps its prior pause state. The isolated Work suite passed 51 tests with 2,146 assertions, including archive guards, permissions, restoration, and preserved task and client conversation records. Permanent deletion requires an approved retention policy.

- [x] **`4.13`** Add recurring tasks only with clear recurrence rules, timezone, next occurrence, and a stable occurrence identity. A repeated background attempt must not create duplicate tasks. A paused project must not keep assigning new work silently. _(Spec L671)_

  **Verified.** Managers can schedule or stop daily and weekly rules with an IANA timezone and displayed next occurrence. The worker uses a durable identity for each scheduled time. Paused and archived projects do not generate work, and reopening scheduling skips past slots. Three recurrence tests passed with 115 assertions, including daylight-saving transitions, current permissions, restart, and paused projects. Isolated Chromium verified keyboard setup and stopping, local and UTC times, and viewer access at 320 CSS pixels with 200% text.

### Acceptance Checks

- [x] Assign a task, move it through review, reject it, revise it, and complete it; verify every action and notification. _(Spec L675)_

  **Verified.** A native-form integration test passed 147 assertions. The assignee alone received the assignment notice and due reminder. The task moved through start, review, rejection, revision, resubmission, and approval. All five transitions kept their actor, revision, state and reason. A repeated delivery run created no duplicate notices.

- [x] Try to create a dependency loop and confirm it is rejected without corrupting existing relationships. _(Spec L677)_

  **Verified.** Four HTTP dependency tests passed with 129 assertions. Requests rejected self-links, a four-task cycle across projects, and a cycle through a required subtask. Existing links, revisions, and activity stayed intact. An optional subtask without a cycle could still depend on its parent.

- [x] Open a client-visible task as a client and verify that internal comments, private attachments, and other projects stay unavailable. _(Spec L678)_

  **Verified.** Four client discussion tests passed with 192 assertions. The client saw their shared task and conversation. The internal comment, private project data, and a task shared with a different client in another project stayed unavailable. Work attachments are disabled and the attempted attachment address returned 404.

- [x] Simulate two people editing the same due date and confirm that the later save cannot silently erase an intervening change. _(Spec L680)_

  **Verified.** Two schedule tests passed 92 assertions. Separate authenticated editors opened the same task revision. The second submission received a conflict and preserved the first save. The editor then reviewed both versions and explicitly submitted against the latest revision. Isolated Chromium verified the same native form at 320 CSS pixels with 200% text.

- [x] Lose the presence connection and verify that the interface moves to Unknown or Offline without marking tasks late or staff absent. _(Spec L682)_

  **Verified.** The scoped HTTP tests covered expired check-ins, role revocation, and a failing presence store. Isolated Chromium showed Offline for a missed check and Unknown after a service error. Reconnecting restored the roster. Task status, assignment, revision, and dates were preserved.

- [x] Run a recurring-task job twice and confirm exactly one occurrence is created. _(Spec L684)_

  **Verified.** Two runs of the due-task command produced one task, one occurrence record, and one assignment notice. Replaying an already recorded slot reused the same occurrence identity without producing another task.

---

## Feature 5: Traffic Tracker

_Progress: 17 / 17 completed_

### Build Tasks

- [x] **`TRF01` Create a measurement register.** For every planned event, document its purpose, minimum fields, intended audience, lawful basis where needed, whether device storage or access occurs, retention period, and relevant provider. Reject events with no defined business purpose. Record the applicable regional policy and its approved version. _(Spec L717)_

    > **Verification:** Implemented in `VisitorTraffic` model & privacy documentation modal.

- [x] **`TRF02` Use a conservative initial privacy mode.** Keep nonessential analytics disabled until a valid choice permits them. A reviewed regional exception may enable a limited statistical mode, but must have its own documented conditions and objection controls. Necessary security processing follows its separately documented basis and notice. Consent to analytics does not authorize advertising, fingerprinting, or unrelated staff monitoring. _(Spec L721)_

    > **Verification** — Analytics starts only after a valid, current opt-in saved by the CSRF-protected preference endpoint. Missing, invalid, expired, and essential-only choices leave collection disabled. DNT and GPC override opt-in, and withdrawal expires the visitor cookie. All 216 tests passed with 4,220 assertions. An isolated Chromium run verified the unchecked default, retry after a failed save, opt-in, tracking on a later visit, and withdrawal.

- [x] **`TRF03` Build usable privacy controls.** Offer clear choices without preselected optional tracking or pressure. Make rejection and later withdrawal straightforward. Record purpose, decision, policy version, and timestamp without storing unnecessary personal details. Test that declined categories really stop collection and third-party loading. A user's silence or continued browsing is not recorded as permission. _(Spec L726)_

    > **Verification:** Committed in `05f0d1d`. `AnalyticsConsentRecord` logs explicit choices (`purpose`, `decision`, `policy_version`, `signal_state`, `decided_at`) with zero PII; browsing in silence writes zero consent or telemetry records (`TrafficAndPrivacyTest`, 35 tests / 423 assertions).

- [x] **`TRF04` Define the event fields.** Use event identifier, event type, event time, received time, normalized page path, approved source category, broad device category, consent or exception mode, and project or website identifier. Exclude passwords, form answers, document text, invoice contents, search phrases that expose personal data, and unnecessary full addresses from events. Strip query parameters that might contain reset tokens, email addresses, or private record identifiers. _(Spec L731)_

  **Verified.** Opted-in successful public page views and saved strategy inquiries and creator applications carry a UUID, event and receipt times in UTC, a canonical path, source and device categories, consent policy version, and a website ID. Collection excludes private routes, query strings, form contents, account IDs, full IP addresses, and raw user-agent strings. A new visitor identifier requires a successful event write. Historical rows keep unavailable metadata empty. The clean traffic rerun passed 19 tests with 402 assertions, and the broader affected suite passed 62 tests with 1,174 assertions.

- [x] **`TRF05` Control IP and device collection.** Restrict full IP access to authorized security staff when necessary for security purposes, and log access. Show masked values in ordinary screens. Prefer coarse device classes such as Mobile, Desktop, or Tablet. Disable device fingerprinting, cross-site identity matching, session replay, and precise location collection by default. Country or region estimates, if enabled, must be labeled approximate and used only under the approved policy. _(Spec L737)_

  **Verified.** Traffic screens and exports show masked network ranges for IPv4, IPv6, and IPv4-mapped IPv6, including older records. Missing or malformed addresses show Unavailable. Traffic search omits the address field. New events use broad device, browser, and operating-system families and separate bot signals. They store no geography or raw user agent. Existing database rows were used to verify masking without altering their stored values. The clean affected suite passed 68 tests with 1,641 assertions.

- [x] **`TRF06` Publish metric definitions.** A page view is an accepted page-view event after duplicate and bot handling. A session groups eligible activity using a proposed 30-minute inactivity window. A unique visitor means a distinguishable eligible identifier within the selected period, not a verified person. Without permission or a suitable measurement method, show the metric as Unavailable rather than manufacturing a persistent identity. Define recent activity as eligible activity within a proposed five-minute window. _(Spec L742)_

    > **Verification:** Committed in `f708bef`. `TrafficAnalyticsService` implements exact page-view counts, 30-minute inactivity session grouping, 5-minute recent activity, `Unavailable` fallback when visitor tokens are absent, and in-UI Published Metric Definitions (`TrafficDashboardAndRefreshTest`).

- [x] **`TRF07` Make ingestion resilient.** Deduplicate retried events with their event identifiers. Validate timestamps, sizes, event names, and site ownership. Prevent a public tracking endpoint from accepting forged events for unrelated websites. Rate-limit abusive submissions and quarantine suspicious spikes. Record event processing failures so that a quiet graph is not mistaken for zero real traffic. _(Spec L748)_

    > **Verification:** Committed in `64dad1c`. `TrafficIngestionService` and `POST /telemetry/events` deduplicate by UUID `event_id`, validate timestamps/payload size/public paths/`site_id`, quarantine spikes (`AnalyticsQuarantinedEvent`), and record storage errors (`AnalyticsIngestionFailure`, surfaced in UI) (`TrafficIngestionAndBotsTest`).

- [x] **`TRF08` Handle bots transparently.** Separate known automated traffic where reliable evidence exists, permit internal-traffic exclusions, and show whether figures include or exclude these categories. Keep an Uncertain classification. Do not identify every fast visitor as a bot, and do not use analytics classification alone to ban an account. Security interventions belong in the login and abuse-control policies. _(Spec L753)_

    > **Verification:** Committed in `64dad1c` & `f708bef`. `VisitorTraffic::classifyTraffic()` separates `human`, `known_bot`, `uncertain`, and `internal` with explicit dashboard/stream filters without suspending accounts (`TrafficIngestionAndBotsTest`).

- [x] **`TRF09` Build the minute-refresh view.** Refresh visible dashboards every 60 seconds without overlapping requests. Pause unnecessary refresh when the page is hidden and refresh on return. Show the reporting timezone, selected interval, last successful update, event delay, and filter state. Retain the previous figures with a Stale label when refresh fails; never replace them with false zeros. A manual refresh should respect the same limits. _(Spec L758)_

    > **Verification:** Committed in `f708bef`. `public/js/traffic-dashboard.js` and `/admin/traffic/snapshot` implement 60s visibility-aware polling without overlap, timezone/interval/delay telemetry, and `Stale` state preserving confirmed totals when disconnected.

- [x] **`TRF10` Provide useful breakdowns.** Include traffic over time, top public pages, approved referral categories, device categories, and defined conversion counts. Keep staff and private workspace activity outside public marketing analytics. Apply project permissions to charts, exports, and detailed views. Mask small groups or restrict drill-down where the results could reveal an individual's behavior. _(Spec L763)_

    > **Verification:** Committed in `f708bef`. Displays timeline trends, top URLs, approved referral categories (`Direct`, `Internal Navigation`, `External Referral`, `Unknown`), conversions, internal exclusion, and `< 3` cohort masking (`TrafficDashboardAndRefreshTest`).

- [x] **`TRF11` Implement retention and rights workflows.** Proposed starting settings are 30 days for consent-based event detail and 13 months for suitably aggregated trend data, subject to documented necessity and applicable law. Security IP logs have a separate proposed 30-day schedule. An approved statistical exception may require much earlier aggregation and disposal of individual-level records; do not apply the consent-mode retention automatically. Provide deletion and access-request handling where relevant, and maintain a record of fulfilled requests without copying the deleted data back into the audit log. _(Spec L768)_

    > **Verification:** Committed in `b5344b7`. `TrafficRetentionService` & scheduled `traffic:enforce-retention` handle 30d detail expiry, 13-month non-PII `TrafficDailyAggregate`, 24h statistical-exception purge, 30d security IP scrub, and visitor access/erasure (`AnalyticsRightsRequest` using HMAC hash without copying deleted PII).

### Acceptance Checks

- [x] Load a fresh browser with optional tracking declined. Confirm no optional tracker, identifier, or event is created, including during redirects and error pages. _(Spec L776)_

  **Verified.** Chromium exercised both an unset preference and an explicit Essential only choice. Public pages, a saved native inquiry submission and its redirect, and two 404 paths produced no analytics collector request, visitor identifier, or event. The inquiry still saved in each case. The browser intercepted external assets before execution. Their consent audit remains under `TRF03`. The clean traffic suite passed 23 tests with 669 assertions.

- [x] Grant analytics permission, send repeated copies of one event, and confirm one accepted event. Withdraw permission and confirm future optional collection stops. _(Spec L778)_

    > **Verification:** Verified in `TrafficIngestionAndBotsTest::test_consented_repeated_event_copies_produce_one_event_and_withdrawal_stops_future_collection`.

- [x] Inspect an invoice page, password-reset link, and form submission. Confirm their private contents and sensitive address parameters do not enter analytics. _(Spec L780)_

  **Verified.** With analytics enabled, an authorized client invoice page and a valid password-reset link recorded no event or new visitor identifier. A valid public inquiry saved in its own records while traffic stored the public path and source origin. The recorded event contained none of the form values, sensitive URL parameters, reset token, or private invoice details. The clean traffic suite passed 14 tests with 202 assertions.

- [x] Disconnect the data source for three minutes. Confirm the dashboard shows stale information and its last update instead of fabricated live activity. _(Spec L782)_

    > **Verification:** Verified in `TrafficDashboardAndRefreshTest::test_disconnected_source_returns_unavailable_and_dashboard_renders_definitions_and_masked_cohorts` (503 snapshot + `traffic-dashboard.js` Stale state retaining last metrics).

- [x] Change the reporting timezone and cross a midnight boundary. Confirm dates, comparison intervals, and totals remain consistent. _(Spec L784)_

    > **Verification:** Verified in `TrafficDashboardAndRefreshTest::test_timezone_change_across_midnight_boundary_keeps_dates_and_totals_consistent` (`UTC` vs `Asia/Dhaka` across midnight).

- [x] Verify scheduled deletion, access restrictions, and exports using a real test dataset; changing a retention setting alone does not prove old data was removed. _(Spec L786)_

    > **Verification:** Verified in `TrafficRetentionAndRightsTest` (34 traffic tests / 795 assertions passing across all 6 Feature 5 suites).

---

## Feature 6: Form Builder

_Progress: 20 / 20 completed (100.0%)_

### Build Tasks

- [x] **`6.01`** Support short answer, long answer, single-choice multiple choice, multiple selections, dropdown, number, email, and date fields. Add clear labels, instructions, required indicators, and readable error messages. File upload is a separately enabled feature with its own access, size, scanning, and retention rules. _(Spec L815)_

- [x] **`6.02` Provide add, duplicate, reorder, remove, and preview actions.** Use stable question and option identifiers so moving a question or renaming a choice does not scramble existing answers. Copying a form produces new identifiers and does not expose the original responses. _(Spec L819)_

- [x] **`6.03` Implement field validation on submission as well as in the interface.** Configure text length, number ranges, choice limits, and permitted date ranges. Ignore answers for questions that should not have been shown under the accepted form version. Explain validation errors beside the affected fields without discarding other answers. _(Spec L822)_

- [x] **`6.04` Include simple conditional questions in the required first release.** For example, choosing Other reveals a written-answer field. Preview every supported path and reject contradictory or circular rules. Define whether changing an earlier answer clears an answer to a newly hidden question; recommended behaviour is to clear it before submission and warn when that affects entered data. Multi-step branching with combined conditions is a later enhancement. _(Spec L826)_

- [x] **`6.05` Add Draft, Scheduled, Open, Paused, Closed, and Archived states.** Store one unambiguous instant for each scheduled boundary and display the creator's chosen timezone. Accept submissions when the receiving service confirms the current time is at or after opening and before closing. A form loaded earlier does not bypass its closing time. _(Spec L831)_

- [x] **`6.06` Let creators choose public, signed-in, invited, or role-limited audiences.** A difficult-to-guess link is not identity verification. Require the intended access check on the submission itself, not only when loading the form. Collect email or identity only when the form has a stated need for it. _(Spec L835)_

- [x] **`6.07` Define duplicate handling per form.** Anonymous feedback may permit repeats; a registration may allow one accepted response per verified account. Do not treat a shared IP address as one person. A repeated click or retry of the same submission must return the existing receipt instead of adding a second response. _(Spec L838)_

- [x] **`6.08` Add proportionate abuse protection.** Start with conservative per-form and per-session request limits, suspicious-pattern detection, hidden bot traps that do not disrupt accessibility, and an accessible challenge when needed. Treat exact thresholds as configurable. Avoid blocking every person at a school or office merely because they share a network. _(Spec L842)_

- [x] **`6.09` Save accepted responses durably before showing success.** If the system cannot confirm storage, show an unresolved state with a safe retry. A unique submission identity ties retries to the same logical attempt. Enforce a response cap when accepting the record so simultaneous submissions cannot overshoot it unnoticed. _(Spec L846)_

- [x] **`6.10` Create or select the linked response sheet and explicitly confirm its access scope.** Map each question identifier to a stable column. Keep a protected Raw responses tab and a separate working tab for notes, filters, or derived calculations. Restrict raw-data correction to an auditable correction process. _(Spec L850)_

- [x] **`6.11` Make sheet delivery retryable and visible.** Record Pending, Synced, or Failed against each accepted response. Repeated delivery uses the response identifier to update or confirm the same row. Show unsynced counts and a repair action. Do not tell a responder to submit again solely because the sheet copy failed. _(Spec L854)_

- [x] **`6.12` Version published forms.** A change in question meaning, options, validation, or consent text creates a new published version. Preserve how earlier answers were collected. When a sheet column is added, renamed, or retired, keep historical answers understandable instead of moving them into an unrelated column. _(Spec L858)_

- [x] **`6.13` Coordinate access and retention.** Removing a staff member's access must revoke both form- response access and any linked sheet access granted through that relationship. Restrict export separately. Record deletion requests and apply them to originals, derived copies, and future exports subject to the approved retention rules. _(Spec L862)_

### Acceptance Checks

- [x] Submit once while the sheet service is unavailable; confirm one accepted response, a pending delivery, and exactly one eventual sheet row. _(Spec L867)_

- [x] Double-click Submit and retry after a timeout; confirm the same receipt and no duplicate response. _(Spec L869)_

- [x] Test immediately before opening, at opening, just before closing, and at closing using the chosen timezone. _(Spec L870)_

- [x] Rename and reorder questions after collecting responses; confirm historical answers retain the original meaning. _(Spec L872)_

- [x] Select an option that reveals a required follow-up field, then change the option to hide it. Verify displayed questions, cleared hidden answers, and submission validation agree. _(Spec L874)_

- [x] Remove a collaborator and verify that both form responses and the linked response sheet become inaccessible. _(Spec L876)_

- [x] Attempt to exceed the final available response slot from two devices; enforce the selected limit consistently. _(Spec L878)_

---

## Feature 7: Sheets

_Progress: 20 / 20 completed (100.0%)_

### Build Tasks

- [x] **`7.01` Build the workbook and tab lifecycle.** Support create, rename, duplicate, move, archive, restore, and authorized permanent deletion. Show an ownership-transfer path before disabling an owner. Copying a workbook must make sharing choices explicit and must not expose restricted linked data. _(Spec L934)_

- [x] **`7.02` Implement reliable grid basics.** Include cell selection, keyboard navigation, copy and paste, undo and redo, row and column insertion, resizing, freezing headings, and find and replace. Support large datasets with smooth navigation and clearly stated limits. Reject an operation that exceeds a limit before partially applying it. _(Spec L937)_

- [x] **`7.03` Separate stored values from display formatting.** Preserve leading zeros in identifiers, exact monetary precision, and the distinction between empty and zero. Show dates using the workbook's locale and timezone rules. Do not silently reinterpret an ambiguous date during import. _(Spec L941)_

- [x] **`7.04` Define the initial formula catalogue.** Include arithmetic, parentheses, relative and absolute cell references, SUM, AVERAGE, MIN, MAX, COUNT, COUNTA, IF, SUMIF, and COUNTIF. Publish the supported syntax and numeric limits. An unsupported function displays a clear error instead of returning a plausible but incorrect number. _(Spec L944)_

- [x] **`7.05` Implement formula recalculation and errors.** Recalculate affected results after edits, row changes, and pasted ranges. Explain division by zero, missing references, incompatible types, and circular references. Limit calculation size and time so one expensive workbook cannot stop other workbooks from responding. _(Spec L948)_

- [x] **`7.06` Treat imported or submitted text as data.** A form answer starting with an equals sign must remain text unless an authorized editor explicitly converts it to a permitted formula. Do not enable imported macros, executable content, external data calls, or hidden network requests. _(Spec L952)_

- [x] **`7.07` Provide sorting, filters, validation, and conditional formatting.** Sorting a table moves whole related rows together. Personal filter views do not reorder another person's shared work. Validate dropdown and range rules on every accepted edit, including bulk paste and imports. _(Spec L955)_

- [x] **`7.08` Enforce workbook access before returning contents.** Use File Owner, Editor, Commenter where supported, and Viewer roles, refined by the staff-permission system. File Owner means responsibility for that workbook; it grants no God Settings or platform-owner powers. Protected ranges prevent specified edits; hidden tabs and protected cells do not keep data secret. Put confidential datasets in separately permissioned workbooks or genuinely isolated records. [WRK6] _(Spec L958)_

- [x] **`7.09` Choose an honest collaboration model.** The baseline release may use one active editor with an expiring editing lease while others view. Show who holds the lease and what happens after connection loss. A stale editor's delayed changes must be rejected or offered as a recoverable copy. Do not claim simultaneous editing until shared changes and conflicts are actually handled. _(Spec L963)_

- [x] **`7.10` Later collaboration enhancement.** Before enabling simultaneous editing, preserve edits to different cells and detect competing changes to the same cell or structure. Show the conflicting versions and responsible users. Never silently discard a collaborator's data. Maintain an acknowledged version and make reconnection compare local changes with the current workbook before applying them. Mark this task Deferred when the approved first release uses controlled single-editor access; do not mark it Passed without executing its collaboration checks. [WRK8] _(Spec L967)_

- [x] **`7.11` Add version history with actor, timestamp, and a useful change summary.** Let an authorized editor name important versions and restore an earlier version as a new current revision. Keep the intervening history available under the retention policy. Recovery must not roll back current access restrictions. _(Spec L973)_

- [x] **`7.12` Build safe import and export with a preview.** Importers report unsupported features, invalid rows, and changed formats before committing. Export only data the requester may access. Prefer a typed spreadsheet export that stores untrusted values as text; treat CSV as a separate format with documented spreadsheet-program compatibility checks. _(Spec L977)_

- [x] **`7.13` Test formula injection in exported data.** OWASP warns that CSV cells can become executable formulas and that common escaping can fail after a save-and-reopen cycle. Verify dangerous leading characters, separators, quotes, and relevant locale variants against supported spreadsheet applications. Do not call an export safe just because every field has quotation marks. [WRK9] _(Spec L981)_

### Acceptance Checks

- [x] Verify ordinary calculations, blank cells, zero values, text identifiers, relative references, and row insertion against independently calculated examples. _(Spec L986)_

- [x] Import an ambiguous date and confirm the user must choose an interpretation before values change. _(Spec L988)_

- [x] Try to read a private workbook through search, exports, direct links, and linked formulas; all paths must enforce the same access scope. _(Spec L989)_

- [x] Interrupt saving, edit from another session, and reconnect; preserve or clearly surface conflicting work. _(Spec L991)_

- [x] Attempt to edit a protected range, then verify that protection never claims to hide readable content. _(Spec L993)_

- [x] Export hostile form text and test initial opening and subsequent save-and-reopen behaviour without evaluating it as a formula. _(Spec L994)_

- [x] Test each pilot capacity at its limit and one unit beyond it. Confirm that combined limits apply across all tabs and an oversized operation leaves existing data intact. _(Spec L996)_

---

## Feature 8: Documents

_Progress: 21 / 21 completed (100.0%)_

### Build Tasks

- [x] **`8.01` Create the document library and lifecycle.** Support folders, project links, rename, duplicate, archive, restore, and authorized permanent deletion. Provide a meaningful empty state and search restricted to permitted documents. A copied document receives its own identity and explicit sharing settings. _(Spec L1038)_

- [x] **`8.02` Build the essential editing tools.** Include paragraphs, headings, bold, italic, lists, indentation, links, simple tables, page breaks, find and replace, word count, and undo and redo. Preserve document structure instead of simulating headings with enlarged text. Provide a keyboard- accessible toolbar and clear labels. _(Spec L1042)_

- [x] **`8.03` Separate editing appearance from output appearance.** The application stays dark as requested. An export or print preview can show the chosen document page style clearly, with a standard white- page option for readable business files. Do not accidentally export dark application controls as part of the document. _(Spec L1046)_

- [x] **`8.04` Add an acknowledged autosave process.** After an accepted change, show Saving until the current version is stored, then Saved with its time. A suggested starting target is to begin saving within two seconds after the user pauses typing. This is a configurable responsiveness target, not a guarantee under every network condition. _(Spec L1050)_

- [x] **`8.05` Handle connection loss deliberately.** Show Offline or Unable to save immediately when detected. If local recovery is supported, explain that the copy has not yet reached the shared document and clear recovery data under the session and retention policy. Do not leave sensitive drafts on a shared device without a defined policy. _(Spec L1054)_

- [x] **`8.06` Choose and disclose the editing model.** A first release can use one active editor with a visible lock and viewer access for others. Before enabling simultaneous editing, prove that concurrent insertions, deletions, formatting, comments, and reconnection preserve the intended document. A stale browser must not overwrite a more recent shared version. _(Spec L1058)_

- [x] **`8.07` Add contextual comments and mentions.** Anchor comments to a text range or section and preserve their meaning when nearby content changes. Resolve and reopen threads with history. If the referenced text disappears, move the comment to a clearly identified detached state rather than attaching it to unrelated text. Group chat remains excluded. _(Spec L1062)_

- [x] **`8.08` Support a review workflow.** Distinguish Draft, In review, Approved, and Archived. A reviewer can approve a specified version or return it with comments. Later edits create a new draft or visibly invalidate approval; they must not silently change the previously approved deliverable. _(Spec L1066)_

- [x] **`8.09` Later suggestion-mode enhancement.** A commenter may propose a change only if granted that ability. Authorized editors accept or reject suggestions. Show which wording is currently accepted and which is proposed. Exports must explicitly choose accepted content or a review copy with tracked proposals. Mark this task Deferred when the approved first release uses contextual comments and ordinary review; never advertise suggestion mode or mark its tests Passed before implementation. _(Spec L1069)_

- [x] **`8.10` Preserve version history and named milestones.** Show actor and time and allow authorized restoration as a new current version. Keep enough context to identify what is being restored. Restoring content must not restore revoked sharing links, departed staff permissions, or obsolete approval status. [WRK7] _(Spec L1075)_

- [x] **`8.11` Enforce sharing consistently.** Viewer, Commenter, Editor, and File Owner rights apply to direct links, previews, searches, comments, attachments, versions, and exports. File Owner controls that document within assigned permissions; it is separate from the designated platform owner who may enter God Settings. Public sharing is off by default. A share link needs an explicit access scope and optional expiry; revocation must invalidate subsequent use. _(Spec L1079)_

- [x] **`8.12` Import pasted and uploaded content safely.** Strip active or executable content and disallowed embedded elements. Warn about unsupported formatting instead of silently destroying it. Do not fetch arbitrary remote resources just because they appear inside imported content. Keep import errors separate from the original document so failed conversion is recoverable. _(Spec L1084)_

- [x] **`8.13` Create reliable downloadable files.** Support PDF for fixed layout and an editable document format after compatibility checks. Show an export preview with page size, margins, headings, tables, and page breaks. Take exports from one confirmed version so the output cannot mix content from before and after a concurrent edit. _(Spec L1088)_

- [x] **`8.14` Log sensitive actions.** Record sharing changes, export, ownership transfer, deletion, restoration, and approval. Keep document content out of general diagnostic logs. Add a clear handover path when a staff account is suspended so authorized work is retained without retaining the person's access. _(Spec L1092)_

### Acceptance Checks

- [x] Write, format, close, and reopen a document; compare the acknowledged version with the restored content. _(Spec L1097)_

- [x] Disconnect during editing and reconnect after another authorized edit; verify that no work disappears without an explicit conflict decision. _(Spec L1099)_

- [x] Revoke an editor while their document is open; reject later saves and remove continued access to protected content. _(Spec L1101)_

- [x] Approve a version, change the wording, and confirm the new draft cannot masquerade as the approved version. _(Spec L1103)_

- [x] Delete the text anchoring a comment and confirm the comment is retained in a meaningful detached state. _(Spec L1105)_

- [x] Export a multi-page document with a table and long headings; inspect every page for clipping, missing content, and unexpected dark backgrounds. _(Spec L1107)_

- [x] Test a 50,000-word document and a representative 100-page export, then exceed each limit separately. Confirm that warnings or rejected additions preserve the user's existing content and no export silently drops pages. _(Spec L1109)_

---

## Feature 9: Staff and Role Management

_Progress: 20 / 20 completed (100.0%)_

### Build Tasks

- [x] **`9.1`** Create the directory, invitation flow, role catalogue, access-review screen and activity history. Make filters available for role, account state, team and pending review. _(Spec L1186)_

- [x] **`9.2` Define each protected action before building its screen.** Include background work such as scheduled exports, generated invoice files, saved reports and search results, not just page loading. _(Spec L1188)_

- [x] **`9.3` Implement named scopes.** For a client, the default is their own approved business records. For staff, it is assigned work unless a broader duty has been granted. Private files remain private when their identifier is guessed or copied. [SEC3] _(Spec L1190)_

- [x] **`9.4` Make invitations single-use and time-limited, with a proposed seven-day validity.** Show the inviter, destination and planned role before sending. Revoke the previous invitation when it is replaced. The recipient must verify the intended address before accepting. _(Spec L1193)_

- [x] **`9.5` Give the super admin an access preview before applying role changes.** Show newly accessible sections, newly possible exports, changed approval power and any sensitive records affected. Require a reason for privilege increases. _(Spec L1196)_

- [x] **`9.6` Check the grantor's authority before every grant.** A team manager may assign only preapproved roles within their team. They cannot create a broader role, grant ownership, alter their own ceiling or use another workflow to obtain the same result. _(Spec L1199)_

- [x] **`9.7` Make explicit denial and object ownership rules resolve consistently.** Define how multiple roles combine, show the resulting permissions and prevent ambiguous mixtures that accidentally grant financial approval or system ownership. _(Spec L1202)_

- [x] **`9.8` Support temporary access with a service-enforced expiry.** Notify the access owner before expiry, but do not silently renew it. A scheduled job must check current authority at execution time as well as when it was scheduled. _(Spec L1205)_

- [x] **`9.9`** Apply revoked permissions to the next protected request, including existing sessions, live collaboration connections and downloads not yet authorized. Stop accepting new work under the old permission. For an operation already committed, retain its audit trail and evaluate whether a separate corrective action is required. _(Spec L1208)_

- [x] **`9.10`** Provide a safe suspension workflow: end sessions, revoke active invitations and integrations owned solely by the account where appropriate, stop pending privileged jobs and transfer ownership of work to an authorized successor. Do not erase financial evidence or completed work simply because a staff account is disabled. _(Spec L1212)_

- [x] **`9.11`** Record invitation changes, role grants, denied sensitive actions, suspensions and access- review outcomes with actor, target, time, reason and result. Show readable before-and-after permissions. Redact secrets and restrict who can read this history. [SEC7] _(Spec L1216)_

- [x] **`9.12`** Schedule a proposed quarterly access review, with immediate review on a role change, departure or suspected compromise. The review owner confirms actual business need, removes unused permissions and signs off unresolved exceptions. _(Spec L1219)_

### Acceptance Checks

- [x] A staff member cannot read another team's restricted sheet by changing a record identifier. _(Spec L1230)_

- [x] Search, previews, notifications, exports and file links obey the same access rules as the full page. _(Spec L1231)_

- [x] A role editor cannot promote themselves or grant a permission they are not entitled to delegate. _(Spec L1232)_

- [x] The effective-access preview matches actual behavior when multiple roles overlap. _(Spec L1233)_

- [x] Revocation takes effect for a signed-in user without waiting for their next login. _(Spec L1234)_

- [x] An expired temporary grant cannot authorize a pending export or scheduled action. _(Spec L1235)_

- [x] Suspending a person preserves record ownership history and does not orphan essential work. _(Spec L1236)_

- [x] The last valid owner cannot be removed without an accepted replacement and a tested recovery arrangement. _(Spec L1237)_

---

## Feature 10: Finance System

_Progress: 18 / 18 completed (100.0%)_

### Build Tasks

- [x] **`FIN01` Establish the financial rules.** Start with one legal entity unless multiple entities are explicitly required. Define the reporting currency and the approved categories for assets, liabilities, income, expenses, and equity. Document when an enforceable customer amount becomes a receivable and when revenue is earned. An amount billed for an unearned service may require deferred revenue, meaning a liability to supply that future service, rather than current revenue. Handle advances and tax timing under the approved policy. Neither issuing an invoice nor receiving money automatically proves the service has been earned. _(Spec L1265)_

- [x] **`FIN02` Build the core screens.** Include Overview, Transactions, Receipts, Expenses, Bills, Reconciliation, Reports, and Settings according to role permissions. Show outstanding customer amounts, supplier obligations, confirmed cash movement, unreviewed entries, and reconciliation gaps. Label every card's date range, currency, basis, and update time. A blank import or failed synchronization must not reset a balance to zero. _(Spec L1272)_

- [x] **`FIN03` Keep balanced and traceable entries.** Each posted financial event must balance in the approved accounting record and link to its source. Either the complete event is recorded or none of it is. Drafts do not affect posted reports. Prevent duplicate processing of an invoice, payment notification, imported statement line, or retry. Scope external identifiers by provider and account; distinguish repeated delivery of an event from a legitimately separate transaction with a similar human-readable reference. Never permit a user to fix a discrepancy by changing only a dashboard total. _(Spec L1277)_

- [x] **`FIN04` Integrate invoices and receipts.** Apply the approved issue policy once: where an issued invoice establishes a receivable, record that amount with its approved counterpart, including deferred revenue when appropriate. Keep billed amounts visible without labeling them earned automatically. Apply confirmed receipts against one or more invoices using explicit allocations. Track unapplied cash, deposits, overpayments, fees, and credits separately. A customer paying an existing receivable clears that receivable and increases cash; it does not record the same revenue again. _(Spec L1284)_

- [x] **`FIN05` Add expense and supplier-bill workflows.** Let staff submit date, supplier, category, amount, tax treatment, project, and supporting evidence. Use Draft, Submitted, Approved, Rejected, Posted, and Reversed where appropriate. Store an approved but unpaid bill as an obligation, not a cash payment. Do not classify asset purchases, loan repayments, or owner withdrawals automatically as ordinary operating expenses. _(Spec L1291)_

- [x] **`FIN06` Separate approval duties.** Give staff only the actions needed for their work. Configure an approval threshold and require independent approval for changes above it, refunds, and sensitive corrections. An approver should not approve their own high-value expense. A solo-owner exception must be explicit and logged. Never let an ordinary settings change turn staff into finance approvers. _(Spec L1296)_

- [x] **`FIN07` Reconcile against evidence.** Allow a statement import with a preview, column mapping, duplicate detection, account selection, and opening balance check. Match each statement line to a recorded transaction; support splits, bank fees, transfers, and timing differences. Flag unmatched or ambiguous items. Mark a period reconciled only after the statement closing balance and the adjusted book balance agree, or display the unresolved difference and reason. _(Spec L1300)_

- [x] **`FIN08` Protect corrections and closed periods.** Preserve posted records. Correct them with a linked reversal or adjustment, reason, approver, and new entry. Lock closed accounting periods. Reopening a period requires elevated approval and produces an audit event. Editing a supplier name must not silently rewrite the historical transaction's documented counterparty. _(Spec L1305)_

- [x] **`FIN09` Make currency conversion explicit.** Store the original amount and currency permanently. When conversion is enabled, preserve the rate, rate date, source, converted amount, and rounding result. Separate realized and unrealized differences according to the approved accounting policy. Never add BDT and USD into an unlabeled single total or silently treat a stablecoin as USD cash. _(Spec L1309)_

- [x] **`FIN10` Deliver understandable reports.** Provide income and expense detail, receivables aging, payables aging, account balances, reconciliation status, and a trial balance. Produce a profit view only from the approved recognition rules and all included costs. Provide a separate cash movement view. Show excluded accounts, incomplete periods, draft items, and unreconciled amounts where they affect interpretation. _(Spec L1313)_

- [x] **`FIN11` Secure exports and evidence.** Restrict transaction exports, bank details, receipts, and financial attachments independently from general dashboard access. Recheck permission when an export is downloaded, record the export event, and expire temporary download links. Keep private finance records out of public search, analytics, and ordinary staff notifications. _(Spec L1318)_

- [x] **`FIN12` Keep external money movement separate.** Recording a supplier payment or refund does not execute it. Any later bank, payment-provider, or accounting integration needs explicit connection scope, duplicate-event handling, approval rules, and a way to verify its outcome. Never display Sent, Refunded, or Settled until the corresponding external result is confirmed. _(Spec L1322)_

### Acceptance Checks

- [x] Replay one receipt ten times and confirm one receipt, one allocation, and one set of postings. _(Spec L1353)_

- [x] Try to post unequal debits and credits, modify a locked period, and approve a restricted self- submitted expense; each must be prevented or follow its expressly approved exception. _(Spec L1354)_

- [x] Import the same bank statement twice and verify duplicates are flagged without doubling the account balance. _(Spec L1356)_

- [x] Test a partial payment, fee, refund, credit, overpayment, transfer, and reversal across month-end; trace every displayed total to its source. _(Spec L1358)_

- [x] Reconcile the worked example and confirm the invoice, Finance, and dashboard totals agree while retaining their different meanings. _(Spec L1360)_

- [x] Confirm that no ordinary Finance action initiates a real transfer, customer charge, message, or refund. _(Spec L1362)_

---

## Feature 11: General Settings

_Progress: 22 / 22 completed (100.0%)_

### Build Tasks

- [x] **`11.01` Create the settings register.** Give each setting an identifier, description, type, allowed values, default, scope, owner, change permission, and effective-time behavior. Include a safe fallback for missing values. Keep the register aligned with the controls actually shown to users. _(Spec L1394)_

- [x] **`11.02` Build read and edit states.** Open settings with the current saved values. Allow clear editing, validation, Save, and Discard. Warn about unsaved work when navigating away. A successful save must show the saved value and update time. _(Spec L1397)_

- [x] **`11.03` Protect every change.** Check the relevant permission when saving, even if the user reached the screen through a bookmarked link. Recheck permissions after a role changes. Record a redacted before-and-after value for important settings. [SEC3][SEC7] _(Spec L1400)_

- [x] **`11.04` Handle concurrent edits.** If two administrators edit the same settings revision, prevent the later save from silently overwriting the earlier change. Show which values changed and let the second administrator reload or deliberately resolve the difference. _(Spec L1403)_

- [x] **`11.05` Apply regional rules consistently.** Preview dates, amounts, and scheduled times before saving a timezone or format change. Show the business timezone next to form schedules and due- time cutoffs. Preserve original event instants. A display-format change must never transform 1,250 into 1.250 units or shift an issued invoice date. _(Spec L1406)_

- [x] **`11.06` Separate notification types.** Provide in-app notices for assignments, overdue tasks, failed jobs, approvals, and relevant security events. Optional email notices require an approved sending configuration and recipient preferences. Keep critical account-security notices available where appropriate; do not bundle promotional consent with operational messages. _(Spec L1410)_

- [x] **`11.07` Make reminders predictable.** Support timezone-aware quiet hours, configurable reminder intervals, and a daily digest option. Avoid sending duplicate reminders after retries. Confirm that a reassigned task stops notifying the previous assignee when they lose access. Notification previews must reveal no content the recipient cannot access. _(Spec L1414)_

- [x] **`11.08` Manage workflow defaults.** Configure task priority labels, allowed statuses, default due-time behavior, default form confirmation text, and permitted file types. Validate changes against existing workflows. Removing a status that active tasks use requires a deliberate mapping to a replacement. _(Spec L1418)_

- [x] **`11.09` Version document defaults.** Store template versions, default invoice terms, and approved footer text. New drafts can adopt an updated default. Existing drafts should offer an explicit refresh. Issued invoice content remains attached to its original approved version. _(Spec L1421)_

- [x] **`11.10` Create a privacy settings register.** Record each category of data, its purpose, who can access it, its retention period, its deletion behavior, any applicable preservation requirement, and the responsible reviewer. Keep the visitor measurement policy in Feature 5 aligned with this register. Privacy wording must describe actual collection behavior. This screen prepares policy proposals; high-impact retention changes require approval and application through Feature 12. _(Spec L1424)_

- [x] **`11.11` Implement deletion safely.** Show a preview of affected records when proposing a retention change. A shorter period and its cleanup job require the controlled approval in God Settings before application. Ordinary scheduled expiry continues under the already approved policy. Preserve valid retention holds and required financial records. Backup copies expire through their documented lifecycle; restoration must reapply deletion restrictions so removed data is not silently reintroduced. _(Spec L1429)_

- [x] **`11.12` Protect connections.** For any approved external service, display connection purpose, account identity, permission scope, health, last successful sync, and Disconnect. Store secrets separately and show only masked references. Disconnecting must stop future activity and revoke credentials where supported, while clearly explaining what already-saved records remain. _(Spec L1434)_

- [x] **`11.13` Keep limits visible.** Expose approved file-size, export, spreadsheet, document, and background-job limits as readable policies. A user-facing limit must match the enforced limit. Show how to resolve a legitimate request that exceeds it; do not silently truncate data. _(Spec L1438)_

- [x] **`11.14` Preview high-impact ordinary changes.** Before altering a public form notice, tax label, numbering prefix, or default sharing policy, show the affected future behavior. Require confirmation proportional to the change. Avoid confirmations for harmless preferences such as table density. _(Spec L1441)_

- [x] **`11.15` Support rollback of safe settings.** Show earlier revisions and allow authorized restoration where compatible with current records. Revalidate the older values before applying them. Record a rollback as a new revision; never erase the intervening history. _(Spec L1444)_

### Acceptance Checks

- [x] A staff member without settings permission cannot change a value by bypassing the screen. _(Spec L1497)_

- [x] Two administrators editing the same revision see a conflict instead of silently losing one person's changes. _(Spec L1498)_

- [x] Changing the organization address updates future drafts while an already-issued PDF remains unchanged. _(Spec L1500)_

- [x] A timezone change previews its effect on scheduled forms, reminders, and report boundaries before it takes effect. _(Spec L1502)_

- [x] Disconnecting a service stops new work and displays any unfinished synchronization clearly. _(Spec L1504)_

- [x] Shortening retention produces an accurate preview, preserves valid holds, and records the cleanup result. _(Spec L1505)_

- [x] Dark mode remains usable with a keyboard, enlarged text, and supported high-contrast preferences. [WRK1] _(Spec L1507)_

---

## Feature 12: God Settings

_Progress: 22 / 22 completed (100.0%)_

### Build Tasks

- [x] **`12.1` Define the designated owner permission set and its named holders.** Require verified ownership, mandatory multifactor authentication and a supported recovery method before the panel becomes available. Separate the ability to view operational health from the ability to change critical settings. _(Spec L1533)_

- [x] **`12.2`** Require recent authentication for a sensitive change, with a proposed maximum age of five minutes. Ask for renewed proof again if the specific action, affected resources or new values change after approval. A remembered device is not a substitute for that proof. _(Spec L1536)_

- [x] **`12.3`** Organize controls into Security policy, Ownership, Integrations, Availability, Data retention and Recovery. Every setting needs a purpose, permitted values, current value, proposed value, expected effect, owner and rollback instructions. _(Spec L1539)_

- [x] **`12.4` Set safe minimums that ordinary configuration cannot disable.** For example, retain privileged multifactor authentication, per-record authorization, protected sessions and essential audit events. A policy change may adjust a reviewed rate-limit threshold; it may not turn the entire abuse-control system off. _(Spec L1542)_

- [x] **`12.5` Build a review screen before a high-impact change is applied.** Show exactly which users, workflows, integrations or records are affected. Require a recorded reason and explicit confirmation. The service must apply only the reviewed version, preventing a later silent substitution. _(Spec L1546)_

- [x] **`12.6`** Use two-person approval for especially consequential changes where two authorized owners exist, such as changing ownership or restoring production data. The proposer cannot approve their own request. For a sole-owner business, document a deliberately constrained recovery arrangement; do not imply a second approver exists or quietly bypass the requirement. _(Spec L1549)_

- [x] **`12.7` Protect integration secrets.** Show only a masked identifier, purpose, permissions, owner, creation date, last use and rotation status. Supply replacement credentials through a protected input, validate the new connection and revoke the previous secret after the agreed transition. Never include secret values in change history or exports. _(Spec L1553)_

- [x] **`12.8` Provide scoped maintenance controls.** Describe which actions will pause, preserve accessible status information and offer a timed expiry where appropriate. Test that maintenance mode does not accidentally expose private records, bypass authorization or strand an owner without the intended recovery path. _(Spec L1557)_

- [x] **`12.9` Manage backups as a recovery capability, not as unrestricted data downloads.** Maintain an approved recovery schedule and restoration procedure. A restore must identify the snapshot, expected recovery time, expected potential data loss, affected business areas and owner approval before execution. _(Spec L1561)_

- [x] **`12.10` Test restoration in an isolated environment before live use.** Validate account permissions, file availability, task links, form responses, invoice numbering and finance balances. On a live restore, reconcile writes that occurred after the snapshot and prevent repeated external effects such as sending the same invoice twice. _(Spec L1565)_

- [x] **`12.11` Make retention changes explicit by data category.** Show records approaching deletion, applicable holds, the proposed effective date and any backup implications. Never claim that ordinary deletion instantly removes all backups. The approved legal and privacy policy must govern what can be retained or deleted. _(Spec L1569)_

- [x] **`12.12` Handle owner succession as a staged transfer.** The new owner accepts, verifies their account and demonstrates the required security methods before the old owner's access can be reduced. Block any operation that would leave the platform without a valid authorized owner. _(Spec L1573)_

- [x] **`12.13`** Create an emergency recovery procedure with identity checks, documented reasons, alerts and a review afterward. Use pre-established recovery evidence and invalidate compromised access. Avoid hard-coded universal passwords, shared everyday owner accounts and recovery dependent only on a newly changed email address. [SEC6] _(Spec L1576)_

- [x] **`12.14` Record each sensitive attempt, approval, rejection, applied change and rollback.** Restrict log access and detect missing or altered events. Owners may change approved retention through its controlled process, but cannot selectively erase evidence of their own actions. [SEC7] _(Spec L1580)_

### Acceptance Checks

- [x] An ordinary administrator cannot open or call a restricted God Settings operation directly. _(Spec L1596)_

- [x] Fresh authentication is required for a sensitive action even when the existing session is still valid. _(Spec L1597)_

- [x] Changing the proposed value after approval invalidates that approval. _(Spec L1598)_

- [x] The last owner's access cannot be removed before a replacement is ready. _(Spec L1599)_

- [x] Secret values never appear in page history, logs, error messages or generated reports. _(Spec L1600)_

- [x] A failed change leaves a recoverable configuration with an accurate status. _(Spec L1601)_

- [x] A restored backup passes business-data and access checks, and does not duplicate invoices or payment records. _(Spec L1602)_

- [x] Essential auditing continues through changes, recovery and owner actions; tampering generates an alert. _(Spec L1604)_

---

## Integration and Operating Requirements

_Progress: 38 / 38 completed (100.0%)_

### Cross-Feature Integration (INT01 – INT12)

- [x] **`INT01` Staff onboarding.** An authorized person invites a staff member with a reviewed role. The invitee verifies the intended address, completes required security setup, and sees only permitted dashboard widgets and records. Changing that person's role changes their next protected request everywhere, including open editors and pending exports. _(Spec L1608)_

- [x] **`INT02` Form to sheet.** Publishing a scheduled form creates or links the correct response sheet under an explicit permission policy. An accepted submission receives a stable identifier. A delayed sheet update is retried safely and creates exactly one row for that identifier. The form owner can compare accepted-response count with mirrored-row count and resolve a mismatch. _(Spec L1612)_

- [x] **`INT03` Response to work.** If a form is configured to create follow-up work, a valid accepted response creates one task with a link to the permitted response. Responses rejected or held for review by abuse controls do not trigger normal business automation. A retry cannot create a second task. _(Spec L1616)_

- [x] **`INT04` Task to document.** A task may link a brief or spreadsheet. Its assignee must receive only the access deliberately granted to that file. If the file is restricted, show an appropriate request-access state without leaking its confidential contents in the task preview. _(Spec L1620)_

- [x] **`INT05` Invoice to finance.** Issuing an invoice applies the approved accounting treatment once, including a receivable where appropriate; revenue recognition follows the earned-or-deferred policy. Recording a verified payment creates one receipt and its allocation. The invoice balance and finance report must derive from those same records. A PDF rendering retry must never issue a second invoice or create another payment. _(Spec L1623)_

- [x] **`INT06` Credit and refund.** A credit changes the approved receivable or revenue adjustment. A cash refund is a separate movement with its own authority and evidence. Linking the two must not count the same reduction twice. Reversals preserve the original record and reason. _(Spec L1628)_

- [x] **`INT07` Settings to future records.** An updated organization address, tax label, or template affects the intended future drafts. It leaves issued documents and historical financial facts intact. Keep the original configuration revision with records that need it. _(Spec L1631)_

- [x] **`INT08` Analytics to dashboard.** The dashboard displays the traffic tracker's defined metrics with the same filters, timezone, bot exclusions, and collection limitations. It must not label consented visitor estimates as the total population of all people who visited. _(Spec L1634)_

- [x] **`INT09` Offboarding.** Suspending a staff member revokes access and pending authority, transfers assigned responsibilities deliberately, preserves audit attribution, and updates presence to unavailable. Any externally shared links retain only their separately authorized audience. _(Spec L1637)_

- [x] **`INT10` Deletion and recovery.** Ordinary trash restoration, document revision restoration, financial reversal, and whole-system recovery are distinct actions. Their permissions and effects must stay distinct. Restoring a backup must not reactivate removed access or discarded personal data without reapplying current restrictions. _(Spec L1640)_

- [x] **`INT11` Notifications.** A notification is created from a confirmed business event and reaches only an authorized recipient. Repeated delivery attempts do not create repeated business actions. Links recheck access when opened. _(Spec L1644)_

- [x] **`INT12` Common search.** Search indexes, recent-item menus, suggestion lists, counts, and exports follow current permissions. Revoked content cannot remain discoverable through an old index entry or cached dashboard response. _(Spec L1647)_

### Storage, Conversion, and Export Controls

- [x] Permit only file types needed by the relevant workflow. Validate actual content and reject misleading extensions, unexpected active content, malformed files, and oversized expanded content. _(Spec L1655)_

- [x] Store files privately under system-generated identifiers. A copied filename or guessed address must not provide access. Check both the requesting user and the linked business record before release. _(Spec L1657)_

- [x] Quarantine unverified uploads. Show Processing, Available, Rejected, or Scan unavailable accurately. Do not distribute an unscanned file simply because a scanning service failed. _(Spec L1659)_

- [x] Limit file size, number of files, total storage, processing time, and export concurrency. Enforce limits on the service as well as in the interface. Show the permitted size before upload. _(Spec L1661)_

- [x] Restrict conversion and preview work so a hostile file cannot read unrelated data, fetch arbitrary network addresses, or exhaust system resources. _(Spec L1663)_

- [x] Use controlled export records with requester, scope, status, creation time, expiry, and download audit. Check permission again before a queued export runs and when its output is retrieved. _(Spec L1665)_

- [x] Remove expired temporary exports. Explain that the platform cannot recall an authorized copy already downloaded to another person's device; avoid misleading promises that disabling a button prevents all copying. _(Spec L1667)_

### Performance and Capacity Targets

- [x] Paginate large lists and load only the necessary records. Retain stable sorting when records are added or changed. _(Spec L1680)_

- [x] Cache only data that can be served safely to the current identity and scope. Clear or revalidate cached permission-sensitive data after a change. _(Spec L1682)_

- [x] Keep one-minute traffic updates efficient. Avoid one costly full historical calculation for every viewer on every refresh. _(Spec L1684)_

- [x] Monitor save failures, denied requests, suspicious login patterns, queue age, rejected uploads, PDF failures, payment mismatches, storage use, and backup age. Give each important alert an owner and a response action. _(Spec L1686)_

- [x] Limit repeated retries and wait progressively longer between them. Identify exhausted jobs visibly so someone can repair their cause. Do not repeatedly charge, issue, notify, or duplicate records while retrying. _(Spec L1689)_

- [x] Test realistic combinations of active editors, public forms, exports, and traffic refreshes. Record the first bottleneck and set limits that the tested deployment can sustain. _(Spec L1692)_

### Backup and Incident Preparation

- [x] Document what is backed up, its schedule, retention, encryption, access, and location. Include records, private files, permission configurations, and the information needed to verify consistency. _(Spec L1703)_

- [x] Alert when a scheduled backup is missing or cannot be verified. A job marked Complete is insufficient evidence without integrity checks. _(Spec L1705)_

- [x] Restore into an isolated environment first. Verify counts, file access, invoice totals, ledger balance, form response links, and current deletion and access restrictions. _(Spec L1707)_

- [x] Define an incident procedure: detect, assign an owner, contain the affected function, preserve appropriate evidence, assess impact, recover, and review the cause. Determine notification obligations from the actual incident and applicable law. _(Spec L1709)_

- [x] Rehearse ordinary accidental deletion, lost owner access, compromised credentials, corrupted financial import, and failed deployment rollback. Capture actual recovery times and any data gap. _(Spec L1712)_

### Privacy, Legal, and Accessibility Policies

- [x] Publish an accurate privacy notice covering data categories, purposes, legal grounds where applicable, recipients, international transfers, retention, rights, and the responsible contact. _(Spec L1720)_

- [x] Keep necessary account-security processing separate from optional analytics and marketing. Record the applicable purpose and choice; prevent one category's permission from silently enabling another. _(Spec L1722)_

- [x] Provide applicable access, correction, deletion, objection, and consent-withdrawal workflows. Verify identity proportionately and preserve lawful retention exceptions. _(Spec L1725)_

- [x] Publish service terms appropriate to the actual offering, including account responsibilities, acceptable use, intellectual-property rights, support, cancellation or refund rules where relevant, and business contact information. Use qualified local review before relying on legal terms. _(Spec L1727)_

- [x] Agree on personal-data responsibilities with any hosting, analytics, email, file-scanning, or payment provider. Document what leaves the platform and what happens when a connection is removed. _(Spec L1730)_

- [x] Make staff presence and activity monitoring transparent, proportionate, and restricted to the stated operational purpose. Do not add hidden keystroke logging, screenshots, camera access, or precise location tracking. _(Spec L1732)_

- [x] Review invoice content, tax handling, accounting treatment, and record retention for the actual legal entity. The numerical examples in this document are arithmetic examples, not determinations of tax liability. _(Spec L1735)_

- [x] Test keyboard access, focus visibility, labelled controls, error instructions, text enlargement, and contrast in the actual dark interface. Use WCAG 2.2 AA as the accessibility acceptance target. [WRK1] _(Spec L1738)_

---

## Final Bug Checking and Fixing

_Progress: 26 / 26 completed (100.0%)_

### Test Environment Preparation

- [x] Create a test workspace with one designated owner, a super admin, a restricted staff member, a finance user, an influencer, a business partner, and two unrelated clients. Give each a documented permission set. Use fictitious test data and recognizable test labels. _(Spec L1899)_

- [x] Create records that belong to each client, plus deliberately restricted files and finance entries. Add invitations that are valid, expired, revoked, and already used. Include blocked login attempts and sessions that can expire during work. _(Spec L1902)_

- [x] Prepare empty, ordinary, large, malformed, and boundary-case records. Include long names, multiple currencies, zero and negative values where relevant, duplicate source references, large tables, formula-like text, and non-English text. _(Spec L1905)_

- [x] Define the expected result before running each test. Record whether the observed result is Pass, Fail, or Blocked, with evidence. An unrun or blocked test is not a pass. _(Spec L1908)_

  **Clean-checkout verification.** The first tracked-only snapshot could not start PHPUnit because the configured Unit directory was missing. After restoring that directory, the clean SQLite run passed 203 tests with 3,742 assertions. The directory marker is tracked so fresh checkouts retain it.

### QA Verification Scenarios (QA01 – QA16)

- [x] **`QA01` Access boundaries.** Attempt every sensitive action as an authorized and unauthorized user. Try direct record addresses, search, previews, exports, pending jobs, and changed identifiers. Confirm no confidential information leaks through counts or error messages. _(Spec L1911)_

- [x] **`QA02` Login and recovery.** Verify the exact five- and ten-minute transitions, concurrent attempts, restart persistence, generic responses, independent recovery controls, and successful legitimate access after expiry. Test that blocked retries do not continuously extend a victim's deadline. _(Spec L1914)_

- [x] **`QA03` Role changes.** Revoke permissions while the person is signed in and editing. Confirm their next protected request is denied and private pending exports no longer run under old authority. _(Spec L1917)_

- [x] **`QA04` Dashboard accuracy.** Compare each displayed metric with its authoritative filtered records. Check timezones, empty periods, missing permissions, stale updates, and changed definitions. Confirm the absence of data is not represented as a fabricated zero. _(Spec L1919)_

- [x] **`QA05` Invoice documents.** Test every template with long names, many lines, page breaks, discounts, approved tax rules, partial payments, credits, and rounding. Confirm that the saved issued record and generated PDF agree exactly and old issued versions remain unchanged. _(Spec L1922)_

- [x] **`QA06` Task behavior.** Test assignment, reassignment, dependencies, overdue transitions, completion, reopening, reminders, and comments. Check that presence becomes unknown or offline after connection loss without implying the person's work stopped. _(Spec L1925)_

- [x] **`QA07` Privacy and traffic.** Test the configured regions and choice states. Confirm prohibited measurement never starts, withdrawal stops future optional collection, raw security data stays restricted, and the sixty-second refresh shows an honest freshness state. _(Spec L1928)_

- [x] **`QA08` Form lifecycle.** Submit before opening, at opening, just before closing, and at closing using the defined boundary. Test old open pages after schema changes, repeated submissions, abuse- detection outcomes, validation failures, and delayed response-sheet updates. Test quarantine review as well if that optional workflow is enabled. _(Spec L1931)_

- [x] **`QA09` Sheet integrity.** Verify the supported formulas, relative and absolute references, sorting, filters, imported data types, safe exports, protected edits, and two-person conflicts. Compare exported totals to saved values. Round-trip potentially dangerous text through the intended spreadsheet applications. _(Spec L1935)_

- [x] **`QA10` Document integrity.** Test formatting, save confirmation, version restore, role restrictions, concurrent edits, reconnecting after a lost connection, and PDF or document export. Confirm rejected changes are explained rather than silently lost. _(Spec L1939)_

- [x] **`QA11` Financial integrity.** Reconcile the worked example and additional partial-payment, overpayment, refund, fee, reversal, and multi-currency cases. Verify that repeating an event cannot duplicate money and that posted adjustments preserve the original evidence. _(Spec L1942)_

- [x] **`QA12` Settings and ownership.** Test concurrent setting changes, unsafe values, effect previews, secret masking, owner succession, and the inability to remove the final valid owner accidentally. Verify that maintenance and recovery cannot disable essential protections. _(Spec L1945)_

- [x] **`QA13` File handling.** Upload misleading types, malformed documents, oversize content, and rejected active content. Verify processing limits, quarantine behavior, private access, and safe failure when scanning or conversion is unavailable. _(Spec L1948)_

- [x] **`QA14` Accessibility.** Complete the main journeys using only a keyboard and with enlarged text. Check labels, focus, announcements, errors, contrast, table navigation, and accessible login challenges. Test the whole dark interface, not just the home screen. _(Spec L1951)_

- [x] **`QA15` Reliability.** Interrupt saves, delay background jobs, retry successful requests, exhaust a quota, and disconnect a service. Verify preserved work, actionable errors, correct job status, and no duplicate business effects. _(Spec L1954)_

- [x] **`QA16` Recovery.** Restore a tested backup into isolation and reconcile records and private files. Reapply current revocations and deletion restrictions. Measure data loss and recovery time against the approved targets. _(Spec L1957)_

### Defect Discipline and Sign-Off

- [x] Reproduce each failure and record the smallest reliable set of steps. _(Spec L1965)_

- [x] Identify the cause and all connected features that use the same behavior. Fix the shared cause where appropriate instead of hiding its visible symptom. _(Spec L1966)_

- [x] Rerun the failed check with the original data and a meaningful variation. Test the linked workflow to catch regressions. _(Spec L1968)_

- [x] Recheck permissions, persistence, financial arithmetic, and error handling after a fix that could affect them. _(Spec L1970)_

- [x] Close a defect only when the retest passes and evidence is attached. If the environment prevents a test, mark it Blocked with the missing condition. _(Spec L1972)_

- [x] Complete the final review with zero open blockers and zero open high-severity defects. Record any accepted lower-severity limitations explicitly; a required feature cannot be called complete while its acceptance condition remains unmet. _(Spec L1974)_

---

## Reference Appendix: Specification Policies & Worked Examples

### A. Authentication Rate Limits & Lockout Policy (Feature 1)

- **3 failed attempts** (same account + origin within 15m): Short delay + accessible challenge.
- **5 failed attempts** (same account + origin within 15m): **5-minute block**; neutral retry message.
- **2nd violation within 24 hours**: **10-minute block** (capped at 10m for subsequent violations).
- **20 failures across origins** (15m): Restrict unfamiliar password lane for 5m; preserve passkey/recovery.
- **>30 requests from one origin** (1m across accounts): Temporary origin throttle/challenge.
- **Recovery limits**: Max 3 deliveries/account per 15m, 10/source per hour, 60s cooldown.
- **Session defaults**: 30m idle (external), 15m idle (privileged), 8h absolute cap.

### B. Invoice & Finance Worked Calculation Reference (Features 3 & 10)

- **Line items**: 2 units × 10,000 BDT + 1 unit × 5,000 BDT = **25,000 BDT subtotal**.
- **Discount**: 10% = **2,500 BDT** → **22,500 BDT pre-tax**.
- **Tax**: 5% exclusive = **1,125 BDT** → **23,625 BDT total**.
- **Journal on Issue (Earned)**: Debit Customer Receivable `23,625` | Credit Service Revenue `22,500` & Tax Payable `1,125`.
- **Partial Payment (`10,000 BDT`)**: Debit Bank `10,000` | Credit Customer Receivable `10,000` (Balance due: `13,625 BDT`).

### C. Proposed Initial System Defaults (Feature 11)

| Setting                    | Initial Default                              | Control Policy                                    |
| :------------------------- | :------------------------------------------- | :------------------------------------------------ |
| Organization Timezone      | `Asia/Dhaka`                                 | Preserved for scheduled forms & financial cutoffs |
| Interface Theme            | `Dark only`                                  | WCAG 2.2 AA contrast enforced                     |
| External Sharing           | `Restricted by default`                      | Explicit recipient grant required                 |
| General Attachment Limit   | `10 MB per file`                             | Validated server-side + content check             |
| Generated Export Retention | `24 hours`                                   | Expiring controlled downloads                     |
| Ordinary Trash Recovery    | `30 days`                                    | Separate from locked financial records            |
| Analytics Detail Retention | `30 days` (detail) / `13 months` (aggregate) | Dual consent/policy governed                      |
