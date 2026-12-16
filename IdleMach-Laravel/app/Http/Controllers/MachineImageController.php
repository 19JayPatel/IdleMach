<?php

namespace App\Http\Controllers;

use App\Http\Requests\Machine\StoreMachineImageRequest;
use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MachineImageController extends Controller
{
    /**
     * Serve a stored machine image through application authorization.
     */
    public function show(Request $request, Machine $machine, MachineImage $image): Response
    {
        $this->ensureImageBelongsToMachine($machine, $image);

        abort_unless(
            $this->canViewImage($request->user(), $machine),
            404,
            'Image not found.'
        );

        $path = $image->image_path;
        $machineId = (int) $machine->getKey();
        $diskName = MachineImage::resolveDiskForPath($path, $machineId);

        abort_unless(is_string($diskName), 404, 'Image not found.');

        $mime = MachineImage::mimeForManagedPath((string) $path);
        abort_unless(is_string($mime), 404, 'Image not found.');

        $disk = Storage::disk($diskName);

        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $machine->approval_status === Machine::APPROVAL_APPROVED
                ? 'private, max-age=3600, must-revalidate'
                : 'no-store, private',
        ];

        return $disk->response($path, null, $headers);
    }

    /**
     * Upload one or more server-validated images for the owner's machine.
     */
    public function store(StoreMachineImageRequest $request, Machine $machine): RedirectResponse
    {
        $this->authorizeImageManagement($request, $machine);

        /** @var list<\Illuminate\Http\UploadedFile> $files */
        $files = $request->file('images', []);
        $createdPaths = [];

        try {
            DB::transaction(function () use ($request, $machine, $files, &$createdPaths): void {
                // Serialize image-count and primary-image changes per machine.
                $lockedMachine = Machine::whereKey($machine->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                // Recheck ownership against the locked row.
                $this->authorizeImageManagement($request, $lockedMachine);

                $existingCount = $lockedMachine->images()->count();

                if ($existingCount + count($files) > MachineImage::MAX_IMAGES) {
                    throw ValidationException::withMessages([
                        'images' => 'A machine can have at most '.MachineImage::MAX_IMAGES.' images.',
                    ]);
                }

                $hasPrimary = $lockedMachine->images()->where('is_primary', true)->exists();
                $sortOrder = (int) $lockedMachine->images()->max('sort_order') + 1;

                foreach ($files as $file) {
                    $path = MachineImage::storeUploadedFile($lockedMachine, $file);

                    if ($path === null) {
                        throw ValidationException::withMessages([
                            'images' => 'The selected image could not be processed or stored. Please use a valid JPEG, PNG, or WebP image.',
                        ]);
                    }

                    $createdPaths[] = $path;

                    MachineImage::createFor(
                        $lockedMachine,
                        $path,
                        $sortOrder++,
                        ! $hasPrimary,
                    );

                    // Only the first image of an empty machine becomes primary.
                    $hasPrimary = true;
                }
            });
        } catch (Throwable $exception) {
            $this->removeCreatedFiles($createdPaths, (int) $machine->getKey());

            throw $exception;
        }

        return redirect()->route('owner.machines.show', $machine)
            ->with('machine_image_status', 'Machine images uploaded successfully.');
    }

    /**
     * Delete one image that belongs to the owner's machine.
     */
    public function destroy(Request $request, Machine $machine, MachineImage $image): RedirectResponse
    {
        $this->authorizeImageManagement($request, $machine);
        $this->ensureImageBelongsToMachine($machine, $image);

        $deletedPath = null;

        DB::transaction(function () use ($request, $machine, $image, &$deletedPath): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeImageManagement($request, $lockedMachine);

            $lockedImage = $lockedMachine->images()
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($lockedImage instanceof MachineImage, 404, 'Image not found.');

            $deletedPath = $lockedImage->image_path;
            $wasPrimary = $lockedImage->is_primary;

            $lockedImage->delete();

            if ($wasPrimary) {
                $replacement = $lockedMachine->images()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();

                if ($replacement instanceof MachineImage) {
                    $replacement->forceFill(['is_primary' => true])->save();
                }
            }
        });

        $cleanupFailed = ! MachineImage::deleteStoredPath($deletedPath, (int) $machine->getKey());

        if ($cleanupFailed) {
            Log::warning('Machine image file cleanup failed after delete.', [
                'machine_id' => $machine->getKey(),
                'image_path' => $deletedPath,
            ]);
        }

        $redirect = redirect()->route('owner.machines.show', $machine)
            ->with('machine_image_status', 'Image deleted successfully.');

        if ($cleanupFailed) {
            $redirect->with(
                'machine_image_warning',
                'The image record was removed, but the stored file could not be cleaned up automatically.'
            );
        }

        return $redirect;
    }

    /**
     * Mark one of the machine's images as the single primary image.
     */
    public function primary(Request $request, Machine $machine, MachineImage $image): RedirectResponse
    {
        $this->authorizeImageManagement($request, $machine);
        $this->ensureImageBelongsToMachine($machine, $image);

        DB::transaction(function () use ($request, $machine, $image): void {
            $lockedMachine = Machine::whereKey($machine->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->authorizeImageManagement($request, $lockedMachine);

            $target = $lockedMachine->images()
                ->whereKey($image->getKey())
                ->lockForUpdate()
                ->first();

            abort_unless($target instanceof MachineImage, 404, 'Image not found.');

            $lockedMachine->images()
                ->where('is_primary', true)
                ->whereKeyNot($target->getKey())
                ->update(['is_primary' => false]);

            if (! $target->is_primary) {
                $target->forceFill(['is_primary' => true])->save();
            }
        });

        return redirect()->route('owner.machines.show', $machine)
            ->with('machine_image_status', 'Primary image updated successfully.');
    }

    /**
     * Reuse MachinePolicy while hiding another company's records with 404.
     */
    private function authorizeImageManagement(Request $request, Machine $machine): void
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->can('manageRelatedRecords', $machine),
            404,
            'Machine not found.'
        );
    }

    /**
     * Public can view only approved-machine images; owners and active admins can
     * inspect non-public images through the same authorized route.
     */
    private function canViewImage(mixed $user, Machine $machine): bool
    {
        if ($machine->approval_status === Machine::APPROVAL_APPROVED) {
            // Public visibility is allowed for approved machines only.
            // (Bookability is a separate rule and is not applied here.)
            return true;
        }

        return $user instanceof User && $user->can('view', $machine);
    }

    /**
     * Ensure the image route parameter belongs to the authorised parent machine.
     */
    private function ensureImageBelongsToMachine(Machine $machine, MachineImage $image): void
    {
        abort_unless(
            (int) $image->machine_id === (int) $machine->getKey(),
            404,
            'Image not found.'
        );
    }

    /**
     * Remove files created by a failed upload attempt.
     *
     * @param  list<string>  $paths
     */
    private function removeCreatedFiles(array $paths, int $machineId): void
    {
        foreach ($paths as $path) {
            if (! MachineImage::deleteStoredPath($path, $machineId)) {
                Log::warning('Machine image file cleanup failed after rollback.', [
                    'machine_id' => $machineId,
                    'image_path' => $path,
                ]);
            }
        }
    }
}
