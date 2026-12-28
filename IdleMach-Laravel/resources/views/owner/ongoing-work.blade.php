@extends('layouts.owner')

@section('title', 'Ongoing Work - IdleMach Owner')
@section('meta_description', 'Active owner bookings currently in progress.')
@section('page_title', 'Ongoing Work')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Bookings</p>
      <h1 class="dashboard-title">Ongoing Work</h1>
      <p class="dashboard-subtitle">Bookings currently in progress. Mark work finished when the job is done; the buyer will then confirm completion.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('owner.accepted-bookings') }}">
        <i class="fa-solid fa-calendar-check" aria-hidden="true"></i>
        Accepted bookings
      </a>
    </div>
  </div>

  @if (session('booking_status'))
    <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif

  <section class="dashboard-card" id="ongoing-work" aria-labelledby="ongoing-work-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="ongoing-work-heading">
        <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
        Ongoing work
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('booking', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body dashboard-card-body-flush">
      @if ($bookings->isEmpty())
        <div class="empty-state m-3" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No ongoing work</h3>
          <p class="empty-state-text">When you start work on a confirmed booking, it will appear here.</p>
          <a class="btn-im btn-im-outline" href="{{ route('owner.accepted-bookings') }}">View accepted bookings</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Ongoing work table">
          <table class="im-table table-ongoing">
            <thead>
              <tr>
                <th scope="col">Booking</th>
                <th scope="col">Buyer</th>
                <th scope="col">Machine</th>
                <th scope="col">Schedule</th>
                <th scope="col">Started</th>
                <th scope="col">Status</th>
                <th scope="col">Actions</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($bookings as $booking)
                @php $awaiting = $booking->work_completed_at !== null && $booking->completion_confirmed_at === null; @endphp
                <tr>
                  <td>
                    <p class="table-cell-title mb-0">{{ $booking->booking_number }}</p>
                    <span class="table-cell-id">₹{{ number_format((float) $booking->total_amount, 2) }} (est.)</span>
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
                  <td>{{ $booking->work_started_at?->format('d M Y, h:i A') ?? '—' }}</td>
                  <td>
                    <span class="status-badge {{ $awaiting ? 'status-payment-pending' : 'status-in-progress' }}">
                      <i class="fa-solid {{ $awaiting ? 'fa-clipboard-check' : 'fa-screwdriver-wrench' }}" aria-hidden="true"></i>
                      {{ $booking->displayStatusLabel() }}
                    </span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('owner.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> View
                      </a>
                      @if (! $awaiting)
                        <form method="POST" action="{{ route('owner.booking-requests.finish-work', $booking) }}" onsubmit="return confirm('Mark this work as finished? The buyer will need to confirm completion.');">
                          @csrf
                          @method('PATCH')
                          <button type="submit" class="btn-im btn-im-primary btn-im-sm">
                            <i class="fa-solid fa-flag-checkered" aria-hidden="true"></i> Mark finished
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
          <span>After you mark work finished, the booking waits for buyer confirmation before it becomes completed.</span>
        </div>
      @endif
    </div>
  </section>
@endsection
