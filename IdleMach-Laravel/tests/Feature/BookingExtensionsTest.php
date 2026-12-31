<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingDocument;
use App\Models\Company;
use App\Models\Machine;
use App\Models\Review;
use App\Models\User;
use App\Notifications\BookingActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class BookingExtensionsTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    private function bookableMachine(User $owner): Machine
    {
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->active()->create([
            'company_id' => $company->id,
            'approval_status' => Machine::APPROVAL_APPROVED,
            'hourly_rate' => 500,
        ]);
        foreach (range(1, 7) as $day) {
            $machine->weeklySchedules()->create([
                'day_of_week' => $day,
                'is_active' => true,
                'start_time' => '09:00:00',
                'end_time' => '18:00:00',
            ]);
        }

        return $machine;
    }

    private function booking(Machine $machine, User $buyer, string $status = Booking::STATUS_COMPLETED): Booking
    {
        $booking = new Booking([
            'machine_id' => $machine->id,
            'required_date' => '2026-12-18',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2,
            'work_description' => 'Turn a sample part',
        ]);
        $booking->buyer_id = $buyer->id;
        $booking->booking_number = 'BK-TEST-'.Str::random(12);
        $booking->hourly_rate = 500;
        $booking->total_amount = 1000;
        $booking->status = $status;
        if ($status === Booking::STATUS_COMPLETED) {
            $booking->work_started_at = now()->subHours(3);
            $booking->work_completed_at = now()->subHour();
            $booking->completion_confirmed_at = now();
        }
        $booking->save();

        return $booking;
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'required_date' => '2026-12-18',
            'start_time' => '10:00',
            'end_time' => '12:00',
            'work_description' => 'Turn a sample part',
        ], $extra);
    }

    private function pdf(string $name = 'drawing.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    }

    public function test_buyer_submits_review_for_completed_booking_with_server_assigned_identities(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $other = User::factory()->owner()->create();
        $machine = $this->bookableMachine($owner);
        $booking = $this->booking($machine, $buyer);

        $this->actingAs($buyer)->post(route('buyer.booking-requests.review.store', $booking), [
            'rating' => 5, 'comment' => '<script>sample</script>',
            'reviewer_id' => $other->id, 'reviewee_id' => $other->id, 'booking_id' => 9999,
        ])->assertRedirect(route('buyer.booking-requests.show', $booking))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reviews', ['booking_id' => $booking->id, 'reviewer_id' => $buyer->id, 'reviewee_id' => $owner->id, 'rating' => 5]);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->get(route('buyer.reviews'))->assertOk()->assertSee('<script>sample</script>')->assertDontSee('<script>sample</script>', false);
        $this->actingAs($owner)->get(route('owner.reviews'))->assertOk()->assertSee($booking->booking_number)->assertSee('5 / 5');
        $this->actingAs($other)->get(route('owner.reviews'))->assertOk()->assertDontSee($booking->booking_number);
        $this->get(route('machines.show', $machine))->assertOk()->assertSee('<script>sample</script>')->assertDontSee('<script>sample</script>', false);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.reviews'))->assertOk()->assertSee($booking->booking_number);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_duplicate_review_is_rejected_without_creating_another_notification(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $booking = $this->booking($this->bookableMachine($owner), $buyer);
        $this->actingAs($buyer)->post(route('buyer.booking-requests.review.store', $booking), ['rating' => 4])->assertSessionHasNoErrors();

        $this->post(route('buyer.booking-requests.review.store', $booking), ['rating' => 1])
            ->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('reviews', 1);
        $this->assertSame(4, Review::firstOrFail()->rating);
        $this->assertSame(1, $owner->notifications()->count());
    }

    #[TestWith([Booking::STATUS_PENDING])]
    #[TestWith([Booking::STATUS_IN_PROGRESS])]
    #[TestWith([Booking::STATUS_CANCELLED])]
    #[TestWith([Booking::STATUS_REJECTED])]
    public function test_ineligible_booking_cannot_be_reviewed(string $status): void
    {
        $buyer = User::factory()->buyer()->create();
        $booking = $this->booking($this->bookableMachine(User::factory()->owner()->create()), $buyer, $status);

        $this->actingAs($buyer)->post(route('buyer.booking-requests.review.store', $booking), ['rating' => 5])
            ->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('reviews', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_review_requires_correct_role_and_booking_owner(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $booking = $this->booking($this->bookableMachine($owner), $buyer);
        $url = route('buyer.booking-requests.review.store', $booking);

        $this->post($url, ['rating' => 5])->assertRedirect(route('login'));
        foreach ([User::factory()->buyer()->create(), $owner, User::factory()->admin()->create(), User::factory()->buyer()->blocked()->create()] as $user) {
            $this->actingAs($user)->post($url, ['rating' => 5])->assertForbidden();
        }
        $this->assertDatabaseCount('reviews', 0);
    }

    #[TestWith([0])]
    #[TestWith([6])]
    #[TestWith([4.5])]
    public function test_rating_must_be_an_integer_between_one_and_five(int|float $rating): void
    {
        $buyer = User::factory()->buyer()->create();
        $booking = $this->booking($this->bookableMachine(User::factory()->owner()->create()), $buyer);

        $this->actingAs($buyer)->post(route('buyer.booking-requests.review.store', $booking), ['rating' => $rating])
            ->assertSessionHasErrors('rating');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_document_upload_is_private_and_only_the_booking_participants_can_download(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(4, 0));
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $machine = $this->bookableMachine($owner);
        $this->actingAs($buyer)->get(route('machines.show', $machine))->assertOk()->assertSee('multipart/form-data');
        $this->post(route('buyer.machines.bookings.store', $machine), $this->payload([
            'documents' => [$this->pdf(), $this->pdf('specification.pdf')],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $booking = Booking::firstOrFail();
        $this->assertDatabaseCount('booking_documents', 2);
        $document = $booking->documents()->firstOrFail();
        $this->assertSame($buyer->id, $document->uploaded_by);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame(1, $owner->notifications()->count());
        $this->get(route('buyer.booking-requests.show', $booking))->assertOk()->assertSee('drawing.pdf')->assertDontSee($document->file_path);
        $url = route('buyer.booking-requests.documents.show', [$booking, $document]);
        $ownerUrl = route('owner.booking-requests.documents.show', [$booking, $document]);
        $this->get($url)->assertOk()->assertDownload('drawing.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($owner)->get($ownerUrl)->assertOk()->assertDownload('drawing.pdf');
        $this->get(route('owner.booking-requests.show', $booking))->assertOk()->assertSee('specification.pdf');
        $this->actingAs(User::factory()->buyer()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->get($ownerUrl)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get($ownerUrl)->assertForbidden();
        $this->actingAs($buyer)->get(route('buyer.booking-requests.documents.show', [$this->booking($machine, $buyer), $document]))->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_upload_rejects_disallowed_and_spoofed_documents(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(4, 0));
        $buyer = User::factory()->buyer()->create();
        $machine = $this->bookableMachine(User::factory()->owner()->create());

        $realPdf = $this->pdf();
        $spoof = UploadedFile::fake()->createWithContent('spoof.pdf', '<html>not a pdf</html>');
        foreach ([
            UploadedFile::fake()->createWithContent('malicious.php', '<?php echo 1;'),
            new UploadedFile($spoof->getPathname(), 'spoof.pdf', 'application/pdf', null, true),
            new UploadedFile($realPdf->getPathname(), 'drawing.exe', 'application/pdf', null, true),
            $this->pdf()->size(5121),
        ] as $file) {
            $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['documents' => [$file]]))
                ->assertSessionHasErrors('documents.0');
        }
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('booking_documents', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_document_files_are_cleaned_up_when_booking_is_rejected_by_availability(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(4, 0));
        $buyer = User::factory()->buyer()->create();
        $machine = $this->bookableMachine(User::factory()->owner()->create());
        $this->booking($machine, $buyer, Booking::STATUS_PENDING);

        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload(['documents' => [$this->pdf()]]))
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('booking_documents', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_transaction_failure_after_document_insert_removes_private_file(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(4, 0));
        $machine = $this->bookableMachine(User::factory()->owner()->create());
        BookingDocument::created(function () {
            $this->assertCount(1, Storage::disk('local')->allFiles());
            throw new \RuntimeException('Simulated document failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->actingAs(User::factory()->buyer()->create())->post(
                route('buyer.machines.bookings.store', $machine),
                $this->payload(['documents' => [$this->pdf()]])
            );
            $this->fail('The document insert should abort the transaction.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated document failure', $exception->getMessage());
        }
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('booking_documents', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_more_than_three_documents_are_rejected(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(4, 0));
        $machine = $this->bookableMachine(User::factory()->owner()->create());

        $this->actingAs(User::factory()->buyer()->create())->post(route('buyer.machines.bookings.store', $machine), $this->payload([
            'documents' => [$this->pdf(), $this->pdf(), $this->pdf(), $this->pdf()],
        ]))->assertSessionHasErrors('documents');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_booking_lifecycle_sends_only_real_recipient_notifications_and_no_payments(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(4, 0));
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $machine = $this->bookableMachine($owner);
        $this->actingAs($buyer)->post(route('buyer.machines.bookings.store', $machine), $this->payload())->assertSessionHasNoErrors();
        $booking = Booking::firstOrFail();
        $this->assertSame(1, $owner->notifications()->count());

        $this->actingAs($owner)->patch(route('owner.booking-requests.accept', $booking))->assertSessionHasNoErrors();
        $this->assertSame(1, $buyer->notifications()->count());
        $this->patch(route('owner.booking-requests.accept', $booking))->assertSessionHasErrors('booking');
        $this->assertSame(1, $buyer->notifications()->count());
        $this->travel(2)->hours();
        $this->patch(route('owner.booking-requests.start-work', $booking))->assertSessionHasNoErrors();
        $this->patch(route('owner.booking-requests.finish-work', $booking))->assertSessionHasNoErrors();
        $this->assertSame(3, $buyer->notifications()->count());
        $this->actingAs($buyer)->patch(route('buyer.booking-requests.confirm-completion', $booking))->assertSessionHasNoErrors();
        $this->assertSame(2, $owner->notifications()->count());
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->fresh()->status);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_notifications_are_private_and_read_status_is_persisted(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $booking = $this->booking($this->bookableMachine($owner), $buyer);
        $owner->notify(new BookingActivity($booking, 'Owner-only message'));
        $buyer->notify(new BookingActivity($booking, 'Buyer-only message'));
        $buyer->notify(new BookingActivity($booking, 'Second buyer-only message'));
        $ownerNotification = $owner->notifications()->firstOrFail();
        $buyerNotification = $buyer->notifications()->firstOrFail();

        $this->actingAs($buyer)->get(route('buyer.notifications'))->assertOk()->assertSee('Buyer-only message')->assertDontSee('Owner-only message')->assertSee('2 unread');
        $this->patch(route('buyer.notifications.read', $ownerNotification->id))->assertNotFound();
        $this->patch(route('buyer.notifications.read', $buyerNotification->id))->assertRedirect();
        $this->assertNotNull($buyerNotification->fresh()->read_at);
        $this->patch(route('buyer.notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $buyer->unreadNotifications()->count());
        $this->assertNull($ownerNotification->fresh()->read_at);
        $this->actingAs($owner)->get(route('owner.notifications'))->assertOk()->assertSee('Owner-only message')->assertDontSee('Buyer-only message');
    }

    public function test_machine_approval_sends_notification_to_the_correct_owner(): void
    {
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->pending()->create(['company_id' => $company->id]);

        $this->actingAs(User::factory()->admin()->create())->patch(route('admin.machines.approve', $machine))->assertSessionHasNoErrors();

        $this->assertSame(1, $owner->notifications()->count());
        $this->actingAs($owner)->get(route('owner.notifications'))->assertOk()->assertSee('Your machine listing was approved.')->assertSee(route('owner.machines.show', $machine));
    }

    public function test_cancelled_and_rejected_requests_notify_the_counterparty(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $machine = $this->bookableMachine($owner);
        $cancelled = $this->booking($machine, $buyer, Booking::STATUS_PENDING);
        $rejected = $this->booking($machine, $buyer, Booking::STATUS_PENDING);

        $this->actingAs($buyer)->patch(route('buyer.booking-requests.cancel', $cancelled))->assertSessionHasNoErrors();
        $this->actingAs($owner)->patch(route('owner.booking-requests.reject', $rejected), ['rejection_reason' => 'Unavailable'])->assertSessionHasNoErrors();

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(1, $buyer->notifications()->count());
        $this->assertStringContainsString('cancelled', $owner->notifications()->firstOrFail()->data['message']);
        $this->assertStringContainsString('rejected', $buyer->notifications()->firstOrFail()->data['message']);
    }

    public function test_review_comment_length_is_validated(): void
    {
        $buyer = User::factory()->buyer()->create();
        $booking = $this->booking($this->bookableMachine(User::factory()->owner()->create()), $buyer);

        $this->actingAs($buyer)->post(route('buyer.booking-requests.review.store', $booking), [
            'rating' => 5, 'comment' => str_repeat('a', 2001),
        ])->assertSessionHasErrors('comment');

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_machine_submission_notifies_active_admins_only(): void
    {
        $owner = User::factory()->owner()->create();
        Company::factory()->create(['user_id' => $owner->id]);
        $admin = User::factory()->admin()->create();
        $blockedAdmin = User::factory()->admin()->blocked()->create();
        $buyer = User::factory()->buyer()->create();

        $this->actingAs($owner)->post(route('owner.machines.store'), [
            'name' => 'Test CNC',
            'machine_type' => 'CNC Turning',
            'description' => 'Manufacturing machine',
            'city' => 'Rajkot',
            'pincode' => '360004',
            'state' => 'Gujarat',
            'hourly_rate' => 500,
        ])->assertSessionHasNoErrors();

        $machine = Machine::firstOrFail();
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(0, $blockedAdmin->notifications()->count());
        $this->assertSame(0, $buyer->notifications()->count());
        $this->actingAs($admin)->get(route('admin.notifications'))->assertOk()
            ->assertSee('A machine listing is awaiting approval.')
            ->assertSee(route('admin.machine-approvals', ['machine' => $machine->id]));
    }
}
