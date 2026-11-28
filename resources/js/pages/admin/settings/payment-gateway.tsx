import { Head } from '@inertiajs/react';
import { CheckCircle2, XCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import { SettingsShell } from '@/components/app/settings-shell';
import { StatusBadge } from '@/components/app/status-badge';

type Props = {
    midtrans: {
        mode: string;
        is_production: boolean;
        server_key_configured: boolean;
        client_key_configured: boolean;
        overpayment_to_wallet: boolean;
        webhook_url: string;
    };
};

export default function PaymentGatewaySettings({ midtrans }: Props) {
    return (
        <SettingsShell
            title="Payment Gateway (Midtrans)"
            description="Status koneksi Midtrans Snap dan webhook pembayaran online. Kunci rahasia diatur melalui berkas .env server."
        >
            <Head title="Midtrans" />

            <div className="space-y-4 rounded-lg border bg-card p-5">
                <div className="flex items-center justify-between border-b pb-3">
                    <div>
                        <div className="text-sm font-medium">Mode Layanan</div>
                        <div className="text-xs text-muted-foreground">
                            Menentukan transaksi uji coba atau produksi nyata.
                        </div>
                    </div>
                    <StatusBadge
                        variant={midtrans.is_production ? 'success' : 'warning'}
                    >
                        {midtrans.mode}
                    </StatusBadge>
                </div>

                <div className="flex items-center justify-between border-b pb-3">
                    <div className="text-sm font-medium">Server Key</div>
                    <div className="flex items-center gap-1.5 text-sm">
                        {midtrans.server_key_configured ? (
                            <>
                                <CheckCircle2 className="size-4 text-success" />
                                <span>Terpasang</span>
                            </>
                        ) : (
                            <>
                                <XCircle className="size-4 text-destructive" />
                                <span className="text-muted-foreground">
                                    Belum diisi di .env
                                </span>
                            </>
                        )}
                    </div>
                </div>

                <div className="flex items-center justify-between border-b pb-3">
                    <div className="text-sm font-medium">Client Key</div>
                    <div className="flex items-center gap-1.5 text-sm">
                        {midtrans.client_key_configured ? (
                            <>
                                <CheckCircle2 className="size-4 text-success" />
                                <span>Terpasang</span>
                            </>
                        ) : (
                            <>
                                <XCircle className="size-4 text-destructive" />
                                <span className="text-muted-foreground">
                                    Belum diisi di .env
                                </span>
                            </>
                        )}
                    </div>
                </div>

                <div className="flex items-center justify-between border-b pb-3">
                    <div>
                        <div className="text-sm font-medium">
                            Kelebihan Bayar ke Saldo Kantin
                        </div>
                        <div className="text-xs text-muted-foreground">
                            Otomatis masuk dompet siswa jika nominal bayar
                            berlebih.
                        </div>
                    </div>
                    <StatusBadge
                        variant={
                            midtrans.overpayment_to_wallet ? 'success' : 'muted'
                        }
                    >
                        {midtrans.overpayment_to_wallet ? 'Aktif' : 'Nonaktif'}
                    </StatusBadge>
                </div>

                <div className="space-y-1">
                    <div className="text-sm font-medium">
                        URL Notifikasi Webhook
                    </div>
                    <div className="rounded bg-muted px-3 py-2 font-mono text-xs break-all">
                        {midtrans.webhook_url}
                    </div>
                </div>
            </div>
        </SettingsShell>
    );
}

PaymentGatewaySettings.layout = (page: ReactNode) => page;
