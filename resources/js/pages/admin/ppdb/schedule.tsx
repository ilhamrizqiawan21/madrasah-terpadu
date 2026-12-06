import { Head, router, useForm } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import PpdbSelectionScheduleController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionScheduleController';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { EmptyState } from '@/components/app/empty-state';
import { ErrorState } from '@/components/app/error-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { StudentSearch } from '@/components/app/student-search';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { formatDate, formatTime, todayIso } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Option = { value: string; label: string };

type Participant = {
    id: number;
    registration_number: string;
    name: string;
    gender: string;
    wave_id: number;
    wave: string;
    starts_at: string | null;
    ends_at: string | null;
    attendance: 'scheduled' | 'present' | 'absent' | null;
    attendance_label: string;
    can_record: boolean;
    record_disabled_reason: string | null;
    can_reschedule: boolean;
    can_place: boolean;
    fee_paid_at?: string | null;
    window_ends_on?: string | null;
};

type Props = {
    canManage?: boolean;
    waves: Option[];
    units: Option[];
    filters: {
        unit_id: number | null;
        wave: number | null;
        session: number | null;
        q: string;
        date_from: string | null;
        date_to: string | null;
        attendance: string;
        tab: 'scheduled' | 'unassigned';
    };
    selectedWave: { id: number; name: string; unit: string } | null;
    participants: Participant[];
    pagination: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    interviewHours: Record<number, string[]>;
};

function interviewTimes(
    date: string,
    hours: Props['interviewHours'],
): string[] {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return [];

    const weekday = new Date(`${date}T00:00:00Z`).getUTCDay();

    return hours[weekday || 7] ?? [];
}

function attendanceVariant(
    attendance: Participant['attendance'],
): 'muted' | 'success' | 'destructive' {
    return attendance === 'present'
        ? 'success'
        : attendance === 'absent'
          ? 'destructive'
          : 'muted';
}

export default function PpdbSelectionSchedule({
    canManage = true,
    waves,
    units,
    filters,
    selectedWave,
    participants,
    pagination,
    interviewHours,
}: Props) {
    const [selected, setSelected] = useState<number[]>([]);
    const [assignment, setAssignment] = useState<{
        applicant: Pick<Participant, 'id' | 'name'>;
        isPlacement: boolean;
    } | null>(null);
    const [loading, setLoading] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);
    const attendanceForm = useForm<{
        applicant_ids: number[];
        attendance: 'present' | 'absent';
    }>({ applicant_ids: [], attendance: 'present' });
    const interviewForm = useForm<{
        date: string;
        time: string;
        reason: string;
        session?: string;
    }>({ date: '', time: '', reason: '' });
    const availableTimes = interviewTimes(
        interviewForm.data.date,
        interviewHours,
    );

    const visit = (changes: Partial<Props['filters']>, page = 1): void => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...changes }).filter(
                ([key, value]) =>
                    key !== 'session' && value !== null && value !== '',
            ),
        );
        router.get(
            PpdbSelectionScheduleController.index.url({
                query: { ...query, page: page > 1 ? page : undefined },
            }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => {
                    setLoading(true);
                    setLoadFailed(false);
                },
                onFinish: () => setLoading(false),
                onError: () => setLoadFailed(true),
            },
        );
        setSelected([]);
    };

    const selectable = participants.filter(
        (participant) =>
            participant.starts_at !== null && participant.can_record,
    );
    const allSelected =
        selectable.length > 0 &&
        selectable.every((participant) => selected.includes(participant.id));

    const toggleParticipant = (id: number, checked: boolean): void => {
        setSelected((current) =>
            checked
                ? [...new Set([...current, id])]
                : current.filter((selectedId) => selectedId !== id),
        );
    };

    const recordAttendance = (attendance: 'present' | 'absent'): void => {
        if (selected.length === 0) return;

        attendanceForm.transform(() => ({
            applicant_ids: selected,
            attendance,
        }));
        attendanceForm.post(
            PpdbSelectionScheduleController.recordAttendance.url(),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelected([]);
                    attendanceForm.reset();
                },
            },
        );
    };

    const openAssignment = (
        applicant: Pick<Participant, 'id' | 'name'>,
        isPlacement: boolean,
    ): void => {
        interviewForm.resetAndClearErrors();
        setAssignment({ applicant, isPlacement });
    };

    const saveAssignment = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!assignment) return;

        const destination = assignment.isPlacement
            ? PpdbSelectionSessionController.place
            : PpdbSelectionSessionController.reschedule;
        interviewForm.post(destination.url(assignment.applicant.id), {
            preserveScroll: true,
            onSuccess: () => setAssignment(null),
        });
    };

    const columns: DataTableColumn<Participant>[] = [
        {
            key: 'pick',
            label: 'Pilih',
            className: 'w-10',
            render: (participant) => {
                if (participant.starts_at === null) return null;

                const reason = participant.record_disabled_reason;
                const reasonId = `attendance-disabled-${participant.id}`;
                const checkbox = (
                    <Checkbox
                        checked={selected.includes(participant.id)}
                        disabled={!participant.can_record}
                        aria-label={`Pilih ${participant.name}`}
                        aria-describedby={reason ? reasonId : undefined}
                        onCheckedChange={(checked) =>
                            toggleParticipant(participant.id, checked === true)
                        }
                    />
                );

                if (reason === null) return checkbox;

                return (
                    <span
                        tabIndex={0}
                        title={reason}
                        className="inline-flex rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        {checkbox}
                        <span id={reasonId} className="sr-only">
                            {reason}
                        </span>
                    </span>
                );
            },
        },
        {
            key: 'date',
            label: 'Tanggal',
            className: 'hidden @3xl:table-cell',
            render: (participant) =>
                participant.starts_at ? formatDate(participant.starts_at) : '—',
        },
        {
            key: 'time',
            label: 'Jam WITA',
            className: 'hidden @3xl:table-cell tabular-nums',
            render: (participant) =>
                participant.starts_at && participant.ends_at
                    ? `${formatTime(participant.starts_at)}–${formatTime(participant.ends_at)}`
                    : '—',
        },
        {
            key: 'registration_number',
            label: 'No. daftar',
            className: 'hidden @3xl:table-cell tabular-nums',
            render: (participant) => participant.registration_number,
        },
        {
            key: 'participant',
            label: 'Nama',
            align: 'left',
            render: (participant) => (
                <div>
                    <div className="font-medium">{participant.name}</div>
                    <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted-foreground @3xl:hidden">
                        <span>{participant.registration_number}</span>
                        <span>{participant.gender}</span>
                        {participant.starts_at && (
                            <span>
                                {formatDate(participant.starts_at)} ·{' '}
                                {formatTime(participant.starts_at)} WITA
                            </span>
                        )}
                    </div>
                    <div className="mt-1 flex flex-wrap items-center gap-1 @3xl:hidden">
                        <StatusBadge
                            variant={attendanceVariant(participant.attendance)}
                        >
                            {participant.attendance_label}
                        </StatusBadge>
                        {participant.starts_at === null &&
                            participant.window_ends_on && (
                                <span className="text-xs text-muted-foreground">
                                    Jendela sampai{' '}
                                    {formatDate(participant.window_ends_on)}
                                </span>
                            )}
                        {participant.starts_at !== null &&
                            !participant.can_record &&
                            participant.record_disabled_reason && (
                                <span className="text-xs text-muted-foreground">
                                    {participant.record_disabled_reason}
                                </span>
                            )}
                    </div>
                </div>
            ),
        },
        {
            key: 'gender',
            label: 'L/P',
            className: 'hidden @3xl:table-cell',
            render: (participant) => participant.gender,
        },
        {
            key: 'wave',
            label: 'Gelombang',
            className: 'hidden @3xl:table-cell',
            render: (participant) => participant.wave,
        },
        {
            key: 'attendance',
            label: 'Kehadiran',
            className: 'hidden @3xl:table-cell',
            render: (participant) => (
                <div className="space-y-1">
                    <StatusBadge
                        variant={attendanceVariant(participant.attendance)}
                    >
                        {participant.attendance_label}
                    </StatusBadge>
                    {participant.starts_at !== null &&
                        !participant.can_record &&
                        participant.record_disabled_reason && (
                            <div className="text-xs text-muted-foreground">
                                {participant.record_disabled_reason}
                            </div>
                        )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (participant) =>
                participant.starts_at !== null && participant.can_reschedule ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => openAssignment(participant, false)}
                    >
                        Pindah jadwal
                    </Button>
                ) : participant.starts_at === null && participant.can_place ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => openAssignment(participant, true)}
                    >
                        Tempatkan
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">—</span>
                ),
        },
    ];

    const hasActiveFilters =
        filters.q !== '' ||
        filters.date_from !== null ||
        filters.date_to !== null ||
        filters.attendance !== '' ||
        filters.tab === 'unassigned';
    const hasWaveOptions = selectedWave !== null || waves.length > 0;

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Jadwal Seleksi',
                    href: PpdbSelectionScheduleController.index(),
                },
            ]}
        >
            <Head title="Jadwal Seleksi PPDB" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Jadwal Seleksi"
                    description="Cari peserta, saring jadwal, lalu catat kehadiran."
                    actions={<ExportButtons current />}
                />

                <div className="grid grid-cols-2 gap-2 @lg:flex @lg:flex-wrap @lg:items-center">
                    <StudentSearch
                        queryKey="q"
                        placeholder="Cari nama atau nomor daftar"
                        value={filters.q}
                        className="col-span-2 w-full @lg:max-w-xs"
                    />
                    {units.length > 1 && (
                        <FilterSelect
                            label="Saring unit"
                            all="Semua unit"
                            value={
                                filters.unit_id ? String(filters.unit_id) : ''
                            }
                            options={units}
                            onChange={(value) =>
                                visit({
                                    unit_id: value === '' ? 0 : Number(value),
                                    wave: 0,
                                    tab: 'scheduled',
                                })
                            }
                        />
                    )}
                    <FilterSelect
                        label="Saring gelombang"
                        all="Semua gelombang"
                        value={filters.wave ? String(filters.wave) : ''}
                        options={waves}
                        onChange={(value) =>
                            visit({
                                wave: value === '' ? 0 : Number(value),
                                tab: 'scheduled',
                            })
                        }
                    />
                    <FilterSelect
                        label="Saring kehadiran"
                        all="Semua kehadiran"
                        value={filters.attendance}
                        options={[
                            { value: 'scheduled', label: 'Belum dicatat' },
                            { value: 'present', label: 'Hadir' },
                            { value: 'absent', label: 'Tidak hadir' },
                        ]}
                        onChange={(value) => visit({ attendance: value })}
                    />
                    <div className="col-span-2 flex min-w-0 flex-1 flex-col gap-2 @sm:flex-row @lg:flex-none">
                        <DateInput
                            placeholder="Dari hh/bb/tttt"
                            value={filters.date_from ?? ''}
                            onChange={(event) => {
                                const value = event.target.value;
                                if (
                                    value === '' ||
                                    /^\d{4}-\d{2}-\d{2}$/.test(value)
                                ) {
                                    visit({ date_from: value || null });
                                }
                            }}
                            aria-label="Tanggal dari"
                            className="w-full @sm:w-40"
                        />
                        <DateInput
                            placeholder="Sampai hh/bb/tttt"
                            value={filters.date_to ?? ''}
                            onChange={(event) => {
                                const value = event.target.value;
                                if (
                                    value === '' ||
                                    /^\d{4}-\d{2}-\d{2}$/.test(value)
                                ) {
                                    visit({ date_to: value || null });
                                }
                            }}
                            aria-label="Tanggal sampai"
                            className="w-full @sm:w-40"
                        />
                    </div>
                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={() =>
                                visit({
                                    q: '',
                                    date_from: null,
                                    date_to: null,
                                    attendance: '',
                                    tab: 'scheduled',
                                })
                            }
                        >
                            Hapus saringan
                        </Button>
                    )}
                </div>

                {!hasWaveOptions ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Belum ada gelombang"
                        description="Gelombang bertahap dalam cakupan Anda akan tampil di sini."
                    />
                ) : loadFailed ? (
                    <ErrorState
                        title="Gagal memuat jadwal"
                        description="Periksa koneksi Anda lalu coba muat ulang."
                        onRetry={() => visit({})}
                    />
                ) : (
                    <>
                        <div
                            className="flex flex-wrap items-center gap-2 border-b border-border"
                            role="tablist"
                            aria-label="Saringan jadwal"
                        >
                            <Button
                                type="button"
                                variant={
                                    filters.tab === 'scheduled'
                                        ? 'secondary'
                                        : 'ghost'
                                }
                                role="tab"
                                aria-selected={filters.tab === 'scheduled'}
                                onClick={() =>
                                    visit({
                                        tab: 'scheduled',
                                        date_from: null,
                                        date_to: null,
                                    })
                                }
                            >
                                Terjadwal
                            </Button>
                            <Button
                                type="button"
                                variant={
                                    filters.tab === 'unassigned'
                                        ? 'secondary'
                                        : 'ghost'
                                }
                                role="tab"
                                aria-selected={filters.tab === 'unassigned'}
                                onClick={() =>
                                    visit({
                                        tab: 'unassigned',
                                        date_from: null,
                                        date_to: null,
                                        attendance: '',
                                    })
                                }
                            >
                                Belum terjadwal
                            </Button>
                        </div>

                        {canManage && filters.tab === 'scheduled' && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        selectable.length === 0 || loading
                                    }
                                    onClick={() =>
                                        setSelected(
                                            allSelected
                                                ? []
                                                : selectable.map(
                                                      (participant) =>
                                                          participant.id,
                                                  ),
                                        )
                                    }
                                >
                                    {allSelected
                                        ? 'Kosongkan pilihan'
                                        : 'Pilih semua'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        selected.length === 0 ||
                                        attendanceForm.processing
                                    }
                                    onClick={() => recordAttendance('absent')}
                                >
                                    Tandai tidak hadir ({selected.length})
                                </Button>
                                <Button
                                    type="button"
                                    disabled={
                                        selected.length === 0 ||
                                        attendanceForm.processing
                                    }
                                    onClick={() => recordAttendance('present')}
                                >
                                    Tandai hadir ({selected.length})
                                </Button>
                                <InputError
                                    message={
                                        attendanceForm.errors.applicant_ids
                                    }
                                />
                            </div>
                        )}

                        <DataTable
                            columns={columns.filter(
                                (col) =>
                                    canManage ||
                                    (col.key !== 'select' &&
                                        col.key !== 'actions'),
                            )}
                            data={participants}
                            loading={loading}
                            rowKey={(participant) => participant.id}
                            pagination={{
                                currentPage: pagination.current_page,
                                lastPage: pagination.last_page,
                                perPage: pagination.per_page,
                                total: pagination.total,
                                from: pagination.from,
                                to: pagination.to,
                            }}
                            onPageChange={(page) => visit({}, page)}
                            empty={{
                                title: hasActiveFilters
                                    ? 'Tidak ada hasil yang cocok'
                                    : filters.tab === 'unassigned'
                                      ? 'Tidak ada pendaftar yang menunggu jadwal'
                                      : 'Belum ada peserta terjadwal',
                                description: hasActiveFilters
                                    ? 'Ubah kata pencarian atau lepas saringan untuk melihat peserta lain.'
                                    : filters.tab === 'unassigned'
                                      ? 'Pendaftar yang sudah lunas dan belum memiliki jadwal akan tampil di sini.'
                                      : 'Peserta yang sudah memilih atau ditempatkan pada jadwal tampil di sini.',
                                action: hasActiveFilters ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            visit({
                                                q: '',
                                                date_from: null,
                                                date_to: null,
                                                attendance: '',
                                                tab: 'scheduled',
                                            })
                                        }
                                    >
                                        Hapus saringan
                                    </Button>
                                ) : undefined,
                            }}
                        />
                    </>
                )}
            </div>

            <FormDialog
                open={assignment !== null}
                onOpenChange={(open) => {
                    if (!open) setAssignment(null);
                }}
                title={`${assignment?.isPlacement ? 'Tempatkan' : 'Pindah jadwal'} · ${assignment?.applicant.name ?? ''}`}
                description="Pilih hari kerja dan jam wawancara. Alasan dicatat untuk peninjauan."
                onSubmit={saveAssignment}
                processing={interviewForm.processing}
                submitLabel={
                    assignment?.isPlacement ? 'Tempatkan' : 'Pindahkan'
                }
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2">
                        <Label htmlFor="interview-date">Tanggal</Label>
                        <DateInput
                            id="interview-date"
                            min={todayIso()}
                            value={interviewForm.data.date}
                            onChange={(event) => {
                                interviewForm.setData({
                                    ...interviewForm.data,
                                    date: event.target.value,
                                    time: '',
                                });
                                interviewForm.clearErrors(
                                    'date',
                                    'time',
                                    'session',
                                );
                            }}
                        />
                        <InputError message={interviewForm.errors.date} />
                        {interviewForm.data.date.length === 10 &&
                            !availableTimes.length &&
                            !interviewForm.errors.date && (
                                <p className="text-xs text-muted-foreground">
                                    Pilih tanggal wawancara pada hari kerja.
                                </p>
                            )}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="interview-time">Jam (WITA)</Label>
                        <Select
                            value={interviewForm.data.time}
                            onValueChange={(value) =>
                                interviewForm.setData('time', value)
                            }
                            disabled={availableTimes.length === 0}
                        >
                            <SelectTrigger
                                id="interview-time"
                                className="w-full"
                            >
                                <SelectValue placeholder="Pilih jam" />
                            </SelectTrigger>
                            <SelectContent>
                                {availableTimes.map((time) => (
                                    <SelectItem key={time} value={time}>
                                        {time.replace(':', '.')}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={interviewForm.errors.time} />
                    </div>
                </div>
                <div className="space-y-2">
                    <Label htmlFor="interview-reason">Alasan</Label>
                    <Textarea
                        id="interview-reason"
                        value={interviewForm.data.reason}
                        onChange={(event) =>
                            interviewForm.setData('reason', event.target.value)
                        }
                        rows={3}
                    />
                    <InputError message={interviewForm.errors.reason} />
                </div>
                <InputError message={interviewForm.errors.session} />
            </FormDialog>
        </StaffLayout>
    );
}
