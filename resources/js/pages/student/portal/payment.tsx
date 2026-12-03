import { Head, Link, router, usePoll } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleAlert,
    CircleCheck,
    Clock,
    RefreshCw,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useState } from 'react';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { MoneyText } from '@/components/app/money-text';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';

type Order = {
    order_id: string;
    purpose_label: string;
    gross_amount: number;
    status: 'pending' | 'paid' | 'expired' | 'failed' | 'cancelled';
    status_label: string;
    awaiting_payment: boolean;
    expires_at: string;
    paid_at: string | null;
    items: Array<{ id: number; description: string; amount: number }>;
};

type Snap = {
    token: string;
    redirect_url: string | null;
    client_key: string;
    script_url: string;
};

type Props = {
    applicant: PortalApplicantHeader;
    view: 'confirm' | 'status';
    order: Order;
    snap: Snap | null;
};

const POLL_INTERVAL_MS = 5_000;
const POLL_LIMIT_MS = 120_000;
const SNAP_SCRIPT_ID = 'midtrans-snap';

export default function StudentPortalPayment({
    applicant,
    view,
    order,
    snap,
}: Props) {
    const title =
        view === 'confirm' ? 'Konfirmasi pembayaran' : 'Status pembayaran';

    return (
        <StudentPortalLayout applicant={applicant} title={title}>
            <Head title={title} />

            <div className="space-y-4">
                <Link
                    href={PpdbPortalController.billing.url()}
                    className="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke tagihan
                </Link>

                <div className="rounded-lg border border-border bg-card shadow-xs">
                    <div className="border-b border-border px-4 py-3 text-xs text-muted-foreground">
                        {order.purpose_label} · {applicant.name}
                    </div>
                    <ul className="divide-y divide-border">
                        {order.items.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center justify-between gap-4 px-4 py-3 text-sm"
                            >
                                <span>{item.description}</span>
                                <MoneyText
                                    amount={item.amount}
                                    className="font-medium"
                                />
                            </li>
                        ))}
                    </ul>
                    <div className="flex items-center justify-between border-t border-border bg-muted/40 px-4 py-3 text-sm font-semibold">
                        <span>Total</span>
                        <MoneyText amount={order.gross_amount} />
                    </div>
                </div>

                {view === 'confirm' && snap ? (
                    <ConfirmSnap order={order} snap={snap} />
                ) : (
                    <StatusView order={order} />
                )}
            </div>
        </StudentPortalLayout>
    );
}

StudentPortalPayment.layout = (page: ReactNode) => page;

function ConfirmSnap({ order, snap }: { order: Order; snap: Snap }) {
    const [ready, setReady] = useState(
        () => typeof window !== 'undefined' && Boolean(window.snap),
    );
    const [loadFailed, setLoadFailed] = useState(false);
    const [opening, setOpening] = useState(false);

    useEffect(() => {
        if (window.snap) {
            setReady(true);
            return;
        }

        const existing = document.getElementById(
            SNAP_SCRIPT_ID,
        ) as HTMLScriptElement | null;
        const onLoad = (): void => setReady(true);
        const onError = (): void => setLoadFailed(true);

        if (existing) {
            existing.addEventListener('load', onLoad);
            existing.addEventListener('error', onError);
            return () => {
                existing.removeEventListener('load', onLoad);
                existing.removeEventListener('error', onError);
            };
        }

        const script = document.createElement('script');
        script.id = SNAP_SCRIPT_ID;
        script.src = snap.script_url;
        script.async = true;
        script.setAttribute('data-client-key', snap.client_key);
        script.addEventListener('load', onLoad);
        script.addEventListener('error', onError);
        document.body.appendChild(script);

        return () => {
            script.removeEventListener('load', onLoad);
            script.removeEventListener('error', onError);
        };
    }, [snap.client_key, snap.script_url]);

    const goFinish = (): void => {
        router.visit(PpdbPortalController.finishPayment.url(order.order_id));
    };

    const openSnap = (): void => {
        if (!window.snap) {
            return;
        }
        setOpening(true);
        window.snap.pay(snap.token, {
            onSuccess: goFinish,
            onPending: goFinish,
            onError: goFinish,
            onClose: () => setOpening(false),
        });
    };

    return (
        <div className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs">
            <Button
                type="button"
                className="w-full"
                disabled={!ready || opening}
                onClick={openSnap}
            >
                {opening || !ready ? <Spinner /> : null}
                Bayar dengan Midtrans
            </Button>
            {loadFailed && snap.redirect_url ? (
                <Button asChild variant="outline" className="w-full">
                    <a href={snap.redirect_url}>Buka halaman pembayaran</a>
                </Button>
            ) : null}
            <p className="text-xs text-muted-foreground">
                Nomor pesanan: {order.order_id}
            </p>
        </div>
    );
}

function StatusView({ order }: { order: Order }) {
    const [timedOut, setTimedOut] = useState(false);

    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only: ['order'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (order.status !== 'pending') {
            stop();
            return;
        }

        start();
        const timer = window.setTimeout(() => {
            stop();
            setTimedOut(true);
        }, POLL_LIMIT_MS);

        return () => {
            window.clearTimeout(timer);
            stop();
        };
    }, [order.status, start, stop]);

    return (
        <div className="space-y-3 rounded-lg border border-border bg-card p-4 shadow-xs">
            <div className="flex items-start gap-3">
                {order.status === 'paid' ? (
                    <CircleCheck className="mt-0.5 size-5 shrink-0 text-emerald-600" />
                ) : order.status === 'pending' ? (
                    <Clock className="mt-0.5 size-5 shrink-0 text-amber-600" />
                ) : (
                    <CircleAlert className="mt-0.5 size-5 shrink-0 text-destructive" />
                )}
                <div>
                    <p className="text-sm font-semibold">
                        {order.status === 'paid'
                            ? 'Pembayaran lunas'
                            : order.status === 'pending'
                              ? 'Menunggu konfirmasi pembayaran'
                              : `Pembayaran ${order.status_label.toLowerCase()}`}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {order.status === 'paid'
                            ? 'Biaya formulir sudah tercatat lunas.'
                            : order.status === 'pending'
                              ? timedOut
                                  ? 'Konfirmasi otomatis memakan waktu lebih lama. Muat ulang untuk memeriksa lagi.'
                                  : 'Halaman ini otomatis memeriksa status setiap beberapa detik.'
                              : 'Silakan buat pesanan pembayaran baru dari menu Tagihan.'}
                    </p>
                </div>
            </div>

            {order.status === 'pending' ? (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => router.reload({ only: ['order'] })}
                >
                    <RefreshCw className="size-3.5" />
                    Periksa status
                </Button>
            ) : null}
        </div>
    );
}
