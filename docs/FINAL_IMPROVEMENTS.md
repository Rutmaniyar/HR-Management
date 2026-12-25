# OpenHR improvements report

> **Oracle deployment update** · The Earthlink specification supersedes prior hosting constraints. Use [the Oracle and Coolify guide](DEPLOYMENT.md) for ARM64 deployment, scheduled jobs and image updates. Review [UTC migration](UTC.md) and [remote licensing](LICENSING.md). Shared hosting and ZIP instructions apply only to standalone installations.

**Whole application review · 22 December 2026 · Decision for the next release**

Keep the PHP application and its shared-hosting deployment. Start with three changes that directly affect employees. Protect account changes, make expiry reminders recoverable, and show accurate counts and approval stages. Then improve how quickly each role can complete daily work.

## Release priorities

| Order | Work and owner | Evidence to require |
|---|---|---|
| P0 · Before real records | Engineering and HR separate account identity from legal records. Operations verifies storage and audit protections. | An employee cannot change official details through account settings. Direct anonymous file access fails. Audit entries survive corrections. |
| P0 · Before payroll | Payroll and engineering reconcile payslips, review publication rights and rehearse a restore. | Known totals match, repeated publication has no effect and the approved recovery procedure works. |
| P1 · Next release | Engineering fixes reminder retries, capped totals, employee search and API pagination. Design corrects clock-in feedback and leave handoff. | A missed cron run recovers. Counts match source data. Staff understand who acts next. |
| P2 · After validation | Product tests motion and selected optional modules with representative users. | Ship improvements that reduce mistakes or effort without excluding keyboard or touch users. |

## What this decision preserves

Use PHP 8+, PDO, MySQL or MariaDB, server-rendered MVC, Bootstrap, vanilla JavaScript and cPanel cron. Deliver a complete ZIP for SiteGround or comparable hosting. No required Node build, Docker, permanent worker, paid identity platform or native app. Keep statutory calculations within the approved manual and configurable scope.

> **Evidence boundary** — This is a source and prototype review across 22 controllers, the module registry and supporting services. It does not certify a production installation. Suggested controls and test cases are proposals. The existing application remains unchanged.

## How to use the report

Pages 2–4 cover account security, core HR and optional modules. Page 5 covers the interface. Page 6 covers architecture and open source. Pages 7–8 map the specification to release tests and decisions.

---

# Account security and private records

**P0 · Protect every route that changes identity or reveals employee data.**

## Separate sign-in details from employment records

In `AuthController::updateProfile`, a single form updates the login email and linked employee work email and legal name. The handler checks login and CSRF. It does not verify the new mailbox or ask for a fresh credential before committing the changes.

1. Keep preferred display name editable. Send legal-name and work-email changes to the authorised HR workflow with a reason and history.
2. Require recent authentication for a login email change. Store a pending request with expiring single-use confirmations. For password-only accounts, verify both addresses. Provide an audited recovery process if the old mailbox is lost.
3. Invalidate outstanding reset links and other sessions on completion. Notify the previous address. Test cancellation, expiry and simultaneous claims on one email.

## Build on existing controls

| Area | Recommendation and acceptance test |
|---|---|
| Login and recovery | Keep password verification, rehashing, CSRF, session rotation and auth_version. The current limit combines email and IP. Add separate progressive limits and generic messages. Test password manager paste, long passphrases, recovery and reset replay. |
| Privileged roles | Pilot authenticator MFA with company admins, HR and payroll. Encrypt enrolment secrets, hash recovery codes and log factor replacement. Test recovery before enforcing. Pending MFA must grant no application access. |
| Role boundaries | DashboardController uses any of three broad permissions for all five company counts. Use the same self, team and company rules for totals, records, downloads and exports. Test all five roles, demotion and disabled modules. |
| Documents and branding | Preserve MIME and size checks and guarded downloads. Prefer private storage above the public root. If hosting prevents that, verify Apache protection through the actual delivery path. Only allow approved logo assets through BrandingController. |
| Audit history | ActivityLogger accepts old and new values. Allowlist fields and redact private details before logging. Check runtime database grants. Restrict updates and deletes, separate migrations and record exceptional redactions. Earlier migrations modified audit data. |

Reference for the proposed email and session controls — [OWASP Authentication Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html).

---

# Daily HR and payroll

**P0–P1 · Make the outcome and the person responsible clear at each step.**

| Workflow | Evidence and proposed improvement | Verify with sample records |
|---|---|---|
| People directory | EmployeeController::index fetches all matching employees ordered by name. Add role-scoped search, department and status filters, stable pagination and a clear empty state. | Use duplicate names, large teams and an unrelated manager. Preserve filters after editing. |
| Profile and self-service | The Resume panel currently shows Education. Map Employment to Work and Login and roles to Settings. Restore the required Resume scope alongside education, or agree a documented change. | Check all seven sections against FR-6. Hide restricted fields server-side. Verify self-service cannot change pay or roles. |
| Attendance | A row lock and duplicate-session checks already exist. During a simulated location wait the button stayed unchanged. Show “Checking location…”, “Saving…” and the recorded time after confirmation. | Test slow, denied, optional and unavailable location. Offer retry and an HR correction path with reason. Submit concurrently from two sessions. |
| Leave and sickness | Manual manager approval leads to pending_hr. The current server message is accurate. The earlier Today demo says approved prematurely. Use “Send to HR” at manager stage, with a separate final decision. | Test rejection, automated limits, year boundaries and duplicate decisions. Update balances once. Keep sickness details private. |
| Expenses and mileage | Preserve receipt validation. Show policy limits, amount calculations, reviewer and correction reason before resubmission. Preserve safe fields after an upload error. | Test rejected files, duplicate claims and manager versus finance approval. Confirm mileage rounding and receipt privacy. |
| Payroll and payslips | PayrollService locks a draft before publication. Its publication query omits created_by. Offer separate preparer and approver where staffing allows and explicitly log any approved single-operator policy. | Display employee count, gross, deductions, net, missing inputs and changes from last run. Test simultaneous publication and employee-only downloads. |
| Performance | Goals, deliverables, appraisals and one-to-ones have distinct actions. Put owner, deadline and next action together. Distinguish private preparation from shared notes. | Check who can read notes after a manager change. Confirm completed meetings cannot be completed twice. |

> **Release decision** — Add a review step where a mistake changes pay or official records. Keep common low-risk actions, such as viewing a payslip, direct.

---

# Remaining modules and oversight

**P1 · Prioritise missed work, inaccurate totals and privacy across optional features.**

## Two findings that can change a decision

**Expiry reminders.** NotificationService selects exact day offsets, inserts a reminder and then sends notifications. A later run skips an existing row. A missed day or partial mail failure can leave recipients without delivery. Store delivery status per document version, interval, recipient and channel. Catch up missed windows without sending every old reminder. Test a failed second recipient and two overlapping cron runs.

**Reporting.** ReportController counts a wellbeing list limited to 100 rows for the summary. With 101 matches, the displayed value cannot exceed 100. Count the full filtered result separately or label the preview limit. Explain the underlying attendance measures, restrict named exports and suppress identifying small groups. Do not treat flags as diagnoses.

| Module | Improvement and test |
|---|---|
| Notifications and documents | Let people filter unresolved tasks and navigate beyond 100 entries. Track acknowledgements against the exact company document version. A replacement should request fresh acknowledgement. |
| People operations | Connect onboarding, custom fields and return-to-work tasks to an owner and due date. Reassign unfinished work when a manager leaves. Validate field types and redact sensitive changes. |
| Rotas and project time | Show overlap, overnight shifts, rates and budget impact before swaps. Test two people accepting one swap and time entries across clock changes. |
| Recruitment | Candidate updates already guard duplicate employee emails. Provide a reviewed link to an existing employee and a repeat-safe onboarding handoff. Test retries without duplicate hires. |
| Learning | Distinguish self-reported progress from scored completion. Show missing assessments, next lesson and renewal date. Verify a required score cannot be skipped. |
| Engagement | Anonymous responses omit employee ID. Explain visibility before submission. Test that small cohorts, exports, timestamps and comments do not unintentionally identify respondents. |
| Safety | Put overdue checks, risks, incident follow-up and certification expiry in one owner queue. Verify reassignment and prevent repeat closure. |
| Right to Work | Keep protected manual evidence available with automation off. Show stale codes, retry cost and provider status before requeueing. Test timeout and restricted PDF access. |
| Settings and features | FeatureRegistry checks dependencies. Preview affected modules before saving and explain locked options. Verify disabled screens, direct routes and jobs agree. |

---

# Interface and accessibility

**P1 · Give each role an obvious next action and a reliable way to recover.**

## Home screens

- **Employee** — Replace “Employees 1” with today’s shift, confirmed clock state, leave status and latest payslip. On the sampled phone view five counters pushed notifications down.
- **Manager** — Show direct reports’ pending requests with dates, coverage and the next reviewer. Return to the same queue after a decision.
- **HR** — Separate overdue from upcoming expiries. Bring onboarding, corrections and unresolved evidence to the top.
- **Payroll** — Lead with period, readiness, exceptions and reconciliation. **Admin** — Show failed jobs, last successful backup, pending updates and configuration problems.

Keep the navy sidebar, system font and skip link. Use one primary action per task, right-align amounts and show status in words. Keep wide payroll comparisons in a labelled scrollable table. Put ordinary mobile records into short labelled rows. Preserve values and focus after form errors.

## Nine interaction decisions

| Priority | Where it fits | Rule for release |
|---|---|---|
| Adopt | Tab pill glide, origin-aware action menus, subtle toggle squash | Update semantic state immediately. Keep touch targets stationary and keyboard focus visible. Show unsaved changes for staged switches. |
| Conditional | Expanding mobile search, skeleton handoff, button-to-progress | Keep desktop search visible. Never delay ready content. Use actual progress or an honest busy label. |
| Pilot | Hold to confirm document deletion | Name the file and consequence. Allow ordinary confirmation, early release, Escape and pointer cancellation. Only offer undo where recovery exists. |
| Defer | Magnetic button and velocity tilt | Keep frequent and high-stakes controls still. Revisit tilt only for real scheduling drag operations with day buttons as an alternative. |

## Design references

The [shadcn dashboard](https://ui.shadcn.com/blocks) and [alert dialog](https://ui.shadcn.com/docs/components/alert-dialog) informed hierarchy and safe cancellation. [21st.dev’s directory example](https://21st.dev/@shadcnstore/components/datatable-1) informed search and pagination. Adapt those patterns to PHP partials. No external component code or paid templates are required.

> **Preview correction** — Emulated touch exposed the shift handle covering the selected day. The revised demo separates 44-pixel-high targets with an 8-pixel gap. Reduced motion retains text progress and removes the moving fill.

---

# Technology and operations

**Preserve low-cost hosting. Add a dependency only when it replaces real maintenance work.**

## Free open-source choices

| Tool | Use and cost boundary |
|---|---|
| Existing PHP, Bootstrap and native browser APIs | Reuse templates, standard forms, dialogs, CSS and pointer events. Keep current server validation. No additional UI runtime or build service. |
| [OTPHP](https://github.com/Spomky-Labs/otphp) · MIT | One-time passwords. The application must still handle enrolment, secure storage, recovery and support. |
| [PHPMailer](https://github.com/PHPMailer/PHPMailer) · LGPL-2.1 | Replace hand-written SMTP behind the existing Mailer interface. Test resets and attachments using a local mail sink. Mail delivery may cost money. |
| [Playwright](https://github.com/microsoft/playwright) and [axe-core](https://github.com/dequelabs/axe-core) | Development and CI only. Automate browsers and accessibility checks. Retain manual keyboard, touch and screen-reader checks. |

Pin supported versions and include production PHP dependencies and licence notices in the release ZIP. Check the installer, private vendor paths and updater compatibility. Test patched PHP 8.4 and 8.5 in staging before changing the supported minimum. See the [PHP support calendar](https://www.php.net/supported-versions.php).

## API and integrations

ApiController checks current administrator or settings rights, active status, token hash, revocation, expiry and scopes. IntegrationController permits blank expiry. Require expiry for new credentials, schedule rotation and verify resource permissions after role changes. Keep existing response names and 401/403 behaviour.

Employee responses stop at 500 and attendance and leave at 1,000. Add opt-in cursor pagination with stable ID tie-breakers. Test 501 employees and 1,001 dated records. Document errors and rate limits. Keep Xero and AI receipt processing disabled until provider access and data handling are approved.

## Hosting, performance and recovery

- Measure slow lists and dashboard queries on representative data before adding indexes. Stream bounded export batches while retaining CSV formula protection.
- Keep the service worker limited to static assets. Verify sign-out on shared phones. Never cache payslips or private HTML. Test Apache rules through SiteGround’s actual static delivery settings.
- Surface cron success, failure and backlog. Encrypt backups and protect keys separately. Restore a database, upload and payslip in isolation. Verify signed release manifests alongside checksums and rehearse rollback before upgrades.

---

# Specification coverage

**Traceability to docs/SPEC.md · Each line identifies what to preserve or verify.**

| Requirement | Source evidence and remaining acceptance work |
|---|---|
| FR-1 · NFR-6 | install/index.php checks requirements, imports schema and seeds, and checks the lock. Verify clean install, company, admin, SMTP and locked re-entry. |
| FR-2 · NFR-1, NFR-2 | Keep PHP MVC, PDO prepared statements, MySQL or MariaDB. Install the extracted package on shared hosting without Node or Docker. |
| FR-3 | Verify Company Admin, HR Manager, Payroll Officer, Manager/Supervisor and Employee with own, direct-report and unrelated records. |
| FR-4 | Auth and AuthController cover sign-in, logout, reset, password changes and profile. Test CSRF, idle expiry, session replacement and email changes. MFA is an additional recommendation. |
| FR-5 | Test employee creation, department, branch, designation, manager assignment, onboarding, job changes and status history. Verify role removal on exit. |
| FR-6 | Check Work, Resume, Personal, Payroll, Documents, Activity Log and Settings. The education-only view needs review. Preserve permission-based restrictions. |
| FR-7 | Test permitted profile edits, document uploads, attendance, leave, expenses, payslips, notifications and password changes as an employee. |
| FR-8 | Verify open-session prevention, clock-out, IP and user agent, location rules, late/early/missing flags, correction reasons and CSV. |
| FR-9 · NFR-3 | Verify protected storage, MIME and size limits, expiry metadata and permission checks before bytes are sent. Include receipts and evidence. |
| FR-10 | Exercise dashboard, email, configured intervals, cron catch-up, recipient scope and resolution. Verify a renewed document starts the correct cycle. |
| FR-11 | Prove immutability with actual runtime grants and correction events for employee, document, payroll, attendance, leave and expense changes. |
| FR-12 | Run leave, expense, performance, payroll, report and settings workflows on the target hosting configuration. Include rejected decisions and retries. |
| FR-13 | Manifest and service worker are present. Verify root and subdirectory paths, updates, offline behaviour and sign-out privacy. |
| NFR-4 | Inspect plans for large lists and enforce export bounds. Verify memory under realistic hosting limits and clear messaging for partial results. |
| NFR-5 | Exercise phone and desktop layouts, magnification, keyboard navigation, accessible labels, error focus and reduced motion on the actual application. |

> **Interpretation** — A source file establishes that a mechanism exists. Only a successful workflow against the release candidate establishes acceptance.

---

# Release checklist and evidence

**Run against an extracted release in an isolated staging environment with fictional data.**

| Gate | Pass condition |
|---|---|
| AC-1 | Installer lists each requirement with pass or fail. An unmet requirement provides a specific correction. |
| AC-2 | A clean database receives schema.sql and seeds.sql. Check expected tables and roles without demo data. |
| AC-3 | Complete setup, sign in as the new admin and verify the installer remains locked on a fresh request. |
| AC-4 | Two simultaneous clock-ins yield one open session. Clock-out permits the next clock-in. |
| AC-5 | Download an authorised document. Deny anonymous and unrelated users before streaming. Test direct static delivery separately. |
| AC-6 | Run expiry cron for a known interval. Check employee, HR/admin and manager notifications. Repeat the job and simulate one mail failure. |
| AC-7 | Create a pay period and salary assignments. Generate expected payslips, reconcile amounts and verify visibility only after publication. |

## What passed locally

PHP 8.2.12 passed seven checks in tests — public-url, export-service, security-smoke, a11y-static, design-system, architecture-static and backend-static. Several check source patterns. Live AC-1 through AC-7, restore, email, provider integrations and production access controls remain unverified.

Chromium exercised the nine sample interactions at desktop width and checked layout from 320 to 1280 pixels. At 360 pixels, emulated touch verified early release, movement away and cancellation preserve the sample draft. A completed hold, undo, confirmation cancellation and direct day selection worked. These checks exclude physical phones, Firefox, Safari and live HR records.

## How to decide what ships

Use the UX Heuristics findings to prioritise visible status and recovery. Following Lean UX, ask five managers to explain who approves leave next and five employees to handle failed clock-in. Require no mistaken final approvals or false clock-in success. These are proposed pilot criteria. Following Hooked UX, measure fewer missed checkouts and duplicate reminders. Avoid streaks or pressure to approve quickly.

Impeccable, Taste, Unslop and UI UX Pro Max informed hierarchy, copy and touch spacing. Ponytail and Engineering Advanced Skills informed dependency choices, API compatibility and browser verification. Modern Web Guidance informed native controls and motion fallbacks. The earlier scan covered 52 rules across 114 project files. Add first-admin password autofill hints and explicit server-rendered labels.

**Next decision** — Assign the P0 checks to named owners, attach staging evidence to each gate and retest after upgrades. Keep optional providers and unverified workflows off until their checks pass.
