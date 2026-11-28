{{-- Strip "Hari ini": tanggal Masehi & Hijriah serta jadwal salat kota sekolah. Penanda "berikutnya"
     dihitung server lalu diperbarui di peramban (jam pengunjung) tanpa memuat ulang halaman. --}}
<section aria-labelledby="hari-ini" class="border-y border-primary-line bg-primary-soft">
    <div class="mx-auto flex max-w-6xl flex-col gap-4 px-5 py-5 lg:flex-row lg:items-center lg:gap-10 lg:px-8">
        <div class="shrink-0">
            <h2 id="hari-ini" class="text-sm font-semibold text-primary">Hari ini di {{ $today['city'] }}</h2>
            <p class="mt-0.5 font-medium">{{ $today['date'] }}</p>
            <p class="text-sm text-ink-soft">{{ $today['hijri'] }}</p>
        </div>
        <ol class="grid flex-1 grid-cols-3 gap-x-2 gap-y-3 sm:grid-cols-6" data-prayer-list>
            @foreach ($today['times'] as $t)
                <li data-prayer="{{ $t['name'] }}" data-at="{{ $t['iso'] }}" @class(['relative pb-2', 'is-next' => $t['name'] === $today['next']])>
                    <span class="block text-sm text-ink-soft">{{ $t['name'] }}</span>
                    <span class="block text-xl font-semibold tabular-nums tracking-tight">{{ $t['time'] }}</span>
                    <span aria-hidden="true" class="next-mark absolute bottom-0 left-0 hidden h-[3px] w-8 rounded-full bg-brass"></span>
                    <span class="next-label sr-only">(waktu salat berikutnya)</span>
                </li>
            @endforeach
        </ol>
    </div>
    <p class="mx-auto max-w-6xl px-5 pb-3 text-xs text-ink-soft lg:px-8">Perkiraan waktu dengan kriteria Kemenag. Garis kuning menandai waktu salat berikutnya.</p>
</section>
<style>
    [data-prayer-list] li:not(.is-next) .next-label { display: none; }
    [data-prayer-list] li.is-next .next-mark { display: block; }
    [data-prayer-list] li.is-next span:first-child { color: var(--color-brass-ink); font-weight: 600; }
</style>
<script>
    (function () {
        var items = document.querySelectorAll('[data-prayer-list] li');
        function mark() {
            var now = Date.now(), next = null;
            items.forEach(function (li) {
                li.classList.remove('is-next');
                if (!next && li.dataset.prayer !== 'Terbit' && Date.parse(li.dataset.at) > now) next = li;
            });
            (next || items[0]).classList.add('is-next');
        }
        mark();
        setInterval(mark, 60000);
    })();
</script>
