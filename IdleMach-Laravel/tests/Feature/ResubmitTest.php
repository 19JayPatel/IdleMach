<?php

namespace Tests\Feature;

use App\Models\Machine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class ResubmitTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    public function test_invalid_listing_cannot_be_resubmitted_or_seen_in_marketplace(): void
    {
        $machine = Machine::factory()->rejected()->create(['hourly_rate' => 0]);
        $this->get(route('machines.show', $machine))->assertNotFound();
        $this->actingAs($machine->company->user)->patch(route('owner.machines.resubmit', $machine), ['hourly_rate' => 100])
            ->assertSessionHasErrors('hourly_rate');
        $this->assertSame('rejected', $machine->refresh()->approval_status);
        $this->assertNull($machine->rejection_history);
    }

    public function test_only_owner_can_resubmit_once(): void
    {
        $machine = Machine::factory()->rejected()->create();
        $admin = User::factory()->admin()->create();
        $url = route('owner.machines.resubmit', $machine);
        $this->actingAs(User::factory()->owner()->create())->patch($url)->assertNotFound();
        $this->actingAs($machine->company->user)->get(route('owner.machines.show', $machine))->assertSee('Resubmit for Approval');
        $this->patch($url)->assertSessionHasNoErrors();
        $this->assertSame('pending', $machine->refresh()->approval_status);
        $this->assertCount(1, $machine->rejection_history);
        $this->patch($url)->assertSessionHasErrors('approval_status');
        $this->assertSame(1, $admin->notifications()->count());
    }
}
