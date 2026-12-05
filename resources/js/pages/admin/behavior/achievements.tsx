import { Head, router, useForm } from '@inertiajs/react';
import { Archive, FileImage, Plus, Trophy } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useMemo, useState } from 'react';
import AchievementController from '@/actions/App/Http/Controllers/Admin/AchievementController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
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
import { Textarea } from '@/components/ui/textarea';
import { ArchiveDialog } from '@/components/behavior/archive-dialog';
import type { YearOption } from '@/components/behavior/year-filter';
import { ArchiveToggle, YearSelect } from '@/components/behavior/year-filter';
import StaffLayout from '@/layouts/staff-layout';

type Achievement = {
    id: number;
    student_name: string;
    student_nis: string;
    title: string;
    level_label: string;
    rank_label: string;
    organizer: string | null;
    achieved_on: string;
    points: number | null;
    certificate_url: string | null;
    archived_at: string | null;
    archived_by: string | null;
    archive_reason: string | null;
};

type Option = { value: string; label: string };

type Props = {
    achievements: {
        data: Achievement[];
        meta: { current_page: number; last_page: number; total: number };
    };
    classrooms: { id: number; label: string }[];
    students: {
        student_id: number;
        classroom_id: number;
        name: string;
        nis: string;
    }[];
    levels: Option[];
    ranks: Option[];
    pointMatrix: Record<string, number>;
    filters: {
        search: string;
        level: string;
        year: number | null;
        arsip: boolean;
    };
    years: YearOption[];
    canManage: boolean;
};

const ALL = '__all';

export default function Achievements({
    achievements,
    classrooms,
    students,
    levels,
    ranks,
    pointMatrix,
    filters,
    years,
    canManage,
}: Props) {
    const [open, setOpen] = useState(false);
    const [classroomId, setClassroomId] = useState('');
    const [search, setSearch] = useState(filters.search);
    const [deleting, setDeleting] = useState<Achievement | null>(null);

    const form = useForm<{
        student_id: string;
        title: string;
        level: string;
        rank: string;
        organizer: string;
        achieved_on: string;
        note: string;
        certificate: File | null;
    }>({
        student_id: '',
        title: '',
        level: levels[0]?.value ?? 'SKL',
        rank: ranks[0]?.value ?? '1',
        organizer: '',
        achieved_on: '',
        note: '',
        certificate: null,
    });

    const classStudents = useMemo(
        () => students.filter((s) => String(s.classroom_id) === classroomId),
        [students, classroomId],
    );
    const previewPoints =
        pointMatrix[`PRS-${form.data.level}-${form.data.rank}`] ?? null;

    function visit(next: Partial<Props['filters']>, page = 1) {
        const merged = { ...filters, ...next };
        router.get(
            AchievementController.index.url({
                query: {
                    search: merged.search || undefined,
                    level: merged.level || undefined,
                    year: merged.year ?? undefined,
                    arsip: merged.arsip ? 1 : undefined,
                    page: page > 1 ? page : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    }

    function submit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        form.post(AchievementController.store.url(), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
                setClassroomId('');
            },
        });
    }

    const columns: DataTableColumn<Achievement>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (r) => (
                <div className="text-left">
                    <p className="font-medium">{r.student_name}</p>
                    <p className="text-xs text-muted-foreground">
                        {r.student_nis}
                    </p>
                </div>
            ),
        },
        {
            key: 'title',
            label: 'Prestasi',
            render: (r) => (
                <div className="text-left">
                    <p>{r.title}</p>
                    {r.organizer && (
                        <p className="text-xs text-muted-foreground">
                            {r.organizer}
                        </p>
                    )}
                    {r.archived_at && (
                        <p className="mt-1 text-xs text-muted-foreground">
                            Diarsipkan{' '}
                            {r.archived_by ? `oleh ${r.archived_by} ` : ''}·{' '}
                            {r.archive_reason}
                        </p>
                    )}
                </div>
            ),
        },
        {
            key: 'level',
            label: 'Tingkat',
            render: (r) => (
                <div>
                    <p>{r.rank_label}</p>
                    <p className="text-xs text-muted-foreground">
                        {r.level_label}
                    </p>
                </div>
            ),
        },
        {
            key: 'date',
            label: 'Tanggal',
            render: (r) => <DateText value={r.achieved_on} />,
        },
        {
            key: 'points',
            label: 'Poin',
            align: 'right',
            render: (r) =>
                r.points !== null ? (
                    <StatusBadge variant="success">+{r.points}</StatusBadge>
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            render: (r) => (
                <div className="flex justify-center gap-1">
                    {r.certificate_url && (
                        <Button asChild variant="ghost" size="sm">
                            <a
                                href={r.certificate_url}
                                target="_blank"
                                rel="noreferrer"
                                aria-label="Lihat sertifikat"
                            >
                                <FileImage className="size-4" />
                            </a>
                        </Button>
                    )}
                    {canManage && !r.archived_at && (
                        <Button
                            variant="ghost"
                            size="sm"
                            aria-label={`Arsipkan prestasi ${r.title}`}
                            title="Arsipkan"
                            onClick={() => setDeleting(r)}
                        >
                            <Archive className="size-4 text-muted-foreground" />
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <>
            <Head title="Prestasi Siswa" />
            <div className="space-y-6">
                <PageHeader
                    title="Prestasi siswa"
                    description="Setiap prestasi otomatis menambah poin prestasi siswa sesuai tingkat dan peringkatnya. Besaran poin diatur di Aturan Poin (kode PRS-…)."
                    icon={Trophy}
                    actions={
                        canManage ? (
                            <Button onClick={() => setOpen(true)}>
                                <Plus className="mr-2 size-4" />
                                Catat prestasi
                            </Button>
                        ) : undefined
                    }
                />

                <div className="flex flex-wrap items-center gap-3">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            visit({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari siswa atau prestasi…"
                            className="w-[260px]"
                            aria-label="Cari"
                        />
                    </form>
                    <Select
                        value={filters.level || ALL}
                        onValueChange={(v) =>
                            visit({ level: v === ALL ? '' : v })
                        }
                    >
                        <SelectTrigger
                            className="w-[180px]"
                            aria-label="Filter tingkat"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua tingkat</SelectItem>
                            {levels.map((l) => (
                                <SelectItem key={l.value} value={l.value}>
                                    {l.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <YearSelect
                        years={years}
                        value={filters.year}
                        onChange={(year) => visit({ year })}
                    />
                    <ArchiveToggle
                        archived={filters.arsip}
                        onChange={(arsip) => visit({ arsip })}
                    />
                </div>

                <DataTable
                    columns={columns}
                    data={achievements.data}
                    rowKey={(r) => r.id}
                    pagination={{
                        currentPage: achievements.meta.current_page,
                        lastPage: achievements.meta.last_page,
                        perPage: 20,
                        total: achievements.meta.total,
                        from: null,
                        to: null,
                    }}
                    onPageChange={(page) => visit({}, page)}
                    empty={
                        filters.arsip
                            ? {
                                  title: 'Arsip kosong',
                                  description:
                                      'Belum ada prestasi yang diarsipkan pada tahun ajaran ini.',
                              }
                            : {
                                  title: 'Belum ada prestasi',
                                  description:
                                      'Catat prestasi lomba atau kejuaraan siswa agar poinnya masuk ke buku saku.',
                              }
                    }
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Catat prestasi siswa"
                description="Poin prestasi masuk otomatis ke buku saku siswa dan terlihat oleh orang tua."
                submitLabel="Simpan prestasi"
                onSubmit={submit}
                processing={form.processing}
                contentClassName="sm:max-w-2xl"
            >
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Field label="Kelas" id="ach-class">
                        <Select
                            value={classroomId}
                            onValueChange={(v) => {
                                setClassroomId(v);
                                form.setData('student_id', '');
                            }}
                        >
                            <SelectTrigger id="ach-class" className="w-full">
                                <SelectValue placeholder="Pilih kelas" />
                            </SelectTrigger>
                            <SelectContent>
                                {classrooms.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field
                        label="Siswa"
                        id="ach-student"
                        error={form.errors.student_id}
                    >
                        <Select
                            value={form.data.student_id}
                            onValueChange={(v) => form.setData('student_id', v)}
                            disabled={classroomId === ''}
                        >
                            <SelectTrigger id="ach-student" className="w-full">
                                <SelectValue placeholder="Pilih siswa" />
                            </SelectTrigger>
                            <SelectContent>
                                {classStudents.map((s) => (
                                    <SelectItem
                                        key={s.student_id}
                                        value={String(s.student_id)}
                                    >
                                        {s.name} · {s.nis}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <div className="sm:col-span-2">
                        <Field
                            label="Nama prestasi / lomba"
                            id="ach-title"
                            error={form.errors.title}
                        >
                            <Input
                                id="ach-title"
                                maxLength={200}
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData('title', e.target.value)
                                }
                                placeholder="mis. Lomba Tahfidz Juz 30"
                            />
                        </Field>
                    </div>
                    <Field
                        label="Tingkat"
                        id="ach-level"
                        error={form.errors.level}
                    >
                        <Select
                            value={form.data.level}
                            onValueChange={(v) => form.setData('level', v)}
                        >
                            <SelectTrigger id="ach-level" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {levels.map((l) => (
                                    <SelectItem key={l.value} value={l.value}>
                                        {l.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field
                        label="Peringkat"
                        id="ach-rank"
                        error={form.errors.rank}
                    >
                        <Select
                            value={form.data.rank}
                            onValueChange={(v) => form.setData('rank', v)}
                        >
                            <SelectTrigger id="ach-rank" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {ranks.map((r) => (
                                    <SelectItem key={r.value} value={r.value}>
                                        {r.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field
                        label="Penyelenggara"
                        id="ach-org"
                        error={form.errors.organizer}
                    >
                        <Input
                            id="ach-org"
                            maxLength={150}
                            value={form.data.organizer}
                            onChange={(e) =>
                                form.setData('organizer', e.target.value)
                            }
                            placeholder="opsional"
                        />
                    </Field>
                    <Field
                        label="Tanggal"
                        id="ach-date"
                        error={form.errors.achieved_on}
                    >
                        <DateInput
                            id="ach-date"
                            value={form.data.achieved_on}
                            onChange={(e) =>
                                form.setData('achieved_on', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Foto sertifikat (opsional, maks 4 MB)"
                        id="ach-cert"
                        error={form.errors.certificate}
                    >
                        <Input
                            id="ach-cert"
                            type="file"
                            accept="image/*"
                            onChange={(e) =>
                                form.setData(
                                    'certificate',
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Catatan"
                        id="ach-note"
                        error={form.errors.note}
                    >
                        <Textarea
                            id="ach-note"
                            rows={2}
                            value={form.data.note}
                            onChange={(e) =>
                                form.setData('note', e.target.value)
                            }
                        />
                    </Field>
                    <p className="rounded-md border border-success/30 bg-success/10 p-3 text-sm text-success sm:col-span-2">
                        {previewPoints !== null
                            ? `Siswa akan mendapat +${previewPoints} poin prestasi.`
                            : 'Aturan poin untuk kombinasi ini nonaktif, prestasi tersimpan tanpa poin.'}
                    </p>
                </div>
            </FormDialog>

            <ArchiveDialog
                url={
                    deleting
                        ? AchievementController.destroy.url(deleting.id)
                        : null
                }
                title="Arsipkan prestasi?"
                description={`Poin prestasi "${deleting?.title ?? ''}" dibatalkan dari buku saku siswa. Datanya tetap tersimpan dan bisa dilihat di Arsip.`}
                onClose={() => setDeleting(null)}
            />
        </>
    );
}

function Field({
    label,
    id,
    error,
    children,
}: {
    label: string;
    id: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

Achievements.layout = (page: ReactNode) => (
    <StaffLayout
        breadcrumbs={[
            { title: 'Kesiswaan & Asrama', href: '#' },
            {
                title: 'Prestasi siswa',
                href: AchievementController.index.url(),
            },
        ]}
    >
        {page}
    </StaffLayout>
);
