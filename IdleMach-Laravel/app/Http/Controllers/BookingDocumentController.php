<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingDocument;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookingDocumentController extends Controller
{
    public function show(Booking $booking, BookingDocument $document): StreamedResponse
    {
        Gate::authorize('downloadDocument', $booking);
        abort_unless((int) $document->booking_id === (int) $booking->id, 404);
        $path = $document->file_path;
        abort_unless(preg_match('~^booking-documents/[A-Za-z0-9]+\.[A-Za-z0-9]+$~D', $path) === 1, 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $document->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
