@extends('layouts.admin')

@section('title', 'Machine Approval | IdleMach Admin')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Machine Approval</h1>
      <p class="dashboard-subtitle">Review pending machine listings and record approval or rejection decisions.</p>
    </div>
  </div>

  @if (session('admin_machine_status'))
    <div class="im-alert im-alert-success mb-3" role="status">
      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
      <div>{{ session('admin_machine_status') }}</div>
    </div>
  @endif
  @error('approval_status', 'machineApproval')
    <div class="im-alert im-alert-danger mb-3" role="alert">
      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
      <div>{{ $message }}</div>
    </div>
  @enderror

  <section class="dashboard-card" aria-labelledby="approvals-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="approvals-heading"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Machines awaiting approval</h2>
      <span class="text-muted small">{{ $pendingCount }} pending</span>
    </div>
    <div class="dashboard-card-body">
      <form class="row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.machine-approvals') }}">
        <div class="col-12 col-md-8">
          <label class="form-label" for="approval-search">Search pending machines</label>
          <input class="form-control" id="approval-search" name="search" type="search" value="{{ $search }}" placeholder="Name, code, type, owner, company">
        </div>
        <div class="col-12 col-md-4 d-flex gap-2">
          <button class="btn-im btn-im-primary flex-fill" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>
          <a class="btn-im btn-im-outline" href="{{ route('admin.machine-approvals') }}">Reset</a>
        </div>
      </form>

      @if ($selectedMachine)
        @foreach($selectedMachine->rejection_history ?? [] as $entry)
          <p class="alert alert-warning">Previous rejection · {{ !empty($entry['rejected_at']) ? \Carbon\Carbon::parse($entry['rejected_at'])->format('d M Y, h:i A T') : '-' }} · {{ $entry['rejection_reason'] }}</p>
        @endforeach
        @php $sm = $selectedMachine; $img = $sm->images->firstWhere('is_primary', true) ?? $sm->images->first(); @endphp
        <div class="dashboard-card mb-4 border" id="machine-review">
          <div class="dashboard-card-header">
            <h3 class="h6 mb-0">Review: {{ $sm->name }} ({{ $sm->machine_code }})</h3>
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.machine-approvals', array_filter(['search'=>$search], fn($v)=>$v!=='')) }}">Close</a>
          </div>
          <div class="dashboard-card-body">
            <div class="row g-3">
              <div class="col-md-4">
                @if ($img && $img->url())
                  <img src="{{ $img->url() }}" alt="Primary image for {{ $sm->name }}" class="img-fluid rounded border mb-2" style="max-height:220px;object-fit:cover;width:100%;">
                @else
                  <div class="border rounded p-4 text-center text-muted mb-2">No image available</div>
                @endif
                <div><span class="status-badge {{ $sm->approval_status==='approved'?'status-approved':($sm->approval_status==='rejected'?'status-rejected':'status-pending') }}">{{ ucfirst($sm->approval_status) }}</span></div>
              </div>
              <div class="col-md-8">
                <dl class="row mb-0">
                  <dt class="col-sm-4">Owner</dt><dd class="col-sm-8">{{ $sm->company?->user?->name ?? '—' }} ({{ $sm->company?->user?->email ?? '—' }})</dd>
                  <dt class="col-sm-4">Company</dt><dd class="col-sm-8">{{ $sm->company?->company_name ?? '—' }}</dd>
                  <dt class="col-sm-4">Type / Model</dt><dd class="col-sm-8">{{ $sm->machine_type }} @if($sm->brand) · {{ $sm->brand }} @endif @if($sm->model) ({{ $sm->model }}) @endif</dd>
                  <dt class="col-sm-4">Location</dt><dd class="col-sm-8">{{ collect([$sm->address,$sm->city,$sm->state,$sm->pincode])->filter()->join(', ') }}</dd>
                  <dt class="col-sm-4">Hourly rate</dt><dd class="col-sm-8">&#8377;{{ number_format((float)$sm->hourly_rate, 2) }}</dd>
                  <dt class="col-sm-4">Description</dt><dd class="col-sm-8">{{ $sm->description ?: '—' }}</dd>
                  <dt class="col-sm-4">Operational status</dt><dd class="col-sm-8">{{ ucfirst($sm->operational_status) }} (owner-controlled)</dd>
                  @if($sm->rejection_reason)<dt class="col-sm-4">Last rejection reason</dt><dd class="col-sm-8">{{ $sm->rejection_reason }}</dd>@endif
                </dl>
              </div>
            </div>

            <hr>
            <div class="row g-3">
              <div class="col-md-6">
                <h4 class="h6">Specifications</h4>
                @if($sm->specifications->isEmpty())
                  <p class="text-muted small mb-0">No specifications provided.</p>
                @else
                  <ul class="small mb-0">@foreach($sm->specifications as $spec)<li><strong>{{ $spec->specification_name }}:</strong> {{ $spec->specification_value }} {{ $spec->unit }}</li>@endforeach</ul>
                @endif
              </div>
              <div class="col-md-6">
                <h4 class="h6">Images</h4>
                @if($sm->images->isEmpty())
                  <p class="text-muted small mb-0">No images uploaded.</p>
                @else
                  <div class="d-flex flex-wrap gap-2">
                    @foreach($sm->images as $image)
                      @if($image->url())
                        <a href="{{ $image->url() }}" target="_blank" rel="noopener"><img src="{{ $image->url() }}" alt="Machine image {{ $loop->iteration }}" style="width:72px;height:72px;object-fit:cover;" class="rounded border"></a>
                      @endif
                    @endforeach
                  </div>
                @endif
              </div>
              <div class="col-md-6">
                <h4 class="h6">Weekly schedule</h4>
                @if($sm->weeklySchedules->isEmpty())
                  <p class="text-muted small mb-0">No schedule configured.</p>
                @else
                  <ul class="small mb-0">@foreach($sm->weeklySchedules as $ws) @php $day=[1=>'Mon',2=>'Tue',3=>'Wed',4=>'Thu',5=>'Fri',6=>'Sat',7=>'Sun'][$ws->day_of_week] ?? $ws->day_of_week; @endphp <li>{{ $day }}: {{ $ws->is_active ? (\App\Support\BookingTime::display($ws->start_time).' - '.\App\Support\BookingTime::display($ws->end_time)) : 'Closed' }}</li>@endforeach</ul>
                @endif
              </div>
              <div class="col-md-6">
                <h4 class="h6">Exceptions / Reserved periods</h4>
                @if($sm->availabilityExceptions->isEmpty() && $sm->reservedPeriods->isEmpty())
                  <p class="text-muted small mb-0">No exceptions or reserved periods.</p>
                @else
                  <ul class="small mb-0">
                    @foreach($sm->availabilityExceptions->take(5) as $ex)<li>Exception: {{ $ex->exception_date?->format('d M Y') }} ({{ ucfirst(str_replace('_',' ',$ex->exception_type)) }})</li>@endforeach
                    @foreach($sm->reservedPeriods->take(5) as $rp)<li>Reserved: {{ $rp->reserved_date?->format('d M Y') }} {{ \App\Support\BookingTime::display($rp->start_time) }}-{{ \App\Support\BookingTime::display($rp->end_time) }}</li>@endforeach
                  </ul>
                @endif
              </div>
            </div>

            @if($sm->approval_status === \App\Models\Machine::APPROVAL_PENDING)
              <hr>
              <div class="row g-3">
                <div class="col-md-6">
                  <form method="POST" action="{{ route('admin.machines.approve', $sm) }}" onsubmit="return confirm('Approve this machine? It will become eligible for owner activation but will not be auto-activated.');">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="return_search" value="{{ $search }}">
                    <button class="btn-im btn-im-primary" type="submit"><i class="fa-solid fa-check" aria-hidden="true"></i> Approve machine</button>
                  </form>
                </div>
                <div class="col-md-6">
                  <form method="POST" action="{{ route('admin.machines.reject', $sm) }}" onsubmit="return confirm('Reject this machine?');">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="return_search" value="{{ $search }}">
                    <label class="form-label form-required" for="rejection-reason">Rejection reason</label>
                    <textarea class="form-control mb-2 @error('rejection_reason', 'machineApproval') is-invalid @enderror" id="rejection-reason" name="rejection_reason" rows="3" maxlength="1000" required placeholder="Explain what needs to be fixed">{{ old('rejection_reason') }}</textarea>
                    @error('rejection_reason', 'machineApproval') <div class="invalid-feedback d-block mb-2" role="alert">{{ $message }}</div> @enderror
                    <button class="btn-im btn-im-danger" type="submit"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Reject machine</button>
                  </form>
                </div>
              </div>
            @else
              <div class="im-alert im-alert-info mt-3 mb-0">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                <div>This machine is already {{ $sm->approval_status }}. Approval actions are only available for pending machines.</div>
              </div>
            @endif
          </div>
        </div>
      @endif

      <div class="table-responsive" tabindex="0" role="region" aria-label="Pending machine approvals table">
        <table class="im-table">
          <caption class="visually-hidden">Machines awaiting approval with machine and owner details, status, and actions.</caption>
          <thead>
            <tr>
              <th scope="col">Machine</th>
              <th scope="col">Owner / Company</th>
              <th scope="col">Location</th>
              <th scope="col">Submitted</th>
              <th scope="col">Status</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($machines as $machine)
              <tr>
                <td>
                  <p class="table-cell-title mb-0">{{ $machine->name }}</p>
                  <span class="table-cell-id">{{ $machine->machine_code }}</span>
                  <span class="d-block table-cell-subtext">&#8377;{{ number_format((float)$machine->hourly_rate, 2) }}/hr</span>
                </td>
                <td>
                  <p class="table-cell-title mb-0">{{ $machine->company?->user?->name ?? '—' }}</p>
                  <span class="table-cell-subtext d-block">{{ $machine->company?->company_name ?? '—' }}</span>
                  <span class="table-cell-subtext d-block">{{ $machine->company?->user?->email ?? '' }}</span>
                </td>
                <td>{{ $machine->city }}, {{ $machine->state }}</td>
                <td>{{ $machine->created_at?->format('d M Y, h:i A') ?? '—' }}</td>
                <td><span class="status-badge status-pending"><i class="fa-regular fa-clock" aria-hidden="true"></i> Pending</span></td>
                <td>
                  <div class="table-actions">
                    <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.machine-approvals', array_filter(['search'=>$search,'machine'=>$machine->id], fn($v)=>$v!=='' && $v!==null)) }}"><i class="fa-solid fa-eye" aria-hidden="true"></i> Review</a>
                  </div>
                </td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-center py-4 text-muted">No pending machines. All caught up.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="dashboard-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Showing {{ $machines->firstItem() ?? 0 }}–{{ $machines->lastItem() ?? 0 }} of {{ $machines->total() }} pending machines.</span>
      {{ $machines->links() }}
    </div>
  </section>
@endsection