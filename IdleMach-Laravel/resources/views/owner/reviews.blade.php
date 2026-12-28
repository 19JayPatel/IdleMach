@extends('layouts.owner')
@section('title', 'Reviews | IdleMach Owner')
@section('page_title', 'Reviews')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My business</p>
      <h1 class="dashboard-title">Reviews</h1>
      <p class="dashboard-subtitle">Feedback from buyers after confirmed work completion.</p>
    </div>
  </div>
  <section class="row g-3 mb-4" aria-label="Review summary">
    <div class="col-6 col-lg-4"><div class="stat-card"><p class="stat-card-label">Received reviews</p><p class="stat-card-value">{{ $reviews->total() }}</p></div></div>
    <div class="col-6 col-lg-4"><div class="stat-card"><p class="stat-card-label">Average rating</p><p class="stat-card-value">{{ $average !== null ? number_format((float) $average, 1).' / 5' : '—' }}</p></div></div>
  </section>
  <section class="dashboard-card" aria-labelledby="reviews-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="reviews-heading"><i class="fa-solid fa-star" aria-hidden="true"></i> Buyer reviews</h2>
    </div>
    <div class="dashboard-card-body">
      @forelse ($reviews as $review)
        <article class="py-3 border-bottom">
          <div class="d-flex align-items-start justify-content-between flex-wrap gap-2">
            <div>
              <h3 class="h6 mb-1">{{ $review->booking->machine->name }}</h3>
              <p class="small text-muted mb-1">{{ $review->reviewer->name }} · {{ $review->created_at->format('d M Y') }}</p>
              <a href="{{ route('owner.booking-requests.show', $review->booking) }}">{{ $review->booking->booking_number }}</a>
            </div>
            <span class="status-badge status-active"><i class="fa-solid fa-star" aria-hidden="true"></i> {{ $review->rating }} / 5</span>
          </div>
          <p class="text-break mt-2 mb-0">{{ $review->comment ?: 'No written comment.' }}</p>
        </article>
      @empty
        <p class="text-muted mb-0">No reviews received yet.</p>
      @endforelse
      <div class="mt-3">{{ $reviews->links() }}</div>
    </div>
  </section>
@endsection
