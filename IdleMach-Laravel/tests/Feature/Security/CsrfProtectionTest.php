<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\MachineSpecification;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(PreventRequestForgery::class, TestPreventRequestForgery::class);
    }

    protected function tearDown(): void
    {
        PreventRequestForgery::flushState();

        parent::tearDown();
    }

    public function test_login_store_rejects_missing_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('login.store'), [
            'email' => 'missing@example.com',
            'password' => 'password123!',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_login_store_rejects_invalid_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('login.store'), [
            'email' => 'invalid@example.com',
            'password' => 'password123!',
            '_token' => 'invalid-token',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_login_store_accepts_valid_csrf_token_and_reaches_normal_validation(): void
    {
        $this->startSession();

        $response = $this->post(route('login.store'), [
            'email' => 'not-an-email',
            'password' => 'password123!',
            '_token' => csrf_token(),
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertSessionHasErrors('email');
        $response->assertStatus(302);
    }

    public function test_register_store_rejects_missing_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('register.store'), $this->registrationPayload(), [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_register_store_rejects_invalid_csrf_token(): void
    {
        $this->startSession();

        $response = $this->post(route('register.store'), $this->registrationPayload([
            '_token' => 'invalid-token',
        ]), [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
    }

    public function test_register_store_accepts_valid_csrf_token_and_reaches_normal_behavior(): void
    {
        $this->startSession();

        $response = $this->post(route('register.store'), $this->registrationPayload([
            '_token' => csrf_token(),
        ]), [
            'Accept' => 'text/html',
        ]);

        $response->assertRedirect(route('buyer.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_logout_rejects_missing_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->startSession();

        $response = $this->post(route('logout'), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_rejects_invalid_csrf_token(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->startSession();

        $response = $this->post(route('logout'), [
            '_token' => 'invalid-token',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_accepts_valid_csrf_token_and_reaches_normal_behavior(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->startSession();

        $response = $this->post(route('logout'), [
            '_token' => csrf_token(),
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_machine_image_upload_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->post(route('owner.machines.images.store', $machine), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseMissing('machine_images', ['machine_id' => $machine->id]);
    }

    public function test_machine_image_delete_rejects_missing_csrf_token(): void
    {
        [$owner, $machine, $image] = $this->ownerWithMachine(withImage: true);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->delete(route('owner.machines.images.destroy', [$machine, $image]), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_images', ['id' => $image->id]);
    }

    public function test_primary_image_change_rejects_missing_csrf_token(): void
    {
        [$owner, $machine, $image] = $this->ownerWithMachine(withImage: true);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->patch(route('owner.machines.images.primary', [$machine, $image]), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertFalse($image->fresh()->is_primary);
    }

    public function test_specification_creation_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->post(route('owner.machines.specifications.store', $machine), [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseMissing('machine_specifications', ['machine_id' => $machine->id]);
    }

    public function test_specification_update_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $specification = $this->createSpecification($machine, [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4000 RPM',
        ]);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->patch(route('owner.machines.specifications.update', [$machine, $specification]), [
            'specification_name' => 'Spindle Speed',
            'specification_value' => '4500 RPM',
        ], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_specifications', [
            'id' => $specification->id,
            'specification_value' => '4000 RPM',
        ]);
    }

    public function test_specification_deletion_rejects_missing_csrf_token(): void
    {
        [$owner, $machine] = $this->ownerWithMachine();
        $specification = $this->createSpecification($machine);

        $this->actingAs($owner);
        $this->startSession();

        $response = $this->delete(route('owner.machines.specifications.destroy', [$machine, $specification]), [], [
            'Accept' => 'text/html',
        ]);

        $response->assertStatus(419);
        $this->assertDatabaseHas('machine_specifications', ['id' => $specification->id]);
    }

    /**
     * @return array{0: User, 1: Machine, 2: MachineImage|null}
     */
    private function ownerWithMachine(bool $withImage = false): array
    {
        $owner = User::factory()->create();
        $owner->forceFill([
            'role' => User::ROLE_OWNER,
            'status' => User::STATUS_ACTIVE,
        ])->save();

        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create();

        if (! $withImage) {
            return [$owner, $machine, null];
        }

        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => 'machines/'.$machine->id.'/csrf.jpg',
            'is_primary' => false,
            'sort_order' => 1,
        ])->save();

        return [$owner, $machine, $image];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSpecification(Machine $machine, array $overrides = []): MachineSpecification
    {
        $specification = $machine->specifications()->make();
        $specification->forceFill(array_merge([
            'specification_name' => 'Motor Power',
            'specification_value' => '15 kW',
            'unit' => 'kW',
            'sort_order' => 1,
        ], $overrides));
        $specification->save();

        return $specification;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registrationPayload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'CSRF Buyer',
            'email' => 'csrf.buyer@example.com',
            'phone' => '+91 98765 43210',
            'password' => 'Str0ng!Pass',
            'confirm_password' => 'Str0ng!Pass',
            'role' => User::ROLE_BUYER,
            'terms' => 'on',
        ], $overrides);
    }
}

class TestPreventRequestForgery extends PreventRequestForgery
{
    protected function runningUnitTests()
    {
        return false;
    }
}
