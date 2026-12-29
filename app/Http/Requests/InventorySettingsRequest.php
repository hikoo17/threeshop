<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InventorySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'low_stock_threshold' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'low_stock_threshold.required' => 'Ambang stok menipis wajib diisi.',
            'low_stock_threshold.integer' => 'Ambang stok menipis harus berupa angka bulat.',
            'low_stock_threshold.min' => 'Ambang stok menipis minimal 1.',
            'low_stock_threshold.max' => 'Ambang stok menipis maksimal 100.000.',
        ];
    }
}
