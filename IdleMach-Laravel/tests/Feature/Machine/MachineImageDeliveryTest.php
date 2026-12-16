<?php

namespace Tests\Feature\Machine;

use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MachineImageDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private string $startupOutput;

    public function createApplication(): \Illuminate\Foundation\Application
    {
        // streamedContent() alone misses bytes emitted while loading routes.
        ob_start();
        try {
            return parent::createApplication();
        } finally {
            $this->startupOutput = ob_get_clean();
        }
    }

    public function test_bootstrap_and_authorized_stream_deliver_exact_stored_jpeg(): void
    {
        $this->assertSame('', $this->startupOutput, 'Startup output corrupts binary responses.');

        $root = storage_path('framework/testing/images-'.bin2hex(random_bytes(8)));
        config(['filesystems.disks.local.root' => $root]);
        Storage::forgetDisk(MachineImage::DISK);

        try {
            $owner = User::factory()->owner()->create();
            $company = Company::factory()->for($owner)->create();
            $machine = Machine::factory()->for($company)->pending()->create();
            $this->actingAs($owner)->post(route('owner.machines.images.store', $machine), [
                'images' => [UploadedFile::fake()->image('machine.jpg', 80, 60)],
            ])->assertRedirect(route('owner.machines.show', $machine))->assertSessionHasNoErrors();

            $image = $machine->images()->sole();
            $this->assertTrue($image->is_primary);
            $bytes = file_get_contents($root.'/'.$image->image_path);
            $url = $image->url();

            foreach ([$owner, User::factory()->admin()->create()] as $user) {
                $this->actingAs($user);
                $pages = $user->isAdmin()
                    ? [route('admin.machines', ['machine' => $machine->id]), route('admin.machine-approvals', ['machine' => $machine->id])]
                    : [route('owner.machines'), route('owner.machines.show', $machine)];

                foreach ($pages as $page) {
                    $this->get($page)->assertOk()->assertSee('src="'.$url.'"', false);
                }

                $body = $this->get($url)->assertOk()
                    ->assertHeader('Content-Type', 'image/jpeg')
                    ->assertHeader('Content-Length', (string) strlen($bytes))
                    ->streamedContent();

                $this->assertSame($bytes, $body);
                $this->assertInstanceOf(\GdImage::class, imagecreatefromstring($body));
            }
        } finally {
            File::deleteDirectory($root);
        }
    }
}
