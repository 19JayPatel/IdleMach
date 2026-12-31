@extends('layouts.owner')

@section('title', 'Machine Details - IdleMach Owner')

@section('meta_description', 'Database-backed details for a machine owned by your company.')

@section('page_title', 'Machine Details')

@section('content')
  @if($machine->approval_status === 'rejected')
    <form class="alert alert-warning" action="{{ route('owner.machines.resubmit', $machine) }}" method="post">
      @csrf @method('PATCH')
      <p>Rejected · {{ $machine->rejection_reason ?: 'No reason supplied.' }}</p>
      @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
      <a class="btn-im btn-im-outline" href="{{ route('owner.machines.edit', $machine) }}">Edit listing</a>
      <button class="btn-im btn-im-primary">Resubmit for Approval</button>
    </form>
  @endif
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
              <a class="btn-im btn-im-outline" href="{{ route('owner.availability', ['machine' => $machine->id]) }}">
                <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                Weekly availability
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

          @error('operational_status', 'operationalStatus')
            <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-operational-status-validation-alert">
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
            $specifications = $machine->specifications;
            $maxSpecifications = \App\Models\MachineSpecification::MAX_PER_MACHINE;
            $remainingSpecifications = max(0, $maxSpecifications - $specifications->count());
            $editingSpecificationId = (int) old('specification_id', 0);
            $showAddSpecForm = $errors->specificationCreate->any() || old('spec_form') === 'create';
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

              <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                @if ($machine->approval_status === \App\Models\Machine::APPROVAL_APPROVED && $machine->operational_status !== \App\Models\Machine::OPERATION_ACTIVE)
                  <form
                    class="owner-operational-status-form"
                    method="POST"
                    action="{{ route('owner.machines.operational-status.update', $machine) }}"
                    data-confirm="Activate this machine for marketplace bookings?"
                  >
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="operational_status" value="{{ \App\Models\Machine::OPERATION_ACTIVE }}">
                    <button class="btn-im btn-im-primary btn-im-sm" type="submit">
                      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                      Activate machine
                    </button>
                  </form>
                @elseif ($machine->operational_status === \App\Models\Machine::OPERATION_ACTIVE)
                  <form
                    class="owner-operational-status-form"
                    method="POST"
                    action="{{ route('owner.machines.operational-status.update', $machine) }}"
                    data-confirm="Deactivate this machine? Existing bookings remain intact."
                  >
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="operational_status" value="{{ \App\Models\Machine::OPERATION_INACTIVE }}">
                    <button class="btn-im btn-im-outline btn-im-sm" type="submit">
                      <i class="fa-solid fa-circle-pause" aria-hidden="true"></i>
                      Deactivate machine
                    </button>
                  </form>
                @endif
                @if ($machine->approval_status !== \App\Models\Machine::APPROVAL_APPROVED)
                  <p class="form-text mb-0">
                    This machine cannot be activated because admin approval has not been granted.
                    Changing operational status never changes approval status.
                  </p>
                @endif
              </div>

              <dl class="row mb-0">
                <dt class="col-sm-4">Machine code</dt>
                <dd class="col-sm-8">{{ $machine->machine_code }}</dd>

                <dt class="col-sm-4">Company</dt>
                <dd class="col-sm-8">{{ $machine->company?->company_name ?: '-' }}</dd>

                <dt class="col-sm-4">Machine type</dt>
                <dd class="col-sm-8">{{ $machine->machine_type }}</dd>

                <dt class="col-sm-4">Brand / model</dt>
                <dd class="col-sm-8">
                  {{ $machine->brand ?: '-' }} {{ $machine->model ? '('.$machine->model.')' : '' }}
                </dd>

                <dt class="col-sm-4">Description</dt>
                <dd class="col-sm-8">{{ $machine->description }}</dd>

                <dt class="col-sm-4">Address</dt>
                <dd class="col-sm-8">{{ $machine->address ?: '-' }}</dd>

                <dt class="col-sm-4">City</dt>
                <dd class="col-sm-8">{{ $machine->city }}</dd>

                <dt class="col-sm-4">State</dt>
                <dd class="col-sm-8">{{ $machine->state }}</dd>

                <dt class="col-sm-4">Pincode</dt>
                <dd class="col-sm-8">{{ $machine->pincode }}</dd>

                <dt class="col-sm-4">Hourly rate</dt>
                <dd class="col-sm-8">&#8377;{{ $machine->hourly_rate }}/hr</dd>

                <dt class="col-sm-4">Approval decision</dt>
                <dd class="col-sm-8">
                  @if($machine->approval_status === \App\Models\Machine::APPROVAL_APPROVED)
                    Approved {{ $machine->approved_at?->format('d M Y, h:i A') ?? '—' }}
                  @elseif($machine->approval_status === \App\Models\Machine::APPROVAL_REJECTED)
                    Rejected {{ $machine->rejected_at?->format('d M Y, h:i A') ?? '—' }}
                  @else
                    Pending admin review
                  @endif
                </dd>

                @if($machine->approval_status === \App\Models\Machine::APPROVAL_REJECTED && $machine->rejection_reason)
                  <dt class="col-sm-4">Rejection reason</dt>
                  <dd class="col-sm-8">{{ $machine->rejection_reason }}</dd>
                @endif

                <dt class="col-sm-4">Last updated</dt>
                <dd class="col-sm-8 mb-0">{{ $machine->updated_at?->format('d M Y, h:i A') }}</dd>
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

          <section class="dashboard-card mt-4" aria-labelledby="machine-specifications-heading">
            <div class="dashboard-card-header">
              <h2 class="dashboard-card-title" id="machine-specifications-heading">
                <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                Machine specifications
              </h2>
              <span class="text-muted small">
                {{ $specifications->count() }} of {{ $maxSpecifications }} specifications
              </span>
            </div>
            <div class="dashboard-card-body">
              @if (session('machine_spec_status'))
                <div class="im-alert im-alert-success mb-3" role="status">
                  <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                  <div>{{ session('machine_spec_status') }}</div>
                </div>
              @endif

              @if ($errors->specificationCreate->any())
                <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-specification-create-errors">
                  <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                  <div>
                    <p class="mb-1">The specification could not be added:</p>
                    <ul class="mb-0">
                      @foreach ($errors->specificationCreate->all() as $message)
                        <li>{{ $message }}</li>
                      @endforeach
                    </ul>
                  </div>
                </div>
              @endif

              @if ($errors->specificationUpdate->any())
                <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-specification-update-errors">
                  <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                  <div>
                    <p class="mb-1">The specification could not be updated:</p>
                    <ul class="mb-0">
                      @foreach ($errors->specificationUpdate->all() as $message)
                        <li>{{ $message }}</li>
                      @endforeach
                    </ul>
                  </div>
                </div>
              @endif

              @if ($specifications->isEmpty())
                <div class="empty-state mb-0" role="status">
                  <div class="empty-state-icon">
                    <i class="fa-solid fa-list" aria-hidden="true"></i>
                  </div>
                  <h3 class="h5 mb-2">No specifications have been added yet</h3>
                  <p class="text-muted mb-0">
                    Add technical details to help buyers understand your machine's capabilities.
                  </p>
                </div>
              @else
                <span class="table-scroll-hint" hidden>
                  <i class="fa-solid fa-arrows-left-right" aria-hidden="true"></i>
                  Scroll the table sideways to see all columns.
                </span>
                <div class="table-responsive" tabindex="0" role="region" aria-label="Machine specifications table">
                  <table class="im-table">
                    <caption class="visually-hidden">
                      Specifications for {{ $machine->name }}.
                    </caption>
                    <thead>
                      <tr>
                        <th scope="col">Specification</th>
                        <th scope="col">Value</th>
                        <th scope="col">Unit</th>
                        <th scope="col">Actions</th>
                      </tr>
                    </thead>
                    <tbody>
                      @foreach ($specifications as $specification)
                        @php
                          $isEditing = $editingSpecificationId === (int) $specification->id;
                          $editName = $isEditing ? old('specification_name', $specification->specification_name) : $specification->specification_name;
                          $editValue = $isEditing ? old('specification_value', $specification->specification_value) : $specification->specification_value;
                          $editUnit = $isEditing ? old('unit', $specification->unit) : $specification->unit;
                        @endphp
                        <tr>
                          <td>
                            <span class="table-cell-title">{{ $specification->specification_name }}</span>
                          </td>
                          <td>{{ $specification->specification_value }}</td>
                          <td>{{ $specification->unit ?: '—' }}</td>
                          <td>
                            <div class="table-actions">
                              <button
                                class="btn-im btn-im-outline btn-im-sm"
                                type="button"
                                data-bs-toggle="collapse"
                                data-bs-target="#edit-spec-{{ $specification->id }}"
                                aria-expanded="{{ $isEditing ? 'true' : 'false' }}"
                                aria-controls="edit-spec-{{ $specification->id }}"
                              >
                                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                Edit
                              </button>
                              <form
                                class="owner-delete-spec-form"
                                method="POST"
                                action="{{ route('owner.machines.specifications.destroy', [$machine, $specification]) }}"
                                data-confirm="Delete specification {{ $specification->specification_name }}? This cannot be undone."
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
                          <td colspan="4" class="p-0 border-0">
                            <div class="collapse {{ $isEditing ? 'show' : '' }}" id="edit-spec-{{ $specification->id }}">
                              <div class="p-3 border-top bg-light-subtle">
                                <form
                                  method="POST"
                                  action="{{ route('owner.machines.specifications.update', [$machine, $specification]) }}"
                                  class="row g-3 align-items-start"
                                >
                                  @csrf
                                  @method('PATCH')
                                  <input type="hidden" name="specification_id" value="{{ $specification->id }}" />
                                  <div class="col-md-4">
                                    <label class="form-label form-required" for="edit-spec-name-{{ $specification->id }}">Specification name</label>
                                    <input
                                      class="form-control @if ($isEditing && $errors->specificationUpdate->has('specification_name')) is-invalid @endif"
                                      id="edit-spec-name-{{ $specification->id }}"
                                      name="specification_name"
                                      type="text"
                                      value="{{ $editName }}"
                                      maxlength="255"
                                      required
                                    />
                                    @if ($isEditing)
                                      @error('specification_name', 'specificationUpdate')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                      @enderror
                                    @endif
                                  </div>
                                  <div class="col-md-4">
                                    <label class="form-label form-required" for="edit-spec-value-{{ $specification->id }}">Specification value</label>
                                    <input
                                      class="form-control @if ($isEditing && $errors->specificationUpdate->has('specification_value')) is-invalid @endif"
                                      id="edit-spec-value-{{ $specification->id }}"
                                      name="specification_value"
                                      type="text"
                                      value="{{ $editValue }}"
                                      maxlength="255"
                                      required
                                    />
                                    @if ($isEditing)
                                      @error('specification_value', 'specificationUpdate')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                      @enderror
                                    @endif
                                  </div>
                                  <div class="col-md-4">
                                    <label class="form-label" for="edit-spec-unit-{{ $specification->id }}">Unit (optional)</label>
                                    <input
                                      class="form-control @if ($isEditing && $errors->specificationUpdate->has('unit')) is-invalid @endif"
                                      id="edit-spec-unit-{{ $specification->id }}"
                                      name="unit"
                                      type="text"
                                      value="{{ $editUnit }}"
                                      maxlength="255"
                                      placeholder="e.g. RPM, kW, mm"
                                    />
                                    @if ($isEditing)
                                      @error('unit', 'specificationUpdate')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                      @enderror
                                    @endif
                                  </div>
                                  <div class="col-12 d-flex gap-2">
                                    <button class="btn-im btn-im-primary btn-im-sm" type="submit">
                                      <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                                      Save changes
                                    </button>
                                    <button
                                      class="btn-im btn-im-outline btn-im-sm"
                                      type="button"
                                      data-bs-toggle="collapse"
                                      data-bs-target="#edit-spec-{{ $specification->id }}"
                                      aria-controls="edit-spec-{{ $specification->id }}"
                                    >
                                      Cancel
                                    </button>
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
            </div>
            <div class="dashboard-card-footer dashboard-card-footer-stack">
              @if ($remainingSpecifications === 0)
                <p class="form-text mb-0">
                  This machine has reached the maximum of {{ $maxSpecifications }} specifications. Delete a specification before adding another.
                </p>
              @else
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                  <p class="form-text mb-0">
                    You can add {{ $remainingSpecifications }} more specification{{ $remainingSpecifications === 1 ? '' : 's' }} for this machine.
                  </p>
                  <button
                    class="btn-im btn-im-primary btn-im-sm"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#add-specification-form"
                    aria-expanded="{{ $showAddSpecForm ? 'true' : 'false' }}"
                    aria-controls="add-specification-form"
                  >
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    Add specification
                  </button>
                </div>

                <div class="collapse {{ $showAddSpecForm ? 'show' : '' }} mt-3" id="add-specification-form">
                  <form
                    method="POST"
                    action="{{ route('owner.machines.specifications.store', $machine) }}"
                    class="row g-3 align-items-start"
                  >
                    @csrf
                    <input type="hidden" name="spec_form" value="create" />
                    <div class="col-md-4">
                      <label class="form-label form-required" for="specification-name">Specification name</label>
                      <input
                        class="form-control @error('specification_name', 'specificationCreate') is-invalid @enderror"
                        id="specification-name"
                        name="specification_name"
                        type="text"
                        value="{{ old('spec_form') === 'create' ? old('specification_name') : '' }}"
                        maxlength="255"
                        placeholder="e.g. Spindle Speed"
                        required
                      />
                      @error('specification_name', 'specificationCreate')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                      @enderror
                    </div>
                    <div class="col-md-4">
                      <label class="form-label form-required" for="specification-value">Specification value</label>
                      <input
                        class="form-control @error('specification_value', 'specificationCreate') is-invalid @enderror"
                        id="specification-value"
                        name="specification_value"
                        type="text"
                        value="{{ old('spec_form') === 'create' ? old('specification_value') : '' }}"
                        maxlength="255"
                        placeholder="e.g. 4000 RPM"
                        required
                      />
                      @error('specification_value', 'specificationCreate')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                      @enderror
                    </div>
                    <div class="col-md-4">
                      <label class="form-label" for="specification-unit">Unit (optional)</label>
                      <input
                        class="form-control @error('unit', 'specificationCreate') is-invalid @enderror"
                        id="specification-unit"
                        name="unit"
                        type="text"
                        value="{{ old('spec_form') === 'create' ? old('unit') : '' }}"
                        maxlength="255"
                        placeholder="e.g. RPM, kW, mm"
                      />
                      @error('unit', 'specificationCreate')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                      @enderror
                    </div>
                    <div class="col-12 d-flex gap-2">
                      <button class="btn-im btn-im-primary btn-im-sm" type="submit">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                        Save specification
                      </button>
                      <button
                        class="btn-im btn-im-outline btn-im-sm"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#add-specification-form"
                        aria-controls="add-specification-form"
                      >
                        Cancel
                      </button>
                    </div>
                  </form>
                </div>
              @endif
            </div>
          </section>

          <section class="dashboard-card mt-4" aria-labelledby="machine-images-heading">
            <div class="dashboard-card-header">
              <h2 class="dashboard-card-title" id="machine-images-heading">
                <i class="fa-solid fa-images" aria-hidden="true"></i>
                Machine images
              </h2>
              <span class="text-muted small">
                {{ $machine->images->count() }} of {{ \App\Models\MachineImage::MAX_IMAGES }} images
              </span>
            </div>
            <div class="dashboard-card-body">
              @if (session('machine_image_status'))
                <div class="im-alert im-alert-success mb-3" role="status">
                  <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                  <div>{{ session('machine_image_status') }}</div>
                </div>
              @endif

              @if (session('machine_image_warning'))
                <div class="im-alert im-alert-danger mb-3" role="alert">
                  <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                  <div>{{ session('machine_image_warning') }}</div>
                </div>
              @endif

              @if ($errors->has('images') || $errors->has('images.*'))
                <div class="im-alert im-alert-danger mb-3" role="alert" id="owner-machine-image-validation-alert">
                  <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                  <div>
                    <p class="mb-1">The selected images could not be uploaded:</p>
                    <ul class="mb-0">
                      @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                      @endforeach
                    </ul>
                  </div>
                </div>
              @endif

              @if ($machine->images->isEmpty())
                <div class="empty-state mb-0" role="status">
                  <div class="empty-state-icon">
                    <i class="fa-regular fa-image" aria-hidden="true"></i>
                  </div>
                  <h3 class="h5 mb-2">No images uploaded yet</h3>
                  <p class="text-muted mb-0">
                    Add photos of this machine so buyers can recognise it. Images
                    are optional and do not change the approval or operational
                    status.
                  </p>
                </div>
              @else
                <div class="machine-image-grid">
                  @foreach ($machine->images as $image)
                    <figure class="machine-image-card">
                      @php($imageUrl = $image->url())
                      <img
                        src="{{ $imageUrl ?: asset('assets/images/machine-turning.svg') }}"
                        alt="Image for {{ $machine->name }}"
                        loading="lazy"
                        onerror="this.onerror=null;this.src='{{ asset('assets/images/machine-turning.svg') }}';"
                      />
                      <figcaption>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                          @if ($image->is_primary)
                            <span class="badge bg-success">Primary image</span>
                          @else
                            <span class="badge bg-light text-dark border">Additional image</span>
                          @endif
                          <span class="text-muted small">Order {{ $image->sort_order }}</span>
                        </div>
                        <div class="machine-image-actions">
                          @unless ($image->is_primary)
                            <form
                              method="POST"
                              action="{{ route('owner.machines.images.primary', ['machine' => $machine, 'image' => $image]) }}"
                            >
                              @csrf
                              @method('PATCH')
                              <button class="btn-im btn-im-outline btn-im-sm" type="submit">
                                <i class="fa-solid fa-star" aria-hidden="true"></i>
                                Set primary
                              </button>
                            </form>
                          @endunless
                          <form
                            class="owner-delete-machine-image-form"
                            method="POST"
                            action="{{ route('owner.machines.images.destroy', ['machine' => $machine, 'image' => $image]) }}"
                            data-confirm="Delete this image? This cannot be undone."
                          >
                            @csrf
                            @method('DELETE')
                            <button class="btn-im btn-im-danger btn-im-sm" type="submit">
                              <i class="fa-solid fa-trash" aria-hidden="true"></i>
                              Delete
                            </button>
                          </form>
                        </div>
                      </figcaption>
                    </figure>
                  @endforeach
                </div>
              @endif
            </div>
            <div class="dashboard-card-footer dashboard-card-footer-stack">
              @php($remainingImageSlots = max(0, \App\Models\MachineImage::MAX_IMAGES - $machine->images->count()))
              @if ($remainingImageSlots === 0)
                <p class="form-text mb-0">
                  This machine has reached the maximum of
                  {{ \App\Models\MachineImage::MAX_IMAGES }} images. Delete an image
                  before uploading another.
                </p>
              @else
                <form
                  class="machine-image-upload-form"
                  method="POST"
                  action="{{ route('owner.machines.images.store', $machine) }}"
                  enctype="multipart/form-data"
                >
                  @csrf
                  <label class="form-label" for="machine-images-input">Upload images</label>
                  <input
                    class="form-control @if ($errors->has('images') || $errors->has('images.*')) is-invalid @endif"
                    id="machine-images-input"
                    name="images[]"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    data-image-preview-input
                    data-image-preview-target="#machine-image-preview"
                    data-image-max-files="{{ $remainingImageSlots }}"
                    data-image-max-bytes="{{ \App\Models\MachineImage::MAX_SIZE_KB * 1024 }}"
                    aria-describedby="machine-images-help"
                  />
                  <p class="form-text" id="machine-images-help">
                    {{ \App\Models\MachineImage::uploadHelpText() }}
                    You can upload {{ $remainingImageSlots }} more image{{ $remainingImageSlots === 1 ? '' : 's' }} for this machine.
                    Selected files must be chosen again if the form returns with
                    validation errors.
                  </p>
                  @error('images')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                  @enderror
                  @error('images.*')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                  @enderror
                  <div class="machine-image-preview" id="machine-image-preview" hidden></div>
                  <button class="btn-im btn-im-primary mt-3" type="submit">
                    <i class="fa-solid fa-upload" aria-hidden="true"></i>
                    Upload images
                  </button>
                </form>
              @endif
            </div>
          </section>

@push('scripts')
    <script>
      document.addEventListener("DOMContentLoaded", function () {
        document
          .querySelectorAll(".owner-delete-machine-detail-form, .owner-delete-machine-image-form, .owner-delete-spec-form, .owner-operational-status-form")
          .forEach(function (form) {
            form.addEventListener("submit", function (event) {
              var message = form.getAttribute("data-confirm") || "Delete this record?";
              if (!window.confirm(message)) {
                event.preventDefault();
              }
            });
          });
      });
    </script>
@endpush
@endsection
