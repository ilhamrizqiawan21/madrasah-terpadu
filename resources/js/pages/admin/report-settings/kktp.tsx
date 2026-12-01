import { Head, router } from '@inertiajs/react';
import { Save } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useMemo, useState } from 'react';
import ReportSettingController from '@/actions/App/Http/Controllers/Admin/ReportSettingController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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

type Props = {
    units: { id: number; name: string }[];
    unitId: number | null;
    grades: string[];
    subjects: {
        id: number;
        code: string;
        name: string;
        values: Record<string, number | null>;
    }[];
    fallback: number;
};

type Draft = Record<string, string>;

function draftFrom(subjects: Props['subjects']): Draft {
    const out: Draft = {};

    for (const s of subjects) {
        for (const [grade, v] of Object.entries(s.values)) {
            out[`${s.id}:${grade}`] = v === null ? '' : String(v);
        }
    }

    return out;
}

/**
 * Nilai KKTP (rapor-sts FR-RAP-02): KKTP bawaan per mapel per tingkat. Dipakai saat guru
 * belum mengatur bobot, dan sebagai KKTP awal lingkup materi baru.
 */
export default function ReportSettingKktp({
    units,
    unitId,
    grades,
    subjects,
    fallback,
}: Props) {
    const [draft, setDraft] = useState<Draft>(() => draftFrom(subjects));
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => setDraft(draftFrom(subjects)), [subjects]);

    const original = useMemo(() => draftFrom(subjects), [subjects]);
    const dirty = Object.keys(draft).filter(
        (k) => draft[k] !== original[k],
    ).length;

    const fillColumn = (grade: string, value: string): void =>
        setDraft((d) => {
            const next = { ...d };

            for (const s of subjects) {
                next[`${s.id}:${grade}`] = value;
            }

            return next;
        });

    const save = (): void => {
        if (unitId === null) {
            return;
        }

        router.put(
            ReportSettingController.updateKktp.url(),
            {
                unit_id: unitId,
                entries: Object.entries(draft)
                    .filter(([k, v]) => v !== original[k])
                    .map(([k, v]) => {
                        const [subjectId, grade] = k.split(':');

                        return {
                            subject_id: Number(subjectId),
                            grade,
                            kktp: v.trim() === '' ? null : Number(v),
                        };
                    }),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setError(null),
                onError: (e) => setError(Object.values(e)[0] ?? null),
            },
        );
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Nilai KKTP',
                    href: ReportSettingController.kktp.url(),
                },
            ]}
        >
            <Head title="Nilai KKTP" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Nilai KKTP"
                    description={`Kriteria Ketercapaian Tujuan Pembelajaran bawaan per mapel per tingkat. Kosong = ${fallback}. Guru tetap bisa mengubah KKTP di menu Bobot.`}
                    actions={
                        <Button onClick={save} disabled={saving || dirty === 0}>
                            <Save className="size-4" strokeWidth={1.75} />
                            Simpan{dirty > 0 ? ` (${dirty})` : ''}
                        </Button>
                    }
                />

                {units.length > 1 && (
                    <div className="space-y-2">
                        <Label htmlFor="kktp-unit">Unit</Label>
                        <Select
                            value={String(unitId ?? '')}
                            onValueChange={(v) =>
                                router.get(
                                    ReportSettingController.kktp.url(),
                                    { unit_id: v },
                                    { replace: true },
                                )
                            }
                        >
                            <SelectTrigger id="kktp-unit" className="w-60">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {units.map((u) => (
                                    <SelectItem key={u.id} value={String(u.id)}>
                                        {u.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}
                {error && <InputError message={error} />}

                {subjects.length === 0 || grades.length === 0 ? (
                    <EmptyState
                        title="Belum ada mapel atau kelas"
                        description="Isi Mata Pelajaran dan kelas semester ini lebih dulu."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="w-10 px-2 py-2">No</th>
                                    <th className="min-w-56 px-3 py-2">
                                        Mata Pelajaran
                                    </th>
                                    {grades.map((g) => (
                                        <th key={g} className="px-2 py-2">
                                            Tingkat {g}
                                            <Input
                                                aria-label={`Isi semua KKTP tingkat ${g}`}
                                                placeholder="Isi semua"
                                                inputMode="numeric"
                                                className="mx-auto mt-1 h-7 w-20 text-center text-xs"
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        fillColumn(
                                                            g,
                                                            e.currentTarget
                                                                .value,
                                                        );
                                                    }
                                                }}
                                                onBlur={(e) =>
                                                    e.currentTarget.value !==
                                                        '' &&
                                                    fillColumn(
                                                        g,
                                                        e.currentTarget.value,
                                                    )
                                                }
                                            />
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {subjects.map((s, i) => (
                                    <tr
                                        key={s.id}
                                        className="border-b last:border-b-0"
                                    >
                                        <td className="px-2 py-1.5 text-center tabular-nums">
                                            {i + 1}
                                        </td>
                                        <th
                                            scope="row"
                                            className="px-3 py-1.5 text-left font-medium"
                                        >
                                            {s.name}
                                            {s.code && (
                                                <span className="ml-1 text-xs font-normal text-muted-foreground">
                                                    ({s.code})
                                                </span>
                                            )}
                                        </th>
                                        {grades.map((g) => (
                                            <td key={g} className="px-2 py-1.5">
                                                <Input
                                                    type="number"
                                                    min={1}
                                                    max={100}
                                                    aria-label={`KKTP ${s.name} tingkat ${g}`}
                                                    placeholder={String(
                                                        fallback,
                                                    )}
                                                    className="mx-auto h-8 w-20 text-center tabular-nums"
                                                    value={
                                                        draft[`${s.id}:${g}`] ??
                                                        ''
                                                    }
                                                    onChange={(e) =>
                                                        setDraft((d) => ({
                                                            ...d,
                                                            [`${s.id}:${g}`]:
                                                                e.target.value,
                                                        }))
                                                    }
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}

ReportSettingKktp.layout = (page: ReactNode) => page;
