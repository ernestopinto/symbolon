<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CoarseRegion;
use App\Rules\PlainTextRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => strtolower(trim($this->input('email'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minAge = (int) config('symbolon.min_age_years', 18);
        $maxBirthDate = Carbon::today()->subYears($minAge)->toDateString();
        $minBirthDate = Carbon::today()->subYears(120)->toDateString();
        $maxInterests = (int) config('symbolon.max_interests', 8);

        return [
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::min(10)->letters()->numbers()],
            'display_name' => ['required', 'string', 'min:2', 'max:60', new PlainTextRule(false)],
            'birth_date' => ['required', 'date', "before_or_equal:{$maxBirthDate}", "after_or_equal:{$minBirthDate}"],
            'bio' => ['nullable', 'string', 'max:500', new PlainTextRule(true)],
            'interests' => ['nullable', 'array', "max:{$maxInterests}"],
            'interests.*' => ['required', 'string', 'min:1', 'max:30', new PlainTextRule(false)],
            'coarse_region_code' => ['required', 'string', Rule::enum(CoarseRegion::class)],
            'device_name' => ['nullable', 'string', 'max:60', new PlainTextRule(false)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $minAge = (int) config('symbolon.min_age_years', 18);

        return [
            'birth_date.before_or_equal' => "You must be at least {$minAge} years old to join Symbolon.",
        ];
    }
}
