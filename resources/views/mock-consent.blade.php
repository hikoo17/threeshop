@extends('layouts.guest')

@section('title', 'Otorisasi Simulasi '.$label)

@section('content')
    @php
        $isShopee = $marketplace->code === 'shopee';
        $tile = $isShopee
            ? 'bg-orange-50 text-orange-600 ring-orange-600/10'
            : 'bg-ink-900 text-zest-300 ring-ink-900/10';
        $marketIcon = $isShopee ? 'shopping-bag' : 'zap';
        $selectedShops = array_map('strval', (array) old('shops', array_keys($catalog)));
        $sellerLabels = [
            'LOCAL' => 'Penjual lokal',
            'CROSS_BORDER' => 'Penjual lintas batas',
        ];
    @endphp

    {{-- Banner simulasi: harus jelas terlihat bahwa ini bukan koneksi nyata --}}
    <div class="rounded-2xl border border-violet-300/80 bg-violet-50 p-4 text-violet-950 shadow-xs" role="note">
        <div class="flex items-start gap-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-violet-700 ring-1 ring-inset ring-violet-500/20">
                <i data-lucide="flask-conical" class="h-[18px] w-[18px]" aria-hidden="true"></i>
            </span>
            <div class="min-w-0 text-xs leading-relaxed">
                <p class="text-[13px] font-bold">Mode simulasi &mdash; bukan koneksi nyata</p>
                <p class="mt-1 text-violet-900/80">
                    Halaman ini menggantikan layar otorisasi {{ $label }} untuk pengembangan. Tidak ada permintaan yang dikirim ke
                    {{ $label }}. Toko dan token yang dibuat hanyalah data simulasi yang disimpan di database lokal Anda.
                </p>
            </div>
        </div>
    </div>

    {{-- Header --}}
    <div class="mt-7">
        <div class="flex items-center gap-3.5">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl ring-1 ring-inset {{ $tile }}">
                <i data-lucide="{{ $marketIcon }}" class="h-6 w-6" aria-hidden="true"></i>
            </span>
            <div class="min-w-0">
                <p class="eyebrow">Otorisasi simulasi</p>
                <h1 class="mt-0.5 text-xl font-extrabold tracking-tight text-ink-900 sm:text-2xl">{{ $label }}</h1>
            </div>
        </div>
        <p class="mt-4 text-sm leading-relaxed text-ink-500">
            Pilih toko simulasi yang akan dihubungkan ke akun Tutax Commerce Anda. Setelah disetujui, alur berlanjut ke callback
            internal dan koneksi simulasi disimpan seperti koneksi nyata.
        </p>
    </div>

    {{-- Detail sesi --}}
    <dl class="mt-5 grid gap-3 rounded-2xl border border-ink-200/70 bg-white p-4 text-xs shadow-xs">
        <div class="flex items-start justify-between gap-4">
            <dt class="text-ink-500">Akun yang mengotorisasi</dt>
            <dd class="text-right font-semibold text-ink-900">{{ $accountName }}</dd>
        </div>
        <div class="flex items-start justify-between gap-4">
            <dt class="text-ink-500">Aplikasi</dt>
            <dd class="text-right font-semibold text-ink-900">Tutax Commerce</dd>
        </div>
        <div class="flex items-start justify-between gap-4">
            <dt class="text-ink-500">Sesi berlaku hingga</dt>
            <dd class="text-right font-semibold text-ink-900">
                <x-ui.datetime :value="$expiresAt" />
                <span class="block text-[11px] font-normal text-ink-500"><x-ui.datetime :value="$expiresAt" relative /></span>
            </dd>
        </div>
        <div class="flex items-start justify-between gap-4">
            <dt class="shrink-0 text-ink-500">State OAuth</dt>
            <dd class="mono min-w-0 break-all text-right text-[11px] font-medium text-ink-700" title="Nilai state hanya dikirim ke halaman ini dan callback internal">{{ \Illuminate\Support\Str::limit($rawState, 26, '…') }}</dd>
        </div>
    </dl>

    {{-- Form consent --}}
    <form method="POST" action="{{ route('mock.consent.submit', $marketplace->code) }}" class="mt-6" data-loading-text="Menghubungkan...">
        @csrf
        <input type="hidden" name="state" value="{{ $rawState }}">

        <fieldset>
            <legend class="label">Pilih toko simulasi yang akan dihubungkan</legend>

            @error('state')
                <p class="form-error mb-3"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror

            <div class="space-y-2.5">
                @foreach ($catalog as $shopKey => $shop)
                    @php
                        $checked = in_array((string) $shopKey, $selectedShops, true);
                    @endphp
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-ink-200 bg-white p-3.5 shadow-xs transition hover:border-forest-300 hover:bg-forest-50/40 has-[:checked]:border-forest-500 has-[:checked]:bg-forest-50/60 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-forest-500/30">
                        <input
                            type="checkbox"
                            name="shops[]"
                            value="{{ $shopKey }}"
                            class="checkbox mt-0.5"
                            @checked($checked)
                        >
                        <span class="min-w-0 flex-1">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-ink-900">{{ $shop['name'] }}</span>
                                <x-ui.badge tone="mock">Simulasi</x-ui.badge>
                            </span>
                            <span class="mono mt-1 block text-[11px] text-ink-500">{{ $shop['code'] }} &middot; {{ $sellerLabels[$shop['seller_type']] ?? $shop['seller_type'] }}</span>
                        </span>
                        <span class="shrink-0 text-right">
                            <span class="mono block text-xs font-semibold text-ink-800">{{ $shop['region'] }} &middot; {{ $shop['currency'] }}</span>
                            <span class="mt-0.5 block text-[11px] text-ink-500">Regional</span>
                        </span>
                    </label>
                @endforeach
            </div>

            @error('shops')
                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror
            @error('shops.*')
                <p class="form-error"><i data-lucide="circle-alert" class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true"></i>{{ $message }}</p>
            @enderror

            <p class="form-hint">Pilih minimal satu toko. Toko simulasi yang sudah terhubung di akun lain tidak dapat diklaim selama masih aktif.</p>
        </fieldset>

        <div class="mt-6 flex flex-col gap-2">
            <button type="submit" class="btn btn-primary btn-lg w-full">
                <i data-lucide="plug-zap" class="h-4 w-4" aria-hidden="true"></i>
                <span class="btn-label">Setujui &amp; hubungkan toko simulasi</span>
            </button>
            <a href="{{ route('connections.index') }}" class="btn btn-ghost w-full" data-no-progress>
                Batalkan, kembali ke Marketplace Connections
            </a>
        </div>
    </form>

    <p class="mt-6 flex items-start gap-2 text-xs leading-relaxed text-ink-500">
        <i data-lucide="shield-check" class="mt-0.5 h-4 w-4 shrink-0 text-forest-600" aria-hidden="true"></i>
        <span>State OAuth sekali pakai, terikat pada akun Anda, dan kedaluwarsa otomatis. Menutup halaman ini tidak menghubungkan toko apa pun.</span>
    </p>
@endsection
