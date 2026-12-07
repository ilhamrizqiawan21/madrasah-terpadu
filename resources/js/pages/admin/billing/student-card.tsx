import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgeCheck,
    Eye,
    Hourglass,
    IdCard,
    Printer,
    ReceiptText,
    Trash2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import SppCardController from '@/actions/App/Http/Controllers/Admin/SppCardController';
import ReceiptController from '@/actions/App/Http/Controllers/Billing/ReceiptController';
import type { InvoiceDialogTarget } from '@/components/billing/invoice-delete-dialog';
import { InvoiceDeleteDialog } from '@/components/billing/invoice-delete-dialog';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { StatTile } from '@/components/app/stat-tile';
import StaffLayout from '@/layouts/staff-layout';

type StudentInvoiceRow = {
    id: number;
    fee_type_name: string;
    description: string;
    due_date: string;
    amount: number;
    adjustment_total: number;
    paid_total: number;
    remaining: number;
    status: string;
    status_label: string;
    is_overdue: boolean;
    can_delete: boolean;
    delete_blocked_reason: string | null;
};

type PpdbHistory = {
    registration_number: string;
    wave_name: string;
    fee: {
        amount: number;
        paid_at: string;
        method: string;
        reference: string | null;
    } | null;
    entrance_bills: {
        id: number;
        lines: { label: string; amount: number }[];
        amount: number;
        includes_spp: boolean;
        issued_at: string;
        due_at: string;
        paid_at: string | null;
        method: string | null;
        reference: string | null;
        voided: boolean;
        void_reason: string | null;
    }[];
};

type Props = {
    student: {
        id: number;
        nis: string;
        name: string;
        unit_name: string;
    };
    summary: {
        total_billed: number;
        total_paid: number;
        total_remaining: number;
    };
    invoices: StudentInvoiceRow[];
    payments: {
        id: number;
        receipt_number: string;
        paid_at: string;
        method: string;
        amount: number;
        reversed: boolean;
        reversal_reason: string | null;
    }[];
    ppdb: PpdbHistory[];
    canAdjust: boolean;
    trashedCount: number;
};

export default function StudentBillingCardPage({
    student,
    summary,
    invoices,
    payments,
    ppdb,
    canAdjust,
    trashedCount,
}: Props) {
    const [deleteTarget, setDeleteTarget] =
        useState<InvoiceDialogTarget | null>(null);

    return (
        <StaffLayout
            breadcrumbs={[
                {
                    title: 'Keuangan Siswa',
                    href: InvoiceController.index.url(),
                },
                { title: 'Kartu SPP', href: SppCardController.index.url() },
                {
                    title: student.name,
                    href: InvoiceController.studentCard.url(student.id),
                },
            ]}
        >
            <Head title={`Kartu SPP — ${student.name}`} />

            <div className="space-y-6">
                <PageHeader
                    icon={IdCard}
                    accent="teal"
                    title={`Kartu SPP — ${student.name}`}
                    description={`NIS ${student.nis} · ${student.unit_name}`}
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={SppCardController.index.url()}>
                                    <ArrowLeft
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Kembali
                                </Link>
                            </Button>
                            {trashedCount > 0 && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={InvoiceController.index.url({
                                            query: {
                                                trashed: '1',
                                                search: student.nis,
                                            },
                                        })}
                                    >
                                        <Trash2
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Tempat Sampah ({trashedCount})
                                    </Link>
                                </Button>
                            )}
                            <Button asChild>
                                <a
                                    href={SppCardController.pdf.url(student.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Printer
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Cetak kartu
                                </a>
                            </Button>
                        </>
                    }
                />

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <StatTile
                        label="Total tagihan"
                        amount={summary.total_billed}
                        icon={ReceiptText}
                        accent="violet"
                    />
                    <StatTile
                        label="Terbayar"
                        amount={summary.total_paid}
                        icon={BadgeCheck}
                        accent="teal"
                    />
                    <StatTile
                        label="Sisa tagihan"
                        amount={summary.total_remaining}
                        icon={Hourglass}
                        accent="amber"
                        tone={
                            summary.total_remaining > 0
                                ? 'text-destructive'
                                : undefined
                        }
                    />
                </div>

                {invoices.length === 0 ? (
                    <EmptyState
                        title="Belum ada tagihan untuk siswa ini"
                        description="Tagihan yang diterbitkan untuk siswa ini akan tampil di sini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-border bg-card shadow-xs">
                        <table className="w-full text-sm">
                            <thead className="border-b border-border bg-muted/50 text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Tagihan
                                    </th>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Jatuh tempo
                                    </th>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Tagihan
                                    </th>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Terbayar
                                    </th>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Sisa
                                    </th>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Status
                                    </th>
                                    <th className="px-3 py-2.5 text-center font-medium">
                                        Detail
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {invoices.map((inv) => (
                                    <tr key={inv.id}>
                                        <td className="px-3 py-2 text-left">
                                            <div className="font-medium">
                                                {inv.description}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {inv.fee_type_name}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2">
                                            <DateText value={inv.due_date} />
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            <MoneyText
                                                amount={
                                                    inv.amount -
                                                    inv.adjustment_total
                                                }
                                            />
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            <MoneyText
                                                amount={inv.paid_total}
                                            />
                                        </td>
                                        <td className="px-3 py-2 text-right font-medium tabular-nums">
                                            <MoneyText amount={inv.remaining} />
                                        </td>
                                        <td className="px-3 py-2 text-center">
                                            <StatusBadge
                                                variant={
                                                    inv.is_overdue
                                                        ? 'warning'
                                                        : inv.status === 'paid'
                                                          ? 'success'
                                                          : 'muted'
                                                }
                                            >
                                                {inv.is_overdue
                                                    ? 'Menunggak'
                                                    : inv.status_label}
                                            </StatusBadge>
                                        </td>
                                        <td className="px-3 py-2 text-center">
                                            <div className="inline-flex items-center justify-center gap-1">
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            asChild
                                                            aria-label={`Lihat ${inv.description}`}
                                                        >
                                                            <Link
                                                                href={InvoiceController.show.url(
                                                                    inv.id,
                                                                )}
                                                            >
                                                                <Eye
                                                                    className="size-4"
                                                                    strokeWidth={
                                                                        1.75
                                                                    }
                                                                />
                                                            </Link>
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>
                                                        Lihat detail
                                                    </TooltipContent>
                                                </Tooltip>
                                                {canAdjust && (
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <span className="inline-flex">
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    disabled={
                                                                        !inv.can_delete
                                                                    }
                                                                    aria-label={`Hapus ${inv.description}`}
                                                                    className="text-destructive hover:text-destructive disabled:opacity-40"
                                                                    onClick={() =>
                                                                        setDeleteTarget(
                                                                            {
                                                                                id: inv.id,
                                                                                description:
                                                                                    inv.description,
                                                                                studentName:
                                                                                    student.name,
                                                                                amount:
                                                                                    inv.amount -
                                                                                    inv.adjustment_total,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    <Trash2
                                                                        className="size-4"
                                                                        strokeWidth={
                                                                            1.75
                                                                        }
                                                                    />
                                                                </Button>
                                                            </span>
                                                        </TooltipTrigger>
                                                        <TooltipContent>
                                                            {inv.can_delete
                                                                ? 'Hapus ke Tempat Sampah'
                                                                : (inv.delete_blocked_reason ??
                                                                  'Tidak dapat dihapus')}
                                                        </TooltipContent>
                                                    </Tooltip>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <section className="space-y-2">
                    <h2 className="text-base font-semibold">
                        Riwayat pembayaran
                    </h2>
                    {payments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada pembayaran.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border rounded-lg border border-border bg-card shadow-xs">
                            {payments.map((p) => (
                                <li
                                    key={p.id}
                                    className="flex flex-wrap items-center gap-3 px-3 py-2 text-sm"
                                >
                                    <div className="min-w-48 flex-1">
                                        <div className="font-medium tabular-nums">
                                            {p.receipt_number}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            <DateText
                                                value={p.paid_at}
                                                mode="datetime"
                                            />{' '}
                                            · {p.method}
                                        </div>
                                    </div>
                                    {p.reversed && (
                                        <StatusBadge variant="destructive">
                                            Dibatalkan: {p.reversal_reason}
                                        </StatusBadge>
                                    )}
                                    <MoneyText
                                        amount={p.amount}
                                        className={
                                            p.reversed
                                                ? 'text-muted-foreground line-through'
                                                : 'font-semibold'
                                        }
                                    />
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        asChild
                                        aria-label={`Kuitansi ${p.receipt_number}`}
                                    >
                                        <a
                                            href={ReceiptController.staff.url(
                                                p.id,
                                            )}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <ReceiptText
                                                className="size-4"
                                                strokeWidth={1.75}
                                            />
                                        </a>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {ppdb.length > 0 && <PpdbHistorySection history={ppdb} />}
            </div>

            <InvoiceDeleteDialog
                mode="delete"
                target={deleteTarget}
                onClose={() => setDeleteTarget(null)}
            />
        </StaffLayout>
    );
}

/** ADR-068: biaya formulir + uang pangkal PPDB, terpisah dari ringkasan tagihan di atas. */
function PpdbHistorySection({ history }: { history: PpdbHistory[] }) {
    return (
        <section className="space-y-2">
            <div>
                <h2 className="text-base font-semibold">
                    Pembayaran saat pendaftaran (PPDB)
                </h2>
                <p className="text-sm text-muted-foreground">
                    Tidak termasuk dalam total tagihan di atas. Pembayaran ini
                    sudah tercatat di Buku Kas saat pendaftaran.
                </p>
            </div>
            <ul className="divide-y divide-border rounded-lg border border-border bg-card shadow-xs">
                {history.map((h) => (
                    <PpdbApplicantRows key={h.registration_number} h={h} />
                ))}
            </ul>
        </section>
    );
}

function PpdbApplicantRows({ h }: { h: PpdbHistory }) {
    return (
        <>
            {h.fee && (
                <li className="flex flex-wrap items-center gap-3 px-3 py-2 text-sm">
                    <div className="min-w-48 flex-1">
                        <div className="font-medium">
                            Biaya formulir pendaftaran
                        </div>
                        <div className="text-xs text-muted-foreground">
                            <span className="tabular-nums">
                                {h.registration_number}
                            </span>{' '}
                            · {h.wave_name} ·{' '}
                            <DateText value={h.fee.paid_at} mode="datetime" /> ·{' '}
                            {h.fee.method}
                            {h.fee.reference && (
                                <span className="tabular-nums">
                                    {' '}
                                    · {h.fee.reference}
                                </span>
                            )}
                        </div>
                    </div>
                    <StatusBadge variant="success">Lunas</StatusBadge>
                    <MoneyText
                        amount={h.fee.amount}
                        className="font-semibold"
                    />
                </li>
            )}
            {h.entrance_bills.map((b) => (
                <li key={b.id} className="space-y-2 px-3 py-2 text-sm">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="min-w-48 flex-1">
                            <div className="font-medium">Uang pangkal</div>
                            <div className="text-xs text-muted-foreground">
                                <span className="tabular-nums">
                                    {h.registration_number}
                                </span>{' '}
                                · {h.wave_name} ·{' '}
                                {b.paid_at ? (
                                    <>
                                        <DateText
                                            value={b.paid_at}
                                            mode="datetime"
                                        />{' '}
                                        · {b.method}
                                    </>
                                ) : (
                                    <>
                                        Jatuh tempo{' '}
                                        <DateText value={b.due_at} />
                                    </>
                                )}
                                {b.reference && (
                                    <span className="tabular-nums">
                                        {' '}
                                        · {b.reference}
                                    </span>
                                )}
                            </div>
                        </div>
                        {b.voided ? (
                            <StatusBadge variant="destructive">
                                Dibatalkan
                                {b.void_reason ? `: ${b.void_reason}` : ''}
                            </StatusBadge>
                        ) : (
                            <StatusBadge
                                variant={b.paid_at ? 'success' : 'warning'}
                            >
                                {b.paid_at ? 'Lunas' : 'Belum lunas'}
                            </StatusBadge>
                        )}
                        <MoneyText
                            amount={b.amount}
                            className={
                                b.voided
                                    ? 'text-muted-foreground line-through'
                                    : 'font-semibold'
                            }
                        />
                    </div>
                    <table className="w-full text-xs text-muted-foreground">
                        <tbody>
                            {b.lines.map((l, i) => (
                                <tr key={i}>
                                    <td className="py-0.5 pr-3 tabular-nums">
                                        {i + 1}.
                                    </td>
                                    <td className="w-full py-0.5">{l.label}</td>
                                    <td className="py-0.5 text-right tabular-nums">
                                        <MoneyText amount={l.amount} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {b.includes_spp && !b.voided && (
                        <p className="text-xs text-muted-foreground">
                            SPP bulan pertama di rincian ini juga tampil sebagai
                            tagihan SPP lunas di atas; dibayar satu kali.
                        </p>
                    )}
                </li>
            ))}
        </>
    );
}

StudentBillingCardPage.layout = (page: ReactNode) => page;
