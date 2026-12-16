@extends('layouts.admin')
@section('title', 'Reports and Activity | IdleMach Admin')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Reports and Activity</h1>
      <p class="dashboard-subtitle">Real aggregate summaries from platform records.</p>
    </div>
  </div>

  <section class="dashboard-overview" aria-labelledby="reports-overview-heading">
    <div class="dashboard-overview-head">
      <h2 class="dashboard-overview-title" id="reports-overview-heading">Summary overview</h2>
    </div>
    <div class="dashboard-stats-grid">
      <div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total Users</p></div><p class="stat-card-value">{{ $userCounts['total'] }}</p><p class="stat-card-meta">{{ $userCounts['owners'] }} owners · {{ $userCounts['buyers'] }} buyers · {{ $userCounts['admins'] }} admins</p></div>
      <div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total Machines</p></div><p class="stat-card-value">{{ $machineCounts['total'] }}</p><p class="stat-card-meta">{{ $machineCounts['pending'] }} pending · {{ $machineCounts['approved'] }} approved · {{ $machineCounts['rejected'] }} rejected</p></div>
      <div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Bookings</p></div><p class="stat-card-value">{{ $bookingStatuses->sum() }}</p><p class="stat-card-meta">Across {{ $bookingStatuses->count() }} status type(s)</p></div>
      <div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Successful Payments</p></div><p class="stat-card-value">&#8377;{{ number_format((float)$paymentSummary['successful_amount'], 2) }}</p><p class="stat-card-meta">{{ $paymentSummary['successful_count'] }} successful / {{ $paymentSummary['total'] }} total (simulated)</p></div>
    </div>
  </section>

  <div class="row g-4">
    <div class="col-lg-6">
      <section class="dashboard-card h-100" aria-labelledby="machine-report-heading">
        <div class="dashboard-card-header"><h2 class="dashboard-card-title" id="machine-report-heading"><i class="fa-solid fa-gears" aria-hidden="true"></i> Machine status</h2></div>
        <div class="dashboard-card-body">
          <ul class="list-unstyled mb-0">
            <li class="d-flex justify-content-between border-bottom py-2"><span>Active</span><strong>{{ $machineCounts['active'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Inactive</span><strong>{{ $machineCounts['inactive'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Maintenance</span><strong>{{ $machineCounts['maintenance'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Pending approval</span><strong>{{ $machineCounts['pending'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Approved</span><strong>{{ $machineCounts['approved'] }}</strong></li>
            <li class="d-flex justify-content-between py-2"><span>Rejected</span><strong>{{ $machineCounts['rejected'] }}</strong></li>
          </ul>
        </div>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="dashboard-card h-100" aria-labelledby="booking-report-heading">
        <div class="dashboard-card-header"><h2 class="dashboard-card-title" id="booking-report-heading"><i class="fa-solid fa-chart-column" aria-hidden="true"></i> Booking status summary</h2></div>
        <div class="dashboard-card-body">
          @if($bookingStatuses->isEmpty())
            <p class="text-muted mb-0">No booking records yet.</p>
          @else
            @foreach($bookingStatuses as $status => $count)
              @php $pct = (int) round(((int)$count / $maxBookingCount) * 100); @endphp
              <div class="mb-3">
                <div class="d-flex justify-content-between small mb-1"><span>{{ ucfirst(str_replace('_',' ', (string)$status)) }}</span><span>{{ $count }}</span></div>
                <div class="progress" role="progressbar" aria-label="{{ $status }} bookings" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" style="height: 10px;"><div class="progress-bar" style="width: {{ $pct }}%; background-color: var(--color-primary);"></div></div>
              </div>
            @endforeach
          @endif
        </div>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="dashboard-card h-100" aria-labelledby="payment-report-heading">
        <div class="dashboard-card-header"><h2 class="dashboard-card-title" id="payment-report-heading"><i class="fa-solid fa-credit-card" aria-hidden="true"></i> Payment summary</h2></div>
        <div class="dashboard-card-body">
          <p class="text-muted small">Demo/simulated payment records.</p>
          <ul class="list-unstyled mb-0">
            <li class="d-flex justify-content-between border-bottom py-2"><span>Total records</span><strong>{{ $paymentSummary['total'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Successful</span><strong>{{ $paymentSummary['successful_count'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Pending</span><strong>{{ $paymentSummary['pending_count'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Failed</span><strong>{{ $paymentSummary['failed_count'] }}</strong></li>
            <li class="d-flex justify-content-between py-2"><span>Successful amount</span><strong>&#8377;{{ number_format((float)$paymentSummary['successful_amount'], 2) }}</strong></li>
          </ul>
        </div>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="dashboard-card h-100" aria-labelledby="review-report-heading">
        <div class="dashboard-card-header"><h2 class="dashboard-card-title" id="review-report-heading"><i class="fa-solid fa-star" aria-hidden="true"></i> Review summary</h2></div>
        <div class="dashboard-card-body">
          <ul class="list-unstyled mb-0">
            <li class="d-flex justify-content-between border-bottom py-2"><span>Total reviews</span><strong>{{ $reviewSummary['total'] }}</strong></li>
            <li class="d-flex justify-content-between border-bottom py-2"><span>Average rating</span><strong>{{ number_format((float)$reviewSummary['average'], 2) }} / 5</strong></li>
            <li class="d-flex justify-content-between py-2"><span>Active users</span><strong>{{ $userCounts['active'] }}</strong></li>
            <li class="d-flex justify-content-between py-2"><span>Blocked users</span><strong>{{ $userCounts['blocked'] }}</strong></li>
          </ul>
        </div>
      </section>
    </div>
  </div>
@endsection