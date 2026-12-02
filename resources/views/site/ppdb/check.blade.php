@extends('site.layout')

@section('content')
    @include('site.partials.page-head', [
        'title' => 'Cek status pendaftaran',
        'parent' => ['url' => '/ppdb', 'label' => 'PPDB'],
        'lead' => 'Masukkan nomor pendaftaran dan tanggal lahir calon siswa.',
    ])

    <div class="mx-auto grid max-w-5xl gap-10 px-5 pt-12 lg:grid-cols-[1fr_18rem] lg:px-8">
        <div class="grid content-start gap-8">
            <form method="POST" action="{{ route('site.ppdb.lookup') }}" class="grid gap-5 rounded-2xl bg-white p-6 ring-1 ring-line sm:grid-cols-[1fr_1fr_auto] sm:items-end sm:p-8">
                @csrf
                @include('site.ppdb.partials.field', ['name' => 'registration_number', 'label' => 'Nomor pendaftaran', 'max' => 20, 'autocomplete' => 'off', 'required' => true])
                @include('site.ppdb.partials.field', ['name' => 'birth_date', 'label' => 'Tanggal lahir', 'type' => 'date', 'required' => true])
                <button type="submit" class="inline-flex min-h-[2.875rem] items-center justify-center rounded-full bg-primary px-6 font-semibold text-white transition hover:bg-primary-deep">Cek</button>
            </form>

            @if ($result)
                <section aria-live="polite" class="rounded-2xl bg-white p-6 ring-1 ring-line sm:p-8">
                    <p class="text-sm tabular-nums text-ink-soft">{{ $result['registration_number'] }}</p>
                    <h2 class="mt-1 text-2xl font-bold">{{ $result['name'] }}</h2>
                    <p class="text-ink-soft">{{ $result['unit'] }}, {{ $result['wave'] }}</p>
                    <dl class="mt-6 grid gap-5 sm:grid-cols-2">
                        <div>
                            <dt class="text-sm text-ink-soft">Administrasi</dt>
                            <dd class="mt-0.5 text-lg font-semibold">{{ $result['status'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-ink-soft">Hasil seleksi</dt>
                            <dd @class(['mt-0.5 text-lg font-semibold', 'text-primary' => $result['decision_key'] === 'passed'])>{{ $result['decision'] }}</dd>
                        </div>
                    </dl>
                    @if ($result['status_key'] === 'registered')
                        <div class="mt-6 grid gap-4 rounded-xl bg-primary-soft p-4 text-sm">
                            <p>Biaya formulir belum tercatat. Silakan bayar di kantor sekolah dengan menyebut nomor pendaftaran{{ $online_payment_enabled && ($result['form_fee'] ?? 0) > 0 ? ', atau bayar online sekarang.' : '.' }}</p>
                            @if ($errors->has('ppdb'))
                                <p role="alert" class="font-medium text-red-700">{{ $errors->first('ppdb') }}</p>
                            @endif
                            @if ($online_payment_enabled && ($result['form_fee'] ?? 0) > 0)
                                <form method="POST" action="{{ route('site.ppdb.pay') }}">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-[2.75rem] items-center justify-center rounded-full bg-primary px-6 text-sm font-semibold text-white transition hover:bg-primary-deep">Bayar sekarang</button>
                                </form>
                            @endif
                        </div>
                    @elseif ($result['decision_key'] === 'passed' && $result['status_key'] !== 'converted')
                        <p class="mt-6 rounded-xl bg-primary-soft p-4 text-sm">Selamat. Panitia akan menghubungi untuk jadwal daftar ulang.</p>
                    @endif
                </section>
            @endif
        </div>

        <aside>@include('site.ppdb.partials.contact')</aside>
    </div>
@endsection
