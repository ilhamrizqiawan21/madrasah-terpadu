import { Head, router } from '@inertiajs/react';
import { CreditCard, Printer, QrCode, ShieldOff, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import AttendanceCardController from '@/actions/App/Http/Controllers/Admin/AttendanceCardController';
import StudentCardController from '@/actions/App/Http/Controllers/Admin/StudentCardController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { PageHeader } from '@/components/app/page-header';
import { RfidRegisterDialog } from '@/components/app/rfid-register-dialog';
import type { RfidCardStatus } from '@/components/app/student-card-badges';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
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
    rfid_revoked_at: string | null;
    rfid_status: RfidCardStatus;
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
    const [loading, setLoading] = useState(false);
    const [bulkClassroomId, setBulkClassroomId] = useState(
        filters.classroom_id
            ? String(filters.classroom_id)
            : String(classrooms[0]?.id ?? ''),
    );
    const [registerTarget, setRegisterTarget] = useState<StudentCardRow | null>(
        null,
    );
    const [revokeTarget, setRevokeTarget] = useState<StudentCardRow | null>(
        null,
    );
    const [deleteTarget, setDeleteTarget] = useState<StudentCardRow | null>(
        null,
    );
    const [replaceTarget, setReplaceTarget] = useState<StudentCardRow | null>(
        null,
    );
    const [revoking, setRevoking] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [issuingId, setIssuingId] = useState<number | null>(null);

    const hasActiveFilters =
        filters.unit_id !== null ||
        filters.classroom_id !== null ||
        filters.card_status !== '' ||
        filters.search !== '';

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
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    const resetFilters = (): void => {
        setSearch('');
        applyFilters({
            unit_id: null,
            classroom_id: null,
            card_status: '',
            search: '',
            page: 1,
        });
    };

    const confirmRevoke = (): void => {
        if (!revokeTarget) {
            return;
        }

        router.delete(StudentCardController.revoke.url(revokeTarget.id), {
            data: { kind: 'rfid' },
            preserveScroll: true,
            onStart: () => setRevoking(true),
            onFinish: () => {
                setRevoking(false);
                setRevokeTarget(null);
            },
        });
    };

    const confirmDelete = (): void => {
        if (!deleteTarget) {
            return;
        }

        router.delete(StudentCardController.destroyRfid.url(deleteTarget.id), {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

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
            label: 'Status Kartu',
            align: 'center',
            render: (row) => (
                <StudentCardBadges
                    qrIssuedAt={row.qr_issued_at}
                    rfidIssuedAt={row.rfid_issued_at}
                    rfidRevokedAt={row.rfid_revoked_at}
                    rfidStatus={row.rfid_status}
                />
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (row) => (
                <div className="inline-flex items-center justify-center gap-1">
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                aria-label={
                                    row.rfid_status === 'active'
                                        ? `Ganti kartu RFID ${row.name}`
                                        : `Daftarkan kartu RFID ${row.name}`
                                }
                                onClick={() => setRegisterTarget(row)}
                            >
                                <CreditCard
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            {row.rfid_status === 'active'
                                ? 'Ganti kartu RFID'
                                : 'Daftarkan kartu RFID'}
                        </TooltipContent>
                    </Tooltip>

                    <form
                        method="POST"
                        action={StudentCardController.printSingle.url(row.id)}
                        target="_blank"
                    >
                        <input type="hidden" name="_token" value={csrfToken} />
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="submit"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Cetak kartu ${row.name}`}
                                >
                                    <Printer
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Cetak kartu (PDF)</TooltipContent>
                        </Tooltip>
                    </form>

                    {row.rfid_status === 'active' ? (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Cabut kartu RFID ${row.name}`}
                                    onClick={() => setRevokeTarget(row)}
                                >
                                    <ShieldOff
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                Cabut kartu (nonaktifkan)
                            </TooltipContent>
                        </Tooltip>
                    ) : (
                        <span aria-hidden="true" className="size-9" />
                    )}

                    {row.rfid_status !== 'none' ? (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Hapus kartu RFID ${row.name}`}
                                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                    onClick={() => setDeleteTarget(row)}
                                >
                                    <Trash2
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                Hapus kartu permanen
                            </TooltipContent>
                        </Tooltip>
                    ) : (
                        <span aria-hidden="true" className="size-9" />
                    )}

                    {row.qr_issued_at ? (
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    disabled={issuingId === row.id}
                                    aria-label={`Kartu QR hilang ${row.name}`}
                                    onClick={() => setReplaceTarget(row)}
                                >
                                    <QrCode
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                Kartu QR hilang (ganti QR)
                            </TooltipContent>
                        </Tooltip>
                    ) : (
                        <span aria-hidden="true" className="size-9" />
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Kartu Siswa',
                    href: AttendanceCardController.print.url(),
                },
            ]}
        >
            <Head title="Kartu Siswa" />

            <div className="space-y-6">
                <PageHeader
                    title="Kartu Siswa"
                    description="Daftarkan kartu RFID, cetak kartu siswa (PDF), nonaktifkan (cabut), atau hapus permanen data kartu."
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
                            <SelectTrigger
                                className="w-full sm:w-56"
                                aria-label="Pilih rombel untuk cetak massal"
                            >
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
                                page: 1,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-44"
                            aria-label="Filter unit"
                        >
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
                                page: 1,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-48"
                            aria-label="Filter rombel"
                        >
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

                    <Select
                        value={filters.card_status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                card_status: value === ALL_VALUE ? '' : value,
                                page: 1,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-full sm:w-48"
                            aria-label="Filter status kartu"
                        >
                            <SelectValue placeholder="Semua status kartu" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status kartu
                            </SelectItem>
                            <SelectItem value="rfid">RFID Aktif</SelectItem>
                            <SelectItem value="revoked">
                                RFID Dicabut
                            </SelectItem>
                            <SelectItem value="none">Belum ada RFID</SelectItem>
                            <SelectItem value="qr">Kartu QR</SelectItem>
                        </SelectContent>
                    </Select>

                    <form
                        className="flex w-full items-center gap-2 sm:w-auto sm:max-w-xs sm:min-w-64 sm:flex-1"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search, page: 1 });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama / NIS / NISN..."
                            aria-label="Cari nama, NIS, atau NISN siswa"
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={students.data}
                    loading={loading}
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
                    empty={
                        hasActiveFilters
                            ? {
                                  title: 'Tidak ada siswa yang cocok',
                                  description:
                                      'Ubah saringan unit, rombel, status kartu, atau kata kunci pencarian.',
                                  action: (
                                      <Button
                                          type="button"
                                          variant="outline"
                                          onClick={resetFilters}
                                      >
                                          Reset saringan
                                      </Button>
                                  ),
                              }
                            : {
                                  title: 'Belum ada data siswa aktif',
                                  description:
                                      'Tambahkan siswa aktif di Data Siswa untuk mulai mendaftarkan dan mencetak kartu.',
                              }
                    }
                />
            </div>

            <RfidRegisterDialog
                open={registerTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRegisterTarget(null);
                    }
                }}
                holderName={registerTarget?.name ?? ''}
                holderMeta={registerTarget ? `NIS ${registerTarget.nis}` : null}
                hasActiveRfid={registerTarget?.rfid_status === 'active'}
                submitUrl={
                    registerTarget
                        ? StudentCardController.registerRfid.url(
                              registerTarget.id,
                          )
                        : ''
                }
                descriptionSuffix="Kartu QR siswa tetap aktif."
            />

            <ConfirmDialog
                open={revokeTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRevokeTarget(null);
                    }
                }}
                title={
                    revokeTarget
                        ? `Cabut kartu RFID ${revokeTarget.name}?`
                        : 'Cabut kartu RFID?'
                }
                description="Kartu dinonaktifkan sehingga tidak bisa dipakai di gerbang maupun kantin. Kartu fisik tetap bisa didaftarkan ulang nanti; kartu QR siswa tetap aktif."
                confirmLabel="Cabut kartu"
                variant="destructive"
                loading={revoking}
                onConfirm={confirmRevoke}
            />

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleteTarget(null);
                    }
                }}
                title={
                    deleteTarget
                        ? `Hapus permanen kartu RFID ${deleteTarget.name}?`
                        : 'Hapus permanen kartu RFID?'
                }
                description="Data kartu RFID siswa ini akan dihapus permanen dan status kembali menjadi Belum ada. Riwayat presensi dan kartu QR tetap aman."
                confirmLabel="Hapus permanen"
                variant="destructive"
                loading={deleting}
                onConfirm={confirmDelete}
            />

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
