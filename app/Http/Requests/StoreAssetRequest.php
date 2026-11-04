<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin' || $this->user()?->role === 'manager';
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->isMethod('put') || $this->isMethod('patch')) {
            return [
                'name' => ['required', 'string', 'max:255'],
                'category_id' => ['required', 'uuid', 'exists:categories,id'],
                'description' => ['nullable', 'string'],
                'location' => ['nullable', 'string', 'max:255'],
                'status' => ['sometimes', 'in:available,borrowed,maintenance,disposed'],
            ];
        }

        return [
            'id' => ['sometimes', 'uuid'],
            'idempotency_key' => ['sometimes', 'string', 'max:100'],
            'occurred_at' => ['nullable', 'date'],
            'asset_code' => ['required', 'string', 'max:80', Rule::unique('assets', 'asset_code')->ignore($this->input('id'))],
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'uuid', 'exists:categories,id'],
            'qr_token' => ['sometimes', 'nullable', 'regex:/^[A-Za-z0-9]{22}$/', Rule::unique('assets', 'qr_token')->ignore($this->input('id'))],
            'description' => ['nullable', 'string'],
            'serial_number' => ['nullable', 'string', 'max:255', Rule::unique('assets', 'serial_number')->ignore($this->input('id'))],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:available,borrowed,maintenance,disposed'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
            'acquired_at' => ['nullable', 'date'],
            'total_quantity' => ['sometimes', 'integer', 'min:1'],
            'available_quantity' => ['sometimes', 'integer', 'min:0'],
            'borrowed_quantity' => ['sometimes', 'integer', 'min:0'],
            'maintenance_quantity' => ['sometimes', 'integer', 'min:0'],
            'damaged_quantity' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
