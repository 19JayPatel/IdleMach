@extends('layouts.owner')

@section('title', 'Company Profile — IdleMach Owner')

@section('meta_description', 'IdleMach owner company profile with editable business information and saved company details.')

@section('page_title', 'Company Profile')

@section('content')
  @php($ownerCompany = auth()->user()?->company)
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My business</p>
      <h1 class="dashboard-title">Company Profile</h1>
      <p class="dashboard-subtitle">
        Business information shown to buyers on the marketplace. This is
        separate from your personal account details.
      </p>
    </div>
    <div class="dashboard-header-actions">
      <a
        class="btn-im btn-im-outline"
        href="{{ route('owner.profile') }}"
      >
        <i class="fa-solid fa-user-gear" aria-hidden="true"></i>
        Profile Management
      </a>
      <button
        class="btn-im btn-im-primary"
        type="button"
        data-action="owner-company-profile"
      >
        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
        Edit Company Profile
      </button>
    </div>
  </div>

  @if (session('company_status'))
    <div class="im-alert im-alert-success mb-4" role="status">
      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
      <div>{{ session('company_status') }}</div>
    </div>
  @endif

  <div class="row g-4">
    <div class="col-lg-8">
      <section
        class="dashboard-card h-100"
        aria-labelledby="company-details-heading"
      >
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="company-details-heading">
            <i class="fa-solid fa-building" aria-hidden="true"></i>
            Business information
          </h2>
          <span class="status-badge status-approved">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            Approved owner
          </span>
        </div>
        <div class="dashboard-card-body">
          <dl class="row gy-3 mb-0">
            <dt class="col-sm-4 text-muted fw-normal">Company name</dt>
            <dd class="col-sm-8 fw-semibold mb-0">{{ $ownerCompany?->company_name ?? 'Not provided' }}</dd>

            <dt class="col-sm-4 text-muted fw-normal">Business description</dt>
            <dd class="col-sm-8 mb-0">
              {{ $ownerCompany?->description ?? 'Not provided' }}
            </dd>

            <dt class="col-sm-4 text-muted fw-normal">Business address</dt>
            <dd class="col-sm-8 mb-0">
              {{ $ownerCompany?->address ?? 'Not provided' }}<br />
              {{ $ownerCompany?->city ?? '' }}{{ $ownerCompany?->state ? ', '.$ownerCompany->state : '' }}@if($ownerCompany?->pincode) &ndash; {{ $ownerCompany->pincode }}@endif
            </dd>

            <dt class="col-sm-4 text-muted fw-normal">Email</dt>
            <dd class="col-sm-8 mb-0">{{ $ownerCompany?->email ?? 'Not provided' }}</dd>

            <dt class="col-sm-4 text-muted fw-normal">Phone</dt>
            <dd class="col-sm-8 mb-0">{{ $ownerCompany?->phone ?? 'Not provided' }}</dd>

            <dt class="col-sm-4 text-muted fw-normal">GSTIN</dt>
            <dd class="col-sm-8 mb-0">
              {{ $ownerCompany?->gst_number ?? 'Not provided' }}
            </dd>
          </dl>
        </div>
        <div class="dashboard-card-footer">
          <span
            >Company details shown here are saved to your account and can be
            edited from the company profile modal.</span
          >
        </div>
      </section>
    </div>

    <div class="col-lg-4">
      <section
        class="dashboard-card"
        aria-labelledby="company-logo-heading"
      >
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="company-logo-heading">
            <i class="fa-regular fa-image" aria-hidden="true"></i>
            Company logo
          </h2>
        </div>
        <div class="dashboard-card-body text-center">
          <div class="mb-3">
            <img
              src="{{ asset('assets/icons/logo-compact.svg') }}"
              width="150"
              height="46"
              alt="{{ $ownerCompany?->company_name ?? 'Company' }} logo placeholder"
            />
          </div>
          <p class="table-cell-subtext mb-0">
            Logo uploads are disabled. The IdleMach compact logo is shown as a
            placeholder.
          </p>
        </div>
      </section>

      <section
        class="dashboard-card"
        aria-labelledby="company-account-heading"
      >
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="company-account-heading">
            <i class="fa-solid fa-id-card" aria-hidden="true"></i>
            Account details
          </h2>
        </div>
        <div class="dashboard-card-body">
          <dl class="row gy-2 mb-0">
            <dt class="col-6 text-muted fw-normal">Account type</dt>
            <dd class="col-6 text-end mb-0">Machine Owner</dd>

            <dt class="col-6 text-muted fw-normal">Company status</dt>
            <dd class="col-6 text-end mb-0">
              <span class="status-badge status-approved">
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                Approved
              </span>
            </dd>

            <dt class="col-6 text-muted fw-normal">GST details</dt>
            <dd class="col-6 text-end mb-0">{{ $ownerCompany?->gst_number ?? 'Not on file' }}</dd>
          </dl>
        </div>
        <div class="dashboard-card-footer">
          <span
            >GST details are saved with your company profile when provided.</span
          >
        </div>
      </section>
    </div>
  </div>

  <div class="im-alert im-alert-info mb-0" role="note">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <div>
      <strong>Company Profile is separate from Profile Management.</strong>
      Company Profile holds business information. Personal account
      details such as your name, email, phone, and password are managed
      on the
      <a href="{{ route('owner.profile') }}">Profile Management</a>
      screen.
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      @if ($errors->any())
        var modalEl = document.getElementById("modal-owner-company-profile");
        if (modalEl && window.bootstrap) {
          var modal = window.bootstrap.Modal.getOrCreateInstance
            ? window.bootstrap.Modal.getOrCreateInstance(modalEl)
            : new window.bootstrap.Modal(modalEl);
          modal.show();
        }
      @endif
    });
  </script>
@endpush
