<?php

namespace Tests\Feature\Machine;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class MachineImageManagementTest extends TestCase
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

    private function imageFile(string $name = 'machine.jpg', int $width = 320, int $height = 240): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validMachinePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Image Test CNC',
            'machine_type' => 'CNC Turning',
            'brand' => 'Haas',
            'model' => 'ST-20',
            'description' => 'A machine used to test image uploads.',
            'address' => '12 Industrial Estate',
            'city' => 'Rajkot',
            'state' => 'Gujarat',
            'pincode' => '360004',
            'hourly_rate' => '850.50',
        ], $overrides);
    }

    private function attachImage(
        Machine $machine,
        string $filename = 'existing.jpg',
        bool $isPrimary = false,
        int $sortOrder = 1,
    ): MachineImage {
        $path = MachineImage::directoryFor((int) $machine->id).'/'.$filename;
        Storage::disk(MachineImage::DISK)->put($path, 'existing-image-content');

        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => $path,
            'is_primary' => $isPrimary,
            'sort_order' => $sortOrder,
        ])->save();

        return $image;
    }

    /**
     * @return list<UploadedFile>
     */
    private function imageFiles(int $count, string $extension = 'jpg'): array
    {
        $files = [];

        for ($index = 1; $index <= $count; $index++) {
            $files[] = $this->imageFile('machine-'.$index.'.'.$extension);
        }

        return $files;
    }

    private function createBookingFor(Machine $machine, User $buyer): Booking
    {
        $booking = new Booking;

        $booking->forceFill([
            'booking_number' => 'BK-IMG-'.$machine->id,
            'machine_id' => $machine->id,
            'buyer_id' => $buyer->id,
            'required_date' => now()->addDay()->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '14:00:00',
            'required_hours' => 4,
            'work_description' => 'Protected booking used to test image cleanup.',
            'material' => 'Mild Steel',
            'quantity' => 10,
            'special_requirements' => null,
            'hourly_rate' => 850.50,
            'total_amount' => 3402,
            'status' => 'pending',
        ])->save();

        return $booking;
    }

    public function test_owner_can_upload_a_valid_image(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile()],
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_image_status', 'Machine images uploaded successfully.')
            ->assertSessionHasNoErrors();

        $image = $machine->images()->sole();

        $this->assertSame($machine->id, $image->machine_id);
        $this->assertSame(1, $image->sort_order);
        $this->assertTrue($image->is_primary);
        $this->assertStringStartsWith('machines/'.$machine->id.'/', $image->image_path);
        $this->assertStringEndsWith('.jpg', $image->image_path);
        Storage::disk(MachineImage::DISK)->assertExists($image->image_path);
    }

    public function test_owner_can_upload_multiple_images_and_only_the_first_is_primary(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [
                    $this->imageFile('first.jpg'),
                    $this->imageFile('second.png'),
                ],
            ])
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasNoErrors();

        $images = $machine->images()->ordered()->get();

        $this->assertCount(2, $images);
        $this->assertTrue($images[0]->is_primary);
        $this->assertFalse($images[1]->is_primary);
        $this->assertSame([1, 2], [$images[0]->sort_order, $images[1]->sort_order]);

        foreach ($images as $image) {
            Storage::disk(MachineImage::DISK)->assertExists($image->image_path);
        }
    }

    public function test_upload_uses_a_generated_filename_and_content_extension(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('original-photo.png')],
            ])
            ->assertSessionHasNoErrors();

        $path = $machine->images()->sole()->image_path;

        $this->assertStringEndsWith('.png', $path);
        $this->assertStringNotContainsString('original-photo', $path);
        $this->assertMatchesRegularExpression(
            '#^machines/'.$machine->id.'/[0-9a-f-]{36}\.png$#',
            $path
        );
    }

    public function test_client_provided_image_fields_cannot_change_ownership_or_storage(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile()],
                'machine_id' => $otherCompany->id,
                'company_id' => $otherCompany->id,
                'owner_id' => $otherOwner->id,
                'image_path' => 'machines/'.$otherCompany->id.'/hacked.jpg',
                'is_primary' => false,
                'sort_order' => 999,
            ])
            ->assertSessionHasNoErrors();

        $image = $machine->images()->sole();

        $this->assertSame($machine->id, $image->machine_id);
        $this->assertSame(1, $image->sort_order);
        $this->assertTrue($image->is_primary);
        $this->assertStringStartsWith('machines/'.$machine->id.'/', $image->image_path);
        $this->assertNotSame('machines/'.$otherCompany->id.'/hacked.jpg', $image->image_path);
    }

    public function test_machine_creation_without_images_continues_to_work(): void
    {
        [$owner] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $this->validMachinePayload())
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasNoErrors();

        $machine = Machine::where('name', 'Image Test CNC')->sole();

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame(Machine::APPROVAL_PENDING, $machine->approval_status);
        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->operational_status);
    }

    public function test_owner_can_create_a_machine_with_optional_images(): void
    {
        [$owner, $company] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $this->validMachinePayload([
                'images' => [
                    $this->imageFile('create-one.jpg'),
                    $this->imageFile('create-two.webp'),
                ],
            ]))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasNoErrors();

        $machine = Machine::where('name', 'Image Test CNC')->sole();

        $this->assertSame($company->id, $machine->company_id);
        $this->assertSame(Machine::APPROVAL_PENDING, $machine->approval_status);
        $this->assertSame(Machine::OPERATION_INACTIVE, $machine->operational_status);
        $this->assertStringStartsWith('MCH-', $machine->machine_code);

        $images = $machine->images()->ordered()->get();

        $this->assertCount(2, $images);
        $this->assertTrue($images[0]->is_primary);
        $this->assertFalse($images[1]->is_primary);
        $this->assertSame([1, 2], [$images[0]->sort_order, $images[1]->sort_order]);

        foreach ($images as $image) {
            $this->assertSame($machine->id, $image->machine_id);
            Storage::disk(MachineImage::DISK)->assertExists($image->image_path);
        }
    }

    public function test_machine_creation_with_an_invalid_image_does_not_create_the_machine(): void
    {
        [$owner] = $this->ownerWithCompany();

        $this->actingAs($owner)
            ->post(route('owner.machines.store'), $this->validMachinePayload([
                'images' => [$this->imageFile('unsupported.gif')],
            ]))
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, Machine::count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_unsupported_image_formats_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('unsupported.gif')],
            ])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_svg_files_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $svg = UploadedFile::fake()->createWithContent(
            'vector.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$svg],
            ])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, $machine->images()->count());
    }

    public function test_files_with_fake_image_extensions_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $path = tempnam(sys_get_temp_dir(), 'idlemach-fake-');
        file_put_contents($path, '<?php echo "not an image"; ?>');

        $fakeImage = new UploadedFile($path, 'fake.jpg', 'image/jpeg', null, true);

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$fakeImage],
            ])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_oversized_images_are_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $oversized = $this->imageFile('oversized.jpg')
            ->size(MachineImage::MAX_SIZE_KB + 1);

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$oversized],
            ])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, $machine->images()->count());
    }

    public function test_malformed_image_input_is_rejected(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => 'not-an-array',
            ])
            ->assertSessionHasErrors('images');

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => ['not-a-file'],
            ])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_maximum_image_count_is_enforced_for_a_single_upload(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => $this->imageFiles(MachineImage::MAX_IMAGES + 1),
            ])
            ->assertSessionHasErrors('images');

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_existing_images_are_included_in_maximum_count_validation(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        for ($index = 1; $index <= MachineImage::MAX_IMAGES - 1; $index++) {
            $this->attachImage(
                $machine,
                'existing-'.$index.'.jpg',
                $index === 1,
                $index
            );
        }

        $filesBefore = Storage::disk(MachineImage::DISK)->allFiles();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [
                    $this->imageFile('extra-one.jpg'),
                    $this->imageFile('extra-two.jpg'),
                ],
            ])
            ->assertSessionHasErrors('images');

        $this->assertSame(MachineImage::MAX_IMAGES - 1, $machine->images()->count());
        $this->assertSame($filesBefore, Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_failed_upload_does_not_delete_existing_images_or_files(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('keep-me.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $existing = $machine->images()->sole();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => $this->imageFiles(MachineImage::MAX_IMAGES),
            ])
            ->assertSessionHasErrors('images');

        $this->assertSame(1, $machine->images()->count());
        $this->assertDatabaseHas('machine_images', ['id' => $existing->id]);
        Storage::disk(MachineImage::DISK)->assertExists($existing->image_path);
    }

    public function test_failed_multi_image_upload_leaves_no_partial_records_or_files(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [
                    $this->imageFile('valid.jpg'),
                    $this->imageFile('invalid.gif'),
                ],
            ])
            ->assertSessionHasErrors('images.1');

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_guests_cannot_manage_machine_images(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $image = $this->attachImage($machine, 'guest.jpg', true);

        $this->post(route('owner.machines.images.store', $machine), [
            'images' => [$this->imageFile()],
        ])->assertRedirect(route('login'));

        $this->patch(route('owner.machines.images.primary', [$machine, $image]))
            ->assertRedirect(route('login'));

        $this->delete(route('owner.machines.images.destroy', [$machine, $image]))
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('machine_images', ['id' => $image->id]);
    }

    public function test_buyers_and_admins_cannot_manage_machine_images(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $image = $this->attachImage($machine, 'protected.jpg', true);

        foreach ([User::ROLE_BUYER, User::ROLE_ADMIN] as $role) {
            $this->actingAs($this->createUserWithRole($role));

            $this->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile()],
            ])->assertForbidden();

            $this->patch(route('owner.machines.images.primary', [$machine, $image]))
                ->assertForbidden();

            $this->delete(route('owner.machines.images.destroy', [$machine, $image]))
                ->assertForbidden();
        }

        $this->assertSame(1, $machine->images()->count());
        Storage::disk(MachineImage::DISK)->assertExists($image->image_path);
    }

    public function test_blocked_owners_cannot_manage_machine_images(): void
    {
        $owner = $this->createUserWithRole(User::ROLE_OWNER, User::STATUS_BLOCKED);
        $company = Company::factory()->for($owner)->create();
        $machine = Machine::factory()->for($company)->create();
        $image = $this->attachImage($machine, 'blocked.jpg', true);

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile()],
            ])->assertForbidden();

        $this->patch(route('owner.machines.images.primary', [$machine, $image]))
            ->assertForbidden();

        $this->delete(route('owner.machines.images.destroy', [$machine, $image]))
            ->assertForbidden();

        $this->assertSame(1, $machine->images()->count());
    }

    public function test_owner_cannot_upload_to_another_owners_machine(): void
    {
        [$owner] = $this->ownerWithCompany();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $otherMachine), [
                'images' => [$this->imageFile()],
            ])
            ->assertNotFound();

        $this->assertSame(0, $otherMachine->images()->count());
        $this->assertSame([], Storage::disk(MachineImage::DISK)->allFiles());
    }

    public function test_owner_cannot_delete_or_promote_another_owners_image(): void
    {
        [$owner] = $this->ownerWithCompany();
        $otherOwner = $this->createUserWithRole(User::ROLE_OWNER);
        $otherCompany = Company::factory()->for($otherOwner)->create();
        $otherMachine = Machine::factory()->for($otherCompany)->create();
        $otherImage = $this->attachImage($otherMachine, 'other.jpg', true);

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$otherMachine, $otherImage]))
            ->assertNotFound();

        $this->patch(route('owner.machines.images.primary', [$otherMachine, $otherImage]))
            ->assertNotFound();

        $this->assertDatabaseHas('machine_images', [
            'id' => $otherImage->id,
            'is_primary' => true,
        ]);
        Storage::disk(MachineImage::DISK)->assertExists($otherImage->image_path);
    }

    public function test_image_from_another_machine_cannot_be_managed_through_an_incorrect_parent_url(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineA = Machine::factory()->for($company)->create();
        $machineB = Machine::factory()->for($company)->create();
        $imageB = $this->attachImage($machineB, 'other-machine.jpg', true);

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machineA, $imageB]))
            ->assertNotFound();

        $this->patch(route('owner.machines.images.primary', [$machineA, $imageB]))
            ->assertNotFound();

        $this->assertDatabaseHas('machine_images', ['id' => $imageB->id]);
        Storage::disk(MachineImage::DISK)->assertExists($imageB->image_path);
    }

    public function test_new_image_routes_stay_inside_owner_authentication_and_role_middleware(): void
    {
        foreach ([
            'owner.machines.images.store',
            'owner.machines.images.destroy',
            'owner.machines.images.primary',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, 'Missing route: '.$routeName);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:'.User::ROLE_OWNER, $route->gatherMiddleware());
        }
    }

    public function test_additional_uploads_preserve_the_existing_primary_image(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('first.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $primary = $machine->images()->sole();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('second.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue($primary->fresh()->is_primary);
        $this->assertSame(1, $machine->images()->where('is_primary', true)->count());
    }

    public function test_owner_can_change_the_primary_image_and_only_one_remains_primary(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [
                    $this->imageFile('one.jpg'),
                    $this->imageFile('two.jpg'),
                ],
            ])
            ->assertSessionHasNoErrors();

        $images = $machine->images()->ordered()->get();

        $this->actingAs($owner)
            ->patch(route('owner.machines.images.primary', [$machine, $images[1]]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_image_status', 'Primary image updated successfully.');

        $this->assertFalse($images[0]->fresh()->is_primary);
        $this->assertTrue($images[1]->fresh()->is_primary);
        $this->assertSame(1, $machine->images()->where('is_primary', true)->count());
    }

    public function test_deleting_the_primary_image_promotes_the_next_image_deterministically(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $first = $this->attachImage($machine, 'first.jpg', true, 1);
        $second = $this->attachImage($machine, 'second.jpg', false, 2);
        $third = $this->attachImage($machine, 'third.jpg', false, 3);

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machine, $first]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('machine_images', ['id' => $first->id]);
        $this->assertTrue($second->fresh()->is_primary);
        $this->assertFalse($third->fresh()->is_primary);
        $this->assertSame(1, $machine->images()->where('is_primary', true)->count());
    }

    public function test_deleting_the_final_image_leaves_no_primary_image(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('only.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $image = $machine->images()->sole();

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machine, $image]))
            ->assertRedirect(route('owner.machines.show', $machine));

        $this->assertSame(0, $machine->images()->count());
        $this->assertSame(0, $machine->images()->where('is_primary', true)->count());
        $this->assertDatabaseMissing('machine_images', ['id' => $image->id]);
    }

    public function test_owner_can_delete_an_individual_image_and_its_physical_file(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $first = $this->attachImage($machine, 'keep.jpg', true, 1);
        $second = $this->attachImage($machine, 'remove.jpg', false, 2);

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machine, $second]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_image_status', 'Image deleted successfully.')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('machine_images', ['id' => $second->id]);
        Storage::disk(MachineImage::DISK)->assertMissing($second->image_path);

        $this->assertDatabaseHas('machine_images', ['id' => $first->id]);
        Storage::disk(MachineImage::DISK)->assertExists($first->image_path);
    }

    public function test_missing_physical_image_files_are_handled_safely(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $image = $this->attachImage($machine, 'missing.jpg', true);
        Storage::disk(MachineImage::DISK)->delete($image->image_path);

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machine, $image]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_image_status', 'Image deleted successfully.');

        $this->assertDatabaseMissing('machine_images', ['id' => $image->id]);
    }

    public function test_image_files_outside_the_machine_folder_are_never_deleted(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $otherMachine = Machine::factory()->for($company)->create();

        $outsidePath = MachineImage::directoryFor((int) $otherMachine->id).'/keep.jpg';
        Storage::disk(MachineImage::DISK)->put($outsidePath, 'other-machine-content');

        $image = $machine->images()->make();
        $image->forceFill([
            'image_path' => $outsidePath,
            'is_primary' => true,
            'sort_order' => 1,
        ])->save();

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machine, $image]))
            ->assertRedirect(route('owner.machines.show', $machine))
            ->assertSessionHas('machine_image_warning');

        $this->assertDatabaseMissing('machine_images', ['id' => $image->id]);
        Storage::disk(MachineImage::DISK)->assertExists($outsidePath);
    }

    public function test_machine_deletion_removes_its_uploaded_image_files(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [
                    $this->imageFile('delete-one.jpg'),
                    $this->imageFile('delete-two.jpg'),
                ],
            ])
            ->assertSessionHasNoErrors();

        $paths = $machine->images()->pluck('image_path')->all();
        $this->assertCount(2, $paths);

        foreach ($paths as $path) {
            Storage::disk(MachineImage::DISK)->assertExists($path);
        }

        $this->actingAs($owner)
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHas('machine_status', 'Machine deleted successfully.');

        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertDatabaseMissing('machine_images', ['machine_id' => $machine->id]);

        foreach ($paths as $path) {
            Storage::disk(MachineImage::DISK)->assertMissing($path);
        }
    }

    public function test_machine_deletion_blocked_by_bookings_preserves_image_records_and_files(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $buyer = $this->createUserWithRole(User::ROLE_BUYER);
        $machine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('protected.jpg')],
            ])
            ->assertSessionHasNoErrors();

        $image = $machine->images()->sole();
        $this->createBookingFor($machine, $buyer);

        $this->actingAs($owner)
            ->from(route('owner.machines'))
            ->delete(route('owner.machines.destroy', $machine))
            ->assertRedirect(route('owner.machines'))
            ->assertSessionHasErrors('machine_delete');

        $this->assertDatabaseHas('machines', ['id' => $machine->id]);
        $this->assertDatabaseHas('machine_images', ['id' => $image->id]);
        Storage::disk(MachineImage::DISK)->assertExists($image->image_path);
    }

    public function test_machine_details_page_displays_uploaded_images_and_empty_state(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();
        $image = $this->attachImage($machine, 'display.jpg', true, 1);
        $secondaryImage = $this->attachImage($machine, 'display-two.jpg', false, 2);

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $machine))
            ->assertOk()
            ->assertSee('Machine images')
            ->assertSee('Primary image')
            ->assertSee(route('machine-images.show', [$machine, $image], false), false)
            ->assertSee(route('owner.machines.images.destroy', [$machine, $image]), false)
            ->assertSee(route('owner.machines.images.primary', [$machine, $secondaryImage]), false);

        $emptyMachine = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->get(route('owner.machines.show', $emptyMachine))
            ->assertOk()
            ->assertSee('No images uploaded yet');
    }

    public function test_upload_validation_errors_are_visible_on_the_details_page(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machine = Machine::factory()->for($company)->create();

        $response = $this->actingAs($owner)
            ->followingRedirects()
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [$this->imageFile('bad.gif')],
            ]);

        $response->assertOk();
        $response->assertSee('owner-machine-image-validation-alert', false);
        $response->assertSee('Each image must be a JPEG, PNG, or WebP file.', false);
    }

    public function test_my_machines_page_uses_the_primary_image_or_placeholder(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $machineWithImage = Machine::factory()->for($company)->create();
        $image = $this->attachImage($machineWithImage, 'listing.jpg', true, 1);
        $machineWithoutImage = Machine::factory()->for($company)->create();

        $this->actingAs($owner)
            ->get(route('owner.machines'))
            ->assertOk()
            ->assertSee(route('machine-images.show', [$machineWithImage, $image], false), false)
            ->assertSee('assets/images/machine-turning.svg', false)
            ->assertSee($machineWithoutImage->name);
    }

    public function test_image_management_does_not_change_approval_or_operational_status(): void
    {
        [$owner, $company] = $this->ownerWithCompany();
        $admin = $this->createUserWithRole(User::ROLE_ADMIN);
        $machine = Machine::factory()->for($company)->create([
            'approval_status' => Machine::APPROVAL_APPROVED,
            'operational_status' => Machine::OPERATION_ACTIVE,
            'approved_by' => $admin->id,
            'approved_at' => now()->subDay(),
        ]);

        $this->actingAs($owner)
            ->post(route('owner.machines.images.store', $machine), [
                'images' => [
                    $this->imageFile('one.jpg'),
                    $this->imageFile('two.jpg'),
                ],
            ])
            ->assertSessionHasNoErrors();

        $images = $machine->images()->ordered()->get();

        $this->actingAs($owner)
            ->patch(route('owner.machines.images.primary', [$machine, $images[1]]))
            ->assertSessionHasNoErrors();

        $this->actingAs($owner)
            ->delete(route('owner.machines.images.destroy', [$machine, $images[0]]))
            ->assertSessionHasNoErrors();

        $fresh = $machine->fresh();

        $this->assertSame(Machine::APPROVAL_APPROVED, $fresh->approval_status);
        $this->assertSame(Machine::OPERATION_ACTIVE, $fresh->operational_status);
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertNotNull($fresh->approved_at);
    }

    public function test_public_marketplace_pages_still_render(): void
    {
        $this->get(route('machines'))->assertOk();
        $this->get(route('machine-details'))->assertOk();
    }
}
