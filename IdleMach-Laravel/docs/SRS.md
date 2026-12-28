# IdleMach — Software Requirements Specification (SRS)

**Document:** `IdleMach-Laravel/docs/SRS.md`\
**Version:** Final payment-free MVP revision, 2026-12-19\
**Application:** Laravel 13 (`IdleMach-Laravel/`)\
**Baseline branch / commit:** `Laravel_Development` / `66a2d0a`\
**Status:** Describes the implemented, verified MVP. Earlier documents that describe booking, marketplace, or dashboard workflows as unimplemented are superseded by this SRS.

------------------------------------------------------------------------

## 1. Introduction and Purpose

This SRS specifies the behaviour of the implemented IdleMach MVP: a
web-based marketplace where machine owners offer unused manufacturing
capacity and buyers request that capacity. IdleMach is not a machine
seller, a general industrial website, or a payment platform.

The document is the implementation-level source of truth for the approved
payment-free booking lifecycle, role dashboards, security boundaries, and
the explicitly deferred scope. It reconciles the older product documents
(`prd.md`, `Rules.md`, `task.md`) with the code that is actually present.

## 2. Scope: Included and Excluded Capabilities

### 2.1 Included in the approved MVP

- Buyer and owner registration, login, logout, and role-based access.
- Owner company and machine management, including machine images and
  specifications.
- Admin review and approval/rejection of submitted machines.
- Weekly schedules, availability exceptions, reserved periods, and
  server-side availability/capacity validation.
- Public and buyer marketplace browsing, search, filtering, and machine
  details.
- Payment-free booking requests, owner accept/reject, buyer cancellation,
  owner start/finish of work, and buyer completion confirmation.
- Database-backed buyer, owner, and admin dashboards; read-only admin
  booking monitoring.

### 2.2 Explicitly excluded / deferred

No payment record is created by the active lifecycle. The following are
out of scope for this MVP and remain unimplemented or legacy residue:
payment gateways, demo payments, refunds, commissions, payouts, payment
deadlines, new reviews/notifications, document-upload workflows, AI,
chat, analytics, maps, mobile apps, and external notification delivery.
Legacy payment and payment-history routes/screens may still exist as
pre-MVP residue; they are not part of the active booking workflow.

## 3. System Context and Architecture

- **Framework:** Laravel 13, PHP 8.3+, Blade, MySQL configuration for
  local deployment; default automated tests run on isolated SQLite
  `:memory:`.
- **Layers:** routes → middleware (`auth`, `role:*`) → FormRequests →
  controllers → policies/services → Eloquent models → migrations.
- **Services:** `BookingEligibilityService`, `BookingAvailabilityService`,
  `BookingPricingService`, and `BookingTime` (business-local time
  interpretation).
- **Concurrency:** booking creation and acceptance use database
  transactions with `lockForUpdate()` to prevent double booking.
- **Persistence:** business counts and dashboard metrics are read from
  database records, not retained frontend sample data.

## 4. Roles and Permissions

| Role | Primary responsibilities |
| --- | --- |
| Buyer (`buyer`) | Browse marketplace, inspect availability, submit/cancel booking requests, confirm completed work, view own dashboard. |
| Machine Owner (`owner`) | Manage company/machines/availability, review requests, accept/reject, start/finish work, view own dashboard. |
| Admin (`admin`) | Approve/reject machines, monitor bookings read-only, view platform dashboard. Admin accounts are not created by public registration. |

One user has one role and belongs to at most one company. A company may
own multiple machines. Owners cannot approve their own machines and cannot
manage another owner's machines or bookings.

## 5. Authentication and Role-Based Access

- Registration validates input server-side; owner registration creates
  the company in the same database transaction. Buyer registration does
  not create a company.
- Passwords are hashed; login uses Laravel authentication with session
  regeneration and rate limiting. Logout invalidates the session.
- All buyer/owner/admin areas require `auth` plus the corresponding
  `role:*` middleware. Guests are redirected to login; wrong-role access
  is denied with HTTP 403.
- State-changing booking endpoints require the correct role **and**
  ownership via `BookingPolicy` / FormRequest authorization.

## 6. Company and Machine Management

- Owners may create, view, update, and list their own company and
  machines, upload machine images, and store machine specifications.
- Approval status (`approval_status`) and operational condition
  (`operational_status`) are separate fields and are never combined.
- Only approved machines are publicly visible; only approved **and**
  active machines may receive new booking requests.
- Owners see approval/rejection state and rejection reasons for their
  machines.

## 7. Admin Machine Approval

- Only admins may approve or reject a pending machine. Approval does not
  silently change operational status.
- Admin machine approval actions are protected and persisted with
  approver/rejecter identity and timestamps.
- Rejection requires a reason, which is visible to the owning owner.
- Invalid transitions (for example, rejecting an already approved
  machine) are rejected with validation errors.

## 8. Availability and Capacity

- Availability is stored in `machine_weekly_schedules`,
  `machine_availability_exceptions`, and `machine_reserved_periods`; no
  `machine_availabilities` table is used.
- `BookingAvailabilityService` validates time ordering, weekly schedule
  coverage, exceptions, reserved periods, and overlapping bookings.
- Only binding booking statuses consume capacity: `pending`, `accepted`,
  `payment_pending`, `confirmed`, `in_progress`, `completed`.
  `rejected` and `cancelled` release capacity. Unknown values are treated
  conservatively as binding.
- Availability is rechecked both when a request is submitted and when an
  owner accepts it; browser-displayed availability is never trusted.

## 9. Public Marketplace and Machine Details

- Public `home`, `machines`, and `machines.show` pages and buyer
  `explore-machines` pages present database-backed approved machines.
- Approved inactive/maintenance machines remain visible but are labelled
  unavailable and cannot start a new booking request.
- Search and filters operate on real records with suitable empty and
  no-results states; retained frontend sample records are not presented
  as live inventory.
- Machine details show rate, capacity, availability, specifications, and
  permitted owner/company information.

## 10. Booking Lifecycle

- A buyer submits a request for an approved, active, unblocked machine
  with required date/time, hours, work description, and quantity where
  applicable. Server-side pricing is calculated; no client amount is
  trusted.
- An `availability-check` endpoint returns availability and an estimate
  without creating records.
- The owner reviews the request, accepts or rejects it, and later starts
  and finishes work. The buyer may cancel only while the request is
  pending and confirms completion only after the owner marks work
  finished.
- Every transition is authorized, status-guarded, and recorded with the
  appropriate actor, reason, and timestamps. No step creates a payment.

## 11. Dashboards and Admin Monitoring

- **Buyer dashboard:** database-backed totals for pending, confirmed
  (including legacy accepted), active in-progress, awaiting buyer
  confirmation, completed, rejected, and cancelled bookings, plus the
  five most recent bookings.
- **Owner dashboard:** database-backed machine counts, pending requests,
  accepted/confirmed groupings, ongoing work, completed work, awaiting
  buyer confirmation, review count/average, and recent activity.
- **Admin dashboard:** real user/machine/approval counts.
  `admin.bookings` is read-only, with filters and summary counts; it has
  no mutation endpoints.
- “Awaiting Buyer Confirmation” is derived as
  `status = in_progress`, `work_completed_at` populated, and
  `completion_confirmed_at` null; it is not a separate status value.

## 12. Booking State Model and Transition Rules

| Current state | Actor and action | Resulting state / fields | Conditions |
| --- | --- | --- | --- |
| — | Buyer submits request | `pending` | Validated input, eligible machine/owner/buyer, availability and capacity checks, transaction/lock. |
| `pending` | Buyer cancels | `cancelled` | Buyer owns the booking; cancellation reason/actor/time recorded; capacity released. |
| `pending` | Owner rejects | `rejected` | Owner owns the machine; non-empty reason required; capacity released. |
| `pending` | Owner accepts | `confirmed` | Owner owns machine; availability/buyer/machine rechecked; `accepted_at` set; `payment_deadline_at` remains null; no payment row. |
| `confirmed` | Owner starts work | `in_progress` | Scheduled start time reached (`BookingTime`); no prior `work_started_at`. |
| `in_progress` | Owner finishes work | `in_progress` with `work_completed_at` set | `work_started_at` present; not already finished; shown as “Awaiting Buyer Confirmation”. |
| `in_progress` (finished) | Buyer confirms completion | `completed` | Buyer owns booking; `work_completed_at` set; `completion_confirmed_at` null; `completion_confirmed_at` set. |

Legacy `accepted` and `payment_pending` values are retained only as
compatibility labels/groupings. The active payment-free workflow never
produces them. Invalid, duplicate, or out-of-order transitions are
rejected with a booking validation error.

## 13. Data Model

Relevant entities: `users`, `companies`, `machines`, `machine_images`,
`machine_specifications`, `machine_weekly_schedules`,
`machine_availability_exceptions`, `machine_reserved_periods`, `bookings`,
`reviews`, and legacy `payments`/`payment_deadline_rules`.
Bookings carry booking number, machine/buyer IDs, required date and time
window, hours, work description, rate/amount, status, actor timestamps,
cancellation/rejection reason, work-started/finished timestamps, and
completion-confirmation timestamp. Related records must not be deleted in
a way that breaks booking or review integrity.

## 14. Routes and Authorization Matrix

Verified booking routes (15):

| Method | URI | Name / access |
| --- | --- | --- |
| GET | `admin/bookings` | `admin.bookings` — admin, read-only |
| GET | `buyer/accepted-bookings` | `buyer.accepted-bookings` — buyer |
| GET | `buyer/booking-requests` | `buyer.booking-requests` — buyer |
| GET | `buyer/booking-requests/{booking}` | `buyer.booking-requests.show` — buyer owner |
| PATCH | `buyer/booking-requests/{booking}/cancel` | `buyer.booking-requests.cancel` — buyer owner |
| PATCH | `buyer/booking-requests/{booking}/confirm-completion` | `buyer.booking-requests.confirm-completion` — buyer owner |
| GET | `buyer/completed-bookings` | `buyer.completed-bookings` — buyer |
| POST | `buyer/machines/{machine}/bookings` | `buyer.machines.bookings.store` — buyer |
| GET | `owner/accepted-bookings` | `owner.accepted-bookings` — owner |
| GET | `owner/booking-requests` | `owner.booking-requests` — owner |
| GET | `owner/booking-requests/{booking}` | `owner.booking-requests.show` — owner of machine |
| PATCH | `owner/booking-requests/{booking}/accept` | `owner.booking-requests.accept` — owner of machine |
| PATCH | `owner/booking-requests/{booking}/finish-work` | `owner.booking-requests.finish-work` — owner of machine |
| PATCH | `owner/booking-requests/{booking}/reject` | `owner.booking-requests.reject` — owner of machine |
| PATCH | `owner/booking-requests/{booking}/start-work` | `owner.booking-requests.start-work` — owner of machine |

Supporting routes include `POST buyer/machines/{machine}/availability-check`
and owner machine/availability management endpoints. Sidebars expose only
in-scope navigation; active payment, review, and notification links are
not advertised in role navigation.

## 15. User Interface Requirements

- Retain the accepted industrial visual direction, shared Blade layouts,
  and responsive dashboard shells.
- Booking views show status, schedule (labelled as business-local time),
  buyer/machine details, amount estimate, and only the actions valid for
  the current role and state.
- Use real empty states instead of fabricated business data in
  database-backed views. No UI text may imply a payment, refund, or
  notification occurred.
- Legacy references to “paid”, “payment pending”, or demo payment
  histories are outside the active workflow and must not be presented as
  part of booking confirmation.

## 16. Input Validation and Error Handling

- FormRequests trim and validate strings, dates, times, hours, quantity,
  and rejection reason; dynamic date/time and availability rules use
  `BookingTime` and `BookingAvailabilityService`.
- Authorization failures return 403; validation failures redirect back
  with field-specific or `booking` error-bag messages.
- Invalid status transitions leave the stored booking unchanged.
- Concurrency conflicts are surfaced as validation errors rather than
  creating overlapping bookings.

## 17. Security Requirements

- CSRF protection on all state-changing requests.
- Role middleware plus policy ownership checks on every booking action.
- Owners may only act on bookings for their own company's machines;
  buyers may only act on their own bookings; admins may only monitor
  bookings.
- No live database credentials, secrets, card data, or private payment
  information in source, views, or logs.
- Queries use Eloquent/parameterized bindings; locking protects capacity
  decisions.

## 18. Non-Functional Requirements

- **Correctness:** no payment dependency in booking confirmation; state
  transitions are atomic and idempotent where required.
- **Testability:** default suite uses isolated SQLite; MySQL suites are
  opt-in and require explicitly validated isolated credentials.
- **Performance:** dashboards use aggregate queries and bounded recent
  lists; availability checks are scoped to a machine and time window.
- **Maintainability:** FormRequests, policies, services, and Blade
  components keep authorization and workflow rules out of views.
- **Compatibility:** PHP lint, Blade compilation, and route registration
  must remain clean after changes.

## 19. Verification, Deployment, Assumptions and Deferred Scope

### 19.1 Verification performed

- Default isolated SQLite suite: **434 tests, 3001 assertions, all
  passing** (`php artisan test --compact`, ~58 s).
- Focused booking/dashboard suite: **21 tests, 157 assertions, all
  passing** (`BookingWorkflowTest`, `BuyerDashboardTest`,
  `OwnerDashboardTest`).
- PHP lint on all modified/new PHP files: 38 files, 0 failures.
- Blade `view:cache` succeeded; `route:list --path=booking` showed the
  expected 15 routes; compiled views were cleared afterwards.
- `git diff --check` reported no whitespace errors (only CRLF→LF
  normalization warnings on seven pre-existing files).

### 19.2 Deployment notes

Configure a local `.env` (never commit it), run migrations against a
project-owned database, and use `php artisan serve`. Do not point the
application or test suites at live/shared MySQL credentials. The opt-in
MySQL suites are `MysqlConnection`, `MysqlFunctional`, and
`MysqlConcurrency`; `tests/Feature/BookingWorkflowTest.php` is included
in `MysqlFunctional`. These suites were **not** run because isolated
MySQL credentials were not supplied.

### 19.3 Assumptions

- Business-local time interpretation is centralized in `BookingTime`.
- Capacity is hours within a defined daily schedule; additional unit
  rules remain product decisions.
- Retained frontend sample records are a prototype baseline, not live
  records.

### 19.4 Deferred / not verified

Manual browser verification and production release verification were not
performed in this environment. Payment records, reviews, notifications,
uploads, AI/chat/analytics, and real gateway integration remain deferred
and must not be claimed as working.
