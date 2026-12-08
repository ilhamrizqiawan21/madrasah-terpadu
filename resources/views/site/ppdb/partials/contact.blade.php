{{-- Kontak panitia PPDB per unit (MI, RA, TPQ) + WhatsApp sekolah (ADR-039 butir 6). --}}
@php($contactItems = $contact['items'] ?? [])
@if ($contactItems !== [] || $contact['whatsapp_url'] || $site['whatsapp_url'])
    <div class="rounded-2xl bg-white p-6 ring-1 ring-line">
        <h2 class="font-bold">Ada pertanyaan?</h2>
        <ul class="mt-4 grid gap-3">
            @forelse ($contactItems as $item)
                <li>
                    <a href="{{ $item['whatsapp_url'] }}" target="_blank" rel="noopener" class="group flex items-center gap-3">
                        <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-primary-soft text-xs font-bold text-primary">{{ $item['unit'] }}</span>
                        <span class="min-w-0">
                            <span class="block font-semibold group-hover:text-primary">{{ $item['label'] }}{{ $item['name'] ? ': '.$item['name'] : '' }}</span>
                            <span class="block text-sm tabular-nums text-ink-soft">{{ $item['phone'] }}</span>
                        </span>
                    </a>
                </li>
            @empty
                @if ($contact['whatsapp_url'])
                    <li>
                        <a href="{{ $contact['whatsapp_url'] }}" target="_blank" rel="noopener" class="group flex items-center gap-3">
                            <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-primary-soft text-sm font-bold text-primary">WA</span>
                            <span class="min-w-0">
                                <span class="block font-semibold group-hover:text-primary">Panitia PPDB{{ $contact['name'] ? ': '.$contact['name'] : '' }}</span>
                                <span class="block text-sm tabular-nums text-ink-soft">{{ $contact['phone'] }}</span>
                            </span>
                        </a>
                    </li>
                @endif
            @endforelse
            @if ($site['whatsapp_url'])
                <li>
                    <a href="{{ $site['whatsapp_url'] }}" target="_blank" rel="noopener" class="group flex items-center gap-3">
                        <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-full bg-primary-soft text-sm font-bold text-primary">WA</span>
                        <span class="min-w-0">
                            <span class="block font-semibold group-hover:text-primary">Kantor sekolah</span>
                            <span class="block text-sm text-ink-soft">WhatsApp</span>
                        </span>
                    </a>
                </li>
            @endif
        </ul>
    </div>
@endif
