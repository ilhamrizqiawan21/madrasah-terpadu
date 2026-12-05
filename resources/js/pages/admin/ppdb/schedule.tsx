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
import { formatDate, formatLongDate, formatTime, todayIso } from '@/lib/format';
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

type Unassigned = {
    id: number;
    registration_number: string;
    name: string;
    fee_paid_at: string | null;
    window_ends_on: string | null;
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
    unassigned: Unassigned[];
    canAssign: boolean;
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
    unassigned,
    canAssign,
    interviewHours,
}: Props) {
    const [selected, setSelected] = useState<number[]>([]);
    const [assignment, setAssignment] = useState<{
        applicant: Pick<Participant, 'id' | 'name'>;
        isPlacement: boolean;
    } | null>(null);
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
    const sessionsByDate = new Map<string, Session[]>();
    for (const session of sessions) {
        const date = formatLongDate(session.starts_at);
        const daySessions = sessionsByDate.get(date) ?? [];
        daySessions.push(session);
        sessionsByDate.set(date, daySessions);
    }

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

    const unassignedColumns: DataTableColumn<Unassigned>[] = [
        {
            key: 'name',
            label: 'Pendaftar',
            align: 'left',
            render: (applicant) => (
                <div>
                    <p className="font-medium">{applicant.name}</p>
                    <p className="text-xs text-muted-foreground">
                        {applicant.registration_number}
                    </p>
                    <dl className="mt-1 space-y-0.5 text-xs text-muted-foreground @3xl:hidden">
                        <div>
                            <dt className="inline">Lunas: </dt>
                            <dd className="inline">
                                {applicant.fee_paid_at
                                    ? formatDate(applicant.fee_paid_at)
                                    : 'Belum tercatat'}
                            </dd>
                        </div>
                        <div>
                            <dt className="inline">Akhir jendela: </dt>
                            <dd className="inline">
                                {applicant.window_ends_on
                                    ? formatDate(applicant.window_ends_on)
                                    : 'Belum tercatat'}
                            </dd>
                        </div>
                    </dl>
                </div>
            ),
        },
        {
            key: 'paid',
            label: 'Tanggal lunas',
            className: 'hidden @3xl:table-cell',
            render: (applicant) =>
                applicant.fee_paid_at
                    ? formatDate(applicant.fee_paid_at)
                    : 'Belum tercatat',
        },
        {
            key: 'window',
            label: 'Akhir jendela',
            className: 'hidden @3xl:table-cell',
            render: (applicant) =>
                applicant.window_ends_on
                    ? formatDate(applicant.window_ends_on)
                    : 'Belum tercatat',
        },
        ...(canAssign
            ? [
                  {
                      key: 'actions',
                      label: 'Aksi',
                      render: (applicant: Unassigned) => (
                          <Button
                              type="button"
                              size="sm"
                              variant="outline"
                              onClick={() => openAssignment(applicant, true)}
                          >
                              Tempatkan
                          </Button>
                      ),
                  },
              ]
            : []),
    ];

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
                        onClick={() => openAssignment(participant, false)}
                    >
                        Pindah jadwal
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
                    description="Pilih jadwal, centang peserta, lalu tandai hadir atau tidak hadir."
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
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
                        all="Pilih gelombang"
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
                        description="Pilih gelombang di atas untuk melihat jadwal dan pesertanya."
                    />
                ) : sessions.length === 0 ? (
                    <EmptyState
                        icon={CalendarClock}
                        title="Belum ada jadwal seleksi"
                        description="Jadwal muncul setelah pendaftar memilih atau panitia menempatkan peserta."
                    />
                ) : (
                    <>
                        {Array.from(sessionsByDate, ([date, daySessions]) => (
                            <section key={date} className="space-y-2">
                                <h2 className="text-sm font-semibold">
                                    {date}
                                </h2>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {daySessions.map((session) => (
                                        <button
                                            type="button"
                                            key={session.id}
                                            className={`rounded-lg border bg-card p-4 text-left shadow-xs transition-colors hover:border-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${
                                                session.id ===
                                                selectedSession?.id
                                                    ? 'border-primary ring-1 ring-primary/30'
                                                    : 'border-border'
                                            }`}
                                            onClick={() =>
                                                visit({ session: session.id })
                                            }
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <span className="font-medium">
                                                    {formatTime(
                                                        session.starts_at,
                                                    )}
                                                    –
                                                    {formatTime(
                                                        session.ends_at,
                                                    )}{' '}
                                                    WITA
                                                </span>
                                                {session.is_active ? null : (
                                                    <StatusBadge variant="muted">
                                                        Disembunyikan
                                                    </StatusBadge>
                                                )}
                                            </div>
                                            <div className="mt-3 text-sm text-muted-foreground">
                                                Terisi {session.booked_count}/
                                                {session.capacity ?? '—'}{' '}
                                                peserta
                                            </div>
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                {session.present_count} hadir ·{' '}
                                                {session.absent_count} tidak
                                                hadir ·{' '}
                                                {session.scheduled_count} belum
                                                dicatat
                                            </div>
                                        </button>
                                    ))}
                                </div>
                            </section>
                        ))}

                        {selectedSession && (
                            <section className="space-y-3">
                                <div className="flex flex-col gap-3 pt-2 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                                    <h2 className="text-base font-semibold">
                                        Peserta {sessionLabel(selectedSession)}
                                    </h2>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={selectable.length === 0}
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
                                            onClick={() =>
                                                recordAttendance('absent')
                                            }
                                        >
                                            Tandai tidak hadir (
                                            {selected.length})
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
                                            Tandai hadir ({selected.length})
                                        </Button>
                                    </div>
                                </div>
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
                                        title: 'Belum ada peserta di jadwal ini',
                                        description:
                                            'Pendaftar yang memilih jadwal ini tampil di sini.',
                                    }}
                                />
                            </section>
                        )}
                    </>
                )}
                {selectedWave && (
                    <section
                        className="scroll-mt-20 space-y-3"
                        id="belum-memilih"
                    >
                        <h2 className="text-base font-semibold">
                            Belum memilih jadwal
                        </h2>
                        <DataTable
                            columns={unassignedColumns}
                            data={unassigned}
                            rowKey={(applicant) => applicant.id}
                            empty={{
                                title: 'Tidak ada pendaftar yang menunggu jadwal',
                                description:
                                    'Pendaftar yang sudah lunas dan belum memiliki jadwal akan tampil di sini.',
                            }}
                        />
                    </section>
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
