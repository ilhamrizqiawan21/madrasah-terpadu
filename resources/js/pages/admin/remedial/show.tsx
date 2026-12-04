import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    BookOpen,
    Download,
    Laptop,
    Save,
    UserMinus,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import ReportRemedialController from '@/actions/App/Http/Controllers/Admin/ReportRemedialController';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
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
import { Textarea } from '@/components/ui/textarea';
import StaffLayout from '@/layouts/staff-layout';
import { formatDate } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type ParticipantRow = {
    mastery_override: boolean | null;
    id: number;
    student_id: number;
    nis: string;
    name: string;
    original_score: string | null;
    remedial_score: string | null;
    applied_score: string | null;
    attempt: number;
    status: string;
    status_label: string;
    note: string | null;
    guidance_note: string | null;
};

type CbtPreview = {
    exam_id: number;
    exam_title: string;
    exam_status: string;
    can_pull: boolean;
    incomplete_count: number;
    items: {
        participant_id: number;
        student_name: string;
        session_status: string | null;
        cbt_score: number | null;
        incomplete: boolean;
        current_remedial_score: string | null;
    }[];
};

type Props = {
    program: {
        id: number;
        classroom: string;
        subject: string;
        term: string;
        term_label: string;
        component: string;
        component_label: string;
        method: string;
        method_label: string;
        scheduled_on: string | null;
        instructions: string | null;
        status: string;
        status_label: string;
        kktp: number;
        cap_mode: 'tanpa_batas' | 'kktp';
        cap_mode_label: string;
        exam_id: number | null;
    };
    participants: ParticipantRow[];
    cbtPreview?: CbtPreview | null;
    sourceExams?: { value: string; label: string }[];
};

function computePreview(
    original: string | null,
    remedial: string,
    status: string,
    kktp: number,
    capMode: 'tanpa_batas' | 'kktp',
): string {
    if (status !== 'dinilai' || remedial.trim() === '') {
        return '—';
    }
    const num = Number(remedial);
    if (Number.isNaN(num) || num < 0 || num > 100) {
        return '—';
    }
    const capped = capMode === 'kktp' ? Math.min(num, kktp) : num;
    const origNum = original !== null ? Number(original) : null;
    const applied =
        origNum !== null && !Number.isNaN(origNum)
            ? Math.max(origNum, capped)
            : capped;

    return applied.toFixed(2);
}

export default function RemedialShow({
    program,
    participants,
    cbtPreview = null,
    sourceExams = [],
}: Props) {
    const [sourceExamId, setSourceExamId] = useState('none');
    const [creatingCbt, setCreatingCbt] = useState(false);
    const [pullingCbt, setPullingCbt] = useState(false);
    const [rows, setRows] = useState(
        participants.map((p) => ({
            participant_id: p.id,
            mastery_override: p.mastery_override === true,
            status: p.status,
            remedial_score: p.remedial_score ?? '',
            note: p.note ?? '',
        })),
    );
    const [excludeTarget, setExcludeTarget] = useState<ParticipantRow | null>(
        null,
    );
    const [guidanceTarget, setGuidanceTarget] = useState<ParticipantRow | null>(
        null,
    );

    const scoreForm = useForm<{ entries: typeof rows }>({ entries: rows });
    const excludeForm = useForm({ reason: '' });
    const guidanceForm = useForm({ guidance_note: '' });

    const updateRow = (
        participantId: number,
        patch: Partial<(typeof rows)[number]>,
    ): void => {
        setRows((prev) =>
            prev.map((r) =>
                r.participant_id === participantId ? { ...r, ...patch } : r,
            ),
        );
    };

    const submitScores = (e: FormEvent): void => {
        e.preventDefault();
        scoreForm.transform(() => ({
            entries: rows
                .filter((r) => r.status !== 'dikecualikan')
                .map((r) => ({
                    ...r,
                    mastery_override: r.mastery_override ? true : null,
                })),
        }));
        scoreForm.post(ReportRemedialController.saveScores.url(program.id), {
            preserveScroll: true,
            onSuccess: () => toast.success('Nilai remedial tersimpan.'),
        });
    };

    const submitExclude = (e: FormEvent): void => {
        e.preventDefault();
        if (!excludeTarget) {
            return;
        }
        excludeForm.post(
            ReportRemedialController.excludeParticipant.url(excludeTarget.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Peserta dikeluarkan.');
                    setExcludeTarget(null);
                },
            },
        );
    };

    const submitGuidance = (e: FormEvent): void => {
        e.preventDefault();
        if (!guidanceTarget) {
            return;
        }
        guidanceForm.post(
            ReportRemedialController.recordGuidance.url(guidanceTarget.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Catatan bimbingan tersimpan.');
                    setGuidanceTarget(null);
                },
            },
        );
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                { title: 'Remedial', href: ReportRemedialController.index() },
                {
                    title: program.component_label,
                    href: ReportRemedialController.show(program.id),
                },
            ]}
        >
            <Head title={`Remedial · ${program.subject}`} />

            <div className="@container min-w-0 space-y-4 text-foreground">
                <PageHeader
                    title={`${program.subject} · ${program.classroom}`}
                    description={`${program.term_label} · ${program.component_label}`}
                    actions={
                        <Button asChild variant="outline" size="sm">
                            <Link href={ReportRemedialController.index.url()}>
                                <ArrowLeft className="size-4" />
                                Kembali
                            </Link>
                        </Button>
                    }
                />

                <dl className="grid grid-cols-2 gap-x-6 gap-y-4 rounded-lg border border-border bg-card p-4 text-sm sm:grid-cols-4">
                    {[
                        ['Metode', program.method_label],
                        [
                            'Jadwal',
                            program.scheduled_on
                                ? formatDate(program.scheduled_on)
                                : 'Belum dijadwalkan',
                        ],
                        ['KKTP', String(program.kktp)],
                        ['Aturan nilai', program.cap_mode_label],
                    ].map(([label, value]) => (
                        <div key={label} className="space-y-1">
                            <dt className="text-xs text-muted-foreground">
                                {label}
                            </dt>
                            <dd className="font-medium">{value}</dd>
                        </div>
                    ))}
                </dl>

                {program.instructions ? (
                    <p className="rounded-lg border border-border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">
                        {program.instructions}
                    </p>
                ) : null}

                {program.method === 'cbt' ? (
                    <section
                        aria-label="CBT Remedial"
                        className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 text-sm font-semibold">
                                <Laptop className="size-4 text-primary" />
                                Ujian CBT Remedial
                            </h2>
                            {cbtPreview ? (
                                <StatusBadge
                                    variant={
                                        cbtPreview.can_pull
                                            ? 'success'
                                            : 'attention'
                                    }
                                >
                                    Status ujian: {cbtPreview.exam_status}
                                </StatusBadge>
                            ) : null}
                        </div>

                        {!cbtPreview ? (
                            <div className="flex flex-wrap items-end gap-3">
                                <div className="grid min-w-56 flex-1 gap-1.5">
                                    <Label htmlFor="rem-src-exam">
                                        Salin soal dari ujian sumber (opsional)
                                    </Label>
                                    <Select
                                        value={sourceExamId}
                                        onValueChange={setSourceExamId}
                                    >
                                        <SelectTrigger id="rem-src-exam">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Buat ujian kosong
                                            </SelectItem>
                                            {sourceExams.map((e) => (
                                                <SelectItem
                                                    key={e.value}
                                                    value={e.value}
                                                >
                                                    {e.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <Button
                                    type="button"
                                    disabled={creatingCbt}
                                    onClick={() => {
                                        setCreatingCbt(true);
                                        router.post(
                                            ReportRemedialController.createCbtExam.url(
                                                program.id,
                                            ),
                                            {
                                                source_exam_id:
                                                    sourceExamId === 'none'
                                                        ? null
                                                        : Number(sourceExamId),
                                            },
                                            {
                                                preserveScroll: true,
                                                onFinish: () =>
                                                    setCreatingCbt(false),
                                            },
                                        );
                                    }}
                                >
                                    Buat ujian CBT remedial
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                <p className="text-xs text-muted-foreground">
                                    {cbtPreview.exam_title} · Sesi belum
                                    lengkap:{' '}
                                    <strong className="tabular-nums">
                                        {cbtPreview.incomplete_count}
                                    </strong>
                                </p>
                                <div className="overflow-x-auto rounded-md border border-border">
                                    <table className="w-full text-xs">
                                        <thead>
                                            <tr className="border-b border-border bg-muted/40 text-left text-muted-foreground">
                                                <th className="px-3 py-2">
                                                    Siswa
                                                </th>
                                                <th className="px-3 py-2">
                                                    Sesi CBT
                                                </th>
                                                <th className="px-3 py-2 text-right">
                                                    Skor CBT
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {cbtPreview.items.map((item) => (
                                                <tr key={item.participant_id}>
                                                    <td className="px-3 py-2 font-medium">
                                                        {item.student_name}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {item.incomplete ? (
                                                            <StatusBadge variant="attention">
                                                                Belum lengkap (
                                                                {item.session_status ??
                                                                    'belum mulai'}
                                                                )
                                                            </StatusBadge>
                                                        ) : (
                                                            <StatusBadge variant="success">
                                                                Selesai
                                                            </StatusBadge>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                        {item.cbt_score ?? '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={
                                        !cbtPreview.can_pull || pullingCbt
                                    }
                                    onClick={() => {
                                        setPullingCbt(true);
                                        router.post(
                                            ReportRemedialController.pullCbtScores.url(
                                                program.id,
                                            ),
                                            {},
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    toast.success(
                                                        'Nilai CBT ditarik ke remedial.',
                                                    ),
                                                onFinish: () =>
                                                    setPullingCbt(false),
                                            },
                                        );
                                    }}
                                >
                                    <Download className="size-3.5" />
                                    Tarik nilai CBT
                                </Button>
                            </div>
                        )}
                    </section>
                ) : null}

                {(scoreForm.errors as Record<string, string>).term ? (
                    <p className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive">
                        {(scoreForm.errors as Record<string, string>).term}
                    </p>
                ) : null}

                <form onSubmit={submitScores} className="space-y-4">
                    <div className="overflow-x-auto rounded-lg border border-border bg-card">
                        <table className="w-full min-w-[920px] text-sm text-foreground">
                            <thead>
                                <tr className="border-b border-border bg-table-header text-center text-sm font-semibold">
                                    <th className="px-3 py-2.5">Siswa</th>
                                    <th className="px-3 py-2.5">Nilai asli</th>
                                    <th className="px-3 py-2.5">Status</th>
                                    <th className="px-3 py-2.5">Ketuntasan</th>
                                    <th className="px-3 py-2.5">
                                        Nilai remedial
                                    </th>
                                    <th className="px-3 py-2.5">
                                        Nilai dipakai
                                    </th>
                                    <th className="px-3 py-2.5 text-center">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {participants.map((p) => {
                                    const state = rows.find(
                                        (r) => r.participant_id === p.id,
                                    );
                                    const excluded =
                                        p.status === 'dikecualikan';
                                    const preview = state
                                        ? computePreview(
                                              p.original_score,
                                              state.remedial_score,
                                              state.status,
                                              program.kktp,
                                              program.cap_mode,
                                          )
                                        : '—';

                                    return (
                                        <tr
                                            key={p.id}
                                            className="transition-colors hover:bg-muted/30"
                                        >
                                            <td className="px-3 py-2.5">
                                                <div className="font-medium">
                                                    {p.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground tabular-nums">
                                                    {p.nis}
                                                </div>
                                                {p.guidance_note ? (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        Bimbingan:{' '}
                                                        {p.guidance_note}
                                                    </p>
                                                ) : null}
                                            </td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">
                                                {p.original_score ?? '—'}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                {excluded ? (
                                                    <StatusBadge variant="muted">
                                                        Dikecualikan
                                                    </StatusBadge>
                                                ) : (
                                                    <Select
                                                        value={
                                                            state?.status ??
                                                            p.status
                                                        }
                                                        onValueChange={(v) =>
                                                            updateRow(p.id, {
                                                                status: v,
                                                            })
                                                        }
                                                    >
                                                        <SelectTrigger
                                                            className="w-32 text-foreground"
                                                            aria-label={`Status ${p.name}`}
                                                        >
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="menunggu">
                                                                Menunggu
                                                            </SelectItem>
                                                            <SelectItem value="dinilai">
                                                                Dinilai
                                                            </SelectItem>
                                                            <SelectItem value="tidak_hadir">
                                                                Tidak hadir
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                {!excluded && (
                                                    <div className="space-y-2">
                                                        <StatusBadge
                                                            variant={
                                                                state?.mastery_override ||
                                                                (preview !==
                                                                    '—' &&
                                                                    Number(
                                                                        preview,
                                                                    ) >=
                                                                        program.kktp)
                                                                    ? 'success'
                                                                    : 'muted'
                                                            }
                                                        >
                                                            {state?.mastery_override ||
                                                            (preview !== '—' &&
                                                                Number(
                                                                    preview,
                                                                ) >=
                                                                    program.kktp)
                                                                ? 'Tuntas'
                                                                : preview ===
                                                                    '—'
                                                                  ? 'Belum dinilai'
                                                                  : 'Belum tuntas'}
                                                        </StatusBadge>
                                                        {preview !== '—' &&
                                                            Number(preview) <
                                                                program.kktp && (
                                                                <Label className="flex items-center gap-2 text-xs whitespace-nowrap">
                                                                    <Checkbox
                                                                        checked={
                                                                            state?.mastery_override ??
                                                                            false
                                                                        }
                                                                        onCheckedChange={(
                                                                            checked,
                                                                        ) =>
                                                                            updateRow(
                                                                                p.id,
                                                                                {
                                                                                    mastery_override:
                                                                                        checked ===
                                                                                        true,
                                                                                },
                                                                            )
                                                                        }
                                                                    />
                                                                    Tuntaskan
                                                                    siswa
                                                                </Label>
                                                            )}
                                                    </div>
                                                )}
                                                {excluded && (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                {excluded ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        {p.note ?? '—'}
                                                    </span>
                                                ) : (
                                                    <Input
                                                        type="number"
                                                        min={0}
                                                        max={100}
                                                        step="0.01"
                                                        className="w-24 text-right tabular-nums"
                                                        aria-label={`Nilai remedial ${p.name}`}
                                                        value={
                                                            state?.remedial_score ??
                                                            ''
                                                        }
                                                        disabled={
                                                            state?.status ===
                                                            'tidak_hadir'
                                                        }
                                                        onChange={(e) =>
                                                            updateRow(p.id, {
                                                                remedial_score:
                                                                    e.target
                                                                        .value,
                                                                status:
                                                                    e.target.value.trim() !==
                                                                    ''
                                                                        ? 'dinilai'
                                                                        : (state?.status ??
                                                                          'menunggu'),
                                                            })
                                                        }
                                                    />
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5 text-right font-semibold tabular-nums">
                                                {excluded
                                                    ? '—'
                                                    : preview !== '—'
                                                      ? preview
                                                      : (p.applied_score ??
                                                        '—')}
                                            </td>
                                            <td className="px-3 py-2.5 text-center">
                                                <div className="flex justify-center gap-1">
                                                    {!excluded ? (
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            title="Keluarkan peserta"
                                                            aria-label={`Keluarkan ${p.name}`}
                                                            onClick={() => {
                                                                excludeForm.reset();
                                                                setExcludeTarget(
                                                                    p,
                                                                );
                                                            }}
                                                        >
                                                            <UserMinus className="size-4" />
                                                        </Button>
                                                    ) : null}
                                                    {!excluded ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => {
                                                                guidanceForm.setData(
                                                                    'guidance_note',
                                                                    p.guidance_note ??
                                                                        '',
                                                                );
                                                                setGuidanceTarget(
                                                                    p,
                                                                );
                                                            }}
                                                        >
                                                            <BookOpen className="size-3.5" />
                                                            Catat bimbingan
                                                        </Button>
                                                    ) : null}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    <div className="flex justify-end border-t border-border pt-4">
                        <Button type="submit" disabled={scoreForm.processing}>
                            <Save className="size-4" />
                            {scoreForm.processing
                                ? 'Menyimpan…'
                                : 'Simpan nilai remedial'}
                        </Button>
                    </div>
                </form>
            </div>

            <FormDialog
                open={excludeTarget !== null}
                onOpenChange={(o) => !o && setExcludeTarget(null)}
                title={`Keluarkan peserta · ${excludeTarget?.name ?? ''}`}
                description="Alasan wajib diisi dan dicatat di log audit."
                onSubmit={submitExclude}
                processing={excludeForm.processing}
                submitLabel="Keluarkan peserta"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="rem-ex-reason">Alasan</Label>
                    <Textarea
                        id="rem-ex-reason"
                        value={excludeForm.data.reason}
                        onChange={(e) =>
                            excludeForm.setData('reason', e.target.value)
                        }
                        maxLength={500}
                    />
                    <InputError message={excludeForm.errors.reason} />
                </div>
            </FormDialog>

            <FormDialog
                open={guidanceTarget !== null}
                onOpenChange={(o) => !o && setGuidanceTarget(null)}
                title={`Catat bimbingan · ${guidanceTarget?.name ?? ''}`}
                description="Catatan tindak lanjut pembelajaran siswa."
                onSubmit={submitGuidance}
                processing={guidanceForm.processing}
                submitLabel="Simpan bimbingan"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="rem-guid-note">Catatan bimbingan</Label>
                    <Textarea
                        id="rem-guid-note"
                        value={guidanceForm.data.guidance_note}
                        onChange={(e) =>
                            guidanceForm.setData(
                                'guidance_note',
                                e.target.value,
                            )
                        }
                        maxLength={1000}
                    />
                    <InputError message={guidanceForm.errors.guidance_note} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

RemedialShow.layout = (page: ReactNode) => page;
