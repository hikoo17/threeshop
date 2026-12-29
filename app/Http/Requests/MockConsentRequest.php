<?php

namespace App\Http\Requests;

use App\Services\Marketplace\MockMarketplaceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MockConsentRequest extends FormRequest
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
        $catalog = array_keys(MockMarketplaceService::catalog((string) $this->route('marketplace')));

        return [
            'state' => ['required', 'string', 'max:200'],
            'shops' => ['required', 'array', 'min:1', 'max:10'],
            'shops.*' => ['required', 'string', 'distinct', Rule::in($catalog)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'state.required' => 'State OAuth tidak ditemukan. Ulangi proses koneksi simulasi.',
            'shops.required' => 'Pilih minimal satu toko simulasi.',
            'shops.min' => 'Pilih minimal satu toko simulasi.',
            'shops.*.in' => 'Toko simulasi yang dipilih tidak dikenal.',
        ];
    }
}
