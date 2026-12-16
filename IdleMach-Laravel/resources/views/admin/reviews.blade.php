@extends('layouts.admin')
@section('title', 'Review Management | IdleMach Admin')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Review Management</h1>
      <p class="dashboard-subtitle">Monitor submitted reviews and ratings for bookings and machine owners.</p>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-4"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total reviews</p></div><p class="stat-card-value">{{ $summary['total'] }}</p></div></div>
    <div class="col-6 col-lg-4"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Average rating</p></div><p class="stat-card-value">{{ number_format((float)$summary['average'], 2) }}</p></div></div>
    <div class="col-6 col-lg-4"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">5-star reviews</p></div><p class="stat-card-value">{{ $summary['five_star'] }}</p></div></div>
  </div>

  <section class="dashboard-card" aria-labelledby="reviews-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="reviews-heading"><i class="fa-solid fa-star-half-stroke" aria-hidden="true"></i> Reviews</h2>
      <span class="text-muted small">{{ $reviews->total() }} total</span>
    </div>
    <div class="dashboard-card-body">
      <form class="row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.reviews') }}">
        <div class="col-12 col-md-6">
          <label class="form-label" for="review-search">Search reviews</label>
          <input class="form-control" id="review-search" name="search" type="search" value="{{ $search }}" placeholder="Reviewer, owner, booking, machine, comment">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="review-rating-filter">Rating</label>
          <select class="form-select" id="review-rating-filter" name="rating">
            <option value="">All ratings</option>
            @for($i=5;$i>=1;$i--)
              <option value="{{ $i }}" @selected((string)$rating===(string)$i)>{{ $i }} star{{ $i===1?'':'s' }}</option>
            @endfor
          </select>
        </div>
        <div class="col-12 col-md-3 d-flex gap-2">
          <button class="btn-im btn-im-primary flex-fill" type="submit">Search</button>
          <a class="btn-im btn-im-outline" href="{{ route('admin.reviews') }}">Reset</a>
        </div>
      </form>

      <div class="table-responsive" tabindex="0" role="region" aria-label="Reviews table">
        <table class="im-table">
          <thead>
            <tr>
              <th scope="col">Reviewer</th>
              <th scope="col">Machine / Owner</th>
              <th scope="col">Booking</th>
              <th scope="col">Rating</th>
              <th scope="col">Comment</th>
              <th scope="col">Date</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($reviews as $review)
              <tr>
                <td>{{ $review->reviewer?->name ?? '—' }}<div class="table-cell-subtext">{{ $review->reviewer?->email }}</div></td>
                <td>{{ $review->booking?->machine?->name ?? '—' }}<div class="table-cell-subtext">{{ $review->reviewee?->name ?? 'Owner' }}</div></td>
                <td>{{ $review->booking?->booking_number ?? '—' }}</td>
                <td><span class="status-badge {{ $review->rating >= 4 ? 'status-active' : ($review->rating >= 3 ? 'status-pending' : 'status-blocked') }}"><i class="fa-solid fa-star" aria-hidden="true"></i> {{ $review->rating }} / 5</span></td>
                <td>{{ $review->comment ?: '—' }}</td>
                <td>{{ $review->created_at?->format('d M Y') ?? '—' }}</td>
              </tr>
            @empty
              <tr><td colspan="6" class="text-center py-4 text-muted">No reviews found.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="dashboard-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Showing {{ $reviews->firstItem() ?? 0 }}–{{ $reviews->lastItem() ?? 0 }} of {{ $reviews->total() }} reviews.</span>
      {{ $reviews->links() }}
    </div>
  </section>
@endsection