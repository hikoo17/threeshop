# Tutax Commerce — Tutax Shopee Management System

Sistem manajemen multi-toko untuk **Shopee Open Platform API** (dan kerangka integrasi TikTok Shop) dengan antarmuka premium bergaya SaaS. Aplikasi menarik data commerce dari API marketplace, menyimpannya sebagai **snapshot/cache di database**, lalu menampilkan Dashboard, Orders, Tracking, Products, Inventory, Analytics, Connected Stores, Marketplace Connections, Sync Logs, dan Settings.

> **Prinsip data commerce:** halaman commerce (Dashboard, Orders, Tracking, Products, Inventory, Analytics) hanya menghitung **toko Shopee nyata** (`is_mock = false`, marketplace `shopee`) yang dimiliki pengguna. Toko simulasi (mock) dan toko TikTok dikecualikan dari statistik commerce. Untuk keperluan demo/pengujian alur, tersedia perintah simulasi lokal `php artisan tutax:simulate` yang datanya ditandai `metadata.simulated = 1` dan ditampilkan dengan banner **Mode simulasi lokal aktif**.

---

## Daftar Isi

1. [Fitur](#fitur)
2. [Teknologi](#teknologi)
3. [Kebutuhan Sistem](#kebutuhan-sistem)
4. [Instalasi](#instalasi)
5. [Konfigurasi `.env`](#konfigurasi-env)
6. [Menjalankan Aplikasi Lokal](#menjalankan-aplikasi-lokal)
7. [Cloudflare Tunnel (Opsional)](#cloudflare-tunnel-opsional)
8. [Konfigurasi Marketplace](#konfigurasi-marketplace)
9. [Alur OAuth](#alur-oauth)
10. [Multi-Store & Global Store Selector](#multi-store--global-store-selector)
11. [Mode Mock / Simulasi Koneksi](#mode-mock--simulasi-koneksi)
12. [Data Snapshot & Sinkronisasi](#data-snapshot--sinkronisasi)
13. [Simulasi Alur Lengkap di Shopee Sandbox](#simulasi-alur-lengkap-di-shopee-sandbox)
14. [Definisi Metrik](#definisi-metrik)
15. [Struktur Proyek](#struktur-proyek)
16. [Testing](#testing)
17. [Keamanan](#keamanan)
18. [Keterbatasan Sandbox & API](#keterbatasan-sandbox--api)
19. [Troubleshooting](#troubleshooting)

---

## Fitur

- **Dashboard** — Order Statistics (Total, Pending, Unpaid, Ready to Ship, Shipping, Completed, Cancelled, Return/Refund), Sales Statistics (Total Revenue, Total Sales, Total Items Sold, AOV), Product Statistics (Total, Active, Inactive, Total Variations, Total Stock, Low Stock, Out of Stock), grafik penjualan per tanggal, grafik order per status, produk terlaris, aktivitas order terbaru, dan ringkasan performa per toko.
- **Orders** — daftar semua toko nyata, filter toko/status/tanggal, pencarian Order SN/buyer, sorting, pagination; halaman detail berisi pembeli, produk, SKU & variasi, harga, qty, total bayar, status, pengiriman, resi, rincian ongkir (estimasi & aktual), dan metadata API.
- **Tracking** — pesanan dengan info pengiriman dari Logistics API: resi, kurir, status pengiriman ter-normalisasi, waktu, dan peristiwa tracking. Status tidak pernah dikarang: hanya dipetakan dari nilai `logistics_status` API. Pelacakan resi bisa dilengkapi via RajaOngkir (on-demand, di-cache, dengan batas panggilan harian) dari halaman detail Pelacakan atau Logistics Map.
- **Products** — daftar produk semua toko nyata, filter toko/status, pencarian nama/SKU, pagination; **tambah, ubah, dan hapus produk langsung dari web** (`/products/create`, `/products/{product}/edit`) lengkap dengan varian, harga coret, deskripsi, kategori, status, dan unggah gambar (JPG/PNG/WEBP maks. 2 MB). Halaman detail berisi info produk, harga, variasi/model, SKU, stok asli & stok PO per variasi, status listing, dan gambar. Produk baru disimpan lokal sebagai produk milik toko Shopee nyata (`external_item_id` berawalan `LOCAL-`, `metadata.source = local`) dan tidak dibuat di Shopee. Produk hasil sinkronisasi Shopee juga bisa diubah/dihapus di aplikasi; perlu diketahui sinkronisasi berikutnya dapat memperbarui kembali data produk dari Shopee. Menghapus produk hanya menghapus salinan di aplikasi, bukan di Shopee.
- **Inventory** — total stok asli, total stok PO, ringkasan status (Tersedia, Stok Menipis, Pre-Order, Stok Habis), stok per produk & varian, filter toko/status, pencarian, dan pengaturan stok asli + stok PO per varian lewat tombol **Atur Stok** (`PUT /inventory/variations/{variation}/stock`). Perubahan stok di aplikasi bersifat lokal dan tidak mengubah stok di Shopee. Threshold stok menipis diatur di Settings (`PUT /settings/inventory`). Stok selalu dihitung dari `product_variations` sehingga stok induk tidak pernah dijumlahkan dengan stok varian.
- **Analytics** — Revenue Overview, Total Orders, Total Products Sold, Daily/Weekly/Monthly Sales, Best Selling Products, Store Performance Comparison, dengan rentang tanggal Today, Yesterday, Last 7 Days, Last 30 Days, This Month, dan Custom Range.
- **Connected Stores / Marketplace Connections** — status koneksi, token, sinkronisasi per toko, sinkronisasi manual, refresh token, disconnect.
- **Sync Logs** — riwayat OAuth, refresh token, sinkronisasi data per bagian, error, dan simulasi.
- **Settings** — termasuk ambang batas low stock.
- **Global Store Selector** di topbar — memfilter seluruh halaman commerce per toko atau semua toko nyata.
- **Sinkronisasi otomatis** lewat queue worker + scheduler Laravel (setiap 15 menit) dan **sinkronisasi manual** dari UI/API.

---

## Teknologi

- PHP **8.3+**, Laravel **12.78**
- MySQL **8.x**
- Blade + Tailwind CSS + Alpine.js + Vite (tanpa backend Node/Vue)
- Lucide Icons (`resources/js/icons.js`), font Plus Jakarta Sans & JetBrains Mono (Fontsource)
- Laravel Queue (`database`) & Scheduler

---

## Kebutuhan Sistem

- PHP 8.3 atau lebih baru dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd` (untuk poster simulasi), `fileinfo`, `zip`
- Composer 2.x
- Node.js 20+ dan npm (hanya untuk build aset Vite)
- MySQL 8.x (mis. Laragon/XAMPP) — database `tutax_commerce` dan (untuk testing) `tutax_commerce_testing`

---

## Instalasi

```bash
# 1. Dependensi PHP & JS
composer install
npm install

# 2. Salin konfigurasi environment
copy .env.example .env        # Windows
# cp .env.example .env        # Linux/macOS

# 3. Generate application key
php artisan key:generate

# 4. Buat database di MySQL
#    CREATE DATABASE tutax_commerce CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
#    CREATE DATABASE tutax_commerce_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# 5. Isi kredensial database & marketplace di .env (lihat bagian berikut)

# 6. Jalankan migrasi
php artisan migrate

# 7. Build aset frontend
npm run build
```

> Jangan menjalankan `migrate:fresh` pada database yang sudah berisi koneksi toko nyata (token OAuth tersimpan terenkripsi di database). Untuk pengembangan, `php artisan migrate --force` cukup menjalankan migrasi baru.

---

## Konfigurasi `.env`

| Variabel | Keterangan |
|---|---|
| `APP_NAME`, `APP_URL`, `APP_TIMEZONE` | Nama aplikasi, URL publik (mis. `http://localhost:8000`), zona waktu (`Asia/Jakarta`). Tanggal pesanan mengikuti `create_time` Shopee dan ditampilkan pada timezone ini. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi MySQL. Default pengembangan: `mysql`, `127.0.0.1`, `3306`, `tutax_commerce`, `root`, tanpa password. |
| `QUEUE_CONNECTION` | `database` (disarankan) agar job sinkronisasi berjalan di worker terpisah. |
| `CACHE_STORE`, `SESSION_DRIVER` | `database`. Cache lock per toko dipakai agar sinkronisasi tidak tumpang tindih. |
| `SHOPEE_ENV` | `sandbox` atau `production`. Menentukan base URL API & auth bawaan. |
| `SHOPEE_PARTNER_ID`, `SHOPEE_PARTNER_KEY` | Kredensial aplikasi dari Shopee Open Platform Console. **Rahasia — jangan commit / jangan kirim ke frontend.** |
| `SHOPEE_REDIRECT_URL` | Callback OAuth, default `${APP_URL}/integrations/shopee/callback`. Harus sama persis dengan yang didaftarkan di Partner Center. |
| `SHOPEE_API_BASE_URL` | Sandbox: `https://openplatform.sandbox.test-stable.shopee.sg`; Production: `https://partner.shopeemobile.com`. |
| `SHOPEE_AUTH_BASE_URL` | Sandbox: `https://open.shopee.com/auth` untuk production; Sandbox: `https://open.sandbox.test-stable.shopee.com/auth`. |
| `SHOPEE_MOCK_ENABLED` | `true` mengaktifkan koneksi simulasi (hanya jika `APP_ENV` bukan `production`). |
| `TIKTOK_APP_KEY`, `TIKTOK_APP_SECRET`, `TIKTOK_SERVICE_ID` | Kredensial TikTok Shop Open API (kosongkan jika belum dipakai). |
| `TIKTOK_REDIRECT_URL` | Default `${APP_URL}/integrations/tiktok/callback`. |
| `TIKTOK_API_BASE_URL`, `TIKTOK_AUTH_BASE_URL`, `TIKTOK_TOKEN_BASE_URL` | Default: `https://open-api.tiktokglobalshop.com`, `https://services.tiktokshop.com`, `https://auth.tiktok-shops.com`. |
| `TIKTOK_MOCK_ENABLED` | `true` mengaktifkan koneksi simulasi TikTok (non-production). |
| `RAJAONGKIR_API_KEY` | API key RajaOngkir (Komerce) untuk pelacakan resi on-demand di Pelacakan & Logistics Map. **Rahasia — isi di `.env`, jangan commit.** Kosongkan untuk menonaktifkan tombol pelacakan RajaOngkir. |
| `RAJAONGKIR_DAILY_LIMIT` | Batas panggilan API RajaOngkir per hari (default `150`). Respons sukses di-cache (30 menit; 6 jam bila paket sudah diterima) dan kegagalan di-cache singkat. |

> Jika `SHOPEE_ENV` diganti, sesuaikan juga `SHOPEE_API_BASE_URL` dan `SHOPEE_AUTH_BASE_URL` (atau hapus override tersebut agar memakai default konfigurasi environment).

---

## Menjalankan Aplikasi Lokal

Jalankan tiga proses berikut (terminal terpisah) setelah MySQL aktif:

```bash
# 1. Web server
php artisan serve --host=127.0.0.1 --port=8000

# 2. Queue worker (memproses SyncShopDataJob / SyncAllShopsJob)
php artisan queue:work --tries=1 --sleep=1

# 3. Scheduler (menjalankan sinkronisasi otomatis tiap 15 menit)
php artisan schedule:work
```

Alternatif scheduler di produksi (cron tiap menit):

```cron
* * * * * cd /path/to/threeshop && php artisan schedule:run >> /dev/null 2>&1
```

Akun demo pengembangan dapat dibuat dengan `php artisan db:seed` (lihat seeder; kredensial demo tidak dipakai di produksi). Halaman login: `http://localhost:8000/login`.

### Perintah artisan terkait

| Perintah | Fungsi |
|---|---|
| `php artisan migrate` | Menjalankan migrasi database. |
| `php artisan queue:work --tries=1 --sleep=1` | Memproses job sinkronisasi. |
| `php artisan schedule:work` / `schedule:run` | Menjalankan scheduler (`SyncAllShopsJob` tiap 15 menit). |
| `php artisan tutax:simulate` | Simulasi alur lengkap (tambah produk Sandbox → sinkronisasi → pesanan & tracking simulasi). Lihat [bagian khusus](#simulasi-alur-lengkap-di-shopee-sandbox). |
| `php artisan test` | Menjalankan test suite (database `tutax_commerce_testing`). |

---

## Cloudflare Tunnel (Opsional)

Shopee/TikTok membutuhkan URL callback HTTPS yang dapat diakses publik. Untuk pengembangan lokal:

```bash
cloudflared tunnel --url http://localhost:8000
```

Cloudflared akan memberikan URL publik `https://<nama-acak>.trycloudflare.com`. Lalu:

1. Set `APP_URL=https://<nama-acak>.trycloudflare.com` di `.env`.
2. Set `SHOPEE_REDIRECT_URL=${APP_URL}/integrations/shopee/callback` dan `TIKTOK_REDIRECT_URL=${APP_URL}/integrations/tiktok/callback`.
3. Daftarkan URL callback tersebut di Partner Center Shopee/TikTok.
4. Jalankan `php artisan config:clear` (atau `php artisan config:cache` di produksi) dan restart web server.
5. Middleware sudah mempercayai proxy loopback (`127.0.0.1`, `::1`) agar HTTPS dari tunnel terbaca benar.

> Saat URL tunnel berubah, perbarui kembali `APP_URL`, kredensial redirect URL, dan pendaftaran di Partner Center.

---

## Konfigurasi Marketplace

### Shopee Open Platform

1. Buat aplikasi di Shopee Open Platform Console (mode Sandbox atau Production), catat `Partner ID` dan `Partner Key`.
2. Atur **Redirect URL** ke `${APP_URL}/integrations/shopee/callback`.
3. Isi `.env`: `SHOPEE_ENV`, `SHOPEE_PARTNER_ID`, `SHOPEE_PARTNER_KEY`, `SHOPEE_REDIRECT_URL`, `SHOPEE_PUSH_CALLBACK_URL`, `SHOPEE_API_BASE_URL`, `SHOPEE_AUTH_BASE_URL`.
   - `SHOPEE_PUSH_CALLBACK_URL` default `${APP_URL}/integrations/shopee/push` (harus HTTPS publik). Pendaftarannya bisa dilakukan dari tombol **Daftarkan Callback Push** di halaman Settings atau langsung di Shopee Open Platform Console (Push Mechanism). Endpoint memverifikasi signature `Authorization` (HMAC-SHA256) dan menjadwalkan sinkronisasi data toko saat push diterima.
4. Pastikan aplikasi memiliki izin API yang dipakai aplikasi ini:
   - Auth: `/api/v2/auth/token/get`, `/api/v2/auth/access_token/get`
   - Shop: `/api/v2/shop/get_shop_info`
   - Product: `/api/v2/product/get_item_list`, `get_item_base_info`, `get_model_list`, `get_category`, `add_item`, `/api/v2/media_space/upload_image`
   - Order: `/api/v2/order/get_order_list`, `/api/v2/order/get_order_detail`
   - Logistics: `/api/v2/logistics/get_tracking_number`, `/api/v2/logistics/get_tracking_info`, `/api/v2/logistics/get_channel_list`
5. Buka menu **Marketplace Connections → Hubungkan Shopee** di aplikasi.

### TikTok Shop

1. Buat aplikasi di TikTok Shop Partner Center, catat `App Key`, `App Secret`, dan `Service ID`.
2. Daftarkan Redirect URL `${APP_URL}/integrations/tiktok/callback`.
3. Isi variabel `TIKTOK_*` di `.env`.
4. Integrasi TikTok saat ini terpisah di `TikTokShopService` (OAuth + daftar toko). **Data commerce TikTok belum ditampilkan** di halaman commerce dan toko TikTok dikecualikan dari statistik.

---

## Alur OAuth

1. Pengguna menekan **Hubungkan** di halaman Marketplace Connections. Aplikasi membuat `state` acak 96 hex yang disimpan di database sebagai hash SHA-256 dengan masa berlaku 10 menit, terikat pada user + marketplace + payload mode (`live`/`mock`).
2. Pengguna diarahkan ke halaman otorisasi Shopee/TikTok. Frontend tidak pernah memanggil API marketplace secara langsung.
3. Callback memverifikasi `state` (single-use, belum kedaluwarsa, milik user yang sama), lalu menukar authorization code dengan access token & refresh token.
4. Token disimpan **terenkripsi** (cast `encrypted`) di `oauth_tokens`; tidak pernah dikirim ke frontend maupun dicatat di log.
5. Untuk toko Shopee nyata, `ConnectionManager::complete()` mengambil daftar toko (`shop_id` atau `main_account_id`), menyimpan `shops`, lalu men-dispatch `SyncShopDataJob` untuk sinkronisasi awal.
6. Sebelum setiap panggilan API, `ShopeeAuthService` memastikan access token masih berlaku; jika kedaluwarsa, token di-refresh otomatis. Bila refresh gagal karena masalah otorisasi, koneksi ditandai `needs_reauth` dan pengguna diminta menghubungkan ulang.
7. `disconnect` menghapus koneksi secara lokal (tidak mencabut otorisasi di sisi marketplace).

### Endpoint API aplikasi (dipertahankan)

| Method | Path | Keterangan |
|---|---|---|
| GET | `/api/health` | Cek kesehatan aplikasi & database. |
| GET | `/api/integrations` | Ringkasan integrasi marketplace milik user. |
| GET | `/api/shops` | Daftar toko milik user. |
| POST | `/api/integrations/{marketplace}/connect` | Mulai OAuth (throttle `oauth-connect`). |
| GET | `/integrations/{marketplace}/callback` | Callback OAuth (throttle `oauth-callback`). |
| POST | `/api/integrations/{marketplace}/mock/consent` | Persetujuan mode mock (throttle `mock-consent`). |
| POST | `/api/shops/{shop}/refresh` | Refresh token koneksi toko. |
| DELETE | `/api/shops/{shop}` | Putuskan toko. |
| POST | `/api/shops/{shop}/sync` | Sinkronisasi data satu toko (202 dijadwalkan; 422 untuk toko yang tidak mendukung sync commerce). |
| POST | `/api/sync` | Sinkronisasi semua toko eligible (202; 409 jika tidak ada toko eligible). |
| POST | `/sync` | Sinkronisasi manual dari UI (throttle `api-user`). |

Rate limit: `login` 10/menit, `oauth-connect` 20/menit, `mock-consent` 30/menit, `oauth-callback` 40/menit/IP, `api-user` 120/menit. Semua `/api/*` menggunakan session + CSRF.

---

## Multi-Store & Global Store Selector

- Setiap toko disimpan di `shops` dengan `shop_id` internal sendiri, `external_shop_id` dari marketplace, dan terikat ke koneksi (`marketplace_connection_id`) milik user.
- Semua tabel snapshot commerce (`orders`, `order_items`, `products`, `product_variations`, `order_tracking_events`) memiliki `shop_id`; data selalu difilter berdasarkan toko milik user yang sedang login. Data antar toko tidak tercampur.
- Setiap panggilan API memakai token & konteks toko yang bersangkutan (`access_token` + `shop_id` pada signature Shop API).
- **Global Store Selector** di topbar menyimpan pilihan di session (`tutax.shop_context`), dapat dioverride lewat query `?shop=ID` atau `?shop=all` (divalidasi: hanya `all` atau toko aktif milik user). Endpoint `GET /store/select` memvalidasi `shop_id` dan hanya redirect ke URL internal (parameter `shop` lama dibuang).

---

## Mode Mock / Simulasi Koneksi

- Mock hanya aktif bila flag `SHOPEE_MOCK_ENABLED=true` / `TIKTOK_MOCK_ENABLED=true` **dan** `APP_ENV` bukan `production`.
- Katalog mock Shopee: `shopee-a`, `shopee-b`, `shopee-c` (nama "Toko A/B/C (Simulasi)"); TikTok: `tiktok-a`, `tiktok-b`, `tiktok-c`.
- Persetujuan mock melalui halaman consent `/integrations/{marketplace}/mock/consent` (token mock dibuat lokal, Shopee +4 jam, TikTok +7 hari).
- **Toko mock tidak pernah disinkronkan ke data commerce** dan tidak muncul di statistik Dashboard/Analytics. Halaman commerce menjelaskan bahwa toko simulasi tidak dihitung.

---

## Data Snapshot & Sinkronisasi

Database berfungsi sebagai cache/snapshot; halaman tidak memanggil Shopee API saat dibuka. Sinkronisasi dijalankan lewat job/queue.

### Service Layer

| Service | Tanggung jawab |
|---|---|
| `ShopeeAuthService` | Access token, refresh otomatis, force refresh, enkripsi token. |
| `ShopeeApiClient` | Request Shop API bertanda tangan (HMAC-SHA256), retry/backoff rate limit, refresh paksa + retry sekali saat token ditolak, dukungan multipart upload. |
| `ShopeeOrderService` | `get_order_list` + `get_order_detail`, batas window 15 hari (dipakai window 14 hari), incremental berdasarkan `update_time` + `create_time`, page_size 100, detail batch 50, batas aman 50 halaman/window & 5000 order/sync. Sinkronisasi awal 30 hari. |
| `ShopeeProductService` | `get_item_list` (status `NORMAL`, `UNLIST`, `BANNED`, `DELETED`; `QUEUE` tidak dikirim karena ditolak API), `get_item_base_info` (batch 50), `get_model_list` (bila `has_model`), maksimal 500 item/sync. Stok dari `stock_info_v2.seller_stock[].stock` fallback `summary_info.total_available_stock`. |
| `ShopeeLogisticsService` | `get_tracking_number` lalu `get_tracking_info` untuk order `SHIPPED`/`TO_CONFIRM_RECEIVE` (selalu dicek ulang) dan `COMPLETED`/`TO_RETURN` tanpa event; maks 30 order/sync. Error non-auth per order dicatat di `metadata.tracking_error` tanpa menggagalkan sync; order simulasi dilewati. |
| `ShopeeInventoryService` | Query inventaris dari `product_variations`, indikator stok, threshold pengguna. |
| `ShopeeAnalyticsService` | Agregasi dashboard/analytics (`overview`, `aggregate`, `statusDistribution`). |
| `ShopSyncService` | Orkestrasi sinkronisasi per toko: lock cache `shop-sync:{shopId}` (900 detik), status `running/success/partial/error`, metadata → orders → products → tracking, kegagalan satu bagian tidak menghapus data. |

### Pemetaan status logistik

Status pengiriman hanya dipetakan dari `logistics_status` respons API:

| `logistics_status` Shopee | Status tampilan |
|---|---|
| `LOGISTICS_NOT_INITIALIZED`, `LOGISTICS_PENDING_ARRANGE`, `LOGISTICS_REQUEST_CREATED`, `LOGISTICS_PICKUP_ARRANGE` | Awaiting Shipment |
| `LOGISTICS_PICKUP_DONE`, `LOGISTICS_COLLECTED` | Shipped |
| `LOGISTICS_IN_TRANSIT` | In Transit |
| `LOGISTICS_DELIVERY_DONE` | Delivered |
| `LOGISTICS_DELIVERY_FAILED`, `LOGISTICS_PICKUP_FAILED` | Delivery Failed |
| `LOGISTICS_RETURN_INITIATED`, `LOGISTICS_RETURNING`, `LOGISTICS_RETURNED` | Returned |
| kode lain | Status belum tersedia (label mentah ditampilkan, tidak dikarang) |

### Job & Scheduler

- `SyncShopDataJob` — sinkronisasi satu toko (dipanggil setelah OAuth sukses, sync manual per toko, dan scheduler).
- `SyncAllShopsJob` — dijadwalkan tiap 15 menit di `routes/console.php`; men-dispatch `SyncShopDataJob` per toko eligible.
- Semua hasil dicatat ke `sync_logs` (tanpa token/credential).

### Sinkronisasi manual

- Tombol **Sync** di topbar memanggil `POST /sync`: untuk `all`/kosong men-dispatch `SyncAllShopsJob`; untuk `shop_id` numerik memvalidasi kepemilikan dan `supportsCommerceSync()` lalu men-dispatch `SyncShopDataJob`. Toko mock/TikTok menghasilkan flash peringatan.
- `POST /api/sync` mengembalikan `409` bila tidak ada toko eligible, `202` bila dijadwalkan.

---

## Simulasi Alur Lengkap di Shopee Sandbox

Karena Sandbox Shopee tidak menyediakan API untuk membuat pesanan pembeli, aplikasi menyediakan perintah simulasi yang mendemokan alur **dari menambah produk → sinkronisasi → pesanan masuk → pembayaran → pengiriman → tracking → selesai → analytics**.

```bash
php artisan tutax:simulate
```

Yang dilakukan perintah ini (default, tanpa opsi):

1. **Membuat produk nyata di Shopee Sandbox** melalui `POST /api/v2/media_space/upload_image` (2 gambar poster dibuat lokal dengan GD) lalu `POST /api/v2/product/add_item`. Katalog ada di `App\Support\Demo\SimulationCatalog` (10 produk). Item yang sudah pernah dibuat disimpan di `storage/app/simulation/state.json` sehingga tidak diduplikasi.
   - Di Sandbox saat pengembangan, 6 produk berhasil dibuat (tumbler, termos, totebag, pouch handphone, gelas keramik, sneakers).
   - 4 kategori ditolak karena atribut wajib (mis. `Material`, `Hat Style`) dan `get_attributes` tidak tersedia di Sandbox; produk tersebut otomatis dibuat sebagai **produk simulasi lokal** bertanda `metadata.simulated = 1` (kaos polos, topi baseball, tas selempang, hoodie) lengkap dengan variasi warna/ukuran dan poster di `public/demo/posters/`.
2. **Sinkronisasi Shopee nyata** (`ShopSyncService::syncShop`) untuk menarik 6 produk nyata ke database dan memperbarui status sinkronisasi toko.
3. Menghapus data simulasi lama (bila ada) lalu membuat ulang 4 produk simulasi lokal.
4. **Membuat pesanan simulasi** (default 42 pesanan dalam 30 hari terakhir) dengan sebaran semua status: `COMPLETED`, `TO_CONFIRM_RECEIVE`, `SHIPPED` (sebagian Shipped, sebagian In Transit), `READY_TO_SHIP`, `PROCESSED`, `RETRY_SHIP` (Delivery Failed), `UNPAID`, `CANCELLED`, `TO_RETURN` (Returned). Setiap pesanan berisi item nyata/simulasi, pembeli, alamat, kurir, resi, pembayaran, dan **event tracking berurutan waktu** untuk pesanan yang dikirim. Semua pesanan disimpan dengan `metadata.simulated = 1`.

Opsi:

| Opsi | Keterangan |
|---|---|
| `--shop=ID` | Pilih toko Shopee nyata (wajib bila ada lebih dari satu; default otomatis bila hanya satu). |
| `--days=30` | Rentang hari data pesanan simulasi (1–90). |
| `--orders=42` | Jumlah pesanan simulasi (1–200). |
| `--clear` | Hapus semua pesanan, item, event, dan produk simulasi lokal pada toko. Produk nyata tetap aman. |
| `--fresh` | Hapus lalu buat ulang data simulasi. |
| `--no-sync` | Lewati pembuatan produk Sandbox & panggilan Shopee API; pakai produk yang sudah ada di database + produk simulasi lokal. |

Catatan penting:

- Pesanan, tracking, dan produk simulasi lokal **tidak dibuat di Shopee** dan **tidak muncul di Seller Center**.
- Selama data simulasi ada, seluruh halaman menampilkan banner **Mode simulasi lokal aktif** dengan jumlah pesanan/produk simulasi dan perintah untuk menghapusnya.
- Sinkronisasi nyata berikutnya (manual/scheduler) tidak menimpa atau menghapus data simulasi; `ShopeeLogisticsService` melewati order simulasi agar tidak memanggil API dengan Order SN palsu.
- Pesanan simulasi memakai prefix Order SN `SIM...` sehingga mudah dibedakan dari Order SN Shopee asli.
- Hapus kapan saja: `php artisan tutax:simulate --clear`. Jika ingin menghapus produk yang sudah dibuat di Sandbox, hapus manual lewat Seller Center Sandbox.

Setelah simulasi dijalankan, buka `/dashboard`, `/orders`, `/tracking`, `/products`, `/inventory`, `/analytics`.

---

## Definisi Metrik

Nilai moneter selalu dikelompokkan per mata uang; nominal lintas mata uang tidak dijumlahkan. Format uang memakai `App\Support\Money` (IDR tanpa desimal; key `N/A` diperlakukan sebagai tanpa mata uang).

### Order Statistics (berdasarkan `order_created_at` / `create_time` pada rentang tanggal)

| Metrik | Definisi |
|---|---|
| Total Orders | Semua pesanan pada rentang tanggal, semua status (termasuk belum dibayar, batal, return). |
| Unpaid | Status `UNPAID` (grup `unpaid`). |
| Pending | Grup `pending`: `READY_TO_SHIP`, `PROCESSED`, `RETRY_SHIP`. |
| Ready to Ship | Status mentah `READY_TO_SHIP` saja. |
| Shipping | Grup `shipping`: `SHIPPED`, `TO_CONFIRM_RECEIVE`. |
| Completed | Status `COMPLETED` (grup `completed`). |
| Cancelled | Grup `cancelled`: `IN_CANCEL`, `CANCELLED`. |
| Return / Refund | Status `TO_RETURN` (grup `return`). |
| Lainnya (`other`) | Status yang tidak dikenal; tidak dihitung sebagai penjualan. |

### Sales Statistics & Analytics

| Metrik | Definisi |
|---|---|
| Sales / Successful Orders | Pesanan dengan grup `pending` + `shipping` + `completed` (sudah dibayar dan tidak dibatalkan/return). |
| Total Revenue | Σ `total_amount` pesanan sukses penjualan pada rentang tanggal. **Nilai pesanan (order value), bukan omzet bersih** — komisi, biaya layanan, diskon platform, dan refund di luar data Order API tidak termasuk. |
| Total Items Sold | Σ `items_quantity` pesanan sukses penjualan. |
| AOV | Total Revenue ÷ jumlah pesanan sukses, dihitung per mata uang. |
| Total Sales | Jumlah pesanan sukses penjualan (sama dengan Successful Orders di Analytics). |
| Daily / Weekly / Monthly Sales | Agregasi penjualan sukses per hari, minggu, atau bulan sesuai rentang. |
| Best Selling Products | Produk dengan kuantitas/penjualan tertinggi dari item pesanan sukses. |
| Store Performance Comparison | Perbandingan penjualan & pesanan sukses per toko nyata. |

Pesanan `UNPAID`, `IN_CANCEL`, `CANCELLED`, `TO_RETURN`, dan status tak dikenal **tidak dihitung** sebagai penjualan berhasil.

### Product Statistics (snapshot terkini, bukan per rentang tanggal)

Total Products, Active (`status = active`, yaitu listing `NORMAL` atau produk lokal aktif), Inactive (listing `UNLIST`/`BANNED`/`DELETED` atau produk lokal nonaktif), Total Variations (varian/model non-default), Total Stock (Σ `stock_available`), Total Stok PO (Σ `stock_po`), Low Stock (0 < stok asli ≤ threshold, default 5), Out of Stock (stok asli ≤ 0 **dan** stok PO ≤ 0).

### Inventory & Stok Asli / Stok PO

- Setiap varian memiliki dua kolom stok: **`stock_available` (stok asli)** = barang siap kirim, dan **`stock_po` (stok PO / pre-order)** = stok yang diatur manual dan boleh berapa pun (integer ≥ 0, tidak dibatasi oleh stok asli; maksimum input 1.000.000.000).
- Stok selalu dihitung dari baris `product_variations` (produk tanpa variasi disimpan sebagai satu model default `external_model_id = "0"`). Stok produk induk (`products.stock_available`, `products.stock_po`) adalah total dari baris variannya; tidak pernah menjumlahkan stok induk + stok varian.
- Indikator stok (`ShopeeInventoryService::indicator`): **Tersedia** bila stok asli > threshold; **Stok Menipis** bila 0 < stok asli ≤ threshold; **Pre-Order** bila stok asli ≤ 0 dan stok PO > 0; **Stok Habis** bila stok asli ≤ 0 dan stok PO ≤ 0.
- Threshold stok menipis diatur di **Settings** (`PUT /settings/inventory`, nilai 1–100000) dan disimpan di `user_settings` (`low_stock_threshold`).
- Pada produk hasil sinkronisasi Shopee, `ShopeeProductService::persistProduct` memperbarui `stock_available` dari Shopee tetapi **tidak menimpa `stock_po`**, lalu menghitung ulang total produk. Produk lokal (`LOCAL-*`) tidak disentuh sinkronisasi.
- Perubahan produk dan stok dari halaman web hanya tersimpan di database aplikasi (tidak mengirim perubahan ke Shopee).

### Rentang tanggal

Preset `DateRange`: `today`, `yesterday`, `7d`, `30d` (default), `month`, `custom` (maksimal 366 hari; jika `from` > `to` otomatis ditukar; tanggal tidak valid kembali ke default). Batas hari dihitung pada timezone aplikasi (`Asia/Jakarta`), mencakup seluruh hari terakhir.

---

## Struktur Proyek

```
app/
  Console/Commands/SimulateShopeeCommand.php   # php artisan tutax:simulate
  Http/Controllers/                            # Dashboard, Order, Tracking, Product, Inventory,
                                               # Analytics, StoreContext, Sync, Settings, Api\*
  Http/Requests/                               # Form Request (termasuk InventorySettingsRequest)
  Jobs/SyncShopDataJob.php, SyncAllShopsJob.php
  Models/                                      # User, Shop, Marketplace, Order, OrderItem, Product,
                                               # ProductVariation, OrderTrackingEvent, UserSetting, SyncLog
  Services/Marketplace/                        # ConnectionManager, ShopeeService, TikTokShopService, SyncLogger
  Services/Shopee/                             # ShopeeApiClient, Auth, Order, Product, Logistics,
                                               # Inventory, Analytics, ShopSyncService
  Services/Demo/ShopeeSimulationService.php    # Logika simulasi lokal
  Support/                                     # OrderStatus, Money, DateRange, Demo\ProductPoster, Demo\SimulationCatalog
database/migrations/                           # Skema OAuth, koneksi, toko, log, snapshot commerce, pengaturan
resources/views/                               # Layout, partials, dashboard, orders, tracking, products,
                                               # inventory, analytics, shops, connections, logs, settings
resources/js/                                  # app.js (Alpine, toast, confirm, copy), icons.js (Lucide)
routes/web.php, routes/console.php             # Route web/API & scheduler
tests/                                         # Unit & Feature test
```

### Halaman aplikasi

`/dashboard`, `/orders`, `/orders/{order}`, `/tracking`, `/tracking/{order}`, `/products`, `/products/create`, `/products/{product}`, `/products/{product}/edit`, `/inventory`, `/analytics`, `/shops`, `/connections`, `/logs`, `/settings`.

Gambar produk yang diunggah dari form disimpan di `public/uploads/products/` (tidak di-commit ke Git; folder dibuat otomatis). Hapus/ganti gambar akan menghapus file lama secara otomatis.

---

## Testing

```bash
php artisan test
```

- Database test: `tutax_commerce_testing` (diatur di `phpunit.xml`), `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, session `array`. MySQL harus aktif.
- Test mencakup: pemetaan status order & definisi penjualan, format uang per mata uang, rentang tanggal, halaman login, manajemen produk web (tambah/ubah/hapus produk lokal, varian, unggah gambar, stok asli & PO, indikator Pre-Order/Stok Habis, otorisasi toko lain & toko simulasi), serta simulasi alur penuh (pembuatan produk/varian lokal, pembuatan pesanan semua status, event tracking, isolasi data per toko, dan pembersihan tanpa menghapus produk nyata).

---

## Keamanan

- Token OAuth disimpan terenkripsi di database; `shop_cipher` juga dienkripsi dan disembunyikan dari serialisasi.
- `SHOPEE_PARTNER_KEY`, `TIKTOK_APP_SECRET`, dan token tidak pernah dikirim ke frontend atau ditulis ke log; pesan error/log tidak memuat access token.
- OAuth `state` acak 96 hex, disimpan sebagai hash SHA-256, single-use, kedaluwarsa 10 menit, terikat user + marketplace + mode.
- CSRF aktif untuk seluruh route web & `/api/*` (session-based); rate limiter pada login, connect, mock consent, callback, dan aksi API pengguna.
- Semua query commerce dibatasi `user_id`/toko milik pengguna; validasi kepemilikan toko sebelum sync, ganti konteks toko, dan membuka detail.
- Signature Shop API dihitung di server: `HMAC-SHA256(partner_key, partner_id + path + timestamp [+ access_token + shop_id])`; request publik hanya `partner_id + path + timestamp`.
- Redirect setelah memilih toko hanya diizinkan ke URL internal.

---

## Keterbatasan Sandbox & API

- **Data Sandbox kosong secara default.** Tanpa membuat produk/order, `get_order_list` dan `get_item_list` mengembalikan daftar kosong sehingga halaman commerce menampilkan empty state secara wajar.
- **Pesanan pembeli tidak dapat dibuat lewat API penjual.** Gunakan `php artisan tutax:simulate` untuk mendemokan alur pesanan/tracking secara lokal (ditandai jelas sebagai simulasi).
- **Batas 15 hari Order API.** `get_order_list` hanya mengizinkan rentang `create_time`/`update_time` maksimal 15 hari; sinkronisasi memakai window 14 hari dan pagination.
- **Status listing `QUEUE` ditolak** oleh `get_item_list` (`product.error_param_item_status`), sehingga hanya `NORMAL`, `UNLIST`, `BANNED`, `DELETED` yang dikirim.
- **Kategori & atribut wajib.** Beberapa kategori Sandbox mewajibkan atribut (mis. `Material`, `Hat Style`). API `get_attributes` mengembalikan `api_suspended` (tidak tersedia), sehingga produk pada kategori tersebut gagal dibuat lewat `add_item` dan pada simulasi otomatis memakai produk lokal. Kategori leaf juga wajib (kategori non-leaf ditolak: `should use leaf category`); `get_category` mengembalikan `response.category_list`.
- **Variasi via `add_item`.** Pada pengujian Sandbox, payload `tier_variation` + `model` diterima tetapi item tersimpan sebagai produk tanpa model (`has_model = false`); variasi produk nyata mengikuti apa yang benar-benar dikembalikan API. Variasi pada simulasi berasal dari produk simulasi lokal.
- **Logistics API** untuk order dummy/tidak ada menghasilkan `logistics.invalid_error`; status pengiriman hanya diisi dari respons API nyata.
- **Format respons `get_item_list` memakai key `item`**, `get_category` memakai `category_list`, `get_model_list` memakai `model` & `tier_variation`; parser menerima key resmi tersebut (serta `items` untuk kompatibilitas).
- **`add_item` membutuhkan minimal 2 gambar** (maks 9), `brand`, `logistic_info` (`logistic_id`), `seller_stock`, `condition`, dan `item_status`.
- **Biaya & omzet bersih** (komisi, biaya layanan, refund) tidak tersedia di Order API sehingga Total Revenue adalah nilai pesanan.
- **Toko mock & TikTok** tidak termasuk data commerce yang ditampilkan.
- **Token Sandbox** dapat kedaluwarsa; aplikasi me-refresh otomatis memakai refresh token, dan bila gagal koneksi ditandai `needs_reauth` untuk diotorisasi ulang.

---

## Troubleshooting

| Gejala | Penyebab & solusi |
|---|---|
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL belum berjalan. Nyalakan MySQL (mis. Laragon) sebelum `php artisan serve`, `queue:work`, dan `schedule:work`. |
| Perubahan `.env` tidak terbaca | Jalankan `php artisan config:clear` (atau `config:cache`). Restart worker/scheduler bila memakai `config:cache`. |
| Sinkronisasi tidak berjalan setelah tombol Sync | Pastikan `QUEUE_CONNECTION=database` dan `php artisan queue:work --tries=1 --sleep=1` berjalan. Cek `sync_logs` dan `storage/logs/laravel.log`. |
| Scheduler tidak jalan | Jalankan `php artisan schedule:work` di terminal terpisah, atau pasang cron `schedule:run` tiap menit. |
| Dashboard kosong padahal toko terhubung | Sandbox tanpa produk/order memang kosong, atau data belum disinkronkan. Jalankan Sync, atau `php artisan tutax:simulate` untuk demo. |
| Koneksi berstatus `needs_reauth` | Refresh token gagal/kedaluwarsa. Buka Marketplace Connections lalu hubungkan ulang toko. |
| Callback OAuth gagal / `invalid_state` | `state` kedaluwarsa (>10 menit), sudah dipakai, atau user berbeda. Ulangi proses connect. Pastikan `SHOPEE_REDIRECT_URL` sama persis dengan yang terdaftar di Partner Center. |
| Callback tidak bisa diakses dari Shopee | Gunakan Cloudflare Tunnel/HTTPS dan perbarui `APP_URL` + redirect URL di `.env` dan Partner Center. |
| Produk gagal dibuat saat simulasi | Kategori Sandbox mewajibkan atribut (`Material`, dll.). Produk otomatis diganti versi simulasi lokal; lihat pesan di output perintah. |
| Simulasi tidak menghapus produk nyata? | Itu memang benar. `--clear` hanya menghapus data bertanda `metadata.simulated = 1`. Produk yang sudah dibuat di Sandbox harus dihapus manual di Seller Center Sandbox. |
| Gambar poster simulasi tidak tampil | Pastikan `public/demo/posters/` ada dan dapat diakses; jalankan ulang `php artisan tutax:simulate --no-sync` untuk membuat ulang poster. |
| Perintah PowerShell menampilkan karakter aneh | Beberapa file memakai UTF-8 (simbol seperti Σ/·); tampilan console Windows dapat berbeda. File tetap valid. Gunakan `read`/editor UTF-8. |
