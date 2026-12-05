import { Head } from '@inertiajs/react';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import GuardianLayout from '@/layouts/guardian-layout';

type Props = {
    title: string;
    studentName: string;
    rows?: {
        label: string;
        detail: string;
        badge?: string | null;
        status?: string;
    }[];
    room?: string | null;
    cardUrl?: string | null;
    whatsappUrl?: string | null;
    recipientName?: string | null;
    recipientRole?: string | null;
    hours?: string | null;
};

export default function ChildInformation({
    title,
    studentName,
    rows = [],
    room,
    cardUrl,
    whatsappUrl,
    recipientName,
    recipientRole,
    hours,
}: Props) {
    return (
        <GuardianLayout title={title}>
            <Head title={title} />
            <div className="space-y-4">
                <h2 className="text-lg font-semibold">{studentName}</h2>
                {room && (
                    <section className="rounded-xl border bg-card p-4">
                        <h3 className="font-semibold">Kamar</h3>
                        <p>{room}</p>
                    </section>
                )}
                {rows.length > 0 && (
                    <ul className="divide-y rounded-xl border bg-card px-4">
                        {rows.map(({ label, detail, badge, status }, index) => (
                            <li
                                key={index}
                                className="flex flex-wrap items-center justify-between gap-2 py-3"
                            >
                                <div className="min-w-0 break-words">
                                    <p className="font-medium">{label}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {detail}
                                    </p>
                                </div>
                                {badge && (
                                    <StatusBadge variant="destructive">
                                        {badge}
                                    </StatusBadge>
                                )}
                                {status && <StatusBadge>{status}</StatusBadge>}
                            </li>
                        ))}
                    </ul>
                )}
                {whatsappUrl && (
                    <section className="space-y-3 rounded-xl border bg-card p-4">
                        <div>
                            <h3 className="font-semibold">{recipientName}</h3>
                            {recipientRole && (
                                <p className="text-sm text-muted-foreground">
                                    {recipientRole}
                                </p>
                            )}
                        </div>
                        {hours && (
                            <p className="text-sm text-muted-foreground">
                                Jam layanan · {hours}
                            </p>
                        )}
                        <Button asChild>
                            <a
                                href={whatsappUrl}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Hubungi lewat WhatsApp
                            </a>
                        </Button>
                    </section>
                )}
                {cardUrl && (
                    <Button asChild variant="outline">
                        <a href={cardUrl}>Lihat kartu pelajar</a>
                    </Button>
                )}
                {rows.length === 0 && !whatsappUrl && (
                    <EmptyState
                        title="Belum ada data"
                        description="Catatan dari sekolah akan tampil di sini."
                    />
                )}
            </div>
        </GuardianLayout>
    );
}
