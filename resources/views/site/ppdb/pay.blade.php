@extends('site.layout')

@section('content')
    @include('site.partials.page-head', [
        'title' => 'Pembayaran biaya formulir',
        'parent' => ['url' => '/ppdb/cek', 'label' => 'Cek status PPDB'],
    ])

    <div class="mx-auto grid max-w-5xl gap-10 px-5 pt-12 lg:grid-cols-[1fr_18rem] lg:px-8">
        <div class="grid content-start gap-6">
            <section class="rounded-2xl bg-white p-6 ring-1 ring-line sm:p-8">
                <p class="text-sm tabular-nums text-ink-soft">Nomor order {{ $order->order_id }}</p>
                <h2 class="mt-1 text-2xl font-bold">{{ $applicant->name }}</h2>
                <p class="text-ink-soft">{{ $applicant->registration_number }} · {{ $applicant->wave->unit->name }}, {{ $applicant->wave->name }}</p>

                <dl class="mt-6 grid gap-5 border-t border-line pt-6 sm:grid-cols-2">
                    <div>
                        <dt class="text-sm text-ink-soft">Total biaya formulir</dt>
                        <dd class="mt-0.5 text-2xl font-extrabold tabular-nums text-primary">Rp {{ number_format($order->gross_amount, 0, ',', '.') }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-ink-soft">Batas pembayaran</dt>
                        <dd class="mt-0.5 text-base font-semibold tabular-nums">{{ $order->expires_at->timezone('Asia/Makassar')->translatedFormat('j F Y, H.i') }} WITA</dd>
                    </div>
                </dl>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        id="ppdb-pay-button"
                        class="inline-flex min-h-[2.875rem] items-center justify-center rounded-full bg-primary px-7 font-semibold text-white transition hover:bg-primary-deep disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        Bayar sekarang
                    </button>
                    <a href="{{ route('site.ppdb.check') }}" class="inline-flex min-h-[2.875rem] items-center justify-center rounded-full border border-line px-6 text-sm font-semibold text-ink transition hover:bg-primary-soft">Kembali ke cek status</a>
                </div>

                <p id="ppdb-pay-status" class="mt-4 text-sm text-ink-soft" aria-live="polite"></p>
                @if ($snap['redirect_url'])
                    <p id="ppdb-pay-fallback" class="mt-2 hidden text-sm text-ink-soft">
                        Jendela pembayaran tidak terbuka? <a href="{{ $snap['redirect_url'] }}" class="font-semibold text-primary hover:underline">Buka halaman pembayaran</a>.
                    </p>
                @endif
            </section>
        </div>

        <aside>@include('site.ppdb.partials.contact')</aside>
    </div>

    <script id="midtrans-snap-script" src="{{ $snap['script_url'] }}" data-client-key="{{ $snap['client_key'] }}" async></script>
    <script>
        (function () {
            var btn = document.getElementById('ppdb-pay-button');
            var statusEl = document.getElementById('ppdb-pay-status');
            var fallbackEl = document.getElementById('ppdb-pay-fallback');
            var scriptEl = document.getElementById('midtrans-snap-script');
            var token = @json($snap['token']);
            var checkUrl = @json(route('site.ppdb.check', ['order_id' => $order->order_id]));

            function openSnap() {
                if (!window.snap) {
                    if (fallbackEl) fallbackEl.classList.remove('hidden');
                    if (statusEl) statusEl.textContent = 'Layanan pembayaran belum siap. Silakan muat ulang halaman.';
                    return;
                }
                window.snap.pay(token, {
                    onSuccess: function () { window.location.assign(checkUrl); },
                    onPending: function () { window.location.assign(checkUrl); },
                    onError: function () {
                        if (statusEl) statusEl.textContent = 'Pembayaran gagal diproses. Silakan coba lagi.';
                    },
                    onClose: function () {
                        if (statusEl) statusEl.textContent = 'Jendela pembayaran ditutup. Klik Bayar sekarang untuk melanjutkan.';
                    }
                });
            }

            if (btn) {
                btn.addEventListener('click', openSnap);
            }
            if (scriptEl) {
                scriptEl.addEventListener('error', function () {
                    if (fallbackEl) fallbackEl.classList.remove('hidden');
                    if (statusEl) statusEl.textContent = 'Gagal memuat layanan pembayaran.';
                });
            }
        })();
    </script>
@endsection
