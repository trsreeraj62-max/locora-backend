<?php

namespace App\Http\Requests\Place;

use App\Models\Place;
use App\Services\OpeningHoursService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'listing_type' => ['nullable', 'string', Rule::in([Place::TYPE_PLACE, Place::TYPE_BUSINESS])],
            'name' => ['required', 'string', 'max:180'],
            'short_description' => ['required', 'string', 'min:10', 'max:300'],
            'description' => ['nullable', 'string', 'max:5000'],
            'district' => ['required', 'string', 'max:80'],
            'area' => ['nullable', 'string', 'max:80'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'locality' => ['required', 'string', 'max:120'],
            'local_body_type' => ['nullable', 'string', Rule::in(['corporation', 'municipality', 'grama_panchayat', 'town', 'locality', 'village', 'unknown'])],
            'address' => ['required', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'entry_fee_type' => ['nullable', 'string', Rule::in(['free', 'paid', 'unknown'])],
            'entry_fee' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'opening_hours' => ['nullable', 'string', 'max:255'],
            'hours_status' => ['nullable', 'string', Rule::in(['known', 'unknown'])],
            'weekly_hours' => ['nullable', 'array'],
            'facilities' => ['nullable', 'array'],
            'facilities.*' => ['string', 'max:80'],
            'suitable_activities' => ['nullable', 'array'],
            'suitable_activities.*' => ['string', 'max:80'],
            'visitor_instructions' => ['nullable', 'string', 'max:2000'],
            'additional_info' => ['nullable', 'string', 'max:2000'],
            'category_details' => ['nullable', 'array'],
            'best_time_to_visit' => ['nullable', 'string', 'max:150'],
            'visit_duration' => ['nullable', 'string', 'max:100'],
            'accessibility' => ['nullable', 'string', 'max:1000'],
            'accessibility_level' => ['nullable', 'string', Rule::in(['yes', 'partial', 'no', 'not_sure'])],
            'wheelchair_ramp' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'wheelchair_lift' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessible_toilet' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessible_parking' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'step_free_entrance' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessible_seating' => ['nullable', 'string', Rule::in(['yes', 'no', 'not_sure'])],
            'accessibility_notes' => ['nullable', 'string', 'max:1000'],
            'parking_info' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url', 'max:255'],
            'price_range' => ['nullable', 'string', 'max:50'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->input('entry_fee_type') === 'paid') {
                $fee = $this->input('entry_fee');
                if ($fee === null || $fee === '' || (float) $fee <= 0) {
                    $v->errors()->add('entry_fee', 'Enter an entry fee amount greater than 0 for paid entry.');
                }
            }

            $hoursService = app(OpeningHoursService::class);
            $errors = $hoursService->validate(
                $this->input('hours_status', 'unknown'),
                $this->input('weekly_hours')
            );
            foreach ($errors as $err) {
                $v->errors()->add('weekly_hours', $err);
            }
        });
    }
}
