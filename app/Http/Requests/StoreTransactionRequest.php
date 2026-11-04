<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;

class StoreTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'id' => ['sometimes', 'uuid'],
            'asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'borrow_transaction_id' => ['nullable', 'uuid', 'exists:transactions,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'type' => ['required', 'in:borrow,return,transfer,issue,donation,receive,adjust,send_to_repair,mark_repaired,write_off'],
            'destination' => ['nullable', 'string', 'max:255'],
            'notes' => [Rule::requiredIf(fn (): bool => in_array($this->input('type'), ['adjust', 'write_off'], true)), 'nullable', 'string'],
            'due_at' => ['nullable', 'date'],
            'quantity' => ['required', 'integer', 'min:1'],
            'damaged_quantity' => ['nullable', 'integer', 'min:0'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'return_condition' => ['nullable', 'in:usable,maintenance,damaged'],
            'direction' => [Rule::requiredIf(fn (): bool => $this->input('type') === 'adjust'), 'nullable', 'in:increase,decrease'],
            'source_state' => [Rule::requiredIf(fn (): bool => $this->input('type') === 'mark_repaired'), 'nullable', 'in:damaged,maintenance'],
            'occurred_at' => [
                'nullable',
                'date',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $occurredAt = Carbon::parse($value);
                    if ($occurredAt->isAfter(now()->addMinutes(5))) {
                        $fail('The occurred time may not be more than 5 minutes in the future.');
                    }
                    if ($occurredAt->isBefore(now()->subDays(30))) {
                        $fail('The occurred time may not be older than 30 days.');
                    }
                },
            ],
        ];
    }
}
