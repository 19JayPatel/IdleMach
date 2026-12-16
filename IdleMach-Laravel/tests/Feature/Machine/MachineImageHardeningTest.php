<?php

namespace Tests\Feature\Machine;

use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class MachineImageHardeningTest extends TestCase
{
    use CreatesUsersWithRoles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(MachineImage::DISK);
        Storage::fake(MachineImage::LEGACY_PUBLIC_DISK);
    }

    /**
     * @return array{0: User, 1: Company}
     */
    private function ownerWithCompany(): array
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER);
        $company = Company::factory()->for($owner)->create();

        return [$owner, $company];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function machineFor(Company $company, array $attributes = []): Machine
    {
        return Machine::factory()->for($company)->create($attributes);
    }

    private function gdImageBytes(string $format, int $width, int $height, bool $transparent = false): string
    {
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            throw new RuntimeException('Could not create a test image.');
        }

        if ($transparent) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $color = imagecolorallocatealpha($image, 0, 180, 0, 127);
        } else {
            $color = imagecolorallocate($image, 40, 100, 180);
        }

        imagefill($image, 0, 0, $color);

        $bufferLevel = ob_get_level();
        ob_start();

        $ok = match ($format) {
            'jpg' => imagejpeg($image, null, 90),
            'png' => imagepng($image),
            'webp' => imagewebp($image, null, 90),
            default => false,
        };
        $bytes = ob_get_clean();

        while (ob_get_level() > $bufferLevel) {
            ob_end_clean();
        }

        imagedestroy($image);

        if (! $ok || ! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('Could not encode the test image.');
        }

        return $bytes;
    }

    private function uploadedFile(string $name, string $bytes, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'idlemach-hardening-');

        if (! is_string($path)) {
            throw new RuntimeException('Could not create a temporary test file.');
        }

        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function attachStoredImage(
        Machine $machine,
        string $filename,
        string $bytes,
        bool $isPrimary = false,
        int $sortOrder = 1,
        string $disk = MachineImage::DISK,
    ): MachineImage {
        $path = MachineImage::directoryFor((int) $machine->id).'/'.$filename;
        Storage::disk($disk)->put($path, $bytes);

        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => $path,
            'is_primary' => $isPrimary,
            'sort_order' => $sortOrder,
        ])->save();

        return $image;
    }

    private function storedBytes(MachineImage $image, string $expectedMime): string
    {
        $bytes = Storage::disk(MachineImage::DISK)->get($image->image_path);
        $info = @getimagesizefromstring($bytes);

        $this->assertIsArray($info);
        $this->assertSame($expectedMime, $info['mime']);

        return $bytes;
    }

    /**
     * @return array<string, string>
     */
    private function validMachinePayload(): array
    {
        return [
            'name' => 'Hardening Test CNC',
            'machine_type' => 'CNC Turning',
            'brand' => 'Haas',
            'model' => 'ST-20',
            'description' => 'Machine used by hardening tests.',
            'address' => '12 Industrial Estate',
            'city' => 'Rajkot',
            'state' => 'Gujarat',
            'pincode' => '360004',
            'hourly_rate' => '850.50',
        ];
    }

    public function test_image_limits_are_centralised_at_4096_pixels_and_16_megapixels(): void
    {
        $this->assertSame(4096, MachineImage::MAX_WIDTH);
        $this->assertSame(4096, MachineImage::MAX_HEIGHT);
        $this->assertSame(4096 * 4096, MachineImage::MAX_PIXELS);
        $this->assertSame(5120, MachineImage::MAX_SIZE_KB);
        $this->assertSame(5, MachineImage::MAX_IMAGES);
        $this->assertStringContainsString('max_width=4096', MachineImage::dimensionsRule());
        $this->assertStringContainsString('max_height=4096', MachineImage::dimensionsRule());
        $this->assertStringNotContainsString('8000', MachineImage::dimensionsRule());
    }

    public function test_images_above_the_width_or_height_limit_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        foreach ([['jpg', 4097, 100], ['png', 100, 4097]] as [$format, $width, $height]) {
            $machine = $this->machineFor($company);
            $mime = $format === 'jpg' ? 'image/jpeg' : 'image/png';
            $file = $this->uploadedFile(
                'too-large.'.$format,
                $this->gdImageBytes($format, $width, $height),
                $mime
            );

            $this->actingAs($owner)
                ->post(route('owner.machines.images.store', $machine), ['images' => [$file]])
                ->assertSessionHasErrors('images.0');

            $this->assertSame(0, $machine->images()->count());
        }

        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_header_valid_but_truncated_images_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $original = $this->gdImageBytes('jpg', 120, 90);
        $truncated = substr($original, 0, (int) (strlen($original) * 0.7));

        // The header still reports a valid JPEG, but GD cannot decode the payload.
        $this->assertIsArray(@getimagesizefromstring($truncated));
        $this->assertFalse(@imagecreatefromstring($truncated));

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->uploadedFile('truncated.jpg', $truncated, 'image/jpeg')],
            ])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_appended_non_image_bytes_are_not_stored(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $payload = '<?php echo "appended-payload"; ?>';
        $withAppendedBytes = $this->gdImageBytes('jpg', 160, 120).$payload;

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->uploadedFile('polyglot.jpg', $withAppendedBytes, 'image/jpeg')],
            ])
            ->assertSessionHasNoErrors();

        $image = $machine->images()->sole();
        $stored = $this->storedBytes($image, 'image/jpeg');

        $this->assertStringNotContainsString($payload, $stored);
        $this->assertStringNotContainsString('appended-payload', $stored);
    }

    public function test_reencoded_jpeg_png_and_webp_images_remain_valid(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        foreach ([
            'jpg' => ['image/jpeg', 'jpg'],
            'png' => ['image/png', 'png'],
            'webp' => ['image/webp', 'webp'],
        ] as $format => [$mime, $extension]) {
            $machine = $this->machineFor($company);
            $original = $this->gdImageBytes($format, 160, 120);

            $this->actingAs($owner)
                ->post(route('owner.machines.images.store', $machine), [
                    'images' => [$this->uploadedFile('valid.'.$format, $original, $mime)],
                ])
                ->assertSessionHasNoErrors();

            $image = $machine->images()->sole();

            $this->assertStringEndsWith('.'.$extension, $image->image_path);
            $this->storedBytes($image, $mime);
        }
    }

    public function test_png_and_webp_transparency_survives_reencoding(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        foreach ([
            'png' => 'image/png',
            'webp' => 'image/webp',
        ] as $format => $mime) {
            $machine = $this->machineFor($company);
            $original = $this->gdImageBytes($format, 40, 40, true);

            $this->actingAs($owner)
                ->post(route('owner.machines.images.store', $machine), [
                    'images' => [$this->uploadedFile('transparent.'.$format, $original, $mime)],
                ])
                ->assertSessionHasNoErrors();

            $image = $machine->images()->sole();
            $stored = $this->storedBytes($image, $mime);
            $decoded = imagecreatefromstring($stored);

            $this->assertNotFalse($decoded);
            $this->assertSame(127, (imagecolorat($decoded, 0, 0) >> 24) & 0x7F);
            imagedestroy($decoded);
        }
    }

    public function test_exif_and_gps_metadata_are_not_retained(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $jpeg = $this->gdImageBytes('jpg', 160, 120);
        $payload = "Exif\0\0".'MM'.pack('n', 42).pack('N', 8).'GPSLatitudeTestMarker';
        $segment = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
        $withMetadata = substr($jpeg, 0, 2).$segment.substr($jpeg, 2);

        $this->assertStringContainsString('GPSLatitudeTestMarker', $withMetadata);

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->uploadedFile('metadata.jpg', $withMetadata, 'image/jpeg')],
            ])
            ->assertSessionHasNoErrors();

        $image = $machine->images()->sole();
        $stored = $this->storedBytes($image, 'image/jpeg');

        $this->assertStringNotContainsString('GPSLatitudeTestMarker', $stored);
        $this->assertStringNotContainsString("Exif\0\0", $stored);
    }

    public function test_image_url_is_relative_to_avoid_app_url_host_mismatch(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $image = $this->attachStoredImage($machine, 'relative.jpg', $this->gdImageBytes('jpg', 80, 60), true);

        $url = $image->url();

        $this->assertSame('/machine-images/'.$machine->id.'/'.$image->id, $url);
        $this->assertStringStartsWith('/', (string) $url);
        $this->assertStringNotContainsString('://', (string) $url);
    }

    public function test_private_images_are_served_only_to_authorized_requesters(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $image = $this->attachStoredImage(
            $machine,
            'private.jpg',
            $this->gdImageBytes('jpg', 80, 60),
            true
        );

        $url = route('machine-images.show', [$machine, $image]);

        // Guest access is checked before actingAs() so no owner session carries over.
        $this->get($url)->assertNotFound();

        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $this->actingAs($otherOwner)->get($url)->assertNotFound();

        $this->actingAs($this->createUserWithRole(User::ROLE_BUYER))->get($url)->assertNotFound();

        // Admin can inspect pending/rejected machine images securely (Phase 3).
        $this->actingAs($this->createUserWithRole(User::ROLE_ADMIN))
            ->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($owner)
            ->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_approved_machine_images_are_publicly_served_with_safe_headers(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $machine = $this->machineFor($company, [
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_INACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => now()->subDay(),
        ]);
        $image = $this->attachStoredImage(
            $machine,
            'approved.jpg',
            $this->gdImageBytes('jpg', 80, 60),
            true
        );

        // Public visibility is deliberately independent of operational bookability.
        $this->get(route('machine-images.show', [$machine, $image]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=3600, must-revalidate, private');
    }

    public function test_incorrect_parent_image_combination_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = $this->machineFor($company);
        $machineB = $this->machineFor($company);
        $imageA = $this->attachStoredImage($machineA, 'a.jpg', $this->gdImageBytes('jpg', 40, 30), true);

        $this->actingAs($owner)
            ->get(route('machine-images.show', [$machineB, $imageA]))
            ->assertNotFound();
    }

    public function test_missing_image_file_uses_placeholder_and_route_returns_not_found(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $image = $this->attachStoredImage($machine, 'missing.jpg', $this->gdImageBytes('jpg', 40, 30), true);

        Storage::disk(MachineImage::DISK)->delete($image->image_path);

        $this->assertNull($image->fresh()->url());

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('assets/images/machine-turning.svg', false);

        $this->assertDatabaseHas('machine_images', ['id' => $image->id]);

        $this->actingAs($owner)
            ->get(route('machine-images.show', [$machine, $image]))
            ->assertNotFound();
    }

    public function test_legacy_public_disk_images_can_still_be_served_without_being_moved(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $path = MachineImage::directoryFor((int) $machine->id).'/legacy.jpg';
        Storage::disk(MachineImage::LEGACY_PUBLIC_DISK)->put($path, $this->gdImageBytes('jpg', 40, 30));

        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => $path,
            'is_primary' => true,
            'sort_order' => 1,
        ])->save();

        $this->actingAs($owner)
            ->get(route('machine-images.show', [$machine, $image]))
            ->assertOk();

        Storage::disk(MachineImage::LEGACY_PUBLIC_DISK)->assertExists($path);
        Storage::disk(MachineImage::DISK)->assertMissing($path);
    }

    public function test_details_page_shows_actual_remaining_upload_slots(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $bytes = $this->gdImageBytes('jpg', 40, 30);

        for ($index = 1; $index <= 3; $index++) {
            $this->attachStoredImage($machine, 'slot-'.$index.'.jpg', $bytes, $index === 1, $index);
        }

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('You can upload 2 more images for this machine.', false)
            ->assertSee('data-image-max-files="2"', false);

        for ($index = 4; $index <= MachineImage::MAX_IMAGES; $index++) {
            $this->attachStoredImage($machine, 'slot-'.$index.'.jpg', $bytes, false, $index);
        }

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('This machine has reached the maximum of', false)
            ->assertDontSee('machine-image-upload-form', false);
    }

    public function test_ordinary_machine_update_rejects_image_uploads(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company, ['name' => 'Original Name']);

        $this->actingAs($owner)
            ->patch(route('owner.machines.update', $machine), [
                'name' => 'Changed Name',
                'images' => [$this->uploadedFile('unexpected.jpg', $this->gdImageBytes('jpg', 40, 30), 'image/jpeg')],
            ])
            ->assertSessionHasErrors('images');

        $this->assertSame('Original Name', $machine->fresh()->name);
        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());

        $this->actingAs($owner)
            ->patch(route('owner.machines.update', $machine), [
                'name' => 'Changed Name',
                'machine_type' => $machine->machine_type,
                'description' => $machine->description,
                'city' => $machine->city,
                'state' => $machine->state,
                'pincode' => $machine->pincode,
                'hourly_rate' => $machine->hourly_rate,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Changed Name', $machine->fresh()->name);
    }

    public function test_storage_write_failure_leaves_no_partial_records_and_preserves_existing_files(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);
        $existing = $this->attachStoredImage($machine, 'existing.jpg', $this->gdImageBytes('jpg', 40, 30), true);

        $manager = Storage::getFacadeRoot();
        $privateDisk = \Mockery::mock();
        $privateDisk->shouldReceive('put')->once()->andThrow(new RuntimeException('simulated write failure'));
        $publicDisk = \Mockery::mock();
        $publicDisk->shouldReceive('exists')->andReturn(false);

        try {
            Storage::shouldReceive('disk')->with(MachineImage::DISK)->andReturn($privateDisk);
            Storage::shouldReceive('disk')->with(MachineImage::LEGACY_PUBLIC_DISK)->andReturn($publicDisk);

            $this->actingAs($owner)
                ->post(route('owner.machines.images.store', $machine), [
                    'images' => [$this->uploadedFile('failed.jpg', $this->gdImageBytes('jpg', 40, 30), 'image/jpeg')],
                ])
                ->assertSessionHasErrors('images');
        } finally {
            Storage::swap($manager);
        }

        $this->assertSame(1, $machine->images()->count());
        $this->assertDatabaseHas('machine_images', ['id' => $existing->id]);
        Storage::disk(MachineImage::DISK)->assertExists($existing->image_path);
        $this->assertCount(1, Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_database_insertion_failure_after_file_creation_removes_the_new_file(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = $this->machineFor($company);

        DB::statement(
            "CREATE TRIGGER fail_machine_image_insert BEFORE INSERT ON machine_images "
            ."BEGIN SELECT RAISE(ABORT, 'forced image insert failure'); END;"
        );

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->uploadedFile('rollback.jpg', $this->gdImageBytes('jpg', 40, 30), 'image/jpeg')],
            ])
            ->assertStatus(500);

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_failed_machine_creation_with_images_leaves_no_machine_or_files(): void
    {
        [$owner] = $this->ownerWithCompany();

        DB::statement(
            "CREATE TRIGGER fail_machine_image_insert BEFORE INSERT ON machine_images "
            ."BEGIN SELECT RAISE(ABORT, 'forced image insert failure'); END;"
        );

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $this->validMachinePayload() + [
                'images' => [$this->uploadedFile('create.jpg', $this->gdImageBytes('jpg', 40, 30), 'image/jpeg')],
            ])
            ->assertStatus(500);

        $this->assertSame(0, Machine::count());
        $this->assertSame(0, MachineImage::count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }
}
