@php
  $index = route($buyer ? 'buyer.explore-machines' : 'machines');
@endphp
<div class="machine-filter-panel mb-4">
  <div class="machine-filter-head">
    <h2 class="{{ $buyer ? 'dashboard-overview-title' : 'section-title' }}" id="machine-filters-title">Search and filter listings</h2>
    <a class="btn-im btn-im-outline btn-im-sm" href="{{ $index }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset filters</a>
  </div>
  @foreach ($problems->all() as $message)
    <p role="alert" class="text-danger">{{ $message }}</p>
  @endforeach
  <form id="discovery" role="search" method="get" action="{{ $index }}">
    <div class="row g-3">
      <div class="col-12">
        <label class="form-label" for="machine-keyword">Machine, specification, company or location</label>
        <div class="search-input">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <input class="form-control" id="machine-keyword" type="search" name="keyword" maxlength="120"
                 value="{{ $filters['keyword'] ?? '' }}" placeholder="e.g. CNC turning, Rajkot">
        </div>
      </div>
      @foreach (['process' => ['Machine type', $types], 'location' => ['Location', $cities]] as $field => [$label, $choices])
        <div class="col-sm-6 col-lg-3">
          <label class="form-label" for="filter-{{ $field }}">{{ $label }}</label>
          <select class="form-select" id="filter-{{ $field }}" name="{{ $field }}">
            <option value="">All</option>
            @foreach ($choices as $choice)
              <option @selected(($filters[$field] ?? '') === $choice)>{{ $choice }}</option>
            @endforeach
          </select>
        </div>
      @endforeach
      @foreach (['min_rate' => 'Minimum', 'max_rate' => 'Maximum'] as $field => $label)
        <div class="col-sm-6 col-lg-3">
          <label class="form-label" for="{{ $field }}">{{ $label }} ₹ / hour</label>
          <input class="form-control" type="number" min="0" max="99999999.99" step="0.01" id="{{ $field }}" name="{{ $field }}" value="{{ $filters[$field] ?? '' }}">
        </div>
      @endforeach
    </div>
    <div class="search-actions">
      <button class="btn-im btn-im-primary" type="submit">Search listings</button>
      @if (filled($filters['keyword'] ?? null))
        <a href="{{ route($buyer ? 'buyer.explore-machines' : 'machines', \Illuminate\Support\Arr::except($filters, ['keyword', 'page'])) }}">Clear search</a>
      @endif
    </div>
  </form>
</div>
<div class="results-toolbar">
  <div>
    <h2 class="results-heading">Machine listings</h2>
    @if ($machines)
      @php
        $from = $machines->firstItem() ?? 0;
        $to = $machines->lastItem() ?? 0;
      @endphp
      <p class="results-summary">Showing {{ $from }}–{{ $to }} of {{ $machines->total() }} listings</p>
    @endif
  </div>
  <div class="sort-control">
    <label class="form-label" for="machine-sort">Sort by</label>
    <select class="form-select" id="machine-sort" name="sort" form="discovery" onchange="this.form.requestSubmit()">
      @foreach ($sorts as $value => $label)
        <option value="{{ $value }}" @selected(($filters['sort'] ?? '') === $value)>{{ $label }}</option>
      @endforeach
    </select>
  </div>
</div>
@if ($machines)
  @include('marketplace.cards')
  @if ($machines->hasPages())
    <nav class="marketplace-pagination mt-4" aria-label="Machine listings pagination">
      {{ $machines->onEachSide(1)->links('pagination::bootstrap-5') }}
    </nav>
  @endif
@endif
