<?php

namespace App\Http\Requests\Api\V1;

use App\Rules\PlainTextRule;
use Illuminate\Foundation\Http\FormRequest;

class ProposeMeetingRequest extends FormRequest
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
            'place_label' => ['required', 'string', 'min:3', 'max:120', new PlainTextRule(false)],
            'public_lat' => ['required', 'numeric', 'between:-90,90'],
            'public_lng' => ['required', 'numeric', 'between:-180,180'],
            'scheduled_for' => ['required', 'date', 'after:now'],
            'note' => ['nullable', 'string', 'max:240', new PlainTextRule(true)],
        ];
    }
}
