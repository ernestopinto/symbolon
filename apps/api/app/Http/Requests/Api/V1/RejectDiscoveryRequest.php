<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PlainTextRule;
use Illuminate\Foundation\Http\FormRequest;

class RejectDiscoveryRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:5', 'max:300', new PlainTextRule(false)],
        ];
    }
}
