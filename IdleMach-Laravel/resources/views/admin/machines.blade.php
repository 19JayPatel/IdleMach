@extends('layouts.admin')

@section('title', 'Machine Management | IdleMach Admin')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Machine Management</h1>
      <p class="dashboard-subtitle">Review all machine listings, owners, approval state, operational state, and details.</p>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total</p></div><p class="stat-card-value">{{ $summary['total'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Pending</p></div><p class="stat-card-value">{{ $summary['pending'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Approved</p></div><p class="stat-card-value">{{ $summary['approved'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Rejected</p></div><p class="stat-card-value">{{ $summary['rejected'] }}</p></div></div>
  </div>

  <section class="dashboard-card" aria-labelledby="machines-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="machines-heading"><i class="fa-solid fa-gears" aria-hidden="true"></i> Machine listings</h2>
      <span class="text-muted small">{{ $machines->total() }} total</span>
    </div>
    <div class="dashboard-card-body">
      <form class="row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.machines') }}">
        <div class="col-12 col-md-4">
          <label class="form-label" for="machine-search">Search machines</label>
          <input class="form-control" id="machine-search" name="search" type="search" value="{{ $search }}" placeholder="Name, code, type, owner, company, city">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="machine-approval-filter">Approval status</label>
          <select class="form-select" id="machine-approval-filter" name="approval_status">
            <option value="">All approvals</option>
            <option value="pending" @selected($approval==='pending')>Pending</option>
            <option value="approved" @selected($approval==='approved')>Approved</option>
            <option value="rejected" @selected($approval==='rejected')>Rejected</option>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="machine-operational-filter">Operational status</label>
          <select class="form-select" id="machine-operational-filter" name="operational_status">
            <option value="">All operational</option>
            <option value="active" @selected($operational==='active')>Active</option>
            <option value="inactive" @selected($operational==='inactive')>Inactive</option>
            <option value="maintenance" @selected($operational==='maintenance')>Maintenance</option>
          </select>
        </div>
        <div class="col-12 col-md-2">
          <div class="d-grid gap-2">
            <button class="btn-im btn-im-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>
            <a class="btn-im btn-im-outline" href="{{ route('admin.machines') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset</a>
          </div>
        </div>
      </form>

      @if ($selectedMachine)
        @php $sm = $selectedMachine; $img = $sm->images->firstWhere('is_primary', true) ?? $sm->images->first(); @endphp
        <div class="dashboard-card mb-4 border" id="machine-details">
          <div class="dashboard-card-header">
            <h3 class="h6 mb-0"><i class="fa-solid fa-gear me-2" aria-hidden="true"></i>Machine details</h3>
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.machines', array_filter(['search'=>$search,'approval_status'=>$approval,'operational_status'=>$operational], fn($v)=>$v!=='')) }}">Close</a>
          </div>
          <div class="dashboard-card-body">
            <div class="row g-3">
              <div class="col-md-4">
                @if ($img && $img->url())
                  <img src="{{ $img->url() }}" alt="Primary image for {{ $sm->name }}" class="img-fluid rounded border mb-2" style="max-height:220px;object-fit:cover;width:100%;">
                @else
                  <div class="border rounded p-4 text-center text-muted mb-2">No image available</div>
                @endif
                <div class="d-flex flex-wrap gap-2">
                  <span class="status-badge {{ $sm->approval_status==='approved'?'status-approved':($sm->approval_status==='rejected'?'status-rejected':'status-pending') }}">{{ ucfirst($sm->approval_status) }}</span>
                  <span class="status-badge {{ $sm->operational_status==='active'?'status-active':($sm->operational_status==='maintenance'?'status-maintenance':'status-inactive') }}">{{ ucfirst($sm->operational_status) }}</span>
                </div>
              </div>
              <div class="col-md-8">
                <dl class="row mb-0">
                  <dt class="col-sm-4">Name / Code</dt><dd class="col-sm-8">{{ $sm->name }} <span class="text-muted">({{ $sm->machine_code }})</span></dd>
                  <dt class="col-sm-4">Type / Brand</dt><dd class="col-sm-8">{{ $sm->machine_type }} @if($sm->brand) · {{ $sm->brand }} @endif @if($sm->model) ({{ $sm->model }}) @endif</dd>
                  <dt class="col-sm-4">Owner / Company</dt><dd class="col-sm-8">{{ $sm->company?->user?->name ?? '—' }} / {{ $sm->company?->company_name ?? '—' }}</dd>
                  <dt class="col-sm-4">Location</dt><dd class="col-sm-8">{{ collect([$sm->address, $sm->city, $sm->state, $sm->pincode])->filter()->join(', ') }}</dd>
                  <dt class="col-sm-4">Hourly rate</dt><dd class="col-sm-8">&#8377;{{ number_format((float)$sm->hourly_rate, 2) }}</dd>
                  <dt class="col-sm-4">Description</dt><dd class="col-sm-8">{{ $sm->description ?: '—' }}</dd>
                  <dt class="col-sm-4">Approval info</dt><dd class="col-sm-8">
                    @if($sm->approval_status==='approved') Approved {{ $sm->approved_at?->format('d M Y, h:i A') }} @if($sm->approvedBy) by {{ $sm->approvedBy->name }} @endif
                    @elseif($sm->approval_status==='rejected') Rejected {{ $sm->rejected_at?->format('d M Y, h:i A') }} @if($sm->rejectedBy) by {{ $sm->rejectedBy->name }} @endif
                    @else Pending review @endif
                  </dd>
                  @if($sm->rejection_reason)<dt class="col-sm-4">Rejection reason</dt><dd class="col-sm-8">{{ $sm->rejection_reason }}</dd>@endif
                </dl>
              </div>
            </div>

            <hr>
            <div class="row g-3">
              <div class="col-md-6">
                <h4 class="h6">Specifications</h4>
                @if($sm->specifications->isEmpty())
                  <p class="text-muted small mb-0">No specifications.</p>
                @else
                  <ul class="mb-0 small">
                    @foreach($sm->specifications as $spec)
                      <li><strong>{{ $spec->specification_name }}:</strong> {{ $spec->specification_value }} {{ $spec->unit }}</li>
                    @endforeach
                  </ul>
                @endif
              </div>
              <div class="col-md-6">
                <h4 class="h6">Images</h4>
                @if($sm->images->isEmpty())
                  <p class="text-muted small mb-0">No images.</p>
                @else
                  <div class="d-flex flex-wrap gap-2">
                    @foreach($sm->images as $image)
                      @if($image->url())
                        <a href="{{ $image->url() }}" target="_blank" rel="noopener">
                          <img src="{{ $image->url() }}" alt="Machine image {{ $loop->iteration }}" style="width:72px;height:72px;object-fit:cover;" class="rounded border">
                        </a>
                      @endif
                    @endforeach
                  </div>
                @endif
              </div>
              <div class="col-md-6">
                <h4 class="h6">Weekly schedule</h4>
                @if($sm->weeklySchedules->isEmpty())
                  <p class="text-muted small mb-0">No weekly schedule configured.</p>
                @else
                  <ul class="mb-0 small">
                    @foreach($sm->weeklySchedules as $ws)
                      @php $day = [1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',7=>'Sun'][$ws->day_of_week] ?? $ws->day_of_week; @endphp
                      <li>{{ $day }}: {{ $ws->is_active ? (\App\Support\BookingTime::display($ws->start_time).' - '.\App\Support\BookingTime::display($ws->end_time)) : 'Closed' }}</li>
                    @endforeach
                  </ul>
                @endif
              </div>
              <div class="col-md-6">
                <h4 class="h6">Availability exceptions</h4>
                @if($sm->availabilityExceptions->isEmpty())
                  <p class="text-muted small mb-0">No exceptions.</p>
                @else
                  <ul class="mb-0 small">
                    @foreach($sm->availabilityExceptions->take(8) as $ex)
                      <li>{{ $ex->exception_date?->format('d M Y') }} — {{ ucfirst(str_replace('_',' ', $ex->exception_type)) }} @if($ex->start_time) ({{ \App\Support\BookingTime::display($ex->start_time) }}-{{ \App\Support\BookingTime::display($ex->end_time) }}) @endif</li>
                    @endforeach
                  </ul>
                @endif
                <h4 class="h6 mt-3">Reserved periods</h4>
                @if($sm->reservedPeriods->isEmpty())
                  <p class="text-muted small mb-0">No reserved periods.</p>
                @else
                  <ul class="mb-0 small">
                    @foreach($sm->reservedPeriods->take(8) as $rp)
                      <li>{{ $rp->reserved_date?->format('d M Y') }} {{ \App\Support\BookingTime::display($rp->start_time) }}-{{ \App\Support\BookingTime::display($rp->end_time) }} ({{ $rp->status }})</li>
                    @endforeach
                  </ul>
                @endif
              </div>
            </div>
          </div>
        </div>
      @endif

      <div class="table-responsive" tabindex="0" role="region" aria-label="Machine listings table">
        <table class="im-table">
          <caption class="visually-hidden">Machine listings with owner, category, location, status, and actions.</caption>
          <thead>
            <tr>
              <th scope="col">Machine</th>
              <th scope="col">Owner / Company</th>
              <th scope="col">Type</th>
              <th scope="col">Location</th>
              <th scope="col">Rate</th>
              <th scope="col">Approval</th>
              <th scope="col">Operational</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($machines as $machine)
              @php $thumb = $machine->images->firstWhere('is_primary', true) ?? $machine->images->first(); @endphp
              <tr>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    @if($thumb && $thumb->url())
                      <img src="{{ $thumb->url() }}" alt="" style="width:40px;height:40px;object-fit:cover;" class="rounded border">
                    @endif
                    <div>
                      <p class="table-cell-title mb-0">{{ $machine->name }}</p>
                      <span class="table-cell-id">{{ $machine->machine_code }}</span>
                    </div>
                  </div>
                </td>
                <td>
                  <p class="mb-0">{{ $machine->company?->user?->name ?? '—' }}</p>
                  <span class="table-cell-subtext">{{ $machine->company?->company_name ?? '—' }}</span>
                </td>
                <td>{{ $machine->machine_type }}</td>
                <td>{{ $machine->city }}, {{ $machine->state }}</td>
                <td>&#8377;{{ number_format((float)$machine->hourly_rate, 2) }}/hr</td>
                <td><span class="status-badge {{ $machine->approval_status==='approved'?'status-approved':($machine->approval_status==='rejected'?'status-rejected':'status-pending') }}">{{ ucfirst($machine->approval_status) }}</span></td>
                <td><span class="status-badge {{ $machine->operational_status==='active'?'status-active':($machine->operational_status==='maintenance'?'status-maintenance':'status-inactive') }}">{{ ucfirst($machine->operational_status) }}</span></td>
                <td>
                  <div class="table-actions">
                    <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.machines', array_filter(['search'=>$search,'approval_status'=>$approval,'operational_status'=>$operational,'machine'=>$machine->id], fn($v)=>$v!=='' && $v!==null)) }}"><i class="fa-solid fa-eye" aria-hidden="true"></i> View</a>
                  </div>
                </td>
              </tr>
            @empty
              <tr><td colspan="8" class="text-center py-4 text-muted">No machines found for the selected filters.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="dashboard-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Showing {{ $machines->firstItem() ?? 0 }}–{{ $machines->lastItem() ?? 0 }} of {{ $machines->total() }} machines.</span>
      {{ $machines->links() }}
    </div>
  </section>
@endsection