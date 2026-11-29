{{-- Laporan tabel umum (ReportExportService::toPdfResponse). --}}
@extends('pdf.layouts.document')

@section('content')
    <div class="doc-title">{{ $title }}</div>
    @if ($subtitle !== '')
        <div class="doc-subtitle">{{ $subtitle }}</div>
    @endif

    @if (! empty($summary))
        <table class="kv" style="margin-bottom: 8px;">
            @foreach ($summary as $label => $value)
                <tr><td class="k">{{ $label }}</td><td class="sep">:</td><td class="bold">{{ $value }}</td></tr>
            @endforeach
        </table>
    @endif

    <table class="grid">
        <thead>
            <tr>
                @foreach ($headers as $header)
                    <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $i => $cell)
                        <td class="{{ ($numeric[$i] ?? false) ? 'num' : '' }}">{{ ($cell === null || $cell === '') ? '-' : $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($headers) }}" class="empty">Tidak ada data untuk filter ini.</td></tr>
            @endforelse
        </tbody>
        @if (! empty($footer))
            <tfoot>
                <tr>
                    @foreach ($footer as $i => $cell)
                        <td class="{{ ($numeric[$i] ?? false) ? 'num' : '' }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>

    @if ($withSignature ?? true)
        @include('pdf.partials.signature', ['kop' => $kop])
    @endif
@endsection
