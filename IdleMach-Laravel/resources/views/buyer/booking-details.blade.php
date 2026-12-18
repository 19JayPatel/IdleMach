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

  @php
    $machine = $booking->machine;
    $image = $machine?->images?->first()?->url();
    $status = (string) $booking->status;
  @endphp

  <section class="dashboard-card">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title">
        <i class="fa-solid fa-file-lines" aria-hidden="true"></i>
        {{ $booking->booking_number }}
      </h2>
      <span class="status-badge {{ match($status){'pending'=>'status-pending','accepted'=>'status-accepted','payment_pending'=>'status-payment-pending','confirmed'=>'status-confirmed','in_progress'=>'status-in-progress','completed'=>'status-completed','rejected'=>'status-rejected','cancelled'=>'status-cancelled',default=>'status-pending'} }}">
        {{ str_replace('_', ' ', ucfirst($status)) }}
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
            <div><dt>Start time</dt><dd>{{ \Carbon\Carbon::parse($booking->start_time)->format('h:i A') }}</dd></div>
            <div><dt>End time</dt><dd>{{ \Carbon\Carbon::parse($booking->end_time)->format('h:i A') }}</dd></div>
            <div><dt>Duration</dt><dd>{{ rtrim(rtrim(number_format((float) $booking->required_hours, 2, '.', ''), '0'), '.') }} hours</dd></div>
            <div><dt>Submitted</dt><dd>{{ $booking->created_at?->format('d M Y, h:i A') }}</dd></div>
          </dl>
        </div>
        <div class="col-lg-6">
          <h3 class="h6">Pricing (estimated at request time)</h3>
          <dl class="detail-spec-list">
            <div><dt>Hourly rate</dt><dd>₹{{ number_format((float) $booking->hourly_rate, 2) }}</dd></div>
            <div><dt>Total amount</dt><dd>₹{{ number_format((float) $booking->total_amount, 2) }}</dd></div>
          </dl>
          <p class="small text-muted">This is the booking amount snapshot stored for this request. It is not a payment confirmation.</p>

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
          <strong>Request status: {{ str_replace('_', ' ', $status) }}.</strong>
          @if ($status === 'pending')
            Your request has been submitted and is waiting for owner review. This does not guarantee acceptance or reservation until the workflow confirms it.
          @elseif ($status === 'accepted')
            The owner accepted the request. Payment/confirmation steps are handled in the next workflow phases.
          @elseif ($status === 'rejected')
            This request was rejected.
          @elseif ($status === 'cancelled')
            This request was cancelled.
          @else
            This booking is being handled by the system workflow.
          @endif
        </div>
      </div>
    </div>
  </section>
@endsection
