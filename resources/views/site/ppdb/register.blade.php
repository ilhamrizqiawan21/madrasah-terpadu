@extends('site.layout')

@section('content')
    @php
        $rupiah = fn (int $n) => $n === 0 ? 'gratis' : 'Rp '.number_format($n, 0, ',', '.');
        $ageNote = function ($w): string {
            $parts = array_filter([
                $w->min_age_months !== null ? 'minimal '.\App\Models\PpdbWave::formatAge($w->min_age_months) : null,
                $w->max_age_months !== null ? 'maksimal '.\App\Models\PpdbWave::formatAge(intdiv($w->max_age_months, 12) * 12) : null,
            ]);

            return $parts === [] ? '' : ', usia '.implode(' dan ', $parts).' per '.$w->academicYear->starts_on->translatedFormat('j F Y');
        };
        $waveOptions = $waves->mapWithKeys(fn ($w) => [$w->id => $w->unit->name.', '.$w->name.' ('.$w->academicYear->name.'), formulir '.$rupiah($w->form_fee).$ageNote($w)])->all();
        $defaultWave = $selected ?? ($waves->count() === 1 ? $waves->first()->id : null);
        $phonePattern = '[0-9+ \-]{8,20}';
    @endphp

    @include('site.partials.page-head', [
        'title' => 'Formulir pendaftaran',
        'parent' => ['url' => '/ppdb', 'label' => 'PPDB'],
        'lead' => 'Isi sesuai Kartu Keluarga dan akta kelahiran. Setelah terkirim, Anda mendapat nomor pendaftaran untuk membayar formulir dan mengecek hasil seleksi.',
    ])

    <div class="mx-auto max-w-3xl px-5 pt-12 lg:px-8">
        @if ($errors->any())
            <div role="alert" class="mb-8 rounded-2xl border border-danger/30 bg-white p-5">
                <p class="font-semibold text-danger">Formulir belum bisa dikirim. Periksa isian yang ditandai.</p>
            </div>
        @endif

        <form method="POST" action="{{ route('site.ppdb.store') }}" enctype="multipart/form-data" class="grid gap-10">
            @csrf
            {{-- Honeypot: disembunyikan dari pengguna dan pembaca layar. --}}
            <div aria-hidden="true" class="absolute -left-[9999px] size-px overflow-hidden">
                <label for="website">Jangan diisi</label>
                <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <fieldset class="grid gap-5">
                <legend class="mb-1 text-xl font-bold">Gelombang</legend>
                @include('site.ppdb.partials.field', ['name' => 'ppdb_wave_id', 'label' => 'Daftar di', 'type' => 'select', 'options' => $waveOptions, 'value_default' => $defaultWave, 'required' => true])
            </fieldset>

            <fieldset class="grid gap-5 sm:grid-cols-2">
                <legend class="mb-1 text-xl font-bold">Data calon siswa</legend>
                @include('site.ppdb.partials.field', ['name' => 'name', 'label' => 'Nama lengkap', 'max' => 100, 'autocomplete' => 'off', 'required' => true, 'class' => 'sm:col-span-2'])
                @include('site.ppdb.partials.field', ['name' => 'gender', 'label' => 'Jenis kelamin', 'type' => 'select', 'options' => ['L' => 'Laki-laki', 'P' => 'Perempuan'], 'required' => true])
                @include('site.ppdb.partials.field', ['name' => 'religion', 'label' => 'Agama', 'max' => 20, 'hint' => 'Contoh: Islam'])
                @include('site.ppdb.partials.field', ['name' => 'birth_place', 'label' => 'Tempat lahir', 'max' => 60, 'required' => true])
                @include('site.ppdb.partials.field', ['name' => 'birth_date', 'label' => 'Tanggal lahir', 'type' => 'date', 'required' => true])
                @include('site.ppdb.partials.field', ['name' => 'nisn', 'label' => 'NISN', 'inputmode' => 'numeric', 'max' => 10, 'pattern' => '[0-9]{10}', 'hint' => '10 angka, bila sudah punya'])
                @include('site.ppdb.partials.field', ['name' => 'family_card_number', 'label' => 'Nomor Kartu Keluarga', 'inputmode' => 'numeric', 'max' => 16, 'pattern' => '[0-9]{16}', 'hint' => '16 angka'])
                @include('site.ppdb.partials.field', ['name' => 'address', 'label' => 'Alamat rumah', 'type' => 'textarea', 'max' => 255, 'required' => true, 'class' => 'sm:col-span-2'])
                @include('site.ppdb.partials.field', ['name' => 'photo', 'label' => 'Pas foto', 'type' => 'file', 'accept' => 'image/jpeg,image/png,image/webp', 'hint' => 'JPG, PNG, atau WEBP, paling besar 3 MB. Boleh menyusul saat daftar ulang.', 'class' => 'sm:col-span-2'])
            </fieldset>

            <fieldset class="grid gap-3">
                <legend class="mb-1 text-xl font-bold">Berkas persyaratan</legend>
                @php $docErrors = collect($errors->get('documents.*'))->flatten()->merge($errors->get('documents'))->unique()->values(); @endphp
                <p class="text-ink-soft">Persyaratan mengikuti tahapan gelombang yang dipilih. Berkas unggahan dapat berupa PDF, JPG, atau PNG, masing-masing paling besar 5 MB.</p>
                @foreach ($waves as $w)
                    @php $slots = $w->flow === \App\Enums\PpdbFlow::Staged ? [] : $w->requirementSlots(); @endphp
                    <div data-doc-wave="{{ $w->id }}" class="grid gap-4" @if ($slots === []) data-doc-empty @endif>
                        @forelse ($slots as $slot)
                            <div class="grid gap-1">
                                <label for="doc-{{ $w->id }}-{{ $slot['key'] }}" class="text-sm font-semibold">{{ $slot['label'] }} <span class="font-normal text-ink-soft">({{ $slot['required'] ? 'wajib' : 'boleh menyusul' }})</span></label>
                                <input id="doc-{{ $w->id }}-{{ $slot['key'] }}" name="documents[{{ $slot['key'] }}]" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="site-input" data-documents @if ($slot['required']) required @endif
                                       @if ($errors->has('documents.'.$slot['key'])) aria-invalid="true" @endif>
                                @error('documents.'.$slot['key'])<p class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
                            </div>
                        @empty
                            <p class="text-sm text-ink-soft">{{ $w->flow === \App\Enums\PpdbFlow::Staged ? 'Isian data dan unggah persyaratan akan terbuka di akun calon siswa setelah diterima dan uang pangkal lunas.' : 'Gelombang ini tidak meminta unggahan berkas. Serahkan persyaratan saat daftar ulang.' }}</p>
                        @endforelse
                    </div>
                @endforeach
                <p data-documents-status class="text-sm text-ink-soft" aria-live="polite"></p>
                @if ($errors->any())<p class="text-sm text-ink-soft">Berkas yang tadi dipilih perlu dipilih ulang.</p>@endif
            </fieldset>

            <fieldset class="grid gap-5 sm:grid-cols-2">
                <legend class="mb-1 text-xl font-bold">Orang tua</legend>
                @include('site.ppdb.partials.field', ['name' => 'father_name', 'label' => 'Nama ayah', 'max' => 100, 'required' => true])
                @include('site.ppdb.partials.field', ['name' => 'father_occupation', 'label' => 'Pekerjaan ayah', 'max' => 60])
                @include('site.ppdb.partials.field', ['name' => 'mother_name', 'label' => 'Nama ibu', 'max' => 100, 'required' => true])
                @include('site.ppdb.partials.field', ['name' => 'mother_occupation', 'label' => 'Pekerjaan ibu', 'max' => 60])
                @include('site.ppdb.partials.field', ['name' => 'parent_phone', 'label' => 'Nomor HP orang tua', 'type' => 'tel', 'inputmode' => 'tel', 'autocomplete' => 'tel', 'max' => 20, 'pattern' => $phonePattern, 'required' => true, 'hint' => 'Aktif di WhatsApp. Panitia menghubungi lewat nomor ini.', 'class' => 'sm:col-span-2'])
            </fieldset>

            <fieldset class="grid gap-5 sm:grid-cols-2" data-guardian>
                <legend class="mb-1 text-xl font-bold">Penanggung jawab</legend>
                @include('site.ppdb.partials.field', ['name' => 'guardian_type', 'label' => 'Yang bertanggung jawab atas calon siswa', 'type' => 'select', 'options' => ['father' => 'Ayah', 'mother' => 'Ibu', 'other' => 'Wali lain'], 'value_default' => 'father', 'required' => true, 'class' => 'sm:col-span-2'])
                <div data-guardian-other class="contents">
                    @include('site.ppdb.partials.field', ['name' => 'guardian_name', 'label' => 'Nama wali', 'max' => 100, 'hint' => 'Wajib bila penanggung jawab wali lain'])
                    @include('site.ppdb.partials.field', ['name' => 'guardian_relation', 'label' => 'Hubungan dengan calon siswa', 'type' => 'select', 'options' => collect($relations)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()])
                    @include('site.ppdb.partials.field', ['name' => 'guardian_phone', 'label' => 'Nomor HP wali', 'type' => 'tel', 'inputmode' => 'tel', 'max' => 20, 'pattern' => $phonePattern])
                </div>
            </fieldset>

            <div class="grid gap-1.5">
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="consent" value="1" @checked(old('consent')) class="mt-1 size-5 shrink-0 accent-primary" @if ($errors->has('consent')) aria-invalid="true" aria-describedby="consent-error" @endif>
                    <span>Saya menyatakan data di atas benar dan menyetujui sekolah memproses data ini untuk keperluan penerimaan siswa baru.</span>
                </label>
                @error('consent')<p id="consent-error" class="text-sm font-medium text-danger">{{ $message }}</p>@enderror
            </div>

            <div class="flex flex-wrap items-center gap-4">
                <button type="submit" class="inline-flex items-center justify-center rounded-full bg-primary px-6 py-3.5 font-semibold text-white transition hover:bg-primary-deep">Kirim pendaftaran</button>
                <a href="{{ route('site.ppdb.index') }}" class="text-sm font-semibold text-primary hover:underline">Kembali ke info PPDB</a>
            </div>
        </form>
    </div>

    <script>
        (function () {
            var box = document.querySelector('[data-guardian]'); if (!box) return;
            var type = box.querySelector('[name="guardian_type"]'), other = box.querySelector('[data-guardian-other]');
            var sync = function () { other.style.display = type.value === 'other' ? '' : 'none'; };
            type.addEventListener('change', sync); sync();
        })();
        (function () {
            // Tampilkan kotak unggah milik gelombang terpilih; kotak gelombang lain dinonaktifkan agar tidak ikut terkirim.
            var select = document.querySelector('[name="ppdb_wave_id"]');
            var blocks = Array.prototype.slice.call(document.querySelectorAll('[data-doc-wave]'));
            var status = document.querySelector('[data-documents-status]');
            if (!select || !status) return;
            var maxBytes = {{ \App\Models\PpdbApplicantDocument::MAX_KB }} * 1024;
            var active = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-doc-wave]:not([hidden]) [data-documents]')); };
            var sync = function () {
                blocks.forEach(function (b) {
                    var on = b.getAttribute('data-doc-wave') === select.value;
                    b.hidden = !on;
                    Array.prototype.forEach.call(b.querySelectorAll('input'), function (i) { i.disabled = !on; });
                });
            };
            var problem = function (input) {
                var f = input.files && input.files[0]; if (!f) return '';
                if (!/\.(pdf|jpe?g|png)$/i.test(f.name)) return f.name + ': harus PDF, JPG, atau PNG.';
                if (f.size > maxBytes) return f.name + ': lebih dari 5 MB.';
                return '';
            };
            var check = function () {
                var msg = '';
                active().forEach(function (i) { var p = problem(i); i.setCustomValidity(p); if (p && !msg) msg = p; });
                status.textContent = msg;
                status.className = msg ? 'text-sm font-medium text-danger' : 'text-sm text-ink-soft';
                return msg === '';
            };
            blocks.forEach(function (b) { b.addEventListener('change', check); });
            select.addEventListener('change', function () { sync(); check(); });
            select.form.addEventListener('submit', function (e) { if (!check()) e.preventDefault(); });
            sync();
        })();
    </script>
@endsection
