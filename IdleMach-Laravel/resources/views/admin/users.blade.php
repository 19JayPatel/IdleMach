@extends('layouts.admin')

@section('title', 'User Management | IdleMach Admin')

@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">User Management</h1>
      <p class="dashboard-subtitle">View registered users, filter by role/status, and manage account activation within approved rules.</p>
    </div>
  </div>

  @if (session('admin_user_status'))
    <div class="im-alert im-alert-success mb-3" role="status">
      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
      <div>{{ session('admin_user_status') }}</div>
    </div>
  @endif
  @error('status', 'userStatus')
    <div class="im-alert im-alert-danger mb-3" role="alert">
      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
      <div>{{ $message }}</div>
    </div>
  @enderror

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Total</p></div><p class="stat-card-value">{{ $summary['total'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Owners</p></div><p class="stat-card-value">{{ $summary['owners'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Buyers</p></div><p class="stat-card-value">{{ $summary['buyers'] }}</p></div></div>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="stat-card-head"><p class="stat-card-label">Active / Blocked</p></div><p class="stat-card-value">{{ $summary['active'] }} / {{ $summary['blocked'] }}</p></div></div>
  </div>

  <section class="dashboard-card" aria-labelledby="users-heading">
    <div class="dashboard-card-header">
      <h2 class="dashboard-card-title" id="users-heading"><i class="fa-solid fa-users-gear" aria-hidden="true"></i> Users</h2>
      <span class="text-muted small">{{ $users->total() }} total</span>
    </div>
    <div class="dashboard-card-body">
      <form class="row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.users') }}">
        <div class="col-12 col-md-5">
          <label class="form-label" for="user-search">Search users</label>
          <input class="form-control" id="user-search" name="search" type="search" value="{{ $search }}" placeholder="Search by name or email">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="user-role-filter">Role</label>
          <select class="form-select" id="user-role-filter" name="role">
            <option value="">All roles</option>
            <option value="admin" @selected($role === 'admin')>Admin</option>
            <option value="owner" @selected($role === 'owner')>Machine Owner</option>
            <option value="buyer" @selected($role === 'buyer')>Buyer</option>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="user-status-filter">Status</label>
          <select class="form-select" id="user-status-filter" name="status">
            <option value="">All statuses</option>
            <option value="active" @selected($status === 'active')>Active</option>
            <option value="blocked" @selected($status === 'blocked')>Blocked</option>
          </select>
        </div>
        <div class="col-12 col-md-2">
          <div class="d-grid gap-2">
            <button class="btn-im btn-im-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>
            <a class="btn-im btn-im-outline" href="{{ route('admin.users') }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset</a>
          </div>
        </div>
      </form>

      @if ($selectedUser)
        @php $su = $selectedUser; @endphp
        <div class="dashboard-card mb-4 border" id="user-details">
          <div class="dashboard-card-header">
            <h3 class="h6 mb-0"><i class="fa-solid fa-user me-2" aria-hidden="true"></i>User details</h3>
            <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.users', array_filter(['search'=>$search,'role'=>$role,'status'=>$status], fn($v)=>$v!=='')) }}">Close</a>
          </div>
          <div class="dashboard-card-body">
            <dl class="row mb-0">
              <dt class="col-sm-3">Name</dt><dd class="col-sm-9">{{ $su->name }}</dd>
              <dt class="col-sm-3">Email</dt><dd class="col-sm-9">{{ $su->email }}</dd>
              <dt class="col-sm-3">Role</dt><dd class="col-sm-9">{{ $su->role === 'owner' ? 'Machine Owner' : ucfirst($su->role) }}</dd>
              <dt class="col-sm-3">Status</dt><dd class="col-sm-9">{{ ucfirst($su->status) }}</dd>
              <dt class="col-sm-3">Registered</dt><dd class="col-sm-9">{{ $su->created_at?->format('d M Y, h:i A') ?? '—' }}</dd>
              <dt class="col-sm-3">Company</dt>
              <dd class="col-sm-9">
                @if ($su->company)
                  <div><strong>{{ $su->company->company_name }}</strong></div>
                  <div class="text-muted small">{{ collect([$su->company->city, $su->company->state])->filter()->join(', ') ?: 'Location not set' }}</div>
                @else
                  <span class="text-muted">No company profile.</span>
                @endif
              </dd>
              @if ($su->company)
                <dt class="col-sm-3">Machines</dt>
                <dd class="col-sm-9 mb-0">
                  @if ($su->company->machines->isEmpty())
                    <span class="text-muted">No machines.</span>
                  @else
                    <ul class="mb-0">
                      @foreach ($su->company->machines as $m)
                        <li>{{ $m->name }} ({{ $m->machine_code }}) — {{ ucfirst($m->approval_status) }} / {{ ucfirst($m->operational_status) }}</li>
                      @endforeach
                    </ul>
                  @endif
                </dd>
              @endif
            </dl>
          </div>
        </div>
      @endif

      <div class="table-responsive" tabindex="0" role="region" aria-label="Users table">
        <table class="im-table">
          <caption class="visually-hidden">Registered users with role, registration date, status, and actions.</caption>
          <thead>
            <tr>
              <th scope="col">User</th>
              <th scope="col">Email</th>
              <th scope="col">Role</th>
              <th scope="col">Company</th>
              <th scope="col">Registered</th>
              <th scope="col">Status</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($users as $user)
              @php
                $isSelf = auth()->id() === $user->id;
                $statusClass = $user->status === 'active' ? 'status-active' : 'status-blocked';
              @endphp
              <tr>
                <td>
                  <p class="table-cell-title mb-0">{{ $user->name }}</p>
                  <span class="table-cell-id">USR-{{ $user->id }}</span>
                </td>
                <td>{{ $user->email }}</td>
                <td>{{ $user->role === 'owner' ? 'Machine Owner' : ucfirst($user->role) }}</td>
                <td>{{ $user->company?->company_name ?? '—' }}</td>
                <td>{{ $user->created_at?->format('d M Y') ?? '—' }}</td>
                <td><span class="status-badge {{ $statusClass }}"><i class="fa-solid {{ $user->status === 'active' ? 'fa-circle-check' : 'fa-ban' }}" aria-hidden="true"></i> {{ ucfirst($user->status) }}</span></td>
                <td>
                  <div class="table-actions">
                    <a class="btn-im btn-im-outline btn-im-sm" href="{{ route('admin.users', array_filter(['search'=>$search,'role'=>$role,'status'=>$status,'user'=>$user->id], fn($v)=>$v!=='' && $v!==null)) }}">
                      <i class="fa-solid fa-eye" aria-hidden="true"></i> View
                    </a>
                    @if (! $isSelf)
                      <form method="POST" action="{{ route('admin.users.status.update', $user) }}" class="d-inline" onsubmit="return confirm('Change account status for {{ e($user->name) }}?');">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $user->status === 'active' ? 'blocked' : 'active' }}">
                        <input type="hidden" name="return_search" value="{{ $search }}">
                        <input type="hidden" name="return_role" value="{{ $role }}">
                        <input type="hidden" name="return_status_filter" value="{{ $status }}">
                        @if ($user->status === 'active')
                          <button class="btn-im btn-im-danger btn-im-sm" type="submit"><i class="fa-solid fa-user-slash" aria-hidden="true"></i> Deactivate</button>
                        @else
                          <button class="btn-im btn-im-primary btn-im-sm" type="submit"><i class="fa-solid fa-user-check" aria-hidden="true"></i> Activate</button>
                        @endif
                      </form>
                    @else
                      <span class="text-muted small">Current admin</span>
                    @endif
                  </div>
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="7" class="text-center py-4 text-muted">No users found for the selected filters.</td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>
    <div class="dashboard-card-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span>Showing {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} of {{ $users->total() }} users.</span>
      {{ $users->links() }}
    </div>
  </section>
@endsection