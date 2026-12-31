@php
  $adminPageTitle = match (true) {
      request()->routeIs('admin.dashboard') => 'Dashboard',
      request()->routeIs('admin.enquiries*') => 'Contact enquiries',
      request()->routeIs('admin.users') => 'User Management',
      request()->routeIs('admin.machines') => 'Machine Management',
      request()->routeIs('admin.machine-approvals') => 'Machine Approval',
      request()->routeIs('admin.bookings') => 'Booking Management',
      request()->routeIs('admin.payments') => 'Payment Management',
      request()->routeIs('admin.reviews') => 'Review Management',
      request()->routeIs('admin.notifications') => 'Notifications',
      request()->routeIs('admin.reports') => 'Reports and Activity',
      request()->routeIs('admin.business-rules') => 'Business Rules',
      request()->routeIs('admin.profile') => 'Profile Management',
      default => trim($__env->yieldContent('page_title')) ?: 'Dashboard',
  };
@endphp
        <header class="dashboard-topbar">
          <div class="dashboard-topbar-left">
            <button
              class="dashboard-sidebar-toggle"
              type="button"
              data-sidebar-toggle
              aria-controls="dashboard-sidebar"
              aria-expanded="false"
              aria-label="Open admin navigation"
            >
              <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>

            <nav class="dashboard-breadcrumb" aria-label="Breadcrumb">
              <span class="dashboard-breadcrumb-item">
                <a href="{{ route('admin.dashboard') }}">Admin</a>
                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
              </span>
              <span class="dashboard-breadcrumb-item" aria-current="page">{{ $adminPageTitle }}</span>
            </nav>
          </div>

          <div class="dashboard-topbar-right">
            <a
              class="btn-im btn-im-outline btn-im-sm d-none d-lg-inline-flex"
              href="{{ route('machines') }}"
            >
              <i class="fa-solid fa-store" aria-hidden="true"></i>
              View marketplace
            </a>

            <a class="topbar-btn" href="{{ route('admin.notifications') }}"
               aria-label="Open notifications ({{ $unreadNotificationCount ?? 0 }} unread)">
              <i class="fa-regular fa-bell" aria-hidden="true"></i>
              @if (($unreadNotificationCount ?? 0) > 0)
                <span class="topbar-badge-dot" aria-hidden="true"></span>
              @endif
            </a>

            <div class="dropdown">
              <button
                class="topbar-profile-toggle dropdown-toggle"
                type="button"
                data-bs-toggle="dropdown"
                aria-expanded="false"
              >
                <span class="topbar-avatar-small" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="d-none d-md-inline">Admin</span>
              </button>
              <ul class="dropdown-menu dropdown-menu-end">
                <li>
                  <span class="dropdown-header d-block">Admin account</span>
                </li>
                <li>
                  <span class="dropdown-item-text small text-muted"
                    >Admin · Platform Administrator</span
                  >
                </li>
                <li><hr class="dropdown-divider" /></li>
                <li>
                  <a class="dropdown-item" href="{{ route('admin.profile') }}">
                    <i
                      class="fa-solid fa-user-gear me-2"
                      aria-hidden="true"
                    ></i>
                    Profile settings
                  </a>
                </li>
                <li>
                  <button
                    class="dropdown-item text-danger"
                    type="button"
                    data-action="admin-logout"
                  >
                    <i
                      class="fa-solid fa-right-from-bracket me-2"
                      aria-hidden="true"
                    ></i>
                    Sign out
                  </button>
                </li>
              </ul>
            </div>
          </div>
        </header>
