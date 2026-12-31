@extends('layouts.owner')

@section('title', 'Owner Dashboard - IdleMach')
@section('meta_description', 'IdleMach machine owner dashboard with real machine and booking information for the signed-in owner.')
@section('page_title', 'Dashboard')

@section('content')
  @php
    $capacityLabel = $scheduleAvailable
      ? ((int) floor($weeklyScheduleMinutes / 60)).' hrs '.($weeklyScheduleMinutes % 60).' mins/week'
      : 'Not available';
    $capacityNote = $scheduleAvailable
      ? 'Free hours this week after downtime and bookings.'
      : 'No scheduled hours for bookable machines this week.';
    $ratingLabel = $reviewCount > 0
      ? number_format((float) $averageRating, 1).' / 5 average'
      : 'No reviews yet';
    $reviewNote = $reviewCount > 0
      ? $reviewCount.' completed-booking '.\Illuminate\Support\Str::plural('review', $reviewCount)
      : 'Only completed booking reviews count.';
    $pendingNote = $pendingMachines === 1
      ? 'Includes 1 pending listing.'
      : 'Includes '.$pendingMachines.' pending listings.';
  @endphp

  <div class="dashboard-header" data-dynamic-owner-dashboard="true">
    <div>
      <p class="eyebrow">Machine owner workspace</p>
      <h1 class="dashboard-title">Owner Dashboard</h1>
      <p class="dashboard-subtitle">
        Live overview for {{ $company?->company_name ?? (auth()->user()?->name ?? 'your account') }}, with quick access to your management screens.
      </p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('machines') }}">
        <i class="fa-solid fa-store" aria-hidden="true"></i>
        View marketplace
      </a>
      <a class="btn-im btn-im-primary" href="{{ route('owner.add-machine') }}">
        <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
        Add machine
      </a>
    </div>
  </div>

  <section class="dashboard-overview" aria-labelledby="overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="overview-heading">Business overview</h2>
    </div>
    <div class="dashboard-stats-grid">
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Total Machines</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-gears" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-total-machines">{{ $totalMachines }}</p>
        <p class="stat-card-meta">{{ $pendingNote }}</p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Available Machines</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-active-machines">{{ $activeBookableMachines }}</p>
        <p class="stat-card-meta">Approved and active for new requests</p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Scheduled Capacity</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-solid fa-clock" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-available-capacity">{{ $capacityLabel }}</p>
        <p class="stat-card-meta">{{ $capacityNote }}</p>
      </div>

      <div class="stat-card {{ $pendingBookingRequests > 0 ? 'stat-card-alert' : '' }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Pending Booking Requests</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-solid fa-inbox" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-pending-requests">{{ $pendingBookingRequests }}</p>
        <p class="stat-card-meta">Awaiting an owner decision</p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Confirmed Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-accepted-bookings">{{ $confirmedBookings }}</p>
        <p class="stat-card-meta">Accepted and confirmed (no payment required)</p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Ongoing Work</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-ongoing-work">{{ $ongoingWork }}</p>
        <p class="stat-card-meta">{{ $awaitingBuyerConfirmation }} awaiting buyer confirmation</p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Completed Work</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value" id="stat-owner-completed-bookings">{{ $completedWork }}</p>
        <p class="stat-card-meta">Completed bookings for your machines</p>
      </div>

      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Average Rating</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-star" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $ratingLabel }}</p>
        <p class="stat-card-meta">{{ $reviewNote }}</p>
      </div>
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
        </div>
        <div class="dashboard-card-body">
          @if ($recentActivities->isEmpty())
            <div class="empty-state" role="status">
              <div class="empty-state-icon"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i></div>
              <h3 class="h6 mb-2">No recent activity available.</h3>
              <p class="text-muted mb-0">Activity will appear here when your machines or bookings change.</p>
            </div>
          @else
            <ol class="activity-feed-list">
              @foreach ($recentActivities as $activity)
                <li class="activity-feed-item">
                  <span class="activity-feed-icon {{ $activity['style'] }}" aria-hidden="true">
                    <i class="fa-solid {{ $activity['icon'] }}"></i>
                  </span>
                  <div class="activity-feed-body">
                    <p class="activity-feed-text">{{ $activity['text'] }}</p>
                    <p class="activity-feed-meta">{{ \Illuminate\Support\Carbon::parse($activity['at'])->format('d M Y, h:i A') }}</p>
                  </div>
                </li>
              @endforeach
            </ol>
          @endif
        </div>
        <div class="dashboard-card-footer">
          <span>Shows recent machine and booking records only.</span>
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
            <a class="shortcut-tile" href="{{ route('owner.machines') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-gears" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">My Machines</span>
                <span class="shortcut-meta d-block">{{ $totalMachines }} {{ \Illuminate\Support\Str::plural('listing', $totalMachines) }}</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('owner.booking-requests') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-inbox" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Booking Requests</span>
                <span class="shortcut-meta d-block">{{ $pendingBookingRequests }} pending &middot; {{ $expiredCount }} expired</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('owner.accepted-bookings') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Accepted Bookings</span>
                <span class="shortcut-meta d-block">{{ $confirmedBookings }} confirmed</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('owner.ongoing-work') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Ongoing Work</span>
                <span class="shortcut-meta d-block">{{ $ongoingWork }} in progress</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('owner.completed-work') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Completed Work</span>
                <span class="shortcut-meta d-block">{{ $completedWork }} completed</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
            <a class="shortcut-tile" href="{{ route('owner.company-profile') }}">
              <span class="shortcut-icon"><i class="fa-solid fa-building" aria-hidden="true"></i></span>
              <span class="shortcut-info">
                <span class="shortcut-title d-block">Company Profile</span>
                <span class="shortcut-meta d-block">Business details</span>
              </span>
              <i class="fa-solid fa-arrow-right shortcut-arrow" aria-hidden="true"></i>
            </a>
          </div>
        </div>
        <div class="dashboard-card-footer">
          <span>Counts reflect your real records.</span>
        </div>
      </section>
    </div>
  </div>
  <section class="dashboard-card mt-4">
    <div class="dashboard-card-body">
      <h2 class="dashboard-card-title">Weekly capacity · {{ $week->format('d M') }} – {{ $week->addDays(6)->format('d M Y') }} IST</h2>
      <p>Hours for approved, active machines. Utilization is booked time as a share of scheduled hours after downtime.</p>
      <div class="table-responsive" tabindex="0" role="region" aria-label="Weekly capacity table">
        <table class="table align-middle">
          <thead><tr><th>Machine</th><th>Scheduled</th><th>Unavailable</th><th>Booked</th><th>Free</th><th>Utilization</th></tr></thead>
          <tbody>
          @foreach($capacityRows as $row)
            <tr><th scope="row">{{ $row['name'] }}</th>
            @if(!$row['scheduled'])
              <td colspan="5">No scheduled hours</td>
            @else
              @foreach(['scheduled','unavailable','booked','available'] as $key)
                <td>{{ round($row[$key]/3600, 2) }}</td>
              @endforeach
              @php $net = $row['booked'] + $row['available']; @endphp
              <td>@if($net)
                <progress aria-label="{{ $row['name'] }} utilization" max="{{ $net }}" value="{{ $row['booked'] }}"></progress>
                {{ round(100*$row['booked']/$net,1) }}%
              @else — @endif</td>
            @endif
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    </div>
  </section>
@endsection
