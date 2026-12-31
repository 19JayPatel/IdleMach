@extends('layouts.public')
@section('title', 'Contact IdleMach')
@section('meta_description', 'Send a question about the marketplace, listings or bookings to IdleMach.')
@section('content')
<section class="page-hero">
  <div class="container-im">
    <p class="eyebrow">Contact IdleMach</p>
    <h1 class="page-title">How can we help?</h1>
    <p class="lead">Ask about a listing, a booking or your account.</p>
    @if(session('sent'))
      <div class="im-alert im-alert-success mt-3" role="status">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        <div>{{ session('sent') }}</div>
      </div>
    @endif
    @if($errors->any())
      <div class="im-alert im-alert-danger mt-3" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div>Please check your details and try again.</div>
      </div>
    @endif
  </div>
</section>
<section class="section contact-section" aria-label="Contact form">
  <div class="container-im">
    <div class="row g-4">
      <div class="col-lg-8">
        <form class="contact-form-panel" id="enquiry" method="post" action="{{ route('contact.store') }}" novalidate>
          @csrf
          <input type="hidden" name="submission" value="{{ Str::uuid() }}">
          <input hidden tabindex="-1" autocomplete="off" name="website" aria-hidden="true">
          @foreach(['name'=>120,'email'=>255,'subject'=>180,'message'=>5000] as $field=>$limit)
            <div class="mb-3">
              <label class="form-label form-required" for="contact-{{ $field }}">{{ ucfirst($field) }}</label>
              @if($field === 'message')
                <textarea class="form-control @error($field) is-invalid @enderror" id="contact-{{ $field }}" name="{{ $field }}" rows="6" maxlength="{{ $limit }}" required @error($field) aria-invalid="true" @enderror data-error-target="contact-{{ $field }}-error" data-error-required="Enter your message." aria-describedby="contact-{{ $field }}-error">{{ is_string(old($field)) ? old($field) : '' }}</textarea>
              @else
                <input class="form-control @error($field) is-invalid @enderror" id="contact-{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" value="{{ is_string(old($field)) ? old($field) : '' }}" maxlength="{{ $limit }}" required @error($field) aria-invalid="true" @enderror data-error-target="contact-{{ $field }}-error" data-error-required="Enter your {{ $field }}." @if($field === 'email') data-error-invalid="Enter a valid email address." @endif aria-describedby="contact-{{ $field }}-error">
              @endif
              <div class="invalid-feedback @error($field) d-block @enderror" id="contact-{{ $field }}-error" @unless($errors->has($field)) hidden @endunless @error($field) role="alert" @enderror>{{ $errors->first($field) }}</div>
            </div>
          @endforeach
          <button class="btn-im btn-im-primary" type="submit">Send enquiry</button>
        </form>
      </div>
      <aside class="col-lg-4">
        <div class="contact-aside-panel">
          <h2 class="h4">What to include</h2>
          <p>Include the machine code or booking reference if you have one. Use an email address where our team can reach you.</p>
          <p>Keep passwords, reset links and private documents out of your message.</p>
        </div>
      </aside>
    </div>
  </div>
</section>
@endsection
@push('scripts')
<script>
const enquiryForm = document.getElementById('enquiry');
const sendButton = enquiryForm.querySelector('button');
enquiryForm.addEventListener('submit', event => {
    if (event.defaultPrevented || sendButton.disabled) return event.preventDefault();
    sendButton.disabled = true;
    sendButton.textContent = 'Sending…';
});
window.addEventListener('pageshow', event => {
    if (event.persisted) location.reload();
});
</script>
@endpush
