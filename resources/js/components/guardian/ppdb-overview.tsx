import { router } from '@inertiajs/react';
import { Check, CreditCard } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import GuardianPpdbController from '@/actions/App/Http/Controllers/Guardian/PpdbController';
import { StatusBadge } from '@/components/app/status-badge';
import { PpdbBillLines, type PpdbBillLine } from '@/components/ppdb/bill-lines';
import { PpdbReregistrationWarning } from '@/components/ppdb/reregistration-warning';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatDate, formatRupiah } from '@/lib/format';
import { cn } from '@/lib/utils';

export type GuardianPpdbBill = {
    key: 'form' | 'entrance';
    label: string;
    amount: number;
    paid: boolean;
    paid_at: string | null;
    due_at: string | null;
    overdue: boolean;
    can_pay: boolean;
    late_reregistration?: boolean;
    final_deadline_passed?: boolean;
    lines?: PpdbBillLine[];
};

export type GuardianPpdbOverviewItem = {
    id: number;
    name: string;
    registration_number: string;
    unit: string;
    wave: string;
    expired: boolean;
    disqualified: boolean;
    bills: GuardianPpdbBill[];
    timeline: {
        step: number;
        title: string;
        meta: string;
        state: 'done' | 'now' | 'upcoming' | 'skip';
    }[];
};

function ApplicantHeader({ item }: { item: GuardianPpdbOverviewItem }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-2 border-b border-border pb-3">
            <div className="min-w-0">
                <h2 className="text-base font-semibold text-foreground">
                    {item.name}
                </h2>
                <p className="text-xs text-muted-foreground tabular-nums">
                    Calon siswa · {item.registration_number} · {item.unit} ·{' '}
                    {item.wave}
                </p>
            </div>
            {item.expired ? (
                <StatusBadge variant="muted">Pendaftaran berakhir</StatusBadge>
            ) : item.disqualified ? (
                <StatusBadge variant="destructive">Gugur</StatusBadge>
            ) : (
                <StatusBadge variant="default">Proses PPDB</StatusBadge>
            )}
        </div>
    );
}

/** Tagihan PPDB calon siswa di menu Tagihan wali (T-2405). */
export function GuardianPpdbBills({
    items,
}: {
    items: GuardianPpdbOverviewItem[];
}) {
    const [paying, setPaying] = useState<string | null>(null);

    const pay = (item: GuardianPpdbOverviewItem, bill: GuardianPpdbBill) => {
        const key = `${item.id}-${bill.key}`;
        setPaying(key);
        router.post(
            bill.key === 'form'
                ? GuardianPpdbController.pay.url(item.id)
                : GuardianPpdbController.payEntranceFee.url(item.id),
            {},
            {
                onError: (errors) => {
                    const message =
                        errors.bill ?? errors.ppdb ?? errors.applicant;
                    if (message) toast.error(message);
                },
                onFinish: () => setPaying(null),
            },
        );
    };

    return (
        <>
            {items.map((item) => (
                <section
                    key={item.id}
                    aria-label={`Tagihan pendaftaran ${item.name}`}
                    className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs"
                >
                    <ApplicantHeader item={item} />
                    {item.bills.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada tagihan pendaftaran.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {item.bills.map((bill) => (
                                <li
                                    key={bill.key}
                                    className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium text-foreground">
                                            {bill.label}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {bill.paid
                                                ? `Lunas${bill.paid_at ? ` · ${formatDate(bill.paid_at)}` : ''}`
                                                : bill.due_at
                                                  ? `Batas bayar ${formatDate(bill.due_at)}`
                                                  : 'Belum dibayar'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="text-sm font-semibold tabular-nums">
                                            {formatRupiah(bill.amount)}
                                        </span>
                                        {bill.paid ? (
                                            <StatusBadge variant="success">
                                                Lunas
                                            </StatusBadge>
                                        ) : bill.overdue ? (
                                            <StatusBadge variant="destructive">
                                                Lewat batas
                                            </StatusBadge>
                                        ) : null}
                                        {bill.can_pay ? (
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={paying !== null}
                                                onClick={() => pay(item, bill)}
                                            >
                                                {paying ===
                                                `${item.id}-${bill.key}` ? (
                                                    <Spinner />
                                                ) : (
                                                    <CreditCard className="size-4" />
                                                )}
                                                Bayar
                                            </Button>
                                        ) : null}
                                    </div>
                                    <PpdbBillLines
                                        lines={bill.lines}
                                        className="w-full"
                                    />
                                    {(bill.late_reregistration ||
                                        bill.final_deadline_passed) &&
                                    !item.disqualified ? (
                                        <div className="w-full">
                                            <PpdbReregistrationWarning
                                                finalDeadlinePassed={
                                                    bill.final_deadline_passed ??
                                                    false
                                                }
                                            />
                                        </div>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    )}
                    {item.bills.some(
                        (b) =>
                            !b.paid && !b.can_pay && !b.final_deadline_passed,
                    ) &&
                    !item.expired &&
                    !item.disqualified ? (
                        <p className="text-xs text-muted-foreground">
                            Pembayaran online belum tersedia; silakan bayar di
                            kasir panitia PPDB.
                        </p>
                    ) : null}
                </section>
            ))}
        </>
    );
}

/** Tahapan PPDB calon siswa di menu Riwayat wali (T-2405). */
export function GuardianPpdbTimeline({
    items,
}: {
    items: GuardianPpdbOverviewItem[];
}) {
    return (
        <>
            {items.map((item) => (
                <section
                    key={item.id}
                    aria-label={`Riwayat pendaftaran ${item.name}`}
                    className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs"
                >
                    <ApplicantHeader item={item} />
                    {item.timeline.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {item.expired
                                ? 'Pendaftaran berakhir karena tahun ajaran sudah dimulai. Silakan mendaftar pada tahun ajaran berikutnya.'
                                : 'Belum ada tahapan.'}
                        </p>
                    ) : (
                        <ol className="space-y-3">
                            {item.timeline.map((step) => (
                                <li
                                    key={step.step}
                                    className="flex items-start gap-3"
                                >
                                    <span
                                        aria-hidden="true"
                                        data-timeline-state={step.state}
                                        className={cn(
                                            'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums',
                                            step.state === 'done' &&
                                                'bg-success/15 text-success',
                                            step.state === 'now' &&
                                                'bg-primary text-primary-foreground',
                                            step.state === 'upcoming' &&
                                                'bg-muted text-muted-foreground',
                                            step.state === 'skip' &&
                                                'border border-dashed border-border bg-muted/60 text-muted-foreground',
                                        )}
                                    >
                                        {step.state === 'done' ? (
                                            <Check className="size-3.5" />
                                        ) : step.state === 'skip' ? (
                                            '–'
                                        ) : (
                                            step.step
                                        )}
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p
                                            className={cn(
                                                'text-sm font-medium',
                                                step.state === 'upcoming' &&
                                                    'text-muted-foreground',
                                                step.state === 'skip' &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            {step.title}
                                            <span className="sr-only">
                                                {step.state === 'done'
                                                    ? ' (selesai)'
                                                    : step.state === 'now'
                                                      ? ' (tahap saat ini)'
                                                      : ' (belum)'}
                                            </span>
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {step.meta}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    )}
                </section>
            ))}
        </>
    );
}
