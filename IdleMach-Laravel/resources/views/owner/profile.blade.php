@extends('layouts.owner')

@section('title', 'Profile Management — IdleMach Owner')

@section('meta_description', 'IdleMach owner profile management with editable personal account details, profile image placeholder, account information, and password management interface.')

@section('page_title', 'Profile Management')

@section('content')
          <div class="dashboard-header">
            <div>
              <p class="eyebrow">Other</p>
              <h1 class="dashboard-title">Profile Management</h1>
              <p class="dashboard-subtitle">
                Your personal owner account details, separate from the company
                profile shown to buyers.
              </p>
            </div>
            <div class="dashboard-header-actions">
              <a
                class="btn-im btn-im-outline"
                href="{{ route('owner.company-profile') }}"
              >
                <i class="fa-solid fa-building" aria-hidden="true"></i>
                Company Profile
              </a>
            </div>
          </div>

          <div class="row g-4">
            <div class="col-lg-4">
              <section
                class="dashboard-card h-100"
                aria-labelledby="owner-profile-card-heading"
              >
                <div class="dashboard-card-header">
                  <h2
                    class="dashboard-card-title"
                    id="owner-profile-card-heading"
                  >
                    <i class="fa-solid fa-user-gear" aria-hidden="true"></i>
                    Owner account
                  </h2>
                </div>
                <div class="dashboard-card-body text-center">
                  <span
                    class="dashboard-user-avatar mx-auto mb-3"
                    style="width: 72px; height: 72px; font-size: 1.25rem"
                    aria-hidden="true"
                    >PE</span
                  >
                  <h3 class="h5 mb-1">{{ auth()->user()->name }}</h3>
                  <p class="table-cell-subtext mb-2">Machine Owner</p>
                  <span class="status-badge status-approved">
                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                    Active account
                  </span>
                  <dl class="row gy-2 mt-4 mb-0 text-start">
                    <dt class="col-5 text-muted fw-normal">Email</dt>
                    <dd class="col-7 mb-0">{{ auth()->user()->email }}</dd>

                    <dt class="col-5 text-muted fw-normal">Phone</dt>
                    <dd class="col-7 mb-0">+91 00000 00000</dd>

                    <dt class="col-5 text-muted fw-normal">Company</dt>
                    <dd class="col-7 mb-0">Patel Engineering</dd>
                  </dl>
                </div>
                <div class="dashboard-card-footer">
                  <span
                    >Profile image upload and password changes are disabled in
                    this frontend prototype.</span
                  >
                </div>
              </section>
            </div>

            <div class="col-lg-8">
              <section
                class="dashboard-card"
                aria-labelledby="personal-info-heading"
              >
                <div class="dashboard-card-header">
                  <h2 class="dashboard-card-title" id="personal-info-heading">
                    <i class="fa-solid fa-address-card" aria-hidden="true"></i>
                    Personal information
                  </h2>
                </div>
                <div class="dashboard-card-body">
                  <form
                    id="owner-profile-form"
                    method="POST"
                    action="{{ route('owner.profile.update') }}"
                    data-original-email="{{ auth()->user()->email }}"
                  >
                    @csrf
                    @method('PATCH')
                    <div class="row g-3">
                      <div class="col-md-6">
                        <label class="form-label form-required" for="profile-full-name"
                          >Full name</label
                        >
                        <input
                          class="form-control @error('name') is-invalid @enderror"
                          id="profile-full-name"
                          name="name"
                          type="text"
                          value="{{ old('name', auth()->user()->name) }}"
                          required
                          aria-describedby="profile-full-name-error"
                        />
                        <div class="invalid-feedback" id="profile-full-name-error">
                          @error('name'){{ $message }}@enderror
                        </div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label form-required" for="profile-email"
                          >Email address</label
                        >
                        <input
                          class="form-control @error('email') is-invalid @enderror"
                          id="profile-email"
                          name="email"
                          type="email"
                          value="{{ old('email', auth()->user()->email) }}"
                          autocomplete="off"
                          required
                          aria-describedby="profile-email-error"
                        />
                        <div class="invalid-feedback" id="profile-email-error">
                          @error('email'){{ $message }}@enderror
                        </div>
                      </div>
                      <div
                        class="col-md-6"
                        id="owner-current-password-field"
                        @if(! $errors->has('current_password')) hidden @endif
                      >
                        <label class="form-label form-required" for="owner-current-password"
                          >Current password</label
                        >
                        <input
                          class="form-control @error('current_password') is-invalid @enderror"
                          id="owner-current-password"
                          name="current_password"
                          type="password"
                          autocomplete="current-password"
                          data-validation="required"
                          data-error-required="Enter your current password to change your email address."
                          aria-describedby="owner-current-password-error"
                        />
                        <p class="form-text">Required only when changing your email address.</p>
                        <div class="invalid-feedback" id="owner-current-password-error">
                          @error('current_password'){{ $message }}@enderror
                        </div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="profile-phone"
                          >Phone number</label
                        >
                        <input
                          class="form-control"
                          id="profile-phone"
                          type="tel"
                          value="+91 00000 00000"
                          autocomplete="off"
                        />
                      </div>
                      <div class="col-md-6">
                        <label class="form-label" for="profile-image"
                          >Profile image</label
                        >
                        <input
                          class="form-control"
                          id="profile-image"
                          name="profile_image"
                          type="file"
                          accept="image/*"
                          disabled
                          aria-describedby="profile-image-help"
                        />
                        <p class="form-text" id="profile-image-help">
                          Image uploads are disabled in this prototype.
                        </p>
                      </div>
                    </div>
                    @if (session('status'))
                      <div class="im-alert im-alert-success mt-3 mb-0" role="status">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <div>{{ session('status') }}</div>
                      </div>
                    @endif
                    @if ($errors->any())
                      <div class="im-alert im-alert-danger mt-3 mb-0" role="alert">
                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        <div>
                          <p class="mb-1 fw-semibold">Please correct the following:</p>
                          <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                              <li>{{ $error }}</li>
                            @endforeach
                          </ul>
                        </div>
                      </div>
                    @endif
                    <div class="d-flex flex-wrap gap-2 mt-3">
                      <button class="btn-im btn-im-primary" type="submit">
                        <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                        Save changes
                      </button>
                    </div>
                  </form>
                </div>
              </section>

              <section
                class="dashboard-card"
                aria-labelledby="password-heading"
              >
                <div class="dashboard-card-header">
                  <h2 class="dashboard-card-title" id="password-heading">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    Password management
                  </h2>
                  <span class="stat-demo-badge">Prototype only</span>
                </div>
                <div class="dashboard-card-body">
                  <form
                    id="owner-password-form"
                    method="POST"
                    action="{{ route('owner.password.update') }}"
                  >
                    @csrf
                    @method('PATCH')
                    <div class="row g-3">
                      <div class="col-12">
                        <label class="form-label form-required" for="profile-current-password"
                          >Current password</label
                        >
                        <input
                          class="form-control @error('current_password') is-invalid @enderror"
                          id="profile-current-password"
                          name="current_password"
                          type="password"
                          autocomplete="current-password"
                          data-validation="required"
                          data-error-required="Enter your current password."
                          aria-describedby="profile-current-password-error"
                        />
                        <div class="invalid-feedback" id="profile-current-password-error">
                          @error('current_password'){{ $message }}@enderror
                        </div>
                      </div>
                      <div class="col-md-6">
                        <label class="form-label form-required" for="profile-new-password"
                          >New password</label
                        >
                        <input
                          class="form-control @error('new_password') is-invalid @enderror"
                          id="profile-new-password"
                          name="new_password"
                          type="password"
                          minlength="8"
                          autocomplete="new-password"
                          data-validation="required|strongPassword"
                          data-error-strongPassword="Use at least 8 characters with uppercase, lowercase, a number and a special character."
                          aria-describedby="profile-new-password-error"
                          required
                        />
                        <div class="invalid-feedback" id="profile-new-password-error">
                          @error('new_password'){{ $message }}@enderror
                        </div>
                      </div>
                      <div class="col-md-6">
                        <label
                          class="form-label form-required"
                          for="profile-confirm-password"
                          >Confirm new password</label
                        >
                        <input
                          class="form-control @error('confirm_password') is-invalid @enderror"
                          id="profile-confirm-password"
                          name="confirm_password"
                          type="password"
                          minlength="8"
                          autocomplete="new-password"
                          data-validation="required|confirmPassword"
                          data-password-id="profile-new-password"
                          data-error-mismatch="New password and confirmation do not match."
                          aria-describedby="profile-confirm-password-error"
                          required
                        />
                        <div class="invalid-feedback" id="profile-confirm-password-error">
                          @error('confirm_password'){{ $message }}@enderror
                        </div>
                      </div>
                    </div>
                    @if (session('password_status'))
                      <div class="im-alert im-alert-success mt-3 mb-0" role="status">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        <div>{{ session('password_status') }}</div>
                      </div>
                    @endif
                    @if ($errors->has('current_password') || $errors->has('new_password') || $errors->has('confirm_password'))
                      <div class="im-alert im-alert-danger mt-3 mb-0" role="alert">
                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                        <div>
                          <p class="mb-1 fw-semibold">Please correct the following:</p>
                          <ul class="mb-0">
                            @foreach (['current_password', 'new_password', 'confirm_password'] as $passwordField)
                              @foreach ($errors->get($passwordField) as $passwordError)
                                <li>{{ $passwordError }}</li>
                              @endforeach
                            @endforeach
                          </ul>
                        </div>
                      </div>
                    @endif
                    <div class="d-flex flex-wrap gap-2 mt-3">
                      <button class="btn-im btn-im-primary" type="submit">
                        <i class="fa-solid fa-key" aria-hidden="true"></i>
                        Update password
                      </button>
                    </div>
                  </form>
                </div>
              </section>

              <section
                class="dashboard-card mb-0"
                aria-labelledby="account-info-heading"
              >
                <div class="dashboard-card-header">
                  <h2 class="dashboard-card-title" id="account-info-heading">
                    <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                    Account information
                  </h2>
                </div>
                <div class="dashboard-card-body">
                  <dl class="row gy-2 mb-0">
                    <dt class="col-sm-4 text-muted fw-normal">Account type</dt>
                    <dd class="col-sm-8 mb-0">Machine Owner</dd>

                    <dt class="col-sm-4 text-muted fw-normal">Account status</dt>
                    <dd class="col-sm-8 mb-0">
                      <span class="status-badge status-approved">
                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                        Approved
                      </span>
                    </dd>

                    <dt class="col-sm-4 text-muted fw-normal">Company profile</dt>
                    <dd class="col-sm-8 mb-0">
                      <a href="{{ route('owner.company-profile') }}"
                        >Patel Engineering</a
                      >
                    </dd>

                    <dt class="col-sm-4 text-muted fw-normal">Last sign-in</dt>
                    <dd class="col-sm-8 mb-0">
                      Not tracked in this prototype
                    </dd>
                  </dl>
                </div>
                <div class="dashboard-card-footer">
                  <span
                    >Company Profile = business information. Profile Management
                    = owner's personal account information.</span
                  >
                </div>
              </section>
            </div>
          </div>

@push('scripts')
    <script>
      document.addEventListener("DOMContentLoaded", function () {
        var profileForm = document.getElementById("owner-profile-form");
        if (profileForm) {
          var emailInput = document.getElementById("profile-email");
          var passwordField = document.getElementById("owner-current-password-field");
          var hasPasswordError = {{ $errors->has('current_password') ? 'true' : 'false' }};

          var syncPasswordField = function () {
            if (!emailInput || !passwordField) {
              return;
            }
            var changed = emailInput.value.trim().toLowerCase() !== profileForm.dataset.originalEmail.toLowerCase();
            passwordField.hidden = !changed && !hasPasswordError;
          };

          if (emailInput) {
            emailInput.addEventListener("input", syncPasswordField);
            emailInput.addEventListener("change", syncPasswordField);
          }
          syncPasswordField();
        }
      });
    </script>
@endpush
@endsection
