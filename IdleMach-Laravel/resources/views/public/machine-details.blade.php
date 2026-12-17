@extends($buyer ? 'layouts.buyer' : 'layouts.public')

@section('title', 'Machine Details — IdleMach')
@section('page_title', 'Explore Machines')
@section('meta_description', 'Machine specifications, hourly rate and operating schedule.')

@section('content')
@php($index = route($buyer ? 'buyer.explore-machines' : 'machines'))
<section class="machine-detail-hero text-break">
  <div class="container-im">
    <nav class="machine-breadcrumb" aria-label="Breadcrumb">
      <ol>
        <li><a href="{{ route($buyer ? 'buyer.dashboard' : 'home') }}">{{ $buyer ? 'Dashboard' : 'Home' }}</a></li>
        <li><a href="{{ $index }}">Explore Machines</a></li>
        <li aria-current="page">{{ $machine->name }}</li>
      </ol>
    </nav>
    <p class="eyebrow">{{ $machine->machine_type }}</p>
    <h1 class="page-title">{{ $machine->name }}</h1>
    <p class="detail-owner-line">
      <span><i class="fa-solid fa-building" aria-hidden="true"></i> {{ $machine->company->company_name }}</span>
      <span><i class="fa-solid fa-location-dot" aria-hidden="true"></i> {{ $machine->city }}, {{ $machine->state }}</span>
    </p>
    <div class="detail-meta">@include('marketplace.status')</div>
    <div class="detail-hero-actions">
      <a class="btn-im btn-im-primary" href="#booking-panel">Booking information</a>
      <a class="btn-im btn-im-outline" href="{{ $index }}">Back to Explore Machines</a>
    </div>
  </div>
</section>
<section class="section machine-detail-section text-break" aria-label="Listing details">
  <div class="container-im">
    <div class="row g-4 g-lg-5 detail-layout">
      <div class="col-lg-7">
        <div class="detail-stack">
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Machine image gallery</h2></div>
            <div class="im-card-body">
              <figure class="detail-gallery">
                <div class="detail-gallery-main">
                  @if ($photos->isNotEmpty())
                    <img id="listing-photo" src="{{ $photos->first() }}" alt="{{ $machine->name }}">
                  @else
                    <div class="detail-gallery-fallback">No photo available</div>
                  @endif
                </div>
                @if ($photos->count() > 1)
                  <div class="detail-gallery-thumbs">
                    @foreach ($photos as $photo)
                      <a class="detail-gallery-thumb" href="{{ $photo }}" data-listing-photo>
                        <img src="{{ $photo }}" alt="View photo {{ $loop->iteration }}">
                      </a>
                    @endforeach
                  </div>
                @endif
              </figure>
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Technical specifications</h2></div>
            <div class="im-card-body">
              <p>{{ $machine->description }}</p>
              <dl class="detail-spec-list">
                <div><dt>Machine type</dt><dd>{{ $machine->machine_type }}</dd></div>
                @if ($machine->brand)
                  <div><dt>Brand</dt><dd>{{ $machine->brand }}</dd></div>
                @endif
                @if ($machine->model)
                  <div><dt>Model</dt><dd>{{ $machine->model }}</dd></div>
                @endif
                @forelse ($machine->specifications as $spec)
                  <div><dt>{{ $spec->specification_name }}</dt><dd>{{ $spec->specification_value }} {{ $spec->unit }}</dd></div>
                @empty
                  <div><dt>Specifications</dt><dd>No additional specifications listed</dd></div>
                @endforelse
              </dl>
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Machine owner</h2></div>
            <div class="im-card-body">
              <div class="detail-owner-card">
                <span class="detail-owner-icon"><i class="fa-solid fa-building" aria-hidden="true"></i></span>
                <div>{{ $machine->company->company_name }}
                  <p class="detail-owner-location">{{ $machine->city }}, {{ $machine->state }} {{ $machine->pincode }}</p>
                </div>
              </div>
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Pricing and capacity</h2></div>
            <div class="im-card-body">
              <div class="detail-price-row">
                <div><p class="detail-price-label">Hourly rate</p><p class="detail-price-value">₹{{ $machine->hourly_rate }}</p></div>
              </div>
              <p class="detail-note">See the weekly schedule and dates below for operating hours.</p>
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Availability</h2></div>
            <div class="im-card-body">
              <div class="availability-summary">
                @include('marketplace.status')
                <p class="availability-copy">Published hours only. Bookings may reduce capacity. Times must be checked again before booking.</p>
              </div>
              <h3 class="detail-panel-title">Weekly schedule</h3>
              <dl class="detail-facts">
                @forelse ($machine->weeklySchedules as $slot)
                  <div><dt>{{ \App\Models\MachineWeeklySchedule::DAY_NAMES[$slot->day_of_week] }}</dt>
                    <dd>{{ substr($slot->start_time, 0, 5) }} – {{ substr($slot->end_time, 0, 5) }}</dd></div>
                @empty
                  <div><dt>Hours</dt><dd>No weekly hours published</dd></div>
                @endforelse
              </dl>
              @foreach ($machine->availabilityExceptions as $change)
                <p>{{ $change->exception_date->toDateString() }} · {{ ucfirst(str_replace('_', ' ', $change->exception_type)) }}
                  @if ($change->start_time)
                    {{ substr($change->start_time, 0, 5) }} – {{ substr($change->end_time, 0, 5) }}
                  @endif
                </p>
              @endforeach
              @foreach ($machine->reservedPeriods as $period)
                <p>{{ $period->reserved_date->toDateString() }} · Reserved {{ substr($period->start_time, 0, 5) }} – {{ substr($period->end_time, 0, 5) }}</p>
              @endforeach
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Buyer reviews</h2></div>
            <div class="im-card-body">
              @forelse ($machine->publicReviews as $review)
                <p><strong>{{ $review->rating }} / 5</strong> {{ $review->comment }}</p>
              @empty
                <p>No reviews yet</p>
              @endforelse
            </div>
          </section>
        </div>
      </div>
      <div class="col-lg-5">
        <aside class="booking-panel" id="booking-panel">
          <div class="booking-panel-head">
            <p class="eyebrow">Booking request</p>
            <h2 class="booking-panel-title">Request this machine</h2>
            <p class="booking-panel-lead">{{ $machine->name }} · ₹{{ $machine->hourly_rate }} / hour</p>
          </div>
          @if ($machine->operational_status !== 'active')
            <p>This machine is currently {{ $machine->operational_status }} and cannot receive requests.</p>
          @endif
          @guest
            <p>Booking requests are not yet available. Sign in to explore as a buyer.</p>
            <a class="btn-im btn-im-primary" href="{{ route('login') }}">Log in</a>
          @else
            @if (auth()->user()->isBuyer() && auth()->user()->isActive())
              <p>Booking requests are not yet available.</p>
              <button class="btn-im btn-im-primary" disabled>Request booking</button>
            @else
              <p>Booking requests are for active buyer accounts only.</p>
            @endif
          @endguest
        </aside>
      </div>
    </div>
  </div>
</section>
@endsection
