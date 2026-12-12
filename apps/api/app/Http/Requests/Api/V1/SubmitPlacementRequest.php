<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SubmitPlacementRequest extends FormRequest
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
        $maxKb = (int) ceil(((int) config('symbolon.max_photo_bytes', 5 * 1024 * 1024)) / 1024);

        return [
            'capture_nonce' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'pinned_lat' => ['required', 'numeric', 'between:-90,90'],
            'pinned_lng' => ['required', 'numeric', 'between:-180,180'],
            'captured_lat' => ['required', 'numeric', 'between:-90,90'],
            'captured_lng' => ['required', 'numeric', 'between:-180,180'],
            'gps_accuracy_meters' => ['required', 'numeric', 'min:0', 'max:10000'],
            'photo' => [
                'required',
                'file',
                "max:{$maxKb}",
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
            ],
        ];
    }
}
