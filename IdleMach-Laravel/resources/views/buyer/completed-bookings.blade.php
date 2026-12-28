@extends('layouts.buyer')

@section('title', 'Completed Bookings - IdleMach Buyer')
@section('meta_description', 'Your completed bookings on IdleMach.')
@section('page_title', 'Completed Bookings')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My bookings</p>
      <h1 class="dashboard-title">Completed Bookings</h1>
      <p class="dashboard-subtitle">Bookings that have been finished by the owner and confirmed by you.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('buyer.booking-requests') }}">
        <i class="fa-solid fa-inbox" aria-hidden="true"></i>
        All booking requests
      </a>
    </div>
  </div>

  @php
    $estimatedValue = $bookings->getCollection()->sum('total_amount');
  @endphp

  <section class="dashboard-overview" aria-labelledby="completed-overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="completed-overview-heading">Completion overview</h2>
    </div>
    <div class="dashboard-stats-grid">
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Completed Bookings</p>
          <span class="stat-card-icon stat-icon-bookings"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $bookings->total() }}</p>
        <p class="stat-card-meta">Finished work records</p>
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

  <section class="dashboard-card" id="completed-work" aria-labelledby="completed-bookings-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="completed-bookings-heading">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        Completed bookings
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('record', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body">
      @if ($bookings->isEmpty())
        <div class="empty-state" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No completed bookings yet</h3>
          <p class="empty-state-text">Completed bookings will appear here after work is finished and confirmed.</p>
          <a class="btn-im btn-im-outline" href="{{ route('buyer.ongoing-work') }}">View ongoing work</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Completed bookings table">
          <table class="im-table table-buyer-completed">
            <thead>
              <tr>
                <th scope="col">Booking ID</th>
                <th scope="col">Machine</th>
                <th scope="col">Machine owner</th>
                <th scope="col">Work started</th>
                <th scope="col">Completed</th>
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
                @endphp
                <tr>
                  <td>
                    <p class="table-cell-title mb-0">{{ $booking->booking_number }}</p>
                    <span class="table-cell-id">{{ $booking->required_date?->format('d M Y') }}</span>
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
                  <td>{{ $machine?->company?->company_name ?? '—' }}</td>
                  <td>{{ $booking->work_started_at?->format('d M Y') ?? '—' }}</td>
                  <td>{{ ($booking->completion_confirmed_at ?? $booking->work_completed_at)?->format('d M Y') ?? '—' }}</td>
                  <td>Rs. {{ number_format((float) $booking->total_amount, 2) }}</td>
                  <td>
                    <span class="status-badge status-completed">
                      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                      Completed
                    </span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('buyer.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> View details
                      </a>
                      @if ($booking->review)
                        <span class="small text-muted">Reviewed</span>
                      @else
                        <a class="btn-im btn-im-primary btn-im-sm" href="{{ route('buyer.booking-requests.show', $booking) }}#booking-review">Write review</a>
                      @endif
                    </div>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
        <div class="mt-3">{{ $bookings->links() }}</div>
      @endif
    </div>
  </section>
@endsection
