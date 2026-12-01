# Enterprise Admin Platform — Master Implementation Todos (`todos.md`)

> **Specification Source:** `docs/Enterprise_Admin_Platform_Full_Build_Specification.txt`  
> **Platform Standard:** Premium dark-mode-only workspace (`#080A07`, `#0E120C`, `#D4F54F`).  
> **Total Specification Requirements:** 311 actionable items across 12 core features, architecture foundations, integration operating requirements, and QA scenarios.  

---

## Progress Summary

| Section / Feature | Total Items | Completed | Pending | Progress |
| :--- | :---: | :---: | :---: | :---: |
| Foundations and Scope | 11 | 1 | 10 | 9.1% |
| Feature 1: Separate Role Logins | 22 | 5 | 17 | 22.7% |
| Feature 2: Enterprise Dashboard | 18 | 0 | 18 | 0.0% |
| Feature 3: Invoice System | 17 | 0 | 17 | 0.0% |
| Feature 4: Enterprise Task Management | 19 | 0 | 19 | 0.0% |
| Feature 5: Traffic Tracker | 17 | 3 | 14 | 17.6% |
| Feature 6: Form Builder | 20 | 0 | 20 | 0.0% |
| Feature 7: Sheets | 20 | 0 | 20 | 0.0% |
| Feature 8: Documents | 21 | 0 | 21 | 0.0% |
| Feature 9: Staff and Role Management | 20 | 0 | 20 | 0.0% |
| Feature 10: Finance System | 18 | 0 | 18 | 0.0% |
| Feature 11: General Settings | 22 | 0 | 22 | 0.0% |
| Feature 12: God Settings | 22 | 0 | 22 | 0.0% |
| Integration and Operating Requirements | 38 | 0 | 38 | 0.0% |
| Final Bug Checking and Fixing | 26 | 0 | 26 | 0.0% |
| **TOTAL** | **311** | **9** | **302** | **2.9%** |

Verification notes record the checks run for tasks completed in this build pass.

---

## Foundations and Scope

### General

- [x] **L102**: Keep the product interface dark throughout login, tables, editors, dialogs, empty states, and error screens. Use clear text, restrained accents, consistent spacing, and visible keyboard focus. Dark styling must still meet the accessibility checks in this document.

- [ ] **L105**: Use one verified identity per person and explicit memberships or roles. A different login page changes the experience; it must never create authority by itself.

- [ ] **L107**: Make the organization or workspace boundary explicit on every record. Within that boundary, limit external users to their own or deliberately shared records. Start with one organization if that is the deployment model, while retaining record ownership and client separation.

- [ ] **L110**: Treat access as a combination of section, action, and record scope. Permission to see a task page does not automatically allow access to every task, attached document, or financial record. Check permission for every read, change, search result, export, and download. [SEC3]

- [ ] **L113**: Provide contextual comments where they support tasks or document review. Do not add a standalone group-chat module.

- [ ] **L115**: Use one authoritative record for each business fact. A dashboard may summarize a payment, but it must not create its own competing payment record.

- [ ] **L117**: Prevent repeat submissions from creating duplicates. Repeating the same accepted form submission, payment event, invoice issue request, or export request must return the original result or a clear status.

- [ ] **L120**: Show success only after the system confirms a durable save. A spinning button, local preview, or attempted request does not establish that data was saved.

- [ ] **L122**: When a connected operation fails, show which part succeeded, which part is waiting, and what the user can do. Preserve accepted work and provide safe retries.

- [ ] **L124**: Keep secrets, recovery codes, session credentials, and complete payment credentials out of routine screens, exported spreadsheets, activity feeds, and logs. Permit controlled credential entry and a protected one-time recovery-code display where required for account setup. Use redacted explanations for troubleshooting. [SEC7]

- [ ] **L128**: Keep a usable record of security and business changes. Record who acted, the action, the target, the outcome, the time, and an appropriate reason. Sensitive changes require stronger protection than ordinary edit history. Shared records and ownership Every persistent record needs a unique identifier, organization identifier, creation time, last-change time, and a version or equivalent conflict check. Add the responsible person and lifecycle status where relevant. Store timestamps consistently and display the selected local timezone. Financial dates, invoice dates, and form opening times also need their business timezone preserved. Record Authoritative responsibility Important links User and membership Identity and staff management Roles, invitations, sessions, assigned records Role and permission Staff management Allowed actions and record scope Client or partner Business directory used across modules Projects, invoices, approved shared documents Project and task Task management Assignee, due date, comments, attached files Form and form version Form builder Question identifiers, schedule, privacy notice Response Form builder Form version, submission identifier, linked sheet row Workbook and document Respective editor Owner, access grants, revisions, exports Invoice and issued revision Invoice system Client, line items, currency, credit notes, payment allocations Payment and ledger entry Finance Source reference, approval, reconciliation, invoice allocations Analytics event Traffic tracker Approved measurement purpose, minimal visitor identifier, collection policy Audit event Protected audit records Actor, target, outcome, time, redacted changes Setting revision General or God Settings Owner, scope, effective time, change reason

## Feature 1: Separate Role Logins

### Build Tasks

- [x] **L268**: 1.1 Create the four login experiences with the same dark visual system, clearly labelled fields, password visibility control, recovery link and accessible keyboard operation. Show a useful loading state and prevent accidental duplicate submissions.

  **Verified in `5c74443`.** 44 tests passed with 229 assertions. Local HTTP and JavaScript checks covered the four sign-ins, password visibility, loading state, and duplicate-submit guard. Live email delivery and keyboard operation in a browser remain open verification items.

- [x] **L271**: 1.2 Define account states: invited, awaiting verification, active, suspended and closed. Keep temporary abuse restrictions separate from account suspension. An expired invitation needs a replacement invitation; it must not silently activate an account.

  **Verified in `f949a58`.** The five account states and staff status changes were tested. The full suite passed 99 tests with 1,447 assertions. Invitation expiry and reissue are tracked under 1.4.

- [x] **L274**: 1.3 Store the account identifier, verified contact details, approved role memberships, status, creation time, last successful sign-in, security-method enrollment and session records. For each password, store a one-way verification result created with a unique random salt and a reviewed, deliberately expensive password-hashing method. The salt makes identical passwords produce different stored results; the processing cost slows guessing after a data breach. Retain the method and cost settings so they can be upgraded. Never store plaintext or reversibly encrypted passwords. [SEC1]

  **Verified.** The full suite passed 106 tests with 1,517 assertions. Tests covered workspace boundaries, staff grant removal while retaining client access, independent password salts, persisted sessions, and pending security credentials. An isolated SQLite upgrade preserved existing identities, password hashes, and sessions.

- [ ] **L280**: 1.4 Require verified invitations for staff and administrators. Let public signup create only the intended external role, subject to the business's approval policy. A request from the wrong login page must not change the user's role.

- [ ] **L283**: 1.5 Require multifactor authentication for administrators, staff with finance access and anyone permitted to use God Settings. Offer passkeys and a supported recovery method. Enrollment is not complete until the user successfully demonstrates the new method.

- [ ] **L286**: 1.6 Use the proposed throttling policy below. Counters must be shared across all login pages and all running service instances; moving between login pages must not reset them. Check limits before performing expensive verification work.

- [ ] **L289**: 1.7 Protect password recovery with a consistent public response, securely generated single-use links and a proposed 15-minute expiry. A valid recovery link permits password replacement only; it does not grant a higher role or bypass an enrolled second factor. Notify the account holder of a completed change. [SEC6]

- [ ] **L293**: 1.8 Create a session after successful authentication, replace its identifier after login and privilege changes, and end it on logout. Use encrypted connections and a narrowly scoped session cookie: Secure permits transmission only over encrypted connections, HttpOnly prevents page content from reading its value, and an explicitly selected SameSite policy limits when other sites can cause it to be sent. These protections do not replace permission checks or request-forgery protection. Proposed expiry is 30 minutes of inactivity for external users, 15 minutes for privileged users and eight hours overall; these are product defaults. Enforce expiry on the service, warn beforehand and preserve safe drafts. Passive presence heartbeats and dashboard refreshes must not keep a session alive indefinitely. [SEC4]

- [ ] **L302**: 1.9 Provide an account security page showing active sessions, approximate device descriptions and last activity. Allow the user to end another session or all sessions. Never promise precise physical location from an address or device description.

- [ ] **L305**: 1.10 Record sign-in outcomes, restriction events, recovery completion and security-method changes using minimal useful information. Never record passwords, one-time codes or active session secrets. Suspicious activity must produce an actionable security event, not thousands of identical alerts.

- [x] **L309**: 1.11 Protect browser-authenticated changes against request forgery, where another site tricks a signed-in browser into submitting an unwanted action. Use a service-validated unpredictable token tied to the session, check the originating site against the approved application addresses, and reject invalid requests. Handle missing origin information through the reviewed token-based fallback, not an automatic exemption. Opening a viewing link must not change records. Protect login forms as well as settings, finance and permission changes. [SEC8]

- [ ] **L315**: 1.12 Treat supplied names, comments, form answers and document content as untrusted. Display ordinary fields as text, and clean rich-text content to an explicit set of supported formatting and safe links. Do not let supplied content become executable page behavior, including in previews, notifications or exports. Recheck transformed content after conversion. Use maintained protection mechanisms; a list of a few banned words is insufficient. [SEC9] Proposed rate limits and temporary blocks These are initial configurable settings to test against real traffic. They are engineering recommendations, not legal requirements or numerical rules prescribed by OWASP or NIST.

### Acceptance Checks

- [x] **L403**: A client manually visiting an administrator address receives no private administrative data.

- [ ] **L404**: The fifth qualifying failure starts exactly five minutes; the next qualifying violation starts ten. Expiry follows service time and survives a service restart.

- [ ] **L406**: Simultaneous attempts cannot slip past the threshold by racing one another.

- [ ] **L407**: Rotating login pages, addresses or browser identifiers does not remove every protection.

- [ ] **L408**: A malicious stranger cannot disable the legitimate person's entire account just by entering their email repeatedly.

- [ ] **L410**: Recovery links expire, work once and do not reset roles or remove multifactor protection.

- [ ] **L411**: Logging out and suspending an account revoke the affected access; a copied old session cannot continue private work.

- [ ] **L413**: Rate-limit or authentication-service failure produces a controlled retry path and an alert rather than unrestricted login.

- [ ] **L415**: Existing and nonexistent account identifiers produce equivalent public failure and recovery behavior, including when a temporary limit applies.

- [ ] **L417**: Cross-site attempts to change settings, permissions or financial records are rejected; hostile rich text remains inert wherever it is displayed.

## Feature 2: Enterprise Dashboard

### Build Tasks

- [ ] **L442**: 2.01 Create the dark application shell. Keep navigation placement, button treatment, field labels, table density, and empty-state wording consistent across all twelve modules. Adapt navigation for smaller screens without hiding essential actions behind hover-only controls.

- [ ] **L445**: 2.02 Build role-specific starting dashboards. Recommended administrator cards are overdue tasks, work awaiting review, upcoming deadlines, outstanding invoices, new form responses, analytics freshness, and service failures. External users get a smaller view based on their own assignments, shared files, invoices, and requests.

- [ ] **L449**: 2.03 Filter data before calculating totals. A person without finance access must not receive finance values through card responses, hidden fields, comparison percentages, exports, notifications, or search suggestions. Recheck access when a card is opened and when its data refreshes.

- [ ] **L452**: 2.04 Define each metric in plain English. Publish whether a count includes archived items, overdue work, cancelled work, partial payments, or records outside the current filter. Give financial totals a currency and never add unlike currencies without an explicitly defined conversion basis.

- [ ] **L455**: 2.05 Make date filtering reliable. Include Today, Last 7 days, This month, and a custom range. Show the timezone and whether the boundaries include the selected final day. Show No comparable period when a comparison would be misleading.

- [ ] **L458**: 2.06 Connect cards to the actual records. Opening Five overdue tasks should show those same five permitted tasks with matching filters. Preserve the filter when returning to the dashboard. Recalculate when records change; explain short refresh delays instead of displaying contradictory totals.

- [ ] **L462**: 2.07 Display freshness separately for each data source. The traffic card follows the required one- minute analytics refresh. Other cards may refresh after a relevant change and during periodic checks. A failed update retains the last confirmed value with an Out of date label and its timestamp; it does not become a false zero.

- [ ] **L466**: 2.08 Add useful empty and error states. Distinguish no records, no matching records, no permission, loading, unavailable service, and incomplete setup. Explain the next valid action. Keep working cards usable when one source fails.

- [ ] **L469**: 2.09 Add scoped search and quick actions. Search should cover only permitted records and should not reveal restricted titles, snippets, owners, or counts. Creation actions open the relevant module with clear ownership and required fields rather than creating incomplete records silently.

- [ ] **L472**: 2.10 Add a notification centre. Group repeated reminders, mark items read, and link to permitted records. A task assignment or failed export can notify its responsible user. Sensitive details stay out of notification previews when the recipient no longer has access. Group chat is excluded.

- [ ] **L475**: 2.11 Allow users to arrange approved widgets and save personal filters. Store these preferences per person. Revoking a permission immediately removes the affected widget and clears restricted cached values. Personal layout changes must not alter another person's dashboard.

- [ ] **L478**: 2.12 Check accessibility in the dark theme. Target WCAG 2.2 AA, including at least 4.5 to 1 contrast for ordinary text and 3 to 1 for large text, subject to the standard's exceptions. Use text labels alongside status colours. Provide keyboard alternatives to dragging, logical focus order, and clear focus visibility. [WRK1]

### Acceptance Checks

- [ ] **L483**: Sign in as each role and confirm that the dashboard contains only that role's permitted information.

- [ ] **L484**: Remove a user's finance access while the dashboard is open; existing finance cards and later requests must stop exposing values.

- [ ] **L486**: Change a task or invoice and verify the matching card and filtered detail list agree after refresh.

- [ ] **L487**: Disconnect the analytics source and confirm the dashboard shows the last update time and a stale state, not a fabricated live count.

- [ ] **L489**: Check the date filter around midnight and on an empty reporting period.

- [ ] **L490**: Complete the main navigation and card actions with a keyboard and at increased text size. Delivery boundary The first release must include real permission-aware summaries, working drill-downs, filters, freshness, and failure states. Advanced forecasting, user-built report formulas, and predictive workload scores can follow after reliable underlying data exists. The interface must not display sample metrics as live business activity.

## Feature 3: Invoice System

### Build Tasks

- [ ] **L523**: INV01 Build the invoice workspace. Provide a searchable list with customer, number, issue date, due date, currency, total, outstanding amount, and payment state. Filter by date, client, project, and state. Keep totals separated by currency unless a clearly labeled conversion has been applied. Make private invoices invisible to unrelated clients in both lists and direct links.

- [ ] **L527**: INV02 Provide three templates. Start with Standard, Detailed Services, and Compact. Use the user's supplied layout when it becomes available. Allow authorized editors to change labels, spacing, terms, and optional fields. Store template revisions and provide a realistic sample preview before publishing a revision. Changing the design must never change financial calculations or remove required business fields.

- [ ] **L532**: INV03 Implement safe draft editing. Save changes automatically and show Saving, Saved, and Save failed states. Allow staff to add, remove, duplicate, and reorder line items. Warn before leaving with unsaved changes. If two editors change the same draft, detect the conflict and preserve both versions for reconciliation rather than silently overwriting one.

- [ ] **L536**: INV04 Define the calculation policy. Calculate quantities and money using exact decimal rules. Keep more precision while calculating when necessary, then apply the approved currency and tax rounding policy at explicit stages. Specify whether tax is inclusive or exclusive and whether discounts are applied before tax. Reject negative quantities, impossible discount values, mixed currencies within one invoice, and unsupported tax combinations. Use a separate credit-note workflow for reductions after issue.

- [ ] **L542**: INV05 Separate preview from issue. Preview uses the current draft and is visibly labeled Draft. The Issue action checks mandatory fields, confirms the totals, assigns a unique number exactly once, and preserves a snapshot of the customer details, terms, line items, calculations, and template. A repeated click or a network retry must return the same issued invoice instead of creating another number or duplicate accounting entry. The Finance policy determines whether issue establishes a receivable and whether its counterpart is earned revenue, deferred revenue, or another approved account.

- [ ] **L549**: INV06 Make PDF generation recoverable. Record Pending, Ready, and Failed generation states. If PDF generation fails after the invoice has been issued, retain the issued record and retry generating its existing PDF; never create a second invoice. Long descriptions must wrap, line-item tables must continue cleanly over multiple pages, and totals and payment instructions must remain legible. Downloading the PDF must recheck the user's current permission.

- [ ] **L554**: INV07 Model lifecycle and payment separately. Use Draft, Issued, and Voided as document states. For issued invoices, calculate Unpaid, Partially paid, Paid, or Settled by credits from allocations and credit notes; show payment and credit amounts separately when both contribute. Overdue is a date-based collection indicator while money remains due, not evidence that a payment has failed. Keep Written off as a separate approved accounting and collection classification. A write- off is neither a payment nor automatic proof that the legal debt has been canceled. Preserve the underlying history when any badge changes.

- [ ] **L561**: INV08 Record payments with evidence. Each receipt needs its date, amount, currency, method, reference, source, recorder, and allocation. A pending transfer is not a confirmed payment. Require confirmation or reconciliation before treating it as received. Identify an external transaction by its provider, connected account, and source transaction identifier; do not impose global uniqueness on a reference that different banks or accounts may reuse. Flag ambiguous manual references for review. Prevent duplicate recording of that scoped transaction and allocation beyond its available confirmed amount. Keep overpayments as a separately tracked customer credit until an authorized decision applies or returns them.

- [ ] **L569**: INV09 Correct issued amounts transparently. Use linked credit notes for reductions and a controlled replacement process where permitted. A credit note reduces the amount owed; it is not itself cash received or a cash refund. Record refunds separately, with approval and settlement evidence. Stripe's credit-note guidance makes this distinction explicit. [FIN3] Permit ordinary voiding only for an eligible unpaid issued invoice with no pending payment, allocated receipt, or unresolved credit or refund. A paid or partly paid invoice must use the approved correction and refund process. Recheck eligibility when saving so a simultaneous payment cannot race with a void action.

- [ ] **L576**: INV10 Keep delivery deliberate. Creating or downloading a PDF does not send an email. Provide a separate authorized delivery action with recipient preview and delivery status if delivery is included later. Generate expiring, narrowly scoped links only where necessary. Never expose invoices through predictable public file locations.

- [ ] **L580**: INV11 Connect Finance exactly once. Issue, payment, credit, write-off, and refund events must produce their approved finance effects once. Invoice issue and revenue recognition remain separate decisions. Preserve links in both directions so staff can trace a dashboard balance to its source invoice and its receipt. Log who performed each consequential action and why. Worked calculation and acceptance checks The following is an illustrative test case, not a real tax recommendation. In BDT, two service units at 10,000 and one at 5,000 produce a subtotal of 25,000. A 10 percent discount is 2,500, leaving 22,500 before tax. An illustrative 5 percent exclusive tax is 1,125, making the invoice total 23,625. A confirmed payment of 10,000 leaves 13,625 due. The PDF, invoice list, client view, and Finance must all show the same result.

### Acceptance Checks

- [ ] **L590**: Check zero-decimal and fractional-price cases using each enabled currency's approved precision; check discounts, inclusive tax, and rounding boundaries.

- [ ] **L592**: Issue the same draft twice simultaneously and confirm one invoice number and one set of the accounting effects required by the approved policy. Verify that an unearned-service invoice does not become earned revenue prematurely.

- [ ] **L595**: Change the customer's address and the active template; confirm that the issued PDF retains its original snapshot.

- [ ] **L597**: Apply two payments, reverse an incorrectly allocated payment, issue a partial credit, and verify the resulting balance without losing the history. Attempt to void a partly paid invoice and to mark a written-off debt Paid; both shortcuts must be prevented.

- [ ] **L600**: Try downloading another client's PDF, reusing an expired link, and using a staff account whose access was just revoked; all must be denied.

- [ ] **L602**: Confirm that PDF generation, preview, and invoice issue send no messages or payment requests automatically. Completion boundary The first complete version includes three templates, drafts, controlled issue, PDF download, manual confirmed receipts, credit notes, permissions, audit history, and Finance integration. Recurring billing, automatic payment collection, electronic tax submission, and bank transfers require their own reviewed integration requirements before activation.

## Feature 4: Enterprise Task Management

### Build Tasks

- [ ] **L630**: 4.01 Build project and task creation with useful validation. Require a title and ownership context. Allow unassigned backlog work, but clearly flag active work without an assignee. Warn when the due date precedes the start date. Separate a date-only deadline from an exact time deadline.

- [ ] **L633**: 4.02 Provide list, board, calendar, and My work views of the same records. Filters include assignee, project, status, priority, overdue, and due date. Sorting or moving a card changes the shared task only when the user has edit permission; saving a personal filter does not change other people's views.

- [ ] **L637**: 4.03 Define allowed status transitions. Completing review-required work needs the assigned reviewer or another explicitly authorized person. Rejection returns it with a reason. Completing a task must not quietly complete unfinished required subtasks or remove a blocker.

- [ ] **L640**: 4.04 Implement subtasks and checklists separately. Subtasks are independently assignable work; checklist items are lightweight completion steps. Make the chosen progress calculation visible and avoid counting both a parent task and all its subtasks as separate completed deliverables.

- [ ] **L643**: 4.05 Add dependencies and block detection. Show which task is waiting and what it waits for. Reject circular dependency chains. Warn when a planned start conflicts with an unfinished prerequisite. A dependency warning never changes dates or assignees without an explicit authorized action.

- [ ] **L646**: 4.06 Add due-date reminders and assignment notifications with deduplication and personal notification preferences. Reassigning a task notifies the new responsible person and records the change. Delivery failures appear in the notification log instead of being reported as successful.

- [ ] **L649**: 4.07 Support comments attached to a task, mentions, and attachments if enabled. These comments inherit the task's permission scope. A mention cannot grant access automatically. Keep internal comments separate from client-visible comments with an explicit visibility label. Do not build group chat.

- [ ] **L653**: 4.08 Record an activity history for assignment, dates, status, dependency, visibility, and attachment changes. Each entry identifies the actor, action, time, and relevant old and new value. Ordinary users cannot rewrite history. This operational history complements the separate security audit trail.

- [ ] **L656**: 4.09 Implement presence as an approximate availability indicator. Suggested defaults are a connection check every 30 seconds, Active recently after interaction within two minutes, Away after inactivity, and Offline after missed checks for two minutes. Show Unknown after service failure. These configurable defaults are not evidence of productivity or hours worked.

- [ ] **L660**: 4.10 Limit presence visibility to people with an operational need, explain what is collected, and support manual availability where useful. Do not collect keystrokes, screenshots, microphone activity, or hidden surveillance data. A browser left open or a dropped mobile connection must not become an employment performance conclusion.

- [ ] **L664**: 4.11 Add workload and progress summaries with defined denominators. Count active required deliverables consistently, exclude cancelled work, and disclose whether estimates or task counts determine progress. Display overdue and blocked work separately from completion percentage.

- [ ] **L667**: 4.12 Handle editing conflicts and deletion safely. If another person changes a task while a user edits it, compare versions and explain the conflict before overwriting the newer value. Archive completed projects. Restore accidentally archived items through an authorized action; enforce the retention policy for permanent deletion.

- [ ] **L671**: 4.13 Add recurring tasks only with clear recurrence rules, timezone, next occurrence, and a stable occurrence identity. A repeated background attempt must not create duplicate tasks. A paused project must not keep assigning new work silently.

### Acceptance Checks

- [ ] **L675**: Assign a task, move it through review, reject it, revise it, and complete it; verify every action and notification.

- [ ] **L677**: Try to create a dependency loop and confirm it is rejected without corrupting existing relationships.

- [ ] **L678**: Open a client-visible task as a client and verify that internal comments, private attachments, and other projects stay unavailable.

- [ ] **L680**: Simulate two people editing the same due date and confirm that the later save cannot silently erase an intervening change.

- [ ] **L682**: Lose the presence connection and verify that the interface moves to Unknown or Offline without marking tasks late or staff absent.

- [ ] **L684**: Run a recurring-task job twice and confirm exactly one occurrence is created. Delivery boundary Release the complete core task lifecycle, history, permissions, due dates, dependencies, and honest presence indicators first. Advanced portfolio planning, custom automation rules, and capacity forecasting follow after basic workflows pass. No stage may substitute coloured cards for stored, working task records.

## Feature 5: Traffic Tracker

### Build Tasks

- [x] **L717**: TRF01 Create a measurement register. For every planned event, document its purpose, minimum fields, intended audience, lawful basis where needed, whether device storage or access occurs, retention period, and relevant provider. Reject events with no defined business purpose. Record the applicable regional policy and its approved version.

- [x] **L721**: TRF02 Use a conservative initial privacy mode. Keep nonessential analytics disabled until a valid choice permits them. A reviewed regional exception may enable a limited statistical mode, but must have its own documented conditions and objection controls. Necessary security processing follows its separately documented basis and notice. Consent to analytics does not authorize advertising, fingerprinting, or unrelated staff monitoring.

- [ ] **L726**: TRF03 Build usable privacy controls. Offer clear choices without preselected optional tracking or pressure. Make rejection and later withdrawal straightforward. Record purpose, decision, policy version, and timestamp without storing unnecessary personal details. Test that declined categories really stop collection and third-party loading. A user's silence or continued browsing is not recorded as permission.

- [x] **L731**: TRF04 Define the event fields. Use event identifier, event type, event time, received time, normalized page path, approved source category, broad device category, consent or exception mode, and project or website identifier. Exclude passwords, form answers, document text, invoice contents, search phrases that expose personal data, and unnecessary full addresses from events. Strip query parameters that might contain reset tokens, email addresses, or private record identifiers.

- [ ] **L737**: TRF05 Control IP and device collection. Restrict full IP access to authorized security staff when necessary for security purposes, and log access. Show masked values in ordinary screens. Prefer coarse device classes such as Mobile, Desktop, or Tablet. Disable device fingerprinting, cross-site identity matching, session replay, and precise location collection by default. Country or region estimates, if enabled, must be labeled approximate and used only under the approved policy.

- [ ] **L742**: TRF06 Publish metric definitions. A page view is an accepted page-view event after duplicate and bot handling. A session groups eligible activity using a proposed 30-minute inactivity window. A unique visitor means a distinguishable eligible identifier within the selected period, not a verified person. Without permission or a suitable measurement method, show the metric as Unavailable rather than manufacturing a persistent identity. Define recent activity as eligible activity within a proposed five-minute window.

- [ ] **L748**: TRF07 Make ingestion resilient. Deduplicate retried events with their event identifiers. Validate timestamps, sizes, event names, and site ownership. Prevent a public tracking endpoint from accepting forged events for unrelated websites. Rate-limit abusive submissions and quarantine suspicious spikes. Record event processing failures so that a quiet graph is not mistaken for zero real traffic.

- [ ] **L753**: TRF08 Handle bots transparently. Separate known automated traffic where reliable evidence exists, permit internal-traffic exclusions, and show whether figures include or exclude these categories. Keep an Uncertain classification. Do not identify every fast visitor as a bot, and do not use analytics classification alone to ban an account. Security interventions belong in the login and abuse-control policies.

- [ ] **L758**: TRF09 Build the minute-refresh view. Refresh visible dashboards every 60 seconds without overlapping requests. Pause unnecessary refresh when the page is hidden and refresh on return. Show the reporting timezone, selected interval, last successful update, event delay, and filter state. Retain the previous figures with a Stale label when refresh fails; never replace them with false zeros. A manual refresh should respect the same limits.

- [ ] **L763**: TRF10 Provide useful breakdowns. Include traffic over time, top public pages, approved referral categories, device categories, and defined conversion counts. Keep staff and private workspace activity outside public marketing analytics. Apply project permissions to charts, exports, and detailed views. Mask small groups or restrict drill-down where the results could reveal an individual's behavior.

- [ ] **L768**: TRF11 Implement retention and rights workflows. Proposed starting settings are 30 days for consent-based event detail and 13 months for suitably aggregated trend data, subject to documented necessity and applicable law. Security IP logs have a separate proposed 30-day schedule. An approved statistical exception may require much earlier aggregation and disposal of individual-level records; do not apply the consent-mode retention automatically. Provide deletion and access-request handling where relevant, and maintain a record of fulfilled requests without copying the deleted data back into the audit log.

### Acceptance Checks

- [ ] **L776**: Load a fresh browser with optional tracking declined. Confirm no optional tracker, identifier, or event is created, including during redirects and error pages.

- [ ] **L778**: Grant analytics permission, send repeated copies of one event, and confirm one accepted event. Withdraw permission and confirm future optional collection stops.

- [ ] **L780**: Inspect an invoice page, password-reset link, and form submission. Confirm their private contents and sensitive address parameters do not enter analytics.

- [ ] **L782**: Disconnect the data source for three minutes. Confirm the dashboard shows stale information and its last update instead of fabricated live activity.

- [ ] **L784**: Change the reporting timezone and cross a midnight boundary. Confirm dates, comparison intervals, and totals remain consistent.

- [ ] **L786**: Verify scheduled deletion, access restrictions, and exports using a real test dataset; changing a retention setting alone does not prove old data was removed. Completion boundary The first version provides transparent aggregate traffic reporting, a tested privacy choice, minimum necessary event collection, defined visitor estimates, and restricted security logs. Advertising attribution across sites, fingerprinting, and individual behavior replay are outside this specification. The launch record must state the operator, target jurisdictions, providers, applicable notices, and approved measurement policy.

## Feature 6: Form Builder

### Build Tasks

- [ ] **L815**: 6.01 Support short answer, long answer, single-choice multiple choice, multiple selections, dropdown, number, email, and date fields. Add clear labels, instructions, required indicators, and readable error messages. File upload is a separately enabled feature with its own access, size, scanning, and retention rules.

- [ ] **L819**: 6.02 Provide add, duplicate, reorder, remove, and preview actions. Use stable question and option identifiers so moving a question or renaming a choice does not scramble existing answers. Copying a form produces new identifiers and does not expose the original responses.

- [ ] **L822**: 6.03 Implement field validation on submission as well as in the interface. Configure text length, number ranges, choice limits, and permitted date ranges. Ignore answers for questions that should not have been shown under the accepted form version. Explain validation errors beside the affected fields without discarding other answers.

- [ ] **L826**: 6.04 Include simple conditional questions in the required first release. For example, choosing Other reveals a written-answer field. Preview every supported path and reject contradictory or circular rules. Define whether changing an earlier answer clears an answer to a newly hidden question; recommended behaviour is to clear it before submission and warn when that affects entered data. Multi-step branching with combined conditions is a later enhancement.

- [ ] **L831**: 6.05 Add Draft, Scheduled, Open, Paused, Closed, and Archived states. Store one unambiguous instant for each scheduled boundary and display the creator's chosen timezone. Accept submissions when the receiving service confirms the current time is at or after opening and before closing. A form loaded earlier does not bypass its closing time.

- [ ] **L835**: 6.06 Let creators choose public, signed-in, invited, or role-limited audiences. A difficult-to-guess link is not identity verification. Require the intended access check on the submission itself, not only when loading the form. Collect email or identity only when the form has a stated need for it.

- [ ] **L838**: 6.07 Define duplicate handling per form. Anonymous feedback may permit repeats; a registration may allow one accepted response per verified account. Do not treat a shared IP address as one person. A repeated click or retry of the same submission must return the existing receipt instead of adding a second response.

- [ ] **L842**: 6.08 Add proportionate abuse protection. Start with conservative per-form and per-session request limits, suspicious-pattern detection, hidden bot traps that do not disrupt accessibility, and an accessible challenge when needed. Treat exact thresholds as configurable. Avoid blocking every person at a school or office merely because they share a network.

- [ ] **L846**: 6.09 Save accepted responses durably before showing success. If the system cannot confirm storage, show an unresolved state with a safe retry. A unique submission identity ties retries to the same logical attempt. Enforce a response cap when accepting the record so simultaneous submissions cannot overshoot it unnoticed.

- [ ] **L850**: 6.10 Create or select the linked response sheet and explicitly confirm its access scope. Map each question identifier to a stable column. Keep a protected Raw responses tab and a separate working tab for notes, filters, or derived calculations. Restrict raw-data correction to an auditable correction process.

- [ ] **L854**: 6.11 Make sheet delivery retryable and visible. Record Pending, Synced, or Failed against each accepted response. Repeated delivery uses the response identifier to update or confirm the same row. Show unsynced counts and a repair action. Do not tell a responder to submit again solely because the sheet copy failed.

- [ ] **L858**: 6.12 Version published forms. A change in question meaning, options, validation, or consent text creates a new published version. Preserve how earlier answers were collected. When a sheet column is added, renamed, or retired, keep historical answers understandable instead of moving them into an unrelated column.

- [ ] **L862**: 6.13 Coordinate access and retention. Removing a staff member's access must revoke both form- response access and any linked sheet access granted through that relationship. Restrict export separately. Record deletion requests and apply them to originals, derived copies, and future exports subject to the approved retention rules.

### Acceptance Checks

- [ ] **L867**: Submit once while the sheet service is unavailable; confirm one accepted response, a pending delivery, and exactly one eventual sheet row.

- [ ] **L869**: Double-click Submit and retry after a timeout; confirm the same receipt and no duplicate response.

- [ ] **L870**: Test immediately before opening, at opening, just before closing, and at closing using the chosen timezone.

- [ ] **L872**: Rename and reorder questions after collecting responses; confirm historical answers retain the original meaning.

- [ ] **L874**: Select an option that reveals a required follow-up field, then change the option to hide it. Verify displayed questions, cleared hidden answers, and submission validation agree.

- [ ] **L876**: Remove a collaborator and verify that both form responses and the linked response sheet become inaccessible.

- [ ] **L878**: Attempt to exceed the final available response slot from two devices; enforce the selected limit consistently. Delivery boundary The initial release includes the requested question types, simple conditional visibility, scheduling, permissions, reliable response storage, linked-sheet delivery, and export. Advanced multi-step branching, payment collection, file uploads, and external integrations are separate enhancements and must not be represented as available before their own safeguards and tests pass.

## Feature 7: Sheets

### Build Tasks

- [ ] **L934**: 7.01 Build the workbook and tab lifecycle. Support create, rename, duplicate, move, archive, restore, and authorized permanent deletion. Show an ownership-transfer path before disabling an owner. Copying a workbook must make sharing choices explicit and must not expose restricted linked data.

- [ ] **L937**: 7.02 Implement reliable grid basics. Include cell selection, keyboard navigation, copy and paste, undo and redo, row and column insertion, resizing, freezing headings, and find and replace. Support large datasets with smooth navigation and clearly stated limits. Reject an operation that exceeds a limit before partially applying it.

- [ ] **L941**: 7.03 Separate stored values from display formatting. Preserve leading zeros in identifiers, exact monetary precision, and the distinction between empty and zero. Show dates using the workbook's locale and timezone rules. Do not silently reinterpret an ambiguous date during import.

- [ ] **L944**: 7.04 Define the initial formula catalogue. Include arithmetic, parentheses, relative and absolute cell references, SUM, AVERAGE, MIN, MAX, COUNT, COUNTA, IF, SUMIF, and COUNTIF. Publish the supported syntax and numeric limits. An unsupported function displays a clear error instead of returning a plausible but incorrect number.

- [ ] **L948**: 7.05 Implement formula recalculation and errors. Recalculate affected results after edits, row changes, and pasted ranges. Explain division by zero, missing references, incompatible types, and circular references. Limit calculation size and time so one expensive workbook cannot stop other workbooks from responding.

- [ ] **L952**: 7.06 Treat imported or submitted text as data. A form answer starting with an equals sign must remain text unless an authorized editor explicitly converts it to a permitted formula. Do not enable imported macros, executable content, external data calls, or hidden network requests.

- [ ] **L955**: 7.07 Provide sorting, filters, validation, and conditional formatting. Sorting a table moves whole related rows together. Personal filter views do not reorder another person's shared work. Validate dropdown and range rules on every accepted edit, including bulk paste and imports.

- [ ] **L958**: 7.08 Enforce workbook access before returning contents. Use File Owner, Editor, Commenter where supported, and Viewer roles, refined by the staff-permission system. File Owner means responsibility for that workbook; it grants no God Settings or platform-owner powers. Protected ranges prevent specified edits; hidden tabs and protected cells do not keep data secret. Put confidential datasets in separately permissioned workbooks or genuinely isolated records. [WRK6]

- [ ] **L963**: 7.09 Choose an honest collaboration model. The baseline release may use one active editor with an expiring editing lease while others view. Show who holds the lease and what happens after connection loss. A stale editor's delayed changes must be rejected or offered as a recoverable copy. Do not claim simultaneous editing until shared changes and conflicts are actually handled.

- [ ] **L967**: 7.10 Later collaboration enhancement. Before enabling simultaneous editing, preserve edits to different cells and detect competing changes to the same cell or structure. Show the conflicting versions and responsible users. Never silently discard a collaborator's data. Maintain an acknowledged version and make reconnection compare local changes with the current workbook before applying them. Mark this task Deferred when the approved first release uses controlled single-editor access; do not mark it Passed without executing its collaboration checks. [WRK8]

- [ ] **L973**: 7.11 Add version history with actor, timestamp, and a useful change summary. Let an authorized editor name important versions and restore an earlier version as a new current revision. Keep the intervening history available under the retention policy. Recovery must not roll back current access restrictions.

- [ ] **L977**: 7.12 Build safe import and export with a preview. Importers report unsupported features, invalid rows, and changed formats before committing. Export only data the requester may access. Prefer a typed spreadsheet export that stores untrusted values as text; treat CSV as a separate format with documented spreadsheet-program compatibility checks.

- [ ] **L981**: 7.13 Test formula injection in exported data. OWASP warns that CSV cells can become executable formulas and that common escaping can fail after a save-and-reopen cycle. Verify dangerous leading characters, separators, quotes, and relevant locale variants against supported spreadsheet applications. Do not call an export safe just because every field has quotation marks. [WRK9]

### Acceptance Checks

- [ ] **L986**: Verify ordinary calculations, blank cells, zero values, text identifiers, relative references, and row insertion against independently calculated examples.

- [ ] **L988**: Import an ambiguous date and confirm the user must choose an interpretation before values change.

- [ ] **L989**: Try to read a private workbook through search, exports, direct links, and linked formulas; all paths must enforce the same access scope.

- [ ] **L991**: Interrupt saving, edit from another session, and reconnect; preserve or clearly surface conflicting work.

- [ ] **L993**: Attempt to edit a protected range, then verify that protection never claims to hide readable content.

- [ ] **L994**: Export hostile form text and test initial opening and subsequent save-and-reopen behaviour without evaluating it as a formula.

- [ ] **L996**: Test each pilot capacity at its limit and one unit beyond it. Confirm that combined limits apply across all tabs and an oversized operation leaves existing data intact. Delivery boundary Core grid editing, scoped formulas, filters, protected editing, history, linked form responses, safe exports, and the defined pilot limits are required. Two-person acceptance checks in the controlled first release verify that only the current editor can save and that a stale editor cannot overwrite newer work. They do not require simultaneous coediting. Pivot tables, advanced charts, complex import fidelity, and simultaneous editing are explicitly staged enhancements; their deferral does not waive any core acceptance condition. List unsupported features openly in the interface and handover documentation.

## Feature 8: Documents

### Build Tasks

- [ ] **L1038**: 8.01 Create the document library and lifecycle. Support folders, project links, rename, duplicate, archive, restore, and authorized permanent deletion. Provide a meaningful empty state and search restricted to permitted documents. A copied document receives its own identity and explicit sharing settings.

- [ ] **L1042**: 8.02 Build the essential editing tools. Include paragraphs, headings, bold, italic, lists, indentation, links, simple tables, page breaks, find and replace, word count, and undo and redo. Preserve document structure instead of simulating headings with enlarged text. Provide a keyboard- accessible toolbar and clear labels.

- [ ] **L1046**: 8.03 Separate editing appearance from output appearance. The application stays dark as requested. An export or print preview can show the chosen document page style clearly, with a standard white- page option for readable business files. Do not accidentally export dark application controls as part of the document.

- [ ] **L1050**: 8.04 Add an acknowledged autosave process. After an accepted change, show Saving until the current version is stored, then Saved with its time. A suggested starting target is to begin saving within two seconds after the user pauses typing. This is a configurable responsiveness target, not a guarantee under every network condition.

- [ ] **L1054**: 8.05 Handle connection loss deliberately. Show Offline or Unable to save immediately when detected. If local recovery is supported, explain that the copy has not yet reached the shared document and clear recovery data under the session and retention policy. Do not leave sensitive drafts on a shared device without a defined policy.

- [ ] **L1058**: 8.06 Choose and disclose the editing model. A first release can use one active editor with a visible lock and viewer access for others. Before enabling simultaneous editing, prove that concurrent insertions, deletions, formatting, comments, and reconnection preserve the intended document. A stale browser must not overwrite a more recent shared version.

- [ ] **L1062**: 8.07 Add contextual comments and mentions. Anchor comments to a text range or section and preserve their meaning when nearby content changes. Resolve and reopen threads with history. If the referenced text disappears, move the comment to a clearly identified detached state rather than attaching it to unrelated text. Group chat remains excluded.

- [ ] **L1066**: 8.08 Support a review workflow. Distinguish Draft, In review, Approved, and Archived. A reviewer can approve a specified version or return it with comments. Later edits create a new draft or visibly invalidate approval; they must not silently change the previously approved deliverable.

- [ ] **L1069**: 8.09 Later suggestion-mode enhancement. A commenter may propose a change only if granted that ability. Authorized editors accept or reject suggestions. Show which wording is currently accepted and which is proposed. Exports must explicitly choose accepted content or a review copy with tracked proposals. Mark this task Deferred when the approved first release uses contextual comments and ordinary review; never advertise suggestion mode or mark its tests Passed before implementation.

- [ ] **L1075**: 8.10 Preserve version history and named milestones. Show actor and time and allow authorized restoration as a new current version. Keep enough context to identify what is being restored. Restoring content must not restore revoked sharing links, departed staff permissions, or obsolete approval status. [WRK7]

- [ ] **L1079**: 8.11 Enforce sharing consistently. Viewer, Commenter, Editor, and File Owner rights apply to direct links, previews, searches, comments, attachments, versions, and exports. File Owner controls that document within assigned permissions; it is separate from the designated platform owner who may enter God Settings. Public sharing is off by default. A share link needs an explicit access scope and optional expiry; revocation must invalidate subsequent use.

- [ ] **L1084**: 8.12 Import pasted and uploaded content safely. Strip active or executable content and disallowed embedded elements. Warn about unsupported formatting instead of silently destroying it. Do not fetch arbitrary remote resources just because they appear inside imported content. Keep import errors separate from the original document so failed conversion is recoverable.

- [ ] **L1088**: 8.13 Create reliable downloadable files. Support PDF for fixed layout and an editable document format after compatibility checks. Show an export preview with page size, margins, headings, tables, and page breaks. Take exports from one confirmed version so the output cannot mix content from before and after a concurrent edit.

- [ ] **L1092**: 8.14 Log sensitive actions. Record sharing changes, export, ownership transfer, deletion, restoration, and approval. Keep document content out of general diagnostic logs. Add a clear handover path when a staff account is suspended so authorized work is retained without retaining the person's access.

### Acceptance Checks

- [ ] **L1097**: Write, format, close, and reopen a document; compare the acknowledged version with the restored content.

- [ ] **L1099**: Disconnect during editing and reconnect after another authorized edit; verify that no work disappears without an explicit conflict decision.

- [ ] **L1101**: Revoke an editor while their document is open; reject later saves and remove continued access to protected content.

- [ ] **L1103**: Approve a version, change the wording, and confirm the new draft cannot masquerade as the approved version.

- [ ] **L1105**: Delete the text anchoring a comment and confirm the comment is retained in a meaningful detached state.

- [ ] **L1107**: Export a multi-page document with a table and long headings; inspect every page for clipping, missing content, and unexpected dark backgrounds.

- [ ] **L1109**: Test a 50,000-word document and a representative 100-page export, then exceed each limit separately. Confirm that warnings or rejected additions preserve the user's existing content and no export silently drops pages. Delivery boundary Core document editing, acknowledged autosave, controlled sharing, contextual comments, ordinary review, version history, recoverable conflicts, verified PDF export, and the defined pilot limits are required. Two-person checks in the controlled first release test editing exclusion, lock expiry, handover, and stale-save rejection. Simultaneous editing, advanced layout fidelity, and suggestion mode are explicitly staged enhancements whose deferral does not waive a core acceptance condition. Advertise them only after their own checks pass. A working text box with decorative toolbar buttons does not satisfy this module.

## Feature 9: Staff and Role Management

### Build Tasks

- [ ] **L1186**: 9.1 Create the directory, invitation flow, role catalogue, access-review screen and activity history. Make filters available for role, account state, team and pending review.

- [ ] **L1188**: 9.2 Define each protected action before building its screen. Include background work such as scheduled exports, generated invoice files, saved reports and search results, not just page loading.

- [ ] **L1190**: 9.3 Implement named scopes. For a client, the default is their own approved business records. For staff, it is assigned work unless a broader duty has been granted. Private files remain private when their identifier is guessed or copied. [SEC3]

- [ ] **L1193**: 9.4 Make invitations single-use and time-limited, with a proposed seven-day validity. Show the inviter, destination and planned role before sending. Revoke the previous invitation when it is replaced. The recipient must verify the intended address before accepting.

- [ ] **L1196**: 9.5 Give the super admin an access preview before applying role changes. Show newly accessible sections, newly possible exports, changed approval power and any sensitive records affected. Require a reason for privilege increases.

- [ ] **L1199**: 9.6 Check the grantor's authority before every grant. A team manager may assign only preapproved roles within their team. They cannot create a broader role, grant ownership, alter their own ceiling or use another workflow to obtain the same result.

- [ ] **L1202**: 9.7 Make explicit denial and object ownership rules resolve consistently. Define how multiple roles combine, show the resulting permissions and prevent ambiguous mixtures that accidentally grant financial approval or system ownership.

- [ ] **L1205**: 9.8 Support temporary access with a service-enforced expiry. Notify the access owner before expiry, but do not silently renew it. A scheduled job must check current authority at execution time as well as when it was scheduled.

- [ ] **L1208**: 9.9 Apply revoked permissions to the next protected request, including existing sessions, live collaboration connections and downloads not yet authorized. Stop accepting new work under the old permission. For an operation already committed, retain its audit trail and evaluate whether a separate corrective action is required.

- [ ] **L1212**: 9.10 Provide a safe suspension workflow: end sessions, revoke active invitations and integrations owned solely by the account where appropriate, stop pending privileged jobs and transfer ownership of work to an authorized successor. Do not erase financial evidence or completed work simply because a staff account is disabled.

- [ ] **L1216**: 9.11 Record invitation changes, role grants, denied sensitive actions, suspensions and access- review outcomes with actor, target, time, reason and result. Show readable before-and-after permissions. Redact secrets and restrict who can read this history. [SEC7]

- [ ] **L1219**: 9.12 Schedule a proposed quarterly access review, with immediate review on a role change, departure or suspected compromise. The review owner confirms actual business need, removes unused permissions and signs off unresolved exceptions. Workflow example A super admin creates a Campaign coordinator role with permission to manage assigned tasks, edit selected client briefs and view the related invoice status. The role cannot issue invoices, view all finance reports or change staff permissions. The super admin invites the staff member, previews the access and applies a 30-day temporary scope if appropriate. The staff member accepts and completes the required security setup. When reassigned, their previous client access ends immediately while the original work history remains attributed to them.

### Acceptance Checks

- [ ] **L1230**: A staff member cannot read another team's restricted sheet by changing a record identifier.

- [ ] **L1231**: Search, previews, notifications, exports and file links obey the same access rules as the full page.

- [ ] **L1232**: A role editor cannot promote themselves or grant a permission they are not entitled to delegate.

- [ ] **L1233**: The effective-access preview matches actual behavior when multiple roles overlap.

- [ ] **L1234**: Revocation takes effect for a signed-in user without waiting for their next login.

- [ ] **L1235**: An expired temporary grant cannot authorize a pending export or scheduled action.

- [ ] **L1236**: Suspending a person preserves record ownership history and does not orphan essential work.

- [ ] **L1237**: The last valid owner cannot be removed without an accepted replacement and a tested recovery arrangement.

## Feature 10: Finance System

### Build Tasks

- [ ] **L1265**: FIN01 Establish the financial rules. Start with one legal entity unless multiple entities are explicitly required. Define the reporting currency and the approved categories for assets, liabilities, income, expenses, and equity. Document when an enforceable customer amount becomes a receivable and when revenue is earned. An amount billed for an unearned service may require deferred revenue, meaning a liability to supply that future service, rather than current revenue. Handle advances and tax timing under the approved policy. Neither issuing an invoice nor receiving money automatically proves the service has been earned.

- [ ] **L1272**: FIN02 Build the core screens. Include Overview, Transactions, Receipts, Expenses, Bills, Reconciliation, Reports, and Settings according to role permissions. Show outstanding customer amounts, supplier obligations, confirmed cash movement, unreviewed entries, and reconciliation gaps. Label every card's date range, currency, basis, and update time. A blank import or failed synchronization must not reset a balance to zero.

- [ ] **L1277**: FIN03 Keep balanced and traceable entries. Each posted financial event must balance in the approved accounting record and link to its source. Either the complete event is recorded or none of it is. Drafts do not affect posted reports. Prevent duplicate processing of an invoice, payment notification, imported statement line, or retry. Scope external identifiers by provider and account; distinguish repeated delivery of an event from a legitimately separate transaction with a similar human-readable reference. Never permit a user to fix a discrepancy by changing only a dashboard total.

- [ ] **L1284**: FIN04 Integrate invoices and receipts. Apply the approved issue policy once: where an issued invoice establishes a receivable, record that amount with its approved counterpart, including deferred revenue when appropriate. Keep billed amounts visible without labeling them earned automatically. Apply confirmed receipts against one or more invoices using explicit allocations. Track unapplied cash, deposits, overpayments, fees, and credits separately. A customer paying an existing receivable clears that receivable and increases cash; it does not record the same revenue again.

- [ ] **L1291**: FIN05 Add expense and supplier-bill workflows. Let staff submit date, supplier, category, amount, tax treatment, project, and supporting evidence. Use Draft, Submitted, Approved, Rejected, Posted, and Reversed where appropriate. Store an approved but unpaid bill as an obligation, not a cash payment. Do not classify asset purchases, loan repayments, or owner withdrawals automatically as ordinary operating expenses.

- [ ] **L1296**: FIN06 Separate approval duties. Give staff only the actions needed for their work. Configure an approval threshold and require independent approval for changes above it, refunds, and sensitive corrections. An approver should not approve their own high-value expense. A solo-owner exception must be explicit and logged. Never let an ordinary settings change turn staff into finance approvers.

- [ ] **L1300**: FIN07 Reconcile against evidence. Allow a statement import with a preview, column mapping, duplicate detection, account selection, and opening balance check. Match each statement line to a recorded transaction; support splits, bank fees, transfers, and timing differences. Flag unmatched or ambiguous items. Mark a period reconciled only after the statement closing balance and the adjusted book balance agree, or display the unresolved difference and reason.

- [ ] **L1305**: FIN08 Protect corrections and closed periods. Preserve posted records. Correct them with a linked reversal or adjustment, reason, approver, and new entry. Lock closed accounting periods. Reopening a period requires elevated approval and produces an audit event. Editing a supplier name must not silently rewrite the historical transaction's documented counterparty.

- [ ] **L1309**: FIN09 Make currency conversion explicit. Store the original amount and currency permanently. When conversion is enabled, preserve the rate, rate date, source, converted amount, and rounding result. Separate realized and unrealized differences according to the approved accounting policy. Never add BDT and USD into an unlabeled single total or silently treat a stablecoin as USD cash.

- [ ] **L1313**: FIN10 Deliver understandable reports. Provide income and expense detail, receivables aging, payables aging, account balances, reconciliation status, and a trial balance. Produce a profit view only from the approved recognition rules and all included costs. Provide a separate cash movement view. Show excluded accounts, incomplete periods, draft items, and unreconciled amounts where they affect interpretation.

- [ ] **L1318**: FIN11 Secure exports and evidence. Restrict transaction exports, bank details, receipts, and financial attachments independently from general dashboard access. Recheck permission when an export is downloaded, record the export event, and expire temporary download links. Keep private finance records out of public search, analytics, and ordinary staff notifications.

- [ ] **L1322**: FIN12 Keep external money movement separate. Recording a supplier payment or refund does not execute it. Any later bank, payment-provider, or accounting integration needs explicit connection scope, duplicate-event handling, approval rules, and a way to verify its outcome. Never display Sent, Refunded, or Settled until the corresponding external result is confirmed. Worked example showing profit and cash Use the invoice example from Section 3. Assume the service has been fully delivered, recognition is approved, the opening balances are zero, and there are no other transactions. The illustrative tax is not a real jurisdiction-specific rate. Event Debit Credit Issue the earned-service invoice Customer receivable 23,625 BDT Service revenue 22,500 BDT and tax payable 1,125 BDT Receive a confirmed partial payment Bank 10,000 BDT Customer receivable 10,000 BDT Pay an approved campaign expense Campaign expense 8,000 BDT Bank 8,000 BDT

### Acceptance Checks

- [ ] **L1353**: Replay one receipt ten times and confirm one receipt, one allocation, and one set of postings.

- [ ] **L1354**: Try to post unequal debits and credits, modify a locked period, and approve a restricted self- submitted expense; each must be prevented or follow its expressly approved exception.

- [ ] **L1356**: Import the same bank statement twice and verify duplicates are flagged without doubling the account balance.

- [ ] **L1358**: Test a partial payment, fee, refund, credit, overpayment, transfer, and reversal across month-end; trace every displayed total to its source.

- [ ] **L1360**: Reconcile the worked example and confirm the invoice, Finance, and dashboard totals agree while retaining their different meanings.

- [ ] **L1362**: Confirm that no ordinary Finance action initiates a real transfer, customer charge, message, or refund. The first complete release includes controlled records, manual evidence-backed receipts and payments, invoice integration, approvals, reconciliation, period locks, and dependable internal reporting. Payroll processing, tax filing, regulated financial services, automated banking, and advanced multi-entity consolidation require separate specifications.

## Feature 11: General Settings

### Build Tasks

- [ ] **L1394**: 11.01 Create the settings register. Give each setting an identifier, description, type, allowed values, default, scope, owner, change permission, and effective-time behavior. Include a safe fallback for missing values. Keep the register aligned with the controls actually shown to users.

- [ ] **L1397**: 11.02 Build read and edit states. Open settings with the current saved values. Allow clear editing, validation, Save, and Discard. Warn about unsaved work when navigating away. A successful save must show the saved value and update time.

- [ ] **L1400**: 11.03 Protect every change. Check the relevant permission when saving, even if the user reached the screen through a bookmarked link. Recheck permissions after a role changes. Record a redacted before-and-after value for important settings. [SEC3][SEC7]

- [ ] **L1403**: 11.04 Handle concurrent edits. If two administrators edit the same settings revision, prevent the later save from silently overwriting the earlier change. Show which values changed and let the second administrator reload or deliberately resolve the difference.

- [ ] **L1406**: 11.05 Apply regional rules consistently. Preview dates, amounts, and scheduled times before saving a timezone or format change. Show the business timezone next to form schedules and due- time cutoffs. Preserve original event instants. A display-format change must never transform 1,250 into 1.250 units or shift an issued invoice date.

- [ ] **L1410**: 11.06 Separate notification types. Provide in-app notices for assignments, overdue tasks, failed jobs, approvals, and relevant security events. Optional email notices require an approved sending configuration and recipient preferences. Keep critical account-security notices available where appropriate; do not bundle promotional consent with operational messages.

- [ ] **L1414**: 11.07 Make reminders predictable. Support timezone-aware quiet hours, configurable reminder intervals, and a daily digest option. Avoid sending duplicate reminders after retries. Confirm that a reassigned task stops notifying the previous assignee when they lose access. Notification previews must reveal no content the recipient cannot access.

- [ ] **L1418**: 11.08 Manage workflow defaults. Configure task priority labels, allowed statuses, default due-time behavior, default form confirmation text, and permitted file types. Validate changes against existing workflows. Removing a status that active tasks use requires a deliberate mapping to a replacement.

- [ ] **L1421**: 11.09 Version document defaults. Store template versions, default invoice terms, and approved footer text. New drafts can adopt an updated default. Existing drafts should offer an explicit refresh. Issued invoice content remains attached to its original approved version.

- [ ] **L1424**: 11.10 Create a privacy settings register. Record each category of data, its purpose, who can access it, its retention period, its deletion behavior, any applicable preservation requirement, and the responsible reviewer. Keep the visitor measurement policy in Feature 5 aligned with this register. Privacy wording must describe actual collection behavior. This screen prepares policy proposals; high-impact retention changes require approval and application through Feature 12.

- [ ] **L1429**: 11.11 Implement deletion safely. Show a preview of affected records when proposing a retention change. A shorter period and its cleanup job require the controlled approval in God Settings before application. Ordinary scheduled expiry continues under the already approved policy. Preserve valid retention holds and required financial records. Backup copies expire through their documented lifecycle; restoration must reapply deletion restrictions so removed data is not silently reintroduced.

- [ ] **L1434**: 11.12 Protect connections. For any approved external service, display connection purpose, account identity, permission scope, health, last successful sync, and Disconnect. Store secrets separately and show only masked references. Disconnecting must stop future activity and revoke credentials where supported, while clearly explaining what already-saved records remain.

- [ ] **L1438**: 11.13 Keep limits visible. Expose approved file-size, export, spreadsheet, document, and background-job limits as readable policies. A user-facing limit must match the enforced limit. Show how to resolve a legitimate request that exceeds it; do not silently truncate data.

- [ ] **L1441**: 11.14 Preview high-impact ordinary changes. Before altering a public form notice, tax label, numbering prefix, or default sharing policy, show the affected future behavior. Require confirmation proportional to the change. Avoid confirmations for harmless preferences such as table density.

- [ ] **L1444**: 11.15 Support rollback of safe settings. Show earlier revisions and allow authorized restoration where compatible with current records. Revalidate the older values before applying them. Record a rollback as a new revision; never erase the intervening history. Proposed initial settings Setting Proposed starting value Reason and control Organization timezone Asia/Dhaka Matches this deployment context; confirm before scheduling live forms Interface theme Dark only Required product design; keep system accessibility overrides usable Interface language English Initial content language; support translated labels later without changing record values External sharing Restricted by default Named recipient or approved form access must be deliberate General attachment size 10 MB per file Starting capacity policy; support larger files only with measured processing limits Temporary generated export 24 hour retention Reduce lingering copies; permit a fresh export if the user still has access Trash for ordinary editable records 30 days Proposed recovery window; financial and legally held records follow their own rules Ordinary in-app reminders Enabled for assigned work Personal preferences can reduce noncritical reminders Finance defaults Unconfigured until approved Currency, tax, and accounting decisions require deliberate business configuration

### Acceptance Checks

- [ ] **L1497**: A staff member without settings permission cannot change a value by bypassing the screen.

- [ ] **L1498**: Two administrators editing the same revision see a conflict instead of silently losing one person's changes.

- [ ] **L1500**: Changing the organization address updates future drafts while an already-issued PDF remains unchanged.

- [ ] **L1502**: A timezone change previews its effect on scheduled forms, reminders, and report boundaries before it takes effect.

- [ ] **L1504**: Disconnecting a service stops new work and displays any unfinished synchronization clearly.

- [ ] **L1505**: Shortening retention produces an accurate preview, preserves valid holds, and records the cleanup result.

- [ ] **L1507**: Dark mode remains usable with a keyboard, enlarged text, and supported high-contrast preferences. [WRK1]

## Feature 12: God Settings

### Build Tasks

- [ ] **L1533**: 12.1 Define the designated owner permission set and its named holders. Require verified ownership, mandatory multifactor authentication and a supported recovery method before the panel becomes available. Separate the ability to view operational health from the ability to change critical settings.

- [ ] **L1536**: 12.2 Require recent authentication for a sensitive change, with a proposed maximum age of five minutes. Ask for renewed proof again if the specific action, affected resources or new values change after approval. A remembered device is not a substitute for that proof.

- [ ] **L1539**: 12.3 Organize controls into Security policy, Ownership, Integrations, Availability, Data retention and Recovery. Every setting needs a purpose, permitted values, current value, proposed value, expected effect, owner and rollback instructions.

- [ ] **L1542**: 12.4 Set safe minimums that ordinary configuration cannot disable. For example, retain privileged multifactor authentication, per-record authorization, protected sessions and essential audit events. A policy change may adjust a reviewed rate-limit threshold; it may not turn the entire abuse-control system off.

- [ ] **L1546**: 12.5 Build a review screen before a high-impact change is applied. Show exactly which users, workflows, integrations or records are affected. Require a recorded reason and explicit confirmation. The service must apply only the reviewed version, preventing a later silent substitution.

- [ ] **L1549**: 12.6 Use two-person approval for especially consequential changes where two authorized owners exist, such as changing ownership or restoring production data. The proposer cannot approve their own request. For a sole-owner business, document a deliberately constrained recovery arrangement; do not imply a second approver exists or quietly bypass the requirement.

- [ ] **L1553**: 12.7 Protect integration secrets. Show only a masked identifier, purpose, permissions, owner, creation date, last use and rotation status. Supply replacement credentials through a protected input, validate the new connection and revoke the previous secret after the agreed transition. Never include secret values in change history or exports.

- [ ] **L1557**: 12.8 Provide scoped maintenance controls. Describe which actions will pause, preserve accessible status information and offer a timed expiry where appropriate. Test that maintenance mode does not accidentally expose private records, bypass authorization or strand an owner without the intended recovery path.

- [ ] **L1561**: 12.9 Manage backups as a recovery capability, not as unrestricted data downloads. Maintain an approved recovery schedule and restoration procedure. A restore must identify the snapshot, expected recovery time, expected potential data loss, affected business areas and owner approval before execution.

- [ ] **L1565**: 12.10 Test restoration in an isolated environment before live use. Validate account permissions, file availability, task links, form responses, invoice numbering and finance balances. On a live restore, reconcile writes that occurred after the snapshot and prevent repeated external effects such as sending the same invoice twice.

- [ ] **L1569**: 12.11 Make retention changes explicit by data category. Show records approaching deletion, applicable holds, the proposed effective date and any backup implications. Never claim that ordinary deletion instantly removes all backups. The approved legal and privacy policy must govern what can be retained or deleted.

- [ ] **L1573**: 12.12 Handle owner succession as a staged transfer. The new owner accepts, verifies their account and demonstrates the required security methods before the old owner's access can be reduced. Block any operation that would leave the platform without a valid authorized owner.

- [ ] **L1576**: 12.13 Create an emergency recovery procedure with identity checks, documented reasons, alerts and a review afterward. Use pre-established recovery evidence and invalidate compromised access. Avoid hard-coded universal passwords, shared everyday owner accounts and recovery dependent only on a newly changed email address. [SEC6]

- [ ] **L1580**: 12.14 Record each sensitive attempt, approval, rejection, applied change and rollback. Restrict log access and detect missing or altered events. Owners may change approved retention through its controlled process, but cannot selectively erase evidence of their own actions. [SEC7] Change and failure handling Show the status of each high-impact operation: draft, awaiting approval, approved, applying, completed, failed or rolled back. A timeout is not proof that an operation failed; the interface must check its final status before offering a retry. Use an operation identifier so repeated clicks do not apply the same action twice. If a settings change fails halfway through, keep the last verified working configuration or enter a documented safe state. Display which part succeeded, what remains incomplete and which recovery action is available. A rollback must itself respect current permissions and leave evidence. Never erase the original event to make the rollback look as if nothing happened. Treat removal of an owner, rotation of a critical credential and deletion of business data as separate operations with separate reviews. Do not bundle them under a vague Save all button. Do not add an unrequested one-click platform wipe.

### Acceptance Checks

- [ ] **L1596**: An ordinary administrator cannot open or call a restricted God Settings operation directly.

- [ ] **L1597**: Fresh authentication is required for a sensitive action even when the existing session is still valid.

- [ ] **L1598**: Changing the proposed value after approval invalidates that approval.

- [ ] **L1599**: The last owner's access cannot be removed before a replacement is ready.

- [ ] **L1600**: Secret values never appear in page history, logs, error messages or generated reports.

- [ ] **L1601**: A failed change leaves a recoverable configuration with an accurate status.

- [ ] **L1602**: A restored backup passes business-data and access checks, and does not duplicate invoices or payment records.

- [ ] **L1604**: Essential auditing continues through changes, recovery and owner actions; tampering generates an alert.

## Integration and Operating Requirements

### Cross-Feature Integration (INT01 - INT12)

- [ ] **L1608**: INT01 Staff onboarding. An authorized person invites a staff member with a reviewed role. The invitee verifies the intended address, completes required security setup, and sees only permitted dashboard widgets and records. Changing that person's role changes their next protected request everywhere, including open editors and pending exports.

- [ ] **L1612**: INT02 Form to sheet. Publishing a scheduled form creates or links the correct response sheet under an explicit permission policy. An accepted submission receives a stable identifier. A delayed sheet update is retried safely and creates exactly one row for that identifier. The form owner can compare accepted-response count with mirrored-row count and resolve a mismatch.

- [ ] **L1616**: INT03 Response to work. If a form is configured to create follow-up work, a valid accepted response creates one task with a link to the permitted response. Responses rejected or held for review by abuse controls do not trigger normal business automation. A retry cannot create a second task.

- [ ] **L1620**: INT04 Task to document. A task may link a brief or spreadsheet. Its assignee must receive only the access deliberately granted to that file. If the file is restricted, show an appropriate request-access state without leaking its confidential contents in the task preview.

- [ ] **L1623**: INT05 Invoice to finance. Issuing an invoice applies the approved accounting treatment once, including a receivable where appropriate; revenue recognition follows the earned-or-deferred policy. Recording a verified payment creates one receipt and its allocation. The invoice balance and finance report must derive from those same records. A PDF rendering retry must never issue a second invoice or create another payment.

- [ ] **L1628**: INT06 Credit and refund. A credit changes the approved receivable or revenue adjustment. A cash refund is a separate movement with its own authority and evidence. Linking the two must not count the same reduction twice. Reversals preserve the original record and reason.

- [ ] **L1631**: INT07 Settings to future records. An updated organization address, tax label, or template affects the intended future drafts. It leaves issued documents and historical financial facts intact. Keep the original configuration revision with records that need it.

- [ ] **L1634**: INT08 Analytics to dashboard. The dashboard displays the traffic tracker's defined metrics with the same filters, timezone, bot exclusions, and collection limitations. It must not label consented visitor estimates as the total population of all people who visited.

- [ ] **L1637**: INT09 Offboarding. Suspending a staff member revokes access and pending authority, transfers assigned responsibilities deliberately, preserves audit attribution, and updates presence to unavailable. Any externally shared links retain only their separately authorized audience.

- [ ] **L1640**: INT10 Deletion and recovery. Ordinary trash restoration, document revision restoration, financial reversal, and whole-system recovery are distinct actions. Their permissions and effects must stay distinct. Restoring a backup must not reactivate removed access or discarded personal data without reapplying current restrictions.

- [ ] **L1644**: INT11 Notifications. A notification is created from a confirmed business event and reaches only an authorized recipient. Repeated delivery attempts do not create repeated business actions. Links recheck access when opened.

- [ ] **L1647**: INT12 Common search. Search indexes, recent-item menus, suggestion lists, counts, and exports follow current permissions. Revoked content cannot remain discoverable through an old index entry or cached dashboard response. Shared file and export controls Treat every uploaded or imported file as untrusted. An allowed extension alone does not establish that its contents are safe. OWASP recommends several checks together, including actual type validation, size limits, controlled filenames, protected storage, and scanning where appropriate. Do not submit confidential files to a public scanning service without a reviewed data-sharing arrangement. [OPS1]

### Storage, Conversion, and Export Controls

- [ ] **L1655**: Permit only file types needed by the relevant workflow. Validate actual content and reject misleading extensions, unexpected active content, malformed files, and oversized expanded content.

- [ ] **L1657**: Store files privately under system-generated identifiers. A copied filename or guessed address must not provide access. Check both the requesting user and the linked business record before release.

- [ ] **L1659**: Quarantine unverified uploads. Show Processing, Available, Rejected, or Scan unavailable accurately. Do not distribute an unscanned file simply because a scanning service failed.

- [ ] **L1661**: Limit file size, number of files, total storage, processing time, and export concurrency. Enforce limits on the service as well as in the interface. Show the permitted size before upload.

- [ ] **L1663**: Restrict conversion and preview work so a hostile file cannot read unrelated data, fetch arbitrary network addresses, or exhaust system resources.

- [ ] **L1665**: Use controlled export records with requester, scope, status, creation time, expiry, and download audit. Check permission again before a queued export runs and when its output is retrieved.

- [ ] **L1667**: Remove expired temporary exports. Explain that the platform cannot recall an authorized copy already downloaded to another person's device; avoid misleading promises that disabling a button prevents all copying. Performance and capacity targets Agree and record the initial supported workload before launch. A proposed pilot envelope is 100 staff accounts, 50 simultaneously active users, 100,000 tasks or business records in the workspace, and five public form submissions per second sustained for ten minutes. The spreadsheet and document sections specify their own per-file limits. These are planning targets to test, not measured platform capabilities or promises of unlimited scale. At that envelope, target routine list, search, and save feedback within two seconds for 95 percent of operations on the agreed test device and network, excluding intentional security delays. Show a progress state for longer jobs. Queue large exports and report jobs rather than leaving the user with an unresponsive page. Report both response time and failures; a fast error is not a successful operation.

### Performance and Capacity Targets

- [ ] **L1680**: Paginate large lists and load only the necessary records. Retain stable sorting when records are added or changed.

- [ ] **L1682**: Cache only data that can be served safely to the current identity and scope. Clear or revalidate cached permission-sensitive data after a change.

- [ ] **L1684**: Keep one-minute traffic updates efficient. Avoid one costly full historical calculation for every viewer on every refresh.

- [ ] **L1686**: Monitor save failures, denied requests, suspicious login patterns, queue age, rejected uploads, PDF failures, payment mismatches, storage use, and backup age. Give each important alert an owner and a response action.

- [ ] **L1689**: Limit repeated retries and wait progressively longer between them. Identify exhausted jobs visibly so someone can repair their cause. Do not repeatedly charge, issue, notify, or duplicate records while retrying.

- [ ] **L1692**: Test realistic combinations of active editors, public forms, exports, and traffic refreshes. Record the first bottleneck and set limits that the tested deployment can sustain. Backup and incident preparation Maintain backups whose recovery credentials and deletion permissions are separated from ordinary application administration. Keep protected copies, test restoration, and protect those copies against unauthorized alteration. CISA recommends offline encrypted backups and regular restoration testing as part of ransomware preparation. [OPS2] Proposed business targets are no more than 15 minutes of lost committed record changes and restoration of the essential service within four hours after a major recoverable failure. Confirm whether those targets also cover uploaded files and generated documents; database recovery alone is insufficient. Demonstrate the targets in a rehearsal before presenting them as service commitments.

### Backup and Incident Preparation

- [ ] **L1703**: Document what is backed up, its schedule, retention, encryption, access, and location. Include records, private files, permission configurations, and the information needed to verify consistency.

- [ ] **L1705**: Alert when a scheduled backup is missing or cannot be verified. A job marked Complete is insufficient evidence without integrity checks.

- [ ] **L1707**: Restore into an isolated environment first. Verify counts, file access, invoice totals, ledger balance, form response links, and current deletion and access restrictions.

- [ ] **L1709**: Define an incident procedure: detect, assign an owner, contain the affected function, preserve appropriate evidence, assess impact, recover, and review the cause. Determine notification obligations from the actual incident and applicable law.

- [ ] **L1712**: Rehearse ordinary accidental deletion, lost owner access, compromised credentials, corrupted financial import, and failed deployment rollback. Capture actual recovery times and any data gap. Privacy and business policy before public release The platform needs policies that match its actual business, audience, and data use. Determine the operating entity, visitor markets, data hosting locations, external service providers, and whether children or regulated information are involved. Do not treat one country's rule as a universal website rule. The jurisdiction discussion in Feature 5 provides researched starting points and identifies decisions requiring current local review.

### Privacy, Legal, and Accessibility Policies

- [ ] **L1720**: Publish an accurate privacy notice covering data categories, purposes, legal grounds where applicable, recipients, international transfers, retention, rights, and the responsible contact.

- [ ] **L1722**: Keep necessary account-security processing separate from optional analytics and marketing. Record the applicable purpose and choice; prevent one category's permission from silently enabling another.

- [ ] **L1725**: Provide applicable access, correction, deletion, objection, and consent-withdrawal workflows. Verify identity proportionately and preserve lawful retention exceptions.

- [ ] **L1727**: Publish service terms appropriate to the actual offering, including account responsibilities, acceptable use, intellectual-property rights, support, cancellation or refund rules where relevant, and business contact information. Use qualified local review before relying on legal terms.

- [ ] **L1730**: Agree on personal-data responsibilities with any hosting, analytics, email, file-scanning, or payment provider. Document what leaves the platform and what happens when a connection is removed.

- [ ] **L1732**: Make staff presence and activity monitoring transparent, proportionate, and restricted to the stated operational purpose. Do not add hidden keystroke logging, screenshots, camera access, or precise location tracking.

- [ ] **L1735**: Review invoice content, tax handling, accounting treatment, and record retention for the actual legal entity. The numerical examples in this document are arithmetic examples, not determinations of tax liability.

- [ ] **L1738**: Test keyboard access, focus visibility, labelled controls, error instructions, text enlargement, and contrast in the actual dark interface. Use WCAG 2.2 AA as the accessibility acceptance target. [WRK1] Master prompt for the builder Use the complete specification above as the detailed requirements and the following instruction as the execution prompt. Keep the twelve feature names and order when reporting progress. Build a complete premium dark-mode-only enterprise administration platform using this document as the source of requirements. The result must be a functioning connected product with persistent records, enforced permissions, reliable saves, clear errors, and verified behavior. Complete the essential requirements for all twelve features. A screen that looks complete but does not perform its business action does not satisfy the requirement. Begin by inspecting the existing project, if one exists, and mapping the requested features to current functionality. Preserve working behavior and useful existing design. Identify missing requirements and broken connections. Create a numbered work checklist using the feature and task identifiers in this document. Implement the shared identity, organization ownership, permissions, file protection, audit records, and recovery foundation before building dependent features. Keep explanations and progress reports in plain English. Feature 1 Separate role logins. Create the administrator entry at /admin and distinct influencer, business partner, and client login experiences. Use verified identities and deliberate role membership. Require appropriate multifactor protection for privileged accounts. Implement account verification, invitation expiry, password recovery, session revocation, and the documented anti-abuse policies. Include the requested five-minute and ten-minute blocks using shared, atomic counters and service time. Preserve a legitimate recovery path and prevent a stranger from disabling an entire account through repeated unauthenticated failures. Feature 2 Enterprise dashboard. Build a coherent dark interface with role-appropriate navigation and accurate summaries. Show assignments, deadlines, relevant activity, invoice and finance summaries where permitted, and visitor analytics where permitted. Label filters, dates, and freshness. Every number must derive from saved records with the same definitions as its source module. Provide understandable loading, empty, failed, and stale states. Feature 3 Invoice system. Provide two or three selectable editable templates and support the owner's supplied layout when available. Let an authorized person enter business details, customer details, line items, discounts, approved taxes, payment terms, and notes, preview the result, and generate a PDF. Preserve issued invoices as versioned business records. Separate draft, issued, paid, partially paid, credited, and void behavior as defined in the detailed section. Use exact amounts and tested rounding. Generating a PDF must not automatically send it or record payment. Feature 4 Enterprise task management. Create projects, tasks, assignees, priorities, dates, dependencies, subtasks or checklists, status changes, contextual comments, and activity history within the agreed scope. Show useful list, board, calendar, and workload views. Make presence an approximate operational indicator with honest unknown and offline states. Keep progress and presence separate. Do not add standalone group chat. Feature 5 Traffic tracker. Show the defined visitor, unique-visitor, page, source, device, and activity metrics with a refresh every sixty seconds while the view is active. Minimize collection and apply the documented purpose, notice, choice, and retention controls. Keep security logs separate. Show measurement limitations, likely bot exclusions, last successful refresh, and failures. Do not expose raw personal data to ordinary dashboard viewers or invent precise location or identity from an address. Feature 6 Form builder. Support multiple-choice questions, written answers, required fields, validation, simple conditional visibility, question ordering, preview, publication, opening and closing times, and response management. Use the correct timezone and service time at the closing boundary. Preserve question identifiers and form versions. Accept a submission exactly once, persist it before confirming success, and mirror it into the correct response sheet through safe retries. Protect public forms from spam while allowing legitimate users to recover from errors. Feature 7 Sheets. Build a separate spreadsheet area with the documented cells, formatting, supported formulas, sorting, filtering, validation, imports, exports, version history, and access rules. Publish an honest function list and capacity limit. Protect imported text against unintended formula execution. Prevent silent data loss during concurrent editing and reconnection. A protected range controls editing; it is not a substitute for file-level confidentiality. Feature 8 Documents. Build a separate document editor with the specified text formatting, headings, lists, tables, links, contextual review, saving, version history, and exports. Show saving and saved states accurately. Preserve edits through supported failure and conflict scenarios. Enforce viewer, commenter, and editor rules and recheck them before exports. Offer the defined controlled editing behavior before enabling more advanced simultaneous editing that has not passed conflict tests. Feature 9 Staff and role management. Let the super admin create roles and manage staff permissions by section, action, and record or file scope. Include invitation, access preview, expiry, role change, suspension, offboarding, and review history. Prevent self-promotion and grants beyond the grantor's authority. Apply revocation to the next protected request throughout the product, including queued jobs and open sessions. Feature 10 Finance system. Connect invoices to receivables, verified receipts, allocations, expenses, adjustments, reconciliation, and reports. Preserve source references and approval history. Keep money invoiced, money received, revenue earned, and profit distinct. Maintain balanced financial records where the ledger is used. Handle partial payments, credits, reversals, overpayments, fees, and currencies using the detailed rules. Never mark a balance paid without the required evidence. Do not execute real transfers merely because a financial record was entered. Feature 11 General Settings. Create scoped organization, regional, notification, workflow, document- default, privacy, and connection settings. Validate values, handle concurrent edits, record changes, preview significant effects, and preserve historical issued records. Show clear ownership and permissions for each setting. Keep everyday preferences separate from high-impact owner controls. Feature 12 God Settings. Restrict the owner controls to approved designated owners with renewed authentication for sensitive actions. Include the defined security-policy controls, ownership succession, secret rotation, maintenance, retention oversight, and recovery. Use consequence previews, recorded reasons, and dual approval where required by the approved ownership arrangement. Preserve safe policy minimums and essential audit records. Provide no hidden bypass or unlogged superuser action. After implementing each feature, execute its acceptance checks and record results. Then run the integration scenarios across features. Test authorized and unauthorized identities, two concurrent sessions under the chosen editing model, simultaneous coediting if enabled, repeated requests, stale permissions, expired sessions, slow connections, unavailable services, oversized files, invalid imports, ambiguous currencies, time boundaries, and recovery from interrupted work. Use realistic sample records that are clearly separated from production data. Finish by following the final bug checking and fixing section. Maintain a defect list with reproduction steps, expected and actual behavior, severity, affected feature, owner, fix, and retest evidence. Fix blockers and high-severity defects, rerun the affected checks, and verify that the fix did not break connected features. Provide a completion report listing what was implemented, what was tested, any explicit deferred enhancements, and remaining limitations. Do not claim a feature works solely because its screen renders, and do not claim the entire platform is bug-free or legally compliant without the required evidence and review. Research sources The references below were checked on 1 December 2026. They support security principles, product interaction patterns, accessibility requirements, and jurisdiction-specific privacy context. Proposed numeric settings and implementation choices remain product decisions unless explicitly identified otherwise. [SEC1] NIST Special Publication 800 63B 4, Authentication and Authenticator Management. Current password, authenticator and rate-limiting guidance. Open official source [SEC2] OWASP Authentication Cheat Sheet. Generic responses, login throttling, lockout abuse, bot controls and risk signals. Open official source [SEC3] OWASP Authorization Cheat Sheet. Default denial, authorization on every request and appropriate scope. Open official source [SEC4] OWASP Session Management Cheat Sheet. Protected sessions, service-enforced expiry, session replacement and logout. Open official source [SEC5] OWASP Multifactor Authentication Cheat Sheet. Privileged authentication, passkeys, factor changes and secure recovery considerations. Open official source [SEC6] OWASP Forgot Password Cheat Sheet. Consistent responses, single-use recovery tokens and recovery after compromise. Open official source [SEC7] OWASP Logging Cheat Sheet. Meaningful event fields, exclusion of secrets, tamper protection and restricted audit access. Open official source [SEC8] OWASP Cross Site Request Forgery Prevention Cheat Sheet. Protection against unwanted browser- authenticated changes through tokens, origin checks and safe viewing requests. Open official source [SEC9] OWASP Cross Site Scripting Prevention Cheat Sheet. Safe display of ordinary text, rich-text sanitization and protection after content transformation. Open official source [WRK1] World Wide Web Consortium. Web Content Accessibility Guidelines 2.2. Accessibility criteria including text contrast, keyboard operation, focus, and controls. Open official source [WRK2] Asana Help Center. How to use project dashboards to track progress in Asana. Dashboard and work- reporting reference. Open official source [WRK3] Linear Docs. Issue properties. Status, priority, labels, relations, due dates, and optional estimate fields. Open official source [WRK4] Google Docs Editors Help. Choose where to save form responses. Linked response sheets, response destinations, unlinking, and distinct permission updates. Open official source [WRK5] Google Docs Editors Help. View and manage form responses. Response viewing, collection controls, closing, and exports. Open official source [WRK6] Google Docs Editors Help. Protect hide and edit sheets. Edit protection does not provide confidentiality. Open official source [WRK7] Google Docs Editors Help. Find what has changed in a file. Reviewing and restoring earlier versions. Open official source [WRK8] Microsoft Support. How to manage merge conflicts in Excel Cloud files. Conflict causes and recovery choices during shared editing. Open official source [WRK9] OWASP Foundation. CSV Injection. Spreadsheet formula injection and limitations of CSV escaping, including save-and-reopen behaviour. Open official source [FIN1] Stripe  -  How invoicing works. Invoice lifecycle and separation of drafts from finalized invoices. Open official source [FIN2] Stripe  -  Accept partial payments for invoices. Payment allocations, outstanding balances, and overpayment handling. Open official source [FIN3] Stripe  -  Issue credit notes. Credits reduce invoiced amounts without themselves constituting payment. Open official source [FIN4] UK Information Commissioner's Office  -  What are the exceptions. Current storage and access technology exceptions, including the conditional statistical-purpose exception. Open official source [FIN5] EUR-Lex  -  Regulation EU 2016 679. GDPR Recital 30 and Articles 4 and 5, including online identifiers, pseudonymisation, minimization, and storage limitation. Open official source [FIN6] Bangladesh Ministry of Law  -  Personal Data Protection Act 2026 section 1. Act 63 of 2026 and its phased commencement provision. Open official source [FIN7] Xero  -  Double entry bookkeeping what it is and how it works. Balanced accounting records and the accounting equation. Open official source [FIN8] Xero  -  Accounting transactions. Transaction recording and reconciliation concepts. Open official source [FIN9] IFRS Foundation  -  IAS 7 Statement of Cash Flows. Distinction between cash-flow reporting and profit- related adjustments. Open official source [FIN10] Bangladesh Government Press  -  Act 63 of 2026 official gazette. Official publication dated 10 April 2026; the second PDF page contains the commencement provision in section 1. Open official source [OPS1] OWASP File Upload Cheat Sheet. Layered validation, size limits, protected storage, and safe file processing. Open official source [OPS2] CISA and MS ISAC Ransomware Guide. Offline encrypted backups and recovery testing. Open official source

## Final Bug Checking and Fixing

### Test Environment Preparation

- [ ] **L1899**: Create a test workspace with one designated owner, a super admin, a restricted staff member, a finance user, an influencer, a business partner, and two unrelated clients. Give each a documented permission set. Use fictitious test data and recognizable test labels.

- [ ] **L1902**: Create records that belong to each client, plus deliberately restricted files and finance entries. Add invitations that are valid, expired, revoked, and already used. Include blocked login attempts and sessions that can expire during work.

- [ ] **L1905**: Prepare empty, ordinary, large, malformed, and boundary-case records. Include long names, multiple currencies, zero and negative values where relevant, duplicate source references, large tables, formula-like text, and non-English text.

- [ ] **L1908**: Define the expected result before running each test. Record whether the observed result is Pass, Fail, or Blocked, with evidence. An unrun or blocked test is not a pass.

### QA Verification Scenarios (QA01 - QA16)

- [ ] **L1911**: QA01 Access boundaries. Attempt every sensitive action as an authorized and unauthorized user. Try direct record addresses, search, previews, exports, pending jobs, and changed identifiers. Confirm no confidential information leaks through counts or error messages.

- [ ] **L1914**: QA02 Login and recovery. Verify the exact five- and ten-minute transitions, concurrent attempts, restart persistence, generic responses, independent recovery controls, and successful legitimate access after expiry. Test that blocked retries do not continuously extend a victim's deadline.

- [ ] **L1917**: QA03 Role changes. Revoke permissions while the person is signed in and editing. Confirm their next protected request is denied and private pending exports no longer run under old authority.

- [ ] **L1919**: QA04 Dashboard accuracy. Compare each displayed metric with its authoritative filtered records. Check timezones, empty periods, missing permissions, stale updates, and changed definitions. Confirm the absence of data is not represented as a fabricated zero.

- [ ] **L1922**: QA05 Invoice documents. Test every template with long names, many lines, page breaks, discounts, approved tax rules, partial payments, credits, and rounding. Confirm that the saved issued record and generated PDF agree exactly and old issued versions remain unchanged.

- [ ] **L1925**: QA06 Task behavior. Test assignment, reassignment, dependencies, overdue transitions, completion, reopening, reminders, and comments. Check that presence becomes unknown or offline after connection loss without implying the person's work stopped.

- [ ] **L1928**: QA07 Privacy and traffic. Test the configured regions and choice states. Confirm prohibited measurement never starts, withdrawal stops future optional collection, raw security data stays restricted, and the sixty-second refresh shows an honest freshness state.

- [ ] **L1931**: QA08 Form lifecycle. Submit before opening, at opening, just before closing, and at closing using the defined boundary. Test old open pages after schema changes, repeated submissions, abuse- detection outcomes, validation failures, and delayed response-sheet updates. Test quarantine review as well if that optional workflow is enabled.

- [ ] **L1935**: QA09 Sheet integrity. Verify the supported formulas, relative and absolute references, sorting, filters, imported data types, safe exports, protected edits, and two-person conflicts. Compare exported totals to saved values. Round-trip potentially dangerous text through the intended spreadsheet applications.

- [ ] **L1939**: QA10 Document integrity. Test formatting, save confirmation, version restore, role restrictions, concurrent edits, reconnecting after a lost connection, and PDF or document export. Confirm rejected changes are explained rather than silently lost.

- [ ] **L1942**: QA11 Financial integrity. Reconcile the worked example and additional partial-payment, overpayment, refund, fee, reversal, and multi-currency cases. Verify that repeating an event cannot duplicate money and that posted adjustments preserve the original evidence.

- [ ] **L1945**: QA12 Settings and ownership. Test concurrent setting changes, unsafe values, effect previews, secret masking, owner succession, and the inability to remove the final valid owner accidentally. Verify that maintenance and recovery cannot disable essential protections.

- [ ] **L1948**: QA13 File handling. Upload misleading types, malformed documents, oversize content, and rejected active content. Verify processing limits, quarantine behavior, private access, and safe failure when scanning or conversion is unavailable.

- [ ] **L1951**: QA14 Accessibility. Complete the main journeys using only a keyboard and with enlarged text. Check labels, focus, announcements, errors, contrast, table navigation, and accessible login challenges. Test the whole dark interface, not just the home screen.

- [ ] **L1954**: QA15 Reliability. Interrupt saves, delay background jobs, retry successful requests, exhaust a quota, and disconnect a service. Verify preserved work, actionable errors, correct job status, and no duplicate business effects.

- [ ] **L1957**: QA16 Recovery. Restore a tested backup into isolation and reconcile records and private files. Reapply current revocations and deletion restrictions. Measure data loss and recovery time against the approved targets.

### Defect Discipline and Sign-Off

- [ ] **L1965**: Reproduce each failure and record the smallest reliable set of steps.

- [ ] **L1966**: Identify the cause and all connected features that use the same behavior. Fix the shared cause where appropriate instead of hiding its visible symptom.

- [ ] **L1968**: Rerun the failed check with the original data and a meaningful variation. Test the linked workflow to catch regressions.

- [ ] **L1970**: Recheck permissions, persistence, financial arithmetic, and error handling after a fix that could affect them.

- [ ] **L1972**: Close a defect only when the retest passes and evidence is attached. If the environment prevents a test, mark it Blocked with the missing condition.

- [ ] **L1974**: Complete the final review with zero open blockers and zero open high-severity defects. Record any accepted lower-severity limitations explicitly; a required feature cannot be called complete while its acceptance condition remains unmet. Required completion report The builder must provide the final twelve-feature checklist, the executed acceptance results, the resolved and remaining defect list, the recovery rehearsal result, the permissions matrix, the approved operational defaults, and concise instructions for the owner to administer the platform. Include the settings register, sample revision history, and evidence from the settings permission, concurrency, and timezone-boundary checks. The report must state what has actually been verified, which enhancements are deferred, and what business or legal configuration must be completed before live use. Launch readiness means the stated requirements have evidence and the accepted risks are explicit. Continue monitoring after release, because passing a test set does not establish that future defects or attacks are impossible. Page 1 of 1
