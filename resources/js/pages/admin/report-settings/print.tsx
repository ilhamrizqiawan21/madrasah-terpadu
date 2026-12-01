import { Head, router, useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useEffect } from 'react';
import ReportSettingController from '@/actions/App/Http/Controllers/Admin/ReportSettingController';
import { DateInput } from '@/components/app/date-input';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import InputError from '@/components/input-error';
import type { Term, TermOption } from '@/components/report/report-shared';
import { TermTabs } from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Settings = {
    title: string;
    score_label: string;
    place: string;
    printed_on: string;
    paper: string;
    show_competency: boolean;
    show_attendance: boolean;
    show_homeroom_note: boolean;
    show_parent_response: boolean;
    show_extracurricular: boolean;
    show_achievement: boolean;
    show_total_row: boolean;
    saved: boolean;
};

type Props = {
    units: { id: number; name: string }[];
    unitId: number | null;
    academicYear: string | null;
    academicYearId: number | null;
    term: Term;
    terms: TermOption[];
    settings: Settings | null;
};

const SECTIONS: { key: keyof Settings; label: string }[] = [
    { key: 'show_competency', label: 'Capaian Kompetensi' },
    { key: 'show_attendance', label: 'Ketidakhadiran' },
    { key: 'show_homeroom_note', label: 'Catatan Wali Kelas' },
    { key: 'show_parent_response', label: 'Tanggapan Orang Tua/Wali' },
    { key: 'show_extracurricular', label: 'Ekstrakurikuler' },
    { key: 'show_achievement', label: 'Prestasi' },
    { key: 'show_total_row', label: 'Baris Jumlah nilai' },
];

/**
 * Pengaturan Cetak Rapor (rapor-sts layar 05): judul, tempat & tanggal cetak, label kolom nilai,
 * ukuran kertas, dan bagian yang tampil. Berlaku untuk semua kelas satu unit per semester & jenis rapor.
 */
export default function ReportSettingPrint({
    units,
    unitId,
    academicYear,
    academicYearId,
    term,
    terms,
    settings,
}: Props) {
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const initial = {
        unit_id: unitId,
        academic_year_id: academicYearId,
        term,
        title: settings?.title ?? '',
        score_label: settings?.score_label ?? '',
        place: settings?.place ?? '',
        printed_on: settings?.printed_on ?? '',
        paper: settings?.paper ?? 'a4',
        show_competency: settings?.show_competency ?? true,
        show_attendance: settings?.show_attendance ?? true,
        show_homeroom_note: settings?.show_homeroom_note ?? true,
        show_parent_response: settings?.show_parent_response ?? true,
        show_extracurricular: settings?.show_extracurricular ?? true,
        show_achievement: settings?.show_achievement ?? true,
        show_total_row: settings?.show_total_row ?? false,
    };
    const form = useForm(initial);

    useEffect(() => {
        form.setDefaults(initial);
        form.setData(initial);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [settings, term, unitId]);

    const visit = (query: { unit_id?: number; term?: Term }): void =>
        router.get(
            ReportSettingController.print.url(),
            { unit_id: unitId ?? undefined, term, ...query },
            { replace: true },
        );

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.put(ReportSettingController.updatePrint.url(), {
            preserveScroll: true,
        });
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Pengaturan Cetak',
                    href: ReportSettingController.print.url(),
                },
            ]}
        >
            <Head title="Pengaturan Cetak Rapor" />

            <div className="@container space-y-4">
                <PageHeader
                    title={`Pengaturan Cetak Rapor ${current.code}`}
                    description={`Berlaku untuk semua kelas di unit ini${academicYear ? ` pada ${academicYear}` : ''}.`}
                />

                <div className="flex flex-wrap items-end gap-3">
                    {units.length > 1 && (
                        <div className="space-y-2">
                            <Label htmlFor="ps-unit">Unit</Label>
                            <Select
                                value={String(unitId ?? '')}
                                onValueChange={(v) =>
                                    visit({ unit_id: Number(v) })
                                }
                            >
                                <SelectTrigger id="ps-unit" className="w-60">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {units.map((u) => (
                                        <SelectItem
                                            key={u.id}
                                            value={String(u.id)}
                                        >
                                            {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    <TermTabs
                        terms={terms}
                        term={term}
                        onChange={(t) => visit({ term: t })}
                    />
                </div>

                {settings === null ? (
                    <EmptyState
                        title="Belum ada kelas di unit ini"
                        description="Pengaturan cetak bisa diisi setelah kelas semester ini dibuat."
                    />
                ) : (
                    <form
                        onSubmit={submit}
                        className="max-w-3xl space-y-5 rounded-xl border bg-card p-5"
                    >
                        <div className="space-y-2">
                            <Label htmlFor="ps-title">Judul Rapor</Label>
                            <Input
                                id="ps-title"
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData('title', e.target.value)
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Judul lain yang lazim: RAPOR TENGAH SEMESTER,
                                LAPORAN PENILAIAN TENGAH SEMESTER.
                            </p>
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="ps-place">Tempat Cetak</Label>
                                <Input
                                    id="ps-place"
                                    value={form.data.place}
                                    onChange={(e) =>
                                        form.setData('place', e.target.value)
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Nama kabupaten atau kecamatan.
                                </p>
                                <InputError message={form.errors.place} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="ps-date">Tanggal Cetak</Label>
                                <DateInput
                                    id="ps-date"
                                    value={form.data.printed_on}
                                    onChange={(e) =>
                                        form.setData(
                                            'printed_on',
                                            e.target.value,
                                        )
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Juga batas akhir hitung ketidakhadiran dari
                                    presensi harian.
                                </p>
                                <InputError message={form.errors.printed_on} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="ps-label">
                                    Label kolom nilai
                                </Label>
                                <Input
                                    id="ps-label"
                                    value={form.data.score_label}
                                    onChange={(e) =>
                                        form.setData(
                                            'score_label',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.score_label} />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="ps-paper">Ukuran kertas</Label>
                                <Select
                                    value={form.data.paper}
                                    onValueChange={(v) =>
                                        form.setData('paper', v)
                                    }
                                >
                                    <SelectTrigger id="ps-paper">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="a4">A4</SelectItem>
                                        <SelectItem value="f4">
                                            F4 / Folio
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <fieldset className="space-y-2">
                            <legend className="mb-2 text-sm font-semibold">
                                Bagian yang ditampilkan di rapor
                            </legend>
                            <div className="grid gap-2 sm:grid-cols-2">
                                {SECTIONS.map((s) => (
                                    <div
                                        key={s.key}
                                        className="flex items-center gap-2"
                                    >
                                        <Checkbox
                                            id={`ps-${s.key}`}
                                            checked={
                                                form.data[
                                                    s.key as keyof typeof form.data
                                                ] === true
                                            }
                                            onCheckedChange={(c) =>
                                                form.setData(
                                                    s.key as keyof typeof form.data,
                                                    c === true,
                                                )
                                            }
                                        />
                                        <Label htmlFor={`ps-${s.key}`}>
                                            {s.label}
                                        </Label>
                                    </div>
                                ))}
                            </div>
                        </fieldset>

                        <Button type="submit" disabled={form.processing}>
                            <Save className="size-4" strokeWidth={1.75} />
                            Simpan
                        </Button>
                    </form>
                )}
            </div>
        </StaffLayout>
    );
}

ReportSettingPrint.layout = (page: ReactNode) => page;
