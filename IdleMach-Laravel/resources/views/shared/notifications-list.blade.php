<div class="dashboard-header">
  <div>
    <p class="eyebrow">Account</p>
    <h1 class="dashboard-title">Notifications</h1>
    <p class="dashboard-subtitle">Machine approvals, booking updates and review activity.</p>
  </div>
  @if ($unreadCount > 0)
    <form method="POST" action="{{ route($role.'.notifications.read-all') }}">
      @csrf
      @method('PATCH')
      <button type="submit" class="btn-im btn-im-outline"><i class="fa-solid fa-envelope-open-text" aria-hidden="true"></i> Mark all as read</button>
    </form>
  @endif
</div>
<section class="dashboard-card" aria-labelledby="notifications-heading">
  <div class="dashboard-card-header">
    <h2 class="dashboard-card-title" id="notifications-heading"><i class="fa-regular fa-bell" aria-hidden="true"></i> Updates</h2>
    <span class="badge text-bg-light border">{{ $unreadCount }} unread</span>
  </div>
  <div class="dashboard-card-body">
    @forelse ($notifications as $notification)
      <div class="notification-item {{ $notification->read_at === null ? 'unread' : '' }} d-flex flex-wrap align-items-center gap-3">
        <span class="notification-icon activity-icon-info" aria-hidden="true"><i class="fa-regular fa-bell"></i></span>
        <div class="notification-body flex-grow-1">
          <p class="notification-title">{{ $notification->data['message'] ?? 'Booking update' }}</p>
          <span class="notification-time">{{ $notification->created_at->format('d M Y, h:i A') }}</span>
          @if ($notification->read_at === null)
            <span class="badge text-bg-light border ms-1">Unread</span>
          @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
          @if ($role !== 'admin' && isset($notification->data['booking_id']))
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route($role.'.booking-requests.show', $notification->data['booking_id']) }}">View booking</a>
          @elseif ($role === 'owner' && isset($notification->data['machine_id']))
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('owner.machines.show', $notification->data['machine_id']) }}">View machine</a>
          @elseif ($role === 'admin' && isset($notification->data['enquiry_id']))
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.enquiries.show', $notification->data['enquiry_id']) }}">View enquiry</a>
          @elseif ($role === 'admin' && isset($notification->data['machine_id']))
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.machine-approvals', ['machine' => $notification->data['machine_id']]) }}">Review machine</a>
          @endif
          @if ($notification->read_at === null)
            <form method="POST" action="{{ route($role.'.notifications.read', $notification->id) }}">
              @csrf
              @method('PATCH')
              <button class="btn-im btn-im-outline btn-im-sm" type="submit">Mark as read</button>
            </form>
          @endif
        </div>
      </div>
    @empty
      <div class="empty-state" role="status">
        <div class="empty-state-icon"><i class="fa-regular fa-bell" aria-hidden="true"></i></div>
        <h3 class="empty-state-title">No notifications yet</h3>
        <p class="empty-state-text">New platform updates will appear here.</p>
      </div>
    @endforelse
    <div class="mt-3">{{ $notifications->links() }}</div>
  </div>
</section>
