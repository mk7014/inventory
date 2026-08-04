<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequestReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('expense_requests.approve') === true;
    }

    public function rules(): array
    {
        return [
            'status'          => ['required', Rule::in(['approved', 'rejected', 'hold'])],
            'approved_amount' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99', 'required_if:status,approved'],
            'admin_note'      => ['nullable', 'string', 'max:2000', 'required_if:status,rejected'],
        ];
    }
}
