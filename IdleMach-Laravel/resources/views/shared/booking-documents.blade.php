<section class="dashboard-card mt-4" aria-labelledby="booking-documents-heading">
  <div class="dashboard-card-header">
    <h2 class="dashboard-card-title" id="booking-documents-heading"><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Booking documents</h2>
  </div>
  <div class="dashboard-card-body">
    @forelse ($booking->documents as $document)
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 py-2 border-bottom">
        <div class="text-break">
          <span class="fw-semibold">{{ $document->original_name }}</span>
          <span class="d-block small text-muted">{{ number_format($document->file_size / 1024, 1) }} KB</span>
        </div>
        <a class="btn-im btn-im-outline btn-im-sm" href="{{ route($role.'.booking-requests.documents.show', [$booking, $document]) }}">
          <i class="fa-solid fa-download" aria-hidden="true"></i> Download
        </a>
      </div>
    @empty
      <p class="text-muted mb-0">No documents attached to this booking.</p>
    @endforelse
    <p class="small text-muted mt-3 mb-0">Documents are private to the buyer and machine owner.</p>
  </div>
</section>
