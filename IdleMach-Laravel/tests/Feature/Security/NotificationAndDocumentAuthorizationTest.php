<?php

namespace Tests\Feature\Security;

use App\Models\Booking;
use App\Models\BookingDocument;
use App\Models\Company;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class NotificationAndDocumentAuthorizationTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    private function notify(User $user): DatabaseNotification
    {
        return DatabaseNotification::create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\BookingActivity',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->getKey(),
            'data' => ['message' => 'Private activity for '.$user->email],
        ]);
    }

    public function test_notifications_are_scoped_to_the_signed_in_user(): void
    {
        $buyer = User::factory()->buyer()->create();
        $other = User::factory()->buyer()->create();
        $mine = $this->notify($buyer);
        $theirs = $this->notify($other);

        $this->actingAs($buyer)->get(route('buyer.notifications'))
            ->assertOk()
            ->assertSee('Private activity for '.$buyer->email)
            ->assertDontSee('Private activity for '.$other->email);

        $this->patch(route('buyer.notifications.read', $theirs->id))->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);

        $this->patch(route('buyer.notifications.read', $mine->id))->assertRedirect();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);

        $second = $this->notify($buyer);
        $this->patch(route('buyer.notifications.read-all'))->assertRedirect();
        $this->assertNotNull($second->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_booking_document_download_is_authorized_and_path_checked(): void
    {
        Storage::fake('local');
        $buyer = User::factory()->buyer()->create();
        $otherBuyer = User::factory()->buyer()->create();
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->getKey()]);
        $machine = Machine::factory()->for($company)->approved()->active()->create();

        $booking = (new Booking)->forceFill([
            'booking_number' => 'BK-TEST-0001',
            'machine_id' => $machine->getKey(),
            'buyer_id' => $buyer->getKey(),
            'required_date' => '2026-12-20',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'required_hours' => 2.00,
            'work_description' => 'Document test',
            'hourly_rate' => 500.00,
            'total_amount' => 1000.00,
            'status' => Booking::STATUS_CONFIRMED,
        ]);
        $booking->save();

        $path = 'booking-documents/'.Str::random(24).'.pdf';
        Storage::disk('local')->put($path, 'private-document-content');
        $document = (new BookingDocument)->forceFill([
            'booking_id' => $booking->getKey(),
            'uploaded_by' => $buyer->getKey(),
            'original_name' => 'drawing.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 23,
        ]);
        $document->save();

        $url = route('buyer.booking-requests.documents.show', [$booking, $document]);
        $this->actingAs($otherBuyer)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get(
            route('owner.booking-requests.documents.show', [$booking, $document])
        )->assertForbidden();

        $this->actingAs($buyer)->get($url)
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($owner)->get(route('owner.booking-requests.documents.show', [$booking, $document]))
            ->assertOk();

        // A document belonging to a different booking cannot be reached through this booking URL.
        $secondBooking = $booking->replicate(['booking_number'])->forceFill(['booking_number' => 'BK-TEST-0002']);
        $secondBooking->save();
        $otherDocument = (new BookingDocument)->forceFill([
            'booking_id' => $secondBooking->getKey(),
            'uploaded_by' => $buyer->getKey(),
            'original_name' => 'other.pdf',
            'file_path' => $path,
            'mime_type' => 'application/pdf',
            'file_size' => 23,
        ]);
        $otherDocument->save();
        $this->actingAs($buyer)->get(route('buyer.booking-requests.documents.show', [$booking, $otherDocument]))
            ->assertNotFound();

        $traversal = (new BookingDocument)->forceFill([
            'booking_id' => $booking->getKey(),
            'uploaded_by' => $buyer->getKey(),
            'original_name' => 'evil.pdf',
            'file_path' => '../secret.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1,
        ]);
        $traversal->save();
        $this->actingAs($buyer)->get(route('buyer.booking-requests.documents.show', [$booking, $traversal]))
            ->assertNotFound();
    }
}
