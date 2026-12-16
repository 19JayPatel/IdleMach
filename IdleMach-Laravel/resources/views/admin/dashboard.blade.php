@extends('layouts.admin')

@section('title', 'Admin Dashboard | IdleMach')

@section('meta_description', 'IdleMach admin dashboard showing live platform metrics and recent activity.')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Admin Dashboard</h1>
      <p class="dashboard-subtitle">
        Live overview of users, machines, approvals, bookings, payments, and reviews from the database.
      </p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('admin.machine-approvals') }}">
        <i class="fa-solid fa-clipboard-check" aria-hidden="true"></i>
        Review approvals
      </a>
      <a class="btn-im btn-im-primary" href="{{ route('admin.reports') }}">
        <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
        View reports
      </a>
    </div>
  </div>

  <section class="dashboard-overview" aria-labelledby="overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="overview-heading">Key platform overview</h2>
    </div>
    <div class="dashboard-stats-grid">
      <a class="stat-card text-decoration-none" href="{{ route('admin.users') }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Users</p>
          <span class="stat-card-icon stat-icon-users"><i class="fa-solid fa-users" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($totalUsers) }}</p>
        <p class="stat-card-meta">All registered platform accounts</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.users', ['role' => 'owner']) }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Machine Owners</p>
          <span class="stat-card-icon stat-icon-users"><i class="fa-solid fa-industry" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($totalOwners) }}</p>
        <p class="stat-card-meta">Owner accounts</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.users', ['role' => 'buyer']) }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Buyers</p>
          <span class="stat-card-icon stat-icon-users"><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($totalBuyers) }}</p>
        <p class="stat-card-meta">Buyer accounts</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.machines') }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Machines</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-gears" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($totalMachines) }}</p>
        <p class="stat-card-meta">All machine listings</p>
      </a>

      <a class="stat-card stat-card-alert text-decoration-none" href="{{ route('admin.machine-approvals') }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Pending Machine Approvals</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-pending-approvals">{{ number_format($pendingApprovals) }}</p>
        <p class="stat-card-meta">Listings awaiting admin review</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.machines', ['approval_status' => 'approved']) }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Approved / Rejected</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-check-double" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($approvedMachines) }} / {{ number_format($rejectedMachines) }}</p>
        <p class="stat-card-meta">Approval outcomes</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.machines', ['operational_status' => 'active']) }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Machine Operational Status</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-power-off" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($activeMachines) }}</p>
        <p class="stat-card-meta">Active ({{ $inactiveMachines }} inactive, {{ $maintenanceMachines }} maintenance)</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.bookings') }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($totalBookings) }}</p>
        <p class="stat-card-meta">Platform booking records</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.payments') }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Successful Payments</p>
          <span class="stat-card-icon stat-icon-payments"><i class="fa-solid fa-indian-rupee-sign" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">&#8377;{{ number_format((float) $successfulPaymentTotal, 2) }}</p>
        <p class="stat-card-meta">{{ number_format($successfulPaymentCount) }} successful records (demo/simulated flow)</p>
      </a>

      <a class="stat-card text-decoration-none" href="{{ route('admin.reviews') }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Reviews</p>
          <span class="stat-card-icon stat-icon-users"><i class="fa-solid fa-star" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ number_format($totalReviews) }}</p>
        <p class="stat-card-meta">Submitted platform reviews</p>
      </a>
    </div>
  </section>

  <div class="row g-4">
    <div class="col-lg-7">
      <section class="dashboard-card h-100" id="recent-activity" aria-labelledby="recent-activity-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="recent-activity-heading">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            Recent important activity
          </h2>
          <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.reports') }}">View reports</a>
        </div>
        <div class="dashboard-card-body">
          <ol class="activity-feed-list">
            @forelse ($recentMachines as $machine)
              <li class="activity-feed-item">
                <span class="activity-feed-icon activity-icon-warning" aria-hidden="true"><i class="fa-solid fa-gears"></i></span>
                <div class="activity-feed-body">
                  <p class="activity-feed-text">
                    Machine <strong>{{ $machine->machine_code }}</strong> ({{ $machine->name }})
                    @if($machine->company) by {{ $machine->company->company_name }} @endif
                    is <strong>{{ ucfirst($machine->approval_status) }}</strong>.
                  </p>
                  <p class="activity-feed-meta">{{ $machine->created_at?->format('d M Y, h:i A') ?? '—' }}</p>
                </div>
              </li>
            @empty
              <li class="activity-feed-item">
                <span class="activity-feed-icon activity-icon-primary" aria-hidden="true"><i class="fa-solid fa-circle-info"></i></span>
                <div class="activity-feed-body">
                  <p class="activity-feed-text mb-0">No recent machine activity yet.</p>
                </div>
              </li>
            @endforelse

            @foreach ($recentBookings->take(2) as $booking)
              <li class="activity-feed-item">
                <span class="activity-feed-icon activity-icon-success" aria-hidden="true"><i class="fa-solid fa-calendar-check"></i></span>
                <div class="activity-feed-body">
                  <p class="activity-feed-text">
                    Booking <strong>{{ $booking->booking_number }}</strong>
                    @if($booking->buyer) by {{ $booking->buyer->name }} @endif
                    is <strong>{{ ucfirst(str_replace('_', ' ', (string) $booking->status)) }}</strong>.
                  </p>
                  <p class="activity-feed-meta">{{ $booking->created_at?->format('d M Y, h:i A') ?? '—' }}</p>
                </div>
              </li>
            @endforeach

            @foreach ($recentPayments->take(2) as $payment)
              <li class="activity-feed-item">
                <span class="activity-feed-icon activity-icon-info" aria-hidden="true"><i class="fa-solid fa-credit-card"></i></span>
                <div class="activity-feed-body">
                  <p class="activity-feed-text">
                    Payment <strong>{{ $payment->payment_reference }}</strong>
                    @if($payment->booking) for {{ $payment->booking->booking_number }} @endif
                    marked <strong>{{ ucfirst((string) $payment->status) }}</strong>.
                  </p>
                  <p class="activity-feed-meta">{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y, h:i A') ?? '—' }}</p>
                </div>
              </li>
            @endforeach
          </ol>
        </div>
        <div class="dashboard-card-footer">
          <span>Recent items are shown from actual database records.</span>
        </div>
      </section>
    </div>

    <div class="col-lg-5">
      <section class="dashboard-card h-100" aria-labelledby="quick-access-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="quick-access-heading">
            <i class="fa-solid fa-table-columns" aria-hidden="true"></i>
            Quick access
          </h2>
        </div>
        <div class="dashboard-card-body">
          <div class="dashboard-shortcuts-grid">
            <a class="shortcut-tile" href="{{ route('admin.machine-approvals') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Machine Approval</span>
                <span class="shortcut-meta d-block">{{ number_format($pendingApprovals) }} pending</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('admin.users') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-users-gear" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">User Management</span>
                <span class="shortcut-meta d-block">Accounts &amp; status</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('admin.bookings') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Booking Management</span>
                <span class="shortcut-meta d-block">{{ number_format($totalBookings) }} records</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('admin.payments') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-credit-card" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Payment Management</span>
                <span class="shortcut-meta d-block">{{ number_format($successfulPaymentCount) }} successful</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
          </div>

          <div class="mt-4">
            <h3 class="h6 mb-2">Booking status summary</h3>
            @if ($bookingStatuses->isEmpty())
              <p class="text-muted small mb-0">No booking records yet.</p>
            @else
              <ul class="list-unstyled mb-0 small">
                @foreach ($bookingStatuses as $status => $count)
                  <li class="d-flex justify-content-between border-bottom py-1">
                    <span>{{ ucfirst(str_replace('_', ' ', (string) $status)) }}</span>
                    <strong>{{ number_format((int) $count) }}</strong>
                  </li>
                @endforeach
              </ul>
            @endif
          </div>
        </div>
      </section>
    </div>
  </div>
@endsection
