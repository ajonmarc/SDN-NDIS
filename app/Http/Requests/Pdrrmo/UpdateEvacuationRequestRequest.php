<?php

namespace App\Http\Requests\Pdrrmo;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEvacuationRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'in:Pending,Approved,Rejected,Completed,Cancelled'],
            'payment_status' => ['nullable', 'in:Not Required,Unpaid,Pending Verification,Verified,Refunded'],
            'admin_remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
