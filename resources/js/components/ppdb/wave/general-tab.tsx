import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import { DateInput } from '@/components/app/date-input';
import { Field, Panel } from '@/components/ppdb/wave/panel';
import type { WaveDetail } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

const years = (months: number | null): string =>
    months === null ? '' : String(Math.floor(months / 12));

export function GeneralTab({ wave }: { wave: WaveDetail }) {
    const form = useForm({
        unit_id: String(wave.unit_id),
        academic_year_id: String(wave.academic_year_id),
        name: wave.name,
        quota: String(wave.quota),
        form_fee: String(wave.form_fee),
        min_age_years: years(wave.min_age_months),
        min_age_extra_months:
            wave.min_age_months === null
                ? ''
                : String(wave.min_age_months % 12),
        max_age_years: years(wave.max_age_months),
        requirements: wave.requirements ?? '',
        opens_on: wave.opens_on ?? '',
        closes_on: wave.closes_on ?? '',
        verification_deadline: wave.verification_deadline ?? '',
        test_schedule: wave.test_schedule ?? '',
        announcement_on: wave.announcement_on ?? '',
        reregistration_deadline: wave.reregistration_deadline ?? '',
        reregistration_final_on: wave.reregistration_final_on ?? '',
        contact: wave.contact ?? '',
        is_active: wave.is_active ? '1' : '0',
    });
    const { data, errors } = form;
    type Key = keyof typeof data;

    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.put(PpdbController.updateWave.url(wave.id), {
            preserveScroll: true,
        });
    };
    const text = (key: Key, props: Record<string, unknown> = {}) => (
        <Input
            id={`w-${key}`}
            value={data[key]}
            autoComplete="off"
            onChange={(e) => form.setData(key, e.target.value)}
            {...props}
        />
    );
    const number = { type: 'number', inputMode: 'numeric', min: 0 };
    const date = (key: Key) => (
        <DateInput
            id={`w-${key}`}
            value={data[key]}
            onChange={(e) => form.setData(key, e.target.value)}
        />
    );
    const grid = 'grid gap-4 sm:grid-cols-2';

    return (
        <form onSubmit={submit} className="space-y-4">
            <Panel
                title="Pendaftaran"
                description="Tampil di situs sekolah dan formulir pendaftaran."
            >
                <div className={grid}>
                    <Field
                        id="w-name"
                        label="Nama gelombang"
                        error={errors.name}
                        wide
                    >
                        {text('name', { required: true, maxLength: 100 })}
                    </Field>
                    <Field
                        id="w-opens_on"
                        label="Pendaftaran dibuka"
                        error={errors.opens_on}
                    >
                        {date('opens_on')}
                    </Field>
                    <Field
                        id="w-closes_on"
                        label="Pendaftaran ditutup"
                        error={errors.closes_on}
                    >
                        {date('closes_on')}
                    </Field>
                    <Field
                        id="w-quota"
                        label="Kuota siswa diterima"
                        error={errors.quota}
                    >
                        {text('quota', { ...number, required: true })}
                    </Field>
                    <Field
                        id="w-form_fee"
                        label="Biaya formulir (Rp)"
                        hint="Isi 0 bila gratis."
                        error={errors.form_fee}
                    >
                        {text('form_fee', { ...number, required: true })}
                    </Field>
                    <Field
                        id="w-is_active"
                        label="Terima pendaftar baru"
                        error={errors.is_active}
                    >
                        <Select
                            value={data.is_active}
                            onValueChange={(v) => form.setData('is_active', v)}
                        >
                            <SelectTrigger id="w-is_active" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="1">
                                    Ya, sesuai tanggal di atas
                                </SelectItem>
                                <SelectItem value="0">
                                    Tidak, tutup pendaftaran
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field
                        id="w-contact"
                        label="Kontak panitia"
                        error={errors.contact}
                    >
                        {text('contact', {
                            maxLength: 150,
                            placeholder: 'Bu Nur, 0812-3456-7890',
                        })}
                    </Field>
                </div>
            </Panel>

            <Panel
                title="Syarat usia"
                description={`Dihitung pada hari pertama tahun ajaran ${wave.academic_year}. Kosongkan bila tidak dibatasi.`}
            >
                <div className={grid}>
                    <Field
                        id="w-min_age_years"
                        label="Usia minimal"
                        error={
                            errors.min_age_years ?? errors.min_age_extra_months
                        }
                    >
                        <div className="flex items-center gap-2 text-sm">
                            {text('min_age_years', { ...number, max: 25 })}
                            tahun
                            {text('min_age_extra_months', {
                                ...number,
                                max: 11,
                                'aria-label': 'Tambahan bulan usia minimal',
                            })}
                            bulan
                        </div>
                    </Field>
                    <Field
                        id="w-max_age_years"
                        label="Usia maksimal"
                        error={errors.max_age_years}
                    >
                        <div className="flex items-center gap-2 text-sm">
                            {text('max_age_years', { ...number, max: 25 })}
                            tahun
                        </div>
                    </Field>
                </div>
            </Panel>

            {wave.flow === 'staged' && (
                <Panel title="Daftar ulang">
                    <div className="max-w-sm">
                        <Field
                            id="w-reregistration_final_on"
                            label="Batas akhir daftar ulang (WITA)"
                            hint="Pembayaran ditutup setelah tanggal ini. Setelah tenggat tagihan, pembayaran hanya diterima selama kuota masih tersedia."
                            error={errors.reregistration_final_on}
                        >
                            {date('reregistration_final_on')}
                        </Field>
                    </div>
                </Panel>
            )}

            {wave.flow === 'legacy' ? (
                <Panel title="Berkas dan jadwal (alur lama)">
                    <div className={grid}>
                        <Field
                            id="w-requirements"
                            label="Syarat berkas"
                            hint="Satu baris satu syarat. Akhiri dengan * bila wajib diunggah, awali dengan # bila hanya informasi."
                            error={errors.requirements}
                            wide
                        >
                            <Textarea
                                id="w-requirements"
                                rows={4}
                                value={data.requirements}
                                onChange={(e) =>
                                    form.setData('requirements', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="w-verification_deadline"
                            label="Batas unggah berkas"
                            error={errors.verification_deadline}
                        >
                            {date('verification_deadline')}
                        </Field>
                        <Field
                            id="w-test_schedule"
                            label="Jadwal tes dan wawancara"
                            error={errors.test_schedule}
                        >
                            {text('test_schedule', { maxLength: 255 })}
                        </Field>
                        <Field
                            id="w-announcement_on"
                            label="Rencana tanggal pengumuman"
                            error={errors.announcement_on}
                        >
                            {date('announcement_on')}
                        </Field>
                    </div>
                </Panel>
            ) : null}

            <div className="flex justify-end">
                <Button type="submit" disabled={form.processing}>
                    Simpan perubahan
                </Button>
            </div>
        </form>
    );
}
