{{-- Penunjuk waktu salat (ciri utama situs). Busur kubah = perjalanan hari dari Subuh ke Isya; titik emas =
     posisi sekarang. Server menghitung keadaan awal, peramban memperbaruinya tiap 30 detik. --}}
@php
    $times = collect($today['times']);
    $next = $times->firstWhere('name', $today['next']) ?? $times->first();
    $prayers = $times->reject(fn ($t) => $t['name'] === 'Terbit')->values();
    $start = \Carbon\CarbonImmutable::parse($prayers->first()['iso'])->getTimestamp();
    $end = \Carbon\CarbonImmutable::parse($prayers->last()['iso'])->getTimestamp();
    $point = function (float $fraction): array {
        $angle = M_PI * (1 - max(0, min(1, $fraction)));
        return [round(150 + 118 * cos($angle), 1), round(140 - 118 * sin($angle), 1)];
    };
    $nowFraction = ($end > $start) ? (now()->getTimestamp() - $start) / ($end - $start) : 0;
    [$sx, $sy] = $point($nowFraction);
@endphp
<section aria-labelledby="waktu-salat" data-prayer data-start="{{ $start }}" data-end="{{ $end }}"
         class="w-full rounded-3xl bg-white/[0.08] p-5 text-white ring-1 ring-white/20 backdrop-blur-xl sm:p-6">
    <div class="flex items-baseline justify-between gap-4">
        <h2 id="waktu-salat" class="text-sm font-semibold text-gold">Hari ini di {{ $today['city'] }}</h2>
        <p class="text-right text-xs text-white/70">{{ $today['hijri'] }}</p>
    </div>
    <p class="mt-0.5 text-sm text-white/80">{{ $today['date'] }}</p>

    <svg viewBox="0 0 300 152" class="mt-3 w-full" role="img" aria-label="Perjalanan hari dari Subuh sampai Isya">
        <path d="M32 140 A118 118 0 0 1 268 140" fill="none" stroke="rgb(255 255 255 / 0.18)" stroke-width="2" stroke-dasharray="2 5" stroke-linecap="round"/>
        <path data-arc-done d="M32 140 A118 118 0 0 1 268 140" fill="none" stroke="var(--color-gold)" stroke-width="2.5" stroke-linecap="round"
              pathLength="100" stroke-dasharray="{{ round(max(0, min(1, $nowFraction)) * 100, 2) }} 100"/>
        <line x1="20" y1="140" x2="280" y2="140" stroke="rgb(255 255 255 / 0.14)" stroke-width="1"/>
        @foreach ($prayers as $p)
            @php [$px, $py] = $point(($end > $start) ? (\Carbon\CarbonImmutable::parse($p['iso'])->getTimestamp() - $start) / ($end - $start) : 0); @endphp
            <circle cx="{{ $px }}" cy="{{ $py }}" r="3.5" fill="{{ $p['name'] === $next['name'] ? 'var(--color-gold)' : 'rgb(255 255 255 / 0.55)' }}" data-dot="{{ $p['name'] }}"/>
        @endforeach
        <g data-sun transform="translate({{ $sx }} {{ $sy }})">
            <circle r="10" fill="var(--color-gold)" fill-opacity="0.22"/>
            <circle r="5.5" fill="var(--color-gold)"/>
        </g>
        <text x="32" y="151" text-anchor="middle" font-size="9" fill="rgb(255 255 255 / 0.6)">Subuh</text>
        <text x="268" y="151" text-anchor="middle" font-size="9" fill="rgb(255 255 255 / 0.6)">Isya</text>
    </svg>

    <div class="-mt-16 text-center">
        <p lang="ar" dir="rtl" class="font-arabic text-2xl leading-none text-gold" data-next-arabic>{{ $next['arabic'] }}</p>
        <p class="mt-2 text-sm text-white/75">Waktu <span data-next-name>{{ $next['name'] }}</span></p>
        <p class="text-5xl font-bold tabular-nums tracking-tight" data-next-time>{{ $next['time'] }}</p>
        <p class="mt-1 h-5 text-sm text-white/75" data-countdown aria-live="polite"></p>
    </div>

    <ol class="mt-5 grid grid-cols-6 gap-1 border-t border-white/15 pt-4 text-center">
        @foreach ($times as $t)
            <li data-at="{{ $t['iso'] }}" data-name="{{ $t['name'] }}" data-arabic="{{ $t['arabic'] }}" data-time="{{ $t['time'] }}"
                @class(['rounded-lg py-1.5', 'bg-gold text-night' => $t['name'] === $next['name']])>
                <span class="block text-[0.68rem] opacity-80">{{ $t['name'] }}</span>
                <span class="block text-sm font-semibold tabular-nums">{{ $t['time'] }}</span>
            </li>
        @endforeach
    </ol>
    <p class="mt-3 text-[0.7rem] text-white/55">Perkiraan waktu dengan kriteria Kemenag.</p>
</section>
<script>
    (function () {
        var root = document.querySelector('[data-prayer]');
        if (!root) return;
        var items = Array.prototype.slice.call(root.querySelectorAll('li[data-at]'));
        var start = +root.dataset.start * 1000, end = +root.dataset.end * 1000;
        var arc = root.querySelector('[data-arc-done]'), sun = root.querySelector('[data-sun]');
        function point(f) { var a = Math.PI * (1 - Math.max(0, Math.min(1, f))); return [150 + 118 * Math.cos(a), 140 - 118 * Math.sin(a)]; }
        function update() {
            var now = Date.now(), next = null;
            items.forEach(function (li) { if (!next && li.dataset.name !== 'Terbit' && Date.parse(li.dataset.at) > now) next = li; });
            var target = next || items[0];
            items.forEach(function (li) { var on = li === target; li.classList.toggle('bg-gold', on); li.classList.toggle('text-night', on); });
            root.querySelector('[data-next-name]').textContent = target.dataset.name;
            root.querySelector('[data-next-arabic]').textContent = target.dataset.arabic;
            root.querySelector('[data-next-time]').textContent = target.dataset.time;
            root.querySelectorAll('[data-dot]').forEach(function (d) { d.setAttribute('fill', d.dataset.dot === target.dataset.name ? 'var(--color-gold)' : 'rgb(255 255 255 / 0.55)'); });
            var f = (now - start) / (end - start);
            arc.setAttribute('stroke-dasharray', (Math.max(0, Math.min(1, f)) * 100).toFixed(2) + ' 100');
            var p = point(f); sun.setAttribute('transform', 'translate(' + p[0].toFixed(1) + ' ' + p[1].toFixed(1) + ')');
            var cd = root.querySelector('[data-countdown]');
            if (next) {
                var mins = Math.max(0, Math.round((Date.parse(next.dataset.at) - now) / 60000)), h = Math.floor(mins / 60), m = mins % 60;
                cd.textContent = mins < 1 ? 'Sudah masuk waktu' : 'dalam ' + (h ? h + ' jam ' : '') + (m ? m + ' menit' : '');
            } else {
                cd.textContent = 'besok pagi';
            }
        }
        update();
        setInterval(update, 30000);
    })();
</script>
