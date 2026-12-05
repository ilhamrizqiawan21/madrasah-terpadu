import { Head, Link, router, usePage } from '@inertiajs/react';
import { CreditCard } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import { PpdbBillLines, type PpdbBillLine } from '@/components/ppdb/bill-lines';
import { PpdbReregistrationWarning } from '@/components/ppdb/reregistration-warning';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';
import { formatDate, formatRupiah } from '@/lib/format';

type OrderRow = {
    order_id: string;
    gross_amount: number;
    status: string;
    status_label: string;
    awaiting_payment: boolean;
    payment_type: string | null;
    created_at: string;
    paid_at: string | null;
};

type StudentInvoiceRow = {
    id: number;
    description: string;
    fee_type: string;
    amount: number;
    paid_total: number;
    remaining: number;
    status: string;
    status_label: string;
    due_date: string;
};

type EntranceBillRow = {
    id: number;
    amount: number;
    issued_at: string;
    lines: PpdbBillLine[];
    due_at: string;
    paid_at: string | null;
    overdue: boolean;
    late_reregistration: boolean;
    final_deadline_passed: boolean;
};

type Props = {
    applicant: PortalApplicantHeader;
    formFee: {
        amount: number;
        paid: boolean;
        paid_amount: number;
        paid_at: string | null;
        gateway_enabled: boolean;
    };
    orders: OrderRow[];
    studentInvoices: StudentInvoiceRow[];
    entranceBill?: EntranceBillRow | null;
};

export default function StudentPortalBilling({
    applicant,
    formFee,
    orders,
    studentInvoices,
    entranceBill = null,
}: Props) {
    const hasFirstMonthSpp = (entranceBill?.lines?.length ?? 0) > 1;
    const entranceTitle = hasFirstMonthSpp
        ? 'Daftar ulang PPDB'
        : 'Uang pangkal PPDB';
    const [submitting, setSubmitting] = useState(false);
    const [submittingEntrance, setSubmittingEntrance] = useState(false);
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;
    const paymentError = errors?.ppdb ?? errors?.payment ?? errors?.bill;

    const startPayment = (): void => {
        setSubmitting(true);
        router.post(
            PpdbPortalController.payFormFee.url(),
            {},
            {
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const startEntrancePayment = (): void => {
        setSubmittingEntrance(true);
        router.post(
            PpdbPortalController.payEntranceFee.url(),
            {},
            {
                onFinish: () => setSubmittingEntrance(false),
            },
        );
    };

    return (
        <StudentPortalLayout applicant={applicant} title="Tagihan">
            <Head title="Tagihan PPDB" />

            <div className="space-y-4">
                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <div className="flex items-start justify-between gap-3">
                        <div>
                            <h2 className="text-sm font-semibold">
                                Biaya formulir
                            </h2>
                            <p className="mt-1 text-2xl font-semibold tabular-nums">
                                {formFee.amount === 0
                                    ? 'Gratis'
                                    : formatRupiah(formFee.amount)}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {applicant.wave} · {applicant.unit}
                            </p>
                        </div>
                        <StatusBadge
                            variant={
                                formFee.paid || formFee.amount === 0
                                    ? 'success'
                                    : 'attention'
                            }
                        >
                            {formFee.paid || formFee.amount === 0
                                ? 'Lunas'
                                : 'Belum bayar'}
                        </StatusBadge>
                    </div>

                    {paymentError ? (
                        <p className="mt-3 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                            {paymentError}
                        </p>
                    ) : null}

                    {!formFee.paid &&
                    formFee.amount > 0 &&
                    formFee.gateway_enabled ? (
                        <div className="mt-4 space-y-2">
                            <Button
                                type="button"
                                className="w-full"
                                disabled={submitting}
                                onClick={startPayment}
                            >
                                {submitting ? <Spinner /> : <CreditCard />}
                                Bayar sekarang
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                QRIS, transfer bank (VA), atau bayar tunai di
                                kasir panitia.
                            </p>
                        </div>
                    ) : null}

                    {formFee.paid && formFee.paid_at ? (
                        <p className="mt-2 text-xs text-muted-foreground">
                            Dibayar pada {formatDate(formFee.paid_at)}.
                        </p>
                    ) : null}
                </section>

                {entranceBill ? (
                    <section
                        aria-label={entranceTitle}
                        className="rounded-lg border border-border bg-card p-4 shadow-xs"
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    {entranceTitle}
                                </h2>
                                <p className="mt-1 text-2xl font-semibold tabular-nums">
                                    {formatRupiah(entranceBill.amount)}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Tenggat:{' '}
                                    {new Intl.DateTimeFormat('id-ID', {
                                        dateStyle: 'medium',
                                        timeStyle: 'short',
                                        timeZone: 'Asia/Makassar',
                                    }).format(
                                        new Date(entranceBill.due_at),
                                    )}{' '}
                                    WITA
                                </p>
                            </div>
                            <StatusBadge
                                variant={
                                    entranceBill.paid_at
                                        ? 'success'
                                        : entranceBill.overdue
                                          ? 'destructive'
                                          : 'attention'
                                }
                            >
                                {entranceBill.paid_at
                                    ? 'Lunas'
                                    : entranceBill.overdue
                                      ? 'Lewat tenggat'
                                      : 'Belum bayar'}
                            </StatusBadge>
                        </div>

                        <PpdbBillLines
                            lines={entranceBill.lines}
                            className="mt-3"
                        />

                        {entranceBill.late_reregistration ||
                        entranceBill.final_deadline_passed ? (
                            <div className="mt-3">
                                <PpdbReregistrationWarning
                                    finalDeadlinePassed={
                                        entranceBill.final_deadline_passed
                                    }
                                />
                            </div>
                        ) : entranceBill.overdue && !entranceBill.paid_at ? (
                            <p className="mt-3 rounded-md border border-destructive/30 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                                Tenggat pembayaran telah lewat. Pembayaran baru
                                memerlukan persetujuan panitia PPDB terlebih
                                dahulu.
                            </p>
                        ) : null}

                        {!entranceBill.paid_at &&
                        !entranceBill.final_deadline_passed &&
                        formFee.gateway_enabled ? (
                            <div className="mt-4 space-y-2">
                                <Button
                                    type="button"
                                    className="w-full"
                                    disabled={submittingEntrance}
                                    onClick={startEntrancePayment}
                                >
                                    {submittingEntrance ? (
                                        <Spinner />
                                    ) : (
                                        <CreditCard />
                                    )}
                                    {hasFirstMonthSpp
                                        ? 'Bayar daftar ulang'
                                        : 'Bayar uang pangkal'}
                                </Button>
                                <p className="text-xs text-muted-foreground">
                                    Bayar lunas lewat Midtrans (QRIS/VA) atau di
                                    Kasir PPDB.
                                </p>
                            </div>
                        ) : null}

                        {entranceBill.paid_at ? (
                            <p className="mt-2 text-xs text-muted-foreground">
                                Lunas pada {formatDate(entranceBill.paid_at)}.
                                Tahap persyaratan di menu Berkas sudah terbuka.
                            </p>
                        ) : null}
                    </section>
                ) : null}

                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <h3 className="mb-2 text-sm font-semibold">Tagihan lain</h3>
                    {!applicant.converted ? (
                        <p className="text-xs text-muted-foreground">
                            Tagihan dari Keuangan Siswa muncul di sini setelah{' '}
                            {applicant.name} resmi menjadi siswa.
                        </p>
                    ) : studentInvoices.length === 0 ? (
                        <p className="text-xs text-muted-foreground">
                            Belum ada tagihan Keuangan Siswa.
                        </p>
                    ) : (
                        <div className="space-y-2.5">
                            <ul className="divide-y divide-border">
                                {studentInvoices.map((inv) => (
                                    <li
                                        key={inv.id}
                                        className="flex items-start justify-between gap-3 py-2.5 text-sm"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">
                                                {inv.description}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Jatuh tempo{' '}
                                                {formatDate(inv.due_date)}
                                            </p>
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <MoneyText
                                                amount={
                                                    inv.remaining > 0
                                                        ? inv.remaining
                                                        : inv.amount
                                                }
                                                className="font-semibold"
                                            />
                                            <div className="mt-0.5">
                                                <StatusBadge
                                                    variant={
                                                        inv.status === 'paid'
                                                            ? 'success'
                                                            : 'attention'
                                                    }
                                                >
                                                    {inv.status_label}
                                                </StatusBadge>
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-xs text-muted-foreground">
                                Pelunasan tagihan sekolah dilakukan melalui
                                portal wali atau kasir sekolah.
                            </p>
                        </div>
                    )}
                </section>

                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <h3 className="mb-2 text-sm font-semibold">
                        Riwayat transaksi online
                    </h3>
                    {orders.length === 0 ? (
                        <p className="text-xs text-muted-foreground">
                            Belum ada pembayaran online.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {orders.map((order) => (
                                <li
                                    key={order.order_id}
                                    className="flex items-center justify-between gap-3 py-2.5 text-sm"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium tabular-nums">
                                            {order.order_id}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {formatDate(
                                                order.paid_at ??
                                                    order.created_at,
                                            )}
                                            {order.payment_type
                                                ? ` · ${order.payment_type.toUpperCase()}`
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        <StatusBadge
                                            variant={
                                                order.status === 'paid'
                                                    ? 'success'
                                                    : order.status === 'pending'
                                                      ? 'attention'
                                                      : 'default'
                                            }
                                        >
                                            {order.status_label}
                                        </StatusBadge>
                                        {order.awaiting_payment ? (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={PpdbPortalController.showPayment.url(
                                                        order.order_id,
                                                    )}
                                                >
                                                    Lanjutkan
                                                </Link>
                                            </Button>
                                        ) : null}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </StudentPortalLayout>
    );
}

StudentPortalBilling.layout = (page: ReactNode) => page;
