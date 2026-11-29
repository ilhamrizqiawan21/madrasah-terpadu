import { Head } from '@inertiajs/react';
import { BookOpen, Bus, Home, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import GuardianLayout from '@/layouts/guardian-layout';

type Transport = {
    id: number;
    route: string;
    pickup_area: string;
    pickup_point: string | null;
    departure_time: string;
    return_time: string | null;
    monthly_fee: number;
    vehicle: string | null;
    plate_number: string | null;
    driver_name: string | null;
    driver_phone: string | null;
};

type Loan = {
    id: number;
    title: string;
    author: string | null;
    borrowed_on: string;
    due_on: string;
    returned_on: string | null;
    is_borrowed: boolean;
    is_overdue: boolean;
    fine_amount: number;
};

type Pass = {
    id: number;
    reason: string;
    pickup_name: string;
    departure_date: string;
    expected_return_date: string;
    returned_at: string | null;
    is_out: boolean;
};

type Props = {
    student: { id: number; name: string };
    transport: Transport[];
    loans: Loan[];
    passes: Pass[];
};

const time = (value: string): string => value.replace(':', '.');

function Section({
    icon: Icon,
    title,
    children,
}: {
    icon: typeof Bus;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="space-y-2">
            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                <Icon className="size-4 text-primary" aria-hidden />
                {title}
            </h2>
            <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                {children}
            </ul>
        </section>
    );
}

export default function GuardianServices({
    student,
    transport,
    loans,
    passes,
}: Props) {
    const empty =
        transport.length === 0 && loans.length === 0 && passes.length === 0;

    return (
        <GuardianLayout title="Layanan">
            <Head title={`Layanan — ${student.name}`} />

            <div className="space-y-5">
                <div>
                    <h1 className="text-lg font-semibold tracking-tight">
                        Layanan sekolah
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {student.name}
                    </p>
                </div>

                {empty && (
                    <EmptyState
                        icon={Bus}
                        title="Belum ada layanan"
                        description="Antar-jemput, peminjaman buku, dan izin pulang asrama anak akan muncul di sini."
                    />
                )}

                {transport.length > 0 && (
                    <Section icon={Bus} title="Antar-jemput">
                        {transport.map((t) => (
                            <li key={t.id} className="space-y-1 p-4 text-sm">
                                <p className="font-medium text-foreground">
                                    {t.route}
                                </p>
                                <p className="text-muted-foreground">
                                    {t.pickup_point ?? t.pickup_area} ·
                                    berangkat {time(t.departure_time)}
                                    {t.return_time &&
                                        ` · pulang ${time(t.return_time)}`}
                                </p>
                                {t.vehicle && (
                                    <p className="text-muted-foreground">
                                        {t.vehicle} · {t.plate_number}
                                    </p>
                                )}
                                <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                    <span className="text-muted-foreground">
                                        Iuran{' '}
                                        <MoneyText amount={t.monthly_fee} />
                                        /bulan
                                    </span>
                                    {t.driver_phone && (
                                        <a
                                            href={`tel:${t.driver_phone}`}
                                            className="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-border px-3 text-xs font-medium text-primary hover:bg-muted"
                                        >
                                            <Phone
                                                className="size-3.5"
                                                aria-hidden
                                            />
                                            {t.driver_name ?? 'Sopir'}
                                        </a>
                                    )}
                                </div>
                            </li>
                        ))}
                    </Section>
                )}

                {loans.length > 0 && (
                    <Section icon={BookOpen} title="Peminjaman buku">
                        {loans.map((l) => (
                            <li
                                key={l.id}
                                className="flex items-start justify-between gap-3 p-4 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium text-foreground">
                                        {l.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Pinjam{' '}
                                        <DateText value={l.borrowed_on} /> ·{' '}
                                        {l.returned_on ? (
                                            <>
                                                kembali{' '}
                                                <DateText
                                                    value={l.returned_on}
                                                />
                                            </>
                                        ) : (
                                            <>
                                                batas{' '}
                                                <DateText value={l.due_on} />
                                            </>
                                        )}
                                    </p>
                                    {l.fine_amount > 0 && (
                                        <p className="text-xs text-destructive">
                                            Denda{' '}
                                            <MoneyText amount={l.fine_amount} />
                                        </p>
                                    )}
                                </div>
                                <StatusBadge
                                    variant={
                                        l.is_overdue
                                            ? 'destructive'
                                            : l.is_borrowed
                                              ? 'attention'
                                              : 'muted'
                                    }
                                >
                                    {l.is_overdue
                                        ? 'Terlambat'
                                        : l.is_borrowed
                                          ? 'Dipinjam'
                                          : 'Kembali'}
                                </StatusBadge>
                            </li>
                        ))}
                    </Section>
                )}

                {passes.length > 0 && (
                    <Section icon={Home} title="Izin pulang asrama">
                        {passes.map((p) => (
                            <li
                                key={p.id}
                                className="flex items-start justify-between gap-3 p-4 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium text-foreground">
                                        {p.reason}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        <DateText value={p.departure_date} /> –{' '}
                                        <DateText
                                            value={p.expected_return_date}
                                        />{' '}
                                        · dijemput {p.pickup_name}
                                    </p>
                                </div>
                                <StatusBadge
                                    variant={p.is_out ? 'attention' : 'success'}
                                >
                                    {p.is_out
                                        ? 'Sedang pulang'
                                        : 'Sudah kembali'}
                                </StatusBadge>
                            </li>
                        ))}
                    </Section>
                )}
            </div>
        </GuardianLayout>
    );
}
