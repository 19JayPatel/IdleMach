@extends('layouts.owner')

@section('title', 'Machine Availability - IdleMach Owner')

@section('meta_description', 'Manage recurring weekly availability for machines owned by your company.')

@section('page_title', 'Machine Availability')

@section('content')
          <div class="dashboard-header">
            <div>
              <p class="eyebrow">My business</p>
              <h1 class="dashboard-title">Machine Availability</h1>
              <p class="dashboard-subtitle">
                Set the recurring weekly availability for each of your machines.
                This schedule is used for future booking availability checks.
              </p>
            </div>
            <div class="dashboard-header-actions">
              <a class="btn-im btn-im-outline" href="{{ route('owner.machines') }}">
                <i class="fa-solid fa-gears" aria-hidden="true"></i>
                My machines
              </a>
            </div>
          </div>

          @if (session('availability_status'))
            <div class="im-alert im-alert-success mb-3" role="status">
              <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
              <div>{{ session('availability_status') }}</div>
            </div>
          @endif

          @if ($errors->any())
            <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-availability-validation-alert">
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <div>
                <p class="mb-1">The weekly schedule could not be saved:</p>
                <ul class="mb-0">
                  @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                  @endforeach
                </ul>
              </div>
            </div>
          @endif

          @if ($machines->isEmpty())
            <section class="dashboard-card" aria-labelledby="availability-empty-heading">
              <div class="dashboard-card-header">
                <h2 class="dashboard-card-title" id="availability-empty-heading">
                  <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                  Weekly schedule
                </h2>
              </div>
              <div class="dashboard-card-body">
                <div class="empty-state mb-0" role="status">
                  <div class="empty-state-icon">
                    <i class="fa-solid fa-gears" aria-hidden="true"></i>
                  </div>
                  <h3 class="h5 mb-2">No machines available</h3>
                  <p class="text-muted mb-3">
                    Add a machine first, then configure its weekly availability.
                  </p>
                  <a class="btn-im btn-im-primary" href="{{ route('owner.add-machine') }}">
                    <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
                    Add machine
                  </a>
                </div>
              </div>
            </section>
          @else
            <section class="dashboard-card" aria-labelledby="availability-machine-heading">
              <div class="dashboard-card-header">
                <h2 class="dashboard-card-title" id="availability-machine-heading">
                  <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                  Select machine
                </h2>
                <span class="text-muted small">{{ $machines->count() }} {{ \Illuminate\Support\Str::plural('machine', $machines->count()) }}</span>
              </div>
              <div class="dashboard-card-body">
                <form method="GET" action="{{ route('owner.availability') }}" class="row g-3 align-items-end" id="owner-availability-machine-form">
                  <div class="col-12 col-md-8">
                    <label class="form-label" for="owner-availability-machine">Machine</label>
                    <select class="form-select" id="owner-availability-machine" name="machine">
                      @foreach ($machines as $machineOption)
                        <option value="{{ $machineOption->id }}" @selected($selectedMachine && (int) $selectedMachine->id === (int) $machineOption->id)>
                          {{ $machineOption->name }} ({{ $machineOption->machine_code }})
                        </option>
                      @endforeach
                    </select>
                  </div>
                  <div class="col-12 col-md-4">
                    <button class="btn-im btn-im-outline w-100" type="submit">
                      <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                      Load schedule
                    </button>
                  </div>
                </form>
                @if ($selectedMachine)
                  <p class="form-text mt-3 mb-0">
                    Editing schedule for <strong>{{ $selectedMachine->name }}</strong> ({{ $selectedMachine->machine_code }}).
                    Approval: {{ ucfirst($selectedMachine->approval_status) }}. Operational status: {{ ucfirst($selectedMachine->operational_status) }}.
                  </p>
                @endif
              </div>
            </section>

            <section class="dashboard-card mt-4" aria-labelledby="weekly-schedule-heading">
              <div class="dashboard-card-header">
                <h2 class="dashboard-card-title" id="weekly-schedule-heading">
                  <i class="fa-solid fa-calendar-week" aria-hidden="true"></i>
                  Weekly schedule
                </h2>
                <span class="text-muted small">Recurring local times ({{ config('app.timezone') }})</span>
              </div>
              <div class="dashboard-card-body">
                @if (! $selectedMachine)
                  <div class="empty-state mb-0" role="status">
                    <p class="mb-0 text-muted">Select a machine to view its weekly schedule.</p>
                  </div>
                @else
                  <p class="form-text">
                    Mark each day as available or unavailable. For available days, provide a start and end time.
                    End time must be later than start time. Overnight availability is not supported.
                  </p>
                  @php
                    $hasMultiplePeriods = collect($scheduleByDay)->contains(fn ($day) => is_array($day) && ! empty($day['has_multiple_periods']));
                  @endphp
                  @if ($hasMultiplePeriods)
                    <div class="im-alert im-alert-danger mb-3" role="alert">
                      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                      <div>
                        This machine has multiple availability periods on at least one day. This form supports one period per day and cannot safely overwrite those records.
                        No changes can be saved until the schedule is corrected.
                      </div>
                    </div>
                  @endif
                  <form method="POST" action="{{ route('owner.machines.weekly-schedule.update', $selectedMachine) }}" id="owner-weekly-schedule-form">
                    @csrf
                    @method('PATCH')

                    <span class="table-scroll-hint" hidden>
                      <i class="fa-solid fa-arrows-left-right" aria-hidden="true"></i>
                      Scroll the table sideways to see all columns.
                    </span>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Weekly availability schedule table">
                      <table class="im-table availability-week-table">
                        <caption class="visually-hidden">Weekly availability schedule for {{ $selectedMachine->name }}.</caption>
                        <thead>
                          <tr>
                            <th scope="col">Day</th>
                            <th scope="col">Available</th>
                            <th scope="col">Start time</th>
                            <th scope="col">End time</th>
                          </tr>
                        </thead>
                        <tbody>
                          @foreach ($dayNames as $dayNumber => $dayName)
                            @php
                              $saved = $scheduleByDay[$dayNumber] ?? ['is_available' => false, 'start_time' => '', 'end_time' => ''];
                              $oldAvailable = old("schedule.$dayNumber.is_available");
                              $isAvailable = $oldAvailable !== null
                                  ? ($oldAvailable === '1' || $oldAvailable === 1 || $oldAvailable === true || $oldAvailable === 'true')
                                  : (bool) ($saved['is_available'] ?? false);
                              $startValue = old("schedule.$dayNumber.start_time", $saved['start_time'] ?? '');
                              $endValue = old("schedule.$dayNumber.end_time", $saved['end_time'] ?? '');
                              $rowId = 'schedule-day-' . $dayNumber;
                            @endphp
                            <tr data-availability-row="{{ $dayNumber }}">
                              <td>
                                <span class="table-cell-title">{{ $dayName }}</span>
                              </td>
                              <td>
                                <input type="hidden" name="schedule[{{ $dayNumber }}][is_available]" value="0">
                                <div class="form-check form-switch">
                                  <input
                                    class="form-check-input"
                                    type="checkbox"
                                    role="switch"
                                    id="{{ $rowId }}-available"
                                    name="schedule[{{ $dayNumber }}][is_available]"
                                    value="1"
                                    @checked($isAvailable)
                                    data-availability-toggle="{{ $dayNumber }}"
                                  >
                                  <label class="form-check-label" for="{{ $rowId }}-available">
                                    <span class="visually-hidden">{{ $dayName }} available</span>
                                    <span data-availability-label="{{ $dayNumber }}">{{ $isAvailable ? 'Available' : 'Unavailable' }}</span>
                                  </label>
                                </div>
                                @error("schedule.$dayNumber.is_available")
                                  <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                              </td>
                              <td>
                                <label class="visually-hidden" for="{{ $rowId }}-start">{{ $dayName }} start time</label>
                                <input
                                  class="form-control @error("schedule.$dayNumber.start_time") is-invalid @enderror"
                                  type="time"
                                  id="{{ $rowId }}-start"
                                  name="schedule[{{ $dayNumber }}][start_time]"
                                  value="{{ $startValue }}"
                                  step="60"
                                  data-availability-time="start"
                                  data-day="{{ $dayNumber }}"
                                  @disabled(! $isAvailable)
                                >
                                @error("schedule.$dayNumber.start_time")
                                  <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                              </td>
                              <td>
                                <label class="visually-hidden" for="{{ $rowId }}-end">{{ $dayName }} end time</label>
                                <input
                                  class="form-control @error("schedule.$dayNumber.end_time") is-invalid @enderror"
                                  type="time"
                                  id="{{ $rowId }}-end"
                                  name="schedule[{{ $dayNumber }}][end_time]"
                                  value="{{ $endValue }}"
                                  step="60"
                                  data-availability-time="end"
                                  data-day="{{ $dayNumber }}"
                                  @disabled(! $isAvailable)
                                >
                                @error("schedule.$dayNumber.end_time")
                                  <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                              </td>
                            </tr>
                          @endforeach
                        </tbody>
                      </table>
                    </div>

                    @error('schedule')
                      <div class="invalid-feedback d-block mt-2">{{ $message }}</div>
                    @enderror

                    <div class="d-flex flex-wrap gap-2 mt-4">
                      <button class="btn-im btn-im-primary" type="submit">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                        Save weekly schedule
                      </button>
                      <a class="btn-im btn-im-outline" href="{{ route('owner.availability', ['machine' => $selectedMachine->id]) }}">
                        Reset
                      </a>
                    </div>
                  </form>
                @endif
              </div>
              <div class="dashboard-card-footer">
                <span>
                  Weekly schedules define recurring availability only. They do not create bookings, do not override existing bookings,
                  and do not make a machine publicly bookable by themselves. Date-specific exceptions and reserved periods are future features.
                </span>
              </div>
            </section>
          @endif

@push('scripts')
    <script>
      document.addEventListener("DOMContentLoaded", function () {
        var machineSelect = document.getElementById("owner-availability-machine");
        var machineForm = document.getElementById("owner-availability-machine-form");
        if (machineSelect && machineForm) {
          machineSelect.addEventListener("change", function () {
            machineForm.submit();
          });
        }

        document.querySelectorAll("[data-availability-toggle]").forEach(function (toggle) {
          var day = toggle.getAttribute("data-availability-toggle");
          var row = document.querySelector('[data-availability-row="' + day + '"]');
          var label = document.querySelector('[data-availability-label="' + day + '"]');
          if (!row) {
            return;
          }

          function sync() {
            var enabled = toggle.checked;
            row.querySelectorAll('[data-availability-time]').forEach(function (input) {
              input.disabled = !enabled;
              if (!enabled) {
                input.value = "";
              }
            });
            if (label) {
              label.textContent = enabled ? "Available" : "Unavailable";
            }
          }

          toggle.addEventListener("change", sync);
          if (label) {
            label.textContent = toggle.checked ? "Available" : "Unavailable";
          }
        });
      });
    </script>
@endpush
@endsection
