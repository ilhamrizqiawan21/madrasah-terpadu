import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckCircle2, FileDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';
import { formatDate } from '@/lib/format';

type SelectionData = {
    announced: boolean;
    announcement_on: string | null;
    decision: 'pending' | 'passed' | 'failed' | null;
    decision_label: string | null;
    decision_note: string | null;
    show_scores: boolean;
    academic_score: number | null;
    interview_score: number | null;
    reregistration_deadline: string | null;
    reregistered_at: string | null;
    converted: boolean;
    next_wave: {
        id: number;
        name: string;
        opens_on: string | null;
        register_url: string;
    } | null;
    placement: {
        nis: string;
        classroom: string | null;
        homeroom_teacher: string | null;
        starts_on: string | null;
    } | null;
};

type AnnouncementItem = {
    id: number;
    title: string;
    body: string;
    published_at: string;
};

type Props = {
    applicant: PortalApplicantHeader;
    selection: SelectionData;
    announcements: AnnouncementItem[];
};

export default function StudentPortalAnnouncements({
    applicant,
    selection,
    announcements,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const { errors } = usePage<{ errors?: Record<string, string> }>().props;

    const confirmReregister = (): void => {
        setConfirming(true);
        router.post(
            PpdbPortalController.confirmReregistration.url(),
            {},
            {
                preserveScroll: true,
                onFinish: () => setConfirming(false),
            },
        );
    };

    return (
        <StudentPortalLayout applicant={applicant} title="Pengumuman">
            <Head title="Pengumuman PPDB" />

            <div className="space-y-4">
                {selection.converted && selection.placement ? (
                    <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <StatusBadge variant="success">
                            Sudah jadi siswa
                        </StatusBadge>
                        <h2 className="mt-2 text-sm font-semibold">
                            Penempatan rombel
                        </h2>
                        <p className="mt-1 text-2xl font-semibold">
                            {selection.placement.classroom ??
                                'Menunggu penempatan rombel'}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {selection.placement.homeroom_teacher
                                ? `Wali kelas ${selection.placement.homeroom_teacher} · `
                                : ''}
                            NIS {selection.placement.nis}
                        </p>
                        {selection.placement.starts_on ? (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Mulai belajar{' '}
                                {formatDate(selection.placement.starts_on)}
                            </p>
                        ) : null}
                    </section>
                ) : null}

                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    {!selection.announced ? (
                        <div>
                            <StatusBadge variant="muted">
                                Belum diumumkan
                            </StatusBadge>
                            <h2 className="mt-2 text-sm font-semibold">
                                Hasil seleksi belum diumumkan
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {selection.announcement_on
                                    ? `Dijadwalkan pada ${formatDate(selection.announcement_on)}.`
                                    : 'Panitia akan mengumumkan hasil seleksi pada halaman ini.'}
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            <div>
                                <StatusBadge
                                    variant={
                                        selection.decision === 'passed'
                                            ? 'success'
                                            : 'muted'
                                    }
                                >
                                    {selection.decision_label}
                                </StatusBadge>
                                <h2 className="mt-2 text-sm font-semibold">
                                    {selection.decision === 'passed'
                                        ? `Selamat, ${applicant.name} diterima di ${applicant.unit}`
                                        : `Mohon maaf, ${applicant.name} belum diterima pada gelombang ini`}
                                </h2>
                                {selection.show_scores &&
                                (selection.academic_score !== null ||
                                    selection.interview_score !== null) ? (
                                    <p className="mt-1 text-xs text-muted-foreground tabular-nums">
                                        Nilai tes:{' '}
                                        {selection.academic_score ?? '—'} ·
                                        Wawancara:{' '}
                                        {selection.interview_score ?? '—'}
                                    </p>
                                ) : null}
                                {selection.decision_note ? (
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {selection.decision_note}
                                    </p>
                                ) : null}
                            </div>

                            {selection.decision === 'passed' ? (
                                <div className="space-y-2 border-t border-border pt-3">
                                    {selection.reregistration_deadline ? (
                                        <p className="text-xs text-muted-foreground">
                                            Batas daftar ulang:{' '}
                                            {formatDate(
                                                selection.reregistration_deadline,
                                            )}
                                            .
                                        </p>
                                    ) : null}

                                    {errors?.reregistration ? (
                                        <p className="text-xs text-destructive">
                                            {errors.reregistration}
                                        </p>
                                    ) : null}

                                    {!selection.converted ? (
                                        applicant.flow === 'staged' ? (
                                            <Button asChild className="w-full">
                                                <Link
                                                    href={PpdbPortalController.billing.url()}
                                                >
                                                    Bayar uang pangkal
                                                </Link>
                                            </Button>
                                        ) : selection.reregistered_at ? (
                                            <p className="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                                <CheckCircle2 className="size-4" />
                                                Daftar ulang terkonfirmasi pada{' '}
                                                {formatDate(
                                                    selection.reregistered_at,
                                                )}
                                            </p>
                                        ) : (
                                            <Button
                                                type="button"
                                                className="w-full"
                                                disabled={confirming}
                                                onClick={confirmReregister}
                                            >
                                                {confirming ? (
                                                    <Spinner />
                                                ) : null}
                                                Konfirmasi daftar ulang
                                            </Button>
                                        )
                                    ) : null}

                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full"
                                    >
                                        <a
                                            href={PpdbPortalController.acceptanceLetter.url()}
                                        >
                                            <FileDown className="size-4" />
                                            Unduh surat penerimaan (PDF)
                                        </a>
                                    </Button>
                                </div>
                            ) : null}

                            {selection.decision === 'failed' &&
                            selection.next_wave ? (
                                <div className="space-y-2 border-t border-border pt-3">
                                    <p className="text-xs text-muted-foreground">
                                        {selection.next_wave.name} tersedia
                                        {selection.next_wave.opens_on
                                            ? ` (buka ${formatDate(selection.next_wave.opens_on)})`
                                            : ''}
                                        . Anda dapat mendaftar kembali di
                                        gelombang tersebut.
                                    </p>
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full"
                                    >
                                        <a
                                            href={
                                                selection.next_wave.register_url
                                            }
                                        >
                                            Daftar di {selection.next_wave.name}
                                        </a>
                                    </Button>
                                </div>
                            ) : null}
                        </div>
                    )}
                </section>

                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <h3 className="mb-2 text-sm font-semibold">
                        Pengumuman panitia
                    </h3>
                    {announcements.length === 0 ? (
                        <EmptyState
                            title="Belum ada pengumuman panitia"
                            description="Informasi jadwal tes dan daftar ulang dari panitia akan tampil di sini."
                        />
                    ) : (
                        <ul className="divide-y divide-border">
                            {announcements.map((item) => (
                                <li key={item.id} className="py-3 text-sm">
                                    <p className="font-semibold">
                                        {item.title}
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        {formatDate(item.published_at)}
                                    </p>
                                    <p className="mt-2 text-sm leading-relaxed whitespace-pre-line text-foreground/90">
                                        {item.body}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </StudentPortalLayout>
    );
}

StudentPortalAnnouncements.layout = (page: ReactNode) => page;
