@extends('layouts.admin')
@section('title', 'Booking Management | IdleMach Admin')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Booking Management</h1>
      <p class="dashboard-subtitle">Monitor booking records, participants, schedules, amounts, and status.</p>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total</p></div><p class="stat-card-value">{{ $summary['total'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Pending</p></div><p class="stat-card-value">{{ $summary['pending'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Confirmed</p></div><p class="stat-card-value">{{ $summary['confirmed'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Completed</p></div><p class="stat-card-value">{{ $summary['completed'] }}</p></div></div>
  </div>

  <section class="dashboard-card" aria-labelledby="bookings-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="bookings-heading"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> Booking records</h2>
      <span class="text-muted small">{{ $bookings->total() }} total</span>
    </div>
    <div class="dashboard-card-body">
      <form class="row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.bookings') }}">
        <div class="col-12 col-md-6">
          <label class="form-label" for="booking-search">Search bookings</label>
          <input class="form-control" id="booking-search" name="search" type="search" value="{{ $search }}" placeholder="Booking, machine, buyer, company">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="booking-status-filter">Status</label>
          <select class="form-select" id="booking-status-filter" name="status">
            <option value="">All statuses</option>
            @foreach($statuses as $s)
              <option value="{{ $s }}" @selected($status===$s)>{{ ucfirst(str_replace('_',' ', $s)) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-3 d-flex gap-2">
          <button class="btn-im btn-im-primary flex-fill" type="submit">Search</button>
          <a class="btn-im btn-im-outline" href="{{ route('admin.bookings') }}">Reset</a>
        </div>
      </form>

      <div class="table-responsive" tabindex="0" role="region" aria-label="Booking records table">
        <table class="im-table">
          <thead>
            <tr>
              <th scope="col">Booking</th>
              <th scope="col">Machine</th>
              <th scope="col">Buyer</th>
              <th scope="col">Owner / Company</th>
              <th scope="col">Schedule</th>
              <th scope="col">Amount</th>
              <th scope="col">Status</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($bookings as $booking)
              <tr>
                <td><span class="table-cell-id">{{ $booking->booking_number }}</span></td>
                <td>{{ $booking->machine?->name ?? '—' }}<div class="table-cell-subtext">{{ $booking->machine?->machine_code }}</div></td>
                <td>{{ $booking->buyer?->name ?? '—' }}<div class="table-cell-subtext">{{ $booking->buyer?->email }}</div></td>
                <td>{{ $booking->machine?->company?->user?->name ?? '—' }}<div class="table-cell-subtext">{{ $booking->machine?->company?->company_name }}</div></td>
                <td>{{ $booking->required_date?->format('d M Y') ?? '—' }}<div class="table-cell-subtext">{{ $booking->start_time }} - {{ $booking->end_time }}</div></td>
                <td>&#8377;{{ number_format((float)$booking->total_amount, 2) }}</td>
                <td><span class="status-badge {{ in_array($booking->status,['completed','confirmed']) ? 'status-active' : ($booking->status==='cancelled' ? 'status-blocked' : 'status-pending') }}">{{ ucfirst(str_replace('_',' ', (string)$booking->status)) }}</span></td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-center py-4 text-muted">No bookings found.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="dashboard-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Showing {{ $bookings->firstItem() ?? 0 }}–{{ $bookings->lastItem() ?? 0 }} of {{ $bookings->total() }} bookings.</span>
      {{ $bookings->links() }}
    </div>
  </section>
@endsection