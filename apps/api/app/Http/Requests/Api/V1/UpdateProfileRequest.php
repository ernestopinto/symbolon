<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CoarseRegion;
use App\Rules\PlainTextRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isSuspended();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxInterests = (int) config('symbolon.max_interests', 8);

        return [
            'display_name' => ['required', 'string', 'min:2', 'max:60', new PlainTextRule(false)],
            'bio' => ['nullable', 'string', 'max:500', new PlainTextRule(true)],
            'interests' => ['nullable', 'array', "max:{$maxInterests}"],
            'interests.*' => ['required', 'string', 'min:1', 'max:30', new PlainTextRule(false)],
            'coarse_region_code' => ['required', 'string', Rule::enum(CoarseRegion::class)],
        ];
    }
}
