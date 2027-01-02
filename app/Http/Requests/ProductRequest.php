<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $variants = $this->input('variants');

        if (is_array($variants)) {
            foreach ($variants as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $variantIsPo = filter_var($row['is_po'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $variantPoDays = $row['po_days'] ?? null;
                $variants[$index] = [
                    'id' => ($row['id'] ?? null) !== '' ? ($row['id'] ?? null) : null,
                    'name' => $this->nullableTrim($row['name'] ?? null),
                    'sku' => $this->nullableTrim($row['sku'] ?? null),
                    'price' => $row['price'] ?? null,
                    'stock_available' => $row['stock_available'] ?? 0,
                    'stock_po' => ($row['stock_po'] ?? null) === '' || ($row['stock_po'] ?? null) === null ? 0 : $row['stock_po'],
                    'is_po' => $variantIsPo,
                    'po_days' => $variantIsPo ? (($variantPoDays === null || $variantPoDays === '') ? 7 : $variantPoDays) : null,
                    'po_note' => $variantIsPo ? $this->nullableTrim($row['po_note'] ?? null) : null,
                    'image' => null,
                ];
            }
        }

        $isPo = filter_var($this->input('is_po'), FILTER_VALIDATE_BOOLEAN);
        $poDays = $this->input('po_days');

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'is_po' => $isPo,
            'po_days' => $isPo ? (($poDays === null || $poDays === '') ? 7 : $poDays) : null,
            'po_note' => $isPo ? $this->nullableTrim($this->input('po_note')) : null,
            'category_id' => $this->nullableTrim($this->input('category_id')),
            'product_category_id' => $this->nullableId($this->input('product_category_id')),
            'unit_id' => $this->nullableId($this->input('unit_id')),
            'description' => $this->nullableTrim($this->input('description')),
            'original_price' => $this->input('original_price') === '' || $this->input('original_price') === null
                ? null
                : $this->input('original_price'),
            'variants' => $variants,
        ]);

    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'string', 'max:64'],
            'product_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')],
            'description' => ['nullable', 'string', 'max:5000'],
            'gtin_code' => ['nullable', 'string', 'max:64', 'regex:/^\d{8,14}$/'],
            'weight' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'package_length' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'package_width' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'package_height' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'video' => ['nullable', 'file', 'mimes:mp4,mov,webm', 'max:30720'],
            'remove_video' => ['nullable', 'boolean'],
            'remove_images' => ['nullable', 'array', 'max:9'],
            'remove_images.*' => ['string'],
            'original_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'status' => ['required', Rule::in([Product::STATUS_ACTIVE, Product::STATUS_INACTIVE])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'images' => ['nullable', 'array', 'max:9'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'variants.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],

            'variants' => ['required', 'array', 'min:1', 'max:50'],
            'variants.*.id' => ['nullable', 'integer', 'distinct'],
            'variants.*.name' => ['nullable', 'string', 'max:255'],
            'variants.*.sku' => ['nullable', 'string', 'max:191'],
            'variants.*.price' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'variants.*.stock_available' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'variants.*.stock_po' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'is_po' => ['nullable', 'boolean'],
            'po_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'po_note' => ['nullable', 'string', 'max:255'],
            'variants.*.is_po' => ['nullable', 'boolean'],
            'variants.*.po_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'variants.*.po_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $files = [];

            if ($this->hasFile('cover_image')) {
                $files[] = $this->file('cover_image');
            }

            if (is_array($this->file('images'))) {
                $files = array_merge($files, array_values(array_filter($this->file('images'), fn ($file) => $file instanceof \Illuminate\Http\UploadedFile)));
            }

            if (count($files) > 9) {
                $validator->errors()->add('images', 'Maksimal 9 foto produk, termasuk foto cover.');
            }

            foreach ($files as $file) {
                $size = @getimagesize($file->getRealPath());
                if (! $size) {
                    continue;
                }

                $ratio = $size[0] / max(1, $size[1]);
                if (abs($ratio - 1) > 0.03 && abs($ratio - 0.75) > 0.03) {
                    $validator->errors()->add('images', 'Foto produk harus memiliki rasio 1:1 atau 3:4.');
                    break;
                }
            }

            $variants = $this->input('variants');

            if (! is_array($variants) || count($variants) <= 1) {
                return;
            }

            foreach ($variants as $index => $row) {
                $name = is_array($row) ? trim((string) ($row['name'] ?? '')) : '';

                if ($name === '') {
                    $validator->errors()->add(
                        "variants.{$index}.name",
                        'Nama variasi wajib diisi bila produk memiliki lebih dari satu variasi.',
                    );
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama produk wajib diisi.',
            'name.max' => 'Nama produk maksimal 255 karakter.',
            'category_id.max' => 'Groupping maksimal 64 karakter.',
            'product_category_id.integer' => 'Kategori barang tidak valid.',
            'product_category_id.exists' => 'Kategori barang yang dipilih tidak ditemukan.',
            'unit_id.integer' => 'Satuan barang tidak valid.',
            'unit_id.exists' => 'Satuan barang yang dipilih tidak ditemukan.',
            'description.max' => 'Deskripsi maksimal 5.000 karakter.',
            'original_price.numeric' => 'Harga coret harus berupa angka.',
            'original_price.min' => 'Harga coret tidak boleh negatif.',
            'status.required' => 'Status produk wajib dipilih.',
            'status.in' => 'Status produk tidak valid.',
            'gtin_code.regex' => 'GTIN harus berupa 8-14 digit angka.',
            'weight.min' => 'Berat produk minimal 0,01 kg.',
            'video.mimes' => 'Video produk harus berformat MP4, MOV, atau WEBM.',
            'video.max' => 'Ukuran video produk maksimal 30 MB.',
            'image.image' => 'File gambar tidak valid.',
            'image.mimes' => 'Gambar harus berformat JPG, PNG, atau WEBP.',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
            'images.max' => 'Maksimal 9 gambar produk.',
            'images.*.image' => 'Gambar produk tidak valid.',
            'images.*.mimes' => 'Gambar produk harus berformat JPG, PNG, atau WEBP.',
            'images.*.max' => 'Ukuran gambar produk maksimal 2 MB.',
            'variants.*.image.image' => 'Gambar varian tidak valid.',
            'variants.*.image.mimes' => 'Gambar varian harus berformat JPG, PNG, atau WEBP.',
            'variants.*.image.max' => 'Ukuran gambar varian maksimal 2 MB.',
            'variants.required' => 'Data varian/stok wajib diisi.',
            'variants.min' => 'Minimal harus ada satu varian/stok.',
            'variants.max' => 'Maksimal 50 varian per produk.',
            'variants.*.name.max' => 'Nama variasi maksimal 255 karakter.',
            'variants.*.sku.max' => 'SKU varian maksimal 191 karakter.',
            'variants.*.price.required' => 'Harga wajib diisi.',
            'variants.*.price.numeric' => 'Harga harus berupa angka.',
            'variants.*.price.min' => 'Harga tidak boleh negatif.',
            'variants.*.stock_available.required' => 'Stok asli wajib diisi.',
            'variants.*.stock_available.integer' => 'Stok asli harus berupa angka bulat.',
            'variants.*.stock_available.min' => 'Stok asli tidak boleh negatif.',
            'po_days.min' => 'Estimasi P.O. minimal 1 hari.',
            'po_days.max' => 'Estimasi P.O. maksimal 30 hari.',
            'po_note.max' => 'Catatan P.O. maksimal 255 karakter.',
            'variants.*.stock_po.integer' => 'Stok PO harus berupa angka bulat.',
            'variants.*.stock_po.min' => 'Stok PO tidak boleh negatif.',
        ];
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (is_array($value) || is_object($value)) {
            return null;
        }

        $text = trim((string) ($value ?? ''));

        return $text !== '' ? $text : null;
    }
}
