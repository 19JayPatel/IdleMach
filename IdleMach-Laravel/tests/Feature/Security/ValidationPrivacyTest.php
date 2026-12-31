<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class ValidationPrivacyTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    public function test_sensitive_inputs_are_excluded_from_validation_flash(): void
    {
        $this->post('/reset-password', ['token' => 'dummy', 'password' => 'weak'])->assertSessionHasErrors()
            ->assertSessionMissing('_old_input.token')->assertSessionMissing('_old_input.password');
        $this->actingAs(User::factory()->buyer()->create())->patch(route('buyer.password.update'), [
            'current_password' => 'wrong', 'new_password' => 'short', 'confirm_password' => 'different',
        ])->assertSessionHasErrors()->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.new_password')->assertSessionMissing('_old_input.confirm_password');
    }
}
