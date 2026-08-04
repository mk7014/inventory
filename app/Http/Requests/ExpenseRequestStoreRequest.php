<?php

namespace App\Http\Requests;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequestStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('expense_requests.create') === true;
    }

    public function rules(): array
    {
        return [
            'purpose'             => ['required', 'string', 'max:255'],
            'needed_by'           => ['nullable', 'date'],
            'items'               => ['required', 'array', 'min:1'],
            'items.*.category'    => ['required', 'string', Rule::in(Expense::CATEGORIES)],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount'      => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one expense line to the request.',
            'items.min'      => 'Add at least one expense line to the request.',
        ];
    }
}
