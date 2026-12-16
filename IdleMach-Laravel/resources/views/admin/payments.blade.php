@extends('layouts.admin')
@section('title', 'Payment Management | IdleMach Admin')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Payment Management</h1>
      <p class="dashboard-subtitle">Review payment records and simulated transaction status. No real money is collected by this system.</p>
    </div>
  </div>

  <div class="im-alert im-alert-info mb-3">
    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
    <div>Payments shown here are demo/simulated workflow records stored in the database, not real gateway transfers.</div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total</p></div><p class="stat-card-value">{{ $summary['total'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Successful</p></div><p class="stat-card-value">{{ $summary['successful'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Pending / Failed</p></div><p class="stat-card-value">{{ $summary['pending'] }} / {{ $summary['failed'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Successful Amount</p></div><p class="stat-card-value">&#8377;{{ number_format((float)$summary['successful_amount'], 2) }}</p></div></div>
  </div>

  <section class="dashboard-card" aria-labelledby="payments-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="payments-heading"><i class="fa-solid fa-credit-card" aria-hidden="true"></i> Payment records</h2>
      <span class="text-muted small">{{ $payments->total() }} total</span>
    </div>
    <div class="dashboard-card-body">
      <form class="row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.payments') }}">
        <div class="col-12 col-md-6">
          <label class="form-label" for="payment-search">Search payments</label>
          <input class="form-control" id="payment-search" name="search" type="search" value="{{ $search }}" placeholder="Reference, transaction, booking, buyer">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="payment-status-filter">Status</label>
          <select class="form-select" id="payment-status-filter" name="status">
            <option value="">All statuses</option>
            @foreach($statuses as $s)
              <option value="{{ $s }}" @selected($status===$s)>{{ ucfirst($s) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-12 col-md-3 d-flex gap-2">
          <button class="btn-im btn-im-primary flex-fill" type="submit">Search</button>
          <a class="btn-im btn-im-outline" href="{{ route('admin.payments') }}">Reset</a>
        </div>
      </form>

      <div class="table-responsive" tabindex="0" role="region" aria-label="Payment records table">
        <table class="im-table">
          <thead>
            <tr>
              <th scope="col">Reference</th>
              <th scope="col">Booking</th>
              <th scope="col">Buyer</th>
              <th scope="col">Amount</th>
              <th scope="col">Method</th>
              <th scope="col">Date</th>
              <th scope="col">Status</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($payments as $payment)
              <tr>
                <td><span class="table-cell-id">{{ $payment->payment_reference }}</span><div class="table-cell-subtext">{{ $payment->transaction_id ?: 'No transaction ID' }}</div></td>
                <td>{{ $payment->booking?->booking_number ?? '—' }}</td>
                <td>{{ $payment->booking?->buyer?->name ?? '—' }}</td>
                <td>&#8377;{{ number_format((float)$payment->amount, 2) }}</td>
                <td>{{ ucfirst(str_replace('_',' ', (string)$payment->payment_method)) }}</td>
                <td>{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y, h:i A') ?? '—' }}</td>
                <td><span class="status-badge {{ $payment->status==='successful' ? 'status-active' : ($payment->status==='failed' ? 'status-blocked' : 'status-pending') }}">{{ ucfirst((string)$payment->status) }}</span></td>
              </tr>
            @empty
              <tr><td colspan="7" class="text-center py-4 text-muted">No payment records found.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="dashboard-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Showing {{ $payments->firstItem() ?? 0 }}–{{ $payments->lastItem() ?? 0 }} of {{ $payments->total() }} payments.</span>
      {{ $payments->links() }}
    </div>
  </section>
@endsection