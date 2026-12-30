<?php

namespace App\Http\Requests;

use App\Models\Shop;
use Illuminate\Validation\Rule;

class StoreProductRequest extends ProductRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $channels = array_values(array_filter(array_map('intval', (array) $this->input('channels', []))));

        if ($channels !== []) {
            $this->merge(['shop_id' => $channels[0]]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'shop_id' => [
                'required',
                'integer',
                Rule::exists(Shop::class, 'id')->where(function ($query) {
                    $query->where('user_id', $this->user()->id)
                        ->where('is_mock', false)
                        ->where('status', '!=', Shop::STATUS_DISCONNECTED);
                }),
            ],
            'channels' => ['nullable', 'array'],
            'channels.*' => [
                'integer',
                Rule::exists(Shop::class, 'id')->where(function ($query) {
                    $query->where('user_id', $this->user()->id)
                        ->where('is_mock', false)
                        ->where('status', '!=', Shop::STATUS_DISCONNECTED);
                }),
            ],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'shop_id.required' => 'Pilih minimal satu channel ecommerce.',
            'shop_id.exists' => 'Toko yang dipilih tidak valid.',
            'channels.*.exists' => 'Channel toko yang dipilih tidak valid.',
        ]);
    }
}
