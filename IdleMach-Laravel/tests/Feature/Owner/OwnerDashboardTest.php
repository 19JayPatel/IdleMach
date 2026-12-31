<?php

namespace Tests\Feature\Owner;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\Payment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class OwnerDashboardTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Company}
     */
    private function ownerWithCompany(string $companyName = 'Shree Precision Works'): array
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create(['company_name' => $companyName]);

        return [$owner, $company];
    }

    private function bookingFor(
        Machine $machine,
        User $buyer,
        string $status,
        string $number,
        Carbon $at,
        array $extra = []
    ): Booking {
        return Booking::query()->forceCreate(array_merge([
            'booking_number' => $number,
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => $at->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '14:00:00',
            'required_hours' => 4,
            'work_description' => 'Database-backed dashboard test booking.',
            'hourly_rate' => 250,
            'total_amount' => 1000,
            'status' => $status,
            'created_at' => $at,
            'updated_at' => $at,
        ], $extra));
    }

    public function test_dashboard_is_owner_scoped_and_db_driven(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $now = now();

        $pendingMachine = Machine::factory()->for($company)->create([
            'name' => 'Dashboard Pending Press',
            'created_at' => $now->copy()->subDays(4),
        ]);
        $activeMachine = Machine::factory()->for($company)->create([
            'name' => 'Dashboard Active CNC',
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => $now->copy()->subDays(3),
            'created_at' => $now->copy()->subDays(3),
        ]);
        Machine::factory()->for($company)->create([
            'name' => 'Dashboard Rejected Lathe',
            'approval_status' => Machine::APPROVAL_REJECTED,
            'rejected_by' => $admin->id,
            'rejected_at' => $now->copy()->subDays(2),
            'rejection_reason' => 'Rejected in test setup.',
            'created_at' => $now->copy()->subDays(2),
        ]);

        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create(['company_name' => 'Other Company']);
        $otherMachine = Machine::factory()->for($otherCompany)->create([
            'name' => 'Other Owner Machine',
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => $now->copy()->subDays(2),
        ]);

        $pending = $this->bookingFor($activeMachine, $buyer, 'pending', 'BK-DASH-PENDING', $now->copy()->subMinutes(5));
        $accepted = $this->bookingFor($activeMachine, $buyer, 'accepted', 'BK-DASH-ACCEPTED', $now->copy()->subMinutes(4), [
            'accepted_at' => $now->copy()->subMinutes(4),
        ]);
        $ongoing = $this->bookingFor($activeMachine, $buyer, 'in_progress', 'BK-DASH-ONGOING', $now->copy()->subMinutes(3), [
            'accepted_at' => $now->copy()->subMinutes(5),
            'work_started_at' => $now->copy()->subMinutes(3),
        ]);
        $completedAt = $now->copy()->subMinute();
        $completed = $this->bookingFor($activeMachine, $buyer, 'completed', 'BK-DASH-COMPLETED', $now->copy()->subHours(2), [
            'accepted_at' => $now->copy()->subHours(2)->addMinutes(5),
            'work_started_at' => $now->copy()->subHours(2)->addMinutes(10),
            'work_completed_at' => $now->copy()->subMinutes(2),
            'completion_confirmed_at' => $completedAt,
        ]);
        $this->bookingFor($activeMachine, $buyer, 'rejected', 'BK-DASH-REJECTED', $now->copy()->subHours(3));

        $foreignBooking = $this->bookingFor($otherMachine, $buyer, 'pending', 'BK-DASH-FOREIGN', $now->copy()->subDay());

        Payment::query()->forceCreate([
            'booking_id' => $accepted->id,
            'payment_reference' => 'PAY-DASH-SUCCESS',
            'amount' => 1500,
            'payment_method' => 'demo',
            'status' => 'successful',
            'paid_at' => $now->copy()->subMinutes(2),
            'successful_booking_id' => $accepted->id,
        ]);
        Payment::query()->forceCreate([
            'booking_id' => $ongoing->id,
            'payment_reference' => 'PAY-DASH-FAILED',
            'amount' => 9000,
            'payment_method' => 'demo',
            'status' => 'failed',
        ]);

        Review::query()->forceCreate([
            'booking_id' => $accepted->id,
            'reviewer_id' => $buyer->id,
            'reviewee_id' => $owner->id,
            'rating' => 2,
            'comment' => 'Not a completed booking review.',
        ]);
        Review::query()->forceCreate([
            'booking_id' => $completed->id,
            'reviewer_id' => $buyer->id,
            'reviewee_id' => $owner->id,
            'rating' => 4,
            'comment' => 'Completed booking review.',
        ]);
        Review::query()->forceCreate([
            'booking_id' => $foreignBooking->id,
            'reviewer_id' => $buyer->id,
            'reviewee_id' => $otherOwner->id,
            'rating' => 1,
            'comment' => 'Another owner review.',
        ]);

        $response = $this->actingAs($owner)->get(route('owner.dashboard'));

        $response->assertOk()
            ->assertViewHas('totalMachines', 3)
            ->assertViewHas('pendingMachines', 1)
            ->assertViewHas('activeBookableMachines', 1)
            ->assertViewHas('pendingBookingRequests', 1)
            ->assertViewHas('acceptedBookings', 1)
            ->assertViewHas('confirmedBookings', 1)
            ->assertViewHas('ongoingWork', 1)
            ->assertViewHas('completedWork', 1)
            ->assertViewHas('awaitingBuyerConfirmation', 0)
            ->assertViewHas('reviewCount', 1)
            ->assertViewHas('averageRating', fn ($value): bool => (float) $value === 4.0)
            ->assertViewHas('scheduleAvailable', false)
            ->assertViewHas('recentActivities', function ($activities): bool {
                return $activities->count() === 5
                    && $activities->every(fn ($activity): bool => $activity['at'] instanceof Carbon
                        && filled($activity['text']));
            })
            ->assertSeeText('Shree Precision Works')
            ->assertSeeText('SP')
            ->assertSee('id="sidebar-owner-requests-badge">1</span>', false)
            ->assertSee('id="stat-owner-total-machines">3</p>', false)
            ->assertSee('id="stat-owner-active-machines">1</p>', false)
            ->assertSee('id="stat-owner-pending-requests">1</p>', false)
            ->assertSee('id="stat-owner-completed-bookings">1</p>', false)
            ->assertSeeText('Not available')
            ->assertSeeText('No scheduled hours for bookable machines this week.')
            ->assertSeeText('Accepted and confirmed (no payment required)')
            ->assertSeeText('4.0 / 5 average')
            ->assertSeeText('BK-DASH-COMPLETED')
            ->assertSeeText($completedAt->format('d M Y, h:i A'))
            ->assertDontSee('Other Owner Machine')
            ->assertDontSee('BK-DASH-FOREIGN')
            ->assertDontSee('BR-2041')
            ->assertDontSee('id="modal-owner-view-machine"', false)
            ->assertDontSee('1,84,600')
            ->assertDontSee('illustrative demo data');

        $this->assertNotSame($pending->company_id, $otherCompany->id);
    }

    public function test_owner_without_company_gets_safe_zero_state_and_identity_fallback(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $owner->forceFill(['name' => 'Fallback Owner'])->save();

        $this->actingAs($owner)->get(route('owner.dashboard'))
            ->assertOk()
            ->assertViewHas('totalMachines', 0)
            ->assertViewHas('pendingBookingRequests', 0)
            ->assertViewHas('reviewCount', 0)
            ->assertViewHas('recentActivities', fn ($activities): bool => $activities->isEmpty())
            ->assertSeeText('Fallback Owner')
            ->assertSeeText('FO')
            ->assertSeeText('No recent activity available.')
            ->assertSeeText('Only completed booking reviews count.')
            ->assertSeeText('Not available');
    }

    public function test_dashboard_remains_restricted_to_authenticated_owners(): void
    {
        $this->get(route('owner.dashboard'))->assertRedirect(route('login'));

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $this->actingAs($this->createUserWithRole($role))
                ->get(route('owner.dashboard'))
                ->assertForbidden();
        }
    }
}
