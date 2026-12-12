<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ObjectCategory;
use App\Rules\PlainTextRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateDiscoveryRequest extends FormRequest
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
        return [
            'coarse_region_label' => ['required', 'string', 'min:2', 'max:100', new PlainTextRule(false)],
            'coarse_region_code' => ['nullable', 'string', 'max:32', new PlainTextRule(false)],
            'category' => ['required', 'string', Rule::enum(ObjectCategory::class)],
            'title' => ['required', 'string', 'min:3', 'max:80', new PlainTextRule(false)],
            'hint' => ['nullable', 'string', 'max:240', new PlainTextRule(true)],
            'requires_interpretation' => ['sometimes', 'boolean'],
            'policy_attested' => ['required', 'accepted'],
            'pinned_lat' => ['required', 'numeric', 'between:-90,90'],
            'pinned_lng' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'policy_attested.accepted' => 'You must confirm the Symbolon object safety and no-message policy.',
        ];
    }
}
