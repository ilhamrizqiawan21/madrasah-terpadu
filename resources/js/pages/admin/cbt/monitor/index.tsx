import { Head, router, useForm } from '@inertiajs/react';
import {
    CircleCheck,
    Clock,
    Hourglass,
    Lock,
    LockOpen,
    OctagonX,
    PenLine,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';
import CbtExamController from '@/actions/App/Http/Controllers/Admin/CbtExamController';
import CbtMonitorController from '@/actions/App/Http/Controllers/Admin/CbtMonitorController';
import AdminDashboardController from '@/actions/App/Http/Controllers/Admin/DashboardController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import StaffLayout from '@/layouts/staff-layout';

type StudentMonitorRow = {
    student_id: number;
    nis: string;
    name: string;
    classroom: string;
    session_id: number | null;
    status: string;
    status_label: string;
    answered_count: number;
    violations_count: number;
    device_type: string | null;
    extra_minutes: number;
    last_seen_at: string | null;
};

type MonitorSnapshot = {
    total_questions: number;
    summary: {
        not_started: number;
        in_progress: number;
        locked: number;
        finished: number;
    };
    students: StudentMonitorRow[];
};

type Props = {
    exam: {
        id: number;
        title: string;
        subject: string;
        status_label: string;
    };
    canControl: boolean;
    initialData: MonitorSnapshot;
};

const statusVariant: Record<string, StatusBadgeVariant> = {
    not_started: 'muted',
    in_progress: 'default',
    locked: 'destructive',
    submitted: 'success',
    auto_closed: 'success',
    force_closed: 'warning',
};

const statusPriority: Record<string, number> = {
    locked: 0,
    in_progress: 1,
    not_started: 2,
    submitted: 3,
    auto_closed: 3,
    force_closed: 3,
};

const PER_PAGE = 20;
const ALL_CLASSROOMS = 'semua';

export default function CbtMonitorIndex({
    exam,
    canControl,
    initialData,
}: Props) {
    const [data, setData] = useState<MonitorSnapshot>(initialData);
    const [extraTimeTarget, setExtraTimeTarget] =
        useState<StudentMonitorRow | null>(null);
    const [forceCloseTarget, setForceCloseTarget] =
        useState<StudentMonitorRow | null>(null);
    const [acting, setActing] = useState(false);
    const [statusFilter, setStatusFilter] = useState<
        'all' | 'locked' | 'in_progress' | 'not_started' | 'finished'
    >('all');
    const [classroomFilter, setClassroomFilter] = useState(ALL_CLASSROOMS);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);

    const extraTimeForm = useForm({ minutes: '10' });

    useEffect(() => {
        const timer = window.setInterval(async () => {
            try {
                const res = await fetch(
                    CbtMonitorController.data.url(exam.id),
                    {
                        headers: { Accept: 'application/json' },
                    },
                );
                if (res.ok) {
                    const next = (await res.json()) as MonitorSnapshot;
                    setData(next);
                }
            } catch {
                // Abaikan gagal polling sesaat.
            }
        }, 5000);

        return () => window.clearInterval(timer);
    }, [exam.id]);

    const handleUnlock = (row: StudentMonitorRow): void => {
        if (row.session_id === null) {
            return;
        }

        router.post(
            CbtMonitorController.unlock.url([exam.id, row.session_id]),
            {},
            { preserveScroll: true },
        );
    };

    const submitExtraTime = (event: FormEvent): void => {
        event.preventDefault();
        if (extraTimeTarget?.session_id === null || !extraTimeTarget) {
            return;
        }

        extraTimeForm.transform((d) => ({ minutes: Number(d.minutes) }));
        extraTimeForm.post(
            CbtMonitorController.extraTime.url([
                exam.id,
                extraTimeTarget.session_id!,
            ]),
            {
                preserveScroll: true,
                onSuccess: () => setExtraTimeTarget(null),
            },
        );
    };

    const confirmForceClose = (): void => {
        if (forceCloseTarget?.session_id === null || !forceCloseTarget) {
            return;
        }

        setActing(true);
        router.post(
            CbtMonitorController.forceClose.url([
                exam.id,
                forceCloseTarget.session_id!,
            ]),
            {},
            {
                preserveScroll: true,
                onFinish: () => setActing(false),
                onSuccess: () => setForceCloseTarget(null),
            },
        );
    };

    const classroomOptions = Array.from(
        new Set(data.students.map((s) => s.classroom)),
    ).sort((a, b) => a.localeCompare(b));

    const normalizedSearch = search.trim().toLowerCase();
    const filteredStudents = data.students
        .filter((row) => {
            if (statusFilter === 'locked' && row.status !== 'locked') {
                return false;
            }
            if (
                statusFilter === 'in_progress' &&
                row.status !== 'in_progress'
            ) {
                return false;
            }
            if (
                statusFilter === 'not_started' &&
                row.status !== 'not_started'
            ) {
                return false;
            }
            if (
                statusFilter === 'finished' &&
                row.status !== 'submitted' &&
                row.status !== 'auto_closed' &&
                row.status !== 'force_closed'
            ) {
                return false;
            }
            if (
                classroomFilter !== ALL_CLASSROOMS &&
                row.classroom !== classroomFilter
            ) {
                return false;
            }
            if (
                normalizedSearch !== '' &&
                !row.name.toLowerCase().includes(normalizedSearch) &&
                !row.nis.toLowerCase().includes(normalizedSearch)
            ) {
                return false;
            }

            return true;
        })
        .sort((a, b) => {
            const pA = statusPriority[a.status] ?? 9;
            const pB = statusPriority[b.status] ?? 9;
            if (pA !== pB) {
                return pA - pB;
            }

            return a.name.localeCompare(b.name);
        });

    const lastPage = Math.max(1, Math.ceil(filteredStudents.length / PER_PAGE));
    const currentPage = Math.min(page, lastPage);
    const pagedStudents = filteredStudents.slice(
        (currentPage - 1) * PER_PAGE,
        currentPage * PER_PAGE,
    );
    const from =
        filteredStudents.length === 0 ? 0 : (currentPage - 1) * PER_PAGE + 1;
    const to = Math.min(currentPage * PER_PAGE, filteredStudents.length);

    const columns: DataTableColumn<StudentMonitorRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <p className="font-medium">{row.name}</p>
                    <p className="font-mono text-xs text-muted-foreground tabular-nums">
                        {row.nis} · {row.classroom}
                    </p>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) => (
                <StatusBadge variant={statusVariant[row.status] ?? 'muted'}>
                    {row.status_label}
                </StatusBadge>
            ),
        },
        {
            key: 'progress',
            label: 'Progres',
            align: 'right',
            render: (row) => (
                <span className="tabular-nums">
                    {row.answered_count}/{data.total_questions}
                </span>
            ),
        },
        {
            key: 'violations',
            label: 'Pelanggaran',
            align: 'right',
            render: (row) => (
                <span className="tabular-nums">{row.violations_count}</span>
            ),
        },
        {
            key: 'device',
            label: 'Perangkat',
            align: 'center',
            render: (row) => row.device_type ?? '—',
        },
        {
            key: 'last_seen',
            label: 'Terakhir terlihat',
            render: (row) =>
                row.last_seen_at ? (
                    <DateText value={row.last_seen_at} mode="datetime" />
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        ...(canControl
            ? [
                  {
                      key: 'actions',
                      label: 'Aksi',
                      align: 'center' as const,
                      render: (row: StudentMonitorRow) =>
                          row.session_id !== null ? (
                              <div className="inline-flex items-center gap-1">
                                  {row.status === 'locked' && (
                                      <Tooltip>
                                          <TooltipTrigger asChild>
                                              <Button
                                                  type="button"
                                                  variant="ghost"
                                                  size="icon"
                                                  aria-label={`Buka kunci ${row.name}`}
                                                  onClick={() =>
                                                      handleUnlock(row)
                                                  }
                                              >
                                                  <LockOpen
                                                      className="size-4 text-primary"
                                                      strokeWidth={1.75}
                                                  />
                                              </Button>
                                          </TooltipTrigger>
                                          <TooltipContent>
                                              Buka kunci
                                          </TooltipContent>
                                      </Tooltip>
                                  )}
                                  <Tooltip>
                                      <TooltipTrigger asChild>
                                          <Button
                                              type="button"
                                              variant="ghost"
                                              size="icon"
                                              aria-label={`Tambah waktu ${row.name}`}
                                              onClick={() => {
                                                  extraTimeForm.setData(
                                                      'minutes',
                                                      '10',
                                                  );
                                                  setExtraTimeTarget(row);
                                              }}
                                          >
                                              <Clock
                                                  className="size-4"
                                                  strokeWidth={1.75}
                                              />
                                          </Button>
                                      </TooltipTrigger>
                                      <TooltipContent>
                                          Tambah waktu
                                      </TooltipContent>
                                  </Tooltip>
                                  {(row.status === 'in_progress' ||
                                      row.status === 'locked') && (
                                      <Tooltip>
                                          <TooltipTrigger asChild>
                                              <Button
                                                  type="button"
                                                  variant="ghost"
                                                  size="icon"
                                                  aria-label={`Paksa selesai ${row.name}`}
                                                  onClick={() =>
                                                      setForceCloseTarget(row)
                                                  }
                                              >
                                                  <OctagonX
                                                      className="size-4 text-destructive"
                                                      strokeWidth={1.75}
                                                  />
                                              </Button>
                                          </TooltipTrigger>
                                          <TooltipContent>
                                              Paksa selesai
                                          </TooltipContent>
                                      </Tooltip>
                                  )}
                              </div>
                          ) : (
                              <span className="text-muted-foreground">—</span>
                          ),
                  },
              ]
            : []),
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: AdminDashboardController.url() },
                { title: 'Daftar ujian', href: CbtExamController.index.url() },
                {
                    title: 'Monitor pengawas',
                    href: CbtMonitorController.index.url(exam.id),
                },
            ]}
        >
            <Head title={`Monitor — ${exam.title}`} />

            <div className="space-y-6">
                <PageHeader
                    title={`Monitor pengawas — ${exam.title}`}
                    description={`${exam.subject} · Pembaruan otomatis setiap 5 detik (${exam.status_label})`}
                />

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatTile
                        label="Belum mulai"
                        value={data.summary.not_started}
                        icon={Hourglass}
                        accent="amber"
                    />
                    <StatTile
                        label="Mengerjakan"
                        value={data.summary.in_progress}
                        icon={PenLine}
                        accent="blue"
                    />
                    <StatTile
                        label="Terkunci"
                        value={data.summary.locked}
                        icon={Lock}
                        accent="magenta"
                        tone={
                            data.summary.locked > 0
                                ? 'text-destructive'
                                : undefined
                        }
                    />
                    <StatTile
                        label="Selesai"
                        value={data.summary.finished}
                        icon={CircleCheck}
                        accent="teal"
                        tone="text-success"
                    />
                </div>

                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {(
                            [
                                ['all', 'Semua', data.students.length],
                                ['locked', 'Terkunci', data.summary.locked],
                                [
                                    'in_progress',
                                    'Mengerjakan',
                                    data.summary.in_progress,
                                ],
                                [
                                    'not_started',
                                    'Belum mulai',
                                    data.summary.not_started,
                                ],
                                ['finished', 'Selesai', data.summary.finished],
                            ] as const
                        ).map(([key, label, count]) => (
                            <Button
                                key={key}
                                type="button"
                                size="sm"
                                variant={
                                    statusFilter === key
                                        ? key === 'locked' && count > 0
                                            ? 'destructive'
                                            : 'default'
                                        : 'outline'
                                }
                                onClick={() => {
                                    setStatusFilter(key);
                                    setPage(1);
                                }}
                            >
                                {label} ({count})
                            </Button>
                        ))}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {classroomOptions.length > 1 && (
                            <Select
                                value={classroomFilter}
                                onValueChange={(value) => {
                                    setClassroomFilter(value);
                                    setPage(1);
                                }}
                            >
                                <SelectTrigger className="w-40">
                                    <SelectValue placeholder="Semua rombel" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={ALL_CLASSROOMS}>
                                        Semua rombel
                                    </SelectItem>
                                    {classroomOptions.map((room) => (
                                        <SelectItem key={room} value={room}>
                                            {room}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => {
                                setSearch(e.target.value);
                                setPage(1);
                            }}
                            placeholder="Cari nama atau NIS..."
                            aria-label="Cari nama atau NIS siswa"
                            className="w-56"
                        />
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    data={pagedStudents}
                    rowKey={(row) => row.student_id}
                    pagination={{
                        currentPage,
                        lastPage,
                        perPage: PER_PAGE,
                        total: filteredStudents.length,
                        from,
                        to,
                    }}
                    onPageChange={(nextPage) => setPage(nextPage)}
                    empty={{
                        title:
                            data.students.length === 0
                                ? 'Belum ada peserta terdaftar'
                                : 'Tidak ada peserta yang cocok',
                        description:
                            data.students.length === 0
                                ? 'Pastikan rombel peserta ujian memiliki siswa aktif pada tahun ajaran berjalan.'
                                : 'Ubah saringan status, rombel, atau kata kunci pencarian.',
                    }}
                />
            </div>

            <FormDialog
                open={extraTimeTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setExtraTimeTarget(null);
                    }
                }}
                title={`Tambah waktu — ${extraTimeTarget?.name ?? ''}`}
                processing={extraTimeForm.processing}
                submitLabel="Simpan tambahan"
                onSubmit={submitExtraTime}
            >
                <div className="space-y-1.5">
                    <Label htmlFor="extra-minutes">
                        Tambahan menit (1–120)
                    </Label>
                    <Input
                        id="extra-minutes"
                        type="number"
                        min={1}
                        max={120}
                        value={extraTimeForm.data.minutes}
                        onChange={(event) =>
                            extraTimeForm.setData('minutes', event.target.value)
                        }
                    />
                    <InputError message={extraTimeForm.errors.minutes} />
                </div>
            </FormDialog>

            <ConfirmDialog
                open={forceCloseTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setForceCloseTarget(null);
                    }
                }}
                title={`Paksa selesaikan ujian ${forceCloseTarget?.name ?? ''}?`}
                description="Sesi akan langsung ditutup dan jawaban yang sudah masuk dijadwalkan untuk dinilai."
                confirmLabel="Paksa selesai"
                variant="destructive"
                loading={acting}
                onConfirm={confirmForceClose}
            />
        </StaffLayout>
    );
}
