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
      @php
        $statusCards = [
          ['label' => 'All requests', 'count' => $bookings->total()],
          ['label' => 'Pending', 'count' => (int) ($statusCounts[\App\Models\Booking::STATUS_PENDING] ?? 0)],
          ['label' => 'Confirmed (incl. legacy)', 'count' => (int) ($statusCounts[\App\Models\Booking::STATUS_CONFIRMED] ?? 0) + (int) ($statusCounts[\App\Models\Booking::STATUS_ACCEPTED] ?? 0)],
          ['label' => 'In progress', 'count' => $activeInProgressCount],
          ['label' => 'Awaiting Buyer Confirmation', 'count' => $awaitingConfirmationCount],
          ['label' => 'Completed', 'count' => (int) ($statusCounts[\App\Models\Booking::STATUS_COMPLETED] ?? 0)],
          ['label' => 'Rejected', 'count' => (int) ($statusCounts[\App\Models\Booking::STATUS_REJECTED] ?? 0)],
          ['label' => 'Expired', 'count' => (int) ($statusCounts[\App\Models\Booking::STATUS_EXPIRED] ?? 0)],
          ['label' => 'Cancelled', 'count' => (int) ($statusCounts[\App\Models\Booking::STATUS_CANCELLED] ?? 0)],
        ];
      @endphp
      <div class="buyer-status-grid" aria-label="Booking status summary">
        @foreach ($statusCards as $card)
          <div class="buyer-status-filter" aria-label="{{ $card['label'] }} count">
            <span>{{ $card['label'] }}</span>
            <strong>{{ $card['count'] }}</strong>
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
            <colgroup>
              <col class="col-booking-id">
              <col class="col-machine">
              <col class="col-owner">
              <col class="col-date">
              <col class="col-hours">
              <col class="col-amount">
              <col class="col-status">
              <col class="col-actions">
            </colgroup>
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
                  $display = $booking->displayStatusLabel();
                  $badgeClass = match ($display) {
                    'Completed', 'Confirmed' => 'status-confirmed',
                    'Awaiting Buyer Confirmation' => 'status-payment-pending',
                    'Rejected' => 'status-rejected',
                    'Cancelled', 'Expired' => 'status-cancelled',
                    'In Progress' => 'status-in-progress',
                    default => 'status-pending',
                  };
                  $icon = match ($display) {
                    'Completed', 'Confirmed' => 'fa-circle-check',
                    'Awaiting Buyer Confirmation' => 'fa-clipboard-check',
                    'Rejected', 'Cancelled' => 'fa-circle-xmark',
                    'In Progress' => 'fa-screwdriver-wrench',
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
                    <span class="table-cell-owner">{{ $machine?->company?->company_name ?? 'Company unavailable' }}</span>
                    @if ($machine?->company?->city)
                      <span class="d-block table-cell-subtext">{{ $machine->company->city }}</span>
                    @endif
                  </td>
                  <td>{{ $booking->required_date?->format('d M Y') }}</td>
                  <td>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</td>
                  <td>
                    Rs. {{ number_format((float) $booking->total_amount, 2) }}
                    <span class="d-block table-cell-subtext">{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hrs × Rs. {{ number_format((float) $booking->hourly_rate, 2) }}</span>
                  </td>
                  <td>
                    <span class="status-badge {{ $badgeClass }}">
                      <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                      {{ $display }}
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

        <div class="booking-pagination mt-3">
          {{ $bookings->onEachSide(1)->links('pagination::bootstrap-5') }}
        </div>
      @endif

      <p class="small text-muted mt-3 mb-0">
        Status is updated by the system workflow. Pending booking requests reserve the requested time slot until the owner accepts or rejects the request, or the buyer cancels it. Accepted requests are confirmed immediately without online payment.
      </p>
    </div>
  </section>
@endsection
