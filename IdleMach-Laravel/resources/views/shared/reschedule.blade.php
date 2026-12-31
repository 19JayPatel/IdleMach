@if($booking->canReschedule() || $booking->schedule_history || $booking->proposal)
<section class="dashboard-card mt-4">
  <div class="dashboard-card-body">
    <h2 class="dashboard-card-title">Schedule changes · IST</h2>
    @if($booking->proposal)
      @php $slot = $booking->proposal['schedule']; @endphp
      <p>{{ $slot['required_date'] }} · {{ \App\Support\BookingTime::display($slot['start_time']) }} – {{ \App\Support\BookingTime::display($slot['end_time']) }} · Estimated ₹{{ $slot['total_amount'] }}</p>
      @if(!$booking->canReschedule())
        <p>Review window closed. Original schedule retained.</p>
      @elseif(auth()->user()->isOwner())
        <form method="post" action="{{ route('owner.reschedule', [$booking, $booking->proposal['id']]) }}">
          @csrf @method('PATCH')
          <button class="btn-im btn-im-primary" name="decision" value="accept">Accept change</button>
          <button class="btn-im btn-im-outline" name="decision" value="reject">Reject change</button>
        </form>
      @else
        <p>Awaiting owner approval. Your original booking remains confirmed.</p>
      @endif
    @elseif($booking->canReschedule() && auth()->user()->isBuyer())
      <p>Proposed dates are not reserved. The owner must approve the new time before work begins. Estimates use the current hourly rate.</p>
      <form class="d-flex gap-3 align-items-end flex-wrap" method="post" action="{{ route('buyer.reschedule', $booking) }}">
        @csrf
        <label>New date<input class="form-control" required type="date" min="{{ \App\Support\BookingTime::todayString() }}" name="required_date" value="{{ old('required_date') }}"></label>
        <label>Start<input class="form-control" required type="time" name="start_time" value="{{ old('start_time') }}"></label>
        <label>End<input class="form-control" required type="time" name="end_time" value="{{ old('end_time') }}"></label>
        <button class="btn-im btn-im-primary">Request rescheduling</button>
      </form>
    @endif
    @foreach($booking->schedule_history ?? [] as $change)
      <p class="mt-3">{{ $change['decision'] === 'accept' ? 'Accepted' : 'Rejected' }} · {{ $change['original']['required_date'] }} {{ \App\Support\BookingTime::display($change['original']['start_time']) }} – {{ \App\Support\BookingTime::display($change['original']['end_time']) }} → {{ $change['schedule']['required_date'] }} {{ \App\Support\BookingTime::display($change['schedule']['start_time']) }} – {{ \App\Support\BookingTime::display($change['schedule']['end_time']) }}</p>
    @endforeach
  </div>
</section>
@endif
