@extends('layouts.admin')

@section('title', 'Profile Management — IdleMach Admin')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Profile Management</h1>
      <p class="dashboard-subtitle">View and update your admin profile information using the existing admin interface design.</p>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-lg-4">
      <section class="dashboard-card h-100" aria-labelledby="profile-summary-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="profile-summary-heading"><i class="fa-solid fa-user-shield" aria-hidden="true"></i> Profile summary</h2>
        </div>
        <div class="dashboard-card-body">
          <div class="d-flex align-items-center gap-3 mb-4">
            <span class="dashboard-user-avatar" aria-hidden="true" style="width:56px;height:56px;font-size:1.1rem;">AD</span>
            <div>
              <p class="mb-1 fw-semibold">{{ auth()->user()->name }}</p>
              <p class="mb-0 text-muted small">Platform Administrator</p>
            </div>
          </div>
          <dl class="row mb-0">
            <dt class="col-5">Admin ID</dt>
            <dd class="col-7">USR-1000</dd>
            <dt class="col-5">Role</dt>
            <dd class="col-7">Admin</dd>
            <dt class="col-5">Status</dt>
            <dd class="col-7"><span class="status-badge status-active"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Active</span></dd>
            <dt class="col-5">Joined</dt>
            <dd class="col-7 mb-0">01 Jan 2026</dd>
          </dl>
        </div>
      </section>
    </div>

    <div class="col-lg-8">
      <section class="dashboard-card h-100" aria-labelledby="profile-edit-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="profile-edit-heading"><i class="fa-solid fa-user-pen" aria-hidden="true"></i> Edit profile</h2>
          <span class="text-muted small">Account details</span>
        </div>
        <div class="dashboard-card-body">
          <form
            class="row g-3"
            method="POST"
            action="{{ route('admin.profile.update') }}"
            data-original-email="{{ auth()->user()->email }}"
          >
            @csrf
            @method('PATCH')
            <div class="col-md-6">
              <label class="form-label" for="admin-name">Full name</label>
              <input class="form-control @error('name') is-invalid @enderror" id="admin-name" name="name" type="text" value="{{ old('name', auth()->user()->name) }}" required aria-describedby="admin-name-error" data-error-required="Enter your full name.">
              <div class="invalid-feedback" id="admin-name-error">@error('name'){{ $message }}@enderror</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="admin-email">Email address</label>
              <input class="form-control @error('email') is-invalid @enderror" id="admin-email" name="email" type="email" value="{{ old('email', auth()->user()->email) }}" required aria-describedby="admin-email-error" data-error-required="Enter your email address." data-error-invalid="Enter a valid email address.">
              <div class="invalid-feedback" id="admin-email-error">@error('email'){{ $message }}@enderror</div>
            </div>
            <div class="col-md-6" id="admin-current-password-field" @if(! $errors->has('current_password')) hidden @endif>
              <label class="form-label" for="admin-current-password">Current password</label>
              <input class="form-control @error('current_password') is-invalid @enderror" id="admin-current-password" name="current_password" type="password" autocomplete="current-password" data-validation="required" data-error-required="Enter your current password to change your email address." aria-describedby="admin-current-password-error">
              <div class="form-text">Required only when changing your email address.</div>
              <div class="invalid-feedback" id="admin-current-password-error">@error('current_password'){{ $message }}@enderror</div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="admin-phone">Phone number</label>
              <input class="form-control" id="admin-phone" type="text" value="+91 98765 00001">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="admin-role">Role</label>
              <input class="form-control" id="admin-role" type="text" value="Platform Administrator" readonly>
            </div>
            <div class="col-12">
              <label class="form-label" for="admin-bio">Profile note</label>
              <textarea class="form-control" id="admin-bio" rows="4">Responsible for monitoring users, machine approvals, bookings, payments, reviews, and platform activity.</textarea>
            </div>
            <div class="col-12">
              @if (session('status'))
                <div class="im-alert im-alert-success mb-0" role="status">
                  <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                  <div>{{ session('status') }}</div>
                </div>
              @endif
              @if ($errors->any())
                <div class="im-alert im-alert-danger mb-0" role="alert">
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
            </div>
            <div class="col-12">
              <div class="form-actions mt-2">
                <button class="btn-im btn-im-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save changes</button>
                <button class="btn-im btn-im-outline" type="reset"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset</button>
              </div>
            </div>
          </form>
        </div>
      </section>

      <section class="dashboard-card mt-4" aria-labelledby="admin-password-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="admin-password-heading"><i class="fa-solid fa-lock" aria-hidden="true"></i> Password management</h2>
        </div>
        <div class="dashboard-card-body">
          <form class="row g-3" method="POST" action="{{ route('admin.password.update') }}">
            @csrf
            @method('PATCH')
            <div class="col-12">
              <label class="form-label form-required" for="admin-password-current">Current password</label>
              <input class="form-control @error('current_password') is-invalid @enderror" id="admin-password-current" name="current_password" type="password" autocomplete="current-password" data-validation="required" data-error-required="Enter your current password." aria-describedby="admin-password-current-error">
              <div class="invalid-feedback" id="admin-password-current-error">@error('current_password'){{ $message }}@enderror</div>
            </div>
            <div class="col-md-6">
              <label class="form-label form-required" for="admin-password-new">New password</label>
              <input class="form-control @error('new_password') is-invalid @enderror" id="admin-password-new" name="new_password" type="password" minlength="8" autocomplete="new-password" data-validation="required|strongPassword" data-error-strongPassword="Use at least 8 characters with uppercase, lowercase, a number and a special character." aria-describedby="admin-password-new-error" required>
              <div class="invalid-feedback" id="admin-password-new-error">@error('new_password'){{ $message }}@enderror</div>
            </div>
            <div class="col-md-6">
              <label class="form-label form-required" for="admin-password-confirm">Confirm new password</label>
              <input class="form-control @error('confirm_password') is-invalid @enderror" id="admin-password-confirm" name="confirm_password" type="password" minlength="8" autocomplete="new-password" data-validation="required|confirmPassword" data-password-id="admin-password-new" data-error-mismatch="New password and confirmation do not match." aria-describedby="admin-password-confirm-error" required>
              <div class="invalid-feedback" id="admin-password-confirm-error">@error('confirm_password'){{ $message }}@enderror</div>
            </div>
            <div class="col-12">
              @if (session('password_status'))
                <div class="im-alert im-alert-success mb-0" role="status">
                  <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                  <div>{{ session('password_status') }}</div>
                </div>
              @endif
              @if ($errors->has('current_password') || $errors->has('new_password') || $errors->has('confirm_password'))
                <div class="im-alert im-alert-danger mb-0" role="alert">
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
            </div>
            <div class="col-12">
              <button class="btn-im btn-im-primary" type="submit"><i class="fa-solid fa-key" aria-hidden="true"></i> Update password</button>
            </div>
          </form>
        </div>
      </section>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      var profileForm = document.querySelector('form[action="{{ route('admin.profile.update') }}"]');
      if (!profileForm) {
        return;
      }

      var emailInput = document.getElementById("admin-email");
      var passwordField = document.getElementById("admin-current-password-field");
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
    });
  </script>
@endpush
