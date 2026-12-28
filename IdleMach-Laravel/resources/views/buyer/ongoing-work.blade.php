@extends('layouts.buyer')

@section('title', 'Ongoing Work - IdleMach Buyer')
@section('meta_description', 'Your in-progress bookings on IdleMach.')
@section('page_title', 'Ongoing Work')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My bookings</p>
      <h1 class="dashboard-title">Ongoing Work</h1>
      <p class="dashboard-subtitle">Bookings currently in progress. When the owner marks work finished, you can confirm completion here.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('buyer.completed-bookings') }}">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        Completed bookings
      </a>
    </div>
  </div>

  @if (session('booking_status'))
    <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger" role="alert"><ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
  @endif

  @php
    $activeJobs = $bookings->total();
    $awaitingCount = $awaitingConfirmationCount ?? 0;
    $hours = $bookings->getCollection()->sum('required_hours');
    $estimatedValue = $bookings->getCollection()->sum('total_amount');
  @endphp

  <section class="dashboard-overview" aria-labelledby="ongoing-overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="ongoing-overview-heading">Active work overview</h2>
    </div>
    <div class="dashboard-stats-grid">
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Active Jobs</p>
          <span class="stat-card-icon stat-icon-machines"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $activeJobs }}</p>
        <p class="stat-card-meta">Work currently in progress</p>
      </div>
      <div class="stat-card {{ $awaitingCount > 0 ? 'stat-card-alert' : '' }}">
        <div class="stat-card-head">
          <p class="stat-card-label">Awaiting Your Confirmation</p>
          <span class="stat-card-icon stat-icon-approvals"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">{{ $awaitingCount }}</p>
        <p class="stat-card-meta">Owner marked finished</p>
      </div>
      <div class="stat-card">
        <div class="stat-card-head">
          <p class="stat-card-label">Estimated Value (this page)</p>
          <span class="stat-card-icon stat-icon-payments"><i class="fa-solid fa-indian-rupee-sign" aria-hidden="true"></i></span>
        </div>
        <p class="stat-card-value">Rs. {{ number_format((float) $estimatedValue, 2) }}</p>
        <p class="stat-card-meta">{{ rtrim(rtrim(number_format((float) $hours, 2, '.', ''), '0'), '.') }} hours on this page</p>
      </div>
    </div>
  </section>

  <section class="dashboard-card" id="ongoing-work" aria-labelledby="ongoing-work-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="ongoing-work-heading">
        <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
        Work in progress
      </h2>
      <div class="dashboard-card-actions">
        <span class="text-muted small">{{ $bookings->total() }} {{ Str::plural('booking', $bookings->total()) }}</span>
      </div>
    </div>
    <div class="dashboard-card-body">
      @if ($bookings->isEmpty())
        <div class="empty-state" role="status">
          <div class="empty-state-icon"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i></div>
          <h3 class="empty-state-title">No ongoing work</h3>
          <p class="empty-state-text">When an owner starts work on a confirmed booking, it will appear here.</p>
          <a class="btn-im btn-im-outline" href="{{ route('buyer.accepted-bookings') }}">View accepted bookings</a>
        </div>
      @else
        <div class="table-responsive" tabindex="0" role="region" aria-label="Ongoing work table">
          <table class="im-table table-buyer-ongoing">
            <thead>
              <tr>
                <th scope="col">Booking ID</th>
                <th scope="col">Machine</th>
                <th scope="col">Machine owner</th>
                <th scope="col">Work started</th>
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
                  $awaiting = $booking->work_completed_at !== null && $booking->completion_confirmed_at === null;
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
                  <td>{{ $booking->work_started_at?->format('d M Y, h:i A') ?? '—' }}</td>
                  <td>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</td>
                  <td>Rs. {{ number_format((float) $booking->total_amount, 2) }}</td>
                  <td>
                    <span class="status-badge {{ $awaiting ? 'status-payment-pending' : 'status-in-progress' }}">
                      <i class="fa-solid {{ $awaiting ? 'fa-clipboard-check' : 'fa-screwdriver-wrench' }}" aria-hidden="true"></i>
                      {{ $booking->displayStatusLabel() }}
                    </span>
                  </td>
                  <td>
                    <div class="table-actions">
                      <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('buyer.booking-requests.show', $booking) }}">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i> View
                      </a>
                      @if ($awaiting)
                        <form method="POST" action="{{ route('buyer.booking-requests.confirm-completion', $booking) }}" onsubmit="return confirm('Confirm that the work is completed?');">
                          @csrf
                          @method('PATCH')
                          <button type="submit" class="btn-im btn-im-primary btn-im-sm">
                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Confirm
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
        <div class="mt-3">{{ $bookings->links() }}</div>
        <p class="small text-muted mt-3 mb-0">Confirm completion only after the owner has marked work as finished and you are satisfied the work is done.</p>
      @endif
    </div>
  </section>
@endsection
