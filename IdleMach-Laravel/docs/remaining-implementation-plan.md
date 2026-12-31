# IdleMach remaining implementation plan

Work on feature/idle-mach-recovery-and-remaining-work only. Preserve local changes, environment, SRS and private files. No payments. Commit, push and open a draft PR to Laravel_Development only after owner verification and approval. No merge.

For each phase inspect current behavior, implement, run focused tests then full regression, fix failures and record results and browser checks. Use isolated databases only.

- Initial verification complete. Fetched origin, HEAD b137b62 matches origin/Laravel_Development. Reviewed local recovery changes. SQLite baseline 464 tests, 3252 assertions passed.
- 2 Implemented. Validate and persist contact messages, limit spam and retries, notify admins, provide searchable paginated inbox and status management.
- 3 Implemented. Owner edits and explicit validated resubmission, rejection history, admin alerts and marketplace isolation.
- 4 Implemented. Approved Monday to Sunday, current week. Calculate scheduled, unavailable, booked and free hours and utilization per machine and owner in Asia/Kolkata. Merge overlaps and show empty states and charts.
- 5 Implemented. Approved 24 hours from creation for pending only, including existing. Schedule atomic expiration, release capacity, block late acceptance and notify both parties once.
- 6 Implemented. Approved confirmed only before start, owner approval, one open proposal without holding capacity. Validate and reprice proposed dates, preserve history, lock conflicting changes and notify both parties.
- 7 Implemented. Isolated MySQL concurrency tests for slot overlap, duplicate bookings, acceptance, cancellation, 24-hour expiration, reschedule proposal conflicts and machine-row lock rollback, with worker/PID/barrier evidence. Capacity totals, upload cleanup and approval/resubmission races are covered by SQLite functional tests and transaction/lock review rather than separate MySQL worker races.
- 8 Implemented. Audit public and role pages for navigation, forms, stale copy, styling, accessibility, responsiveness, empty/loading states and JS.
- 9 Reviewed and corrected. Review authentication, authorization, recovery, CSRF, escaping, parameter binding, assignment, throttling, private files, locking, sensitive data, queries and indexes. Add regressions.

## Evidence and browser checks
- 2 SQLite focused 2/35, full 466/3287 (tests/assertions), JS syntax passed. Submit on mobile and desktop, double click, check required fields and errors, follow admin alert, search, filter, paginate and mark read/resolved. Confirm other roles cannot access.
- 3 SQLite focused 1/8, full 467/3295. Reject, edit and resubmit as owner. Check pending visibility, history in admin review and repeat action denial.
- 4 SQLite focused 4/51, full 468/3298. Compare current IST week against active approved machine schedules and downtime. Verify empty state, free hours and utilization (booked / net hours).
- 5 SQLite focused 1/9, full 469/3307. Run scheduler every minute. Verify pending at 23h59, expire at 24h, late acceptance denied and one notification each after repeat runs.
- 6 SQLite focused 1/15, full 470/3322. Request a change as buyer, verify unchanged dates, test conflict and rejection, retry and approve. Check repriced estimate, history and alerts.
- 7 Disposable MySQL 8.4.3 loopback port 33307 using temporary copies of the test guard and XML pinned to that port. Database and user checks unchanged. Connection 1/6, initial functional 84/451, concurrency 17/434 passed. Instance and data removed. SQLite 470/3322. Browser check with two sessions competing for one slot, then verify alerts and attachments after failure.
- 8 Focused role/profile/enquiry 12/556, SQLite 471/3350. Headless Chrome with 53 test-rendered pages at 375 and 1440 px. Fixed owner schedule overflow and reran with no detected page overflow, duplicate IDs or uncaught JS errors. Removed sample account details, inactive form fields, simulated buyer/owner amounts and stale payment guidance. Check actual devices, keyboard focus, menus, form errors, animation and pagination manually.

- 9 Focused tests passed in overlapping runs of 29/225 and 35/231. Final SQLite 476/3403. Verify private file links with each role, blocked access, contact throttling and validation after an incorrect password.

## Final UI, functional and security polish

Confirmed during the final interactive browser and code audit, then corrected and regression-tested:

- Contact enquiry dropdown: global `.form-select` right padding was `0.5rem 0.75rem`, overriding Bootstrap's `2.25rem` and letting selected text overlap the chevron. Split `.form-control`/`.form-select` padding and added `.form-select.w-auto, .enquiry-status-select { min-width: 10.5rem; padding-right: 2.5rem; }` plus a mobile rule. The `/admin/enquiries` inbox and details views were redesigned to the shared dashboard design system (`dashboard-header`, `im-alert`, `dashboard-card-header`, icon badges, labelled responsive rows, paginated list, empty state).
- Contact form: switched status banners to `im-alert`, added `form-required` labels and shared `data-validation`/`data-error-target` hooks, and removed forced `d-block` error visibility so client and server validation share one behavior.
- Admin sidebar: moved the Enquiries link with unread count inside the Management `<ul>` as an `<li>` with `aria-current`, and consolidated conflicting `#admin-dashboard .dashboard-nav-*` CSS blocks.
- Owner dashboard: weekly capacity table wrapper now has `tabindex="0"`, `role="region"` and an accessible name.
- Security hardening: `RejectMachineRequest` now requires a non-empty `rejection_reason` per SRS, and the admin approval form shows the field-level error; `/register` is throttled to 5 attempts/minute; the reschedule decision route constrains `{proposal}` with `whereUuid`; `RescheduleController` converts concurrency `QueryException`/`PDOException` to a controlled validation error; notification calls use nullsafe `?->notify` so an orphaned user cannot abort billing/booking state transitions; `BookingAvailabilityService` applies same-day exceptions in deterministic `id` order and clamps unavailable seconds at zero; `phpunit.mysql.xml` now includes the two guard-using buyer tests omitted previously.
- New regression tests: rejection reason/history/owner notification and multiple cycles (`AdminManagementTest`), weekly capacity with all exception and booking types plus owner isolation (`CapacityTest`), registration throttling (`RegistrationTest`), stale/non-UUID reschedule proposal (`BookingWorkflowTest`), and notification scoping plus booking-document authorization/IDOR/path checks (`NotificationAndDocumentAuthorizationTest`).

## Final verification

Ready for owner acceptance testing. No commit, push, PR, merge, development migration, SRS change or payment integration.

**Executed in this final session (isolated SQLite test suite and disposable SQLite browser DB only; dev MySQL untouched):**

| Suite / check | Result |
| --- | --- |
| SQLite full suite (`php artisan test`) | 481 passed, 3465 assertions |
| Focused audit regressions (`CapacityTest\|AdminManagementTest\|ResubmitTest\|EnquiryTest\|RegistrationTest\|NotificationAndDocumentAuthorizationTest\|BookingWorkflowTest`) | 51 passed, 344 assertions |
| Enquiry-only (`--filter=EnquiryTest`) | 3 passed, 42 assertions |
| Pint (`pint --test` on all 66 changed/new PHP files), PHP syntax on those 66 files | passed, 0 syntax failures |
| Blade compile (`view:cache` + `view:clear`), 4 JS files (`node --check`), `git diff --check` | passed (CRLF normalization warnings on 3 Blade files) |
| `php artisan schedule:list` | `bookings:expire` every minute |

**Not re-executed in this final session:** the isolated MySQL connection/functional/concurrency suites (prior disposable-instance baseline 1/6, 93/550, 17/434). The isolated MySQL credentials are not available here, and the live port 3306 service is the development database, which must not be used for destructive concurrency tests. No DB transaction or lock ordering changed in this final pass, so the prior concurrency evidence remains applicable; the reschedule concurrency-error conversion was added without changing its lock order.

Interactive browser verification used a disposable SQLite database on `http://127.0.0.1:8123` (3 disposable accounts and 5 enquiries), never the development MySQL database. Public, Buyer, Owner and Admin pages (46 routes plus the changed pages) were checked at 320/375/768/1024/1440 px with zero horizontal overflow and zero duplicate element IDs. Live interactive checks confirmed: contact validation errors and success alert; admin enquiry dropdown geometry (`paddingRight: 40px`, arrow at `calc(100% - 12px)`, widths `169.5px`/`293.16px`, options Pending/Read/Resolved); status transitions Pending → Read → Resolved → Pending with sidebar unread count `1 → 0 → 0 → 1`, `Status updated.` alert and updated badges; admin rejection reason required with inline error and unchanged Pending status; Enquiries sidebar item inside `<li>` with `aria-current`; and 20 owner/public internal links returning no 4xx/5xx. Two console errors recorded on the QA tab (`500 /login` during initial autoload warm-up, `403 /admin/enquiries` under a stale buyer session) were not caused by the final UI. Earlier phase 8 smoke test used 53 Laravel test responses with synthetic fixtures at 375 and 1440 px and did not drive every authenticated action live.

## Implementation notes and limitations

- Contact uses CSRF, length and type checks, a honeypot, five attempts per minute and a unique submission UUID. Active admins receive database alerts. Pending means unread until an admin explicitly changes the enquiry status. Notification read state is separate. No external delivery or invented contact address. Search uses bound substring matches and pagination. Substring scans should be measured if the inbox grows substantially.
- Machine edits remain separate from resubmission. The owner policy and row lock guard resubmission. The saved listing is validated again. Each prior rejection is archived on resubmission, including nullable reasons from older records. Public queries require approved listings.
- Capacity uses approved active machines. The current Monday through Sunday in Asia/Kolkata includes elapsed and future hours. Replacement and additional hours adjust the baseline. Closures, unavailable windows and active reservations remove time once, including maintenance entered as downtime. There is no separate maintenance calendar. Binding bookings include completed work and are clipped to remaining time. Utilization is booked divided by scheduled less downtime. Zero net hours display no percentage. A query-count regression compares one machine with nine.
- Pending bookings expire 24 hours from creation, including pre-existing requests. The deadline blocks late decisions under lock. Capacity release and notifications occur when the command commits, so scheduler downtime delays both. Other statuses are excluded. Owner and buyer alerts use the existing notification system.
- Confirmed bookings may have one proposal before the original start. Both times must still be in the future on acceptance. Proposals do not hold capacity. Acceptance locks the machine and booking, rechecks eligibility and availability and rejects stale proposal IDs. A changed hourly rate requires rejection and a new proposal. The existing schedule remains if time runs out. Historical schedules and decision snapshots are stored on the booking.
- Security review covered role middleware, ownership checks, authentication, password recovery throttling, CSRF, escaped Blade output, query binding, allowed fields, private file authorization and upload validation, transaction ordering and alerts. Validation errors now exclude custom password fields and reset tokens from flashed input. Enquiry list queries omit message bodies. Availability lookups use date ranges on indexed columns. New indexes cover inbox status, idempotent submission and expiration scans. This is a code and test review. Production load, external mail delivery and third-party infrastructure were not tested.

## Deployment and owner checklist

1. Review the four migrations below. Back up the intended database and apply pending migrations with `php artisan migrate` before serving the new code. Review other pending migrations first. No additional dependencies or environment keys were added.
2. Run `php artisan schedule:work` locally or invoke `php artisan schedule:run` every minute in production. Review existing unanswered requests older than 24 hours before starting. The first execution will expire them. Use shared cache for scheduler overlap protection across multiple servers.
3. Public pages — check navigation, signup, login and recovery with Mailpit. Submit valid and invalid contact forms, double-click, reload and verify one record. Check the throttle message and keyboard focus.
4. Admin — follow an enquiry notification, inspect escaped messages, filter and paginate, mark read and resolved. Review a corrected listing and its prior rejection. Confirm booking status filters.
5. Owner — edit a rejected listing, resubmit once, check it remains absent from the public marketplace and approve it as admin. Verify schedule changes, downtime, empty schedules and booking totals against the current IST week.
6. Buyer and owner — request overlapping slots in separate sessions. Check single acceptance, cancellation, 24-hour expiration, notification counts, document access, proposal rejection, competing dates, repricing and approval. Use test fixtures for deadline checks.
7. All roles — verify profile values, validation, browser back navigation, keyboard focus, small screens, zoom, reduced motion, empty states and loading feedback. Check that role-restricted URLs and other users' documents remain inaccessible.
8. After final owner acceptance only, stage reviewed paths explicitly, commit and push this feature branch and open a draft PR targeting Laravel_Development. Leave merging to separate approval.

## Files for phases 2–9

The existing Phase 1 changes are excluded from this inventory except for the shared routes file. Additional Phase 9 password-recovery files (`app/Http/Controllers/Auth/PasswordRecoveryController.php`, `app/Http/Requests/Auth/RecoveryRequest.php`, `public/css/recovery.css`, `public/js/recovery.js`, `resources/views/public/recovery.blade.php`, `tests/Feature/Auth/PasswordRecoveryTest.php`) are also present in the working tree; `git status --porcelain` is the authoritative list of uncommitted paths. CLAUDE.md, _tmp_check.py and .env remain outside this work.

### Created (17)

- `app/Console/Commands/ExpireBookings.php`
- `app/Http/Controllers/EnquiryController.php`
- `app/Http/Controllers/RescheduleController.php`
- `app/Models/Enquiry.php`
- `app/Notifications/EnquiryReceived.php`
- `database/migrations/2026_12_30_000001_create_enquiries_table.php`
- `database/migrations/2026_12_30_000002_add_rejection_history.php`
- `database/migrations/2026_12_30_000003_add_booking_expiration.php`
- `database/migrations/2026_12_30_000004_add_rescheduling.php`
- `docs/remaining-implementation-plan.md`
- `resources/views/admin/enquiries.blade.php`
- `resources/views/shared/reschedule.blade.php`
- `tests/Feature/CapacityTest.php`
- `tests/Feature/EnquiryTest.php`
- `tests/Feature/ResubmitTest.php`
- `tests/Feature/Security/ValidationPrivacyTest.php`
- `tests/Feature/Security/NotificationAndDocumentAuthorizationTest.php`

### Modified (49)

- `app/Http/Controllers/Admin/MachineApprovalController.php`
- `app/Http/Controllers/Buyer/BookingController.php`
- `app/Http/Controllers/Buyer/DashboardController.php`
- `app/Http/Controllers/Buyer/ReviewController.php`
- `app/Http/Controllers/MachineController.php`
- `app/Http/Controllers/Owner/BookingRequestController.php`
- `app/Http/Controllers/Owner/DashboardController.php`
- `app/Http/Requests/Admin/RejectMachineRequest.php`
- `app/Models/Booking.php`
- `app/Models/Machine.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/BookingAvailabilityService.php`
- `bootstrap/app.php`
- `phpunit.mysql.xml`
- `public/css/style.css`
- `public/js/script.js`
- `resources/views/admin/machine-approvals.blade.php`
- `resources/views/admin/profile.blade.php`
- `resources/views/buyer/booking-details.blade.php`
- `resources/views/buyer/booking-requests.blade.php`
- `resources/views/buyer/dashboard.blade.php`
- `resources/views/buyer/payments.blade.php`
- `resources/views/buyer/profile.blade.php`
- `resources/views/components/admin/header.blade.php`
- `resources/views/components/admin/sidebar.blade.php`
- `resources/views/components/public/footer.blade.php`
- `resources/views/owner/booking-request-show.blade.php`
- `resources/views/owner/booking-requests.blade.php`
- `resources/views/owner/dashboard.blade.php`
- `resources/views/owner/earnings.blade.php`
- `resources/views/owner/machine-details.blade.php`
- `resources/views/owner/payment-history.blade.php`
- `resources/views/owner/profile.blade.php`
- `resources/views/public/about.blade.php`
- `resources/views/public/contact.blade.php`
- `resources/views/public/home.blade.php`
- `resources/views/public/how-it-works.blade.php`
- `resources/views/public/login.blade.php`
- `resources/views/public/machine-details.blade.php`
- `resources/views/shared/notifications-list.blade.php`
- `routes/console.php`
- `routes/web.php`
- `tests/Concurrent/Mysql/MysqlConcurrencyTest.php`
- `tests/Concurrent/Mysql/worker.php`
- `tests/Feature/Admin/AdminManagementTest.php`
- `tests/Feature/Auth/RegistrationTest.php`
- `tests/Feature/Auth/RoleAccessTest.php`
- `tests/Feature/BookingWorkflowTest.php`
- `tests/Feature/Owner/OwnerDashboardTest.php`

## Final functional acceptance — 31 December 2026

**PASS for the tested release candidate.** This section supersedes earlier run counts and the outstanding MySQL rerun above. No release, commit, push or merge was performed. Owner approval remains separate.

Verified the working directory D:\Project\IdleMach-Laravel and branch feature/idle-mach-recovery-and-remaining-work targeting Laravel_Development. Reviewed the pending changes and plan. Preserved existing work, .env, CLAUDE.md, _tmp_check.py, SRS and development records. No new migrations, dependencies, payment work or application changes were needed.

### Execution evidence

| Check | Expected | Observed |
| --- | --- | --- |
| Initial SQLite | Reproduce baseline | PASS 481 tests / 3,465 assertions |
| Final SQLite | Full suite including new cases | PASS 485 / 3,512, zero failures, errors or skips |
| MySQL identity | Dedicated schema and account, correct listener before tests | PASS 8.4.3, idlemach_phase5_test, idlemach_tester on loopback, connection 1 / 6 |
| MySQL functional | Current XML suite plus added cases in included files | PASS 104 / 650 |
| MySQL concurrency | Independent workers and bounded completion | PASS 18 / 452 |
| MySQL combined | All three suites | PASS 123 / 1,108 |
| Quality | Clean formatting, syntax, compilation and whitespace | PASS Pint and php -l on 68 changed/new PHP files including Blade, node --check on four public JS files, isolated view:cache and view:clear, git diff --check. Git warned of CRLF conversion on three pre-existing Blade edits. |
| Routes and startup | Laravel boots and login responds | PASS Laravel 13.42.0, 114 routes. Cold HTTP check and repeated Chrome visits returned 200. All three roles signed in. Prior intermittent login 500 did not recur under correct server configuration. Its original cause remains unknown. |

Port 33307 was already serving another QA instance. With the owner's explicit approval this run used 127.0.0.1:33308. The existing listener remained untouched. Only disposable copies of the XML and environment guard were pinned to the alternate endpoint. The checked-in defaults still specify 3306. Never run this destructive suite against development. The initial isolated run passed 1/6, 101/618 and 17/434. The table reports the fresh rerun with the added tests. Both servers shut down and the temporary workspace, data directories and credentials were removed.

### Acceptance results

Each row compares the required behavior with observed evidence. Browser checks used a separate migrated SQLite file. Laravel feature tests exercised HTTP routes with disposable records, including the machine and booking workflows.

| Area | Expected | Observed |
| --- | --- | --- |
| Contact validation | Block empty and invalid entries, accept valid input | PASS Chrome showed four required errors, flagged malformed email and displayed the receipt after submission. Server validation and spam controls passed. |
| Contact retries | One record and one admin alert per submission | PASS two immediate activations produced one POST and disabled Sending feedback. HTTP replay of the same UUID produced one record and one alert. |
| Admin inbox | Follow alerts, search, filter and paginate | PASS two separate submissions produced two linked alerts. Pending search found the unique subject. Page two displayed the oldest fixture. |
| Enquiry status | Persist changes and count pending items | PASS Pending → Read → Resolved → Pending persisted after reload. Counts 17 → 16 → 16 → 17. Buyer and owner inbox attempts returned expected 403 responses. |
| Select alignment | Text clears chevron for all three statuses | PASS 15 option/width checks, 40 px right padding and arrow 12 px from right. At 320 px the control measured 246 px. Visual check confirmed mobile error and status alignment. |
| Listing review | Owner creates, admin rejects with reason, owner corrects and resubmits | PASS required reason, one owner alert, visible reason, saved correction, Pending status and retained history through approval. Multiple review cycles passed. |
| Listing visibility and permissions | Block invalid, duplicate and unrelated actions. Publish only when eligible | PASS rejected and pending public detail returned 404. Invalid rates, other owner, repeated resubmission and invalid approval transitions were blocked. Admin approval plus owner activation exposed corrected detail and marketplace entry to a guest. |
| Week and utilization | Monday–Sunday IST, recompute after schedule edits | PASS 14–20 Dec 2026. Sunday 09–18 less two confirmed hours gave seven free and 22.2%. Ending at 13 gave two free and 50%. Closing removed the utilization indicator. Chrome Monday and Sunday eight-hour shifts showed 16 free hours. |
| Downtime and clipping | Subtract overlapping maintenance and reservations once | PASS 09–17 less union of 10–12 and 11–13 gave five eligible hours. Booking 15–18 used two and left three. Maintenance uses unavailable periods. |
| Exceptions and isolation | Apply replacement, closure, additional time, active reservations and binding bookings | PASS 4 + 8 + 10 + 8 = 30 scheduled, 11 unavailable, two booked, 17 free in service fixture. Dashboard without the in-memory bookings showed 19 free and 0%. Other owner excluded. Unconfigured schedules showed the empty state. |
| Expiration | Expire existing pending requests at 24 hours only | PASS 23h59 stayed pending, 24h and 25h expired. Confirmed, completed, rejected and cancelled stayed unchanged. Slot became available and late acceptance failed. |
| Scheduler | Every minute, repeat safely | PASS schedule:list registered bookings:expire. Two schedule:run invocations on isolated SQLite changed a 25-hour request from pending to expired. Total alerts moved 0 → 2 → 2. Feature tests verified one per party. |
| Reschedule eligibility | Confirmed before start, only one proposal | PASS other buyer and owner denied. Pending, accepted, cancelled, completed, rejected, expired, in-progress, payment-pending and started fixtures rejected. |
| Reschedule decisions | Preserve original, recheck availability, reject stale changes, reprice and retain history | PASS proposed slot remained available. A competing booking blocked approval. Rejection and retry worked, stale and malformed IDs failed. Approved 19 Dec 13–16 at 500/hour produced 1,500. History retained 18 Dec and both decisions. Four alerts per participant. |
| Concurrent requests | Serialize conflicts without duplicate outcomes | PASS identical and partially overlapping slots had one winner. Adjacent slots and separate machines both succeeded. Reservation and exception races, duplicate submits, duplicate accepts/cancels, accept versus cancel, expiration versus acceptance, competing proposals and lock timeout rollback passed. |
| Notifications | Scope reads and counters to recipient | PASS Chrome followed an enquiry alert and marked one then all read, 2 → 1 → 0. Cross-user actions failed and unrelated alerts remained unread. |
| Documents | Private storage, participant-only download, validate uploads and clean up on failure | PASS buyer and owning owner downloaded authorized fixtures. Unrelated users, mismatched documents and invalid paths were denied. Disallowed, spoofed, 5,121 KB and excess files failed. Availability denial and injected post-insert exception left no orphan files or partial writes. |

### Browser and security scope

Headless Chrome checked 10 public, 13 admin, 18 owner and 12 buyer routes at 320, 375, 768, 1024 and 1440 px, totaling 265 combinations. All returned 200 on the authorized matrix. No document overflow, duplicate IDs, uncaught page errors or unexpected HTTP errors were observed. Sampled 49 internal link requests across role sessions succeeded. Chrome exercised keyboard mobile navigation, profile dropdown, owner add-machine modal, contact loading and validation, status controls, pagination, badges, dashboard tables and reduced-motion mode. Visible-control label and placeholder scans raised no candidates. Off-site requests were blocked during testing.

No confirmed application or security defect surfaced in the exercised cases. The two expected inbox 403s demonstrate role enforcement. Test setup issues included sandbox PHP readability, an occupied port, client arguments, an incorrect PHP router working directory and schedule listing against an unmigrated in-memory cache. Corrected the harness and verified the affected checks again. Pint corrected imports in three tests. No evidence establishes the cause of the earlier login incident.

### Files changed in this acceptance pass

- tests/Feature/Machine/OwnerMachineManagementTest.php — complete corrected-listing lifecycle.
- tests/Feature/BookingWorkflowTest.php — expiry, capacity, proposal authorization, availability, history and participant alerts.
- tests/Feature/BookingExtensionsTest.php — rollback after private document insertion.
- tests/Concurrent/Mysql/MysqlConcurrencyTest.php — mixed acceptance and cancellation race.
- docs/remaining-implementation-plan.md — this consolidated record. No additional permanent files created.

### Remaining human and deployment checks

Browser sampling cannot certify every animation frame, overlap, badge color, control, focus order or assistive-technology interaction. Verify real touch devices, screen reader announcements, zoom, contrast, keyboard focus and motion preferences before final owner sign-off. Machine and booking transitions and document transfers were verified through Laravel requests, without replaying each step manually in Chrome. This run did not test production load, external mail delivery, production scheduler uptime or the live development database. Confirm deployment configuration and review overdue requests before enabling the production scheduler. If the intermittent login error recurs, capture the timestamp and sanitized server exception.
