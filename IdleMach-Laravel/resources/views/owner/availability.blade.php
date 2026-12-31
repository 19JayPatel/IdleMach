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

          @if ($errors->default->any())
            <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-availability-validation-alert">
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <div>
                <p class="mb-1">The weekly schedule could not be saved:</p>
                <ul class="mb-0">
                  @foreach ($errors->default->all() as $message)
                    <li>{{ $message }}</li>
                  @endforeach
                </ul>
              </div>
            </div>
          @endif

          @if (session('availability_exception_status'))
            <div class="im-alert im-alert-success mb-3" role="status">
              <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
              <div>{{ session('availability_exception_status') }}</div>
            </div>
          @endif

          @if (session('reserved_period_status'))
            <div class="im-alert im-alert-success mb-3" role="status">
              <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
              <div>{{ session('reserved_period_status') }}</div>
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
                <span class="text-muted small">Recurring local times ({{ \App\Support\BookingTime::label() }})</span>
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
                  and do not make a machine publicly bookable by themselves. Use the sections below for date-specific overrides and blocks.
                </span>
              </div>
            </section>

            <section class="dashboard-card mt-4" aria-labelledby="availability-exceptions-heading">
              <div class="dashboard-card-header">
                <h2 class="dashboard-card-title" id="availability-exceptions-heading">
                  <i class="fa-solid fa-calendar-day" aria-hidden="true"></i>
                  Availability exceptions
                </h2>
                <span class="text-muted small">{{ $exceptions->count() }} record{{ $exceptions->count() === 1 ? '' : 's' }}</span>
              </div>
              <div class="dashboard-card-body dashboard-card-footer-stack">
                @if (! $selectedMachine)
                  <div class="empty-state mb-0" role="status">
                    <p class="mb-0 text-muted">Select a machine to view and manage its availability exceptions.</p>
                  </div>
                @else
                  <p class="form-text mb-0">
                    Exceptions override recurring weekly availability for a specific date. Existing bookings are never modified.
                    One exception is allowed per machine per date.
                  </p>

                  @if ($errors->availabilityExceptionCreate->any())
                    <div class="im-alert im-alert-danger mb-0" role="alert" id="owner-exception-create-validation-alert">
                      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                      <div>
                        <p class="mb-1">The availability exception could not be added:</p>
                        <ul class="mb-0">
                          @foreach ($errors->availabilityExceptionCreate->all() as $message)
                            <li>{{ $message }}</li>
                          @endforeach
                        </ul>
                      </div>
                    </div>
                  @endif

                  @if ($errors->availabilityExceptionUpdate->any())
                    <div class="im-alert im-alert-danger mb-0" role="alert" id="owner-exception-update-validation-alert">
                      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                      <div>
                        <p class="mb-1">The availability exception could not be updated:</p>
                        <ul class="mb-0">
                          @foreach ($errors->availabilityExceptionUpdate->all() as $message)
                            <li>{{ $message }}</li>
                          @endforeach
                        </ul>
                      </div>
                    </div>
                  @endif

                  @if ($errors->availabilityExceptionDelete->any())
                    <div class="im-alert im-alert-danger mb-0" role="alert" id="owner-exception-delete-validation-alert">
                      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                      <div>
                        <p class="mb-1">The availability exception could not be deleted:</p>
                        <ul class="mb-0">
                          @foreach ($errors->availabilityExceptionDelete->all() as $message)
                            <li>{{ $message }}</li>
                          @endforeach
                        </ul>
                      </div>
                    </div>
                  @endif

                  @if ($exceptions->isEmpty())
                    <div class="empty-state mb-0" role="status">
                      <div class="empty-state-icon">
                        <i class="fa-regular fa-calendar-xmark" aria-hidden="true"></i>
                      </div>
                      <h3 class="h5 mb-2">No availability exceptions</h3>
                      <p class="text-muted mb-0">Add an exception for maintenance, holidays, reduced hours, or extra availability.</p>
                    </div>
                  @else
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Availability exceptions table">
                      <table class="im-table">
                        <caption class="visually-hidden">Availability exceptions for {{ $selectedMachine->name }}.</caption>
                        <thead>
                          <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Type</th>
                            <th scope="col">Time</th>
                            <th scope="col">Reason</th>
                            <th scope="col">Actions</th>
                          </tr>
                        </thead>
                        <tbody>
                          @foreach ($exceptions as $exception)
                            @php
                              $editing = (int) old('exception_id', 0) === (int) $exception->id && $errors->availabilityExceptionUpdate->any();
                            @endphp
                            <tr>
                              <td>{{ $exception->exception_date?->format('d M Y') }}</td>
                              <td><span class="badge bg-light text-dark border">{{ str_replace('_', ' ', $exception->exception_type) }}</span></td>
                              <td>
                                @if ($exception->exception_type === 'closed')
                                  <span class="text-muted">Full day</span>
                                @else
                                  {{ \App\Support\BookingTime::display($exception->start_time) }} &ndash; {{ \App\Support\BookingTime::display($exception->end_time) }}
                                @endif
                              </td>
                              <td>{{ $exception->reason ?: '&mdash;' }}</td>
                              <td>
                                <div class="table-actions">
                                  <button
                                    class="btn-im btn-im-outline btn-im-sm"
                                    type="button"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#edit-exception-{{ $exception->id }}"
                                    aria-expanded="{{ $editing ? 'true' : 'false' }}"
                                    aria-controls="edit-exception-{{ $exception->id }}"
                                  >
                                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                    Edit
                                  </button>
                                  <form
                                    method="POST"
                                    action="{{ route('owner.machines.availability-exceptions.destroy', [$selectedMachine, $exception]) }}"
                                    data-confirm="Delete this availability exception?"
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
                            <tr>
                              <td colspan="5" class="p-0 border-0">
                                <div class="collapse {{ $editing ? 'show' : '' }}" id="edit-exception-{{ $exception->id }}">
                                  <div class="p-3 border-top bg-light-subtle">
                                    <form method="POST" action="{{ route('owner.machines.availability-exceptions.update', [$selectedMachine, $exception]) }}" class="row g-3 align-items-end">
                                      @csrf
                                      @method('PATCH')
                                      <input type="hidden" name="exception_id" value="{{ $exception->id }}">
                                      <div class="col-12 col-md-3">
                                        <label class="form-label" for="edit-exception-date-{{ $exception->id }}">Date</label>
                                        <input class="form-control @error('exception_date', 'availabilityExceptionUpdate') is-invalid @enderror" id="edit-exception-date-{{ $exception->id }}" name="exception_date" type="date" value="{{ $editing ? old('exception_date', $exception->exception_date?->toDateString()) : $exception->exception_date?->toDateString() }}" required>
                                        @if ($editing) @error('exception_date', 'availabilityExceptionUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-12 col-md-3">
                                        <label class="form-label" for="edit-exception-type-{{ $exception->id }}">Type</label>
                                        <select class="form-select @error('exception_type', 'availabilityExceptionUpdate') is-invalid @enderror" id="edit-exception-type-{{ $exception->id }}" name="exception_type" required data-exception-type-select>
                                          @foreach (\App\Models\MachineAvailabilityException::TYPES as $type)
                                            <option value="{{ $type }}" @selected(($editing ? old('exception_type', $exception->exception_type) : $exception->exception_type) === $type)>{{ str_replace('_', ' ', $type) }}</option>
                                          @endforeach
                                        </select>
                                        @if ($editing) @error('exception_type', 'availabilityExceptionUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-6 col-md-2">
                                        <label class="form-label" for="edit-exception-start-{{ $exception->id }}">Start</label>
                                        <input class="form-control @error('start_time', 'availabilityExceptionUpdate') is-invalid @enderror" id="edit-exception-start-{{ $exception->id }}" name="start_time" type="time" value="{{ $editing ? old('start_time', \Illuminate\Support\Str::of($exception->start_time)->substr(0, 5)) : \Illuminate\Support\Str::of($exception->start_time)->substr(0, 5) }}">
                                        @if ($editing) @error('start_time', 'availabilityExceptionUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-6 col-md-2">
                                        <label class="form-label" for="edit-exception-end-{{ $exception->id }}">End</label>
                                        <input class="form-control @error('end_time', 'availabilityExceptionUpdate') is-invalid @enderror" id="edit-exception-end-{{ $exception->id }}" name="end_time" type="time" value="{{ $editing ? old('end_time', \Illuminate\Support\Str::of($exception->end_time)->substr(0, 5)) : \Illuminate\Support\Str::of($exception->end_time)->substr(0, 5) }}">
                                        @if ($editing) @error('end_time', 'availabilityExceptionUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-12 col-md-2">
                                        <button class="btn-im btn-im-primary btn-im-sm w-100" type="submit">Save exception</button>
                                      </div>
                                      <div class="col-12">
                                        <label class="form-label" for="edit-exception-reason-{{ $exception->id }}">Reason</label>
                                        <input class="form-control @error('reason', 'availabilityExceptionUpdate') is-invalid @enderror" id="edit-exception-reason-{{ $exception->id }}" name="reason" type="text" maxlength="2000" value="{{ $editing ? old('reason', $exception->reason) : $exception->reason }}">
                                        @if ($editing) @error('reason', 'availabilityExceptionUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                    </form>
                                  </div>
                                </div>
                              </td>
                            </tr>
                          @endforeach
                        </tbody>
                      </table>
                    </div>
                  @endif

                  @php
                    $showExceptionCreate = $errors->availabilityExceptionCreate->any() || old('exception_form') === 'create';
                  @endphp
                  <button
                    class="btn-im btn-im-primary btn-im-sm"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#add-exception-form"
                    aria-expanded="{{ $showExceptionCreate ? 'true' : 'false' }}"
                    aria-controls="add-exception-form"
                  >
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    Add exception
                  </button>
                  <div class="collapse {{ $showExceptionCreate ? 'show' : '' }}" id="add-exception-form">
                    <form method="POST" action="{{ route('owner.machines.availability-exceptions.store', $selectedMachine) }}" class="row g-3 align-items-end" id="owner-add-exception-form">
                      @csrf
                      <input type="hidden" name="exception_form" value="create">
                      <div class="col-12 col-md-3">
                        <label class="form-label" for="exception-date">Date</label>
                        <input class="form-control @error('exception_date', 'availabilityExceptionCreate') is-invalid @enderror" id="exception-date" name="exception_date" type="date" value="{{ $showExceptionCreate ? old('exception_date') : \App\Support\BookingTime::todayString() }}" required>
                        @error('exception_date', 'availabilityExceptionCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-12 col-md-3">
                        <label class="form-label" for="exception-type">Type</label>
                        <select class="form-select @error('exception_type', 'availabilityExceptionCreate') is-invalid @enderror" id="exception-type" name="exception_type" required data-exception-type-select>
                          @foreach (\App\Models\MachineAvailabilityException::TYPES as $type)
                            <option value="{{ $type }}" @selected($showExceptionCreate && old('exception_type') === $type)>{{ str_replace('_', ' ', $type) }}</option>
                          @endforeach
                        </select>
                        @error('exception_type', 'availabilityExceptionCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="exception-start-time">Start</label>
                        <input class="form-control @error('start_time', 'availabilityExceptionCreate') is-invalid @enderror" id="exception-start-time" name="start_time" type="time" value="{{ $showExceptionCreate ? old('start_time') : '' }}">
                        @error('start_time', 'availabilityExceptionCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="exception-end-time">End</label>
                        <input class="form-control @error('end_time', 'availabilityExceptionCreate') is-invalid @enderror" id="exception-end-time" name="end_time" type="time" value="{{ $showExceptionCreate ? old('end_time') : '' }}">
                        @error('end_time', 'availabilityExceptionCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-12 col-md-2">
                        <button class="btn-im btn-im-primary btn-im-sm w-100" type="submit">Add exception</button>
                      </div>
                      <div class="col-12">
                        <label class="form-label" for="exception-reason">Reason</label>
                        <input class="form-control @error('reason', 'availabilityExceptionCreate') is-invalid @enderror" id="exception-reason" name="reason" type="text" maxlength="2000" value="{{ $showExceptionCreate ? old('reason') : '' }}" placeholder="Maintenance, holiday, reduced hours...">
                        @error('reason', 'availabilityExceptionCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                    </form>
                  </div>
                @endif
              </div>
            </section>

            <section class="dashboard-card mt-4" aria-labelledby="reserved-periods-heading">
              <div class="dashboard-card-header">
                <h2 class="dashboard-card-title" id="reserved-periods-heading">
                  <i class="fa-solid fa-ban" aria-hidden="true"></i>
                  Reserved periods
                </h2>
                <span class="text-muted small">{{ $reservedPeriods->count() }} record{{ $reservedPeriods->count() === 1 ? '' : 's' }}</span>
              </div>
              <div class="dashboard-card-body dashboard-card-footer-stack">
                @if (! $selectedMachine)
                  <div class="empty-state mb-0" role="status">
                    <p class="mb-0 text-muted">Select a machine to view and manage its reserved periods.</p>
                  </div>
                @else
                  <p class="form-text mb-0">
                    Reserved periods block machine time. They do not create bookings, payments, or buyer relationships.
                    Overlapping active periods on the same machine and date are rejected.
                  </p>

                  @if ($errors->reservedPeriodCreate->any())
                    <div class="im-alert im-alert-danger mb-0" role="alert" id="owner-reserved-create-validation-alert">
                      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                      <div>
                        <p class="mb-1">The reserved period could not be added:</p>
                        <ul class="mb-0">
                          @foreach ($errors->reservedPeriodCreate->all() as $message)
                            <li>{{ $message }}</li>
                          @endforeach
                        </ul>
                      </div>
                    </div>
                  @endif

                  @if ($errors->reservedPeriodUpdate->any())
                    <div class="im-alert im-alert-danger mb-0" role="alert" id="owner-reserved-update-validation-alert">
                      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                      <div>
                        <p class="mb-1">The reserved period could not be updated:</p>
                        <ul class="mb-0">
                          @foreach ($errors->reservedPeriodUpdate->all() as $message)
                            <li>{{ $message }}</li>
                          @endforeach
                        </ul>
                      </div>
                    </div>
                  @endif

                  @if ($reservedPeriods->isEmpty())
                    <div class="empty-state mb-0" role="status">
                      <div class="empty-state-icon">
                        <i class="fa-regular fa-calendar-check" aria-hidden="true"></i>
                      </div>
                      <h3 class="h5 mb-2">No reserved periods</h3>
                      <p class="text-muted mb-0">Block time for offline production, maintenance, or servicing.</p>
                    </div>
                  @else
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Reserved periods table">
                      <table class="im-table">
                        <caption class="visually-hidden">Reserved periods for {{ $selectedMachine->name }}.</caption>
                        <thead>
                          <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Time</th>
                            <th scope="col">Status</th>
                            <th scope="col">Reason</th>
                            <th scope="col">Actions</th>
                          </tr>
                        </thead>
                        <tbody>
                          @foreach ($reservedPeriods as $reserved)
                            @php
                              $editingReserved = (int) old('reserved_period_id', 0) === (int) $reserved->id && $errors->reservedPeriodUpdate->any();
                            @endphp
                            <tr>
                              <td>{{ $reserved->reserved_date?->format('d M Y') }}</td>
                              <td>{{ \App\Support\BookingTime::display($reserved->start_time) }} &ndash; {{ \App\Support\BookingTime::display($reserved->end_time) }}</td>
                              <td><span class="status-badge status-active">{{ ucfirst($reserved->status) }}</span></td>
                              <td>{{ $reserved->reason ?: '&mdash;' }}</td>
                              <td>
                                <div class="table-actions">
                                  <button
                                    class="btn-im btn-im-outline btn-im-sm"
                                    type="button"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#edit-reserved-{{ $reserved->id }}"
                                    aria-expanded="{{ $editingReserved ? 'true' : 'false' }}"
                                    aria-controls="edit-reserved-{{ $reserved->id }}"
                                  >
                                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                    Edit
                                  </button>
                                  <form
                                    method="POST"
                                    action="{{ route('owner.machines.reserved-periods.destroy', [$selectedMachine, $reserved]) }}"
                                    data-confirm="Remove this reserved period?"
                                  >
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn-im btn-im-danger btn-im-sm" type="submit">
                                      <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                      Remove
                                    </button>
                                  </form>
                                </div>
                              </td>
                            </tr>
                            <tr>
                              <td colspan="5" class="p-0 border-0">
                                <div class="collapse {{ $editingReserved ? 'show' : '' }}" id="edit-reserved-{{ $reserved->id }}">
                                  <div class="p-3 border-top bg-light-subtle">
                                    <form method="POST" action="{{ route('owner.machines.reserved-periods.update', [$selectedMachine, $reserved]) }}" class="row g-3 align-items-end">
                                      @csrf
                                      @method('PATCH')
                                      <input type="hidden" name="reserved_period_id" value="{{ $reserved->id }}">
                                      <div class="col-12 col-md-3">
                                        <label class="form-label" for="edit-reserved-date-{{ $reserved->id }}">Date</label>
                                        <input class="form-control @error('reserved_date', 'reservedPeriodUpdate') is-invalid @enderror" id="edit-reserved-date-{{ $reserved->id }}" name="reserved_date" type="date" value="{{ $editingReserved ? old('reserved_date', $reserved->reserved_date?->toDateString()) : $reserved->reserved_date?->toDateString() }}" required>
                                        @if ($editingReserved) @error('reserved_date', 'reservedPeriodUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-6 col-md-2">
                                        <label class="form-label" for="edit-reserved-start-{{ $reserved->id }}">Start</label>
                                        <input class="form-control @error('start_time', 'reservedPeriodUpdate') is-invalid @enderror" id="edit-reserved-start-{{ $reserved->id }}" name="start_time" type="time" value="{{ $editingReserved ? old('start_time', \Illuminate\Support\Str::of($reserved->start_time)->substr(0, 5)) : \Illuminate\Support\Str::of($reserved->start_time)->substr(0, 5) }}" required>
                                        @if ($editingReserved) @error('start_time', 'reservedPeriodUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-6 col-md-2">
                                        <label class="form-label" for="edit-reserved-end-{{ $reserved->id }}">End</label>
                                        <input class="form-control @error('end_time', 'reservedPeriodUpdate') is-invalid @enderror" id="edit-reserved-end-{{ $reserved->id }}" name="end_time" type="time" value="{{ $editingReserved ? old('end_time', \Illuminate\Support\Str::of($reserved->end_time)->substr(0, 5)) : \Illuminate\Support\Str::of($reserved->end_time)->substr(0, 5) }}" required>
                                        @if ($editingReserved) @error('end_time', 'reservedPeriodUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                      <div class="col-12 col-md-2">
                                        <button class="btn-im btn-im-primary btn-im-sm w-100" type="submit">Save period</button>
                                      </div>
                                      <div class="col-12">
                                        <label class="form-label" for="edit-reserved-reason-{{ $reserved->id }}">Reason</label>
                                        <input class="form-control @error('reason', 'reservedPeriodUpdate') is-invalid @enderror" id="edit-reserved-reason-{{ $reserved->id }}" name="reason" type="text" maxlength="2000" value="{{ $editingReserved ? old('reason', $reserved->reason) : $reserved->reason }}">
                                        @if ($editingReserved) @error('reason', 'reservedPeriodUpdate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                      </div>
                                    </form>
                                  </div>
                                </div>
                              </td>
                            </tr>
                          @endforeach
                        </tbody>
                      </table>
                    </div>
                  @endif

                  @php
                    $showReservedCreate = $errors->reservedPeriodCreate->any() || old('reserved_period_form') === 'create';
                  @endphp
                  <button
                    class="btn-im btn-im-primary btn-im-sm"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#add-reserved-form"
                    aria-expanded="{{ $showReservedCreate ? 'true' : 'false' }}"
                    aria-controls="add-reserved-form"
                  >
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    Add reserved period
                  </button>
                  <div class="collapse {{ $showReservedCreate ? 'show' : '' }}" id="add-reserved-form">
                    <form method="POST" action="{{ route('owner.machines.reserved-periods.store', $selectedMachine) }}" class="row g-3 align-items-end" id="owner-add-reserved-form">
                      @csrf
                      <input type="hidden" name="reserved_period_form" value="create">
                      <div class="col-12 col-md-3">
                        <label class="form-label" for="reserved-date">Date</label>
                        <input class="form-control @error('reserved_date', 'reservedPeriodCreate') is-invalid @enderror" id="reserved-date" name="reserved_date" type="date" value="{{ $showReservedCreate ? old('reserved_date') : \App\Support\BookingTime::todayString() }}" required>
                        @error('reserved_date', 'reservedPeriodCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="reserved-start-time">Start</label>
                        <input class="form-control @error('start_time', 'reservedPeriodCreate') is-invalid @enderror" id="reserved-start-time" name="start_time" type="time" value="{{ $showReservedCreate ? old('start_time') : '' }}" required>
                        @error('start_time', 'reservedPeriodCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-6 col-md-2">
                        <label class="form-label" for="reserved-end-time">End</label>
                        <input class="form-control @error('end_time', 'reservedPeriodCreate') is-invalid @enderror" id="reserved-end-time" name="end_time" type="time" value="{{ $showReservedCreate ? old('end_time') : '' }}" required>
                        @error('end_time', 'reservedPeriodCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                      <div class="col-12 col-md-2">
                        <button class="btn-im btn-im-primary btn-im-sm w-100" type="submit">Add period</button>
                      </div>
                      <div class="col-12">
                        <label class="form-label" for="reserved-reason">Reason</label>
                        <input class="form-control @error('reason', 'reservedPeriodCreate') is-invalid @enderror" id="reserved-reason" name="reason" type="text" maxlength="2000" value="{{ $showReservedCreate ? old('reason') : '' }}" placeholder="Offline work, maintenance, servicing...">
                        @error('reason', 'reservedPeriodCreate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                      </div>
                    </form>
                  </div>
                @endif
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
              input.dispatchEvent(new Event("time-refresh"));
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

        document.querySelectorAll("form[data-confirm]").forEach(function (form) {
          form.addEventListener("submit", function (event) {
            var message = form.getAttribute("data-confirm") || "Are you sure?";
            if (!window.confirm(message)) {
              event.preventDefault();
            }
          });
        });

        document.querySelectorAll("[data-exception-type-select]").forEach(function (select) {
          var form = select.closest("form");
          if (!form) {
            return;
          }

          var start = form.querySelector('input[name="start_time"]');
          var end = form.querySelector('input[name="end_time"]');

          function syncTimes() {
            var closed = select.value === "closed";
            if (start) {
              start.disabled = closed;
              start.required = !closed;
              if (closed) {
                start.value = "";
              }
              start.dispatchEvent(new Event("time-refresh"));
            }
            if (end) {
              end.disabled = closed;
              end.required = !closed;
              if (closed) {
                end.value = "";
              }
              end.dispatchEvent(new Event("time-refresh"));
            }
          }

          select.addEventListener("change", syncTimes);
          syncTimes();
        });
      });
    </script>
@endpush
@endsection
