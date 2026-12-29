<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductPoRequest extends FormRequest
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
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.stock_po' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'variants.required' => 'Data varian wajib dikirim.',
            'variants.array' => 'Data varian tidak valid.',
            'variants.min' => 'Minimal satu varian harus diisi stok PO-nya.',
            'variants.*.stock_po.required' => 'Stok PO wajib diisi.',
            'variants.*.stock_po.integer' => 'Stok PO harus berupa angka bulat.',
            'variants.*.stock_po.min' => 'Stok PO tidak boleh negatif.',
            'variants.*.stock_po.max' => 'Stok PO terlalu besar.',
        ];
    }
}
