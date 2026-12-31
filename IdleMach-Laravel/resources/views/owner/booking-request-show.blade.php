@extends('layouts.owner')

@section('title', 'Booking Request Details - IdleMach Owner')
@section('meta_description', 'Review a booking request and take action.')
@section('page_title', 'Booking Request Details')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Booking request</p>
      <h1 class="dashboard-title">Booking Request Details</h1>
      <p class="dashboard-subtitle">Review the request and take the next action. Booking times are {{ \App\Support\BookingTime::label() }} business-local times.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('owner.booking-requests') }}">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        Back to requests
      </a>
    </div>
  </div>

  @if (session('booking_status'))
    <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
  @endif
  @if ($errors->any())
    <div class="alert alert-danger" role="alert">
      <p class="mb-1 fw-semibold">Action could not be completed:</p>
      <ul class="mb-0 ps-3">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  @php
    $machine = $booking->machine;
    $status = $booking->isOverdue() ? 'expired' : (string) $booking->status;
    $displayStatus = $booking->displayStatusLabel();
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
    $start = \App\Support\BookingTime::parseStart($booking->required_date->toDateString(), substr((string) $booking->start_time, 0, 5));
    $canStartWork = $status === \App\Models\Booking::STATUS_CONFIRMED && $booking->work_started_at === null && $start !== null && ! $start->greaterThan(\App\Support\BookingTime::now());
  @endphp

  <section class="dashboard-card">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title">
        <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
        {{ $booking->booking_number }}
      </h2>
      <span class="status-badge {{ $badgeClass }}">{{ $displayStatus }}</span>
    </div>
    <div class="dashboard-card-body">
      <div class="row g-4">
        <div class="col-lg-6">
          <h3 class="h6">Buyer</h3>
          <dl class="detail-spec-list">
            <div><dt>Name</dt><dd>{{ $booking->buyer?->name ?? 'Buyer' }}</dd></div>
            <div><dt>Email</dt><dd>{{ $booking->buyer?->email ?? '—' }}</dd></div>
          </dl>

          <h3 class="h6 mt-4">Machine</h3>
          <dl class="detail-spec-list">
            <div><dt>Machine</dt><dd>{{ $machine?->name ?? 'Machine' }}</dd></div>
            <div><dt>Machine code</dt><dd>{{ $machine?->machine_code ?? '—' }}</dd></div>
            <div><dt>Company</dt><dd>{{ $machine?->company?->company_name ?? '—' }}</dd></div>
          </dl>
        </div>
        <div class="col-lg-6">
          <h3 class="h6">Schedule &amp; price</h3>
          <dl class="detail-spec-list">
            <div><dt>Booking date</dt><dd>{{ $booking->required_date?->format('d M Y') }}</dd></div>
            <div><dt>Start time</dt><dd>{{ \App\Support\BookingTime::display($booking->start_time) }}</dd></div>
            <div><dt>End time</dt><dd>{{ \App\Support\BookingTime::display($booking->end_time) }}</dd></div>
            <div><dt>Duration</dt><dd>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</dd></div>
            <div><dt>Hourly rate</dt><dd>Rs. {{ number_format((float) $booking->hourly_rate, 2) }}</dd></div>
            <div><dt>Estimated total</dt><dd>Rs. {{ number_format((float) $booking->total_amount, 2) }}</dd></div>
            <div><dt>Submitted</dt><dd>{{ $booking->created_at?->format('d M Y, h:i A') }}</dd></div>
          </dl>
        </div>
      </div>

      <hr>
      <h3 class="h6">Work details</h3>
      <dl class="detail-spec-list">
        <div><dt>Work description</dt><dd>{{ $booking->work_description }}</dd></div>
        <div><dt>Material</dt><dd>{{ $booking->material ?: '-' }}</dd></div>
        <div><dt>Quantity</dt><dd>{{ $booking->quantity !== null ? rtrim(rtrim(number_format((float) $booking->quantity, 2, '.', ''), '0'), '.') : '-' }}</dd></div>
        <div><dt>Special requirements</dt><dd>{{ $booking->special_requirements ?: '-' }}</dd></div>
      </dl>

      <hr>
      <h3 class="h6">Lifecycle</h3>
      <dl class="detail-spec-list">
        <div><dt>Accepted at</dt><dd>{{ $booking->accepted_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Work started</dt><dd>{{ $booking->work_started_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Work finished</dt><dd>{{ $booking->work_completed_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Buyer confirmed completion</dt><dd>{{ $booking->completion_confirmed_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Cancelled/Rejected at</dt><dd>{{ $booking->cancelled_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
        <div><dt>Reason</dt><dd>{{ $booking->cancellation_reason ?: '-' }}</dd></div>
      </dl>

      <div class="d-flex flex-wrap gap-2 mt-4">
        @if ($status === \App\Models\Booking::STATUS_PENDING)
          @if($booking->created_at)
            <p>Respond before {{ $booking->created_at->copy()->addDay()->timezone(config('app.booking_timezone'))->format('d M Y, h:i A') }} IST.</p>
          @endif
          <form method="POST" action="{{ route('owner.booking-requests.accept', $booking) }}" onsubmit="return confirm('Accept this booking request? It will be confirmed immediately (no payment required).');">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-im btn-im-primary">
              <i class="fa-solid fa-check" aria-hidden="true"></i> Accept &amp; Confirm
            </button>
          </form>

          <details class="d-inline-block">
            <summary class="btn-im btn-im-outline text-danger" style="cursor:pointer; list-style:none;">
              <i class="fa-solid fa-xmark" aria-hidden="true"></i> Reject
            </summary>
            <form method="POST" action="{{ route('owner.booking-requests.reject', $booking) }}" class="mt-2 p-3 border rounded bg-light" style="min-width:min(420px, 100%);">
              @csrf
              @method('PATCH')
              <label class="form-label" for="rejection_reason">Rejection reason <span class="text-danger">*</span></label>
              <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="3" maxlength="1000" required>{{ old('rejection_reason') }}</textarea>
              <div class="mt-2 d-flex gap-2">
                <button type="submit" class="btn-im btn-im-outline text-danger">Submit rejection</button>
              </div>
            </form>
          </details>
        @endif

        @if ($canStartWork)
          <form method="POST" action="{{ route('owner.booking-requests.start-work', $booking) }}" onsubmit="return confirm('Start work for this booking now?');">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-im btn-im-primary">
              <i class="fa-solid fa-play" aria-hidden="true"></i> Start work
            </button>
          </form>
        @elseif ($status === \App\Models\Booking::STATUS_CONFIRMED && $booking->work_started_at === null)
          <span class="text-muted small align-self-center">Work can be started at or after the scheduled start time.</span>
        @endif

        @if ($status === \App\Models\Booking::STATUS_IN_PROGRESS && $booking->work_started_at !== null && $booking->work_completed_at === null)
          <form method="POST" action="{{ route('owner.booking-requests.finish-work', $booking) }}" onsubmit="return confirm('Mark this work as finished? The buyer will need to confirm completion.');">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-im btn-im-primary">
              <i class="fa-solid fa-flag-checkered" aria-hidden="true"></i> Mark work finished
            </button>
          </form>
        @endif

        @if ($status === \App\Models\Booking::STATUS_IN_PROGRESS && $booking->work_completed_at !== null && $booking->completion_confirmed_at === null)
          <span class="status-badge status-pending">Waiting for buyer confirmation</span>
        @endif
      </div>

      <p class="small text-muted mt-3 mb-0">Estimated amount shown is the booking request snapshot. No payment is collected or required in this workflow.</p>
    </div>
  </section>
  @include('shared.booking-documents', ['role' => 'owner'])
  @if ($status === \App\Models\Booking::STATUS_COMPLETED && $booking->review)
    <section class="dashboard-card mt-4">
      <div class="dashboard-card-header"><h2 class="dashboard-card-title">Buyer review</h2></div>
      <div class="dashboard-card-body">
        <p class="fw-semibold">Rating: {{ $booking->review->rating }} / 5</p>
        <p class="text-break mb-0">{{ $booking->review->comment ?: 'No written comment.' }}</p>
      </div>
    </section>
  @endif
  @include('shared.reschedule')
@endsection
