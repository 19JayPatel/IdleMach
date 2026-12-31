<?php

namespace Tests\Feature;

use App\Models\Enquiry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\GuardsMysqlSafety;
use Tests\TestCase;

class EnquiryTest extends TestCase
{
    use GuardsMysqlSafety;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->guardMysqlSafetyBeforeRefreshingDatabase();
    }

    public function test_inbox_and_retry(): void
    {
        $admin = User::factory()->admin()->create();
        $this->get('/contact')->assertOk()->assertSee('Sending');
        $data = ['submission' => Str::uuid()->toString(), 'name' => 'Jay', 'email' => 'jay@example.org', 'subject' => 'Mill', 'message' => '<script>test</script>'];
        foreach ([1, 2] as $attempt) {
            $this->post('/contact', $data)->assertSessionHas('sent');
        }
        $item = Enquiry::sole();
        $this->assertSame(1, $admin->notifications()->count());
        $url = '/admin/enquiries/'.$item->id;
        $this->actingAs(User::factory()->buyer()->create())->patch($url, ['status' => 'resolved'])->assertForbidden();
        $this->actingAs($admin)->get('/admin/enquiries?q=Mill&status=pending')->assertOk()->assertSee('1 unread')->assertSee('Mill');
        $this->get($url)->assertOk()->assertSee($data['message']);
        $this->patch($url, ['status' => 'resolved'])->assertRedirect();
        $this->get('/admin/enquiries?status=pending')->assertSee('No enquiries found');
    }

    public function test_enquiry_pagination_and_admin_permissions(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            Enquiry::create(['submission' => (string) Str::uuid(), 'name' => 'Jay', 'email' => 'jay@example.com', 'subject' => 'Machine '.$i, 'message' => 'Request']);
        }
        $url = route('admin.enquiries.show', Enquiry::oldest('id')->firstOrFail());
        $this->actingAs(User::factory()->owner()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/admin/enquiries?q=Machine&page=2')->assertOk()->assertSee('Machine 1')->assertDontSee('Machine 16');
        $this->patch($url, ['status' => 'read'])->assertRedirect();
        $this->get('/admin/enquiries?status=read')->assertSee('15 unread')->assertSee('Machine 1');
    }

    public function test_validation_and_throttle(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/contact', ['website' => 'spam'])->assertSessionHasErrors(['website', 'email', 'message']);
        }
        $this->post('/contact')->assertTooManyRequests();
        $this->assertDatabaseCount('enquiries', 0);
    }
}
