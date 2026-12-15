<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreMachineImageRequest extends FormRequest
{
    /**
     * Only an active owner of the parent machine may upload images.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $machine = $this->route('machine');

        if (! ($user instanceof User && $machine instanceof Machine && $user->can('manageRelatedRecords', $machine))) {
            // Do not reveal whether another company's machine exists.
            abort(404, 'Machine not found.');
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'max:'.MachineImage::MAX_IMAGES],
            'images.*' => [
                'bail',
                'required',
                'file',
                'image',
                MachineImage::allowedMimesRule(),
                MachineImage::allowedMimeTypesRule(),
                'max:'.MachineImage::MAX_SIZE_KB,
                MachineImage::dimensionsRule(),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! $value instanceof \Illuminate\Http\UploadedFile) {
                        return;
                    }

                    $message = MachineImage::validationError($value);

                    if ($message !== null) {
                        $fail($message);
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxDim = MachineImage::MAX_WIDTH.'x'.MachineImage::MAX_HEIGHT;

        return [
            'images.required' => 'Select at least one image to upload.',
            'images.array' => 'The selected images could not be read. Select the files again.',
            'images.max' => 'You can upload at most '.MachineImage::MAX_IMAGES.' images at a time.',
            'images.*.required' => 'Select a valid image file.',
            'images.*.file' => 'The selected image could not be uploaded.',
            'images.*.image' => 'Each file must be a valid JPEG, PNG, or WebP image.',
            'images.*.mimes' => 'Each image must be a JPEG, PNG, or WebP file.',
            'images.*.mimetypes' => 'Each image must have a valid JPEG, PNG, or WebP content type.',
            'images.*.max' => 'Each image must be 5 MB or smaller.',
            'images.*.dimensions' => 'Each image must be no larger than '.$maxDim.' pixels and must not exceed 16 megapixels.',
            'images.*.uploaded' => 'The image could not be uploaded. Please try again.',
        ];
    }

    /**
     * Return to the machine details screen when an upload is invalid.
     */
    protected function failedValidation(Validator $validator): void
    {
        $machine = $this->route('machine');
        $redirectTo = $machine instanceof Machine
            ? route('owner.machines.show', $machine)
            : route('owner.machines');

        throw (new ValidationException($validator))->redirectTo($redirectTo);
    }
}
