<?php

namespace Tests\Feature\Machine;

use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_visibility_follows_approval_not_operating_or_login_status(): void
    {
        $approved = Machine::factory()->approved()->inactive()->create(['name' => 'Visible press']);
        $approved->company->user->forceFill(['status' => User::STATUS_BLOCKED])->save();
        $pending = Machine::factory()->pending()->create(['name' => 'Secret press', 'machine_type' => 'Hidden type']);
        $rejected = Machine::factory()->rejected()->create(['name' => 'Rejected press']);
        foreach (['/', '/machines', '/machines?keyword=press', '/buyer/explore-machines?keyword=press'] as $url) {
            if (str_starts_with($url, '/buyer')) {
                $this->actingAs(User::factory()->buyer()->create());
            }
            $this->get($url)->assertOk()->assertSee('Visible press')->assertSee('Inactive')
                ->assertDontSee('Secret press')->assertDontSee('Rejected press')->assertDontSee('Hidden type');
            foreach ([$pending->id, $rejected->id, 999] as $id) {
                $this->get("/machines/$id")->assertNotFound();
                $this->get("/machine-details?id=$id")->assertNotFound();
                if (auth()->check()) {
                    $this->get("/buyer/explore-machines/$id")->assertNotFound();
                }
            }
        }
        $this->get("/machines/$approved->id")->assertOk()->assertSee('cannot receive requests');
    }

    public function test_search_and_combined_filters(): void
    {
        $machine = Machine::factory()->approved()->create(['name' => 'Atlas press', 'machine_type' => 'Hydraulic', 'city' => 'Surat', 'hourly_rate' => 400, 'description' => 'Precision tooling']);
        $machine->specifications()->create(['specification_name' => 'Stroke', 'specification_value' => 'UniqueValue']);
        Machine::factory()->approved()->create(['name' => 'Other unit', 'machine_type' => 'Lathe', 'city' => 'Delhi', 'hourly_rate' => 600, 'description' => 'Turning']);
        foreach (['keyword' => ' Atl ', 'process' => 'Hydraulic', 'location' => 'Surat', 'min_rate' => 500, 'max_rate' => 450] as $field => $value) {
            $higher = $field === 'min_rate';
            $this->get(route('machines', [$field => $value]))->assertOk()->assertSee($higher ? 'Other unit' : 'Atlas press')->assertDontSee($higher ? 'Atlas press' : 'Other unit');
        }
        foreach (['Hydrau', 'Surat', 'UniqueValue', 'tooling', $machine->company->company_name] as $keyword) {
            $this->get(route('machines', compact('keyword')))->assertOk()->assertSee('Atlas press');
        }
        $this->actingAs(User::factory()->buyer()->create())->get('/buyer/explore-machines?keyword=Atlas&process=Hydraulic&location=Surat&min_rate=400&max_rate=400')
            ->assertOk()->assertSee('Atlas press')->assertDontSee('Other unit')->assertSee('value="Atlas"', false)->assertSee(route('buyer.explore-machines.show', $machine));
        $this->get('/machines?keyword=unfindable')->assertOk()->assertSee('No listings on this page');
        foreach (['sort=bad', 'process=unknown', 'location[]=x', 'keyword[]=x', 'min_rate=-1', 'min_rate=5&max_rate=4', 'max_rate=1.234', 'min_rate[]=1&max_rate=2', 'sort[]=bad'] as $invalid) {
            $this->get('/machines?'.$invalid)->assertUnprocessable()->assertDontSee('Atlas press');
        }

        // Invalid page parameters are normalized to page 1 instead of failing.
        foreach (['page[]=1', 'page=abc', 'page=0', 'page=-4', 'page=1.5'] as $badPage) {
            $this->get('/machines?'.$badPage)
                ->assertOk()
                ->assertSee('Atlas press')
                ->assertSee('Showing 1–2 of 2 listings');
        }
    }

    public function test_stable_sort_and_pagination(): void
    {
        foreach (range(1, 10) as $n) {
            Machine::factory()->approved()->create(['name' => sprintf('Unit-%02d', $n), 'hourly_rate' => $n, 'city' => 'Surat', 'created_at' => now()->subDays(11 - $n)]);
        }
        foreach (['', '?sort=newest', '?sort=rate-desc'] as $sort) {
            $this->get('/machines'.$sort)->assertOk()->assertSeeInOrder(['Unit-10', 'Unit-09'])->assertDontSee('Unit-01');
        }
        foreach (['name-asc', 'rate-asc'] as $sort) {
            $url = "/machines?keyword=Unit&location=Surat&sort=$sort";
            $this->get($url)->assertOk()->assertSeeInOrder(['Unit-01', 'Unit-02'])->assertDontSee('Unit-10')
                ->assertSee("keyword=Unit&location=Surat&sort=$sort&page=2")
                ->assertSee('Showing 1–6 of 10 listings');
            $this->get($url.'&page=2')->assertOk()
                ->assertSeeInOrder(['Unit-07', 'Unit-08', 'Unit-09', 'Unit-10'])
                ->assertDontSee('Unit-06')
                ->assertSee('Showing 7–10 of 10 listings');
            // Out-of-range pages clamp to the real last page with an accurate count.
            $this->get($url.'&page=20')->assertOk()->assertSee('Unit-10')->assertDontSee('Unit-06')
                ->assertSee('Showing 7–10 of 10 listings')
                ->assertSee("keyword=Unit&location=Surat&sort=$sort&page=1")
                ->assertDontSee('No listings on this page');
        }
        $this->get('/')->assertSee('Unit-08')->assertDontSee('Unit-07');
    }

    public function test_public_details_only_show_public_schedule_and_specification_fields(): void
    {
        $machine = Machine::factory()->approved()->active()->create(['description' => '<script>unsafe()</script>', 'brand' => null, 'model' => null]);
        $url = route('machines.show', $machine);
        $this->get($url)->assertOk()->assertSee('No photo available')->assertSee('No reviews yet')->assertSee('No weekly hours')->assertSee('No additional specifications')->assertSee(route('login'));
        $machine->specifications()->create(['specification_name' => 'Spindle', 'specification_value' => '123', 'unit' => 'rpm']);
        $machine->weeklySchedules()->create(['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '17:00', 'is_active' => true]);
        $machine->availabilityExceptions()->create(['exception_date' => today()->addDay(), 'exception_type' => 'closed', 'reason' => 'Private reason']);
        $machine->reservedPeriods()->create(['reserved_date' => today()->addDays(2), 'start_time' => '12:00', 'end_time' => '13:00', 'reason' => 'Private reason', 'status' => 'active']);
        $this->get('/machine-details?id='.$machine->id)->assertOk()->assertSee($machine->name)->assertSee($machine->company->company_name)
            ->assertSee('Spindle')->assertSee('123 rpm')->assertSee('Monday')->assertSee('08:00 AM')->assertSee('05:00 PM')->assertSee('Closed')->assertSee('Reserved 12:00 PM')
            ->assertDontSee('Private reason')->assertDontSee($machine->company->email)->assertDontSee($machine->company->user->email)
            ->assertSee($machine->description)->assertDontSee($machine->description, false);
        $buyerUrl = route('buyer.explore-machines.show', $machine);
        $this->get($buyerUrl)->assertRedirect(route('login'));
        foreach ([User::factory()->owner(), User::factory()->admin(), User::factory()->buyer()->blocked()] as $factory) {
            $this->actingAs($factory->create())->get($buyerUrl)->assertForbidden();
        }
        $this->actingAs(User::factory()->buyer()->create())->get($buyerUrl)->assertOk()->assertSee('Submit booking request')->assertSee('buyer-dashboard');
    }

    public function test_primary_gallery_and_private_delivery(): void
    {
        Storage::fake(MachineImage::DISK);
        $machine = Machine::factory()->approved()->create();
        foreach ([false, true] as $primary) {
            $path = MachineImage::storeUploadedFile($machine, UploadedFile::fake()->image('photo.jpg'));
            $urls[] = MachineImage::createFor($machine, $path, (int) $primary, $primary)->url();
        }
        $this->get('/machines')->assertSee($urls[1])->assertDontSee($urls[0])->assertDontSee($path);
        $this->get(route('machines.show', $machine))->assertSeeInOrder([$urls[1], $urls[0]])->assertDontSee($path);
        $this->get($urls[1])->assertOk();
        Storage::disk(MachineImage::DISK)->delete($path);
        $this->get('/machines')->assertSee($urls[0])->assertDontSee($urls[1]);
        $machine->forceFill(['approval_status' => 'pending'])->save();
        $this->get($urls[0])->assertNotFound();
    }

    public function test_only_completed_buyer_reviews_are_public(): void
    {
        $machine = Machine::factory()->approved()->create();
        $booking = $machine->bookings()->forceCreate(['buyer_id' => User::factory()->buyer()->create()->id, 'booking_number' => 'B-1', 'required_date' => today(), 'start_time' => '10:00', 'end_time' => '11:00', 'required_hours' => 1, 'hourly_rate' => 300, 'total_amount' => 300, 'work_description' => 'Confidential work', 'status' => 'confirmed']);
        $booking->review()->forceCreate(['reviewer_id' => $booking->buyer_id, 'reviewee_id' => $machine->company->user_id, 'rating' => 4, 'comment' => 'Accurate milling']);
        $url = route('machines.show', $machine);
        $this->get($url)->assertDontSee('Accurate milling');
        $booking->forceFill(['status' => 'completed'])->save();
        $this->get('/machines')->assertOk()->assertSee('4.0 / 5');
        $this->get($url)->assertOk()->assertSee('Accurate milling')->assertDontSee('Confidential work');
    }
}
