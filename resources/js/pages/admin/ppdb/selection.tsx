import { Head, router, useForm } from '@inertiajs/react';
import { UserCheck } from 'lucide-react';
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
    flow?: string;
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
};

type Props = {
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
            const reasons = r.requirements_summary?.missing_reasons ?? [];
            return reasons.length > 0
                ? `Persyaratan belum lengkap: ${reasons.join('; ')}.`
                : 'Persyaratan konversi belum lengkap.';
        }
        return null;
    };
    const selectedRows = applicants.data.filter((r) => selected.includes(r.id));
    const selectedUnit = selectedRows[0]?.unit_id;
    const selectedYear = selectedRows[0]?.academic_year_id;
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

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'pick',
            label: 'Pilih',
            render: (r) => {
                const reason = notReadyReason(r);
                if (reason !== null) {
                    return (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <span
                                    tabIndex={0}
                                    className="inline-flex rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >
                                    <Checkbox
                                        aria-label={`${r.name} belum bisa dikonversi: ${reason}`}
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
                        aria-label={`Pilih ${r.name}`}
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
                        {r.registration_number} · {r.unit} · {r.wave}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status bayar',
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
            label: 'Asesmen seleksi',
            align: 'right',
            className: 'tabular-nums',
            render: (r) => r.academic_score ?? '—',
        },
        {
            key: 'interview_score',
            label: 'Wawancara',
            align: 'right',
            className: 'tabular-nums',
            render: (r) => r.interview_score ?? '—',
        },
        {
            key: 'average',
            label: 'Rata-rata',
            align: 'right',
            className: 'tabular-nums font-semibold',
            render: (r) => r.average ?? '—',
        },
        {
            key: 'decision',
            label: 'Keputusan',
            render: (r) =>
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
                        <StatusBadge
                            variant={decisionVariant[r.decision] ?? 'muted'}
                        >
                            {r.decision_label}
                        </StatusBadge>
                        {r.flow === 'staged' &&
                        r.decision === 'passed' &&
                        r.requirements_summary &&
                        !r.requirements_summary.ready_for_conversion ? (
                            <p className="max-w-48 text-[11px] text-muted-foreground">
                                Belum siap konversi:{' '}
                                {r.requirements_summary.missing_reasons.join(
                                    '; ',
                                )}
                            </p>
                        ) : null}
                    </div>
                ),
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
                    description={`Asesmen sesuai jenjang, wawancara dan keputusan penerimaan. ${readyCount} pendaftar memenuhi seluruh persyaratan konversi.`}
                    actions={
                        <>
                            <ExportButtons current />
                            {announcement ? (
                                <div className="space-y-1">
                                    <Button
                                        type="button"
                                        disabled={
                                            announcement.disabled_reason !==
                                            null
                                        }
                                        onClick={() => {
                                            announceForm.clearErrors();
                                            announceForm.setData({
                                                show_scores:
                                                    announcement.show_scores,
                                                reregistration_deadline:
                                                    announcement.reregistration_deadline ??
                                                    '',
                                            });
                                            setAnnounceOpen(true);
                                        }}
                                    >
                                        {announcement.announced
                                            ? 'Atur hasil'
                                            : 'Umumkan hasil'}
                                    </Button>
                                    {announcement.disabled_reason && (
                                        <p className="text-xs text-muted-foreground">
                                            {announcement.disabled_reason}
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Pilih gelombang
                                </p>
                            )}

                            {
                                <Button
                                    type="button"
                                    disabled={selected.length === 0}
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
                                    Konversi jadi siswa ({selected.length})
                                </Button>
                            }
                        </>
                    }
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <StudentSearch
                        value={filters.search}
                        className="w-full sm:max-w-xs"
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
                        all="Pilih gelombang"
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

                <DataTable
                    columns={columns}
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
                                            ? 'Asesmen seleksi'
                                            : 'Wawancara'}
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
                                    <SelectItem key={d.value} value={d.value}>
                                        {d.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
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
                open={convertOpen}
                onOpenChange={setConvertOpen}
                title={`Konversi ${selected.length} pendaftar jadi siswa`}
                description="Siswa aktif dibuat dengan NIS = nomor pendaftaran, beserta akun wali dari data penanggung jawab."
                onSubmit={submitConvert}
                processing={convertForm.processing}
                submitLabel="Konversi sekarang"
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
                                ? 'Rombel tujuan pada tahun ajaran gelombang'
                                : 'Rombel tahun ajaran aktif (opsional)'}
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
                                        ? 'Pilih rombel tujuan'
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
                title={`Umumkan hasil · ${announcement?.name ?? ''}`}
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
                        Tampilkan nilai ke pendaftar
                    </Label>
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor="selection-deadline">
                        Batas daftar ulang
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
