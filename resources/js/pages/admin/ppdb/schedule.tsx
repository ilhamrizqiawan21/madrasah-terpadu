import { Head, router, useForm } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import PpdbSelectionScheduleController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionScheduleController';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { formatDate, formatTime } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Option = { value: string; label: string };

type Session = {
    id: number;
    starts_at: string;
    ends_at: string;
    capacity: number | null;
    booked_count: number;
    present_count: number;
    absent_count: number;
    scheduled_count: number;
    is_active: boolean;
};

type Participant = {
    id: number;
    registration_number: string;
    name: string;
    attendance: 'scheduled' | 'present' | 'absent';
    attendance_label: string;
    can_record: boolean;
    record_disabled_reason: string | null;
    can_reschedule: boolean;
};

type Props = {
    waves: Option[];
    units: Option[];
    filters: {
        unit_id: number | null;
        wave: number | null;
        session: number | null;
    };
    selectedWave: { id: number; name: string; unit: string } | null;
    sessions: Session[];
    selectedSession: Pick<Session, 'id' | 'starts_at' | 'ends_at'> | null;
    participants: Participant[];
};

function sessionLabel(session: Pick<Session, 'starts_at' | 'ends_at'>): string {
    return `${formatDate(session.starts_at)} · ${formatTime(session.starts_at)}–${formatTime(session.ends_at)} WITA`;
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
    waves,
    units,
    filters,
    selectedWave,
    sessions,
    selectedSession,
    participants,
}: Props) {
    const [selected, setSelected] = useState<number[]>([]);
    const [rescheduleTarget, setRescheduleTarget] =
        useState<Participant | null>(null);
    const attendanceForm = useForm<{
        applicant_ids: number[];
        attendance: 'present' | 'absent';
    }>({ applicant_ids: [], attendance: 'present' });
    const rescheduleForm = useForm<{
        selection_session_id: string;
        reason: string;
        session: string;
    }>({ selection_session_id: '', reason: '', session: '' });

    const visit = (changes: Partial<Props['filters']>): void => {
        router.get(
            PpdbSelectionScheduleController.index.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, value]) => value !== null,
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
        setSelected([]);
    };

    const selectable = participants.filter(
        (participant) => participant.can_record,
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
        if (selected.length === 0) {
            return;
        }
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

    const openReschedule = (participant: Participant): void => {
        rescheduleForm.clearErrors();
        rescheduleForm.reset();
        setRescheduleTarget(participant);
    };

    const reschedule = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!rescheduleTarget) {
            return;
        }
        rescheduleForm.post(
            PpdbSelectionSessionController.reschedule.url(rescheduleTarget.id),
            {
                preserveScroll: true,
                onSuccess: () => setRescheduleTarget(null),
            },
        );
    };

    const columns: DataTableColumn<Participant>[] = [
        {
            key: 'pick',
            label: 'Pilih',
            render: (participant) => {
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

                if (reason === null) {
                    return checkbox;
                }

                return (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <span
                                tabIndex={0}
                                className="inline-flex rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                {checkbox}
                                <span id={reasonId} className="sr-only">
                                    {reason}
                                </span>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent className="max-w-64">
                            {reason}
                        </TooltipContent>
                    </Tooltip>
                );
            },
        },
        {
            key: 'participant',
            label: 'Peserta',
            render: (participant) => (
                <div>
                    <div className="font-medium">{participant.name}</div>
                    <div className="text-xs text-muted-foreground">
                        {participant.registration_number}
                    </div>
                    <div className="mt-1 flex flex-wrap items-center gap-1 @3xl:hidden">
                        <StatusBadge
                            variant={attendanceVariant(participant.attendance)}
                        >
                            {participant.attendance_label}
                        </StatusBadge>
                        {!participant.can_record &&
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
                    {!participant.can_record &&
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
                participant.can_reschedule ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => openReschedule(participant)}
                    >
                        Pindah sesi
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">—</span>
                ),
        },
    ];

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
                    description="Kelola sesi wawancara dan catat kehadiran peserta secara massal."
                />

                <div className="flex flex-col gap-2 rounded-lg border border-border bg-card p-3 shadow-xs sm:flex-row sm:flex-wrap">
                    {units.length > 1 && (
                        <FilterSelect
                            label="Unit"
                            all="Semua unit"
                            value={
                                filters.unit_id ? String(filters.unit_id) : ''
                            }
                            options={units}
                            onChange={(value) =>
                                visit({
                                    unit_id:
                                        value === '' ? null : Number(value),
                                    wave: null,
                                    session: null,
                                })
                            }
                        />
                    )}
                    <FilterSelect
                        label="Gelombang"
                        all="Pilih gelombang staged"
                        value={filters.wave ? String(filters.wave) : ''}
                        options={waves}
                        onChange={(value) =>
                            visit({
                                wave: value === '' ? null : Number(value),
                                session: null,
                            })
                        }
                    />
                </div>

                {!selectedWave ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Pilih gelombang"
                        description="Pilih gelombang bertahap untuk melihat sesi seleksi dan pesertanya."
                    />
                ) : sessions.length === 0 ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Belum ada sesi seleksi"
                        description="Tambahkan sesi dari Pengaturan PPDB sebelum mencatat kehadiran."
                    />
                ) : (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                            {sessions.map((session) => (
                                <button
                                    type="button"
                                    key={session.id}
                                    className={`rounded-lg border bg-card p-4 text-left shadow-xs transition-colors hover:border-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                        session.id === selectedSession?.id
                                            ? 'border-primary ring-1 ring-primary/30'
                                            : 'border-border'
                                    }`}
                                    onClick={() =>
                                        visit({ session: session.id })
                                    }
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <span className="font-medium">
                                            {sessionLabel(session)}
                                        </span>
                                        <StatusBadge
                                            variant={
                                                session.is_active
                                                    ? 'success'
                                                    : 'muted'
                                            }
                                        >
                                            {session.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif'}
                                        </StatusBadge>
                                    </div>
                                    <div className="mt-3 text-sm text-muted-foreground">
                                        Terisi {session.booked_count}/
                                        {session.capacity ?? '—'} peserta
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        {session.present_count} hadir ·{' '}
                                        {session.absent_count} tidak hadir ·{' '}
                                        {session.scheduled_count} belum dicatat
                                    </div>
                                </button>
                            ))}
                        </div>

                        {selectedSession && (
                            <section className="space-y-3">
                                <PageHeader
                                    title={sessionLabel(selectedSession)}
                                    description={`${selectedWave.unit} · ${selectedWave.name} · ${participants.length} peserta`}
                                    actions={
                                        <>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={
                                                    selectable.length === 0
                                                }
                                                onClick={() =>
                                                    setSelected(
                                                        allSelected
                                                            ? []
                                                            : selectable.map(
                                                                  (
                                                                      participant,
                                                                  ) =>
                                                                      participant.id,
                                                              ),
                                                    )
                                                }
                                            >
                                                {allSelected
                                                    ? 'Kosongkan pilihan'
                                                    : 'Pilih yang belum dicatat'}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                disabled={
                                                    selected.length === 0 ||
                                                    attendanceForm.processing
                                                }
                                                onClick={() =>
                                                    recordAttendance('absent')
                                                }
                                            >
                                                Tidak hadir ({selected.length})
                                            </Button>
                                            <Button
                                                type="button"
                                                disabled={
                                                    selected.length === 0 ||
                                                    attendanceForm.processing
                                                }
                                                onClick={() =>
                                                    recordAttendance('present')
                                                }
                                            >
                                                Hadir ({selected.length})
                                            </Button>
                                        </>
                                    }
                                />
                                <InputError
                                    message={
                                        attendanceForm.errors.applicant_ids
                                    }
                                />
                                <DataTable
                                    columns={columns}
                                    data={participants}
                                    rowKey={(participant) => participant.id}
                                    empty={{
                                        title: 'Belum ada peserta di sesi ini',
                                        description:
                                            'Peserta yang memilih sesi ini akan tampil di sini.',
                                    }}
                                />
                            </section>
                        )}
                    </>
                )}
            </div>

            <FormDialog
                open={rescheduleTarget !== null}
                onOpenChange={(open) => {
                    if (!open) setRescheduleTarget(null);
                }}
                title={`Pindah sesi · ${rescheduleTarget?.name ?? ''}`}
                description="Alasan penjadwalan ulang dicatat dalam audit."
                onSubmit={reschedule}
                processing={rescheduleForm.processing}
                submitLabel="Pindah sesi"
            >
                <div className="space-y-2">
                    <Label htmlFor="reschedule-session">Sesi tujuan</Label>
                    <Select
                        value={rescheduleForm.data.selection_session_id}
                        onValueChange={(value) =>
                            rescheduleForm.setData(
                                'selection_session_id',
                                value,
                            )
                        }
                    >
                        <SelectTrigger
                            id="reschedule-session"
                            className="w-full"
                        >
                            <SelectValue placeholder="Pilih sesi tujuan" />
                        </SelectTrigger>
                        <SelectContent>
                            {sessions
                                .filter(
                                    (session) =>
                                        session.id !== selectedSession?.id,
                                )
                                .map((session) => (
                                    <SelectItem
                                        key={session.id}
                                        value={String(session.id)}
                                    >
                                        {sessionLabel(session)} ·{' '}
                                        {session.booked_count}/
                                        {session.capacity ?? '—'} terisi
                                    </SelectItem>
                                ))}
                        </SelectContent>
                    </Select>
                    <InputError
                        message={rescheduleForm.errors.selection_session_id}
                    />
                    <InputError message={rescheduleForm.errors.session} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="reschedule-reason">Alasan</Label>
                    <Textarea
                        id="reschedule-reason"
                        value={rescheduleForm.data.reason}
                        onChange={(event) =>
                            rescheduleForm.setData('reason', event.target.value)
                        }
                        placeholder="Tuliskan alasan penjadwalan ulang"
                        rows={4}
                    />
                    <InputError message={rescheduleForm.errors.reason} />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}
