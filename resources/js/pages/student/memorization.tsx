import { Head } from '@inertiajs/react';
import { BookOpen } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import { DateText } from '@/components/app/date-text';
import { StatusBadge } from '@/components/app/status-badge';
import StudentLayout from '@/layouts/student-layout';

type Props = {
    student: {
        id: number;
        name: string;
        nis: string;
        nisn: string | null;
        unit: string;
        classroom: string | null;
    };
    progress: {
        quran: {
            achieved: number;
            target: number;
            pct: number;
            total_memorized_ayahs: number;
        };
        hadith: { achieved: number; target: number; pct: number };
        prayer: { achieved: number; target: number; pct: number };
    };
    records: {
        id: number;
        summary: string;
        passed: boolean;
        recorded_on: string;
    }[];
};

export default function StudentMemorization({ progress, records }: Props) {
    return (
        <>
            <Head title="Hafalan" />
            <div className="space-y-4">
                <div>
                    <h2 className="text-lg font-semibold">Hafalan</h2>
                    <p className="text-sm text-muted-foreground">
                        Progres dan catatan setoran baca-saja.
                    </p>
                </div>
                <section className="grid gap-3 sm:grid-cols-3">
                    <Progress label="Al-Qur'an" value={progress.quran} />
                    <Progress label="Hadis" value={progress.hadith} />
                    <Progress label="Doa" value={progress.prayer} />
                </section>
                {records.length === 0 ? (
                    <EmptyState
                        icon={BookOpen}
                        title="Belum ada setoran"
                        description="Catatan setoran hafalan akan muncul setelah dinilai guru."
                    />
                ) : (
                    <section className="rounded-xl border border-border bg-card shadow-xs">
                        <h3 className="border-b border-border px-4 py-3 text-sm font-semibold">
                            Setoran terbaru
                        </h3>
                        <ul className="divide-y divide-border">
                            {records.map((record) => (
                                <li
                                    key={record.id}
                                    className="flex items-center justify-between gap-3 px-4 py-3 text-sm"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {record.summary}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            <DateText
                                                value={record.recorded_on}
                                            />
                                        </p>
                                    </div>
                                    <StatusBadge
                                        variant={
                                            record.passed
                                                ? 'success'
                                                : 'default'
                                        }
                                    >
                                        {record.passed ? 'Lulus' : 'Dinilai'}
                                    </StatusBadge>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

function Progress({
    label,
    value,
}: {
    label: string;
    value: { achieved: number; target: number; pct: number };
}) {
    return (
        <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
            <p className="text-sm font-semibold">{label}</p>
            <p className="mt-1 text-xl font-semibold text-primary tabular-nums">
                {value.achieved}/{value.target}
            </p>
            <p className="text-xs text-muted-foreground">
                {value.target > 0
                    ? `${value.pct}% dari target`
                    : 'Belum ada target'}
            </p>
        </section>
    );
}

StudentMemorization.layout = (page: ReactNode) => (
    <StudentLayout title="Hafalan">{page}</StudentLayout>
);
