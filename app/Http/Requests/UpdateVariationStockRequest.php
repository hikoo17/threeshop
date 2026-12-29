<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVariationStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'stock_available' => $this->input('stock_available'),
            'stock_po' => $this->input('stock_po'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'stock_available' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'stock_po' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stock_available.required' => 'Stok asli wajib diisi.',
            'stock_available.integer' => 'Stok asli harus berupa angka bulat.',
            'stock_available.min' => 'Stok asli tidak boleh negatif.',
            'stock_po.required' => 'Stok PO wajib diisi.',
            'stock_po.integer' => 'Stok PO harus berupa angka bulat.',
            'stock_po.min' => 'Stok PO tidak boleh negatif.',
        ];
    }
}
