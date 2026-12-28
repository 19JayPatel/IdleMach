@extends('layouts.buyer')

@section('title', 'Accepted Bookings - IdleMach Buyer')
@section('meta_description', 'Your accepted and confirmed bookings on IdleMach.')
@section('page_title', 'Accepted Bookings')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My bookings</p>
      <h1 class="dashboard-title">Accepted Bookings</h1>
      <p class="dashboard-subtitle">Bookings accepted or confirmed by the machine owner. No payment is required in this workflow.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('buyer.booking-requests') }}">
        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
        All booking requests
      </a>
    </div>
  </div>

  @php
    $legacyAcceptedCount = (int) ($statusCounts[\App\Models\Booking::STATUS_ACCEPTED] ?? 0);
    $confirmedCount = (int) ($statusCounts[\App\Models\Booking::STATUS_CONFIRMED] ?? 0);
    $estimatedValue = $bookings->getCollection()->sum('total_amount');
  @endphp

  <section class="dashboard-overview" aria-labelledby="accepted-overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="accepted-overview-heading">Accepted overview</h2>
    </div>
    <div class="dashboard-stats-grid">
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Accepted (legacy)</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $legacyAcceptedCount }}</p>
        <p class="stat-card-meta">Legacy accepted records</p>
      </div>
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Confirmed Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $confirmedCount }}</p>
        <p class="stat-card-meta">Confirmed by owner acceptance</p>
      </div>
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Estimated Value (this page)</p>
          <span class="stat-card-icon stat-icon-payments"><i class="fa-solid fa-indian-rupee-sign" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">Rs. {{ number_format((float) $estimatedValue, 2) }}</p>
        <p class="stat-card-meta">Estimated booking amount</p>
      </div>
    </div>
  </section>

  <section class="dashboard-card" id="accepted-bookings" aria-labelledby="accepted-bookings-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="accepted-bookings-heading">
        <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
        Accepted and confirmed bookings
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('record', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body">
      @if ($bookings->isEmpty())
        <div class="empty-state" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No accepted bookings yet</h3>
          <p class="empty-state-text">When an owner accepts your request, it will appear here as confirmed.</p>
          <a class="btn-im btn-im-outline" href="{{ route('buyer.booking-requests') }}">View booking requests</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Accepted bookings table">
          <table class="im-table table-buyer-accepted">
            <thead>
              <tr>
                <th scope="col">Booking ID</th>
                <th scope="col">Machine</th>
                <th scope="col">Machine owner</th>
                <th scope="col">Booking date</th>
                <th scope="col">Duration</th>
                <th scope="col">Estimated amount</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($bookings as $booking)
                @php
                  $machine = $booking->machine;
                  $image = $machine?->images?->first()?->url();
                  $status = (string) $booking->status;
                  $badgeClass = $status === \App\Models\Booking::STATUS_CONFIRMED ? 'status-confirmed' : 'status-accepted';
                @endphp
                <tr>
                  <td>
                    <p class="table-cell-title mb-0">{{ $booking->booking_number }}</p>
                    <span class="table-cell-id">{{ $booking->displayStatusLabel() }}</span>
                  </td>
                  <td>
                    <div class="machine-name-cell">
                      @if ($image)
                        <img class="machine-thumb" src="{{ $image }}" alt="{{ $machine->name }}" width="48" height="48" loading="lazy">
                      @else
                        <span class="machine-thumb" aria-hidden="true"></span>
                      @endif
                      <div>
                        <p class="table-cell-title mb-0">{{ $machine?->name ?? 'Machine unavailable' }}</p>
                        <span class="table-cell-subtext d-block">{{ $machine?->machine_type }}</span>
                      </div>
                    </div>
                  </td>
                  <td>
                    {{ $machine?->company?->company_name ?? '—' }}
                    @if ($machine?->company?->city)
                      <span class="d-block table-cell-subtext">{{ $machine->company->city }}</span>
                    @endif
                  </td>
                  <td>{{ $booking->required_date?->format('d M Y') }}</td>
                  <td>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</td>
                  <td>Rs. {{ number_format((float) $booking->total_amount, 2) }}</td>
                  <td>
                    <span class="status-badge {{ $badgeClass }}">
                      <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
                      {{ $booking->displayStatusLabel() }}
                    </span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('buyer.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> View details
                      </a>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="mt-3">{{ $bookings->links() }}</div>
        <p class="small text-muted mt-3 mb-0">Confirmed bookings are ready for work scheduling. No payment is collected through the platform.</p>
      @endif
    </div>
  </section>
@endsection
