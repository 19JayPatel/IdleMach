@extends('layouts.buyer')

@section('title', 'Booking Details - IdleMach Buyer')
@section('meta_description', 'Booking request details.')
@section('page_title', 'Booking Details')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Booking request</p>
      <h1 class="dashboard-title">Booking Details</h1>
      <p class="dashboard-subtitle">Review the details of your booking request. Booking dates and times are {{ \App\Support\BookingTime::label() }} business-local times.</p>
    </div>
    <div class="dashboard-header-actions">
      <a class="btn-im btn-im-outline" href="{{ route('buyer.booking-requests') }}">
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
      <ul class="mb-0 ps-3">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
  @endif

  @php
    $machine = $booking->machine;
    $image = $machine?->images?->first()?->url();
    $status = $booking->isOverdue() ? 'expired' : (string) $booking->status;
    $displayStatus = $booking->displayStatusLabel();
  @endphp

  <section class="dashboard-card">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title">
        <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
        {{ $booking->booking_number }}
      </h2>
      <span class="status-badge {{ match($status){'pending'=>'status-pending','accepted'=>'status-accepted','payment_pending'=>'status-payment-pending','confirmed'=>'status-confirmed','in_progress'=>'status-in-progress','completed'=>'status-completed','rejected'=>'status-rejected','cancelled','expired'=>'status-cancelled',default=>'status-pending'} }}">
        {{ $displayStatus }}
      </span>
    </div>
    <div class="dashboard-card-body">
      <div class="row g-4">
        <div class="col-lg-6">
          <h3 class="h6">Machine</h3>
          <div class="machine-name-cell mb-3">
            @if ($image)
              <img class="machine-thumb" src="{{ $image }}" alt="{{ $machine->name }}" width="64" height="64" loading="lazy">
            @endif
            <div>
              <p class="table-cell-title mb-0">{{ $machine?->name ?? 'Machine unavailable' }}</p>
              <span class="table-cell-subtext d-block">{{ $machine?->machine_type }}</span>
              <span class="table-cell-subtext d-block">{{ $machine?->company?->company_name }}</span>
            </div>
          </div>
          <dl class="detail-spec-list">
            <div><dt>Booking date</dt><dd>{{ $booking->required_date?->format('d M Y') }}</dd></div>
            <div><dt>Start time</dt><dd>{{ \App\Support\BookingTime::display($booking->start_time) }}</dd></div>
            <div><dt>End time</dt><dd>{{ \App\Support\BookingTime::display($booking->end_time) }}</dd></div>
            <div><dt>Duration</dt><dd>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</dd></div>
            <div><dt>Submitted</dt><dd>{{ $booking->created_at?->format('d M Y, h:i A') }}</dd></div>
          </dl>
        </div>
        <div class="col-lg-6">
          <h3 class="h6">Pricing (estimated at request time)</h3>
          <dl class="detail-spec-list">
            <div><dt>Hourly rate</dt><dd>Rs. {{ number_format((float) $booking->hourly_rate, 2) }}</dd></div>
            <div><dt>Total amount</dt><dd>Rs. {{ number_format((float) $booking->total_amount, 2) }}</dd></div>
          </dl>
          <p class="small text-muted">This is the estimated booking amount snapshot stored for this request. No payment is required in this workflow.</p>

          <h3 class="h6 mt-4">Work details</h3>
          <dl class="detail-spec-list">
            <div><dt>Work description</dt><dd>{{ $booking->work_description }}</dd></div>
            <div><dt>Material</dt><dd>{{ $booking->material ?: '—' }}</dd></div>
            <div><dt>Quantity</dt><dd>{{ $booking->quantity !== null ? rtrim(rtrim(number_format((float) $booking->quantity, 2, '.', ''), '0'), '.') : '—' }}</dd></div>
            <div><dt>Special requirements</dt><dd>{{ $booking->special_requirements ?: '—' }}</dd></div>
          </dl>
        </div>
      </div>

      <div class="dashboard-demo-banner mt-3" role="note">
        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <div>
          <strong>Status: {{ $displayStatus }}.</strong>
          @if ($status === \App\Models\Booking::STATUS_PENDING)
            Your request has been submitted and is waiting for owner review.
            @if($booking->created_at)
              It expires {{ $booking->created_at->copy()->addDay()->timezone(config('app.booking_timezone'))->format('d M Y, h:i A') }} IST.
            @endif
          @elseif ($status === \App\Models\Booking::STATUS_CONFIRMED)
            The owner accepted your request. The booking is confirmed and no payment is required.
          @elseif ($status === \App\Models\Booking::STATUS_IN_PROGRESS && $booking->work_completed_at === null)
            Work is in progress.
          @elseif ($status === \App\Models\Booking::STATUS_IN_PROGRESS && $booking->work_completed_at !== null && $booking->completion_confirmed_at === null)
            The owner marked work as finished. Please confirm completion if the work is done.
          @elseif ($status === \App\Models\Booking::STATUS_COMPLETED)
            This booking is completed.
          @elseif ($status === \App\Models\Booking::STATUS_REJECTED)
            This request was rejected.
            @if ($booking->cancellation_reason)
              <div class="mt-1"><strong>Reason:</strong> {{ $booking->cancellation_reason }}</div>
            @endif
          @elseif ($status === \App\Models\Booking::STATUS_CANCELLED)
            This request was cancelled.
          @elseif ($status === 'expired')
            This request expired after 24 hours without an owner response.
          @elseif ($status === \App\Models\Booking::STATUS_ACCEPTED || $status === \App\Models\Booking::STATUS_PAYMENT_PENDING)
            This booking is in a legacy workflow state from before the payment-free flow. Please contact support/admin if it needs attention.
          @else
            This booking is being handled by the system workflow.
          @endif
        </div>
      </div>

      <div class="d-flex flex-wrap gap-2 mt-4">
        @if ($status === \App\Models\Booking::STATUS_PENDING)
          <form method="POST" action="{{ route('buyer.booking-requests.cancel', $booking) }}" onsubmit="return confirm('Cancel this pending booking request?');">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-im btn-im-outline text-danger">
              <i class="fa-solid fa-ban" aria-hidden="true"></i> Cancel request
            </button>
          </form>
        @endif

        @if ($status === \App\Models\Booking::STATUS_IN_PROGRESS && $booking->work_completed_at !== null && $booking->completion_confirmed_at === null)
          <form method="POST" action="{{ route('buyer.booking-requests.confirm-completion', $booking) }}" onsubmit="return confirm('Confirm that the work is completed? This will finalize the booking.');">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn-im btn-im-primary">
              <i class="fa-solid fa-circle-check" aria-hidden="true"></i> Confirm completion
            </button>
          </form>
        @endif
      </div>

    </div>
  </section>
  @include('shared.booking-documents', ['role' => 'buyer'])

  @if ($status === \App\Models\Booking::STATUS_COMPLETED)
    <section class="dashboard-card mt-4" id="booking-review" aria-labelledby="booking-review-heading">
      <div class="dashboard-card-header">
        <h2 class="dashboard-card-title" id="booking-review-heading"><i class="fa-solid fa-star" aria-hidden="true"></i> Review</h2>
      </div>
      <div class="dashboard-card-body">
        @if ($booking->review)
          <p class="fw-semibold">Your submitted rating: {{ $booking->review->rating }} / 5</p>
          <p class="text-break mb-0">{{ $booking->review->comment ?: 'No written comment.' }}</p>
        @else
          <form method="POST" action="{{ route('buyer.booking-requests.review.store', $booking) }}">
            @csrf
            <div class="mb-3">
              <label class="form-label" for="rating">Overall rating</label>
              <select class="form-select @error('rating') is-invalid @enderror" name="rating" id="rating" required>
                <option value="">Select a rating</option>
                @for ($rating = 5; $rating >= 1; $rating--)
                  <option value="{{ $rating }}" @selected((string) old('rating') === (string) $rating)>{{ $rating }} / 5</option>
                @endfor
              </select>
              @error('rating')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="mb-3">
              <label class="form-label" for="comment">Comment (optional)</label>
              <textarea class="form-control @error('comment') is-invalid @enderror" name="comment" id="comment" maxlength="2000" rows="4">{{ old('comment') }}</textarea>
              @error('comment')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <p class="small text-muted">Your rating and comment may appear publicly on the machine listing. Reviews cannot be edited after submission.</p>
            <button type="submit" class="btn-im btn-im-primary">Submit review</button>
          </form>
        @endif
      </div>
    </section>
  @endif
  @include('shared.reschedule')
@endsection
