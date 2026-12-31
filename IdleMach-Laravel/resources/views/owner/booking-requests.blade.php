@extends('layouts.owner')

@section('title', 'Booking Requests - IdleMach Owner')
@section('meta_description', 'Incoming booking requests for your machines.')
@section('page_title', 'Booking Requests')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Bookings</p>
      <h1 class="dashboard-title">Booking Requests</h1>
      <p class="dashboard-subtitle">
        Incoming buyer requests for your machines. Review details, accept or reject pending requests, and manage work progress.
        Booking dates and times are {{ \App\Support\BookingTime::label() }} business-local times.
      </p>
    </div>
  </div>

  @if (session('booking_status'))
    <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger" role="alert">
      <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
  @endif

  <section class="dashboard-card" id="booking-requests" aria-labelledby="booking-requests-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="booking-requests-heading">
        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
        Booking requests
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('request', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body dashboard-card-body-flush">
      @if ($bookings->isEmpty())
        <div class="empty-state m-3" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-inbox" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No booking requests yet</h3>
          <p class="empty-state-text">When buyers request your machines, their requests will appear here.</p>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Incoming booking requests table">
          <table class="im-table table-requests">
            <thead>
              <tr>
                <th scope="col">Booking ID</th>
                <th scope="col">Buyer</th>
                <th scope="col">Machine</th>
                <th scope="col">Requested date</th>
                <th scope="col">Time</th>
                <th scope="col">Hours</th>
                <th scope="col">Amount</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($bookings as $booking)
                @php
                  $status = (string) $booking->status;
                  $badgeClass = match ($status) {
                    'pending' => 'status-pending',
                    'accepted' => 'status-accepted',
                    'payment_pending' => 'status-payment-pending',
                    'confirmed' => 'status-confirmed',
                    'in_progress' => 'status-in-progress',
                    'completed' => 'status-completed',
                    'rejected' => 'status-rejected',
                    'cancelled', 'expired' => 'status-cancelled',
                    default => 'status-pending',
                  };
                  $displayStatus = $booking->displayStatusLabel();
                @endphp
                <tr>
                  <td>
                    <p class="table-cell-title mb-0">{{ $booking->booking_number }}</p>
                    <span class="table-cell-id">Submitted {{ $booking->created_at?->format('d M Y') }}</span>
                  </td>
                  <td>
                    {{ $booking->buyer?->name ?? 'Buyer' }}
                    <span class="d-block table-cell-subtext">{{ $booking->buyer?->email }}</span>
                  </td>
                  <td>
                    {{ $booking->machine?->name ?? 'Machine' }}
                    <span class="d-block table-cell-subtext">{{ $booking->machine?->machine_code }}</span>
                  </td>
                  <td>{{ $booking->required_date?->format('d M Y') }}</td>
                  <td>{{ \App\Support\BookingTime::display($booking->start_time) }} – {{ \App\Support\BookingTime::display($booking->end_time) }}</td>
                  <td>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</td>
                  <td>Rs. {{ number_format((float) $booking->total_amount, 2) }}</td>
                  <td>
                    <span class="status-badge {{ $badgeClass }}">{{ $displayStatus }}</span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('owner.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> View
                      </a>
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="p-3">{{ $bookings->links() }}</div>
      @endif
    </div>
  </section>
@endsection
