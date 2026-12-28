    <!-- ================= Booking details modal ================= -->
    <div
      class="modal fade"
      role="dialog"
      id="buyer-booking-details-modal"
      tabindex="-1"
      aria-labelledby="buyer-booking-details-label"
      aria-hidden="true"
    >
      <div
        class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"
      >
        <div class="modal-content">
          <div class="modal-header">
            <div>
              <p class="eyebrow mb-1">Booking details</p>
              <h2 class="modal-title h5 mb-0" id="buyer-booking-details-label">
                Booking record
              </h2>
            </div>
            <button
              type="button"
              class="btn-close"
              data-bs-dismiss="modal"
              aria-label="Close booking details"
            ></button>
          </div>
          <div class="modal-body">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
              <span class="text-muted small"
                >Changes are not saved or sent.</span
              >
            </div>

            <dl class="buyer-detail-list">
              <div>
                <dt>Booking ID</dt>
                <dd id="buyer-detail-id">BR-3101</dd>
              </div>
              <div>
                <dt>Machine</dt>
                <dd id="buyer-detail-machine">Haas CNC Turning Machine ST-20</dd>
              </div>
              <div>
                <dt>Owner / company</dt>
                <dd id="buyer-detail-owner">
                  Patel Engineering &middot; Rajkot
                </dd>
              </div>
              <div>
                <dt>Requested date</dt>
                <dd id="buyer-detail-date">18 Nov 2026</dd>
              </div>
              <div>
                <dt>Requested hours</dt>
                <dd id="buyer-detail-hours">4 hours</dd>
              </div>
              <div>
                <dt>Estimated amount</dt>
                <dd id="buyer-detail-amount">&#8377;3,200</dd>
              </div>
              <div>
                <dt>Booking status</dt>
                <dd id="buyer-detail-status">pending</dd>
              </div>
              <div>
                <dt>Payment status</dt>
                <dd id="buyer-detail-payment">No payment record</dd>
              </div>
            </dl>

            <div class="dashboard-demo-banner mb-0" role="note">
              <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
              <div>
                <strong>Next step.</strong>
                <span id="buyer-detail-next-step"
                  >Await the machine owner&rsquo;s decision. Payment is not due
                  before acceptance.</span
                >
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <p class="small text-muted mb-0 me-auto">
              No booking, payment, or status record is changed.
            </p>
            <button
              type="button"
              class="btn-im btn-im-outline"
              data-bs-dismiss="modal"
            >
              Close
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Real logout endpoint used by the confirmation modal. -->
    <form id="buyer-logout-form" method="POST" action="{{ route('logout') }}" class="d-none">
      @csrf
    </form>

    <!-- ================= Buyer logout modal ================= -->
    <div
      class="modal fade"
      role="dialog"
      id="buyer-logout-modal"
      tabindex="-1"
      aria-labelledby="buyer-logout-modal-label"
      aria-hidden="true"
    >
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h2 class="modal-title h5" id="buyer-logout-modal-label">
              Sign out of the buyer dashboard?
            </h2>
            <button
              type="button"
              class="btn-close"
              data-bs-dismiss="modal"
              aria-label="Close sign-out confirmation"
            ></button>
          </div>
          <div class="modal-body">
            <p>
              No authentication or session is active. Signing out returns to
              the login interface.
            </p>
            <div class="dashboard-demo-banner mb-0" role="note">
              <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
              <div>
                No credentials are stored. No server session is created or
                destroyed.
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button
              type="button"
              class="btn-im btn-im-outline"
              data-bs-dismiss="modal"
            >
              Stay on dashboard
            </button>
            <button
              type="submit"
              form="buyer-logout-form"
              class="btn-im btn-im-danger"
              id="buyer-logout-confirm"
            >
              <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
              Sign out
            </button>
          </div>
        </div>
      </div>
    </div>
