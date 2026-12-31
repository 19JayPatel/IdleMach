@extends('layouts.admin')
@section('title', 'Contact enquiries | IdleMach')
@section('content')
  @php
    $unreadEnquiries = \App\Models\Enquiry::where('status', 'pending')->count();
    $enquiryBadgeClass = fn (string $status): string => match ($status) {
      'pending' => 'status-pending',
      'read' => 'status-info',
      'resolved' => 'status-completed',
      default => 'status-neutral',
    };
    $enquiryBadgeIcon = fn (string $status): string => match ($status) {
      'pending' => 'fa-regular fa-clock',
      'read' => 'fa-regular fa-envelope-open',
      'resolved' => 'fa-solid fa-circle-check',
      default => 'fa-regular fa-circle',
    };
  @endphp

  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Contact enquiries</h1>
      <p class="dashboard-subtitle">Review public messages and track their resolution status.</p>
    </div>
  </div>

  @if (session('saved'))
    <div class="im-alert im-alert-success mb-3" role="status">
      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
      <div>{{ session('saved') }}</div>
    </div>
  @endif
  @if ($errors->any())
    <div class="im-alert im-alert-danger mb-3" role="alert">
      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
      <div>
        <strong>Please check the form.</strong>
        <ul class="mb-0 mt-1 ps-3">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    </div>
  @endif

  @isset($enquiry)
    <section class="dashboard-card" aria-labelledby="enquiry-details-heading">
      <div class="dashboard-card-header">
        <h2 class="dashboard-card-title" id="enquiry-details-heading">
          <i class="fa-regular fa-envelope" aria-hidden="true"></i> Enquiry details
        </h2>
        <span class="status-badge {{ $enquiryBadgeClass($enquiry->status) }}">
          <i class="{{ $enquiryBadgeIcon($enquiry->status) }}" aria-hidden="true"></i>
          {{ ucfirst($enquiry->status) }}
        </span>
      </div>
      <div class="dashboard-card-body">
        <a class="btn-im btn-im-outline btn-im-sm mb-3" href="{{ route('admin.enquiries') }}">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i> All enquiries
        </a>
        <h3 class="h4 mb-3 text-break">{{ $enquiry->subject }}</h3>
        <dl class="row mb-4">
          <dt class="col-sm-3">From</dt><dd class="col-sm-9 text-break">{{ $enquiry->name }}</dd>
          <dt class="col-sm-3">Email</dt><dd class="col-sm-9 text-break">{{ $enquiry->email }}</dd>
          <dt class="col-sm-3">Received</dt><dd class="col-sm-9">{{ $enquiry->created_at?->format('d M Y, h:i A') }} UTC</dd>
        </dl>
        <div class="p-3 mb-4 border rounded bg-white text-break" style="white-space:pre-wrap">{{ $enquiry->message }}</div>
        <form method="post" action="{{ route('admin.enquiries.update', $enquiry) }}" class="row g-3 align-items-end">
          @csrf @method('PATCH')
          <div class="col-12 col-sm-7 col-md-5">
            <label class="form-label" for="enquiry-status">Update status</label>
            <select class="form-select enquiry-status-select @error('status') is-invalid @enderror" id="enquiry-status" name="status" aria-describedby="enquiry-status-help">
              @foreach(\App\Models\Enquiry::STATUSES as $status)
                <option @selected(old('status', $enquiry->status) === $status) value="{{ $status }}">{{ ucfirst($status) }}</option>
              @endforeach
            </select>
            <div class="form-text" id="enquiry-status-help">Pending marks this enquiry as unread.</div>
            @error('status') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
          </div>
          <div class="col-12 col-sm-5 col-md-3">
            <button class="btn-im btn-im-primary w-100" type="submit">
              <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save status
            </button>
          </div>
        </form>
      </div>
    </section>
  @else
    <section class="dashboard-card" aria-labelledby="enquiry-inbox-heading">
      <div class="dashboard-card-header">
        <h2 class="dashboard-card-title" id="enquiry-inbox-heading"><i class="fa-solid fa-inbox" aria-hidden="true"></i> Inbox</h2>
        <span class="badge text-bg-light border">{{ $unreadEnquiries }} unread</span>
      </div>
      <div class="dashboard-card-body">
        <form method="GET" action="{{ route('admin.enquiries') }}" class="row g-3 align-items-end mb-4" role="search">
          <div class="col-12 col-md-6">
            <label class="form-label" for="enquiry-search">Search enquiries</label>
            <input class="form-control" id="enquiry-search" type="search" name="q" maxlength="120" value="{{ request('q') }}" placeholder="Name, email, subject or message">
          </div>
          <div class="col-12 col-sm-7 col-md-3">
            <label class="form-label" for="enquiry-status-filter">Status</label>
            <select class="form-select enquiry-status-select" id="enquiry-status-filter" name="status">
              <option value="">All statuses</option>
              @foreach(\App\Models\Enquiry::STATUSES as $status)
                <option @selected(request('status') === $status) value="{{ $status }}">{{ ucfirst($status) }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-12 col-sm-5 col-md-3 d-flex gap-2">
            <button class="btn-im btn-im-primary flex-fill" type="submit">
              <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Filter
            </button>
            <a class="btn-im btn-im-outline" href="{{ route('admin.enquiries') }}">Reset</a>
          </div>
        </form>

        @forelse($items as $item)
          <article class="py-3 border-bottom d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div class="flex-grow-1 text-break">
              <a class="fw-semibold" href="{{ route('admin.enquiries.show', $item) }}">{{ $item->subject }}</a>
              <div class="small text-muted">{{ $item->name }} · {{ $item->email }} · {{ $item->created_at?->format('d M Y, h:i A') }} UTC</div>
            </div>
            <span class="status-badge {{ $enquiryBadgeClass($item->status) }}">
              <i class="{{ $enquiryBadgeIcon($item->status) }}" aria-hidden="true"></i>
              {{ ucfirst($item->status) }}
            </span>
          </article>
        @empty
          <div class="empty-state" role="status">
            <div class="empty-state-icon"><i class="fa-regular fa-inbox" aria-hidden="true"></i></div>
            <h3 class="empty-state-title">No enquiries found</h3>
            <p class="empty-state-text">Try a different search term or status filter.</p>
          </div>
        @endforelse
        @if ($items->hasPages())
          <div class="mt-3">{{ $items->links() }}</div>
        @endif
      </div>
    </section>
  @endisset
@endsection
