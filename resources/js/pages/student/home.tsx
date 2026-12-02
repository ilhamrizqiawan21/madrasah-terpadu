import { Head, router } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { formatRupiah } from '@/lib/format';
import { logout } from '@/routes';

type Props = {
    name: string;
    student: { nis: string; unit: string; classroom: string | null } | null;
    applicant: {
        registration_number: string;
        wave: string;
        unit: string;
        form_fee: number;
        paid: boolean;
        decision: string;
        converted: boolean;
    } | null;
};

function Row({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex items-center justify-between gap-4 py-2 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium">{children}</dd>
        </div>
    );
}

export default function StudentHome({ name, student, applicant }: Props) {
    return (
        <>
            <Head title="Beranda siswa" />
            <div className="flex flex-col gap-4">
                <div>
                    <p className="text-sm text-muted-foreground">
                        Selamat datang,
                    </p>
                    <h2 className="text-lg font-semibold">{name}</h2>
                </div>

                {student ? (
                    <dl className="divide-y divide-border">
                        <Row label="NIS">{student.nis}</Row>
                        <Row label="Unit">{student.unit}</Row>
                        <Row label="Kelas">
                            {student.classroom ?? 'Belum ditempatkan'}
                        </Row>
                    </dl>
                ) : null}

                {applicant && !student ? (
                    <dl className="divide-y divide-border">
                        <Row label="Nomor pendaftaran">
                            {applicant.registration_number}
                        </Row>
                        <Row label="Gelombang">{applicant.wave}</Row>
                        <Row label="Biaya formulir">
                            {applicant.paid ? (
                                <StatusBadge variant="success">
                                    Lunas
                                </StatusBadge>
                            ) : (
                                <span>
                                    <StatusBadge variant="attention">
                                        Belum bayar
                                    </StatusBadge>{' '}
                                    <span className="tabular-nums">
                                        {formatRupiah(applicant.form_fee)}
                                    </span>
                                </span>
                            )}
                        </Row>
                        <Row label="Hasil seleksi">{applicant.decision}</Row>
                    </dl>
                ) : null}

                {!student && !applicant ? (
                    <p className="text-sm text-muted-foreground">
                        Belum ada data yang terhubung dengan akun ini.
                    </p>
                ) : null}

                <Button
                    variant="outline"
                    onClick={() => router.post(logout.url())}
                >
                    <LogOut /> Keluar
                </Button>
            </div>
        </>
    );
}

StudentHome.layout = (page: React.ReactNode) => (
    <AuthLayout
        title="Beranda siswa"
        description="Status pendaftaran dan data siswa"
    >
        {page}
    </AuthLayout>
);
