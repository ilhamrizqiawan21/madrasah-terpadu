import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Copy,
    PlugZap,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import SystemSettingController from '@/actions/App/Http/Controllers/Admin/SystemSettingController';
import { SettingsShell } from '@/components/app/settings-shell';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatRupiah } from '@/lib/format';

type Props = {
    midtrans: {
        is_production: boolean;
        configured: boolean;
        problems: string[];
        webhook_url: string;
        methods: string[];
        order_expiry_hours: number;
        min_top_up: number;
        max_top_up: number;
        overpayment_to_wallet: boolean;
    };
    webhooks: {
        last_received_at: string | null;
        last_valid: boolean | null;
        last_24h: number;
        invalid_24h: number;
        unknown_24h: number;
    };
};

const dateTime = (iso: string): string =>
    new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Makassar',
    }).format(new Date(iso)) + ' WITA';

function Section({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-lg border border-border bg-card p-5 shadow-xs">
            <h2 className="font-medium">{title}</h2>
            {description && (
                <p className="mt-0.5 text-sm text-muted-foreground">
                    {description}
                </p>
            )}
            <div className="mt-4">{children}</div>
        </section>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border/70 py-2.5 last:border-0">
            <span className="text-sm text-muted-foreground">{label}</span>
            <span className="text-sm font-medium">{children}</span>
        </div>
    );
}

export default function PaymentGatewaySettings({ midtrans, webhooks }: Props) {
    const [testing, setTesting] = useState(false);
    const healthy = midtrans.configured && midtrans.problems.length === 0;

    const copyWebhook = async (): Promise<void> => {
        try {
            await navigator.clipboard.writeText(midtrans.webhook_url);
            toast.success('URL notifikasi disalin.');
        } catch {
            toast.error('Gagal menyalin. Salin manual dari kotak di atas.');
        }
    };

    return (
        <SettingsShell
            title="Payment Gateway"
            description="Pembayaran online wali murid lewat Midtrans: tagihan sekolah dan isi saldo kantin."
            wide
            actions={
                <Button
                    variant="outline"
                    disabled={testing || !midtrans.configured}
                    onClick={() =>
                        router.post(
                            SystemSettingController.testGateway.url(),
                            {},
                            {
                                preserveScroll: true,
                                onStart: () => setTesting(true),
                                onFinish: () => setTesting(false),
                            },
                        )
                    }
                >
                    {testing ? (
                        <Spinner />
                    ) : (
                        <PlugZap className="size-4" strokeWidth={1.75} />
                    )}
                    Tes koneksi
                </Button>
            }
        >
            <Head title="Payment Gateway" />

            <div
                className={
                    healthy
                        ? 'flex items-start gap-3 rounded-lg border border-success/30 bg-success/5 p-4'
                        : 'flex items-start gap-3 rounded-lg border border-destructive/30 bg-destructive/5 p-4'
                }
            >
                {healthy ? (
                    <ShieldCheck
                        className="mt-0.5 size-5 shrink-0 text-success"
                        strokeWidth={1.75}
                    />
                ) : (
                    <AlertTriangle
                        className="mt-0.5 size-5 shrink-0 text-destructive"
                        strokeWidth={1.75}
                    />
                )}
                <div className="space-y-1">
                    <p className="font-medium">
                        {healthy
                            ? `Siap menerima pembayaran ${midtrans.is_production ? 'nyata' : 'uji coba'}`
                            : 'Pembayaran online belum siap'}
                    </p>
                    {healthy ? (
                        <p className="text-sm text-muted-foreground">
                            Konfigurasi konsisten. Gunakan Tes koneksi untuk
                            memastikan server Midtrans terjangkau.
                        </p>
                    ) : (
                        <ul className="list-disc space-y-0.5 pl-4 text-sm">
                            {midtrans.problems.map((p) => (
                                <li key={p}>{p}</li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Section title="Koneksi">
                    <Row label="Mode layanan">
                        <StatusBadge
                            variant={
                                midtrans.is_production ? 'success' : 'warning'
                            }
                        >
                            {midtrans.is_production
                                ? 'Produksi (uang nyata)'
                                : 'Uji coba (sandbox)'}
                        </StatusBadge>
                    </Row>
                    <Row label="Kunci akses">
                        <span className="inline-flex items-center gap-1.5">
                            {midtrans.configured ? (
                                <>
                                    <CheckCircle2 className="size-4 text-success" />
                                    Terpasang
                                </>
                            ) : (
                                <>
                                    <XCircle className="size-4 text-destructive" />
                                    Belum dipasang
                                </>
                            )}
                        </span>
                    </Row>
                    <Row label="Masa berlaku tautan bayar">
                        {midtrans.order_expiry_hours} jam
                    </Row>
                </Section>

                <Section
                    title="Notifikasi pembayaran (webhook)"
                    description="Midtrans mengirim status pembayaran ke alamat ini. Status tagihan hanya berubah dari notifikasi yang lolos verifikasi."
                >
                    <div className="flex items-stretch gap-2">
                        <code className="flex-1 rounded-md bg-muted px-3 py-2 font-mono text-xs break-all">
                            {midtrans.webhook_url}
                        </code>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={copyWebhook}
                            aria-label="Salin URL notifikasi"
                        >
                            <Copy className="size-4" strokeWidth={1.75} />
                        </Button>
                    </div>
                    <div className="mt-3">
                        <Row label="Notifikasi terakhir">
                            {webhooks.last_received_at ? (
                                <span className="inline-flex items-center gap-1.5">
                                    {dateTime(webhooks.last_received_at)}
                                    <StatusBadge
                                        variant={
                                            webhooks.last_valid
                                                ? 'success'
                                                : 'destructive'
                                        }
                                    >
                                        {webhooks.last_valid
                                            ? 'Terverifikasi'
                                            : 'Tanda tangan salah'}
                                    </StatusBadge>
                                </span>
                            ) : (
                                <span className="text-muted-foreground">
                                    Belum pernah diterima
                                </span>
                            )}
                        </Row>
                        <Row label="Diterima 24 jam terakhir">
                            {webhooks.last_24h}
                        </Row>
                        <Row label="Ditolak (tanda tangan salah)">
                            <span
                                className={
                                    webhooks.invalid_24h > 0
                                        ? 'text-destructive'
                                        : undefined
                                }
                            >
                                {webhooks.invalid_24h}
                            </span>
                        </Row>
                        <Row label="Order tidak dikenal (diabaikan)">
                            {webhooks.unknown_24h}
                        </Row>
                    </div>
                </Section>

                <Section
                    title="Metode pembayaran wali"
                    description="Ditampilkan di halaman bayar Midtrans. Metode juga harus aktif di dasbor Midtrans."
                >
                    <div className="flex flex-wrap gap-2">
                        {midtrans.methods.map((m) => (
                            <span
                                key={m}
                                className="rounded-md border border-border bg-muted/40 px-2.5 py-1 text-sm"
                            >
                                {m}
                            </span>
                        ))}
                    </div>
                </Section>

                <Section title="Aturan pembayaran">
                    <Row label="Tagihan yang bisa dibayar online">
                        Belum dicicil, dibayar penuh
                    </Row>
                    <Row label="Tagihan yang sudah dicicil">
                        Dilunasi di kasir sekolah
                    </Row>
                    <Row label="Isi saldo kantin">
                        {formatRupiah(midtrans.min_top_up)} –{' '}
                        {formatRupiah(midtrans.max_top_up)}
                    </Row>
                    <Row label="Kelebihan bayar">
                        {midtrans.overpayment_to_wallet
                            ? 'Masuk saldo kantin siswa'
                            : 'Ditinjau & dikembalikan bendahara'}
                    </Row>
                </Section>
            </div>

            <Section
                title="Panduan dasbor Midtrans"
                description="Lakukan sekali oleh pengelola akun Midtrans sekolah."
            >
                <ol className="list-decimal space-y-1.5 pl-5 text-sm">
                    <li>
                        Aktifkan metode pembayaran di atas pada menu{' '}
                        <em>Settings → Payment</em> dasbor Midtrans.
                    </li>
                    <li>
                        Alamat notifikasi dikirim otomatis bersama setiap
                        transaksi dari aplikasi ini. Selama aplikasi lama masih
                        menerima pembayaran, <strong>jangan ubah</strong> URL
                        notifikasi di dasbor.
                    </li>
                    <li>
                        Setelah aplikasi lama berhenti menerima pembayaran, isi{' '}
                        <em>Payment Notification URL</em> di dasbor dengan
                        alamat webhook di atas.
                    </li>
                    <li>
                        Sesudah perubahan apa pun, tekan{' '}
                        <strong>Tes koneksi</strong> dan pastikan notifikasi
                        terakhir berstatus terverifikasi.
                    </li>
                </ol>
            </Section>
        </SettingsShell>
    );
}

PaymentGatewaySettings.layout = (page: ReactNode) => page;
