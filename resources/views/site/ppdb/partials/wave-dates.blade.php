{{-- Rentang tanggal pendaftaran satu gelombang. --}}
@php $fmt = fn ($d) => $d->translatedFormat('j F Y'); @endphp
@if ($wave->opens_on && $wave->closes_on)
    {{ $fmt($wave->opens_on) }} sampai {{ $fmt($wave->closes_on) }}
@elseif ($wave->closes_on)
    Sampai {{ $fmt($wave->closes_on) }}
@elseif ($wave->opens_on)
    Mulai {{ $fmt($wave->opens_on) }}
@else
    Selama kuota masih tersedia
@endif
