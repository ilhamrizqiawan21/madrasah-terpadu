import { Head } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';
import type { ReactNode } from 'react';
import { EmptyState } from '@/components/app/empty-state';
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
    today: {
        date: string;
        is_holiday: boolean;
        status: string | null;
        status_label: string;
        checked_in_at: string | null;
        checked_out_at: string | null;
    };
};

export default function StudentAttendance({ today }: Props) {
    return (
        <>
            <Head title="Presensi" />
            <div className="space-y-4">
                <div>
                    <h2 className="text-lg font-semibold">Presensi</h2>
                    <p className="text-sm text-muted-foreground">
                        Riwayat yang tercatat untuk akun kamu.
                    </p>
                </div>
                {today.is_holiday || today.status !== null ? (
                    <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h3 className="text-sm font-semibold">
                                    Hari ini
                                </h3>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {today.is_holiday
                                        ? 'Hari libur sekolah.'
                                        : today.status_label}
                                </p>
                            </div>
                            {today.status ? (
                                <StatusBadge variant="success">
                                    {today.status_label}
                                </StatusBadge>
                            ) : null}
                        </div>
                        {!today.is_holiday && (
                            <div className="mt-3 grid grid-cols-2 gap-3 border-t border-border pt-3 text-sm">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        Masuk
                                    </p>
                                    <p className="font-medium">
                                        {today.checked_in_at ?? '—'}
                                    </p>
                                </div>
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        Pulang
                                    </p>
                                    <p className="font-medium">
                                        {today.checked_out_at ?? '—'}
                                    </p>
                                </div>
                            </div>
                        )}
                    </section>
                ) : (
                    <EmptyState
                        icon={CalendarCheck}
                        title="Belum ada data hari ini"
                        description="Presensi akan muncul setelah kamu tercatat di gerbang sekolah."
                    />
                )}
            </div>
        </>
    );
}

StudentAttendance.layout = (page: ReactNode) => (
    <StudentLayout title="Presensi">{page}</StudentLayout>
);
