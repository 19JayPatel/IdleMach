@extends('layouts.owner')

@section('title', 'My Machines - IdleMach Owner')

@section('meta_description', 'Owner machine listings backed by the database, with approval status, operational status, location, rental rate, and management actions.')

@section('page_title', 'My Machines')

@section('content')
          <div class="dashboard-header">
            <div>
              <p class="eyebrow">My business</p>
              <h1 class="dashboard-title">My Machines</h1>
              <p class="dashboard-subtitle">
                Every machine owned by your company, with its approval status,
                operational status, location, rental rate, and management actions.
              </p>
            </div>
            <div class="dashboard-header-actions">
              <a
                class="btn-im btn-im-primary"
                href="{{ route('owner.add-machine') }}"
              >
                <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
                Add machine
              </a>
            </div>
          </div>

          @php
            $addMachineFieldErrors = collect(['name', 'machine_type', 'brand', 'model', 'description', 'address', 'city', 'state', 'pincode', 'hourly_rate', 'images']);
            $openAddMachineModal = $addMachineFieldErrors->contains(
                fn (string $field): bool => $errors->has($field) || $errors->has($field.'.*')
            );
          @endphp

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

          @error('operational_status', 'operationalStatus')
            <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-operational-status-validation-alert">
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <div>{{ $message }}</div>
            </div>
          @enderror

          @if ($openAddMachineModal)
            <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-add-machine-validation-alert">
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <div>Please correct the highlighted fields in the Add machine form.</div>
            </div>
          @endif

          @if (isset($editingMachine) && $editingMachine)
            <span
              id="owner-edit-auto-open"
              data-machine-id="{{ $editingMachine->id }}"
              hidden
            ></span>
          @endif

          @if ($openAddMachineModal)
            <span id="owner-add-auto-open" hidden></span>
          @endif

          <section class="dashboard-card" aria-labelledby="machine-filters-heading">
            <div class="dashboard-card-header">
              <h2 class="dashboard-card-title" id="machine-filters-heading">
                <i class="fa-solid fa-filter" aria-hidden="true"></i>
                Search and filter
              </h2>
              <span class="text-muted small">Your company records only</span>
            </div>
            <div class="dashboard-card-body">
              <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6">
                  <label class="form-label" for="owner-machine-search"
                    >Search machines</label
                  >
                  <input
                    class="form-control"
                    id="owner-machine-search"
                    type="search"
                    placeholder="Search by name, code, type, or location"
                  />
                </div>
                <div class="col-6 col-md-3">
                  <label class="form-label" for="owner-machine-status-filter"
                    >Status</label
                  >
                  <select class="form-select" id="owner-machine-status-filter">
                    <option value="">All statuses</option>
                    <option value="pending">Pending approval</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Rejected</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                  </select>
                </div>
                <div class="col-6 col-md-3">
                  <button
                    class="btn-im btn-im-outline w-100"
                    type="button"
                    id="owner-machine-filter-reset"
                  >
                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                    Reset
                  </button>
                </div>
              </div>
            </div>
          </section>

          <section
            class="dashboard-card"
            id="my-machines"
            aria-labelledby="my-machines-heading"
          >
            <div class="dashboard-card-header">
              <h2 class="dashboard-card-title" id="my-machines-heading">
                <i class="fa-solid fa-gears" aria-hidden="true"></i>
                My machines
              </h2>
              <div class="dashboard-card-actions">
                @php
                  $from = $machines->firstItem() ?? 0;
                  $to = $machines->lastItem() ?? 0;
                @endphp
                <span class="text-muted small">Showing {{ $from }}–{{ $to }} of {{ $machines->total() }} listings</span>
                <button
                  class="btn-im btn-im-primary btn-im-sm"
                  type="button"
                  data-bs-toggle="modal"
                  data-bs-target="#modal-add-machine"
                >
                  <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
                  Add machine
                </button>
              </div>
            </div>
            <div class="dashboard-card-body dashboard-card-body-flush">
              @if ($machines->isEmpty())
                <div class="empty-state" role="status">
                  <div class="empty-state-icon">
                    <i class="fa-solid fa-gears" aria-hidden="true"></i>
                  </div>
                  <h3 class="h5 mb-2">No machines yet</h3>
                  <p class="text-muted mb-3">
                    Add your first machine to submit it for admin approval. New
                    listings stay pending until an admin approves them.
                  </p>
                  <a class="btn-im btn-im-primary" href="{{ route('owner.add-machine') }}">
                    <i class="fa-solid fa-circle-plus me-1" aria-hidden="true"></i>
                    Add your first machine
                  </a>
                </div>
              @else
                <span class="table-scroll-hint" hidden>
                  <i class="fa-solid fa-arrows-left-right" aria-hidden="true"></i>
                  Scroll the table sideways to see all columns.
                </span>
                <div
                  class="table-responsive"
                  tabindex="0"
                  role="region"
                  aria-label="Owner machine listings table"
                >
                  <table class="im-table table-machines" id="my-machines-table">
                    <caption class="visually-hidden">
                      Machine listings owned by your company, with type, location, rate, approval status, operational status, and actions.
                    </caption>
                    <thead>
                      <tr>
                        <th scope="col">Machine</th>
                        <th scope="col">Type / process</th>
                        <th scope="col">Location</th>
                        <th scope="col">Rate</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      @foreach ($machines as $machine)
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
                        <tr data-owner-machine-id="{{ $machine->id }}">
                          <td>
                            @php($machineThumb = $machine->images->firstWhere('is_primary', true) ?? $machine->images->first())
                            @php($machineThumbUrl = $machineThumb?->url())
                            <div class="machine-name-cell">
                              <img
                                class="machine-thumb"
                                src="{{ $machineThumbUrl ?: asset('assets/images/machine-turning.svg') }}"
                                alt="{{ $machineThumbUrl ? 'Image for '.$machine->name : 'No image available for '.$machine->name }}"
                                width="48"
                                height="48"
                                loading="lazy"
                                onerror="this.onerror=null;this.src='{{ asset('assets/images/machine-turning.svg') }}';"
                              />
                              <div>
                                <p class="table-cell-title mb-0">
                                  {{ $machine->name }}
                                </p>
                                <span class="table-cell-subtext d-block"
                                  >{{ $machine->brand ?: '—' }} ({{ $machine->model ?: '—' }})</span
                                >
                                <span class="table-cell-id">Code: {{ $machine->machine_code }}</span>
                              </div>
                            </div>
                          </td>
                          <td>
                            <span class="badge bg-light text-dark border mb-1"
                              >{{ $machine->machine_type }}</span
                            >
                          </td>
                          <td>{{ $machine->city }}, {{ $machine->state }} {{ $machine->pincode }}</td>
                          <td>
                            <div class="fw-semibold text-dark machine-rate-text">
                              &#8377;{{ $machine->hourly_rate }}/hr
                            </div>
                          </td>
                          <td class="machine-status-cell">
                            <span class="status-badge {{ $approvalClass }} d-block mb-1">
                              {{ ucfirst($machine->approval_status) }}
                            </span>
                            <span class="status-badge {{ $operationClass }} d-block">
                              {{ ucfirst($machine->operational_status) }}
                            </span>
                          </td>
                          <td class="machine-actions-cell">
                            <div class="table-actions">
                              <a
                                class="btn-im btn-im-outline btn-im-sm"
                                href="{{ route('owner.machines.show', $machine) }}"
                              >
                                <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                View
                              </a>
                              <button
                                class="btn-im btn-im-outline btn-im-sm"
                                type="button"
                                data-action="owner-edit-machine"
                                data-machine-id="{{ $machine->id }}"
                                data-machine-code="{{ $machine->machine_code }}"
                                data-name="{{ $machine->name }}"
                                data-machine-type="{{ $machine->machine_type }}"
                                data-brand="{{ $machine->brand }}"
                                data-model="{{ $machine->model }}"
                                data-description="{{ $machine->description }}"
                                data-address="{{ $machine->address }}"
                                data-city="{{ $machine->city }}"
                                data-state="{{ $machine->state }}"
                                data-pincode="{{ $machine->pincode }}"
                                data-hourly-rate="{{ $machine->hourly_rate }}"
                                data-update-url="{{ route('owner.machines.update', $machine) }}"
                              >
                                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                Edit
                              </button>
                              <a
                                class="btn-im btn-im-outline btn-im-sm"
                                href="{{ route('owner.availability', ['machine' => $machine->id]) }}"
                              >
                                <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                                Availability
                              </a>
                              @if ($machine->approval_status === \App\Models\Machine::APPROVAL_APPROVED && $machine->operational_status !== \App\Models\Machine::OPERATION_ACTIVE)
                                <form
                                  class="d-inline owner-operational-status-form"
                                  method="POST"
                                  action="{{ route('owner.machines.operational-status.update', $machine) }}"
                                  data-confirm="Activate {{ $machine->name }} for marketplace bookings?"
                                >
                                  @csrf
                                  @method('PATCH')
                                  <input type="hidden" name="operational_status" value="{{ \App\Models\Machine::OPERATION_ACTIVE }}">
                                  <button class="btn-im btn-im-outline btn-im-sm" type="submit">
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                    Activate
                                  </button>
                                </form>
                              @elseif ($machine->operational_status === \App\Models\Machine::OPERATION_ACTIVE)
                                <form
                                  class="d-inline owner-operational-status-form"
                                  method="POST"
                                  action="{{ route('owner.machines.operational-status.update', $machine) }}"
                                  data-confirm="Deactivate {{ $machine->name }}? Existing bookings remain intact."
                                >
                                  @csrf
                                  @method('PATCH')
                                  <input type="hidden" name="operational_status" value="{{ \App\Models\Machine::OPERATION_INACTIVE }}">
                                  <button class="btn-im btn-im-outline btn-im-sm" type="submit">
                                    <i class="fa-solid fa-circle-pause" aria-hidden="true"></i>
                                    Deactivate
                                  </button>
                                </form>
                              @endif
                              <form
                                class="d-inline owner-delete-machine-form"
                                method="POST"
                                action="{{ route('owner.machines.destroy', $machine) }}"
                                data-confirm="Delete {{ $machine->name }}? This cannot be undone."
                              >
                                @csrf
                                @method('DELETE')
                                <button class="btn-im btn-im-danger btn-im-sm" type="submit">
                                  <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                  Delete
                                </button>
                              </form>
                            </div>
                          </td>
                        </tr>
                      @endforeach
                    </tbody>
                  </table>
                </div>
              @endif
            </div>
            <div class="dashboard-card-footer dashboard-card-footer-stack">
              <span
                >Approval and operational status are separate. Owners can activate only
                approved machines and may deactivate their machines at any time. Admin
                approval is never changed by an owner. Existing bookings remain intact
                when a machine is deactivated.</span
              >
              @if ($machines->hasPages())
                <nav class="marketplace-pagination" aria-label="Machine listing pagination">
                  {{ $machines->onEachSide(1)->links('pagination::bootstrap-5') }}
                </nav>
              @endif
            </div>
          </section>

@push('scripts')
    <script>
      document.addEventListener("DOMContentLoaded", function () {
        var table = document.getElementById("my-machines-table");
        var search = document.getElementById("owner-machine-search");
        var status = document.getElementById("owner-machine-status-filter");
        var reset = document.getElementById("owner-machine-filter-reset");

        if (table && search && status && reset) {
          function applyFilters() {
            var term = (search.value || "").toLowerCase();
            var state = (status.value || "").toLowerCase();
            Array.prototype.forEach.call(
              table.querySelectorAll("tbody tr"),
              function (row) {
                var statusCell = row.querySelector(".machine-status-cell");
                var rowStatus = statusCell ? statusCell.textContent.toLowerCase() : "";
                var matchesTerm = !term || row.textContent.toLowerCase().indexOf(term) !== -1;
                var matchesStatus = !state || rowStatus.indexOf(state) !== -1;
                row.hidden = !(matchesTerm && matchesStatus);
              }
            );
          }

          search.addEventListener("input", applyFilters);
          status.addEventListener("change", applyFilters);
          reset.addEventListener("click", function () {
            search.value = "";
            status.value = "";
            applyFilters();
          });
        }

        document.querySelectorAll(".owner-delete-machine-form, .owner-operational-status-form").forEach(function (form) {
          form.addEventListener("submit", function (event) {
            var message = form.getAttribute("data-confirm") || "Confirm this change?";
            if (!window.confirm(message)) {
              event.preventDefault();
            }
          });
        });
      });
    </script>
@endpush
@endsection
