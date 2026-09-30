<?php

namespace App\Http\Requests\Admin\Settings;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * The hotel logo (FR-2.1): PNG, JPEG or WebP up to 2 MB. SVG is refused (it can carry scripts).
 */
class UploadHotelLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(Permission::ManageHotelSettings);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'logo' => [
                'required',
                File::types(['png', 'jpg', 'jpeg', 'webp'])->max(2048),
                Rule::dimensions()->maxWidth(4000)->maxHeight(4000),
            ],
        ];
    }
}
