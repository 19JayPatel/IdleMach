<?php

namespace Tests\Feature\Buyer;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class BuyerDashboardTest extends TestCase
{
    use CreatesUsersWithRoles;
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    /**
     * @return array{0: User, 1: Machine}
     */
    private function buyerAndMachine(): array
    {
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
        ]);

        return [$buyer, $machine];
    }

    private function bookingFor(
        User $buyer,
        Machine $machine,
        string $number,
        string $status,
        array $extra = []
    ): Booking {
        return Booking::query()->forceCreate(array_merge([
            'booking_number' => $number,
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2.00,
            'work_description' => 'Buyer dashboard regression booking.',
            'hourly_rate' => 500.00,
            'total_amount' => 1000.00,
            'status' => $status,
        ], $extra));
    }

    public function test_dashboard_counts_are_buyer_scoped_and_payment_free(): void
    {
        [$buyer, $machine] = $this->buyerAndMachine();
        $otherBuyer = $this->createUserWithRole(User::ROLE_BUYER);

        $this->bookingFor($buyer, $machine, 'BK-BUY-PENDING', Booking::STATUS_PENDING);
        $this->bookingFor($buyer, $machine, 'BK-BUY-CONFIRMED', Booking::STATUS_CONFIRMED, [
            'accepted_at' => now()->subDay(),
        ]);
        // Legacy accepted rows are grouped with confirmed rows for label compatibility.
        $this->bookingFor($buyer, $machine, 'BK-BUY-LEGACY', Booking::STATUS_ACCEPTED, [
            'accepted_at' => now()->subDays(2),
        ]);
        $this->bookingFor($buyer, $machine, 'BK-BUY-ACTIVE', Booking::STATUS_IN_PROGRESS, [
            'accepted_at' => now()->subDay(),
            'work_started_at' => now()->subHours(2),
        ]);
        $this->bookingFor($buyer, $machine, 'BK-BUY-AWAITING', Booking::STATUS_IN_PROGRESS, [
            'accepted_at' => now()->subDay(),
            'work_started_at' => now()->subHours(3),
            'work_completed_at' => now()->subHour(),
        ]);
        $this->bookingFor($buyer, $machine, 'BK-BUY-COMPLETED', Booking::STATUS_COMPLETED, [
            'work_started_at' => now()->subDay(),
            'work_completed_at' => now()->subHours(3),
            'completion_confirmed_at' => now()->subHours(2),
        ]);
        $this->bookingFor($buyer, $machine, 'BK-BUY-REJECTED', Booking::STATUS_REJECTED);
        $this->bookingFor($buyer, $machine, 'BK-BUY-CANCELLED', Booking::STATUS_CANCELLED);
        $foreign = $this->bookingFor($otherBuyer, $machine, 'BK-BUY-FOREIGN', Booking::STATUS_PENDING);

        $response = $this->actingAs($buyer)->get(route('buyer.dashboard'));

        $response->assertOk()
            ->assertViewHas('totalBookings', 8)
            ->assertViewHas('pendingCount', 1)
            ->assertViewHas('confirmedCount', 2)
            ->assertViewHas('inProgressCount', 1)
            ->assertViewHas('awaitingConfirmationCount', 1)
            ->assertViewHas('completedCount', 1)
            ->assertViewHas('rejectedCount', 1)
            ->assertViewHas('cancelledCount', 1)
            ->assertSeeText('BK-BUY-AWAITING')
            ->assertSeeText('Owner marked work finished')
            ->assertSeeText('Counts reflect your real booking records.')
            ->assertDontSee('BK-BUY-FOREIGN');

        $this->assertNotSame($buyer->getKey(), $foreign->buyer_id);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_dashboard_shows_safe_zero_state_without_bookings(): void
    {
        [$buyer] = $this->buyerAndMachine();

        $this->actingAs($buyer)->get(route('buyer.dashboard'))
            ->assertOk()
            ->assertViewHas('totalBookings', 0)
            ->assertViewHas('pendingCount', 0)
            ->assertViewHas('confirmedCount', 0)
            ->assertViewHas('inProgressCount', 0)
            ->assertViewHas('awaitingConfirmationCount', 0)
            ->assertViewHas('completedCount', 0)
            ->assertViewHas('recentBookings', fn ($bookings): bool => $bookings->isEmpty())
            ->assertSeeText('No bookings yet');
    }
}
