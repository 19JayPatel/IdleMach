@extends('layouts.buyer')

@section('title', 'Buyer Dashboard - IdleMach')
@section('meta_description', 'IdleMach buyer dashboard overview with real booking statistics and recent booking activity.')
@section('page_title', 'Dashboard')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Buyer workspace</p>
      <h1 class="dashboard-title">Buyer Dashboard</h1>
      <p class="dashboard-subtitle">
        A real-time overview of your booking activity. Detailed records are available on each booking page.
      </p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('machines') }}">
        <i class="fa-solid fa-store" aria-hidden="true"></i>
        View marketplace
      </a>
      <a class="btn-im btn-im-primary" href="{{ route('buyer.explore-machines') }}">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        Explore machines
      </a>
    </div>
  </div>

  <section class="dashboard-overview" aria-labelledby="overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="overview-heading">Booking overview</h2>
    </div>
    <div class="dashboard-stats-grid buyer-stats-grid">
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-inbox" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-buyer-total-requests">{{ $totalBookings }}</p>
        <p class="stat-card-meta"><a href="{{ route('buyer.booking-requests') }}">View all requests</a></p>
      </div>

      <div class="stat-card {{ $pendingCount > 0 ? 'stat-card-alert' : '' }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Pending Requests</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-regular fa-clock" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $pendingCount }}</p>
        <p class="stat-card-meta"><a href="{{ route('buyer.booking-requests') }}">Awaiting owner review</a></p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Confirmed Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-buyer-accepted-bookings">{{ $confirmedCount }}</p>
        <p class="stat-card-meta"><a href="{{ route('buyer.accepted-bookings') }}">Accepted / confirmed</a></p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Ongoing Work</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-buyer-ongoing-work">{{ $inProgressCount }}</p>
        <p class="stat-card-meta"><a href="{{ route('buyer.ongoing-work') }}">Work currently in progress</a></p>
      </div>

      <div class="stat-card {{ $awaitingConfirmationCount > 0 ? 'stat-card-alert' : '' }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Awaiting Your Confirmation</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $awaitingConfirmationCount }}</p>
        <p class="stat-card-meta"><a href="{{ route('buyer.ongoing-work') }}">Owner marked work finished</a></p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Completed Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-buyer-completed-bookings">{{ $completedCount }}</p>
        <p class="stat-card-meta"><a href="{{ route('buyer.completed-bookings') }}">Finished bookings</a></p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Rejected / Cancelled</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $rejectedCount + $cancelledCount }}</p>
        <p class="stat-card-meta">{{ $rejectedCount }} rejected &middot; {{ $cancelledCount }} cancelled</p>
      </div>
    </div>
  </section>

  <div class="row g-4">
    <div class="col-lg-7">
      <section class="dashboard-card h-100" aria-labelledby="recent-bookings-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="recent-bookings-heading">
            <i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i>
            Recent bookings
          </h2>
          <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('buyer.booking-requests') }}">View all</a>
        </div>
        <div class="dashboard-card-body">
          @if ($recentBookings->isEmpty())
            <div class="empty-state" role="status">
              <div class="empty-state-icon"><i class="fa-solid fa-calendar-plus" aria-hidden="true"></i></div>
              <h3 class="h6 mb-2">No bookings yet</h3>
              <p class="text-muted mb-3">Your booking activity will appear here after you request a machine.</p>
              <a class="btn-im btn-im-primary" href="{{ route('buyer.explore-machines') }}">Explore machines</a>
            </div>
          @else
            <ol class="activity-feed-list">
              @foreach ($recentBookings as $booking)
                @php
                  $ref = $booking->booking_number ?: 'Booking #'.$booking->id;
                  $machineName = $booking->machine?->name ?: 'a machine';
                  $companyName = $booking->machine?->company?->company_name ?: 'Machine owner';
                  $displayStatus = $booking->displayStatusLabel();
                  $icon = match ((string) $booking->status) {
                    \App\Models\Booking::STATUS_PENDING => 'fa-clock',
                    \App\Models\Booking::STATUS_CONFIRMED => 'fa-calendar-check',
                    \App\Models\Booking::STATUS_IN_PROGRESS => 'fa-screwdriver-wrench',
                    \App\Models\Booking::STATUS_COMPLETED => 'fa-circle-check',
                    \App\Models\Booking::STATUS_REJECTED, \App\Models\Booking::STATUS_CANCELLED => 'fa-circle-xmark',
                    default => 'fa-circle-info',
                  };
                  $style = match ((string) $booking->status) {
                    \App\Models\Booking::STATUS_COMPLETED, \App\Models\Booking::STATUS_CONFIRMED => 'activity-icon-success',
                    \App\Models\Booking::STATUS_PENDING => 'activity-icon-warning',
                    \App\Models\Booking::STATUS_REJECTED, \App\Models\Booking::STATUS_CANCELLED => 'activity-icon-danger',
                    default => 'activity-icon-info',
                  };
                @endphp
                <li class="activity-feed-item">
                  <span class="activity-feed-icon {{ $style }}" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
                  <div class="activity-feed-body">
                    <p class="activity-feed-text">
                      <a href="{{ route('buyer.booking-requests.show', $booking) }}"><strong>{{ $ref }}</strong></a>
                      for {{ $machineName }} ({{ $companyName }}) &middot; <span class="fw-semibold">{{ $displayStatus }}</span>
                    </p>
                    <p class="activity-feed-meta">{{ $booking->created_at?->format('d M Y, h:i A') }}</p>
                  </div>
                </li>
              @endforeach
            </ol>
          @endif
        </div>
        <div class="dashboard-card-footer">
          <span>Showing your most recent booking records.</span>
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
            <a class="shortcut-tile" href="{{ route('buyer.explore-machines') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Explore Machines</span>
                <span class="shortcut-meta d-block">Find available machines</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('buyer.booking-requests') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-inbox" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Booking Requests</span>
                <span class="shortcut-meta d-block">{{ $totalBookings }} total &middot; {{ $pendingCount }} pending &middot; {{ $expiredCount }} expired</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('buyer.accepted-bookings') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Accepted Bookings</span>
                <span class="shortcut-meta d-block">{{ $confirmedCount }} confirmed</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('buyer.ongoing-work') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Ongoing Work</span>
                <span class="shortcut-meta d-block">{{ $inProgressCount }} in progress &middot; {{ $awaitingConfirmationCount }} awaiting confirmation</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('buyer.completed-bookings') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Completed Bookings</span>
                <span class="shortcut-meta d-block">{{ $completedCount }} completed</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('buyer.profile') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-user-gear" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Profile Management</span>
                <span class="shortcut-meta d-block">Your account details</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
          </div>
        </div>
        <div class="dashboard-card-footer">
          <span>Counts reflect your real booking records.</span>
        </div>
      </section>
    </div>
  </div>
@endsection
