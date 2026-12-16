@extends('layouts.admin')
@section('title', 'Business Rules | IdleMach Admin')
@section('content')
  <div class="dashboard-header">
    <div>
      <p class="eyebrow">Platform administration</p>
      <h1 class="dashboard-title">Business Rules</h1>
      <p class="dashboard-subtitle">Configured platform rules. Only supported, stored rules are editable.</p>
    </div>
  </div>

  @if (session('admin_business_rule_status'))
    <div class="im-alert im-alert-success mb-3" role="status">
      <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
      <div>{{ session('admin_business_rule_status') }}</div>
    </div>
  @endif
  @if ($errors->businessRule->any())
    <div class="im-alert im-alert-danger mb-3" role="alert">
      <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
      <div>{{ $errors->businessRule->first() }}</div>
    </div>
  @endif

  <div class="row g-4">
    <div class="col-lg-6">
      <section class="dashboard-card h-100" aria-labelledby="booking-rules-heading">
        <div class="dashboard-card-header"><h2 class="dashboard-card-title" id="booking-rules-heading"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> Booking rules</h2></div>
        <div class="dashboard-card-body">
          <ul class="rules-reference-list rules-reference-list-single mb-0">
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Only <strong>approved and active</strong> machines can be bookable.</span></li>
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Machine-owner acceptance happens before payment.</span></li>
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Booking confirmation requires successful payment.</span></li>
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>A review is allowed only for a completed booking, once.</span></li>
          </ul>
        </div>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="dashboard-card h-100" aria-labelledby="listing-rules-heading">
        <div class="dashboard-card-header"><h2 class="dashboard-card-title" id="listing-rules-heading"><i class="fa-solid fa-gears" aria-hidden="true"></i> Machine listing rules</h2></div>
        <div class="dashboard-card-body">
          <ul class="rules-reference-list rules-reference-list-single mb-0">
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>New machines start as <strong>pending</strong> approval and <strong>inactive</strong>.</span></li>
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Approval and operational status are separate; approval does not auto-activate a machine.</span></li>
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Owners control activation only after admin approval.</span></li>
            <li class="rules-reference-item"><i class="fa-solid fa-check" aria-hidden="true"></i><span>Pending/rejected machine images are not publicly accessible.</span></li>
          </ul>
        </div>
      </section>
    </div>

    <div class="col-12">
      <section class="dashboard-card" aria-labelledby="payment-deadline-heading">
        <div class="dashboard-card-header">
          <h2 class="dashboard-card-title" id="payment-deadline-heading"><i class="fa-solid fa-clock" aria-hidden="true"></i> Payment deadline rules</h2>
          <span class="text-muted small">Configured from existing database records</span>
        </div>
        <div class="dashboard-card-body">
          @if($rules->isEmpty())
            <p class="text-muted mb-0">No payment deadline rules are configured yet. Add rules through the approved data/setup process before editing here.</p>
          @else
            <div class="table-responsive">
              <table class="im-table">
                <thead>
                  <tr>
                    <th scope="col">Min amount</th>
                    <th scope="col">Max amount</th>
                    <th scope="col">Deadline (minutes)</th>
                    <th scope="col">Active</th>
                    <th scope="col">Action</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($rules as $rule)
                    <tr>
                      <td colspan="5" class="p-2">
                        <form method="POST" action="{{ route('admin.business-rules.update', $rule) }}" class="row g-2 align-items-end">
                          @csrf
                          @method('PATCH')
                          <div class="col-md-2">
                            <label class="form-label small mb-1" for="min-{{ $rule->id }}">Min</label>
                            <input class="form-control" id="min-{{ $rule->id }}" name="min_amount" type="number" step="0.01" min="0" value="{{ $rule->min_amount }}" required>
                          </div>
                          <div class="col-md-2">
                            <label class="form-label small mb-1" for="max-{{ $rule->id }}">Max (blank = none)</label>
                            <input class="form-control" id="max-{{ $rule->id }}" name="max_amount" type="number" step="0.01" min="0" value="{{ $rule->max_amount }}">
                          </div>
                          <div class="col-md-3">
                            <label class="form-label small mb-1" for="deadline-{{ $rule->id }}">Deadline minutes</label>
                            <input class="form-control" id="deadline-{{ $rule->id }}" name="deadline_minutes" type="number" min="1" max="525600" value="{{ $rule->deadline_minutes }}" required>
                          </div>
                          <div class="col-md-2">
                            <div class="form-check mt-4">
                              <input class="form-check-input" id="active-{{ $rule->id }}" name="is_active" type="checkbox" value="1" @checked($rule->is_active)>
                              <label class="form-check-label" for="active-{{ $rule->id }}">Active</label>
                            </div>
                          </div>
                          <div class="col-md-3">
                            <button class="btn-im btn-im-primary btn-im-sm" type="submit">Save rule</button>
                          </div>
                        </form>
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
          <p class="text-muted small mt-3 mb-0">Commission rates, cancellation policy, refund policy, and other unresolved business decisions are not configured here.</p>
        </div>
      </section>
    </div>
  </div>
@endsection