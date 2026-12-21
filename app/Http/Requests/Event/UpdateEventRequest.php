<?php

namespace App\Http\Requests\Event;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'place_id' => ['nullable', 'integer', 'exists:places,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'description' => ['sometimes', 'required', 'string', 'max:5000'],
            'district' => ['sometimes', 'required', 'string', 'max:80'],
            'location_name' => ['sometimes', 'required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'end_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'entry_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'accessibility_level' => ['nullable', 'string', Rule::in(['yes', 'partial', 'no', 'not_sure'])],
            'wheelchair_ramp' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'wheelchair_lift' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessible_toilet' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessible_parking' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'step_free_entrance' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessible_seating' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessibility_notes' => ['nullable', 'string', 'max:1000'],
            'is_recommended' => ['sometimes', 'boolean'],
        ];
    }
}
