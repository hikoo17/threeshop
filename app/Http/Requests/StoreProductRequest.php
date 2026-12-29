<?php

namespace App\Http\Requests;

use App\Models\Marketplace;
use App\Models\Shop;
use Illuminate\Validation\Rule;

class StoreProductRequest extends ProductRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $shopeeId = Marketplace::query()->where('code', Marketplace::CODE_SHOPEE)->value('id');

        return array_merge(parent::rules(), [
            'shop_id' => [
                'required',
                'integer',
                Rule::exists(Shop::class, 'id')->where(function ($query) use ($shopeeId) {
                    $query->where('user_id', $this->user()->id)
                        ->where('is_mock', false)
                        ->where('status', '!=', Shop::STATUS_DISCONNECTED)
                        ->where('marketplace_id', $shopeeId);
                }),
            ],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'shop_id.required' => 'Toko Shopee wajib dipilih.',
            'shop_id.exists' => 'Toko yang dipilih tidak valid atau bukan toko Shopee nyata milik Anda.',
        ]);
    }
}
