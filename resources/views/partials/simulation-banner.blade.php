@auth
    @php
        $simulationNotice = \App\Services\Demo\ShopeeSimulationService::noticeForUser((int) auth()->id());
    @endphp

    @if ($simulationNotice)
        <div class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-300/80 bg-amber-50 px-4 py-3.5 text-amber-950 shadow-sm" role="status">
            <span class="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-700 ring-1 ring-inset ring-amber-600/15">
                <i data-lucide="flask-conical" class="h-4 w-4" aria-hidden="true"></i>
            </span>
            <div class="min-w-0 flex-1 text-[13px] leading-relaxed">
                <p class="font-semibold text-amber-950">Mode simulasi lokal aktif</p>
                <p class="mt-0.5 text-amber-900/90">
                    <strong>{{ number_format($simulationNotice['orders'], 0, ',', '.') }}</strong> pesanan simulasi
                    @if ($simulationNotice['products'] > 0)
                        dan <strong>{{ number_format($simulationNotice['products'], 0, ',', '.') }}</strong> produk simulasi lokal
                    @endif
                    tersimpan untuk pengujian alur (bukan hasil sinkronisasi Shopee Order API). Produk nyata tetap ditarik melalui API.
                </p>
                <p class="mt-1 text-amber-900/80">
                    Hapus data simulasi:
                    <code class="rounded-md bg-white/80 px-1.5 py-0.5 font-mono text-[12px] text-amber-950 ring-1 ring-inset ring-amber-600/15">php artisan tutax:simulate --clear</code>
                </p>
            </div>
        </div>
    @endif
@endauth
