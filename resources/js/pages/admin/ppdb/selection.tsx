import { Head, router, useForm } from '@inertiajs/react';
import { CircleCheck, CircleX, UserCheck } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { StudentSearch } from '@/components/app/student-search';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { DateInput } from '@/components/app/date-input';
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
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type Option = { value: string; label: string };

type Row = {
    academic_year_id: number;
    id: number;
    unit_id: number;
    registration_number: string;
    name: string;
    unit: string;
    wave: string;
    status: string;
    status_label: string;
    academic_score: number | null;
    interview_score: number | null;
    average: number | null;
    decision: string;
    decision_label: string;
    decision_note: string | null;
    student_nis: string | null;
    missing_summary: string | null;
    flow?: string;
    result_announced?: boolean;
    disqualified_at?: string | null;
    expired?: boolean;
    disqualification_reason?: string | null;
    requirements_summary?: {
        ready_for_conversion: boolean;
        missing_reasons: string[];
    } | null;
};

type Announcement = {
    id: number;
    name: string;
    announced: boolean;
    show_scores: boolean;
    reregistration_deadline: string | null;
    passed: number;
    failed: number;
    pending: number;
    not_recorded: number;
    disabled_reason: string | null;
    per_applicant: boolean;
    announced_applicants: number;
};

type Props = {
    canManage?: boolean;
    waves: Option[];
    announcement: Announcement | null;
    applicants: PaginatedResource<Row>;
    filters: {
        unit_id: number | null;
        decision: string;
        search: string;
        wave: number | null;
    };
    units: Option[];
    decisions: Option[];
    readyCount: number;
    classrooms: (Option & {
        unit_id: number;
        academic_year_id: number;
        is_current_year: boolean;
    })[];
};

const decisionVariant: Record<string, StatusBadgeVariant> = {
    pending: 'muted',
    passed: 'success',
    accepted: 'success',
    failed: 'destructive',
    rejected: 'destructive',
};

const NONE = 'none';

export default function PpdbSelection({
    canManage = true,
    applicants,
    waves,
    announcement,
    filters,
    units,
    decisions,
    readyCount,
    classrooms,
}: Props) {
    const [announceOpen, setAnnounceOpen] = useState(false);
    const announceForm = useForm({
        show_scores: false,
        reregistration_deadline: '',
    });
    const [target, setTarget] = useState<Row | null>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const [convertOpen, setConvertOpen] = useState(false);
    const scoreForm = useForm({
        academic_score: '',
        interview_score: '',
        decision: 'pending',
        decision_note: '',
    });
    const convertForm = useForm({
        applicant_ids: [] as number[],
        classroom_id: NONE,
    });
    const [decideOpen, setDecideOpen] = useState<'passed' | 'failed' | null>(
        null,
    );
    const decideForm = useForm({
        applicant_ids: [] as number[],
        decision: 'passed',
        decision_note: '',
    });

    // ADR-060: pendaftar yang hasilnya belum diumumkan bisa diputuskan massal; hasilnya langsung diumumkan.
    const decidable = (r: Row): boolean =>
        r.status === 'paid' &&
        !r.disqualified_at &&
        !r.expired &&
        (r.decision === 'pending' ||
            (r.flow === 'staged' && r.result_announced === false));

    const notReadyReason = (r: Row): string | null => {
        if (r.status === 'converted') {
            return 'Sudah menjadi siswa.';
        }
        if (r.disqualified_at) {
            return 'Pendaftar gugur.';
        }
        if (r.expired) {
            return 'Pendaftaran kedaluwarsa karena tahun ajaran sudah dimulai.';
        }
        if (r.decision !== 'passed') {
            return 'Belum dinyatakan lulus seleksi.';
        }
        if (r.status !== 'paid') {
            return 'Biaya formulir belum lunas.';
        }
        if (
            r.flow === 'staged' &&
            !(r.requirements_summary?.ready_for_conversion ?? false)
        ) {
            return r.missing_summary
                ? `${r.missing_summary}.`
                : 'Persyaratan belum lengkap.';
        }
        return null;
    };
    const selectedRows = applicants.data.filter((r) => selected.includes(r.id));
    // Mode pilihan ditentukan baris pertama: memutuskan (belum dinilai) atau menjadikan siswa (siap).
    const decideMode = selectedRows.length > 0 && decidable(selectedRows[0]);
    const convertMode = selectedRows.length > 0 && !decideMode;
    const selectedUnit = convertMode ? selectedRows[0]?.unit_id : undefined;
    const selectedYear = convertMode
        ? selectedRows[0]?.academic_year_id
        : undefined;
    const requiresClassroom = selectedRows.some((r) => r.flow === 'staged');

    const visit = (changes: Partial<Props['filters']>): void => {
        router.get(
            PpdbController.selection.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, v]) => v !== '' && v !== null,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
        setSelected([]);
    };

    const openScore = (r: Row): void => {
        scoreForm.clearErrors();
        scoreForm.setData({
            academic_score:
                r.academic_score === null ? '' : String(r.academic_score),
            interview_score:
                r.interview_score === null ? '' : String(r.interview_score),
            decision: r.decision,
            decision_note: r.decision_note ?? '',
        });
        setTarget(r);
    };

    const saveScore = (e: FormEvent): void => {
        e.preventDefault();
        if (!target) {
            return;
        }
        scoreForm.put(PpdbController.score.url(target.id), {
            preserveScroll: true,
            onSuccess: () => setTarget(null),
        });
    };

    const openDecide = (decision: 'passed' | 'failed'): void => {
        decideForm.clearErrors();
        decideForm.setData({
            applicant_ids: selected,
            decision,
            decision_note: '',
        });
        setDecideOpen(decision);
    };

    const submitDecide = (e: FormEvent): void => {
        e.preventDefault();
        decideForm.post(PpdbController.decideMany.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setDecideOpen(null);
                setSelected([]);
            },
        });
    };

    const submitConvert = (e: FormEvent): void => {
        e.preventDefault();
        convertForm.transform((d) => ({
            applicant_ids: selected,
            classroom_id: d.classroom_id === NONE ? null : d.classroom_id,
        }));
        convertForm.post(PpdbController.convert.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setConvertOpen(false);
                setSelected([]);
            },
        });
    };

    const avg =
        scoreForm.data.academic_score !== '' &&
        scoreForm.data.interview_score !== ''
            ? (Number(scoreForm.data.academic_score) +
                  Number(scoreForm.data.interview_score)) /
              2
            : null;

    const renderDecision = (r: Row): ReactNode =>
        r.disqualified_at ? (
            <div className="space-y-1">
                <StatusBadge variant="destructive">Gugur</StatusBadge>
                {r.disqualification_reason ? (
                    <p className="max-w-44 text-[11px] text-muted-foreground">
                        {r.disqualification_reason}
                    </p>
                ) : null}
            </div>
        ) : r.status === 'converted' ? (
            <StatusBadge variant="default">
                Siswa · NIS {r.student_nis}
            </StatusBadge>
        ) : (
            <div className="space-y-1">
                <StatusBadge variant={decisionVariant[r.decision] ?? 'muted'}>
                    {r.decision_label}
                </StatusBadge>
                {r.missing_summary ? (
                    <p className="max-w-56 text-xs text-muted-foreground">
                        {r.missing_summary}
                    </p>
                ) : null}
            </div>
        );

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'pick',
            label: 'Pilih',
            render: (r) => {
                const canDecide = decidable(r);
                const reason = canDecide
                    ? decideMode || selectedRows.length === 0
                        ? null
                        : 'Selesaikan pilihan "Jadikan siswa" lebih dulu.'
                    : convertMode || selectedRows.length === 0
                      ? notReadyReason(r)
                      : 'Hanya pendaftar yang hasilnya belum diumumkan yang bisa dipilih bersama.';
                if (reason !== null) {
                    return (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span
                                    tabIndex={0}
                                    className="inline-flex rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <Checkbox
                                        aria-label={`${r.name} tidak bisa dipilih: ${reason}`}
                                        checked={false}
                                        disabled
                                    />
                                </span>
                            </TooltipTrigger>
                            <TooltipContent className="max-w-64">
                                {reason}
                            </TooltipContent>
                        </Tooltip>
                    );
                }
                return (
                    <Checkbox
                        aria-label={
                            canDecide
                                ? `Pilih ${r.name} untuk diputuskan`
                                : `Pilih ${r.name} untuk dijadikan siswa`
                        }
                        checked={selected.includes(r.id)}
                        disabled={
                            (selectedUnit !== undefined &&
                                selectedUnit !== r.unit_id) ||
                            (selectedYear !== undefined &&
                                selectedYear !== r.academic_year_id)
                        }
                        onCheckedChange={(c) =>
                            setSelected((s) =>
                                c === true
                                    ? [...s, r.id]
                                    : s.filter((id) => id !== r.id),
                            )
                        }
                    />
                );
            },
        },
        {
            key: 'name',
            label: 'Calon siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.name}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {r.registration_number} · {r.wave}
                    </div>
                    <div className="mt-1 @2xl:hidden">{renderDecision(r)}</div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Formulir',
            className: 'hidden @3xl:table-cell',
            render: (r) => (
                <StatusBadge
                    variant={r.status === 'registered' ? 'warning' : 'success'}
                >
                    {r.status === 'registered' ? 'Belum bayar' : 'Lunas'}
                </StatusBadge>
            ),
        },
        {
            key: 'academic_score',
            label: 'Nilai tes',
            align: 'right',
            className: 'hidden @3xl:table-cell tabular-nums',
            render: (r) => r.academic_score ?? '—',
        },
        {
            key: 'interview_score',
            label: 'Nilai wawancara',
            align: 'right',
            className: 'hidden @3xl:table-cell tabular-nums',
            render: (r) => r.interview_score ?? '—',
        },
        {
            key: 'average',
            label: 'Rata-rata',
            align: 'right',
            className: 'hidden @3xl:table-cell tabular-nums font-semibold',
            render: (r) => r.average ?? '—',
        },
        {
            key: 'decision',
            label: 'Keputusan',
            className: 'hidden @2xl:table-cell',
            render: (r) => renderDecision(r),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) =>
                r.status === 'converted' || r.disqualified_at ? null : (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => openScore(r)}
                    >
                        Nilai
                    </Button>
                ),
        },
    ];

    const unitClassrooms = classrooms.filter(
        (c) =>
            (selectedUnit === undefined || c.unit_id === selectedUnit) &&
            (requiresClassroom
                ? c.academic_year_id === selectedYear
                : c.is_current_year),
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Seleksi & Penerimaan',
                    href: PpdbController.selection(),
                },
            ]}
        >
            <Head title="Seleksi & Penerimaan PPDB" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Seleksi & Penerimaan"
                    description={`Nilai peserta, umumkan hasil, lalu jadikan siswa. ${readyCount} pendaftar siap menjadi siswa.`}
                    actions={
                        <>
                            <ExportButtons current />
                            {canManage && (
                                <>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={!decideMode}
                                        onClick={() => openDecide('failed')}
                                    >
                                        <CircleX
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Tidak luluskan
                                        {decideMode
                                            ? ` (${selected.length})`
                                            : ''}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={!decideMode}
                                        onClick={() => openDecide('passed')}
                                    >
                                        <CircleCheck
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Luluskan
                                        {decideMode
                                            ? ` (${selected.length})`
                                            : ''}
                                    </Button>
                                    <Button
                                        type="button"
                                        disabled={!convertMode}
                                        onClick={() => {
                                            convertForm.clearErrors();
                                            convertForm.setData(
                                                'classroom_id',
                                                NONE,
                                            );
                                            setConvertOpen(true);
                                        }}
                                    >
                                        <UserCheck
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Jadikan siswa
                                        {convertMode
                                            ? ` (${selected.length})`
                                            : ''}
                                    </Button>
                                </>
                            )}
                        </>
                    }
                />

                <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                    <StudentSearch
                        placeholder="Cari nama atau nomor"
                        value={filters.search}
                        className="col-span-2 w-full sm:max-w-xs"
                    />
                    <FilterSelect
                        label="Saring unit"
                        all="Semua unit"
                        value={filters.unit_id ? String(filters.unit_id) : ''}
                        options={units}
                        onChange={(v) =>
                            visit({ unit_id: v ? Number(v) : null, wave: null })
                        }
                    />
                    <FilterSelect
                        label="Saring gelombang"
                        all="Semua gelombang"
                        value={filters.wave ? String(filters.wave) : ''}
                        options={waves}
                        onChange={(v) => visit({ wave: v ? Number(v) : null })}
                    />
                    <FilterSelect
                        label="Saring keputusan"
                        all="Semua keputusan"
                        value={filters.decision}
                        options={decisions}
                        onChange={(v) => visit({ decision: v })}
                    />
                </div>

                {announcement?.per_applicant ? (
                    <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <h2 className="font-semibold">
                            Hasil diumumkan per pendaftar
                        </h2>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            {announcement.passed} lulus, {announcement.failed}{' '}
                            tidak lulus, {announcement.pending} belum dinilai
                        </p>
                        <p className="mt-1 text-sm">
                            Keputusan Lulus atau Tidak lulus langsung terlihat
                            di akun pendaftar dan orang tua. Tagihan daftar
                            ulang terbit untuk yang lulus.
                        </p>
                    </section>
                ) : announcement ? (
                    <section className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-xs sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <h2 className="font-semibold">
                                {announcement.announced
                                    ? 'Hasil sudah diumumkan'
                                    : 'Hasil belum diumumkan'}
                            </h2>
                            <p className="text-sm text-muted-foreground tabular-nums">
                                {announcement.passed} lulus,{' '}
                                {announcement.failed} tidak lulus,{' '}
                                {announcement.pending} belum dinilai
                            </p>
                            {announcement.disabled_reason ? (
                                <p className="mt-1 text-sm">
                                    {announcement.disabled_reason}
                                </p>
                            ) : null}
                        </div>
                        {canManage && (
                            <Button
                                type="button"
                                variant={
                                    announcement.announced
                                        ? 'outline'
                                        : 'default'
                                }
                                disabled={announcement.disabled_reason !== null}
                                onClick={() => {
                                    announceForm.clearErrors();
                                    announceForm.setData({
                                        show_scores: announcement.show_scores,
                                        reregistration_deadline:
                                            announcement.reregistration_deadline ??
                                            '',
                                    });
                                    setAnnounceOpen(true);
                                }}
                            >
                                {announcement.announced
                                    ? 'Ubah pengaturan hasil'
                                    : 'Umumkan hasil'}
                            </Button>
                        )}
                    </section>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Centang pendaftar yang hasilnya belum diumumkan untuk
                        meluluskan beberapa sekaligus. Pilih gelombang untuk
                        melihat ringkasan hasil.
                    </p>
                )}

                <DataTable
                    columns={columns.filter(
                        (col) =>
                            canManage ||
                            (col.key !== 'select' && col.key !== 'actions'),
                    )}
                    data={applicants.data}
                    rowKey={(r) => r.id}
                    pagination={{
                        currentPage: applicants.meta.current_page,
                        lastPage: applicants.meta.last_page,
                        perPage: applicants.meta.per_page,
                        total: applicants.meta.total,
                        from: applicants.meta.from,
                        to: applicants.meta.to,
                    }}
                    onPageChange={(page) =>
                        router.get(
                            PpdbController.selection.url(),
                            {
                                ...Object.fromEntries(
                                    new URLSearchParams(window.location.search),
                                ),
                                page,
                            },
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                    empty={{
                        title: 'Belum ada peserta seleksi',
                        description:
                            'Calon siswa dari Data Pendaftar akan muncul di sini.',
                    }}
                />
            </div>

            <FormDialog
                open={target !== null}
                onOpenChange={(o) => !o && setTarget(null)}
                title={`Hasil seleksi · ${target?.name ?? ''}`}
                description="Nilai 0–100. Keputusan lulus dibatasi kuota gelombang."
                onSubmit={saveScore}
                processing={scoreForm.processing}
                submitLabel="Simpan hasil"
            >
                <div className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(['academic_score', 'interview_score'] as const).map(
                            (k) => (
                                <div key={k} className="grid gap-1.5">
                                    <Label htmlFor={`sel-${k}`}>
                                        {k === 'academic_score'
                                            ? 'Nilai tes'
                                            : 'Nilai wawancara'}
                                    </Label>
                                    <Input
                                        id={`sel-${k}`}
                                        type="number"
                                        min={0}
                                        max={100}
                                        inputMode="numeric"
                                        value={scoreForm.data[k]}
                                        onChange={(e) =>
                                            scoreForm.setData(k, e.target.value)
                                        }
                                    />
                                    <InputError message={scoreForm.errors[k]} />
                                </div>
                            ),
                        )}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Rata-rata:{' '}
                        <span className="font-semibold tabular-nums">
                            {avg ?? '—'}
                        </span>
                    </p>
                    <div className="grid gap-1.5">
                        <Label htmlFor="sel-decision">Keputusan</Label>
                        <Select
                            value={scoreForm.data.decision}
                            onValueChange={(v) =>
                                scoreForm.setData('decision', v)
                            }
                        >
                            <SelectTrigger id="sel-decision">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {decisions.map((d) => (
                                    <SelectItem
                                        key={d.value}
                                        value={d.value}
                                        disabled={
                                            d.value === 'pending' &&
                                            target?.flow === 'staged' &&
                                            target.result_announced === true
                                        }
                                    >
                                        {d.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {target?.flow === 'staged' &&
                        !target.result_announced &&
                        scoreForm.data.decision !== 'pending' ? (
                            <p className="text-sm text-muted-foreground">
                                Hasil langsung terlihat di akun pendaftar dan
                                orang tua. Bila lulus, tagihan daftar ulang
                                terbit dengan tenggat satu bulan.
                            </p>
                        ) : null}
                        <InputError message={scoreForm.errors.decision} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="sel-note">Catatan (opsional)</Label>
                        <Textarea
                            id="sel-note"
                            value={scoreForm.data.decision_note}
                            onChange={(e) =>
                                scoreForm.setData(
                                    'decision_note',
                                    e.target.value,
                                )
                            }
                            maxLength={500}
                        />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={decideOpen !== null}
                onOpenChange={(o) => !o && setDecideOpen(null)}
                title={
                    decideOpen === 'passed'
                        ? `Luluskan ${selected.length} pendaftar`
                        : `Nyatakan ${selected.length} pendaftar tidak lulus`
                }
                description={
                    decideOpen === 'passed'
                        ? 'Hasil langsung terlihat di akun pendaftar dan orang tua. Tagihan daftar ulang terbit dengan tenggat satu bulan.'
                        : 'Hasil langsung terlihat di akun pendaftar dan orang tua.'
                }
                onSubmit={submitDecide}
                processing={decideForm.processing}
                submitLabel={
                    decideOpen === 'passed' ? 'Luluskan' : 'Tidak luluskan'
                }
            >
                <div className="space-y-3">
                    <ul className="max-h-40 overflow-y-auto text-sm">
                        {selectedRows.map((r) => (
                            <li key={r.id}>
                                {r.registration_number} · {r.name}
                            </li>
                        ))}
                    </ul>
                    <div className="grid gap-1.5">
                        <Label htmlFor="decide-note">Catatan (opsional)</Label>
                        <Textarea
                            id="decide-note"
                            value={decideForm.data.decision_note}
                            onChange={(e) =>
                                decideForm.setData(
                                    'decision_note',
                                    e.target.value,
                                )
                            }
                            maxLength={500}
                        />
                    </div>
                    <InputError
                        message={
                            decideForm.errors.applicant_ids ??
                            decideForm.errors.decision
                        }
                    />
                </div>
            </FormDialog>

            <FormDialog
                open={convertOpen}
                onOpenChange={setConvertOpen}
                title={`Jadikan ${selected.length} pendaftar sebagai siswa`}
                description="Nomor pendaftaran menjadi NIS. Akun wali dibuat otomatis bila belum ada."
                onSubmit={submitConvert}
                processing={convertForm.processing}
                submitLabel="Jadikan siswa"
            >
                <div className="space-y-3">
                    <ul className="max-h-40 overflow-y-auto text-sm">
                        {selectedRows.map((r) => (
                            <li key={r.id}>
                                {r.registration_number} · {r.name}
                            </li>
                        ))}
                    </ul>
                    <div className="grid gap-1.5">
                        <Label htmlFor="conv-class">
                            {requiresClassroom
                                ? 'Kelas tujuan'
                                : 'Kelas tujuan (opsional)'}
                        </Label>
                        <Select
                            value={convertForm.data.classroom_id}
                            onValueChange={(v) =>
                                convertForm.setData('classroom_id', v)
                            }
                        >
                            <SelectTrigger id="conv-class">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    value={NONE}
                                    disabled={requiresClassroom}
                                >
                                    {requiresClassroom
                                        ? 'Pilih kelas'
                                        : 'Belum ditempatkan'}
                                </SelectItem>
                                {unitClassrooms.map((c) => (
                                    <SelectItem key={c.value} value={c.value}>
                                        {c.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={convertForm.errors.classroom_id} />
                    </div>
                    <InputError message={convertForm.errors.applicant_ids} />
                </div>
            </FormDialog>
            <FormDialog
                open={announceOpen}
                onOpenChange={setAnnounceOpen}
                title={`${announcement?.announced ? 'Pengaturan hasil' : 'Umumkan hasil'} · ${announcement?.name ?? ''}`}
                description={
                    announcement?.announced
                        ? undefined
                        : 'Semua pendaftar dan walinya menerima pemberitahuan. Tagihan uang pangkal terbit untuk yang lulus.'
                }
                submitLabel={
                    announcement?.announced
                        ? 'Simpan pengaturan'
                        : 'Umumkan hasil'
                }
                processing={announceForm.processing}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (announcement && !announcement.disabled_reason)
                        announceForm.post(
                            PpdbController.announceWave.url(announcement.id),
                            {
                                preserveScroll: true,
                                onSuccess: () => setAnnounceOpen(false),
                            },
                        );
                }}
            >
                <dl className="grid grid-cols-2 gap-4 text-sm">
                    {(
                        [
                            ['Lulus', announcement?.passed],
                            ['Tidak lulus', announcement?.failed],
                            ['Belum dinilai', announcement?.pending],
                            [
                                'Kehadiran belum dicatat',
                                announcement?.not_recorded,
                            ],
                        ] as const
                    ).map(([label, count]) => (
                        <div key={label}>
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="text-lg font-semibold tabular-nums">
                                {count ?? 0}
                            </dd>
                        </div>
                    ))}
                </dl>
                <InputError
                    message={
                        (announceForm.errors as Record<string, string>).wave
                    }
                />
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="selection-show-scores"
                        checked={announceForm.data.show_scores}
                        onCheckedChange={(value) =>
                            announceForm.setData('show_scores', value === true)
                        }
                    />
                    <Label htmlFor="selection-show-scores">
                        Tampilkan nilai kepada pendaftar
                    </Label>
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="selection-deadline">
                        Batas melengkapi persyaratan (opsional)
                    </Label>
                    <DateInput
                        id="selection-deadline"
                        value={announceForm.data.reregistration_deadline}
                        onChange={(value) =>
                            announceForm.setData(
                                'reregistration_deadline',
                                value.target.value,
                            )
                        }
                    />
                    <InputError
                        message={announceForm.errors.reregistration_deadline}
                    />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

PpdbSelection.layout = (page: ReactNode) => page;
