{{-- Satu isian formulir PPDB publik: label, input, petunjuk, dan pesan galat. --}}
@php
    $id = $id ?? $name;
    $error = $errors->first($name);
    $describedBy = trim(($hint ?? null ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div @class(['grid content-start gap-1.5', $class ?? ''])>
    <label for="{{ $id }}" class="text-sm font-semibold">{{ $label }}@if ($required ?? false)<span class="text-ink-soft font-normal"> (wajib)</span>@endif</label>
    @if (($type ?? 'text') === 'select')
        <select id="{{ $id }}" name="{{ $name }}" class="site-input" @if ($required ?? false) required @endif @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            <option value="">Pilih</option>
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected((string) old($name, $value_default ?? '') === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
    @elseif (($type ?? 'text') === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="{{ $max ?? 255 }}" class="site-input" @if ($required ?? false) required @endif @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>{{ old($name) }}</textarea>
    @else
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" @if (($type ?? 'text') !== 'file') value="{{ old($name) }}" @endif class="site-input"
               @isset($max) maxlength="{{ $max }}" @endisset
               @isset($inputmode) inputmode="{{ $inputmode }}" @endisset
               @isset($autocomplete) autocomplete="{{ $autocomplete }}" @endisset
               @isset($pattern) pattern="{{ $pattern }}" @endisset
               @isset($accept) accept="{{ $accept }}" @endisset
               @if ($required ?? false) required @endif @if ($error) aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    @endif
    @if ($hint ?? null)<p id="{{ $id }}-hint" class="text-sm text-ink-soft">{{ $hint }}</p>@endif
    @if ($error)<p id="{{ $id }}-error" class="text-sm font-medium text-danger">{{ $error }}</p>@endif
</div>
