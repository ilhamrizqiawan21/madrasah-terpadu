import { Head, router, useForm } from '@inertiajs/react';
import { FileSpreadsheet, LockOpen, Pencil, Send, Upload } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { FormDialog } from '@/components/app/form-dialog';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { RdmImportDialog } from '@/components/report/rdm-import-dialog';
import type { AssignmentHeaderProps } from '@/components/report/report-shared';
import {
    AssignmentHeader,
    achievementVariant,
    displayScore,
} from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Row = {
    student_id: number;
    nisn: string | null;
    nis: string;
    name: string;
    average: string | null;
    test: string | null;
    mid_test: string | null;
    remedial_originals?: {
        scopes: Record<number, string | null>;
        mid_test: string | null;
        final_test: string | null;
    };
    report_score: number | null;
    achievement: string | null;
    achievement_label: string | null;
    description: string | null;
    description_edited: boolean;
    status: string;
};

type Props = AssignmentHeaderProps & {
    students: Row[];
    descriptionMax: number;
};

/**
 * Penilaian (rapor-sts layar 09): rerata sumatif, nilai tes, nilai rapor, dan capaian kompetensi
 * otomatis per siswa (bisa diedit). Kirim aktif bila semua siswa punya nilai rapor.
 */
export default function ReportGradeAssessment(props: Props) {
    const { assignment, term, terms, weights, students, can, descriptionMax } =
        props;
    const current = terms.find((t) => t.value === term) ?? terms[0];
    const submitted = props.submittedAt !== null;
    const editable = can.edit && !submitted;
    const missing = students.filter((s) => s.report_score === null).length;

    const [confirm, setConfirm] = useState<'submit' | 'reopen' | null>(null);
    const [busy, setBusy] = useState(false);
    const [rdmOpen, setRdmOpen] = useState(false);
    const [describing, setDescribing] = useState<Row | null>(null);
    const form = useForm({ term, description: '' });

    const send = (): void => {
        const options = {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setConfirm(null),
        };

        if (confirm === 'reopen') {
            router.delete(ReportGradeController.reopen.url(assignment.id), {
                ...options,
                data: { term },
            });
        } else {
            router.post(
                ReportGradeController.submit.url(assignment.id),
                { term },
                options,
            );
        }
    };

    const openDescription = (row: Row): void => {
        form.clearErrors();
        form.setData({ term, description: row.description ?? '' });
        setDescribing(row);
    };

    const saveDescription = (event: FormEvent, reset = false): void => {
        event.preventDefault();

        if (!describing) {
            return;
        }

        form.transform((data) => ({
            ...data,
            description: reset ? '' : data.description,
        }));
        form.put(
            ReportGradeController.updateDescription.url({
                assignment: assignment.id,
                student: describing.student_id,
            }),
            { preserveScroll: true, onSuccess: () => setDescribing(null) },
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
            ]}
        >
            <Head
                title={`Penilaian ${assignment.subject} ${assignment.classroom}`}
            />

            <div className="@container space-y-4">
                <AssignmentHeader
                    props={props}
                    active="assessment"
                    title={`Penilaian ${current.label}`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="soft">
                                        <FileSpreadsheet
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Export RDM
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={ReportGradeController.exportRdm.url(
                                                assignment.id,
                                                { query: { jenis: 'sumatif' } },
                                            )}
                                        >
                                            Nilai sumatif (sheet SUM)
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a
                                            href={ReportGradeController.exportRdm.url(
                                                assignment.id,
                                                {
                                                    query: {
                                                        jenis: 'tes',
                                                        term,
                                                    },
                                                },
                                            )}
                                        >
                                            Nilai tes {current.code}
                                        </a>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            {editable && (
                                <Button
                                    variant="soft"
                                    onClick={() => setRdmOpen(true)}
                                >
                                    <Upload
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Impor dari RDM
                                </Button>
                            )}
                            {can.edit && !submitted && (
                                <Button
                                    onClick={() => setConfirm('submit')}
                                    disabled={!props.complete}
                                    title={
                                        props.complete
                                            ? undefined
                                            : `${missing} siswa belum punya nilai rapor`
                                    }
                                >
                                    <Send
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Kirim
                                </Button>
                            )}
                            {can.reopen && submitted && !props.locked && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirm('reopen')}
                                >
                                    <LockOpen
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Batal kirim
                                </Button>
                            )}
                        </div>
                    }
                />

                <p className="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm">
                    <b>Export RDM</b> menghasilkan berkas Excel sesuai template
                    nilai RDM, dan <b>Impor dari RDM</b> membaca template RDM
                    yang sudah diisi, sehingga nilai tidak perlu diketik ulang
                    di salah satu sisi. Setelah <b>Kirim</b>, nilai terkunci dan
                    hanya bisa dibuka oleh wali kelas atau operator.
                    {!submitted &&
                        missing > 0 &&
                        ` Masih ada ${missing} siswa dengan nilai rapor "–".`}
                </p>

                {students.length === 0 ? (
                    <EmptyState
                        title="Belum ada siswa aktif"
                        description="Siswa muncul setelah dimasukkan ke kelas ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full min-w-[56rem] border-collapse text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="w-10 px-2 py-2">No</th>
                                    <th className="px-3 py-2">NISN</th>
                                    <th className="min-w-48 px-3 py-2">Nama</th>
                                    <th className="px-2 py-2">
                                        Rerata Sumatif
                                    </th>
                                    {term === 'final' &&
                                        weights.mid_test > 0 && (
                                            <th className="px-2 py-2">STS</th>
                                        )}
                                    <th className="px-2 py-2">
                                        {current.code}
                                    </th>
                                    <th className="px-2 py-2">
                                        Nilai Rapor {current.code}
                                    </th>
                                    <th className="w-[40%] min-w-72 px-3 py-2">
                                        Capaian Kompetensi
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {students.map((s, i) => (
                                    <tr
                                        key={s.student_id}
                                        className="border-b align-top last:border-b-0"
                                    >
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {i + 1}
                                        </td>
                                        <td className="px-3 py-2 tabular-nums">
                                            {s.nisn ?? s.nis}
                                        </td>
                                        <th
                                            scope="row"
                                            className="px-3 py-2 text-left font-medium"
                                        >
                                            {s.name}
                                        </th>
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {displayScore(s.average)}
                                            {s.remedial_originals &&
                                            Object.keys(
                                                s.remedial_originals.scopes,
                                            ).length > 0 ? (
                                                <span
                                                    title={`Nilai asli sumatif sebelum remedial: ${Object.values(
                                                        s.remedial_originals
                                                            .scopes,
                                                    )
                                                        .map((v) => v ?? '—')
                                                        .join(', ')}`}
                                                    className="ml-1 inline-flex size-4 items-center justify-center rounded bg-amber-500/15 text-[10px] font-bold text-amber-700 dark:text-amber-400"
                                                >
                                                    R
                                                </span>
                                            ) : null}
                                        </td>
                                        {term === 'final' &&
                                            weights.mid_test > 0 && (
                                                <td className="px-2 py-2 text-center tabular-nums">
                                                    {displayScore(s.mid_test)}
                                                    {s.remedial_originals
                                                        ?.mid_test ? (
                                                        <span
                                                            title={`Nilai asli STS: ${s.remedial_originals.mid_test}`}
                                                            className="ml-1 inline-flex size-4 items-center justify-center rounded bg-amber-500/15 text-[10px] font-bold text-amber-700 dark:text-amber-400"
                                                        >
                                                            R
                                                        </span>
                                                    ) : null}
                                                </td>
                                            )}
                                        <td className="px-2 py-2 text-center tabular-nums">
                                            {displayScore(s.test)}
                                            {(
                                                term === 'mid'
                                                    ? s.remedial_originals
                                                          ?.mid_test
                                                    : s.remedial_originals
                                                          ?.final_test
                                            ) ? (
                                                <span
                                                    title={`Nilai asli tes: ${term === 'mid' ? s.remedial_originals?.mid_test : s.remedial_originals?.final_test}`}
                                                    className="ml-1 inline-flex size-4 items-center justify-center rounded bg-amber-500/15 text-[10px] font-bold text-amber-700 dark:text-amber-400"
                                                >
                                                    R
                                                </span>
                                            ) : null}
                                        </td>
                                        <td className="px-2 py-2 text-center">
                                            <span className="text-base font-semibold tabular-nums">
                                                {displayScore(s.report_score)}
                                            </span>
                                            {s.achievement && (
                                                <StatusBadge
                                                    variant={
                                                        achievementVariant[
                                                            s.achievement
                                                        ]
                                                    }
                                                    className="mt-1 block"
                                                >
                                                    {s.achievement_label}
                                                </StatusBadge>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            {s.report_score === null ? (
                                                <span className="text-muted-foreground">
                                                    {s.status}
                                                </span>
                                            ) : (
                                                <div className="flex items-start gap-2">
                                                    <p className="flex-1 text-pretty">
                                                        {s.description}
                                                        {s.description_edited && (
                                                            <StatusBadge
                                                                variant="muted"
                                                                className="ml-2"
                                                            >
                                                                Diedit
                                                            </StatusBadge>
                                                        )}
                                                    </p>
                                                    {editable && (
                                                        <Button
                                                            size="icon"
                                                            variant="ghost"
                                                            aria-label={`Edit capaian ${s.name}`}
                                                            onClick={() =>
                                                                openDescription(
                                                                    s,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-4" />
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                title={
                    confirm === 'reopen'
                        ? `Batalkan kiriman nilai ${current.code}?`
                        : `Kirim nilai ${current.code}?`
                }
                description={
                    confirm === 'reopen'
                        ? 'Guru bisa memperbaiki nilai lagi. Kirim ulang setelah selesai.'
                        : 'Setelah dikirim, nilai mapel-kelas ini terkunci untuk guru. Wali kelas atau operator bisa membatalkan kiriman.'
                }
                confirmLabel={confirm === 'reopen' ? 'Batal kirim' : 'Kirim'}
                loading={busy}
                onConfirm={send}
            />

            <FormDialog
                open={describing !== null}
                onOpenChange={(open) => !open && setDescribing(null)}
                title={`Capaian kompetensi ${describing?.name ?? ''}`}
                description="Kosongkan atau pilih Kembalikan ke otomatis untuk memakai kalimat dari nilai SUM."
                onSubmit={(e) => saveDescription(e)}
                processing={form.processing}
            >
                <div className="space-y-2">
                    <Label htmlFor="cap-desc">Capaian kompetensi</Label>
                    <Textarea
                        id="cap-desc"
                        rows={5}
                        maxLength={descriptionMax}
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData('description', e.target.value)
                        }
                    />
                    <p className="text-xs text-muted-foreground tabular-nums">
                        {form.data.description.length}/{descriptionMax}
                    </p>
                    <InputError message={form.errors.description} />
                </div>
                {describing?.description_edited && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={(e) => saveDescription(e, true)}
                    >
                        Kembalikan ke otomatis
                    </Button>
                )}
            </FormDialog>
            <RdmImportDialog
                open={rdmOpen}
                onOpenChange={setRdmOpen}
                uploadUrl={ReportGradeController.rdmImport.url(assignment.id)}
                term={term}
            />
        </StaffLayout>
    );
}

ReportGradeAssessment.layout = (page: ReactNode) => page;
