import { Head, router } from '@inertiajs/react';
import { Printer, QrCode } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import AttendanceCardController from '@/actions/App/Http/Controllers/Admin/AttendanceCardController';
import StudentCardController from '@/actions/App/Http/Controllers/Admin/StudentCardController';
import type { DataTableColumn } from '@/components/app/data-table';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { DataTable } from '@/components/app/data-table';
import { PageHeader } from '@/components/app/page-header';
import { StudentCardBadges } from '@/components/app/student-card-badges';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type StudentCardRow = {
    id: number;
    nis: string;
    nisn: string | null;
    name: string;
    unit_id: number;
    unit: string;
    classroom_name: string | null;
    qr_issued_at: string | null;
    rfid_issued_at: string | null;
};

type Props = {
    students: PaginatedResource<StudentCardRow>;
    units: { id: number; code: string; name: string }[];
    classrooms: { id: number; unit_id: number; name: string }[];
    filters: {
        unit_id: number | null;
        classroom_id: number | null;
        card_status: string;
        search: string;
    };
    csrfToken: string;
};

const ALL_VALUE = 'semua';

export default function StudentCardsIndex({
    students,
    units,
    classrooms,
    filters,
    csrfToken,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [bulkClassroomId, setBulkClassroomId] = useState(
        filters.classroom_id
            ? String(filters.classroom_id)
            : String(classrooms[0]?.id ?? ''),
    );
    const [issuingId, setIssuingId] = useState<number | null>(null);

    const applyFilters = (next: {
        unit_id?: number | null;
        classroom_id?: number | null;
        card_status?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextClass =
            next.classroom_id !== undefined
                ? next.classroom_id
                : filters.classroom_id;
        const nextStatus =
            next.card_status !== undefined
                ? next.card_status
                : filters.card_status;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            AttendanceCardController.print.url(),
            {
                unit_id: nextUnit ?? undefined,
                classroom_id: nextClass ?? undefined,
                card_status: nextStatus || undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const [replaceTarget, setReplaceTarget] = useState<StudentCardRow | null>(
        null,
    );

    // ADR-038: QR baru hanya bila kartu hilang; cetak ulang biasa memakai QR yang sama.
    const confirmReplace = (): void => {
        if (!replaceTarget) {
            return;
        }

        const student = replaceTarget;
        router.post(
            StudentCardController.issueQr.url(student.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setIssuingId(student.id),
                onFinish: () => {
                    setIssuingId(null);
                    setReplaceTarget(null);
                },
            },
        );
    };

    const columns: DataTableColumn<StudentCardRow>[] = [
        {
            key: 'student',
            label: 'Siswa',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.name}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        NIS {row.nis}
                        {row.nisn ? ` · NISN ${row.nisn}` : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'unit',
            label: 'Unit / Rombel',
            render: (row) => (
                <div className="text-sm">
                    <span className="font-medium">{row.unit}</span>
                    {row.classroom_name && (
                        <span className="text-muted-foreground">
                            {' '}
                            · {row.classroom_name}
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: 'card',
            label: 'Kartu Aktif',
            align: 'center',
            render: (row) => (
                <StudentCardBadges
                    qrIssuedAt={row.qr_issued_at}
                    rfidIssuedAt={row.rfid_issued_at}
                />
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <div className="flex items-center justify-end gap-2">
                    {row.qr_issued_at && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={issuingId === row.id}
                            onClick={() => setReplaceTarget(row)}
                        >
                            <QrCode className="size-4" strokeWidth={1.75} />
                            Kartu hilang
                        </Button>
                    )}
                    <form
                        method="POST"
                        action={StudentCardController.printSingle.url(row.id)}
                        target="_blank"
                    >
                        <input type="hidden" name="_token" value={csrfToken} />
                        <Button type="submit" size="sm" variant="soft">
                            <Printer className="size-4" strokeWidth={1.75} />
                            Cetak Kartu
                        </Button>
                    </form>
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Cetak Kartu Siswa',
                    href: AttendanceCardController.print.url(),
                },
            ]}
        >
            <Head title="Cetak Kartu Siswa" />

            <div className="space-y-6">
                <PageHeader
                    title="Cetak Kartu Siswa"
                    description="Cetak kartu pelajar/presensi per siswa atau satu rombel (PDF). Cetak ulang memakai QR yang sama, jadi kartu lama tetap berlaku. Pakai tombol Kartu hilang hanya bila kartu hilang atau rusak."
                />

                {classrooms.length > 0 && (
                    <form
                        method="POST"
                        action={StudentCardController.printClassroom.url()}
                        target="_blank"
                        className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-4"
                    >
                        <input type="hidden" name="_token" value={csrfToken} />
                        <input
                            type="hidden"
                            name="classroom_id"
                            value={bulkClassroomId}
                        />
                        <div className="text-sm font-medium">
                            Cetak massal per rombel:
                        </div>
                        <Select
                            value={bulkClassroomId}
                            onValueChange={setBulkClassroomId}
                        >
                            <SelectTrigger className="w-56">
                                <SelectValue placeholder="Pilih rombel" />
                            </SelectTrigger>
                            <SelectContent>
                                {classrooms.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button
                            type="submit"
                            variant="soft"
                            disabled={!bulkClassroomId}
                        >
                            <Printer className="size-4" strokeWidth={1.75} />
                            Cetak Kartu Rombel (PDF)
                        </Button>
                    </form>
                )}

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={
                            filters.unit_id
                                ? String(filters.unit_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                unit_id:
                                    value === ALL_VALUE ? null : Number(value),
                                classroom_id: null,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua unit
                            </SelectItem>
                            {units.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.code} — {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={
                            filters.classroom_id
                                ? String(filters.classroom_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                classroom_id:
                                    value === ALL_VALUE ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="Semua rombel" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua rombel
                            </SelectItem>
                            {classrooms.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <form
                        className="flex flex-1 items-center gap-2 sm:max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama / NIS / NISN..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={students.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: students.meta.current_page,
                        lastPage: students.meta.last_page,
                        perPage: students.meta.per_page,
                        total: students.meta.total,
                        from: students.meta.from,
                        to: students.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Tidak ada siswa yang cocok',
                        description:
                            'Ubah saringan unit, rombel, atau kata kunci pencarian.',
                    }}
                />
            </div>
            <ConfirmDialog
                open={replaceTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setReplaceTarget(null);
                    }
                }}
                title={
                    replaceTarget
                        ? `Ganti kartu QR ${replaceTarget.name}?`
                        : 'Ganti kartu QR?'
                }
                description="QR baru akan dibuat dan kartu QR lama langsung tidak berlaku. Setelah ini, cetak ulang kartunya. Kartu RFID (bila ada) tetap aktif."
                confirmLabel="Ganti kartu"
                variant="destructive"
                loading={issuingId !== null}
                onConfirm={confirmReplace}
            />
        </StaffLayout>
    );
}

StudentCardsIndex.layout = (page: ReactNode) => page;
