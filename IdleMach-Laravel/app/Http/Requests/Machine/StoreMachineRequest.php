<?php

namespace App\Http\Requests\Machine;

use App\Models\Machine;
use App\Models\MachineImage;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreMachineRequest extends FormRequest
{
    /**
     * Only the real, owner-editable machines columns are accepted.
     *
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'name',
        'machine_type',
        'brand',
        'model',
        'description',
        'address',
        'city',
        'state',
        'pincode',
        'hourly_rate',
    ];

    /**
     * Only an active owner with a company may create a machine.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('create', Machine::class);
    }

    /**
     * The existing UI used `machine_name`; accept it as an alias for `name`.
     * Nullable text columns are normalized to null when submitted empty.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->exists('name') && $this->exists('machine_name')) {
            $this->merge(['name' => $this->input('machine_name')]);
        }

        $prepared = [];

        foreach (self::EDITABLE_FIELDS as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);
            $value = is_string($value) ? trim($value) : $value;

            if (in_array($field, ['brand', 'model', 'address'], true) && ($value === '' || $value === null)) {
                $value = null;
            }

            $prepared[$field] = $value;
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * Rules reflecting the real machines table columns and nullability.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'machine_type' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:2000'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
            'pincode' => ['required', 'string', 'max:10'],
            'hourly_rate' => ['required', 'numeric', 'min:1', 'max:99999999.99'],
            'images' => $this->imageFieldRules(),
            'images.*' => $this->imageFileRules(),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function imageFieldRules(): array
    {
        return ['nullable', 'array', 'max:'.MachineImage::MAX_IMAGES];
    }

    /**
     * @return array<int, mixed>
     */
    protected function imageFileRules(): array
    {
        return [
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxDim = MachineImage::MAX_WIDTH.'x'.MachineImage::MAX_HEIGHT;

        return [
            'name.required' => 'Enter the machine name.',
            'machine_type.required' => 'Select the machine category.',
            'description.required' => 'Enter a machine description.',
            'city.required' => 'Enter the machine city.',
            'state.required' => 'Enter the machine state.',
            'pincode.required' => 'Enter the machine pincode.',
            'hourly_rate.required' => 'Enter the hourly rate.',
            'hourly_rate.numeric' => 'Enter a valid hourly rate.',
            'hourly_rate.min' => 'The hourly rate must be at least 1.',
            'images.array' => 'The selected images could not be read. Select the files again.',
            'images.max' => 'You can upload at most '.MachineImage::MAX_IMAGES.' images at a time.',
            'images.*.file' => 'The selected image could not be uploaded.',
            'images.*.image' => 'Each file must be a valid JPEG, PNG, or WebP image.',
            'images.*.mimes' => 'Each image must be a JPEG, PNG, or WebP file.',
            'images.*.mimetypes' => 'Each image must have a valid JPEG, PNG, or WebP content type.',
            'images.*.max' => 'Each image must be 5 MB or smaller.',
            'images.*.dimensions' => 'Each image must be no larger than '.$maxDim.' pixels and must not exceed 16 megapixels.',
            'images.*.uploaded' => 'The image could not be uploaded. Please try again.',
        ];
    }
}
