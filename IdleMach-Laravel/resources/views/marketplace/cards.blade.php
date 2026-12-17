<div class="row g-4">
  @forelse ($machines as $machine)
    <div class="{{ $buyer ? 'col-sm-6 col-xl-4' : 'col-md-6 col-lg-4' }}">
      <article class="im-card machine-card h-100 text-break">
        @php
          $photo = $machine->images->lazy()->map(fn ($image) => $image->url())->filter()->first();
        @endphp
        <div class="machine-card-media-img">
          @if ($photo)
            <img src="{{ $photo }}" width="640" height="400" alt="{{ $machine->name }}" loading="lazy" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
            <div class="machine-card-media machine-card-media-fallback" style="display:none">
              <i class="fa-solid fa-image" aria-hidden="true"></i>
              <span>No photo available</span>
            </div>
          @else
            <div class="machine-card-media machine-card-media-fallback">
              <i class="fa-solid fa-image" aria-hidden="true"></i>
              <span>No photo available</span>
            </div>
          @endif
        </div>
        <div class="im-card-body">
          <h3 class="machine-card-title">{{ $machine->name }}</h3>
          <p class="machine-card-owner">
            <i class="fa-solid fa-location-dot" aria-hidden="true"></i>
            <span>{{ $machine->company->company_name }} · {{ $machine->city }}, {{ $machine->state }}</span>
          </p>
          <dl class="machine-card-facts">
            <div><dt>Machine type</dt><dd>{{ $machine->machine_type }}</dd></div>
            <div><dt>Hourly rate</dt><dd>₹{{ $machine->hourly_rate }} / hour</dd></div>
            <div><dt>Weekly time slots</dt><dd>{{ $machine->weekly_windows_count ?: 'Unlisted' }}</dd></div>
            <div><dt>Rating</dt><dd>{{ $machine->public_reviews_avg_rating ? number_format($machine->public_reviews_avg_rating, 1).' / 5' : 'No reviews yet' }}</dd></div>
          </dl>
        </div>
        <div class="im-card-footer">
          @include('marketplace.status')
          <a class="btn-im btn-im-outline btn-im-sm" href="{{ route($buyer ? 'buyer.explore-machines.show' : 'machines.show', $machine) }}">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i> View details<span class="visually-hidden"> for {{ $machine->name }}</span>
          </a>
        </div>
      </article>
    </div>
  @empty
    <div class="col-12"><div class="empty-state machines-empty">
      <i class="fa-solid fa-filter-circle-xmark" aria-hidden="true"></i>
      <h3>{{ $types->isEmpty() ? 'No machines listed yet' : 'No listings on this page match your search' }}</h3>
      @if ($types->isNotEmpty())
        <a class="btn-im btn-im-outline btn-im-sm mt-3" href="{{ route($buyer ? 'buyer.explore-machines' : 'machines') }}">Reset filters</a>
      @endif
    </div></div>
  @endforelse
</div>
