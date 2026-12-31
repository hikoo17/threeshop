@extends('layouts.app')

@section('title', 'Detail Transaksi Stok')
@section('subtitle', 'Dokumentasi, perubahan stok, dan audit transaksi')

@php
    $d = $detail;
    $fmt = fn ($value) => 'Rp' . number_format((float) $value, 0, ',', '.');
    $num = fn ($value) => number_format((int) $value, 0, ',', '.');
    $formatSize = function ($bytes) {
        $bytes = (int) $bytes;
        if ($bytes <= 0) {
            return '';
        }
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 2, ',', '.') . ' MB'
            : max(1, (int) round($bytes / 1024)) . ' KB';
    };
    $changeLabels = [
        'transaction_category' => 'Kategori transaksi',
        'quantity' => 'Jumlah',
        'discount' => 'Diskon',
        'extra_cost' => 'Biaya tambahan',
        'attachments' => 'Lampiran',
        'stock_before' => 'Stok sebelum',
        'stock_after' => 'Stok sesudah',
        'reference_no' => 'Referensi',
        'supplier_name' => 'Supplier',
        'purchase_order_no' => 'No. PO',
        'note' => 'Catatan',
    ];
@endphp

@section('content')
    <div
        class="mx-auto max-w-7xl space-y-5"
        x-data="movementDetailPage({
            updateUrl: @js(route('stock.movements.update', $movement->id)),
            cancelUrl: @js(route('stock.movements.cancel', $movement->id)),
            correction: @js($d['correction']),
        })"
    >
        <x-ui.breadcrumb :items="[
            ['label' => 'Stok', 'url' => route('stock.index')],
            ['label' => 'Riwayat Stok', 'url' => route('stock.history')],
            ['label' => $d['transaction_no']],
        ]" />

        <section class="card overflow-hidden">
            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-start sm:justify-between sm:p-6">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold {{ $d['type'] === 'in' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700' }}">
                            {{ $d['type_label'] }}
                        </span>
                        <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-bold {{ $d['status'] === 'cancelled' ? 'bg-red-50 text-red-700' : ($d['status'] === 'corrected' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">
                            {{ $d['status_label'] }}
                        </span>
                        <span class="text-xs text-ink-500">{{ $d['category_label'] }}</span>
                    </div>
                    <h1 class="mt-3 break-all text-xl font-extrabold text-ink-900 sm:text-2xl">{{ $d['transaction_no'] }}</h1>
                    <p class="mt-1 text-xs text-ink-500">{{ $d['occurred_at_label'] }} · {{ $d['source_label'] }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($d['can_correct'])
                        <button type="button" @click="openCorrection()" class="btn btn-sm bg-amber-500 text-white shadow-sm hover:bg-amber-600 focus-visible:ring-amber-400">
                            <i data-lucide="pencil" class="h-3.5 w-3.5" aria-hidden="true"></i>
                            Koreksi
                        </button>
                    @endif
                    @if ($d['can_cancel'])
                        <button type="button" @click="openCancel()" class="btn btn-danger btn-sm">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="h-3.5 w-3.5" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"></circle>
                                <path d="m4.9 4.9 14.2 14.2"></path>
                            </svg>
                            Batalkan
                        </button>
                    @endif
                </div>
            </div>
        </section>

        @if ($d['status'] === 'cancelled')
            <div class="rounded-xl border border-red-200 bg-red-50/70 px-4 py-3 text-xs text-red-800">
                <p class="font-bold">Transaksi dibatalkan</p>
                <p class="mt-1">{{ $d['cancelled']['reason'] ? 'Alasan: '.$d['cancelled']['reason'] : '' }}</p>
                <p class="mt-0.5 text-[11px] text-red-600">{{ collect([$d['cancelled']['by'], $d['cancelled']['at']])->filter()->join(' · ') }}</p>
            </div>
        @endif

        @if ($d['status'] === 'corrected')
            <div class="rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-900">
                <p class="font-bold">Transaksi dikoreksi</p>
                <p class="mt-1">{{ $d['corrected']['reason'] ? 'Alasan: '.$d['corrected']['reason'] : '' }}</p>
                <p class="mt-0.5 text-[11px] text-amber-700">{{ collect([$d['corrected']['by'], $d['corrected']['at']])->filter()->join(' · ') }}</p>
            </div>
        @endif

        <div class="grid gap-5 lg:grid-cols-3">
            <div class="min-w-0 space-y-5 lg:col-span-2">
                <section class="card p-4 sm:p-5">
                    <h2 class="section-title">Informasi Produk</h2>
                    <div class="mt-3 flex items-start gap-3">
                        @if ($d['product']['image_url'])
                            <img src="{{ $d['product']['image_url'] }}" alt="{{ $d['product']['name'] }}" class="h-20 w-20 shrink-0 rounded-xl border border-ink-200 bg-ink-50 object-cover" referrerpolicy="no-referrer">
                        @else
                            <span class="flex h-20 w-20 shrink-0 items-center justify-center rounded-xl border border-ink-200 bg-ink-50 text-ink-400">
                                <i data-lucide="package" class="h-6 w-6" aria-hidden="true"></i>
                            </span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="break-words text-sm font-extrabold text-ink-900">
                                @if ($d['product']['id'])
                                    <a href="{{ route('products.show', $d['product']['id']) }}" class="hover:text-forest-700 hover:underline">{{ $d['product']['name'] }}</a>
                                @else
                                    {{ $d['product']['name'] }}
                                @endif
                            </p>
                            <p class="mt-1 text-xs text-ink-500">{{ $d['variation']['name'] }}@if (! empty($d['product']['sku'])) &middot; SKU {{ $d['product']['sku'] }}@endif</p>
                            <p class="mt-1 text-[11px] text-ink-500">Gudang: {{ $d['warehouse'] }}@if ($d['variation']['min_stock'] !== null) · Min. stok: {{ $num($d['variation']['min_stock']) }}@endif</p>
                        </div>
                    </div>
                </section>

                <section class="card p-4 sm:p-5">
                    <h2 class="section-title">Perubahan Stok</h2>
                    <div class="mt-3 grid grid-cols-3 gap-3">
                        <div class="rounded-xl border border-ink-200 bg-ink-50/50 p-3 text-center">
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-ink-400">Stok Sebelum</p>
                            <p class="mt-1 text-xl font-extrabold text-ink-900">{{ $d['stock']['has_snapshot'] ? $num($d['stock']['before']) : '—' }}</p>
                        </div>
                        <div class="rounded-xl border p-3 text-center {{ $d['type'] === 'in' ? 'border-emerald-200 bg-emerald-50/60' : 'border-red-200 bg-red-50/60' }}">
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-ink-400">{{ $d['type'] === 'in' ? 'Jumlah Masuk' : 'Jumlah Keluar' }}</p>
                            <p class="mt-1 text-xl font-extrabold {{ $d['type'] === 'in' ? 'text-emerald-700' : 'text-red-600' }}">
                                {{ $d['stock']['delta'] > 0 ? '+' : ($d['stock']['delta'] < 0 ? '-' : '') }}{{ $num(abs($d['stock']['delta'])) }}
                            </p>
                        </div>
                        <div class="rounded-xl border border-ink-200 bg-ink-50/50 p-3 text-center">
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-ink-400">Stok Sesudah</p>
                            <p class="mt-1 text-xl font-extrabold text-ink-900">{{ $d['stock']['has_snapshot'] ? $num($d['stock']['after']) : '—' }}</p>
                        </div>
                    </div>
                    @if (! $d['stock']['affects_stock'])
                        <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-[11px] text-amber-800">Transaksi ini dicatat untuk audit dan tidak mengubah stok tersedia.</p>
                    @endif
                </section>

                <section class="card p-4 sm:p-5">
                    <h2 class="section-title">Informasi Transaksi</h2>
                    <dl class="mt-3 grid gap-x-5 gap-y-3 text-xs sm:grid-cols-2">
                        <div><dt class="text-ink-400">Tanggal Transaksi</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $d['occurred_at_label'] ?: '—' }}</dd></div>
                        <div><dt class="text-ink-400">Waktu Pencatatan</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $d['created_at_label'] ?: '—' }}</dd></div>
                        <div><dt class="text-ink-400">Sumber</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $d['source_label'] ?: '—' }}</dd></div>
                        <div><dt class="text-ink-400">Kanal / Marketplace</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $d['channel'] ?: '—' }}</dd></div>
                        <div><dt class="text-ink-400">Nomor Referensi</dt><dd class="mt-0.5 break-all font-semibold text-ink-800">{{ $d['reference_no'] ?: '—' }}</dd></div>
                        @if ($d['supplier_name'])
                            <div><dt class="text-ink-400">Supplier</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $d['supplier_name'] }}</dd></div>
                        @endif
                        @if ($d['purchase_order_no'])
                            <div><dt class="text-ink-400">No. Purchase Order</dt><dd class="mt-0.5 font-semibold text-ink-800">{{ $d['purchase_order_no'] }}</dd></div>
                        @endif
                        @if ($d['note'])
                            <div class="sm:col-span-2"><dt class="text-ink-400">Catatan</dt><dd class="mt-0.5 whitespace-pre-line font-semibold text-ink-800">{{ $d['note'] }}</dd></div>
                        @endif
                    </dl>
                </section>

                <section class="card p-4 sm:p-5">
                    <h2 class="section-title">Dokumentasi Transaksi</h2>
                    @if (count($d['attachments']) === 0)
                        <p class="mt-3 rounded-xl border border-dashed border-ink-200 px-4 py-6 text-center text-xs text-ink-500">Tidak ada dokumentasi pada transaksi ini.</p>
                    @else
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            @foreach ($d['attachments'] as $attachment)
                                <div class="flex items-center gap-3 rounded-xl border border-ink-200/70 p-3">
                                    @if ($attachment['is_image'])
                                        <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener" class="h-16 w-16 shrink-0 overflow-hidden rounded-lg border border-ink-200 bg-ink-50">
                                            <img src="{{ $attachment['url'] }}" alt="{{ $attachment['name'] }}" class="h-full w-full object-cover">
                                        </a>
                                    @else
                                        <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg border border-ink-200 bg-ink-50 text-ink-500">
                                            <i data-lucide="file-text" class="h-6 w-6" aria-hidden="true"></i>
                                        </span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <p class="break-all text-xs font-semibold text-ink-900">{{ $attachment['name'] }}</p>
                                        <p class="mt-0.5 text-[10px] uppercase text-ink-400">{{ $attachment['extension'] ?: $attachment['mime_type'] }}@if ($attachment['size']) · {{ $formatSize($attachment['size']) }}@endif</p>
                                        <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                                            <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener" class="text-forest-700 hover:underline">Buka</a>
                                            <a href="{{ $attachment['download_url'] }}" class="text-ink-500 hover:underline">Unduh</a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>

            <div class="min-w-0 space-y-5">
                <section class="card p-4 sm:p-5">
                    <h2 class="section-title">Informasi Keuangan</h2>
                    <dl class="mt-3 space-y-2.5 text-xs">
                        @if ($d['finance']['is_purchase'])
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Supplier</dt><dd class="text-right font-semibold text-ink-800">{{ $d['finance']['supplier'] ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Harga beli satuan</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['unit_cost']) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Jumlah</dt><dd class="font-semibold text-ink-800">{{ $num($d['stock']['quantity']) }}</dd></div>
                            @if ($d['finance']['discount'] > 0)
                                <div class="flex justify-between gap-4"><dt class="text-ink-500">Diskon</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['discount']) }}</dd></div>
                            @endif
                            @if ($d['finance']['extra_cost'] > 0)
                                <div class="flex justify-between gap-4"><dt class="text-ink-500">Biaya tambahan</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['extra_cost']) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-4 border-t border-ink-200/70 pt-2"><dt class="font-semibold text-ink-700">Total pembelian</dt><dd class="text-sm font-extrabold text-ink-900">{{ $fmt($d['finance']['total_amount']) }}</dd></div>
                        @elseif ($d['finance']['is_sale'])
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Harga jual satuan</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['unit_price']) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Jumlah</dt><dd class="font-semibold text-ink-800">{{ $num($d['stock']['quantity']) }}</dd></div>
                            @if ($d['finance']['discount'] > 0)
                                <div class="flex justify-between gap-4"><dt class="text-ink-500">Diskon</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['discount']) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-4 border-t border-ink-200/70 pt-2"><dt class="font-semibold text-ink-700">Total penjualan</dt><dd class="text-sm font-extrabold text-ink-900">{{ $fmt($d['finance']['total_amount']) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">HPP per unit</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['unit_cost']) }}</dd></div>
                            <div class="flex justify-between gap-4"><dt class="text-ink-500">Total HPP</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['total_cost']) }}</dd></div>
                        @else
                            @if ($d['type'] === 'out')
                                <div class="flex justify-between gap-4"><dt class="text-ink-500">Nilai HPP keluar</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['total_cost']) }}</dd></div>
                            @endif
                            @if ($d['type'] === 'in' && $d['finance']['total_amount'] > 0)
                                <div class="flex justify-between gap-4"><dt class="text-ink-500">Nilai persediaan</dt><dd class="font-semibold text-ink-800">{{ $fmt($d['finance']['total_amount']) }}</dd></div>
                            @endif
                            @if ($d['finance']['reason'])
                                <div class="flex justify-between gap-4"><dt class="text-ink-500">Alasan</dt><dd class="max-w-[60%] text-right font-semibold text-ink-800">{{ $d['finance']['reason'] }}</dd></div>
                            @endif
                        @endif
                    </dl>
                </section>

                <section class="card p-4 sm:p-5">
                    <h2 class="section-title">Aktivitas Transaksi</h2>
                    <ol class="mt-4 space-y-4 border-l border-ink-200 pl-4">
                        @foreach ($d['activity'] as $item)
                            <li class="relative">
                                <span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full border-2 border-white {{ $item['action'] === 'cancelled' ? 'bg-red-500' : ($item['action'] === 'corrected' ? 'bg-amber-500' : 'bg-emerald-500') }}"></span>
                                <p class="text-xs font-bold text-ink-900">{{ $item['action_label'] }}</p>
                                <p class="mt-0.5 text-[11px] text-ink-500">{{ $item['user_name'] }} · {{ $item['created_at_label'] }}</p>
                                @if ($item['reason'])
                                    <p class="mt-1 text-[11px] text-ink-600">Alasan: {{ $item['reason'] }}</p>
                                @endif
                                @if (! empty($item['changes']))
                                    <ul class="mt-1 space-y-0.5 text-[10px] text-ink-500">
                                        @foreach ($item['changes'] as $key => $change)
                                            @php
                                                $label = $changeLabels[$key] ?? $key;
                                                $before = $change['before'] ?? null;
                                                $after = $change['after'] ?? null;
                                                $line = ($before === null || $before === '')
                                                    ? $label.': '.($after ?? '—')
                                                    : $label.': '.$before.' → '.($after ?? '—');
                                            @endphp
                                            <li>{{ $line }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
            </div>
        </div>

        {{-- Modal koreksi transaksi --}}
        <div
            x-show="correctionOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-[80] flex items-center justify-center bg-ink-950/50 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="correction-title"
            @keydown.escape.window="if (correctionOpen) closeCorrection()"
        >
            <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-ink-200 bg-white shadow-pop" @click.stop>
                <div class="flex items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                    <div>
                        <h2 id="correction-title" class="text-base font-bold text-ink-900">Koreksi Transaksi</h2>
                        <p class="mt-0.5 text-xs text-ink-500">Perubahan akan tercatat di audit trail.</p>
                    </div>
                    <button type="button" @click="closeCorrection()" class="btn btn-ghost btn-icon" aria-label="Tutup modal koreksi">
                        <i data-lucide="x" class="h-4 w-4" aria-hidden="true"></i>
                    </button>
                </div>

                <form @submit.prevent="submitCorrection()" class="space-y-4 p-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="correction-category" class="label">Kategori Transaksi</label>
                            <select id="correction-category" x-model="correctionForm.transaction_category" class="input">
                                @foreach ($allowedCategories as $categoryOption)
                                    <option value="{{ $categoryOption }}">{{ $categoryLabels[$categoryOption] ?? $categoryOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="correction-quantity" class="label">Jumlah</label>
                            <input id="correction-quantity" type="number" min="1" step="1" x-model.number="correctionForm.quantity" class="input tabular-nums">
                        </div>
                        <div>
                            <label for="correction-reference" class="label">Nomor Referensi</label>
                            <input id="correction-reference" type="text" maxlength="191" x-model="correctionForm.reference_no" class="input">
                        </div>
                        <div>
                            <label for="correction-supplier" class="label">Supplier</label>
                            <input id="correction-supplier" type="text" maxlength="191" x-model="correctionForm.supplier_name" class="input">
                        </div>
                        <div>
                            <label for="correction-po" class="label">No. Purchase Order</label>
                            <input id="correction-po" type="text" maxlength="191" x-model="correctionForm.purchase_order_no" class="input">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="correction-discount" class="label">Diskon</label>
                                <input id="correction-discount" type="number" min="0" step="0.01" x-model.number="correctionForm.discount" class="input tabular-nums">
                            </div>
                            <div>
                                <label for="correction-extra-cost" class="label">Biaya Tambahan</label>
                                <input id="correction-extra-cost" type="number" min="0" step="0.01" x-model.number="correctionForm.extra_cost" class="input tabular-nums">
                            </div>
                        </div>
                    </div>
                    <div>
                        <label for="correction-note" class="label">Catatan</label>
                        <textarea id="correction-note" rows="2" maxlength="500" x-model="correctionForm.note" class="input resize-y"></textarea>
                    </div>
                    <div>
                        <label class="label">Lampiran</label>
                        <div class="space-y-2">
                            @foreach ($d['attachments'] as $attachment)
                                <div class="flex items-center justify-between gap-3 rounded-lg border border-ink-200 bg-ink-50/60 px-3 py-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-ink-800">{{ $attachment['name'] }}</p>
                                        <p class="text-[10px] uppercase text-ink-400">{{ $attachment['extension'] ?: $attachment['mime_type'] }}</p>
                                    </div>
                                    @if ($attachment['id'])
                                        <label class="flex shrink-0 cursor-pointer items-center gap-1.5 text-[11px] font-semibold text-red-600">
                                            <input type="checkbox" value="{{ $attachment['id'] }}" x-model="correctionForm.remove_attachments" class="h-3.5 w-3.5 rounded border-ink-300 text-red-600 focus:ring-red-500">
                                            Hapus
                                        </label>
                                    @else
                                        <span class="shrink-0 text-[10px] text-ink-400">Lampiran lama</span>
                                    @endif
                                </div>
                            @endforeach
                            <input id="correction-attachments" type="file" x-ref="correctionAttachments" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" @change="correctionFiles = Array.from($event.target.files || [])" class="block w-full cursor-pointer text-xs text-ink-500 file:mr-3 file:rounded-lg file:border-0 file:bg-forest-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-forest-700 hover:file:bg-forest-100">
                            <p class="text-[10px] text-ink-400">Tambah lampiran baru (maksimal 3 file total, JPG/PNG/WebP/PDF maks. 4 MB).</p>
                            <p x-show="correctionFiles.length > 0" x-text="correctionFiles.map((file) => file.name).join(', ')" class="break-all text-[11px] font-medium text-forest-700"></p>
                        </div>
                    </div>
                    <div>
                        <label for="correction-reason" class="label">Alasan Koreksi <span class="font-normal text-red-600">*</span></label>
                        <textarea id="correction-reason" rows="2" maxlength="500" required x-model="correctionForm.correction_reason" placeholder="Contoh: kesalahan jumlah penerimaan" class="input resize-y"></textarea>
                    </div>
                    <p x-show="correctionError" x-text="correctionError" class="rounded-lg bg-red-50 px-3 py-2 text-xs font-medium text-red-700"></p>
                    <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                        <button type="button" @click="closeCorrection()" class="btn btn-secondary btn-sm">Batal</button>
                        <button type="submit" class="btn btn-sm bg-amber-500 text-white shadow-sm hover:bg-amber-600 focus-visible:ring-amber-400" :disabled="correctionSaving">
                            <span x-show="!correctionSaving">Simpan Koreksi</span>
                            <span x-show="correctionSaving">Menyimpan...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function movementDetailPage(config) {
            const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

            const freshCorrection = () => ({
                transaction_category: config.correction?.transaction_category ?? '',
                quantity: config.correction?.quantity ?? '',
                reference_no: config.correction?.reference_no ?? '',
                supplier_name: config.correction?.supplier_name ?? '',
                purchase_order_no: config.correction?.purchase_order_no ?? '',
                discount: config.correction?.discount ?? 0,
                extra_cost: config.correction?.extra_cost ?? 0,
                note: config.correction?.note ?? '',
                correction_reason: '',
                remove_attachments: [],
            });

            return {
                correctionOpen: false,
                correctionSaving: false,
                correctionError: '',
                correctionForm: freshCorrection(),
                correctionFiles: [],

                openCorrection() {
                    this.correctionForm = freshCorrection();
                    this.correctionFiles = [];
                    this.correctionError = '';
                    if (this.$refs.correctionAttachments) this.$refs.correctionAttachments.value = '';
                    this.correctionOpen = true;
                },

                closeCorrection() {
                    if (this.correctionSaving) return;
                    this.correctionOpen = false;
                },

                async submitCorrection() {
                    if (!this.correctionForm.correction_reason?.trim()) {
                        this.correctionError = 'Alasan koreksi wajib diisi.';
                        return;
                    }

                    this.correctionSaving = true;
                    this.correctionError = '';

                    try {
                        const formData = new FormData();
                        formData.append('_method', 'PUT');
                        formData.append('correction_reason', this.correctionForm.correction_reason.trim());
                        formData.append('transaction_category', this.correctionForm.transaction_category || '');
                        formData.append('quantity', Number(this.correctionForm.quantity) || '');
                        formData.append('reference_no', this.correctionForm.reference_no ?? '');
                        formData.append('supplier_name', this.correctionForm.supplier_name ?? '');
                        formData.append('purchase_order_no', this.correctionForm.purchase_order_no ?? '');
                        formData.append('discount', Number(this.correctionForm.discount) || 0);
                        formData.append('extra_cost', Number(this.correctionForm.extra_cost) || 0);
                        formData.append('note', this.correctionForm.note ?? '');
                        (this.correctionForm.remove_attachments || []).forEach((id) => formData.append('remove_attachments[]', id));
                        Array.from(this.$refs.correctionAttachments?.files || []).forEach((file) => formData.append('attachments[]', file));

                        const response = await fetch(config.updateUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf(),
                            },
                            body: formData,
                        });
                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                            throw new Error(firstError || data.message || 'Gagal mengoreksi transaksi.');
                        }

                        await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message || 'Transaksi dikoreksi.', confirmButtonColor: '#d97706' });
                        window.location.reload();
                    } catch (error) {
                        this.correctionError = error.message || 'Gagal mengoreksi transaksi.';
                    } finally {
                        this.correctionSaving = false;
                    }
                },

                async openCancel() {
                    const result = await Swal.fire({
                        icon: 'warning',
                        title: 'Batalkan transaksi?',
                        text: 'Stok akan disesuaikan dan riwayat transaksi tetap tersimpan dengan status dibatalkan.',
                        input: 'textarea',
                        inputPlaceholder: 'Tulis alasan pembatalan...',
                        inputValidator: (value) => (!value || !value.trim() ? 'Alasan pembatalan wajib diisi.' : undefined),
                        showCancelButton: true,
                        confirmButtonText: 'Ya, batalkan',
                        cancelButtonText: 'Batal',
                        confirmButtonColor: '#dc2626',
                        cancelButtonColor: '#64748b',
                        reverseButtons: true,
                    });

                    if (!result.isConfirmed || !result.value) return;

                    try {
                        const response = await fetch(config.cancelUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': csrf(),
                            },
                            body: JSON.stringify({ reason: result.value }),
                        });
                        const data = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            const firstError = data.errors ? Object.values(data.errors).flat()[0] : null;
                            throw new Error(firstError || data.message || 'Gagal membatalkan transaksi.');
                        }

                        await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message || 'Transaksi dibatalkan.', confirmButtonColor: '#1d4ed8' });
                        window.location.reload();
                    } catch (error) {
                        await Swal.fire({ icon: 'error', title: 'Gagal', text: error.message || 'Gagal membatalkan transaksi.', confirmButtonColor: '#1d4ed8' });
                    }
                },
            };
        }
    </script>
@endpush
