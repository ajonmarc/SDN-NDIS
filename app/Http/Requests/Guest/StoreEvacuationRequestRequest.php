<?php

namespace App\Http\Requests\Guest;

use Illuminate\Foundation\Http\FormRequest;

class StoreEvacuationRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'evacuation_center_id' => ['required', 'exists:evacuation_centers,id'],
            'request_type' => ['required', 'in:Free,Paid'],
            'evacuee_count' => ['required', 'integer', 'min:1', 'max:100'],
            'contact_number' => ['required', 'string', 'max:50'],
            'check_in_date' => ['nullable', 'date'],
            'special_needs' => ['nullable', 'string', 'max:1000'],
            'payment_method' => ['required_if:request_type,Paid', 'nullable', 'in:Cash,GCash,Maya,Bank Transfer'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'payment_method.required_if' => 'Please select a payment method for paid evacuation shelter requests.',
        ];
    }
}
