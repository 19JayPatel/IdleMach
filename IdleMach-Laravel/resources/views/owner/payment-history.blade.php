@extends('layouts.owner')
@section('title', 'Payment history | IdleMach')
@section('page_title', 'Payment history')
@section('content')
  <h1 class="dashboard-title mb-4">Payment history</h1>
  <section class="dashboard-card">
    <div class="dashboard-card-body">
      <h2 class="dashboard-card-title">Booking estimates</h2>
      <p>IdleMach does not collect payments or process payouts. You can find estimated amounts in your booking details.</p>
      <a class="btn-im btn-im-primary" href="{{ route('owner.booking-requests') }}">View bookings</a>
    </div>
  </section>
@endsection
