<?php

namespace Tests\Feature\Buyer;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class BookingRequestsPaginationUiTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    private function buyer(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_BUYER,
            'status' => 'active',
        ]);
    }

    private function machine(): Machine
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_OWNER,
            'status' => 'active',
        ]);
        $company = Company::factory()->create([
            'user_id' => $owner->id,
            'company_name' => 'Rajkot Precision Manufacturing And Engineering Works Private Limited',
            'city' => 'Rajkot',
        ]);

        return Machine::factory()->create([
            'company_id' => $company->id,
            'name' => 'Very Long Precision CNC Turning Center With Automated Tool Changer And Extended Bed',
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'hourly_rate' => 500.00,
        ]);
    }

    private function booking(User $buyer, Machine $machine, string $number, array $overrides = []): Booking
    {
        $booking = new Booking();
        $booking->machine_id = $machine->id;
        $booking->buyer_id = $buyer->id;
        $booking->booking_number = $number;
        $booking->required_date = '2026-12-21';
        $booking->start_time = '09:00:00';
        $booking->end_time = '11:00:00';
        $booking->required_hours = 2;
        $booking->work_description = 'UI regression booking.';
        $booking->hourly_rate = 500;
        $booking->total_amount = 1000;
        $booking->status = Booking::STATUS_PENDING;
        $booking->created_at = now()->subMinutes(100);
        foreach ($overrides as $key => $value) {
            $booking->{$key} = $value;
        }
        $booking->save();

        return $booking;
    }

    private function visibleText(string $html): string
    {
        return preg_replace('/\s+/', ' ', trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'))) ?? '';
    }

    public function test_first_page_uses_bootstrap_pagination_with_expected_range(): void
    {
        $buyer = $this->buyer();
        $machine = $this->machine();
        for ($i = 1; $i <= 11; $i++) {
            $this->booking($buyer, $machine, sprintf('BK-UI-%02d', $i), [
                'created_at' => now()->subMinutes(100 - $i),
            ]);
        }

        $response = $this->actingAs($buyer)->get(route('buyer.booking-requests'));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringContainsString('class="pagination"', $body);
        $this->assertStringNotContainsString('w-5 h-5', $body);
        $this->assertStringNotContainsString('sm:hidden', $body);
        $this->assertStringContainsString('Showing 1 to 10 of 11 results', $this->visibleText($body));
        $this->assertStringContainsString('page-item disabled', $body);
        $this->assertStringContainsString('aria-current="page"', $body);
    }

    public function test_last_page_shows_final_record_and_disables_next(): void
    {
        $buyer = $this->buyer();
        $machine = $this->machine();
        for ($i = 1; $i <= 11; $i++) {
            $this->booking($buyer, $machine, sprintf('BK-UI-%02d', $i), [
                'created_at' => now()->subMinutes(100 - $i),
            ]);
        }

        $response = $this->actingAs($buyer)->get(route('buyer.booking-requests', ['page' => 2]));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringContainsString('BK-UI-01', $body);
        $this->assertStringNotContainsString('BK-UI-02', $body);
        $this->assertStringContainsString('Showing 11 to 11 of 11 results', $this->visibleText($body));
        $this->assertStringContainsString('aria-label="Next &raquo;"', $body);
        $this->assertStringContainsString('page-item disabled', $body);
        $this->assertStringContainsString('&rsaquo;', $body);
        $this->assertStringContainsString('rel="prev"', $body);
    }

    public function test_pagination_is_scoped_to_authenticated_buyer_and_preserves_query_string(): void
    {
        $buyer = $this->buyer();
        $other = $this->buyer();
        $machine = $this->machine();

        for ($i = 1; $i <= 11; $i++) {
            $this->booking($buyer, $machine, sprintf('BK-UI-%02d', $i), [
                'created_at' => now()->subMinutes(100 - $i),
            ]);
        }
        $this->booking($other, $machine, 'BK-OTHER-01');
        $this->booking($other, $machine, 'BK-OTHER-02');

        $first = $this->actingAs($buyer)->get(route('buyer.booking-requests', ['view' => 'compact']));
        $first->assertOk();
        $first->assertDontSee('BK-OTHER-01');
        $first->assertDontSee('BK-OTHER-02');
        $first->assertSee('view=compact', false);

        $last = $this->actingAs($buyer)->get(route('buyer.booking-requests', ['page' => 2, 'view' => 'compact']));
        $last->assertOk();
        $last->assertSee('BK-UI-01');
        $last->assertDontSee('BK-OTHER-01');
        $last->assertDontSee('BK-OTHER-02');
        $last->assertSee('view=compact', false);
    }

    public function test_summary_hides_empty_payment_card_without_misrepresenting_legacy_records(): void
    {
        $buyer = $this->buyer();
        $machine = $this->machine();

        $this->booking($buyer, $machine, 'BK-SUM-01', ['status' => Booking::STATUS_PAYMENT_PENDING]);
        $this->booking($buyer, $machine, 'BK-SUM-02', ['status' => Booking::STATUS_ACCEPTED]);
        $this->booking($buyer, $machine, 'BK-SUM-03', ['status' => Booking::STATUS_CONFIRMED]);
        $this->booking($buyer, $machine, 'BK-SUM-04', ['status' => Booking::STATUS_IN_PROGRESS]);
        $this->booking($buyer, $machine, 'BK-SUM-05', [
            'status' => Booking::STATUS_IN_PROGRESS,
            'work_completed_at' => now(),
        ]);
        $this->booking($buyer, $machine, 'BK-SUM-06', ['status' => Booking::STATUS_COMPLETED]);
        $this->booking($buyer, $machine, 'BK-SUM-07', ['status' => Booking::STATUS_REJECTED]);
        $this->booking($buyer, $machine, 'BK-SUM-08', ['status' => Booking::STATUS_CANCELLED]);

        $response = $this->actingAs($buyer)->get(route('buyer.booking-requests'));

        $response->assertOk();
        $body = $response->getContent();
        $this->assertStringNotContainsString('aria-label="Payment Pending (legacy) count"', $body);
        $this->assertMatchesRegularExpression('/Confirmed \(incl\. legacy\).*?<strong>2<\/strong>/s', $body);
        $this->assertMatchesRegularExpression('/In progress.*?<strong>1<\/strong>/s', $body);
        $this->assertMatchesRegularExpression('/Awaiting Buyer Confirmation.*?<strong>1<\/strong>/s', $body);
        $this->assertStringContainsString('Payment Pending (legacy)', $body);
    }

    public function test_booking_footer_describes_binding_pending_requests(): void
    {
        $buyer = $this->buyer();
        $machine = $this->machine();
        $this->booking($buyer, $machine, 'BK-TEXT-01');

        $response = $this->actingAs($buyer)->get(route('buyer.booking-requests'));

        $response->assertOk();
        $response->assertSee('Pending booking requests reserve the requested time slot until the owner accepts or rejects the request, or the buyer cancels it. Accepted requests are confirmed immediately without online payment.');
        $response->assertDontSee('Submitting a request does not reserve work until the owner accepts it.');
    }
}
