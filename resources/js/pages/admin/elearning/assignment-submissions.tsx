import { Head, useForm } from '@inertiajs/react';
import { Download, Paperclip } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AssignmentController from '@/actions/App/Http/Controllers/Admin/AssignmentController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { formatDateTime } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Row = {
    student_id: number;
    nis: string;
    name: string;
    submitted_at: string | null;
    late: boolean;
    has_file: boolean;
    is_image: boolean;
    file_name: string | null;
    note: string | null;
    score: number | null;
    feedback: string | null;
};

type Props = {
    assignment: {
        id: number;
        title: string;
        description: string | null;
        subject_name: string;
        classroom_name: string;
        teacher_name: string;
        due_at: string;
        has_attachment: boolean;
    };
    roster: Row[];
    canGrade: boolean;
};

export default function AssignmentSubmissions({
    assignment,
    roster,
    canGrade,
}: Props) {
    const [target, setTarget] = useState<Row | null>(null);
    const [previewTarget, setPreviewTarget] = useState<Row | null>(null);
    const form = useForm({ score: '', feedback: '' });

    const submitted = roster.filter((r) => r.submitted_at !== null).length;
    const graded = roster.filter((r) => r.score !== null);
    const average =
        graded.length > 0
            ? Math.round(
                  graded.reduce((sum, r) => sum + (r.score ?? 0), 0) /
                      graded.length,
              )
            : null;

    const openGrade = (row: Row): void => {
        form.clearErrors();
        form.setData({
            score: row.score === null ? '' : String(row.score),
            feedback: row.feedback ?? '',
        });
        setTarget(row);
    };

    const save = (event: FormEvent): void => {
        event.preventDefault();
        if (!target) {
            return;
        }
        form.put(
            AssignmentController.grade.url({
                assignment: assignment.id,
                student: target.student_id,
            }),
            { preserveScroll: true, onSuccess: () => setTarget(null) },
        );
    };

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'name',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <p className="font-medium">{row.name}</p>
                    <p className="text-xs text-muted-foreground">
                        NIS {row.nis}
                    </p>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Pengumpulan',
            render: (row) =>
                row.submitted_at === null ? (
                    <StatusBadge variant="muted">
                        Belum mengumpulkan
                    </StatusBadge>
                ) : (
                    <div className="space-y-1">
                        <StatusBadge variant={row.late ? 'warning' : 'success'}>
                            {row.late ? 'Terlambat' : 'Tepat waktu'}
                        </StatusBadge>
                        <p className="text-xs text-muted-foreground">
                            {formatDateTime(row.submitted_at)}
                        </p>
                    </div>
                ),
        },
        {
            key: 'answer',
            label: 'Jawaban',
            render: (row) => (
                <div className="max-w-xs space-y-1 text-sm">
                    {row.has_file && (
                        <div className="space-y-1.5">
                            {row.is_image && (
                                <button
                                    type="button"
                                    onClick={() => setPreviewTarget(row)}
                                    className="block overflow-hidden rounded-md border border-border bg-muted/30 transition hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    aria-label={`Pratinjau foto jawaban ${row.name}`}
                                >
                                    <img
                                        src={AssignmentController.answer.url(
                                            {
                                                assignment: assignment.id,
                                                student: row.student_id,
                                            },
                                            { query: { inline: 1 } },
                                        )}
                                        alt={
                                            row.file_name ??
                                            `Foto jawaban ${row.name}`
                                        }
                                        className="h-20 w-28 object-cover"
                                        loading="lazy"
                                    />
                                </button>
                            )}
                            <a
                                className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                href={AssignmentController.answer.url({
                                    assignment: assignment.id,
                                    student: row.student_id,
                                })}
                            >
                                <Download className="size-3.5" />
                                {row.file_name ?? 'Unduh berkas'}
                            </a>
                        </div>
                    )}
                    {row.note && (
                        <p className="whitespace-pre-line text-muted-foreground">
                            {row.note}
                        </p>
                    )}
                    {!row.has_file && !row.note && (
                        <span className="text-muted-foreground">—</span>
                    )}
                </div>
            ),
        },
        {
            key: 'score',
            label: 'Nilai',
            align: 'right',
            render: (row) => (
                <div className="text-right">
                    <p className="text-lg font-semibold tabular-nums">
                        {row.score ?? '—'}
                    </p>
                    {row.feedback && (
                        <p className="max-w-56 text-xs text-muted-foreground">
                            {row.feedback}
                        </p>
                    )}
                </div>
            ),
        },
        ...(canGrade
            ? [
                  {
                      key: 'actions',
                      label: 'Aksi',
                      align: 'center' as const,
                      render: (row: Row) => (
                          <Button
                              size="sm"
                              variant="outline"
                              onClick={() => openGrade(row)}
                          >
                              {row.score === null ? 'Beri nilai' : 'Ubah nilai'}
                          </Button>
                      ),
                  },
              ]
            : []),
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                { title: 'Tugas & PR', href: AssignmentController.index() },
                {
                    title: 'Pengumpulan',
                    href: AssignmentController.submissions(assignment.id),
                },
            ]}
        >
            <Head title={`Pengumpulan · ${assignment.title}`} />

            <div className="space-y-4">
                <PageHeader
                    title={assignment.title}
                    description={`${assignment.subject_name} · ${assignment.classroom_name} · tenggat ${formatDateTime(assignment.due_at)} · ${assignment.teacher_name}`}
                    actions={
                        assignment.has_attachment && (
                            <Button variant="soft" asChild>
                                <a
                                    href={AssignmentController.attachment.url({
                                        assignment: assignment.id,
                                    })}
                                >
                                    <Paperclip className="size-4" />
                                    Lampiran soal
                                </a>
                            </Button>
                        )
                    }
                />

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <StatTile label="Siswa rombel" value={roster.length} />
                    <StatTile label="Sudah mengumpulkan" value={submitted} />
                    <StatTile label="Sudah dinilai" value={graded.length} />
                    <StatTile label="Rata-rata nilai" value={average ?? '—'} />
                </div>

                <DataTable
                    columns={columns}
                    data={roster}
                    rowKey={(row) => row.student_id}
                    empty={{
                        title: 'Belum ada siswa di rombel ini',
                        description:
                            'Tempatkan siswa ke rombel lewat menu Siswa atau Kenaikan Kelas.',
                    }}
                />
            </div>

            <FormDialog
                open={target !== null}
                onOpenChange={(open) => !open && setTarget(null)}
                title={`Nilai tugas · ${target?.name ?? ''}`}
                description="Nilai 0–100. Siswa yang mengumpulkan di kertas juga bisa langsung dinilai."
                onSubmit={save}
                processing={form.processing}
                submitLabel="Simpan nilai"
            >
                <div className="space-y-4">
                    <div className="space-y-1.5">
                        <Label htmlFor="grade-score">Nilai (0–100)</Label>
                        <Input
                            id="grade-score"
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={100}
                            value={form.data.score}
                            onChange={(e) =>
                                form.setData('score', e.target.value)
                            }
                        />
                        <InputError message={form.errors.score} />
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="grade-feedback">
                            Catatan guru (opsional)
                        </Label>
                        <Textarea
                            id="grade-feedback"
                            value={form.data.feedback}
                            onChange={(e) =>
                                form.setData('feedback', e.target.value)
                            }
                            maxLength={1000}
                            placeholder="Apresiasi atau bagian yang perlu diperbaiki"
                        />
                        <InputError message={form.errors.feedback} />
                    </div>
                </div>
            </FormDialog>

            <Dialog
                open={previewTarget !== null}
                onOpenChange={(open) => !open && setPreviewTarget(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            Foto jawaban · {previewTarget?.name ?? ''}
                        </DialogTitle>
                        <DialogDescription>
                            {previewTarget?.file_name ??
                                'Berkas gambar jawaban'}
                        </DialogDescription>
                    </DialogHeader>
                    {previewTarget && (
                        <div className="flex justify-center rounded-lg border border-border bg-muted/20 p-2">
                            <img
                                src={AssignmentController.answer.url(
                                    {
                                        assignment: assignment.id,
                                        student: previewTarget.student_id,
                                    },
                                    { query: { inline: 1 } },
                                )}
                                alt={
                                    previewTarget.file_name ??
                                    `Foto jawaban ${previewTarget.name}`
                                }
                                className="max-h-[65vh] w-auto rounded object-contain"
                            />
                        </div>
                    )}
                    <DialogFooter className="gap-2">
                        {previewTarget && (
                            <Button variant="outline" asChild>
                                <a
                                    href={AssignmentController.answer.url({
                                        assignment: assignment.id,
                                        student: previewTarget.student_id,
                                    })}
                                >
                                    <Download className="size-4" />
                                    Unduh asli
                                </a>
                            </Button>
                        )}
                        <Button
                            type="button"
                            onClick={() => setPreviewTarget(null)}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </StaffLayout>
    );
}
