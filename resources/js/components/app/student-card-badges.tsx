import { StatusBadge } from '@/components/app/status-badge';

/** Kartu aktif siswa: QR dan RFID bisa aktif bersamaan (ADR-038). */
export function StudentCardBadges({
    qrIssuedAt,
    rfidIssuedAt,
}: {
    qrIssuedAt: string | null;
    rfidIssuedAt: string | null;
}) {
    if (!qrIssuedAt && !rfidIssuedAt) {
        return <StatusBadge variant="muted">Belum ada</StatusBadge>;
    }

    return (
        <div className="flex flex-wrap justify-center gap-1">
            {qrIssuedAt && (
                <StatusBadge variant="default">QR ({qrIssuedAt})</StatusBadge>
            )}
            {rfidIssuedAt && (
                <StatusBadge variant="success">
                    RFID ({rfidIssuedAt})
                </StatusBadge>
            )}
        </div>
    );
}
