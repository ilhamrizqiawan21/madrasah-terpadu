import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, FileSpreadsheet, Save, Upload } from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useEffect, useMemo, useState } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import type { AssignmentHeaderProps } from '@/components/report/report-shared';
import {
    AssignmentHeader,
    ExcelImportDialog,
    roundScore,
} from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Row = {
    student_id: number;
    nisn: string | null;
    nis: string;
    name: string;
    gender: string | null;
    score: string | null;
};

type Props = AssignmentHeaderProps & {
    students: Row[];
    testWeight: number;
};

function draftFrom(rows: Row[]): Record<number, string> {
    return Object.fromEntries(
        rows.map((r) => [
            r.student_id,
            r.score === null ? '' : String(Number(r.score)),
        ]),
    );
}

function moveFocus(event: KeyboardEvent<HTMLInputElement>): void {
    if (
        event.key !== 'Enter' &&
        event.key !== 'ArrowDown' &&
        event.key !== 'ArrowUp'
    ) {
        return;
    }

    event.preventDefault();
    const inputs = Array.from(
        document.querySelectorAll<HTMLInputElement>('[data-test-input]'),
    );
    const next =
        inputs[
            inputs.indexOf(event.currentTarget) +
                (event.key === 'ArrowUp' ? -1 : 1)
        ];
    next?.focus();
    next?.select();
}

/**
 * Nilai tes STS / SAS / SAT (rapor-sts layar 12): isi langsung di tabel; keterangan
 * Tercapai/Belum tercapai terhadap KKTP mapel.
 */
export default function ReportGradeTests(props: Props) {
    const { assignment, term, terms, students, kktp, can } = props;
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const editable = can.edit && props.submittedAt === null;
    const [draft, setDraft] = useState(() => draftFrom(students));
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);
    const [importOpen, setImportOpen] = useState(false);

    useEffect(() => setDraft(draftFrom(students)), [students]);

    const original = useMemo(() => draftFrom(students), [students]);
    const dirty = Object.entries(draft).filter(
        ([id, v]) => v !== original[Number(id)],
    ).length;

    const save = (): void => {
        router.put(
            ReportGradeController.updateTests.url(assignment.id),
            {
                term,
                scores: Object.fromEntries(
                    Object.entries(draft).map(([id, v]) => [
                        id,
                        v.trim() === '' ? null : v.trim().replace(',', '.'),
                    ]),
                ),
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setErrors([]),
                onError: (e) => setErrors([...new Set(Object.values(e))]),
            },
        );
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Penilaian Rapor',
                    href: ReportGradeController.index.url({ query: { term } }),
                },
                {
                    title: `${assignment.subject} · ${assignment.classroom}`,
                    href: ReportGradeController.show.url(assignment.id, {
                        query: { term },
                    }),
                },
                { title: current.code, href: '#' },
            ]}
        >
            <Head
                title={`Nilai ${current.code} ${assignment.subject} ${assignment.classroom}`}
            />

            <div className="@container space-y-4">
                <AssignmentHeader
                    props={props}
                    active="tests"
                    title={`Nilai ${current.label} (${current.code})`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link
                                    href={ReportGradeController.show.url(
                                        assignment.id,
                                        { query: { term } },
                                    )}
                                >
                                    <ArrowLeft
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Kembali
                                </Link>
                            </Button>
                            <Button asChild variant="soft">
                                <a
                                    href={ReportGradeController.exportRdm.url(
                                        assignment.id,
                                        { query: { jenis: 'tes', term } },
                                    )}
                                >
                                    <FileSpreadsheet
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Export RDM
                                </a>
                            </Button>
                            {editable && (
                                <Button
                                    variant="outline"
                                    onClick={() => setImportOpen(true)}
                                >
                                    <Upload
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Upload
                                </Button>
                            )}
                            {editable && (
                                <Button
                                    onClick={save}
                                    disabled={saving || dirty === 0}
                                >
                                    <Save
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Simpan{dirty > 0 ? ` (${dirty})` : ''}
                                </Button>
                            )}
                        </div>
                    }
                />

                <p className="rounded-lg border border-primary/20 bg-primary/5 px-4 py-3 text-sm">
                    Isi nilai tes {current.code} langsung di tabel lalu Simpan.
                    Nilai Batas Ketercapaian {current.code}: <b>{kktp}</b>.
                    Kosong berarti belum dinilai (bukan 0).
                </p>
                {errors.length > 0 && <InputError message={errors[0]} />}

                {students.length === 0 ? (
                    <EmptyState
                        title="Belum ada siswa aktif"
                        description="Siswa muncul setelah dimasukkan ke kelas ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="w-10 px-2 py-2">No</th>
                                    <th className="px-3 py-2">NISN</th>
                                    <th className="min-w-48 px-3 py-2">Nama</th>
                                    <th className="w-12 px-2 py-2">L/P</th>
                                    <th className="w-28 px-2 py-2">
                                        Nilai {current.code}
                                    </th>
                                    <th className="w-36 px-2 py-2">
                                        Keterangan
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {students.map((r, i) => {
                                    const value = draft[r.student_id] ?? '';
                                    const rounded = roundScore(value);

                                    return (
                                        <tr
                                            key={r.student_id}
                                            className="border-b last:border-b-0"
                                        >
                                            <td className="px-2 py-1.5 text-center tabular-nums">
                                                {i + 1}
                                            </td>
                                            <td className="px-3 py-1.5 tabular-nums">
                                                {r.nisn ?? r.nis}
                                            </td>
                                            <th
                                                scope="row"
                                                className="px-3 py-1.5 text-left font-medium"
                                            >
                                                {r.name}
                                            </th>
                                            <td className="px-2 py-1.5 text-center">
                                                {r.gender ?? '–'}
                                            </td>
                                            <td className="px-2 py-1.5">
                                                <Input
                                                    data-test-input
                                                    inputMode="decimal"
                                                    aria-label={`Nilai ${current.code} ${r.name}`}
                                                    className="mx-auto h-8 w-20 text-center tabular-nums"
                                                    value={value}
                                                    disabled={!editable}
                                                    onKeyDown={moveFocus}
                                                    onChange={(e) =>
                                                        setDraft((d) => ({
                                                            ...d,
                                                            [r.student_id]:
                                                                e.target.value,
                                                        }))
                                                    }
                                                />
                                            </td>
                                            <td className="px-2 py-1.5 text-center">
                                                {rounded === null ? (
                                                    <span className="text-muted-foreground">
                                                        Belum diisi
                                                    </span>
                                                ) : rounded >= kktp ? (
                                                    <StatusBadge variant="success">
                                                        Tercapai
                                                    </StatusBadge>
                                                ) : (
                                                    <StatusBadge variant="destructive">
                                                        Belum tercapai
                                                    </StatusBadge>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
            <ExcelImportDialog
                open={importOpen}
                onOpenChange={setImportOpen}
                title={`Upload nilai ${current.code}`}
                description={`Satu sheet berisi nilai tes ${current.code} per siswa.`}
                templateUrl={ReportGradeController.testsTemplate.url(
                    assignment.id,
                    { query: { term } },
                )}
                uploadUrl={ReportGradeController.testsImport.url(assignment.id)}
                term={term}
            />
        </StaffLayout>
    );
}

ReportGradeTests.layout = (page: ReactNode) => page;
