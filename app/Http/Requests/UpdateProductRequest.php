<?php

namespace App\Http\Requests;

class UpdateProductRequest extends ProductRequest
{
    // Aturan sama dengan StoreProductRequest tanpa shop_id (toko tidak diubah saat edit).
}
