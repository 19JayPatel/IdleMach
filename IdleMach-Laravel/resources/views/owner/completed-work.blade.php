@extends('layouts.owner')

@section('title', 'Completed Work - IdleMach Owner')
@section('meta_description', 'Completed owner bookings.')
@section('page_title', 'Completed Work')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Bookings</p>
      <h1 class="dashboard-title">Completed Work</h1>
      <p class="dashboard-subtitle">Bookings that were finished and confirmed as completed.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('owner.ongoing-work') }}">
        <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
        Ongoing work
      </a>
    </div>
  </div>

  <section class="dashboard-card" id="completed-work" aria-labelledby="completed-work-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="completed-work-heading">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        Completed work
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('record', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body dashboard-card-body-flush">
      @if ($bookings->isEmpty())
        <div class="empty-state m-3" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No completed work yet</h3>
          <p class="empty-state-text">Completed bookings will appear here after the buyer confirms completion.</p>
          <a class="btn-im btn-im-outline" href="{{ route('owner.ongoing-work') }}">View ongoing work</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Completed work table">
          <table class="im-table table-completed">
            <thead>
              <tr>
                <th scope="col">Booking</th>
                <th scope="col">Buyer</th>
                <th scope="col">Machine</th>
                <th scope="col">Completed</th>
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
                    <span class="table-cell-id">Requested {{ $booking->required_date?->format('d M Y') }}</span>
                  </td>
                  <td>
                    {{ $booking->buyer?->name ?? 'Buyer' }}
                    <span class="d-block table-cell-subtext">{{ $booking->buyer?->email }}</span>
                  </td>
                  <td>
                    {{ $booking->machine?->name ?? 'Machine' }}
                    <span class="d-block table-cell-subtext">{{ $booking->machine?->machine_code }}</span>
                  </td>
                  <td>{{ ($booking->completion_confirmed_at ?? $booking->work_completed_at)?->format('d M Y, h:i A') ?? '—' }}</td>
                  <td>
                    {{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours
                    <span class="d-block table-cell-subtext">₹{{ number_format((float) $booking->total_amount, 2) }} (est.)</span>
                  </td>
                  <td>
                    <span class="status-badge status-completed">
                      <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Completed
                    </span>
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
