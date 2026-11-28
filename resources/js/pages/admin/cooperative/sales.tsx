import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    FileText,
    PackagePlus,
    Search,
    ShoppingBag,
    Wallet as WalletIcon,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useMemo, useRef, useState } from 'react';
import CooperativeController from '@/actions/App/Http/Controllers/Admin/CooperativeController';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { MoneyText } from '@/components/app/money-text';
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
import { formatDateTime, formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { PaginatedResource } from '@/types';

type Option = { value: string; label: string };

type SaleRow = {
    id: number;
    sold_at: string;
    nis: string;
    student_name: string;
    classroom: string;
    unit_code: string;
    item: string;
    qty: number;
    total: number;
    payment_method: 'wallet' | 'invoice';
    payment_label: string;
    invoice_id: number | null;
    seller: string;
    cancelled: boolean;
    cancel_reason: string | null;
};

type StudentPick = {
    id: number;
    nis: string;
    name: string;
    unit_id: number;
    classroom_id: number | null;
    classroom: string | null;
    balance: number | null;
};

type ProductPick = {
    id: number;
    unit_id: number;
    label: string;
    price: number;
    stock: number;
};

type Props = {
    rows: PaginatedResource<SaleRow>;
    filters: { search: string };
    unitOptions: Option[];
    classroomOptions: (Option & { unit_id: number })[];
    students: StudentPick[];
    products: ProductPick[];
    walletEnabled: boolean;
};

const ALL = 'all';

export default function CooperativeSales({
    rows,
    filters,
    classroomOptions,
    students,
    products,
    walletEnabled,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const timer = useRef<number | undefined>(undefined);
    const [open, setOpen] = useState(false);
    const [pickClass, setPickClass] = useState(ALL);
    const [pickSearch, setPickSearch] = useState('');
    const [cancelling, setCancelling] = useState<SaleRow | null>(null);

    const form = useForm({
        student_id: '',
        cooperative_product_id: '',
        qty: '1',
        payment_method: walletEnabled ? 'wallet' : 'invoice',
    });
    const cancelForm = useForm({ reason: '' });

    const visit = (page: number, term = search) =>
        router.get(
            CooperativeController.sales.url({
                query: {
                    search: term.trim() || undefined,
                    page: page > 1 ? page : undefined,
                },
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const pickList = useMemo(() => {
        const term = pickSearch.trim().toLowerCase();

        return students
            .filter(
                (s) =>
                    pickClass === ALL || String(s.classroom_id) === pickClass,
            )
            .filter(
                (s) =>
                    term === '' ||
                    s.name.toLowerCase().includes(term) ||
                    s.nis.toLowerCase().includes(term),
            )
            .slice(0, 40);
    }, [students, pickClass, pickSearch]);

    const picked =
        students.find((s) => String(s.id) === form.data.student_id) ?? null;
    const productList = picked
        ? products.filter((p) => p.unit_id === picked.unit_id)
        : [];
    const product =
        productList.find(
            (p) => String(p.id) === form.data.cooperative_product_id,
        ) ?? null;
    const qty = Math.max(0, Number.parseInt(form.data.qty || '0', 10) || 0);
    const total = product ? product.price * qty : 0;
    const shortBalance =
        form.data.payment_method === 'wallet' &&
        picked !== null &&
        total > (picked.balance ?? 0);

    const openForm = () => {
        form.clearErrors();
        form.setData({
            student_id: '',
            cooperative_product_id: '',
            qty: '1',
            payment_method: walletEnabled ? 'wallet' : 'invoice',
        });
        setPickSearch('');
        setPickClass(ALL);
        setOpen(true);
    };

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(CooperativeController.storeSale.url(), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    const submitCancel = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!cancelling) {
            return;
        }
        cancelForm.post(CooperativeController.cancelSale.url(cancelling.id), {
            preserveScroll: true,
            onSuccess: () => setCancelling(null),
        });
    };

    const columns: DataTableColumn<SaleRow>[] = [
        {
            key: 'sold_at',
            label: 'Waktu',
            render: (r) => (
                <span className="text-xs whitespace-nowrap tabular-nums">
                    {formatDateTime(r.sold_at)}
                </span>
            ),
        },
        {
            key: 'student',
            label: 'Siswa',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.student_name}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.nis} · {r.classroom} · {r.unit_code}
                    </div>
                </div>
            ),
        },
        {
            key: 'item',
            label: 'Barang & ukuran',
            render: (r) => (
                <span className={cn(r.cancelled && 'line-through')}>
                    {r.item}
                </span>
            ),
        },
        {
            key: 'qty',
            label: 'Qty',
            align: 'center',
            render: (r) => r.qty,
        },
        {
            key: 'total',
            label: 'Total bayar',
            align: 'right',
            render: (r) => <MoneyText amount={r.total} />,
        },
        {
            key: 'method',
            label: 'Metode bayar',
            render: (r) =>
                r.cancelled ? (
                    <StatusBadge variant="muted">
                        Dibatalkan
                        {r.cancel_reason ? `: ${r.cancel_reason}` : ''}
                    </StatusBadge>
                ) : (
                    <StatusBadge
                        variant={
                            r.payment_method === 'wallet'
                                ? 'success'
                                : 'attention'
                        }
                    >
                        {r.payment_label}
                    </StatusBadge>
                ),
        },
        {
            key: 'seller',
            label: 'Petugas',
            className: 'hidden @5xl:table-cell',
            render: (r) => r.seller,
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (r) => (
                <div className="flex flex-wrap justify-center gap-2">
                    {r.invoice_id !== null && (
                        <Button asChild size="sm" variant="outline">
                            <Link
                                href={InvoiceController.show.url(r.invoice_id)}
                            >
                                <FileText
                                    className="size-4"
                                    strokeWidth={1.75}
                                />
                                Tagihan
                            </Link>
                        </Button>
                    )}
                    {!r.cancelled && (
                        <Button
                            size="sm"
                            variant="outline"
                            className="text-destructive"
                            onClick={() => {
                                cancelForm.reset();
                                cancelForm.clearErrors();
                                setCancelling(r);
                            }}
                        >
                            Batalkan
                        </Button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Fasilitas', href: '#' },
                {
                    title: 'Penjualan Koperasi',
                    href: CooperativeController.sales.url(),
                },
            ]}
        >
            <Head title="Penjualan Koperasi" />

            <div className="@container space-y-4">
                <PageHeader
                    icon={ShoppingBag}
                    title="Penjualan Koperasi"
                    description="Pengambilan seragam, atribut, buku, dan ATK oleh siswa. Bayar dengan potong saldo dompet atau jadikan tagihan baru yang dibayar di Kasir Sekolah."
                    actions={
                        <Button type="button" onClick={openForm}>
                            <PackagePlus
                                className="size-4"
                                strokeWidth={1.75}
                            />
                            Catat pengambilan barang
                        </Button>
                    }
                />

                <div className="relative w-full @3xl:w-72">
                    <Search
                        className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        strokeWidth={1.75}
                    />
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => {
                            const v = e.target.value;
                            setSearch(v);
                            window.clearTimeout(timer.current);
                            timer.current = window.setTimeout(
                                () => visit(1, v),
                                300,
                            );
                        }}
                        placeholder="Cari siswa, NIS, atau barang"
                        aria-label="Cari siswa, NIS, atau barang"
                        className="pl-9"
                    />
                </div>

                <DataTable
                    columns={columns}
                    data={rows.data}
                    rowKey={(r) => r.id}
                    pagination={{
                        currentPage: rows.meta.current_page,
                        lastPage: rows.meta.last_page,
                        perPage: rows.meta.per_page,
                        total: rows.meta.total,
                        from: rows.meta.from,
                        to: rows.meta.to,
                    }}
                    onPageChange={(page) => visit(page)}
                    empty={{
                        title: 'Belum ada transaksi koperasi',
                        description:
                            'Catat pengambilan seragam atau atribut lewat tombol di atas.',
                    }}
                />
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Catat pengambilan barang"
                description="Pilih siswa penerima, barang, dan jalur pembayaran. Stok berkurang saat transaksi disimpan."
                onSubmit={submit}
                processing={form.processing}
                submitLabel={
                    total > 0
                        ? `Proses ${formatRupiah(total)}`
                        : 'Proses transaksi'
                }
            >
                <div className="grid gap-2 sm:grid-cols-[10rem_1fr]">
                    <Select value={pickClass} onValueChange={setPickClass}>
                        <SelectTrigger aria-label="Saring rombel siswa">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua rombel</SelectItem>
                            {classroomOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Input
                        value={pickSearch}
                        onChange={(e) => setPickSearch(e.target.value)}
                        placeholder="Cari nama atau NIS"
                        aria-label="Cari siswa penerima barang"
                    />
                </div>
                <div
                    role="listbox"
                    aria-label="Pilih siswa penerima barang"
                    className="max-h-48 divide-y divide-border overflow-y-auto rounded-md border border-border"
                >
                    {pickList.length === 0 ? (
                        <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                            Tidak ada siswa yang cocok.
                        </p>
                    ) : (
                        pickList.map((s) => (
                            <button
                                key={s.id}
                                type="button"
                                role="option"
                                aria-selected={
                                    String(s.id) === form.data.student_id
                                }
                                onClick={() =>
                                    form.setData((d) => ({
                                        ...d,
                                        student_id: String(s.id),
                                        cooperative_product_id: '',
                                    }))
                                }
                                className={cn(
                                    'flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-muted focus-visible:bg-muted focus-visible:outline-none',
                                    String(s.id) === form.data.student_id &&
                                        'bg-primary/10',
                                )}
                            >
                                <span>
                                    <span className="font-medium">
                                        {s.name}
                                    </span>{' '}
                                    <span className="text-muted-foreground">
                                        · {s.nis}
                                    </span>
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {s.classroom ?? '—'}
                                </span>
                            </button>
                        ))
                    )}
                </div>
                <InputError message={form.errors.student_id} />
                {picked && (
                    <p className="flex flex-wrap items-center gap-2 text-sm">
                        <WalletIcon
                            className="size-4 text-primary"
                            strokeWidth={1.75}
                        />
                        <span className="font-medium">{picked.name}</span>(
                        {picked.classroom ?? 'tanpa rombel'}) · saldo{' '}
                        <MoneyText amount={picked.balance ?? 0} />
                    </p>
                )}

                <div className="grid gap-3 sm:grid-cols-[1fr_6rem]">
                    <div className="grid gap-2">
                        <Label>Barang / seragam</Label>
                        <Select
                            value={form.data.cooperative_product_id}
                            onValueChange={(v) =>
                                form.setData('cooperative_product_id', v)
                            }
                            disabled={!picked}
                        >
                            <SelectTrigger
                                className="w-full"
                                aria-label="Pilih barang"
                            >
                                <SelectValue
                                    placeholder={
                                        picked
                                            ? productList.length > 0
                                                ? 'Pilih barang'
                                                : 'Belum ada barang di unit siswa'
                                            : 'Pilih siswa dulu'
                                    }
                                />
                            </SelectTrigger>
                            <SelectContent>
                                {productList.map((p) => (
                                    <SelectItem
                                        key={p.id}
                                        value={String(p.id)}
                                        disabled={p.stock === 0}
                                    >
                                        {p.label} · {formatRupiah(p.price)} ·
                                        stok {p.stock}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError
                            message={form.errors.cooperative_product_id}
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="coop-qty">Jumlah</Label>
                        <Input
                            id="coop-qty"
                            type="number"
                            min={1}
                            max={product?.stock ?? 100}
                            value={form.data.qty}
                            onChange={(e) =>
                                form.setData('qty', e.target.value)
                            }
                        />
                        <InputError message={form.errors.qty} />
                    </div>
                </div>

                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">
                        Jalur pembayaran
                    </legend>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {[
                            {
                                value: 'wallet',
                                title: 'Potong saldo',
                                body: 'Saldo dompet siswa langsung dipotong. Tidak memakai batas jajan harian.',
                                disabled: !walletEnabled,
                            },
                            {
                                value: 'invoice',
                                title: 'Jadi tagihan',
                                body: 'Tagihan baru terbit (jatuh tempo 30 hari) dan dibayar di Kasir Sekolah.',
                                disabled: false,
                            },
                        ].map((m) => (
                            <label
                                key={m.value}
                                className={cn(
                                    'flex cursor-pointer gap-2 rounded-lg border border-border p-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary/5',
                                    m.disabled &&
                                        'cursor-not-allowed opacity-50',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="payment_method"
                                    value={m.value}
                                    checked={
                                        form.data.payment_method === m.value
                                    }
                                    disabled={m.disabled}
                                    onChange={() =>
                                        form.setData('payment_method', m.value)
                                    }
                                    className="mt-0.5 accent-primary"
                                />
                                <span>
                                    <span className="font-medium">
                                        {m.title}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {m.disabled
                                            ? 'Dompet siswa belum diaktifkan.'
                                            : m.body}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </div>
                    <InputError message={form.errors.payment_method} />
                </fieldset>

                <div className="flex items-center justify-between rounded-lg bg-muted/60 px-3 py-2 text-sm">
                    <span className="text-muted-foreground">
                        Total pembayaran
                    </span>
                    <MoneyText
                        amount={total}
                        className="text-base font-semibold"
                    />
                </div>
                {shortBalance && (
                    <p className="text-sm text-destructive">
                        Saldo siswa tidak cukup. Pilih "Jadi tagihan" atau isi
                        saldo dulu.
                    </p>
                )}
            </FormDialog>

            <FormDialog
                open={cancelling !== null}
                onOpenChange={(o) => !o && setCancelling(null)}
                title="Batalkan penjualan ini?"
                description={
                    cancelling
                        ? `${cancelling.student_name} · ${cancelling.item} × ${cancelling.qty}. ${cancelling.payment_method === 'wallet' ? 'Saldo dikembalikan ke dompet siswa' : 'Tagihannya dibatalkan (hanya bila belum dibayar)'} dan stok barang dikembalikan.`
                        : undefined
                }
                onSubmit={submitCancel}
                processing={cancelForm.processing}
                submitLabel="Ya, batalkan"
            >
                <div className="grid gap-2">
                    <Label htmlFor="cancel-reason">Alasan pembatalan</Label>
                    <Input
                        id="cancel-reason"
                        value={cancelForm.data.reason}
                        onChange={(e) =>
                            cancelForm.setData('reason', e.target.value)
                        }
                        placeholder="Mis. Salah ukuran"
                        required
                    />
                    <InputError message={cancelForm.errors.reason} />
                    <InputError
                        message={
                            (cancelForm.errors as Record<string, string>).sale
                        }
                    />
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

CooperativeSales.layout = (page: ReactNode) => page;
