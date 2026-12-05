import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Gift, ListChecks, Ticket } from 'lucide-react';
import type { ReactNode } from 'react';
import HomeController from '@/actions/App/Http/Controllers/Student/HomeController';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { StatusBadge } from '@/components/app/status-badge';
import type {
    MonthlyPoints,
    PointOffer,
} from '@/components/behavior/point-progress';
import {
    PointOfferRow,
    PointProgressChart,
} from '@/components/behavior/point-progress';
import { Button } from '@/components/ui/button';
import StudentLayout from '@/layouts/student-layout';

type RecordItem = {
    id: number;
    rule_name: string;
    category: 'violation' | 'achievement' | 'good_deed';
    category_label: string;
    points: number;
    occurred_on: string;
    note: string | null;
};

type VoucherItem = {
    id: number;
    offer_name: string;
    amount: number;
    remaining: number;
    expires_on: string;
};

type Props = {
    student: {
        id: number;
        name: string;
        nis: string;
        nisn: string | null;
        unit: string;
        classroom: string | null;
    };
    summary: { merit: number; violation: number; academic_year: string | null };
    monthly: MonthlyPoints[];
    records: RecordItem[];
    offers: PointOffer[];
    vouchers: VoucherItem[];
};

export default function StudentPoints({
    student,
    summary,
    monthly,
    records,
    offers,
    vouchers,
}: Props) {
    return (
        <>
            <Head title="Poin saya" />

            <div className="space-y-4">
                <div className="flex items-center justify-between gap-2">
                    <div>
                        <h2 className="text-base font-semibold">Poin saya</h2>
                        <p className="text-xs text-muted-foreground">
                            {summary.academic_year
                                ? `Tahun ajaran ${summary.academic_year}`
                                : 'Belum ada tahun ajaran aktif'}
                        </p>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={HomeController.url()}>
                            <ArrowLeft className="size-3.5" />
                            Beranda
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-2 gap-3">
                    <div className="rounded-lg border border-border bg-card p-3 shadow-xs">
                        <p className="text-xs font-medium text-muted-foreground">
                            Poin kebaikan & prestasi
                        </p>
                        <p className="mt-1 text-2xl font-semibold text-primary tabular-nums">
                            {summary.merit}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Bisa ditukar jajan di kantin
                        </p>
                    </div>
                    <div className="rounded-lg border border-border bg-card p-3 shadow-xs">
                        <p className="text-xs font-medium text-muted-foreground">
                            Poin pelanggaran
                        </p>
                        <p className="mt-1 text-2xl font-semibold text-destructive tabular-nums">
                            {summary.violation}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Usahakan tetap rendah
                        </p>
                    </div>
                </div>

                <PointProgressChart monthly={monthly} subject={student.name} />

                {vouchers.length > 0 && (
                    <Block icon={Ticket} title="Voucher kantin aktif">
                        <ul className="divide-y divide-border text-sm">
                            {vouchers.map((v) => (
                                <li
                                    key={v.id}
                                    className="flex items-center justify-between gap-3 py-2"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {v.offer_name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Berlaku sampai{' '}
                                            <DateText value={v.expires_on} />
                                        </p>
                                    </div>
                                    <MoneyText
                                        amount={v.remaining}
                                        className="font-semibold text-primary"
                                    />
                                </li>
                            ))}
                        </ul>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Voucher terpakai otomatis saat jajan dengan kartu
                            siswa.
                        </p>
                    </Block>
                )}

                {offers.length > 0 && (
                    <Block icon={Gift} title="Tukar poin">
                        <div className="space-y-2">
                            {offers.map((offer) => (
                                <PointOfferRow key={offer.id} offer={offer} />
                            ))}
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Tunjukkan kartu siswa di kasir kantin untuk menukar.
                            Hadiah tanpa tanda kantin diajukan orang tua lewat
                            BK.
                        </p>
                    </Block>
                )}

                <Block icon={ListChecks} title="Catatan terbaru">
                    {records.length === 0 ? (
                        <p className="py-2 text-sm text-muted-foreground">
                            Belum ada catatan pada tahun ajaran ini.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border text-sm">
                            {records.map((r) => (
                                <li
                                    key={r.id}
                                    className="flex items-start justify-between gap-3 py-2"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium">
                                            {r.rule_name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <DateText value={r.occurred_on} /> ·{' '}
                                            {r.category_label}
                                        </p>
                                        {r.note && (
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {r.note}
                                            </p>
                                        )}
                                    </div>
                                    <StatusBadge
                                        variant={
                                            r.category === 'violation'
                                                ? 'destructive'
                                                : 'success'
                                        }
                                    >
                                        {r.category === 'violation'
                                            ? `+${r.points} pelanggaran`
                                            : `+${r.points}`}
                                    </StatusBadge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Block>
            </div>
        </>
    );
}

function Block({
    icon: Icon,
    title,
    children,
}: {
    icon: typeof Gift;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-lg border border-border bg-card p-3">
            <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold">
                <Icon aria-hidden className="size-4 text-primary" />
                {title}
            </h3>
            {children}
        </section>
    );
}

StudentPoints.layout = (page: ReactNode) => (
    <StudentLayout title="Poin">{page}</StudentLayout>
);
