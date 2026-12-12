<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\NoContactInfoRule;
use App\Rules\PlainTextRule;
use App\Services\TextFilterService;
use Illuminate\Foundation\Http\FormRequest;

class SubmitInterpretationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->isSuspended();
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('response_text');
        if (is_string($raw)) {
            $filter = app(TextFilterService::class);
            $this->merge([
                'response_text' => $filter->filterInterpretation($raw),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'response_text' => [
                'required',
                'string',
                'min:3',
                'max:200',
                new PlainTextRule(false),
                new NoContactInfoRule,
            ],
        ];
    }
}
