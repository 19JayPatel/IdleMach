@extends('layouts.owner')

@section('title', 'Machine Details - IdleMach Owner')

@section('meta_description', 'Database-backed details for a machine owned by your company.')

@section('page_title', 'Machine Details')

@section('content')
          <div class="dashboard-header">
            <div>
              <p class="eyebrow">My business</p>
              <h1 class="dashboard-title">Machine Details</h1>
              <p class="dashboard-subtitle">
                Saved details for <strong>{{ $machine->name }}</strong> ({{ $machine->machine_code }}).
              </p>
            </div>
            <div class="dashboard-header-actions">
              <a class="btn-im btn-im-outline" href="{{ route('owner.machines') }}">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Back to My Machines
              </a>
              <a class="btn-im btn-im-primary" href="{{ route('owner.machines.edit', $machine) }}">
                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                Edit machine
              </a>
            </div>
          </div>

          @if (session('machine_status'))
            <div class="im-alert im-alert-success mb-3" role="status">
              <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
              <div>{{ session('machine_status') }}</div>
            </div>
          @endif

          @error('machine_delete')
            <div class="im-alert im-alert-danger mb-3" role="alert">
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <div>{{ $message }}</div>
            </div>
          @enderror

          @php
            $approvalClass = match ($machine->approval_status) {
                'approved' => 'status-approved',
                'rejected' => 'status-rejected',
                default => 'status-pending',
            };
            $operationClass = match ($machine->operational_status) {
                'active' => 'status-active',
                'inactive' => 'status-inactive',
                default => 'status-pending',
            };
          @endphp

          <section class="dashboard-card" aria-labelledby="machine-detail-heading">
            <div class="dashboard-card-header">
              <h2 class="dashboard-card-title" id="machine-detail-heading">
                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                {{ $machine->name }}
              </h2>
              <span class="text-muted small">{{ $machine->machine_type }}</span>
            </div>
            <div class="dashboard-card-body">
              <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                <span class="status-badge {{ $approvalClass }}">
                  {{ ucfirst($machine->approval_status) }}
                </span>
                <span class="status-badge {{ $operationClass }}">
                  {{ ucfirst($machine->operational_status) }}
                </span>
              </div>

              <dl class="row mb-0">
                <dt class="col-sm-4">Machine code</dt>
                <dd class="col-sm-8">{{ $machine->machine_code }}</dd>

                <dt class="col-sm-4">Company</dt>
                <dd class="col-sm-8">{{ $machine->company?->company_name ?: '—' }}</dd>

                <dt class="col-sm-4">Machine type</dt>
                <dd class="col-sm-8">{{ $machine->machine_type }}</dd>

                <dt class="col-sm-4">Brand / model</dt>
                <dd class="col-sm-8">
                  {{ $machine->brand ?: '—' }} {{ $machine->model ? '('.$machine->model.')' : '' }}
                </dd>

                <dt class="col-sm-4">Description</dt>
                <dd class="col-sm-8">{{ $machine->description }}</dd>

                <dt class="col-sm-4">Address</dt>
                <dd class="col-sm-8">{{ $machine->address ?: '—' }}</dd>

                <dt class="col-sm-4">City</dt>
                <dd class="col-sm-8">{{ $machine->city }}</dd>

                <dt class="col-sm-4">State</dt>
                <dd class="col-sm-8">{{ $machine->state }}</dd>

                <dt class="col-sm-4">Pincode</dt>
                <dd class="col-sm-8">{{ $machine->pincode }}</dd>

                <dt class="col-sm-4">Hourly rate</dt>
                <dd class="col-sm-8">&#8377;{{ $machine->hourly_rate }}/hr</dd>

                <dt class="col-sm-4">Last updated</dt>
                <dd class="col-sm-8 mb-0">{{ $machine->updated_at?->format('d M Y, H:i') }}</dd>
              </dl>
            </div>
            <div class="dashboard-card-footer">
              <form
                class="owner-delete-machine-detail-form"
                method="POST"
                action="{{ route('owner.machines.destroy', $machine) }}"
                data-confirm="Delete {{ $machine->name }}? This cannot be undone."
              >
                @csrf
                @method('DELETE')
                <button class="btn-im btn-im-danger btn-im-sm" type="submit">
                  <i class="fa-solid fa-trash" aria-hidden="true"></i>
                  Delete machine
                </button>
              </form>
            </div>
          </section>

@push('scripts')
    <script>
      document.addEventListener("DOMContentLoaded", function () {
        var form = document.querySelector(".owner-delete-machine-detail-form");
        if (!form) {
          return;
        }

        form.addEventListener("submit", function (event) {
          var message = form.getAttribute("data-confirm") || "Delete this machine?";
          if (!window.confirm(message)) {
            event.preventDefault();
          }
        });
      });
    </script>
@endpush
@endsection
