<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingDocumentStorage
{
    public function stage(UploadedFile $file): string
    {
        $path = $file->store('booking-documents', ['disk' => 'local']);
        if ($path === false) {
            throw ValidationException::withMessages(['documents' => 'The document could not be saved. Please try again.']);
        }

        return $path;
    }

    public function attach(Booking $booking, UploadedFile $file, string $path): void
    {
        $document = new BookingDocument;
        $document->booking_id = $booking->id;
        $document->uploaded_by = $booking->buyer_id;
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = preg_replace('/[[:cntrl:]]/u', '', $name) ?: 'document';
        $document->original_name = Str::limit($name, 255, '');
        $document->file_path = $path;
        $document->mime_type = $file->getMimeType();
        $document->file_size = $file->getSize();
        $document->save();
    }

    public function discard(string $path): void
    {
        Storage::disk('local')->delete($path);
    }
}
