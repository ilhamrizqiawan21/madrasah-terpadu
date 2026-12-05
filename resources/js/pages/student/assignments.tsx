import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Paperclip } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import StudentAssignmentController from '@/actions/App/Http/Controllers/Student/AssignmentController';
import HomeController from '@/actions/App/Http/Controllers/Student/HomeController';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import StudentLayout from '@/layouts/student-layout';
import { formatDateTime, formatTime } from '@/lib/format';

type AssignmentRow = {
    id: number;
    subject_name: string;
    teacher_name: string;
    title: string;
    description: string | null;
    due_at: string;
    has_attachment: boolean;
    submission: {
        submitted_at: string | null;
        late: boolean;
        file_name: string | null;
        note: string | null;
        score: number | null;
        feedback: string | null;
    } | null;
};

type Props = {
    student: {
        id: number;
        name: string;
        nis: string;
        nisn: string | null;
        unit: string;
        classroom: string | null;
    };
    assignments: AssignmentRow[];
};

export default function StudentAssignments({ student, assignments }: Props) {
    return (
        <>
            <Head title={`Tugas & PR — ${student.name}`} />

            <div className="space-y-4">
                <div className="flex items-center justify-between gap-2">
                    <div>
                        <h2 className="text-base font-semibold">
                            Tugas &amp; PR
                        </h2>
                        <p className="text-xs text-muted-foreground">
                            {student.classroom
                                ? `Rombel ${student.classroom}`
                                : 'Belum terdaftar di rombel aktif'}
                        </p>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={HomeController.url()}>
                            <ArrowLeft className="size-3.5" />
                            Beranda
                        </Link>
                    </Button>
                </div>

                {assignments.length === 0 ? (
                    <section className="rounded-xl border border-border bg-card p-6 text-center text-sm text-muted-foreground">
                        Belum ada tugas atau PR untuk rombel kamu.
                    </section>
                ) : (
                    <ul className="space-y-3">
                        {assignments.map((item) => (
                            <li
                                key={item.id}
                                className="rounded-xl border border-border bg-card p-4 shadow-xs"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <p className="text-xs font-medium text-primary">
                                            {item.subject_name}
                                        </p>
                                        <h3 className="text-sm font-semibold">
                                            {item.title}
                                        </h3>
                                    </div>
                                    <span className="shrink-0 text-xs text-muted-foreground">
                                        Tenggat <DateText value={item.due_at} />{' '}
                                        {formatTime(item.due_at)}
                                    </span>
                                </div>
                                {item.description && (
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        {item.description}
                                    </p>
                                )}
                                <div className="mt-3 flex items-center justify-between border-t border-border pt-2 text-xs text-muted-foreground">
                                    <span>Guru: {item.teacher_name}</span>
                                    {item.has_attachment && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            className="min-h-10"
                                            asChild
                                        >
                                            <a
                                                href={StudentAssignmentController.attachment.url(
                                                    { assignment: item.id },
                                                )}
                                            >
                                                <Paperclip className="size-3.5" />
                                                Unduh lampiran
                                            </a>
                                        </Button>
                                    )}
                                </div>
                                <SubmissionBox item={item} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function SubmissionBox({ item }: { item: AssignmentRow }) {
    const sub = item.submission;
    const [open, setOpen] = useState(false);
    const form = useForm<{ file: File | null; note: string }>({
        file: null,
        note: sub?.note ?? '',
    });

    const send = (event: FormEvent): void => {
        event.preventDefault();
        form.post(
            StudentAssignmentController.submit.url({ assignment: item.id }),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    form.setData('file', null);
                },
            },
        );
    };

    if (sub && sub.score !== null) {
        return (
            <div className="mt-3 rounded-lg bg-muted/50 p-3 text-sm">
                <p className="font-medium">
                    Nilai:{' '}
                    <span className="text-lg tabular-nums">{sub.score}</span>
                </p>
                {sub.feedback && (
                    <p className="mt-1 text-muted-foreground">{sub.feedback}</p>
                )}
            </div>
        );
    }

    return (
        <div className="mt-3 space-y-2 text-sm">
            {sub?.submitted_at && (
                <p className="text-xs text-muted-foreground">
                    Terkirim {formatDateTime(sub.submitted_at)}
                    {sub.late && ' (terlambat, poin pelanggaran dicatat)'}
                    {sub.file_name && ` · ${sub.file_name}`}. Menunggu nilai
                    guru.
                </p>
            )}
            {!open ? (
                <Button
                    size="sm"
                    variant={sub?.submitted_at ? 'outline' : 'default'}
                    className="min-h-10"
                    onClick={() => setOpen(true)}
                >
                    {sub?.submitted_at ? 'Ganti jawaban' : 'Kirim jawaban'}
                </Button>
            ) : (
                <form onSubmit={send} className="space-y-2" noValidate>
                    {!sub?.submitted_at &&
                        new Date(item.due_at).getTime() < Date.now() && (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/30 bg-destructive/5 p-2 text-xs text-destructive"
                            >
                                Tenggat sudah lewat. Tugas tetap diterima,
                                tetapi dicatat terlambat dan poin pelanggaran
                                bertambah.
                            </p>
                        )}
                    <Input
                        type="file"
                        accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.zip"
                        aria-label="Berkas jawaban"
                        onChange={(e) =>
                            form.setData('file', e.target.files?.[0] ?? null)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        Foto lembar jawaban, PDF, Word, atau ZIP, maks 10 MB.
                    </p>
                    <InputError message={form.errors.file} />
                    <Textarea
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                        placeholder="Jawaban singkat atau catatan untuk guru (opsional)"
                        aria-label="Jawaban singkat"
                        maxLength={2000}
                    />
                    <InputError message={form.errors.note} />
                    <div className="flex gap-2">
                        <Button
                            type="submit"
                            size="sm"
                            className="min-h-10"
                            disabled={form.processing}
                        >
                            Kirim ke guru
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            className="min-h-10"
                            onClick={() => setOpen(false)}
                        >
                            Batal
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

StudentAssignments.layout = (page: ReactNode) => (
    <StudentLayout title="Tugas">{page}</StudentLayout>
);
