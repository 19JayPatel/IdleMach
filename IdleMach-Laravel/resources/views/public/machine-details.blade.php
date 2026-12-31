@extends($buyer ? 'layouts.buyer' : 'layouts.public')

@section('title', 'Machine Details - IdleMach')
@section('page_title', 'Explore Machines')
@section('meta_description', 'Machine specifications, hourly rate and operating schedule.')

@section('content')
@php($index = route($buyer ? 'buyer.explore-machines' : 'machines'))
@php($bookingTimeLabel = \App\Support\BookingTime::label())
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
            <div class="im-card-header"><h2 class="detail-panel-title">Owner</h2></div>
            <div class="im-card-body">
              <dl class="detail-spec-list">
                <div><dt>Company</dt><dd>{{ $machine->company->company_name }}</dd></div>
                <div><dt>Location</dt><dd>{{ $machine->city }}, {{ $machine->state }}</dd></div>
                @if ($machine->company->business_type)
                  <div><dt>Business type</dt><dd>{{ $machine->company->business_type }}</dd></div>
                @endif
              </dl>
              <p class="detail-note">Contact details are not shown.</p>
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Rate and availability</h2></div>
            <div class="im-card-body">
              <dl class="detail-spec-list">
                <div><dt>Hourly rate</dt><dd>Rs. {{ number_format((float) $machine->hourly_rate, 2) }}</dd></div>
                <div><dt>Status</dt><dd>@include('marketplace.status')</dd></div>
              </dl>
              <p class="detail-note">See the weekly schedule and dates below for operating hours.</p>
            </div>
          </section>
          <section class="im-card detail-panel">
            <div class="im-card-header"><h2 class="detail-panel-title">Availability</h2></div>
            <div class="im-card-body">
              <div class="detail-availability">
                <p class="availability-copy">Published hours only. Bookings may reduce capacity. Times may vary.</p>
                <p class="small text-muted mb-0">All dates and times below are {{ $bookingTimeLabel }} business-local times.</p>
              </div>
              <h3 class="detail-panel-title">Weekly schedule</h3>
              <dl class="detail-spec-list">
                @forelse ($machine->weeklySchedules as $slot)
                  <div><dt>{{ \App\Models\MachineWeeklySchedule::DAY_NAMES[$slot->day_of_week] }}</dt>
                    <dd>{{ \App\Support\BookingTime::display($slot->start_time) }} – {{ \App\Support\BookingTime::display($slot->end_time) }}</dd></div>
                @empty
                  <div><dt>Hours</dt><dd>No weekly hours published</dd></div>
                @endforelse
              </dl>
              @foreach ($machine->availabilityExceptions as $change)
                <p>{{ $change->exception_date->toDateString() }} – {{ ucfirst(str_replace('_', ' ', $change->exception_type)) }}
                  @if ($change->start_time)
                    {{ \App\Support\BookingTime::display($change->start_time) }} – {{ \App\Support\BookingTime::display($change->end_time) }}
                  @endif
                </p>
              @endforeach
              @foreach ($machine->reservedPeriods as $period)
                <p>{{ $period->reserved_date->toDateString() }} – Reserved {{ \App\Support\BookingTime::display($period->start_time) }} – {{ \App\Support\BookingTime::display($period->end_time) }}</p>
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
            <p class="booking-panel-lead">{{ $machine->name }} - Rs. {{ number_format((float) $machine->hourly_rate, 2) }} / hour</p>
            <p class="small text-muted mb-0">Booking dates and times are {{ $bookingTimeLabel }} business-local times.</p>
          </div>
          @if (session('booking_status'))
            <div class="alert alert-success" role="status">{{ session('booking_status') }}</div>
          @endif

          @if ($errors->any())
            <div class="alert alert-danger" role="alert">
              <p class="mb-1 fw-semibold">Please fix the following issues:</p>
              <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                  <li>{{ $error }}</li>
                @endforeach
              </ul>
            </div>
          @endif

          @if ($machine->approval_status !== 'approved' || $machine->operational_status !== 'active')
            <p class="mb-0">This machine is currently {{ $machine->operational_status }} and cannot receive requests.</p>
          @else
            @guest
              <p>Sign in as a buyer to submit a booking request for this machine.</p>
              <a class="btn-im btn-im-primary" href="{{ route('login') }}">Log in</a>
            @else
              @if (auth()->user()->isBuyer() && auth()->user()->isActive())
                <form method="POST" action="{{ route('buyer.machines.bookings.store', $machine) }}" id="booking-request-form" enctype="multipart/form-data" novalidate>
                  @csrf
                  <div class="row g-3">
                    <div class="col-12">
                      <label class="form-label" for="required_date">Booking date <span class="text-danger">*</span></label>
                      <input class="form-control @error('required_date') is-invalid @enderror" type="date" id="required_date" name="required_date" value="{{ old('required_date') }}" min="{{ \App\Support\BookingTime::todayString() }}" required>
                      @error('required_date')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                      <label class="form-label" for="start_time">Start time <span class="text-danger">*</span></label>
                      <input class="form-control @error('start_time') is-invalid @enderror" type="time" id="start_time" name="start_time" value="{{ old('start_time') }}" required>
                      @error('start_time')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-sm-6">
                      <label class="form-label" for="end_time">End time <span class="text-danger">*</span></label>
                      <input class="form-control @error('end_time') is-invalid @enderror" type="time" id="end_time" name="end_time" value="{{ old('end_time') }}" required>
                      @error('end_time')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                      <div class="small text-muted" id="booking-availability-feedback" role="status" aria-live="polite">
                        Select a date and time to check availability and estimated amount.
                      </div>
                    </div>
                    <div class="col-12">
                      <div class="detail-spec-list">
                        <div><dt>Estimated duration</dt><dd id="booking-duration-preview">-</dd></div>
                        <div><dt>Estimated amount</dt><dd id="booking-amount-preview">-</dd></div>
                      </div>
                      <p class="small text-muted mb-0">Estimate only. Final amount is calculated on the server when you submit.</p>
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="work_description">Work description <span class="text-danger">*</span></label>
                      <textarea class="form-control @error('work_description') is-invalid @enderror" id="work_description" name="work_description" rows="4" maxlength="5000" required>{{ old('work_description') }}</textarea>
                      @error('work_description')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="material">Material (optional)</label>
                      <input class="form-control @error('material') is-invalid @enderror" type="text" id="material" name="material" value="{{ old('material') }}" maxlength="255">
                      @error('material')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="quantity">Quantity (optional)</label>
                      <input class="form-control @error('quantity') is-invalid @enderror" type="number" step="0.01" min="0.01" id="quantity" name="quantity" value="{{ old('quantity') }}">
                      @error('quantity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="special_requirements">Special requirements (optional)</label>
                      <textarea class="form-control @error('special_requirements') is-invalid @enderror" id="special_requirements" name="special_requirements" rows="3" maxlength="5000">{{ old('special_requirements') }}</textarea>
                      @error('special_requirements')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                      <label class="form-label" for="documents">Drawings or work documents (optional)</label>
                      <input class="form-control @if($errors->has('documents') || $errors->has('documents.*')) is-invalid @endif" type="file" id="documents" name="documents[]" multiple accept=".pdf,.jpg,.jpeg,.png" aria-describedby="documents-help">
                      <p class="small text-muted mb-0" id="documents-help">Up to 3 PDF, JPG, JPEG or PNG files, 5 MB each. Private to you and the machine owner. Select files again if the form is rejected.</p>
                      @error('documents')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                      @foreach ($errors->get('documents.*') as $messages)
                        @foreach ($messages as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
                      @endforeach
                    </div>
                    <div class="col-12">
                      <button type="submit" class="btn-im btn-im-primary" id="booking-submit-btn">
                        Submit booking request
                      </button>
                      <p class="small text-muted mt-2 mb-0">Pending booking requests reserve the requested time slot until the owner accepts or rejects the request, the buyer cancels it, or 24 hours pass without a response. Accepted requests are confirmed immediately without online payment.</p>
                    </div>
                  </div>
                </form>
              @elseif (auth()->user()->isOwner())
                <p class="mb-0">Owner accounts cannot submit buyer booking requests.</p>
              @elseif (auth()->user()->isAdmin())
                <p class="mb-0">Admin accounts cannot submit buyer booking requests.</p>
              @else
                <p class="mb-0">Booking requests are available for active buyer accounts only.</p>
              @endif
            @endguest
          @endif
        </aside>
      </div>
    </div>
  </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('booking-request-form');
  if (!form) return;
  var date = document.getElementById('required_date');
  var start = document.getElementById('start_time');
  var end = document.getElementById('end_time');
  var feedback = document.getElementById('booking-availability-feedback');
  var durationEl = document.getElementById('booking-duration-preview');
  var amountEl = document.getElementById('booking-amount-preview');
  var submit = document.getElementById('booking-submit-btn');
  var url = @json(route('buyer.machines.availability-check', $machine));
  var timer = null;
  var controller = null;
  var requestSeq = 0;

  function setFeedback(msg, ok) {
    if (!feedback) return;
    feedback.textContent = msg;
    feedback.className = 'small ' + (ok === true ? 'text-success' : ok === false ? 'text-danger' : 'text-muted');
  }
  function setPreview(duration, amount) {
    if (durationEl) durationEl.textContent = duration || '-';
    if (amountEl) amountEl.textContent = amount || '-';
  }
  function resetPreview() { setPreview(null, null); }

  async function check() {
    if (!date.value || !start.value || !end.value) {
      setFeedback('Select a date and time to check availability and estimated amount.', null);
      resetPreview();
      return;
    }
    if (start.value >= end.value) {
      setFeedback('End time must be after start time.', false);
      resetPreview();
      return;
    }
    if (controller) controller.abort();
    controller = new AbortController();
    var seq = ++requestSeq;
    setFeedback('Checking availability...', null);
    try {
      var res = await fetch(url, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || form.querySelector('input[name="_token"]').value,
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({ required_date: date.value, start_time: start.value, end_time: end.value }),
        signal: controller.signal
      });
      var data = await res.json().catch(function(){ return {}; });
      if (seq !== requestSeq) return;
      if (!res.ok || !data.available) {
        setFeedback(data.message || 'This time slot is not available.', false);
        resetPreview();
        return;
      }
      var hours = Number(data.duration_hours || 0);
      var amount = data.total_amount ? ('Rs. ' + Number(data.total_amount).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2})) : null;
      var durText = hours ? (hours + (hours === 1 ? ' hour' : ' hours')) : null;
      setPreview(durText, amount);
      setFeedback(data.message || 'Selected time is available.', true);
    } catch (e) {
      if (seq !== requestSeq || (e && e.name === 'AbortError')) return;
      setFeedback('Could not check availability right now. You can still submit; the server will validate.', null);
      resetPreview();
    }
  }

  function schedule() {
    clearTimeout(timer);
    timer = setTimeout(check, 350);
  }
  [date, start, end].forEach(function (el) { el.addEventListener('change', schedule); el.addEventListener('input', schedule); });

  form.addEventListener('submit', function (event) {
    if (submit && submit.disabled) {
      event.preventDefault();
      return;
    }
    if (submit) { submit.disabled = true; submit.textContent = 'Submitting...'; }
  });
});
</script>
@endpush
