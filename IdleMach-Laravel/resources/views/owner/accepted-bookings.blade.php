@extends('layouts.owner')

@section('title', 'Accepted Bookings - IdleMach Owner')
@section('meta_description', 'Confirmed owner bookings with buyer, machine, schedule, and estimated amount.')
@section('page_title', 'Accepted Bookings')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Bookings</p>
      <h1 class="dashboard-title">Accepted Bookings</h1>
      <p class="dashboard-subtitle">Confirmed bookings for your machines. No payment is required before work starts.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('owner.booking-requests') }}">
        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
        Booking requests
      </a>
    </div>
  </div>

  @if (session('booking_status'))
    <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif

  <section class="dashboard-card" id="accepted-bookings" aria-labelledby="accepted-bookings-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="accepted-bookings-heading">
        <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
        Accepted / confirmed bookings
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('record', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body dashboard-card-body-flush">
      @if ($bookings->isEmpty())
        <div class="empty-state m-3" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No accepted bookings</h3>
          <p class="empty-state-text">When you accept a pending request, it will appear here as confirmed.</p>
          <a class="btn-im btn-im-outline" href="{{ route('owner.booking-requests') }}">View booking requests</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Accepted bookings table">
          <table class="im-table table-bookings">
            <thead>
              <tr>
                <th scope="col">Booking</th>
                <th scope="col">Buyer</th>
                <th scope="col">Machine</th>
                <th scope="col">Schedule</th>
                <th scope="col">Hours / amount</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($bookings as $booking)
                <tr>
                  <td>
                    <p class="table-cell-title mb-0">{{ $booking->booking_number }}</p>
                    <span class="table-cell-id">Accepted {{ $booking->accepted_at?->format('d M Y') ?? '—' }}</span>
                  </td>
                  <td>
                    {{ $booking->buyer?->name ?? 'Buyer' }}
                    <span class="d-block table-cell-subtext">{{ $booking->buyer?->email }}</span>
                  </td>
                  <td>
                    {{ $booking->machine?->name ?? 'Machine' }}
                    <span class="d-block table-cell-subtext">{{ $booking->machine?->machine_code }}</span>
                  </td>
                  <td>
                    {{ $booking->required_date?->format('d M Y') }}
                    <span class="d-block table-cell-subtext">{{ \Carbon\Carbon::parse($booking->start_time)->format('h:i A') }} – {{ \Carbon\Carbon::parse($booking->end_time)->format('h:i A') }}</span>
                  </td>
                  <td>
                    {{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours
                    <span class="d-block table-cell-subtext">₹{{ number_format((float) $booking->total_amount, 2) }}</span>
                  </td>
                  <td>
                    <span class="status-badge status-confirmed">
                      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                      {{ $booking->displayStatusLabel() }}
                    </span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('owner.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> View
                      </a>
                      @if ($booking->status === \App\Models\Booking::STATUS_CONFIRMED)
                        <form method="POST" action="{{ route('owner.booking-requests.start-work', $booking) }}" onsubmit="return confirm('Start work for this booking?');">
                          @csrf
                          @method('PATCH')
                          <button type="submit" class="btn-im btn-im-primary btn-im-sm">
                            <i class="fa-solid fa-play" aria-hidden="true"></i> Start work
                          </button>
                        </form>
                      @endif
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="p-3">{{ $bookings->links() }}</div>
        <div class="dashboard-card-footer">
          <span>Work can be started at or after the scheduled start time. No payment step is required.</span>
        </div>
      @endif
    </div>
  </section>
@endsection
