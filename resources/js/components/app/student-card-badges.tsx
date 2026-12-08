import { StatusBadge } from '@/components/app/status-badge';

export type RfidCardStatus = 'active' | 'revoked' | 'none';

/** Status kartu siswa: QR dan RFID dikelola terpisah (ADR-038, ADR-072). */
export function StudentCardBadges({
    qrIssuedAt,
    rfidIssuedAt,
    rfidRevokedAt = null,
    rfidStatus = rfidIssuedAt ? 'active' : 'none',
}: {
    qrIssuedAt: string | null;
    rfidIssuedAt: string | null;
    rfidRevokedAt?: string | null;
    rfidStatus?: RfidCardStatus;
}) {
    if (!qrIssuedAt && rfidStatus === 'none') {
        return <StatusBadge variant="muted">Belum ada</StatusBadge>;
    }

    return (
        <div className="flex flex-wrap justify-center gap-1">
            {rfidStatus === 'active' && rfidIssuedAt && (
                <StatusBadge variant="success">
                    RFID Aktif ({rfidIssuedAt})
                </StatusBadge>
            )}
            {rfidStatus === 'revoked' && (
                <StatusBadge variant="warning">
                    {rfidRevokedAt
                        ? `RFID Dicabut (${rfidRevokedAt})`
                        : 'RFID Dicabut'}
                </StatusBadge>
            )}
            {qrIssuedAt && (
                <StatusBadge variant="default">QR ({qrIssuedAt})</StatusBadge>
            )}
        </div>
    );
}
