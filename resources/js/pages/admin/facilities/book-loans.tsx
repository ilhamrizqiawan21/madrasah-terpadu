import { Head, router, useForm } from '@inertiajs/react';
import { BookCheck, Plus } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import BookLoanController from '@/actions/App/Http/Controllers/Admin/BookLoanController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { DateInput } from '@/components/app/date-input';
import { DateText } from '@/components/app/date-text';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
import { ExportButtons } from '@/components/app/export-buttons';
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
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import { formatRupiah } from '@/lib/format';
import type { PaginatedResource } from '@/types';

type LoanRow = {
    id: number;
    unit: string;
    book_title: string;
    book_code: string;
    student_name: string;
    student_nis: string;
    borrowed_on: string;
    due_on: string;
    returned_on: string | null;
    status: string;
    fine_amount: number;
    notes: string | null;
};

type Option = { id: number; label: string };

type Props = {
    loans: PaginatedResource<LoanRow>;
    units: { id: number; code: string; name: string }[];
    books: (Option & { codes: string[] })[];
    students: Option[];
    today: string;
    finePerDay: number;
    defaultDue: string;
    filters: {
        unit_id: number | null;
        status: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

const lateDays = (due: string, returned: string): number =>
    Math.max(
        0,
        Math.round(
            (Date.parse(`${returned}T00:00:00`) -
                Date.parse(`${due}T00:00:00`)) /
                86_400_000,
        ),
    );

export default function BookLoansIndex({
    loans,
    units,
    books,
    students,
    today,
    finePerDay,
    defaultDue,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [borrowOpen, setBorrowOpen] = useState(false);
    const [returnTarget, setReturnTarget] = useState<LoanRow | null>(null);

    const borrowForm = useForm({
        book_id: books[0] ? String(books[0].id) : '',
        student_id: students[0] ? String(students[0].id) : '',
        borrowed_on: today,
        due_on: defaultDue,
        notes: '',
    });

    const returnForm = useForm({
        returned_on: today,
        fine_amount: '0',
    });

    const applyFilters = (next: {
        unit_id?: number | null;
        status?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextStatus =
            next.status !== undefined ? next.status : filters.status;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            BookLoanController.index.url(),
            {
                unit_id: nextUnit ?? undefined,
                status: nextStatus || undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const submitBorrow = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        borrowForm.post(BookLoanController.store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setBorrowOpen(false);
                borrowForm.reset('notes');
            },
        });
    };

    const [scan, setScan] = useState('');
    const [scanMessage, setScanMessage] = useState<string | null>(null);
    const applyScan = (): void => {
        const code = scan.trim().toUpperCase();
        if (code === '') {
            setScanMessage(null);
            return;
        }
        const found = books.find((b) => b.codes.includes(code));
        if (found) {
            borrowForm.setData('book_id', String(found.id));
            setScanMessage(`Terpilih: ${found.label}`);
        } else {
            setScanMessage(
                'Barcode tidak ditemukan atau stok buku sedang habis dipinjam.',
            );
        }
    };

    const submitReturn = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!returnTarget) {
            return;
        }

        returnForm.post(BookLoanController.returnBook.url(returnTarget.id), {
            preserveScroll: true,
            onSuccess: () => setReturnTarget(null),
        });
    };

    const columns: DataTableColumn<LoanRow>[] = [
        {
            key: 'book',
            label: 'Buku & Peminjam',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.book_title}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.book_code} · {row.student_name} ({row.student_nis})
                    </div>
                </div>
            ),
        },
        {
            key: 'dates',
            label: 'Pinjam / Jatuh Tempo',
            render: (row) => (
                <div className="text-sm tabular-nums">
                    <div>
                        Pinjam: <DateText value={row.borrowed_on} />
                    </div>
                    <div className="text-xs text-muted-foreground">
                        Tempo: <DateText value={row.due_on} />
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) =>
                row.status === 'returned' ? (
                    <StatusBadge variant="success">Dikembalikan</StatusBadge>
                ) : (
                    <StatusBadge variant="warning">Dipinjam</StatusBadge>
                ),
        },
        {
            key: 'fine',
            label: 'Denda',
            align: 'right',
            className: 'tabular-nums',
            render: (row) =>
                row.fine_amount > 0 ? (
                    <MoneyText amount={row.fine_amount} />
                ) : (
                    <span className="text-muted-foreground">—</span>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) =>
                row.status === 'borrowed' ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="soft"
                        onClick={() => {
                            returnForm.clearErrors();
                            returnForm.setData({
                                returned_on: today,
                                fine_amount: String(
                                    lateDays(row.due_on, today) * finePerDay,
                                ),
                            });
                            setReturnTarget(row);
                        }}
                    >
                        <BookCheck className="size-4" strokeWidth={1.75} />
                        Kembalikan
                    </Button>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        {row.returned_on && (
                            <DateText value={row.returned_on} />
                        )}
                    </span>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Peminjaman Buku',
                    href: BookLoanController.index.url(),
                },
            ]}
        >
            <Head title="Peminjaman Buku" />

            <div className="space-y-6">
                <PageHeader
                    title="Peminjaman Buku"
                    description={`Catat peminjaman dan pengembalian buku perpustakaan siswa. Denda keterlambatan ${formatRupiah(finePerDay)} per hari.`}
                    actions={
                        <>
                            <ExportButtons current />
                            {
                                <Button
                                    type="button"
                                    onClick={() => {
                                        borrowForm.clearErrors();
                                        setBorrowOpen(true);
                                    }}
                                >
                                    <Plus
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Catat Peminjaman
                                </Button>
                            }
                        </>
                    }
                />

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
                        value={filters.status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                status: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            <SelectItem value="borrowed">Dipinjam</SelectItem>
                            <SelectItem value="returned">
                                Dikembalikan
                            </SelectItem>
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
                            placeholder="Cari judul buku / siswa..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={loans.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: loans.meta.current_page,
                        lastPage: loans.meta.last_page,
                        perPage: loans.meta.per_page,
                        total: loans.meta.total,
                        from: loans.meta.from,
                        to: loans.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada peminjaman buku',
                        description:
                            'Catat peminjaman buku ketika siswa meminjam koleksi perpustakaan.',
                    }}
                />
            </div>

            <FormDialog
                open={borrowOpen}
                onOpenChange={setBorrowOpen}
                title="Catat Peminjaman Buku"
                submitLabel="Simpan peminjaman"
                onSubmit={submitBorrow}
                processing={borrowForm.processing}
            >
                <div className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="bl-scan">
                            Scan / ketik barcode buku
                        </Label>
                        <Input
                            id="bl-scan"
                            value={scan}
                            onChange={(e) => setScan(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    applyScan();
                                }
                            }}
                            onBlur={applyScan}
                            placeholder="Contoh: BK-FIQ-001"
                            autoComplete="off"
                        />
                        {scanMessage && (
                            <p className="text-xs text-muted-foreground">
                                {scanMessage}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="bl-book">Buku</Label>
                        <Select
                            value={borrowForm.data.book_id}
                            onValueChange={(value) =>
                                borrowForm.setData('book_id', value)
                            }
                        >
                            <SelectTrigger id="bl-book">
                                <SelectValue placeholder="Pilih buku" />
                            </SelectTrigger>
                            <SelectContent>
                                {books.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={borrowForm.errors.book_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bl-student">Siswa peminjam</Label>
                        <Select
                            value={borrowForm.data.student_id}
                            onValueChange={(value) =>
                                borrowForm.setData('student_id', value)
                            }
                        >
                            <SelectTrigger id="bl-student">
                                <SelectValue placeholder="Pilih siswa" />
                            </SelectTrigger>
                            <SelectContent>
                                {students.map((s) => (
                                    <SelectItem key={s.id} value={String(s.id)}>
                                        {s.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={borrowForm.errors.student_id} />
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="bl-borrowed">Tanggal pinjam</Label>
                            <DateInput
                                id="bl-borrowed"
                                value={borrowForm.data.borrowed_on}
                                onChange={(e) =>
                                    borrowForm.setData(
                                        'borrowed_on',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={borrowForm.errors.borrowed_on}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="bl-due">Jatuh tempo</Label>
                            <DateInput
                                id="bl-due"
                                value={borrowForm.data.due_on}
                                onChange={(e) =>
                                    borrowForm.setData('due_on', e.target.value)
                                }
                                required
                            />
                            <InputError message={borrowForm.errors.due_on} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bl-notes">Catatan (opsional)</Label>
                        <Input
                            id="bl-notes"
                            value={borrowForm.data.notes}
                            onChange={(e) =>
                                borrowForm.setData('notes', e.target.value)
                            }
                        />
                        <InputError message={borrowForm.errors.notes} />
                    </div>
                </div>
            </FormDialog>

            <FormDialog
                open={returnTarget !== null}
                onOpenChange={(open) => !open && setReturnTarget(null)}
                title={
                    returnTarget
                        ? `Pengembalian · ${returnTarget.book_title}`
                        : 'Pengembalian Buku'
                }
                submitLabel="Simpan pengembalian"
                onSubmit={submitReturn}
                processing={returnForm.processing}
            >
                <div className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="bl-returned">Tanggal kembali</Label>
                        <DateInput
                            id="bl-returned"
                            value={returnForm.data.returned_on}
                            onChange={(e) =>
                                returnForm.setData({
                                    returned_on: e.target.value,
                                    fine_amount: String(
                                        returnTarget
                                            ? lateDays(
                                                  returnTarget.due_on,
                                                  e.target.value,
                                              ) * finePerDay
                                            : 0,
                                    ),
                                })
                            }
                            required
                        />
                        <InputError message={returnForm.errors.returned_on} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="bl-fine">
                            Denda keterlambatan (Rp)
                        </Label>
                        <Input
                            id="bl-fine"
                            type="number"
                            min={0}
                            value={returnForm.data.fine_amount}
                            onChange={(e) =>
                                returnForm.setData(
                                    'fine_amount',
                                    e.target.value,
                                )
                            }
                        />
                        <p className="text-xs text-muted-foreground">
                            {returnTarget &&
                            lateDays(
                                returnTarget.due_on,
                                returnForm.data.returned_on,
                            ) > 0
                                ? `Terlambat ${lateDays(returnTarget.due_on, returnForm.data.returned_on)} hari × ${formatRupiah(finePerDay)}. Boleh diubah bila ada keringanan.`
                                : 'Tidak terlambat.'}
                        </p>
                        <InputError message={returnForm.errors.fine_amount} />
                    </div>
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

BookLoansIndex.layout = (page: ReactNode) => page;
