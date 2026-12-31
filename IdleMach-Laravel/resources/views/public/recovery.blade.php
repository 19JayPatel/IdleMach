@extends('layouts.public')

@section('title', isset($token) ? 'Reset password — IdleMach' : 'Forgot password — IdleMach')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/recovery.css') }}">
@endpush

@section('content')
<section class="auth-page recovery" aria-labelledby="recovery-title">
  <div class="container-im">
    <div class="auth-center">
      <div class="auth-card auth-card-login">
        <div class="auth-card-head auth-card-head-center">
          <a class="auth-brand" href="{{ url('/') }}" aria-label="IdleMach home">
            <img class="brand-mark" src="{{ asset('assets/icons/logo-compact.svg') }}" width="118" height="36" alt="IdleMach" />
          </a>
          <h1 class="auth-card-title" id="recovery-title">{{ isset($token) ? 'Reset password' : 'Forgot password?' }}</h1>
          <p class="auth-card-subtitle">
            @isset($token)
              Choose a new password for your IdleMach account.
            @else
              Enter your account email and we’ll send you a link to reset your password.
            @endisset
          </p>
        </div>

        @if(session('status'))
          <div class="recovery-notice" role="status">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <div><strong>Check your inbox</strong>{{ session('status') }}</div>
          </div>
        @endif
        @error('token')
          <div class="alert alert-danger" role="alert">{{ $message }} <a href="{{ route('password.request') }}">Request a new link</a></div>
        @enderror

        <form class="auth-form" id="recovery-form" method="post" action="{{ route(isset($token) ? 'password.update' : 'password.email') }}">
          @csrf
          <div class="auth-field">
            <label class="form-label form-required" for="email">Email address</label>
            <div class="auth-input">
              <i class="fa-solid fa-envelope auth-input-icon" aria-hidden="true"></i>
              <input class="form-control @error('email') is-invalid @enderror" id="email" name="email" type="email"
                value="{{ old('email', $email ?? '') }}" autocomplete="email" placeholder="name@company.com"
                data-error-target="email-error" aria-describedby="email-error" data-error-required="Enter your email address."
                data-error-email="Enter a valid email address, such as name@company.com." required
                @error('email') aria-invalid="true" @enderror />
            </div>
            <div class="invalid-feedback" id="email-error" role="alert" @if(!$errors->has('email')) hidden @endif>{{ $errors->first('email') }}</div>
          </div>

          @isset($token)
            <input type="hidden" name="token" value="{{ $token }}" />
            @foreach(['password' => 'New password', 'password_confirmation' => 'Confirm new password'] as $field => $label)
              <div class="auth-field">
                <label class="form-label form-required" id="{{ $field }}-label" for="{{ $field }}">{{ $label }}</label>
                <div class="auth-input auth-password">
                  <i class="fa-solid fa-lock auth-input-icon" aria-hidden="true"></i>
                  <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}"
                    type="password" autocomplete="new-password" required data-error-target="{{ $field }}-error"
                    @error($field) aria-invalid="true" @enderror
                    @if($field === 'password')
                      placeholder="Enter a new password" data-password-primary minlength="8"
                      aria-describedby="password-hint password-error" data-error-required="Enter a new password."
                    @else
                      placeholder="Re-enter your new password" data-password-confirm data-password-id="password"
                      aria-describedby="password_confirmation-error" data-error-required="Confirm your new password."
                    @endif />
                  <button class="auth-password-toggle" type="button" data-password-toggle aria-controls="{{ $field }}"
                    aria-label="Show password" aria-pressed="false" aria-describedby="{{ $field }}-label">
                    <i class="fa-regular fa-eye" aria-hidden="true"></i>
                  </button>
                </div>
                <div class="invalid-feedback" id="{{ $field }}-error" role="alert" @if(!$errors->has($field)) hidden @endif>{{ $errors->first($field) }}</div>
                @if($field === 'password')
                  <p id="password-hint">Use at least 8 characters with uppercase and lowercase letters, a number and a symbol.</p>
                @endif
              </div>
            @endforeach
          @endisset

          <button class="btn-im btn-im-primary auth-submit" type="submit">
            <span class="recovery-ready">
              <i class="fa-solid {{ isset($token) ? 'fa-lock' : 'fa-paper-plane' }}" aria-hidden="true"></i>
              {{ isset($token) ? 'Reset password' : 'Send reset link' }}
            </span>
            <span class="recovery-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
              {{ isset($token) ? 'Resetting password…' : 'Sending link…' }}
            </span>
          </button>
        </form>
        <div class="auth-card-footer auth-card-footer-center">
          <a class="text-link" href="{{ route('login') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to login</a>
        </div>
      </div>
    </div>
  </div>
</section>
@endsection

@push('scripts')
  <script src="{{ asset('js/recovery.js') }}" defer></script>
@endpush
