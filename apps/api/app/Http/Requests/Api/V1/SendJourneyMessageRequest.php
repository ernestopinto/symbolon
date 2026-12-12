<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\NoContactInfoRule;
use App\Rules\PlainTextRule;
use Illuminate\Foundation\Http\FormRequest;

class SendJourneyMessageRequest extends FormRequest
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
            'body' => [
                'required',
                'string',
                'min:1',
                'max:1000',
                new PlainTextRule(true),
                new NoContactInfoRule,
            ],
        ];
    }
}
