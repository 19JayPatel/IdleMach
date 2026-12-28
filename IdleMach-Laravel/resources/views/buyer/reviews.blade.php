@extends('layouts.buyer')
@section('title', 'My Reviews | IdleMach')
@section('page_title', 'My Reviews')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">My bookings</p>
      <h1 class="dashboard-title">My Reviews</h1>
      <p class="dashboard-subtitle">Review completed bookings and see your submitted ratings.</p>
    </div>
  </div>
  <section class="dashboard-card mb-4" aria-labelledby="eligible-reviews">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="eligible-reviews">Awaiting review</h2>
      <span class="badge text-bg-light border">{{ $eligible->total() }}</span>
    </div>
    <div class="dashboard-card-body">
      @forelse ($eligible as $booking)
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 border-bottom py-3">
          <div>
            <p class="fw-semibold mb-1">{{ $booking->machine->name }}</p>
            <p class="small text-muted mb-0">{{ $booking->booking_number }} · {{ $booking->machine->company->company_name }}</p>
          </div>
          <a class="btn-im btn-im-primary btn-im-sm" href="{{ route('buyer.booking-requests.show', $booking) }}#booking-review">Write review</a>
        </div>
      @empty
        <p class="text-muted mb-0">No completed bookings awaiting a review.</p>
      @endforelse
      <div class="mt-3">{{ $eligible->links() }}</div>
    </div>
  </section>
  <section class="dashboard-card" aria-labelledby="submitted-reviews">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="submitted-reviews">Submitted reviews</h2>
      <span class="badge text-bg-light border">{{ $reviews->total() }}</span>
    </div>
    <div class="dashboard-card-body">
      @forelse ($reviews as $review)
        <article class="border-bottom py-3">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
              <p class="fw-semibold mb-1">{{ $review->booking->machine->name }}</p>
              <a href="{{ route('buyer.booking-requests.show', $review->booking) }}">{{ $review->booking->booking_number }}</a>
            </div>
            <span class="status-badge status-active"><i class="fa-solid fa-star" aria-hidden="true"></i> {{ $review->rating }} / 5</span>
          </div>
          <p class="mt-2 text-break mb-1">{{ $review->comment ?: 'No written comment.' }}</p>
          <p class="small text-muted mb-0">{{ $review->created_at->format('d M Y') }}</p>
        </article>
      @empty
        <p class="text-muted mb-0">You have not submitted any reviews yet.</p>
      @endforelse
      <div class="mt-3">{{ $reviews->links() }}</div>
    </div>
  </section>
@endsection
