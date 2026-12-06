import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeftRight,
    CalendarCheck,
    CalendarCog,
    CalendarX,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    Download,
    Pencil,
    Search,
    UserCheck,
    Users,
} from 'lucide-react';
import type { FormEvent, ReactElement } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import PpdbSelectionScheduleController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionScheduleController';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import type { InterviewSettings } from '@/components/ppdb/interview-settings';
import {
    hourRange,
    InterviewSettingsDialog,
    InterviewSettingsSummary,
} from '@/components/ppdb/interview-settings';
import { Panel } from '@/components/ppdb/wave/panel';
import { Button } from '@/components/ui/button';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';
import { todayIso } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes/admin';

type Option = { value: string; label: string };

type Session = {
    starts_at: string;
    ends_at: string;
    capacity: number | null;
    booked_count: number;
};

type Participant = {
    id: number;
    registration_number: string;
    name: string;
    gender: string;
    wave_id: number;
    wave: string;
    starts_at: string;
    ends_at: string;
    attendance: 'scheduled' | 'present' | 'absent';
    attendance_label: string;
    disqualified: boolean;
    can_reschedule: boolean;
};

type InterviewWave = { id: number; label: string; settings: InterviewSettings };

type Stats = {
    total: number;
    passed: number;
    booked: number;
    unassigned: number;
    interviewed: number;
};

type Filters = {
    year: number | null;
    unit_id: number | null;
    wave: number | null;
    date: string;
};

type Props = {
    canManage?: boolean;
    years: Option[];
    waves: Option[];
    units: Option[];
    filters: Filters;
    yearName: string | null;
    stats: Stats;
    today: string;
    sessions: Session[];
    participants: Participant[];
    interviewWaves: InterviewWave[];
    defaultInterview: InterviewSettings;
};

const PER_PAGE = 10;
const DAY_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum'];

/** Tanggal `YYYY-MM-DD` sebagai tengah hari UTC agar aman dari geser zona waktu. */
const parseDay = (date: string): Date => new Date(`${date}T12:00:00Z`);
const addDays = (date: string, days: number): string => {
    const d = parseDay(date);
    d.setUTCDate(d.getUTCDate() + days);

    return d.toISOString().slice(0, 10);
};
const longDate = (date: string): string =>
    new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(parseDay(date));
const monthLabel = (date: string): string =>
    new Intl.DateTimeFormat('id-ID', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(parseDay(date));
/** Server mengirim waktu WITA (`...+08:00`), jadi jam dan tanggal bisa dibaca langsung. */
const localDate = (iso: string): string => iso.slice(0, 10);
const genderLabel = (gender: string): string =>
    gender === 'P' ? 'Putri' : 'Putra';
const localTime = (iso: string): string => iso.slice(11, 16);
const timeLabel = (startsAt: string, endsAt: string): string =>
    `${localTime(startsAt).replace(':', '.')}–${localTime(endsAt).replace(':', '.')}`;

function hoursOn(date: string, settings: InterviewSettings): string[] {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return [];

    return settings.hours[parseDay(date).getUTCDay() || 7] ?? [];
}

type SlotRow = {
    time: string;
    label: string;
    capacity: number;
    booked: number;
};

/**
 * Kuota per jam pada satu tanggal: jumlah kuota gelombang yang membuka jam itu, ditambah
 * jadwal manual di luar jam tetap. Terisi dijumlahkan dari semua jadwal yang ada.
 */
function slotRows(
    date: string,
    sessions: Session[],
    waves: InterviewWave[],
): SlotRow[] {
    const rows = new Map<string, SlotRow>();
    for (const wave of waves) {
        for (const time of hoursOn(date, wave.settings)) {
            const row = rows.get(time) ?? {
                time,
                label: hourRange(time, wave.settings.duration_minutes),
                capacity: 0,
                booked: 0,
            };
            row.capacity += wave.settings.capacity;
            rows.set(time, row);
        }
    }
    for (const session of sessions.filter(
        (s) => localDate(s.starts_at) === date,
    )) {
        const time = localTime(session.starts_at);
        const row = rows.get(time);
        if (row) {
            row.booked += session.booked_count;
        } else {
            rows.set(time, {
                time,
                label: timeLabel(session.starts_at, session.ends_at),
                capacity: session.capacity ?? 0,
                booked: session.booked_count,
            });
        }
    }

    return [...rows.values()].sort((a, b) => a.time.localeCompare(b.time));
}

export default function PpdbDashboard({
    canManage = true,
    years,
    waves,
    units,
    filters,
    yearName,
    stats,
    today,
    sessions,
    participants,
    interviewWaves,
    defaultInterview,
}: Props) {
    const [slotFilter, setSlotFilter] = useState<string | null>(null);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [editingWave, setEditingWave] = useState<number | null>(null);
    const [moving, setMoving] = useState<Participant | null>(null);
    const moveForm = useForm<{
        date: string;
        time: string;
        reason: string;
        session?: string;
    }>({ date: '', time: '', reason: '' });
    const movingSettings = interviewWaves.find(
        (w) => w.id === moving?.wave_id,
    )?.settings;
    const availableTimes = movingSettings
        ? hoursOn(moveForm.data.date, movingSettings)
        : [];

    const visit = (changes: Partial<Filters>): void => {
        router.get(
            PpdbSelectionScheduleController.dashboard.url(),
            Object.fromEntries(
                Object.entries({ ...filters, ...changes }).filter(
                    ([, value]) => value !== null && value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
        setSlotFilter(null);
        setPage(1);
    };

    const term = search.trim().toLowerCase();
    const filtered = participants.filter(
        (p) =>
            (slotFilter === null || localTime(p.starts_at) === slotFilter) &&
            (term === '' ||
                p.name.toLowerCase().includes(term) ||
                p.registration_number.toLowerCase().includes(term)),
    );
    const lastPage = Math.max(1, Math.ceil(filtered.length / PER_PAGE));
    const currentPage = Math.min(page, lastPage);
    const pageRows = filtered.slice(
        (currentPage - 1) * PER_PAGE,
        currentPage * PER_PAGE,
    );
    const now = Date.now();
    const multiWave = waves.length > 1;

    const openSettings = (): void => {
        if (interviewWaves.length === 1) {
            setEditingWave(interviewWaves[0].id);
        } else {
            focusById('pengaturan-wawancara');
        }
    };

    const openMove = (participant: Participant): void => {
        moveForm.resetAndClearErrors();
        setMoving(participant);
    };

    const saveMove = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!moving) return;
        moveForm.post(
            PpdbSelectionSessionController.reschedule.url(moving.id),
            { preserveScroll: true, onSuccess: () => setMoving(null) },
        );
    };

    // Strip minggu (Senin–Jumat) yang memuat tanggal terpilih.
    const weekday = parseDay(filters.date).getUTCDay() || 7;
    const monday = addDays(filters.date, 1 - weekday);
    const weekDays = DAY_SHORT.map((_, i) => addDays(monday, i));
    const bookedOn = (date: string): number =>
        sessions
            .filter((s) => localDate(s.starts_at) === date)
            .reduce((sum, s) => sum + s.booked_count, 0);
    // Belum ada gelombang yang menjadwalkan: kerangka jam dan kuota bawaan tetap tampil dengan angka 0.
    const rows = slotRows(
        filters.date,
        sessions,
        interviewWaves.length > 0
            ? interviewWaves
            : [{ id: 0, label: '', settings: defaultInterview }],
    );
    const scheduleQuery =
        filters.wave !== null
            ? { wave: filters.wave }
            : interviewWaves.length === 1
              ? { wave: interviewWaves[0].id }
              : {};

    const columns: DataTableColumn<Participant>[] = [
        {
            key: 'registration_number',
            label: 'No. daftar',
            align: 'left',
            className: 'hidden @xl:table-cell',
            render: (p) => (
                <span className="whitespace-nowrap tabular-nums">
                    {p.registration_number}
                </span>
            ),
        },
        {
            key: 'name',
            label: 'Nama pendaftar',
            align: 'left',
            render: (p) => (
                <div className="min-w-0">
                    <p className="font-medium">{p.name}</p>
                    <p className="text-xs text-muted-foreground">
                        <span className="@xl:hidden">
                            {p.registration_number} · {genderLabel(p.gender)} ·{' '}
                            {timeLabel(p.starts_at, p.ends_at)}
                        </span>
                        {multiWave && (
                            <>
                                <span className="@xl:hidden"> · </span>
                                {p.wave}
                            </>
                        )}
                    </p>
                    <div className="mt-1 @xl:hidden">
                        <AttendanceBadge participant={p} now={now} />
                    </div>
                </div>
            ),
        },
        {
            key: 'gender',
            label: 'Kelamin',
            className: 'hidden @xl:table-cell',
            render: (p) => (
                <span className="whitespace-nowrap">
                    {genderLabel(p.gender)}
                </span>
            ),
        },
        {
            key: 'time',
            label: 'Jam (WITA)',
            className: 'hidden @xl:table-cell',
            render: (p) => (
                <span className="whitespace-nowrap tabular-nums">
                    {timeLabel(p.starts_at, p.ends_at)}
                </span>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            className: 'hidden @xl:table-cell',
            render: (p) => <AttendanceBadge participant={p} now={now} />,
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (p) => (
                <div className="flex justify-center gap-1">
                    <IconAction label={`Buka data ${p.name}`}>
                        <Link
                            href={PpdbController.applicants.url({
                                query: { search: p.registration_number },
                            })}
                        >
                            <Pencil />
                        </Link>
                    </IconAction>
                    {canManage && p.can_reschedule && (
                        <IconAction label={`Pindah jadwal ${p.name}`}>
                            <button type="button" onClick={() => openMove(p)}>
                                <ArrowLeftRight />
                            </button>
                        </IconAction>
                    )}
                </div>
            ),
        },
    ];

    const editing = interviewWaves.find((w) => w.id === editingWave);

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                {
                    title: 'Dashboard PPDB',
                    href: PpdbSelectionScheduleController.dashboard(),
                },
            ]}
        >
            <Head title="Dashboard PPDB" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Dashboard PPDB"
                    description={
                        yearName
                            ? `Ringkasan penerimaan tahun ajaran ${yearName}${filters.wave === null ? ', semua gelombang' : ''}.`
                            : 'Ringkasan penerimaan siswa baru.'
                    }
                />

                <>
                    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                        {years.length > 1 && (
                            <FilterSelect
                                label="Tahun ajaran"
                                all="Tahun ajaran"
                                value={filters.year ? String(filters.year) : ''}
                                options={years}
                                onChange={(value) =>
                                    visit({
                                        year:
                                            value === '' ? null : Number(value),
                                        wave: null,
                                        date: '',
                                    })
                                }
                            />
                        )}
                        {units.length > 1 && (
                            <FilterSelect
                                label="Unit"
                                all="Semua unit"
                                value={
                                    filters.unit_id
                                        ? String(filters.unit_id)
                                        : ''
                                }
                                options={units}
                                onChange={(value) =>
                                    visit({
                                        unit_id:
                                            value === '' ? null : Number(value),
                                        wave: null,
                                        date: '',
                                    })
                                }
                            />
                        )}
                        {waves.length > 1 && (
                            <FilterSelect
                                label="Gelombang"
                                all="Semua gelombang"
                                value={filters.wave ? String(filters.wave) : ''}
                                options={waves}
                                onChange={(value) =>
                                    visit({
                                        wave:
                                            value === '' ? null : Number(value),
                                        date: '',
                                    })
                                }
                            />
                        )}
                    </div>

                    <div className="grid grid-cols-2 gap-3 @2xl:grid-cols-3 @5xl:grid-cols-5">
                        <StatTile
                            label="Total pendaftar"
                            value={stats.total}
                            icon={Users}
                            accent="teal"
                        />
                        <StatTile
                            label="Lulus seleksi"
                            value={stats.passed}
                            icon={UserCheck}
                            accent="violet"
                        />
                        <StatTile
                            label="Sudah terjadwal"
                            value={stats.booked}
                            icon={CalendarCheck}
                            accent="amber"
                        />
                        <StatTile
                            label="Belum memilih jadwal"
                            value={stats.unassigned}
                            icon={CalendarX}
                            accent="blue"
                            tone={
                                stats.unassigned > 0
                                    ? 'text-destructive'
                                    : undefined
                            }
                        />
                        <StatTile
                            label="Wawancara selesai"
                            value={stats.interviewed}
                            hint="Tercatat hadir"
                            icon={ClipboardCheck}
                            accent="teal"
                            className="col-span-2 @2xl:col-span-1"
                        />
                    </div>

                    <div className="grid gap-4 @5xl:grid-cols-[25rem_minmax(0,1fr)]">
                        <Panel
                            title="Jadwal wawancara"
                            action={
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={openSettings}
                                >
                                    <CalendarCog />
                                    Atur jadwal & kuota
                                </Button>
                            }
                        >
                            <div className="space-y-4">
                                <div className="rounded-lg border border-border">
                                    <div className="flex items-center justify-between border-b border-border px-2 py-1.5">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Minggu sebelumnya"
                                            onClick={() =>
                                                visit({
                                                    date: addDays(
                                                        filters.date,
                                                        -7,
                                                    ),
                                                })
                                            }
                                        >
                                            <ChevronLeft />
                                        </Button>
                                        <span className="text-sm font-semibold capitalize">
                                            {monthLabel(monday)}
                                        </span>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Minggu berikutnya"
                                            onClick={() =>
                                                visit({
                                                    date: addDays(
                                                        filters.date,
                                                        7,
                                                    ),
                                                })
                                            }
                                        >
                                            <ChevronRight />
                                        </Button>
                                    </div>
                                    <div
                                        role="group"
                                        aria-label="Pilih tanggal wawancara"
                                        className="grid grid-cols-5 gap-1 p-2"
                                    >
                                        {weekDays.map((day, i) => {
                                            const active = day === filters.date;
                                            const booked = bookedOn(day);

                                            return (
                                                <button
                                                    key={day}
                                                    type="button"
                                                    aria-pressed={active}
                                                    aria-label={`${longDate(day)}, ${booked} peserta`}
                                                    onClick={() =>
                                                        visit({ date: day })
                                                    }
                                                    className={cn(
                                                        'flex flex-col items-center gap-0.5 rounded-md py-1.5 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                                        active
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'hover:bg-muted',
                                                        !active &&
                                                            day === today &&
                                                            'font-semibold text-primary',
                                                    )}
                                                >
                                                    <span
                                                        className={cn(
                                                            'text-xs',
                                                            !active &&
                                                                'text-muted-foreground',
                                                        )}
                                                    >
                                                        {DAY_SHORT[i]}
                                                    </span>
                                                    <span className="tabular-nums">
                                                        {parseDay(
                                                            day,
                                                        ).getUTCDate()}
                                                    </span>
                                                    <span
                                                        aria-hidden
                                                        className={cn(
                                                            'size-1 rounded-full',
                                                            booked > 0
                                                                ? active
                                                                    ? 'bg-primary-foreground'
                                                                    : 'bg-primary'
                                                                : 'bg-transparent',
                                                        )}
                                                    />
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <h3 className="text-sm font-semibold">
                                        {longDate(filters.date)}
                                    </h3>
                                    {rows.length === 0 ? (
                                        <p className="rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground">
                                            Tidak ada wawancara pada hari ini.
                                        </p>
                                    ) : (
                                        <SlotTable
                                            rows={rows}
                                            active={slotFilter}
                                            onToggle={(time) => {
                                                setSlotFilter((current) =>
                                                    current === time
                                                        ? null
                                                        : time,
                                                );
                                                setPage(1);
                                            }}
                                        />
                                    )}
                                </div>
                            </div>
                        </Panel>

                        <Panel
                            title="Daftar peserta wawancara"
                            description={
                                slotFilter
                                    ? `${longDate(filters.date)} · jam ${slotFilter.replace(':', '.')}`
                                    : longDate(filters.date)
                            }
                            action={
                                <div className="relative w-full @lg:w-64">
                                    <Search
                                        aria-hidden
                                        className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                    />
                                    <Input
                                        id="peserta-search"
                                        type="search"
                                        value={search}
                                        onChange={(event) => {
                                            setSearch(event.target.value);
                                            setPage(1);
                                        }}
                                        placeholder="Cari nama / no. daftar"
                                        aria-label="Cari peserta"
                                        className="pl-8"
                                    />
                                </div>
                            }
                        >
                            <div className="@container">
                                <DataTable
                                    columns={columns}
                                    data={pageRows}
                                    rowKey={(p) => p.id}
                                    pagination={
                                        filtered.length > PER_PAGE
                                            ? {
                                                  currentPage,
                                                  lastPage,
                                                  perPage: PER_PAGE,
                                                  total: filtered.length,
                                                  from:
                                                      (currentPage - 1) *
                                                          PER_PAGE +
                                                      1,
                                                  to: Math.min(
                                                      currentPage * PER_PAGE,
                                                      filtered.length,
                                                  ),
                                              }
                                            : undefined
                                    }
                                    onPageChange={setPage}
                                    empty={
                                        participants.length === 0
                                            ? {
                                                  title: 'Belum ada peserta pada tanggal ini',
                                                  description:
                                                      sessions.length > 0
                                                          ? 'Pilih tanggal bertanda titik di kalender.'
                                                          : 'Peserta tampil di sini setelah memilih jadwal wawancara.',
                                              }
                                            : {
                                                  title: 'Tidak ada peserta yang cocok',
                                                  description:
                                                      'Ubah kata pencarian atau lepas saringan jam.',
                                              }
                                    }
                                />
                            </div>
                        </Panel>
                    </div>

                    <div className="grid items-start gap-4 @4xl:grid-cols-2">
                        <Panel title="Menu cepat">
                            <div className="grid grid-cols-2 gap-2 @lg:grid-cols-4">
                                {canManage && (
                                    <>
                                        <QuickAction
                                            icon={CalendarCog}
                                            label="Atur jadwal & kuota"
                                            onClick={openSettings}
                                        />
                                        <QuickAction
                                            icon={CalendarCheck}
                                            label={`Tempatkan peserta (${stats.unassigned})`}
                                            href={`${PpdbSelectionScheduleController.index.url({ query: scheduleQuery })}#belum-memilih`}
                                        />
                                        <QuickAction
                                            icon={ArrowLeftRight}
                                            label="Pindah jadwal peserta"
                                            onClick={() =>
                                                focusById('peserta-search')
                                            }
                                        />
                                    </>
                                )}
                                <QuickAction
                                    icon={Download}
                                    label="Ekspor jadwal (Excel)"
                                    href={PpdbSelectionScheduleController.dashboard.url(
                                        {
                                            query: {
                                                ...Object.fromEntries(
                                                    Object.entries(
                                                        filters,
                                                    ).filter(
                                                        ([key, value]) =>
                                                            key !== 'date' &&
                                                            value !== null,
                                                    ),
                                                ),
                                                export: 'excel',
                                            },
                                        },
                                    )}
                                />
                            </div>
                        </Panel>
                        <section
                            id="pengaturan-wawancara"
                            tabIndex={-1}
                            className="scroll-mt-20 focus-visible:outline-none"
                        >
                            <Panel
                                title="Pengaturan wawancara"
                                action={
                                    canManage && interviewWaves.length === 1 ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                setEditingWave(
                                                    interviewWaves[0].id,
                                                )
                                            }
                                        >
                                            <Pencil />
                                            Ubah pengaturan
                                        </Button>
                                    ) : undefined
                                }
                            >
                                {interviewWaves.length === 0 ? (
                                    <div className="space-y-3">
                                        <InterviewSettingsSummary
                                            settings={defaultInterview}
                                        />
                                        <p className="rounded-md bg-muted px-3 py-2 text-xs text-muted-foreground">
                                            Pengaturan bawaan. Bisa diubah per
                                            gelombang setelah ada gelombang
                                            bertahap yang belum diumumkan.
                                        </p>
                                    </div>
                                ) : interviewWaves.length === 1 ? (
                                    <InterviewSettingsSummary
                                        settings={interviewWaves[0].settings}
                                    />
                                ) : (
                                    <div className="divide-y divide-border">
                                        {interviewWaves.map((wave) => (
                                            <div
                                                key={wave.id}
                                                className="space-y-2 py-3 first:pt-0 last:pb-0"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <h3 className="text-sm font-semibold">
                                                        {wave.label}
                                                    </h3>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        aria-label={`Ubah pengaturan ${wave.label}`}
                                                        onClick={() =>
                                                            setEditingWave(
                                                                wave.id,
                                                            )
                                                        }
                                                    >
                                                        <Pencil />
                                                        Ubah
                                                    </Button>
                                                </div>
                                                <InterviewSettingsSummary
                                                    settings={wave.settings}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </Panel>
                        </section>
                    </div>
                </>
            </div>

            {editing && (
                <InterviewSettingsDialog
                    key={editing.id}
                    waveId={editing.id}
                    settings={editing.settings}
                    open
                    onOpenChange={(open) => {
                        if (!open) setEditingWave(null);
                    }}
                />
            )}

            <FormDialog
                open={moving !== null}
                onOpenChange={(open) => {
                    if (!open) setMoving(null);
                }}
                title={`Pindah jadwal · ${moving?.name ?? ''}`}
                description="Pilih hari wawancara dan jam. Alasan dicatat untuk peninjauan."
                onSubmit={saveMove}
                processing={moveForm.processing}
                submitLabel="Pindahkan"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2">
                        <Label htmlFor="move-date">Tanggal</Label>
                        <DateInput
                            id="move-date"
                            min={todayIso()}
                            value={moveForm.data.date}
                            onChange={(event) => {
                                moveForm.setData({
                                    ...moveForm.data,
                                    date: event.target.value,
                                    time: '',
                                });
                                moveForm.clearErrors('date', 'time');
                            }}
                        />
                        <InputError message={moveForm.errors.date} />
                        {moveForm.data.date.length === 10 &&
                            !availableTimes.length &&
                            !moveForm.errors.date && (
                                <p className="text-xs text-muted-foreground">
                                    Tidak ada jam wawancara pada hari ini.
                                </p>
                            )}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="move-time">Jam (WITA)</Label>
                        <Select
                            value={moveForm.data.time}
                            onValueChange={(value) =>
                                moveForm.setData('time', value)
                            }
                            disabled={availableTimes.length === 0}
                        >
                            <SelectTrigger id="move-time" className="w-full">
                                <SelectValue placeholder="Pilih jam" />
                            </SelectTrigger>
                            <SelectContent>
                                {availableTimes.map((time) => (
                                    <SelectItem key={time} value={time}>
                                        {hourRange(
                                            time,
                                            movingSettings?.duration_minutes ??
                                                60,
                                        )}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={moveForm.errors.time} />
                    </div>
                </div>
                <div className="space-y-2">
                    <Label htmlFor="move-reason">Alasan</Label>
                    <Textarea
                        id="move-reason"
                        value={moveForm.data.reason}
                        onChange={(event) =>
                            moveForm.setData('reason', event.target.value)
                        }
                        rows={3}
                    />
                    <InputError message={moveForm.errors.reason} />
                </div>
                <InputError message={moveForm.errors.session} />
            </FormDialog>
        </StaffLayout>
    );
}

function focusById(id: string): void {
    const el = document.getElementById(id);
    el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el?.focus({ preventScroll: true });
}

function SlotTable({
    rows,
    active,
    onToggle,
}: {
    rows: SlotRow[];
    active: string | null;
    onToggle: (time: string) => void;
}) {
    return (
        <table className="w-full text-sm">
            <caption className="sr-only">
                Kuota wawancara per jam. Pilih jam untuk menyaring daftar
                peserta.
            </caption>
            <thead>
                <tr className="border-b border-border text-xs text-muted-foreground">
                    <th className="py-1.5 text-left font-medium">Jam (WITA)</th>
                    <th className="py-1.5 text-center font-medium">Kuota</th>
                    <th className="py-1.5 text-center font-medium">Terisi</th>
                    <th className="py-1.5 text-center font-medium">Sisa</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => {
                    const left = Math.max(0, row.capacity - row.booked);
                    const on = active === row.time;

                    return (
                        <tr
                            key={row.time}
                            className={cn(
                                'border-b border-border last:border-0',
                                on && 'bg-primary/5',
                            )}
                        >
                            <td className="py-1">
                                <button
                                    type="button"
                                    aria-pressed={on}
                                    onClick={() => onToggle(row.time)}
                                    className={cn(
                                        'rounded px-1 py-1 text-left tabular-nums underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        on && 'font-semibold text-primary',
                                    )}
                                >
                                    {row.label}
                                </button>
                            </td>
                            <td className="text-center tabular-nums">
                                {row.capacity}
                            </td>
                            <td className="text-center tabular-nums">
                                {row.booked}
                            </td>
                            <td className="text-center">
                                {left === 0 ? (
                                    <StatusBadge variant="destructive">
                                        Penuh
                                    </StatusBadge>
                                ) : (
                                    <StatusBadge variant="success">
                                        {left}
                                    </StatusBadge>
                                )}
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

function AttendanceBadge({
    participant,
    now,
}: {
    participant: Participant;
    now: number;
}) {
    if (participant.disqualified) {
        return <StatusBadge variant="destructive">Gugur</StatusBadge>;
    }
    // Sebelum jam wawancara, "belum dicatat" lebih tepat disebut terjadwal.
    const upcoming =
        participant.attendance === 'scheduled' &&
        new Date(participant.starts_at).getTime() > now;
    const variant =
        participant.attendance === 'present'
            ? 'success'
            : participant.attendance === 'absent'
              ? 'destructive'
              : upcoming
                ? 'default'
                : 'muted';

    return (
        <StatusBadge variant={variant}>
            {upcoming ? 'Terjadwal' : participant.attendance_label}
        </StatusBadge>
    );
}

function IconAction({
    label,
    children,
}: {
    label: string;
    children: ReactElement;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    asChild
                    variant="outline"
                    size="icon"
                    className="size-8"
                    aria-label={label}
                >
                    {children}
                </Button>
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

function QuickAction({
    icon: Icon,
    label,
    onClick,
    href,
}: {
    icon: typeof Download;
    label: string;
    onClick?: () => void;
    href?: string;
}) {
    const className =
        'flex min-h-20 flex-col items-center justify-center gap-1.5 rounded-lg border border-border bg-background px-2 py-3 text-center text-sm font-medium transition-colors hover:border-primary hover:bg-primary/5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
    const content = (
        <>
            <Icon
                aria-hidden
                className="size-5 text-primary"
                strokeWidth={1.75}
            />
            {label}
        </>
    );

    return href ? (
        <a href={href} className={className}>
            {content}
        </a>
    ) : (
        <button type="button" onClick={onClick} className={className}>
            {content}
        </button>
    );
}
