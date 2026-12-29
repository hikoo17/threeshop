<?php

namespace App\Support\Demo;

/**
 * Katalog produk demo yang dibuat di Shopee Sandbox lewat Product API
 * (media_space/upload_image + product/add_item) sebelum order disimulasikan.
 *
 * `known_item_id` dipakai untuk produk yang sudah terlanjur dibuat saat
 * pengembangan agar perintah simulasi tidak membuat duplikat.
 *
 * Bila Shopee Sandbox menolak pembuatan produk karena atribut kategori wajib
 * (mis. Material), produk tersebut otomatis dibuat sebagai produk simulasi
 * lokal (lihat localProducts()).
 */
class SimulationCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function products(): array
    {
        return [
            'tumbler_stainless' => [
                'name' => 'Tutax Demo - Tumbler Stainless 500ml',
                'category_id' => 300332,
                'price' => 89000,
                'stock' => 12,
                'sku' => 'TUMBLER-500',
                'shape' => 'tumbler',
                'palette' => ['#064e3b', '#16a34a', '#bef264'],
                'weight' => 0.35,
                'dimension' => [10, 10, 22],
                'subtitle' => 'Tumbler stainless 500ml • Sandbox',
                'description' => '<p>Tumbler stainless steel 500ml dengan tutup anti bocor. Cocok untuk aktivitas harian. Produk uji coba di Shopee Sandbox.</p>',
                'known_item_id' => '846087128',
            ],
            'termos_750' => [
                'name' => 'Tutax Demo - Botol Minum Termos 750ml',
                'category_id' => 300332,
                'price' => 119000,
                'stock' => 13,
                'sku' => 'TERMOS-750',
                'shape' => 'tumbler',
                'palette' => ['#0f172a', '#1d4ed8', '#93c5fd'],
                'weight' => 0.45,
                'dimension' => [12, 12, 26],
                'subtitle' => 'Termos 750ml • 3 varian warna',
                'description' => '<p>Botol minum termos 750ml dengan tutup anti bocor dan daya tahan panas 12 jam. Produk uji coba di Shopee Sandbox.</p>',
                'known_item_id' => '846087142',
                'variants' => [
                    'tier_name' => 'Warna',
                    'options' => [
                        ['option' => 'Hitam', 'sku' => 'TERMOS-750-BLK', 'stock' => 9, 'price' => 119000],
                        ['option' => 'Putih', 'sku' => 'TERMOS-750-WHT', 'stock' => 4, 'price' => 119000],
                        ['option' => 'Navy', 'sku' => 'TERMOS-750-NVY', 'stock' => 0, 'price' => 125000],
                    ],
                ],
            ],
            'kaos_polos' => [
                'name' => 'Tutax Demo - Kaos Polos Premium Cotton Combed 30s',
                'category_id' => 300244,
                'price' => 79000,
                'stock' => 6,
                'sku' => 'KAOS-CC30',
                'shape' => 'shirt',
                'palette' => ['#0f172a', '#334155', '#38bdf8'],
                'weight' => 0.25,
                'dimension' => [28, 22, 3],
                'subtitle' => 'Cotton Combed 30s • Unisex',
                'description' => '<p>Kaos polos premium bahan cotton combed 30s yang adem dan nyaman untuk aktivitas harian. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'topi_baseball' => [
                'name' => 'Tutax Demo - Topi Baseball Twill Classic',
                'category_id' => 300028,
                'price' => 65000,
                'stock' => 2,
                'sku' => 'TOPI-TWL',
                'shape' => 'cap',
                'palette' => ['#78350f', '#b45309', '#fde68a'],
                'weight' => 0.12,
                'dimension' => [20, 18, 12],
                'subtitle' => 'Twill classic • Adjustable',
                'description' => '<p>Topi baseball bahan twill klasik dengan strap adjustable. Nyaman dipakai pria maupun wanita. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'totebag_kanvas' => [
                'name' => 'Tutax Demo - Totebag Kanvas Premium',
                'category_id' => 300098,
                'price' => 95000,
                'stock' => 18,
                'sku' => 'TOTEBAG-KV',
                'shape' => 'bag',
                'palette' => ['#3f2d1d', '#a16207', '#fef3c7'],
                'weight' => 0.3,
                'dimension' => [35, 30, 4],
                'subtitle' => 'Kanvas tebal • Muat laptop 14"',
                'description' => '<p>Totebag kanvas premium dengan jahitan kuat dan tali panjang. Muat laptop 14 inci, buku, dan perlengkapan harian. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'pouch_hp' => [
                'name' => 'Tutax Demo - Pouch Handphone Waterproof',
                'category_id' => 300283,
                'price' => 49000,
                'stock' => 30,
                'sku' => 'POUCH-HP',
                'shape' => 'pouch',
                'palette' => ['#082f49', '#0369a1', '#7dd3fc'],
                'weight' => 0.08,
                'dimension' => [18, 11, 2],
                'subtitle' => 'Waterproof • Universal',
                'description' => '<p>Pouch handphone bahan neoprene waterproof dengan tali gantung dan slot kartu. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'gelas_keramik' => [
                'name' => 'Tutax Demo - Gelas Keramik Motif Minimalis',
                'category_id' => 301240,
                'price' => 68000,
                'stock' => 7,
                'sku' => 'GELAS-KRM',
                'shape' => 'cup',
                'palette' => ['#4c0519', '#be123c', '#fecdd3'],
                'weight' => 0.4,
                'dimension' => [12, 12, 12],
                'subtitle' => 'Keramik 350ml • Motif minimalis',
                'description' => '<p>Gelas keramik 350ml dengan motif minimalis, cocok untuk kopi, teh, atau koleksi. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'tas_selempang' => [
                'name' => 'Tutax Demo - Tas Selempang Kanvas',
                'category_id' => 300095,
                'price' => 109000,
                'stock' => 4,
                'sku' => 'SLING-KV',
                'shape' => 'bag',
                'palette' => ['#1a2e05', '#4d7c0f', '#d9f99d'],
                'weight' => 0.28,
                'dimension' => [26, 20, 8],
                'subtitle' => 'Sling bag kanvas • Harian',
                'description' => '<p>Tas selempang kanvas dengan kompartemen utama dan kantong depan. Praktis untuk aktivitas harian. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'sneakers' => [
                'name' => 'Tutax Demo - Sepatu Sneakers Casual',
                'category_id' => 300064,
                'price' => 249000,
                'stock' => 5,
                'sku' => 'SNEAKER-CSL',
                'shape' => 'shoe',
                'palette' => ['#111827', '#374151', '#f472b6'],
                'weight' => 0.8,
                'dimension' => [32, 22, 12],
                'subtitle' => 'Sneakers casual • Unisex',
                'description' => '<p>Sepatu sneakers casual dengan sol karet anti slip dan upper breathable. Nyaman untuk aktivitas harian. Produk uji coba di Shopee Sandbox.</p>',
            ],
            'hoodie' => [
                'name' => 'Tutax Demo - Hoodie Basic Fleece',
                'category_id' => 300230,
                'price' => 185000,
                'stock' => 8,
                'sku' => 'HOODIE-BSC',
                'shape' => 'hoodie',
                'palette' => ['#1e1b4b', '#4338ca', '#c7d2fe'],
                'weight' => 0.6,
                'dimension' => [32, 26, 6],
                'subtitle' => 'Fleece tebal • Hangat',
                'description' => '<p>Hoodie basic berbahan fleece tebal dengan kantong kanguru dan tali hoodie. Hangat untuk cuaca dingin. Produk uji coba di Shopee Sandbox.</p>',
            ],
        ];
    }

    /**
     * Produk tiruan lokal (tidak dibuat di Shopee) agar katalog & inventaris
     * tetap kaya ketika kategori Sandbox menolak atribut wajib.
     *
     * @return list<array<string, mixed>>
     */
    public static function localProducts(): array
    {
        return [
            [
                'catalog_key' => 'kaos_polos',
                'external_item_id' => 'SIM-ITEM-9001',
                'name' => 'Kaos Polos Premium Cotton Combed 30s',
                'category_id' => '300244',
                'sku' => 'KAOS-CC30',
                'price' => 79000,
                'original_price' => 99000,
                'raw_status' => 'NORMAL',
                'description' => '<p>Kaos polos premium bahan cotton combed 30s yang adem dan nyaman untuk aktivitas harian. Data simulasi lokal.</p>',
                'shape' => 'shirt',
                'palette' => ['#0f172a', '#334155', '#38bdf8'],
                'variants' => [
                    ['name' => 'Hitam, M', 'model_id' => 'SIM-M-9001-1', 'sku' => 'KAOS-CC30-BLK-M', 'options' => [['name' => 'Warna', 'value' => 'Hitam'], ['name' => 'Ukuran', 'value' => 'M']], 'stock' => 14, 'price' => 79000],
                    ['name' => 'Hitam, L', 'model_id' => 'SIM-M-9001-2', 'sku' => 'KAOS-CC30-BLK-L', 'options' => [['name' => 'Warna', 'value' => 'Hitam'], ['name' => 'Ukuran', 'value' => 'L']], 'stock' => 9, 'price' => 79000],
                    ['name' => 'Putih, M', 'model_id' => 'SIM-M-9001-3', 'sku' => 'KAOS-CC30-WHT-M', 'options' => [['name' => 'Warna', 'value' => 'Putih'], ['name' => 'Ukuran', 'value' => 'M']], 'stock' => 3, 'price' => 79000],
                    ['name' => 'Putih, L', 'model_id' => 'SIM-M-9001-4', 'sku' => 'KAOS-CC30-WHT-L', 'options' => [['name' => 'Warna', 'value' => 'Putih'], ['name' => 'Ukuran', 'value' => 'L']], 'stock' => 0, 'price' => 79000],
                    ['name' => 'Navy, XL', 'model_id' => 'SIM-M-9001-5', 'sku' => 'KAOS-CC30-NVY-XL', 'options' => [['name' => 'Warna', 'value' => 'Navy'], ['name' => 'Ukuran', 'value' => 'XL']], 'stock' => 6, 'price' => 82000],
                ],
            ],
            [
                'catalog_key' => 'topi_baseball',
                'external_item_id' => 'SIM-ITEM-9002',
                'name' => 'Topi Baseball Twill Classic',
                'category_id' => '300028',
                'sku' => 'TOPI-TWL',
                'price' => 65000,
                'original_price' => 65000,
                'raw_status' => 'NORMAL',
                'description' => '<p>Topi baseball bahan twill klasik dengan strap adjustable. Data simulasi lokal.</p>',
                'shape' => 'cap',
                'palette' => ['#78350f', '#b45309', '#fde68a'],
                'variants' => [
                    ['name' => 'Hitam', 'model_id' => 'SIM-M-9002-1', 'sku' => 'TOPI-TWL-BLK', 'options' => [['name' => 'Warna', 'value' => 'Hitam']], 'stock' => 2, 'price' => 65000],
                    ['name' => 'Khaki', 'model_id' => 'SIM-M-9002-2', 'sku' => 'TOPI-TWL-KHK', 'options' => [['name' => 'Warna', 'value' => 'Khaki']], 'stock' => 8, 'price' => 65000],
                ],
            ],
            [
                'catalog_key' => 'tas_selempang',
                'external_item_id' => 'SIM-ITEM-9008',
                'name' => 'Tas Selempang Kanvas',
                'category_id' => '300095',
                'sku' => 'SLING-KV',
                'price' => 109000,
                'original_price' => 129000,
                'raw_status' => 'NORMAL',
                'description' => '<p>Tas selempang kanvas dengan kompartemen utama dan kantong depan. Data simulasi lokal.</p>',
                'shape' => 'bag',
                'palette' => ['#1a2e05', '#4d7c0f', '#d9f99d'],
                'variants' => [
                    ['name' => 'Hitam', 'model_id' => 'SIM-M-9008-1', 'sku' => 'SLING-KV-BLK', 'options' => [['name' => 'Warna', 'value' => 'Hitam']], 'stock' => 4, 'price' => 109000],
                    ['name' => 'Olive', 'model_id' => 'SIM-M-9008-2', 'sku' => 'SLING-KV-OLV', 'options' => [['name' => 'Warna', 'value' => 'Olive']], 'stock' => 2, 'price' => 109000],
                    ['name' => 'Khaki', 'model_id' => 'SIM-M-9008-3', 'sku' => 'SLING-KV-KHK', 'options' => [['name' => 'Warna', 'value' => 'Khaki']], 'stock' => 0, 'price' => 115000],
                ],
            ],
            [
                'catalog_key' => 'hoodie',
                'external_item_id' => 'SIM-ITEM-9004',
                'name' => 'Hoodie Basic Fleece',
                'category_id' => '300230',
                'sku' => 'HOODIE-BSC',
                'price' => 185000,
                'original_price' => 215000,
                'raw_status' => 'NORMAL',
                'description' => '<p>Hoodie basic berbahan fleece tebal dengan kantong kanguru. Data simulasi lokal.</p>',
                'shape' => 'hoodie',
                'palette' => ['#1e1b4b', '#4338ca', '#c7d2fe'],
                'variants' => [
                    ['name' => 'Hitam, M', 'model_id' => 'SIM-M-9004-1', 'sku' => 'HOODIE-BSC-BLK-M', 'options' => [['name' => 'Warna', 'value' => 'Hitam'], ['name' => 'Ukuran', 'value' => 'M']], 'stock' => 7, 'price' => 185000],
                    ['name' => 'Hitam, L', 'model_id' => 'SIM-M-9004-2', 'sku' => 'HOODIE-BSC-BLK-L', 'options' => [['name' => 'Warna', 'value' => 'Hitam'], ['name' => 'Ukuran', 'value' => 'L']], 'stock' => 4, 'price' => 185000],
                    ['name' => 'Abu, XL', 'model_id' => 'SIM-M-9004-3', 'sku' => 'HOODIE-BSC-GRY-XL', 'options' => [['name' => 'Warna', 'value' => 'Abu'], ['name' => 'Ukuran', 'value' => 'XL']], 'stock' => 12, 'price' => 195000],
                ],
            ],
        ];
    }
}
