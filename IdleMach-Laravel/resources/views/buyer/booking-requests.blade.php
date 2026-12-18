@extends('layouts.buyer')

@section('title', 'Booking Requests - IdleMach Buyer')
@section('meta_description', 'Your real booking requests on IdleMach.')
@section('page_title', 'Booking Requests')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My bookings</p>
      <h1 class="dashboard-title">Booking Requests</h1>
      <p class="dashboard-subtitle">
        Your submitted booking requests, with machine, schedule, amount, and current status.
        Booking dates and times are {{ \App\Support\BookingTime::label() }} business-local times.
      </p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('buyer.explore-machines') }}">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        Explore machines
      </a>
    </div>
  </div>

  @if (session('booking_status'))
    <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
  @endif

  <section class="dashboard-card" id="booking-requests" aria-labelledby="booking-requests-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="booking-requests-heading">
        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
        My booking requests
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('request', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body">
      <div class="buyer-status-grid" aria-label="Booking status summary">
        @foreach (['all' => $bookings->total(), 'pending' => ($statusCounts['pending'] ?? 0), 'accepted' => ($statusCounts['accepted'] ?? 0), 'payment_pending' => ($statusCounts['payment_pending'] ?? 0), 'confirmed' => ($statusCounts['confirmed'] ?? 0), 'in_progress' => ($statusCounts['in_progress'] ?? 0), 'completed' => ($statusCounts['completed'] ?? 0), 'rejected' => ($statusCounts['rejected'] ?? 0), 'cancelled' => ($statusCounts['cancelled'] ?? 0)] as $status => $count)
          <div class="buyer-status-filter" aria-label="{{ str_replace('_', ' ', ucfirst($status)) }} count">
            <span>{{ $status === 'all' ? 'All requests' : str_replace('_', ' ', ucfirst($status)) }}</span>
            <strong>{{ $count }}</strong>
          </div>
        @endforeach
      </div>

      @if ($bookings->isEmpty())
        <div class="empty-state mt-3" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-calendar-plus" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No booking requests yet</h3>
          <p class="empty-state-text">When you request a machine, your booking requests will appear here.</p>
          <a class="btn-im btn-im-primary" href="{{ route('buyer.explore-machines') }}">Explore machines</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Buyer booking requests table">
          <table class="im-table table-buyer-bookings">
            <thead>
              <tr>
                <th scope="col">Booking ID</th>
                <th scope="col">Machine</th>
                <th scope="col">Machine owner</th>
                <th scope="col">Requested date</th>
                <th scope="col">Requested hours</th>
                <th scope="col">Estimated amount</th>
                <th scope="col">Booking status</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($bookings as $booking)
                @php
                  $machine = $booking->machine;
                  $image = $machine?->images?->first()?->url();
                  $status = (string) $booking->status;
                  $badgeClass = match ($status) {
                    'pending' => 'status-pending',
                    'accepted' => 'status-accepted',
                    'payment_pending' => 'status-payment-pending',
                    'confirmed' => 'status-confirmed',
                    'in_progress' => 'status-in-progress',
                    'completed' => 'status-completed',
                    'rejected' => 'status-rejected',
                    'cancelled' => 'status-cancelled',
                    default => 'status-pending',
                  };
                  $icon = match ($status) {
                    'accepted', 'confirmed', 'completed' => 'fa-circle-check',
                    'rejected', 'cancelled' => 'fa-circle-xmark',
                    'in_progress' => 'fa-screwdriver-wrench',
                    default => 'fa-clock',
                  };
                @endphp
                <tr>
                  <td>
                    <p class="table-cell-title mb-0">{{ $booking->booking_number }}</p>
                    <span class="table-cell-id">Submitted {{ $booking->created_at?->format('d M Y') }}</span>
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
                  <td>
                    ₹{{ number_format((float) $booking->total_amount, 2) }}
                    <span class="d-block table-cell-subtext">{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hrs × ₹{{ number_format((float) $booking->hourly_rate, 2) }}</span>
                  </td>
                  <td>
                    <span class="status-badge {{ $badgeClass }}">
                      <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                      {{ str_replace('_', ' ', ucfirst($status)) }}
                    </span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('buyer.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        View details
                      </a>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <div class="mt-3">
          {{ $bookings->links() }}
        </div>
      @endif

      <p class="small text-muted mt-3 mb-0">
        Status is assigned and updated by the system workflow. Submitting a request does not confirm payment or reserve work until the booking is accepted/confirmed.
      </p>
    </div>
  </section>
@endsection
