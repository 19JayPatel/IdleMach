@extends('layouts.owner')

@section('title', 'Add Machine — IdleMach Owner')

@section('meta_description', 'Create a machine listing for admin review with real details, location, and hourly rate.')

@section('page_title', 'Add Machine')

@section('content')
          <div class="dashboard-header">
            <div>
              <p class="eyebrow">My business</p>
              <h1 class="dashboard-title">Add Machine</h1>
              <p class="dashboard-subtitle">
                Create a new machine listing for admin review. New listings start
                as pending and appear in the marketplace only after approval.
              </p>
            </div>
            <div class="dashboard-header-actions">
              <a class="btn-im btn-im-outline" href="{{ route('owner.machines') }}">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                Back to My Machines
              </a>
            </div>
          </div>

          @if ($errors->any())
            <div class="im-alert im-alert-danger mb-3" role="alert">
              <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
              <div>
                Please correct the highlighted fields. Approval and operational
                status are assigned by the system and an administrator.
              </div>
            </div>
          @endif

          <section class="dashboard-card" aria-labelledby="add-machine-heading">
            <div class="dashboard-card-header">
              <h2 class="dashboard-card-title" id="add-machine-heading">
                <i class="fa-solid fa-circle-plus" aria-hidden="true"></i>
                New machine listing
              </h2>
              <span class="stat-demo-badge">Pending approval</span>
            </div>
            <div class="dashboard-card-body">
              <form method="POST" action="{{ route('owner.machines.store') }}" enctype="multipart/form-data">
                @csrf

                <p class="eyebrow mb-2">Basic information</p>
                <div class="row g-3">
                  <div class="col-md-7">
                    <label class="form-label form-required" for="page-add-name"
                      >Machine name</label
                    >
                    <input
                      class="form-control @error('name') is-invalid @enderror"
                      id="page-add-name"
                      name="name"
                      type="text"
                      value="{{ old('name') }}"
                      placeholder="Example: Haas CNC Turning Machine ST-20"
                      required
                      aria-describedby="page-add-name-error"
                    />
                    <div class="invalid-feedback" id="page-add-name-error">
                      @error('name'){{ $message }}@enderror
                    </div>
                  </div>
                  <div class="col-md-5">
                    <label class="form-label form-required" for="page-add-type"
                      >Machine category</label
                    >
                    <select
                      class="form-select @error('machine_type') is-invalid @enderror"
                      id="page-add-type"
                      name="machine_type"
                      required
                      aria-describedby="page-add-type-error"
                    >
                      <option value="" selected disabled>Select category</option>
                      @foreach (['CNC Turning', '3-Axis VMC', 'CNC Milling', 'Industrial Lathe', 'Fabrication', 'Other'] as $type)
                        <option value="{{ $type }}" @selected(old('machine_type') === $type)>{{ $type }}</option>
                      @endforeach
                    </select>
                    <div class="invalid-feedback" id="page-add-type-error">
                      @error('machine_type'){{ $message }}@enderror
                    </div>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="page-add-brand">Brand</label>
                    <input
                      class="form-control @error('brand') is-invalid @enderror"
                      id="page-add-brand"
                      name="brand"
                      type="text"
                      value="{{ old('brand') }}"
                      placeholder="Example: Haas"
                    />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="page-add-model">Model</label>
                    <input
                      class="form-control @error('model') is-invalid @enderror"
                      id="page-add-model"
                      name="model"
                      type="text"
                      value="{{ old('model') }}"
                      placeholder="Example: ST-20"
                    />
                  </div>
                  <div class="col-12">
                    <label class="form-label form-required" for="page-add-description"
                      >Description</label
                    >
                    <textarea
                      class="form-control @error('description') is-invalid @enderror"
                      id="page-add-description"
                      name="description"
                      rows="3"
                      placeholder="Describe the machine, the work it performs, and the materials it handles."
                      required
                      aria-describedby="page-add-description-error"
                    >{{ old('description') }}</textarea>
                    <div class="invalid-feedback" id="page-add-description-error">
                      @error('description'){{ $message }}@enderror
                    </div>
                  </div>
                </div>

                <hr class="my-4" />

                <p class="eyebrow mb-2">Location and pricing</p>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="page-add-address">Address</label>
                    <input
                      class="form-control @error('address') is-invalid @enderror"
                      id="page-add-address"
                      name="address"
                      type="text"
                      value="{{ old('address') }}"
                      placeholder="Example: GIDC Industrial Estate, Unit 4"
                    />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label form-required" for="page-add-city"
                      >City</label
                    >
                    <input
                      class="form-control @error('city') is-invalid @enderror"
                      id="page-add-city"
                      name="city"
                      type="text"
                      value="{{ old('city') }}"
                      required
                      aria-describedby="page-add-city-error"
                    />
                    <div class="invalid-feedback" id="page-add-city-error">
                      @error('city'){{ $message }}@enderror
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label form-required" for="page-add-state"
                      >State</label
                    >
                    <input
                      class="form-control @error('state') is-invalid @enderror"
                      id="page-add-state"
                      name="state"
                      type="text"
                      value="{{ old('state') }}"
                      required
                      aria-describedby="page-add-state-error"
                    />
                    <div class="invalid-feedback" id="page-add-state-error">
                      @error('state'){{ $message }}@enderror
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label form-required" for="page-add-pincode"
                      >Pincode</label
                    >
                    <input
                      class="form-control @error('pincode') is-invalid @enderror"
                      id="page-add-pincode"
                      name="pincode"
                      type="text"
                      value="{{ old('pincode') }}"
                      inputmode="numeric"
                      maxlength="10"
                      required
                      aria-describedby="page-add-pincode-error"
                    />
                    <div class="invalid-feedback" id="page-add-pincode-error">
                      @error('pincode'){{ $message }}@enderror
                    </div>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label form-required" for="page-add-rate"
                      >Rental price (&#8377;/hr)</label
                    >
                    <input
                      class="form-control @error('hourly_rate') is-invalid @enderror"
                      id="page-add-rate"
                      name="hourly_rate"
                      type="number"
                      min="1"
                      step="0.01"
                      max="99999999.99"
                      value="{{ old('hourly_rate') }}"
                      placeholder="850"
                      required
                      aria-describedby="page-add-rate-error"
                    />
                    <div class="invalid-feedback" id="page-add-rate-error">
                      @error('hourly_rate'){{ $message }}@enderror
                    </div>
                  </div>
                </div>

                <hr class="my-4" />

                <p class="eyebrow mb-2">Images and availability</p>
                <div class="row g-3 align-items-start">
                  <div class="col-md-6">
                    <label class="form-label" for="page-add-image"
                      >Machine images (optional)</label
                    >
                    <input
                      class="form-control @if ($errors->has('images') || $errors->has('images.*')) is-invalid @endif"
                      id="page-add-image"
                      name="images[]"
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      multiple
                      data-image-preview-input
                      data-image-preview-target="#page-add-image-preview"
                      data-image-max-files="{{ \App\Models\MachineImage::MAX_IMAGES }}"
                      data-image-max-bytes="{{ \App\Models\MachineImage::MAX_SIZE_KB * 1024 }}"
                      aria-describedby="page-add-image-help"
                    />
                    <p class="form-text" id="page-add-image-help">
                      {{ \App\Models\MachineImage::uploadHelpText() }}
                      Images are optional. Selected files must be chosen again if
                      this form returns with validation errors.
                    </p>
                    @error('images')
                      <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    @error('images.*')
                      <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                    <div
                      class="machine-image-preview"
                      id="page-add-image-preview"
                      hidden
                    ></div>
                  </div>
                  <div class="col-md-6">
                    <p class="form-text mb-0">
                      Weekly availability and reserved periods are managed
                      separately after the machine is listed.
                    </p>
                  </div>
                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">
                  <button class="btn-im btn-im-primary" type="submit">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                    Submit for approval
                  </button>
                  <a class="btn-im btn-im-outline" href="{{ route('owner.machines') }}">
                    Cancel
                  </a>
                </div>
              </form>
            </div>
            <div class="dashboard-card-footer">
              <span
                >New machines are <code>pending</code> and inactive by default.
                Only an administrator can approve a listing; activation remains
                a separate step.</span
              >
            </div>
          </section>
@endsection
