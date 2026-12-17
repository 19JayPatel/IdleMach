<!-- Real logout endpoint used by the owner confirmation modal. -->
<form id="owner-logout-form" method="POST" action="{{ route('logout') }}" class="d-none">
  @csrf
</form>

<div
  class="modal fade"
  role="dialog"
  id="modal-owner-logout"
  tabindex="-1"
  aria-labelledby="modal-owner-logout-label"
  aria-hidden="true"
>
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="modal-owner-logout-label">
          Sign out of the owner dashboard?
        </h2>
        <button
          type="button"
          class="btn-close"
          data-bs-dismiss="modal"
          aria-label="Close sign-out confirmation"
        ></button>
      </div>
      <div class="modal-body">
        <p>Signing out ends the current authenticated session.</p>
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
          form="owner-logout-form"
          class="btn-im btn-im-danger"
          id="btn-confirm-owner-logout"
        >
          <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
          Sign out
        </button>
      </div>
    </div>
  </div>
</div>
