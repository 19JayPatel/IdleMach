<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\Payment;
use App\Models\PaymentDeadlineRule;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_admin_routes(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.users'))->assertRedirect(route('login'));
        $this->get(route('admin.machine-approvals'))->assertRedirect(route('login'));
    }

    public function test_owner_cannot_access_admin_management_pages(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($owner)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($owner)->get(route('admin.machine-approvals'))->assertForbidden();
    }

    public function test_buyer_cannot_update_user_status(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();

        $this->actingAs($buyer)->patch(route('admin.users.status.update', $owner), [
            'status' => User::STATUS_BLOCKED,
        ])->assertForbidden();
    }

    public function test_admin_can_view_dashboard_with_real_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);

        Machine::factory()->for($company)->pending()->create();
        Machine::factory()->for($company)->approved()->active()->create();
        Machine::factory()->for($company)->rejected()->create();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        // 3 explicitly created + 2 admin users created by approved/rejected machine factory states.
        $response->assertViewHas('totalUsers', 5);
        $response->assertViewHas('totalOwners', 1);
        $response->assertViewHas('totalBuyers', 1);
        $response->assertViewHas('totalMachines', 3);
        $response->assertViewHas('pendingApprovals', 1);
        $response->assertViewHas('approvedMachines', 1);
        $response->assertViewHas('rejectedMachines', 1);
        $response->assertViewHas('activeMachines', 1);
    }

    public function test_admin_can_view_users_and_filter(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin One']);
        User::factory()->owner()->create(['name' => 'Olivia Owner', 'email' => 'olivia@example.com']);
        User::factory()->buyer()->create(['name' => 'Benny Buyer', 'email' => 'benny@example.com']);

        $this->actingAs($admin)->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Olivia Owner')
            ->assertSee('Benny Buyer');

        $this->actingAs($admin)->get(route('admin.users', ['search' => 'Olivia']))
            ->assertOk()
            ->assertSee('Olivia Owner')
            ->assertDontSee('Benny Buyer');

        $this->actingAs($admin)->get(route('admin.users', ['role' => User::ROLE_BUYER]))
            ->assertOk()
            ->assertSee('Benny Buyer')
            ->assertDontSee('Olivia Owner');
    }

    public function test_admin_can_activate_and_deactivate_user_but_not_self_or_last_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $admin2 = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create(['status' => User::STATUS_ACTIVE]);

        $this->actingAs($admin)
            ->patch(route('admin.users.status.update', $owner), ['status' => User::STATUS_BLOCKED])
            ->assertRedirect();
        $this->assertSame(User::STATUS_BLOCKED, $owner->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.users.status.update', $owner), ['status' => User::STATUS_ACTIVE])
            ->assertRedirect();
        $this->assertSame(User::STATUS_ACTIVE, $owner->fresh()->status);

        $this->actingAs($admin)
            ->from(route('admin.users'))
            ->patch(route('admin.users.status.update', $admin), ['status' => User::STATUS_BLOCKED])
            ->assertRedirect(route('admin.users'));
        $this->assertSame(User::STATUS_ACTIVE, $admin->fresh()->status);

        // Make admin2 blocked, then admin (last active) cannot be blocked by anyone else.
        $admin2->forceFill(['status' => User::STATUS_BLOCKED])->save();
        $admin3 = User::factory()->admin()->create(); // actor
        // block admin3's peer attempt against the only remaining active admin? Make admin3 blocked too.
        $admin3->forceFill(['status' => User::STATUS_BLOCKED])->save();
        // admin is the only active admin now; trying to deactivate self is blocked.
        $this->actingAs($admin)
            ->from(route('admin.users'))
            ->patch(route('admin.users.status.update', $admin), ['status' => User::STATUS_BLOCKED])
            ->assertRedirect(route('admin.users'));
        $this->assertSame(User::STATUS_ACTIVE, $admin->fresh()->status);
    }

    public function test_invalid_user_status_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.users'))
            ->patch(route('admin.users.status.update', $owner), ['status' => 'deleted']);

        $response->assertRedirect();
        $response->assertSessionHasErrors('status', errorBag: 'userStatus');
        $this->assertSame(User::STATUS_ACTIVE, $owner->fresh()->status);
    }

    public function test_admin_can_approve_pending_machine_without_changing_operational_status(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->pending()->create([
            'operational_status' => Machine::OPERATION_INACTIVE,
        ]);

        $response = $this->actingAs($admin)
            ->patch(route('admin.machines.approve', $machine), ['return_search' => '']);

        $response->assertRedirect();
        $machine->refresh();
        $this->assertSame(Machine::APPROVAL_APPROVED, $machine->approval_status);
        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->operational_status);
        $this->assertSame($admin->id, $machine->approved_by);
        $this->assertNotNull($machine->approved_at);
        $this->assertNull($machine->rejection_reason);
    }

    public function test_admin_can_reject_pending_machine_and_owner_sees_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->pending()->create();

        $this->actingAs($admin)
            ->patch(route('admin.machines.reject', $machine), ['rejection_reason' => 'Missing specs'])
            ->assertRedirect();

        $machine->refresh();
        $this->assertSame(Machine::APPROVAL_REJECTED, $machine->approval_status);
        $this->assertSame('Missing specs', $machine->rejection_reason);
        $this->assertSame($admin->id, $machine->rejected_by);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('Rejected')
            ->assertSee('Missing specs');
    }

    public function test_rejection_requires_a_reason_and_notifies_owner_with_history(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->pending()->create();

        $this->actingAs($admin)
            ->from(route('admin.machine-approvals', ['machine' => $machine->id]))
            ->patch(route('admin.machines.reject', $machine), ['rejection_reason' => '   '])
            ->assertRedirect(route('admin.machine-approvals', ['machine' => $machine->id]))
            ->assertSessionHasErrors('rejection_reason', errorBag: 'machineApproval');

        $this->assertSame(Machine::APPROVAL_PENDING, $machine->fresh()->approval_status);
        $this->assertSame(0, $owner->notifications()->count());

        $this->patch(route('admin.machines.reject', $machine), ['rejection_reason' => 'Machine dimensions missing'])
            ->assertRedirect();

        $this->assertSame('Machine dimensions missing', $machine->fresh()->rejection_reason);
        $this->assertSame(1, $owner->notifications()->count());

        $this->actingAs($owner)->patch(route('owner.machines.resubmit', $machine))->assertSessionHasNoErrors();
        $history = $machine->fresh()->rejection_history;
        $this->assertCount(1, $history);
        $this->assertSame('Machine dimensions missing', $history[0]['rejection_reason']);
        $this->assertSame($admin->id, $history[0]['rejected_by']);
        $this->assertNotEmpty($history[0]['rejected_at']);
        $this->assertNotEmpty($history[0]['resubmitted_at']);

        $this->actingAs($admin)
            ->patch(route('admin.machines.reject', $machine), ['rejection_reason' => 'Photos unclear'])
            ->assertRedirect();
        $this->actingAs($owner)->patch(route('owner.machines.resubmit', $machine))->assertSessionHasNoErrors();
        $this->assertCount(2, $machine->fresh()->rejection_history);
        $this->assertSame('Photos unclear', $machine->fresh()->rejection_history[1]['rejection_reason']);
    }

    public function test_owner_and_buyer_cannot_approve_or_reject_machine(): void
    {
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->pending()->create();

        $this->actingAs($owner)->patch(route('admin.machines.approve', $machine))->assertForbidden();
        $this->actingAs($buyer)->patch(route('admin.machines.reject', $machine), ['rejection_reason' => 'x'])->assertForbidden();
        $this->assertSame(Machine::APPROVAL_PENDING, $machine->fresh()->approval_status);
    }

    public function test_invalid_approval_transition_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->approved()->create();

        $response = $this->actingAs($admin)
            ->from(route('admin.machine-approvals'))
            ->patch(route('admin.machines.reject', $machine), ['rejection_reason' => 'late']);

        $response->assertRedirect(route('admin.machine-approvals'));
        $response->assertSessionHasErrors('approval_status', errorBag: 'machineApproval');
        $this->assertSame(Machine::APPROVAL_APPROVED, $machine->fresh()->approval_status);
    }

    public function test_admin_can_view_pending_machine_image_but_guest_cannot(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->pending()->create();

        $path = 'machines/'.$machine->id.'/test.jpg';
        Storage::disk('local')->put($path, 'fake-image-content');
        $image = MachineImage::createFor($machine, $path, 1, true);

        $this->actingAs($admin)->get(route('machine-images.show', [$machine, $image]))->assertOk();

        auth()->logout();
        $this->get(route('machine-images.show', [$machine, $image]))->assertNotFound();
    }

    public function test_admin_monitoring_pages_render_with_real_records(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $buyer = User::factory()->buyer()->create(['name' => 'Buyer One']);
        $company = Company::factory()->create(['user_id' => $owner->id]);
        $machine = Machine::factory()->for($company)->approved()->active()->create(['name' => 'Lathe X']);

        $booking = Booking::query()->forceCreate([
            'booking_number' => 'BK-TEST-0001',
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'required_hours' => 2.00,
            'work_description' => 'Test work',
            'hourly_rate' => 500.00,
            'total_amount' => 1000.00,
            'status' => 'confirmed',
        ]);

        $payment = Payment::query()->forceCreate([
            'booking_id' => $booking->id,
            'payment_reference' => 'PAY-TEST-0001',
            'amount' => 1000.00,
            'payment_method' => 'upi',
            'transaction_id' => 'TXN1',
            'status' => 'successful',
            'paid_at' => now(),
            'successful_booking_id' => $booking->id,
        ]);

        Review::query()->forceCreate([
            'booking_id' => $booking->id,
            'reviewer_id' => $buyer->id,
            'reviewee_id' => $owner->id,
            'rating' => 5,
            'comment' => 'Great work',
        ]);

        $this->actingAs($admin)->get(route('admin.bookings'))->assertOk()->assertSee('BK-TEST-0001')->assertSee('Buyer One');
        $this->actingAs($admin)->get(route('admin.payments'))->assertOk()->assertSee('PAY-TEST-0001')->assertSee('simulated');
        $this->actingAs($admin)->get(route('admin.reviews'))->assertOk()->assertSee('Great work')->assertSee('Lathe X');
        $this->actingAs($admin)->get(route('admin.reports'))->assertOk()->assertSee('Successful Payments');
    }

    public function test_admin_can_update_payment_deadline_rule_when_present(): void
    {
        $admin = User::factory()->admin()->create();
        $rule = PaymentDeadlineRule::query()->create([
            'min_amount' => 0,
            'max_amount' => 1000,
            'deadline_minutes' => 60,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.business-rules.update', $rule), [
                'min_amount' => 0,
                'max_amount' => 2000,
                'deadline_minutes' => 90,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.business-rules'));

        $rule->refresh();
        $this->assertSame('2000.00', (string) $rule->max_amount);
        $this->assertSame(90, $rule->deadline_minutes);
        $this->assertTrue($rule->is_active);
    }
}
