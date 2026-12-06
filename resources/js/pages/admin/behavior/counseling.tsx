import { Head, router, useForm } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    FilePlus2,
    FileText,
    Lock,
    Plus,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import CounselingController from '@/actions/App/Http/Controllers/Admin/CounselingController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { ExportButtons } from '@/components/app/export-buttons';
import { FilterSelect } from '@/components/app/filter-select';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import { StatTile } from '@/components/app/stat-tile';
import { StatusBadge } from '@/components/app/status-badge';
import { TimeInput } from '@/components/app/time-input';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { ArchiveDialog } from '@/components/behavior/archive-dialog';
import type { YearOption } from '@/components/behavior/year-filter';
import { ArchiveToggle, YearSelect } from '@/components/behavior/year-filter';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';
import type { PaginatedResource } from '@/types';
import { todayIso } from '@/lib/format';

type Option = { value: string; label: string };
type StudentOption = Option & { classroom_id: number };

type Session = {
    id: number;
    student_id: number;
    student_name: string;
    student_nis: string;
    classroom: string | null;
    session_date: string;
    kind: string;
    category: string;
    problem: string;
    action: string;
    follow_up: string | null;
    follow_up_on: string | null;
    status: 'open' | 'closed';
    counselor: string;
    archived_at: string | null;
    archived_by: string | null;
    archive_reason: string | null;
};

type Summons = {
    id: number;
    letter_number: string;
    student_name: string;
    student_nis: string;
    subject: string;
    meeting_at: string;
    place: string;
    issuer: string;
    pdf_url: string;
};

type Props = {
    tab: 'konseling' | 'surat';
    canManage: boolean;
    sessions: PaginatedResource<Session>;
    summons: Summons[];
    followups: { id: number; student_id: number; label: string }[];
    students: StudentOption[];
    classrooms: Option[];
    kinds: Option[];
    categories: Option[];
    filters: {
        search: string;
        classroom: number | null;
        category: string | null;
        status: string | null;
        year: number | null;
        arsip: boolean;
    };
    years: YearOption[];
    summary: {
        total: number;
        open: number;
        followups: number;
        summons: number;
    };
};

type SessionForm = {
    student_id: string;
    session_date: string;
    kind: string;
    category: string;
    problem: string;
    action: string;
    follow_up: string;
    follow_up_on: string;
    status: 'open' | 'closed';
};

const today = (): string => todayIso();

const selectClass =
    'h-9 w-full rounded-md border border-input bg-card px-3 text-sm shadow-xs';

function StudentPicker({
    students,
    classrooms,
    value,
    onChange,
}: {
    students: StudentOption[];
    classrooms: Option[];
    value: string;
    onChange: (v: string) => void;
}) {
    const [classroom, setClassroom] = useState('');
    const shown = useMemo(
        () =>
            classroom === ''
                ? students
                : students.filter((s) => String(s.classroom_id) === classroom),
        [students, classroom],
    );

    return (
        <div className="grid gap-2 sm:grid-cols-[10rem_1fr]">
            <select
                aria-label="Saring rombel"
                className={selectClass}
                value={classroom}
                onChange={(e) => setClassroom(e.target.value)}
            >
                <option value="">Semua rombel</option>
                {classrooms.map((c) => (
                    <option key={c.value} value={c.value}>
                        {c.label}
                    </option>
                ))}
            </select>
            <select
                id="student"
                className={selectClass}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Pilih siswa…</option>
                {shown.map((s) => (
                    <option key={s.value} value={s.value}>
                        {s.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

export default function Counseling(props: Props) {
    const { tab, canManage, sessions, summons, followups, filters, summary } =
        props;
    const [editing, setEditing] = useState<Session | 'new' | null>(null);
    const [summonsOpen, setSummonsOpen] = useState(false);
    const [search, setSearch] = useState(filters.search);
    const [archiving, setArchiving] = useState<Session | null>(null);

    const kindLabel = Object.fromEntries(
        props.kinds.map((k) => [k.value, k.label]),
    );
    const categoryLabel = Object.fromEntries(
        props.categories.map((k) => [k.value, k.label]),
    );

    const form = useForm<SessionForm>({
        student_id: '',
        session_date: today(),
        kind: 'individual',
        category: 'personal',
        problem: '',
        action: '',
        follow_up: '',
        follow_up_on: '',
        status: 'open',
    });

    const summonsForm = useForm({
        student_id: '',
        discipline_followup_id: '',
        subject: '',
        meeting_date: '',
        meeting_time: '09:00',
        place: 'Ruang Bimbingan Konseling',
        note: '',
    });

    const visit = (
        next: Record<string, string | number | boolean | null>,
    ): void => {
        const merged: Record<string, string | number | boolean | null> = {
            tab,
            ...filters,
            ...next,
        };
        const query = { ...merged, arsip: merged.arsip ? 1 : null };
        router.get(
            CounselingController.index.url(),
            Object.fromEntries(
                Object.entries(query).filter(
                    ([, v]) =>
                        v !== null && v !== undefined && String(v) !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openForm = (session: Session | 'new'): void => {
        form.clearErrors();
        if (session === 'new') {
            form.reset();
            form.setData('session_date', today());
        } else {
            form.setData({
                student_id: String(session.student_id),
                session_date: session.session_date,
                kind: session.kind,
                category: session.category,
                problem: session.problem,
                action: session.action,
                follow_up: session.follow_up ?? '',
                follow_up_on: session.follow_up_on ?? '',
                status: session.status,
            });
        }
        setEditing(session);
    };

    const submit = (e: FormEvent): void => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        };
        if (editing === 'new') {
            form.post(CounselingController.store.url(), options);
        } else if (editing) {
            form.put(CounselingController.update.url(editing.id), options);
        }
    };

    const submitSummons = (e: FormEvent): void => {
        e.preventDefault();
        summonsForm.post(CounselingController.storeSummons.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setSummonsOpen(false);
                summonsForm.reset();
            },
        });
    };

    const columns: DataTableColumn<Session>[] = [
        {
            key: 'session_date',
            label: 'Tanggal',
            render: (r) => <DateText value={r.session_date} />,
        },
        {
            key: 'student',
            label: 'Siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.student_name}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.classroom ?? '—'} · NIS {r.student_nis}
                    </div>
                </div>
            ),
        },
        {
            key: 'kind',
            label: 'Layanan',
            render: (r) => (
                <div>
                    <div>{kindLabel[r.kind] ?? r.kind}</div>
                    <div className="text-xs text-muted-foreground">
                        Bidang {categoryLabel[r.category] ?? r.category}
                    </div>
                </div>
            ),
        },
        {
            key: 'problem',
            label: 'Masalah & tindakan',
            render: (r) => (
                <div className="max-w-80 space-y-1 text-left text-sm">
                    <p className="line-clamp-2">{r.problem}</p>
                    {r.archived_at && (
                        <p className="text-xs text-muted-foreground">
                            Diarsipkan
                            {r.archived_by
                                ? ` oleh ${r.archived_by}`
                                : ''} ·{' '}
                            {r.archive_reason}
                        </p>
                    )}
                    <p className="line-clamp-2 text-xs text-muted-foreground">
                        Tindakan: {r.action}
                    </p>
                    {r.follow_up && (
                        <p className="line-clamp-1 text-xs text-muted-foreground">
                            Lanjut: {r.follow_up}
                            {r.follow_up_on && (
                                <>
                                    {' '}
                                    (<DateText value={r.follow_up_on} />)
                                </>
                            )}
                        </p>
                    )}
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (r) => (
                <StatusBadge
                    variant={r.status === 'open' ? 'warning' : 'success'}
                >
                    {r.status === 'open' ? 'Berlanjut' : 'Selesai'}
                </StatusBadge>
            ),
        },
        ...(canManage
            ? [
                  {
                      key: 'actions',
                      label: 'Aksi',
                      render: (r: Session) =>
                          r.archived_at ? (
                              <Button
                                  type="button"
                                  size="sm"
                                  variant="outline"
                                  onClick={() =>
                                      router.post(
                                          CounselingController.restore.url(
                                              r.id,
                                          ),
                                          {},
                                          { preserveScroll: true },
                                      )
                                  }
                              >
                                  <ArchiveRestore className="size-4" />
                                  Kembalikan
                              </Button>
                          ) : (
                              <RowActions
                                  itemName={r.student_name}
                                  onEdit={() => openForm(r)}
                              >
                                  <Button
                                      type="button"
                                      variant="ghost"
                                      size="icon"
                                      className="size-8"
                                      aria-label={`Arsipkan catatan ${r.student_name}`}
                                      title="Arsipkan"
                                      onClick={() => setArchiving(r)}
                                  >
                                      <Archive className="size-4 text-muted-foreground" />
                                  </Button>
                              </RowActions>
                          ),
                  },
              ]
            : []),
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Kesiswaan & Asrama', href: '#' },
                {
                    title: 'Catatan Konseling',
                    href: CounselingController.index.url(),
                },
            ]}
        >
            <Head title="Catatan Konseling" />
            <div className="space-y-6">
                <PageHeader
                    title="Catatan Konseling"
                    description="Jurnal layanan BK dan surat panggilan orang tua. Catatan bersifat rahasia: hanya BK, kepala, dan wali kelas (siswa rombelnya) yang dapat melihat."
                    actions={
                        <>
                            {tab === 'konseling' && <ExportButtons current />}
                            {canManage && (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={() => {
                                            summonsForm.clearErrors();
                                            setSummonsOpen(true);
                                        }}
                                    >
                                        <FilePlus2
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Surat panggilan
                                    </Button>
                                    <Button onClick={() => openForm('new')}>
                                        <Plus
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Catat konseling
                                    </Button>
                                </>
                            )}
                        </>
                    }
                />

                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <StatTile
                        label="Catatan tahun ini"
                        value={summary.total}
                        accent="teal"
                    />
                    <StatTile
                        label="Masih berlanjut"
                        value={summary.open}
                        accent="amber"
                    />
                    <StatTile
                        label="Tindak lanjut poin terbuka"
                        value={summary.followups}
                        hint="Dari ambang poin BK"
                        accent="magenta"
                    />
                    <StatTile
                        label="Surat panggilan"
                        value={summary.summons}
                        accent="blue"
                    />
                </div>

                <p className="flex items-center gap-2 text-xs text-muted-foreground">
                    <Lock className="size-3.5" strokeWidth={1.75} />
                    Rahasia. Jangan bagikan isi catatan kepada pihak yang tidak
                    berwenang.
                </p>

                <nav
                    aria-label="Bagian konseling"
                    className="flex gap-1 border-b border-border"
                >
                    {(
                        [
                            ['konseling', 'Catatan konseling'],
                            ['surat', 'Surat panggilan'],
                        ] as const
                    ).map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            aria-current={tab === key ? 'page' : undefined}
                            onClick={() => visit({ tab: key })}
                            className={cn(
                                '-mb-px min-h-11 border-b-2 px-3 text-sm',
                                tab === key
                                    ? 'border-primary font-semibold'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </nav>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        visit({ search: search.trim() });
                    }}
                    className="flex flex-wrap items-end gap-3"
                >
                    <Input
                        className="w-full sm:w-64"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari nama atau NIS siswa"
                        aria-label="Cari siswa"
                    />
                    {tab === 'konseling' && (
                        <>
                            <YearSelect
                                years={props.years}
                                value={filters.year}
                                onChange={(year) =>
                                    visit({ year, classroom: null })
                                }
                            />
                            <ArchiveToggle
                                archived={filters.arsip}
                                onChange={(arsip) => visit({ arsip })}
                            />
                            <FilterSelect
                                label="Rombel"
                                all="Semua rombel"
                                value={
                                    filters.classroom
                                        ? String(filters.classroom)
                                        : ''
                                }
                                options={props.classrooms}
                                onChange={(v) =>
                                    visit({ classroom: v || null })
                                }
                            />
                            <FilterSelect
                                label="Bidang"
                                all="Semua bidang"
                                value={filters.category ?? ''}
                                options={props.categories}
                                onChange={(v) => visit({ category: v || null })}
                            />
                            <FilterSelect
                                label="Status"
                                all="Semua status"
                                value={filters.status ?? ''}
                                options={[
                                    { value: 'open', label: 'Berlanjut' },
                                    { value: 'closed', label: 'Selesai' },
                                ]}
                                onChange={(v) => visit({ status: v || null })}
                            />
                        </>
                    )}
                    <Button type="submit" variant="outline">
                        Cari
                    </Button>
                </form>

                {tab === 'konseling' ? (
                    <DataTable
                        columns={columns}
                        data={sessions.data}
                        rowKey={(r) => r.id}
                        pagination={{
                            currentPage: sessions.meta.current_page,
                            lastPage: sessions.meta.last_page,
                            perPage: sessions.meta.per_page,
                            total: sessions.meta.total,
                            from: sessions.meta.from,
                            to: sessions.meta.to,
                        }}
                        onPageChange={(page) => visit({ page })}
                        empty={{
                            title: 'Belum ada catatan konseling',
                            description:
                                'Catat setiap layanan konseling individu, kelompok, pertemuan orang tua, atau kunjungan rumah.',
                        }}
                    />
                ) : (
                    <DataTable
                        columns={[
                            {
                                key: 'letter_number',
                                label: 'Nomor surat',
                                render: (s: Summons) => (
                                    <span className="font-mono text-xs">
                                        {s.letter_number}
                                    </span>
                                ),
                            },
                            {
                                key: 'student',
                                label: 'Siswa',
                                render: (s: Summons) => (
                                    <div>
                                        <div className="font-medium">
                                            {s.student_name}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            NIS {s.student_nis}
                                        </div>
                                    </div>
                                ),
                            },
                            {
                                key: 'subject',
                                label: 'Perihal',
                                render: (s: Summons) => s.subject,
                            },
                            {
                                key: 'meeting_at',
                                label: 'Jadwal pertemuan',
                                render: (s: Summons) => (
                                    <div>
                                        <DateText
                                            value={s.meeting_at}
                                            mode="datetime"
                                        />
                                        <div className="text-xs text-muted-foreground">
                                            {s.place}
                                        </div>
                                    </div>
                                ),
                            },
                            {
                                key: 'actions',
                                label: 'Aksi',
                                render: (s: Summons) => (
                                    <Button size="sm" variant="outline" asChild>
                                        <a
                                            href={s.pdf_url}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <FileText
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                            Cetak
                                        </a>
                                    </Button>
                                ),
                            },
                        ]}
                        data={summons}
                        rowKey={(s) => s.id}
                        empty={{
                            title: 'Belum ada surat panggilan',
                            description:
                                'Surat panggilan orang tua dibuat dari tombol Surat panggilan di atas.',
                        }}
                    />
                )}
            </div>

            <FormDialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    editing === 'new'
                        ? 'Catat konseling'
                        : 'Ubah catatan konseling'
                }
                onSubmit={submit}
                processing={form.processing}
                contentClassName="sm:max-w-2xl"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="student">Siswa</Label>
                        <StudentPicker
                            students={props.students}
                            classrooms={props.classrooms}
                            value={form.data.student_id}
                            onChange={(v) => form.setData('student_id', v)}
                        />
                        <InputError message={form.errors.student_id} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="session_date">Tanggal</Label>
                        <DateInput
                            id="session_date"
                            value={form.data.session_date}
                            onChange={(e) =>
                                form.setData('session_date', e.target.value)
                            }
                        />
                        <InputError message={form.errors.session_date} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="status">Status</Label>
                        <select
                            id="status"
                            className={selectClass}
                            value={form.data.status}
                            onChange={(e) =>
                                form.setData(
                                    'status',
                                    e.target.value as 'open' | 'closed',
                                )
                            }
                        >
                            <option value="open">Berlanjut</option>
                            <option value="closed">Selesai</option>
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="kind">Jenis layanan</Label>
                        <select
                            id="kind"
                            className={selectClass}
                            value={form.data.kind}
                            onChange={(e) =>
                                form.setData('kind', e.target.value)
                            }
                        >
                            {props.kinds.map((k) => (
                                <option key={k.value} value={k.value}>
                                    {k.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="category">Bidang</Label>
                        <select
                            id="category"
                            className={selectClass}
                            value={form.data.category}
                            onChange={(e) =>
                                form.setData('category', e.target.value)
                            }
                        >
                            {props.categories.map((k) => (
                                <option key={k.value} value={k.value}>
                                    {k.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="problem">Masalah / topik</Label>
                        <Textarea
                            id="problem"
                            rows={3}
                            value={form.data.problem}
                            onChange={(e) =>
                                form.setData('problem', e.target.value)
                            }
                        />
                        <InputError message={form.errors.problem} />
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="action">
                            Tindakan / hasil konseling
                        </Label>
                        <Textarea
                            id="action"
                            rows={3}
                            value={form.data.action}
                            onChange={(e) =>
                                form.setData('action', e.target.value)
                            }
                        />
                        <InputError message={form.errors.action} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="follow_up">Rencana tindak lanjut</Label>
                        <Input
                            id="follow_up"
                            value={form.data.follow_up}
                            onChange={(e) =>
                                form.setData('follow_up', e.target.value)
                            }
                        />
                        <InputError message={form.errors.follow_up} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="follow_up_on">
                            Tanggal tindak lanjut
                        </Label>
                        <DateInput
                            id="follow_up_on"
                            value={form.data.follow_up_on}
                            onChange={(e) =>
                                form.setData('follow_up_on', e.target.value)
                            }
                        />
                        <InputError message={form.errors.follow_up_on} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={summonsOpen}
                onOpenChange={setSummonsOpen}
                title="Surat panggilan orang tua"
                description="Nomor surat dibuat otomatis. Surat bisa dicetak dari tab Surat panggilan."
                onSubmit={submitSummons}
                submitLabel="Buat surat"
                processing={summonsForm.processing}
                contentClassName="sm:max-w-2xl"
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    {followups.length > 0 && (
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="followup">
                                Dari tindak lanjut poin (opsional)
                            </Label>
                            <select
                                id="followup"
                                className={selectClass}
                                value={summonsForm.data.discipline_followup_id}
                                onChange={(e) => {
                                    const f = followups.find(
                                        (x) => String(x.id) === e.target.value,
                                    );
                                    summonsForm.setData((d) => ({
                                        ...d,
                                        discipline_followup_id: e.target.value,
                                        student_id: f
                                            ? String(f.student_id)
                                            : d.student_id,
                                        subject:
                                            f && d.subject === ''
                                                ? 'Pembinaan kedisiplinan siswa'
                                                : d.subject,
                                    }));
                                }}
                            >
                                <option value="">
                                    Tanpa tindak lanjut poin
                                </option>
                                {followups.map((f) => (
                                    <option key={f.id} value={f.id}>
                                        {f.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="student">Siswa</Label>
                        <StudentPicker
                            students={props.students}
                            classrooms={props.classrooms}
                            value={summonsForm.data.student_id}
                            onChange={(v) =>
                                summonsForm.setData('student_id', v)
                            }
                        />
                        <InputError message={summonsForm.errors.student_id} />
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="subject">Perihal / keperluan</Label>
                        <Input
                            id="subject"
                            value={summonsForm.data.subject}
                            onChange={(e) =>
                                summonsForm.setData('subject', e.target.value)
                            }
                            placeholder="Mis. pembinaan kedisiplinan siswa"
                        />
                        <InputError message={summonsForm.errors.subject} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="meeting_date">Tanggal pertemuan</Label>
                        <DateInput
                            id="meeting_date"
                            value={summonsForm.data.meeting_date}
                            onChange={(e) =>
                                summonsForm.setData(
                                    'meeting_date',
                                    e.target.value,
                                )
                            }
                        />
                        <InputError message={summonsForm.errors.meeting_date} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="meeting_time">Jam</Label>
                        <TimeInput
                            id="meeting_time"
                            value={summonsForm.data.meeting_time}
                            onChange={(v) =>
                                summonsForm.setData('meeting_time', v)
                            }
                        />
                        <InputError message={summonsForm.errors.meeting_time} />
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="place">Tempat</Label>
                        <Input
                            id="place"
                            value={summonsForm.data.place}
                            onChange={(e) =>
                                summonsForm.setData('place', e.target.value)
                            }
                        />
                        <InputError message={summonsForm.errors.place} />
                    </div>
                    <div className="grid gap-1.5 sm:col-span-2">
                        <Label htmlFor="note">Catatan (opsional)</Label>
                        <Input
                            id="note"
                            value={summonsForm.data.note}
                            onChange={(e) =>
                                summonsForm.setData('note', e.target.value)
                            }
                        />
                    </div>
                </div>
            </FormDialog>
            <ArchiveDialog
                url={
                    archiving
                        ? CounselingController.destroy.url(archiving.id)
                        : null
                }
                title="Arsipkan catatan konseling?"
                description={`Catatan untuk ${archiving?.student_name ?? ''} dipindah ke Arsip. Isinya tetap tersimpan dan bisa dikembalikan.`}
                onClose={() => setArchiving(null)}
            />
        </StaffLayout>
    );
}
