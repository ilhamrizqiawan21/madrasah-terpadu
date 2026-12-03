import { Head, Link, router } from '@inertiajs/react';
import { KeyRound, LogOut } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';
import { logout } from '@/routes';
import { edit as editSecurity } from '@/routes/security';

type Props = {
    applicant: PortalApplicantHeader;
    account: {
        name: string;
        username: string;
    };
};

export default function StudentPortalAccount({ applicant, account }: Props) {
    return (
        <StudentPortalLayout applicant={applicant} title="Akun">
            <Head title="Akun Calon Siswa" />

            <div className="space-y-4">
                <section className="divide-y divide-border rounded-lg border border-border bg-card px-4 shadow-xs">
                    <div className="flex items-center justify-between gap-4 py-3 text-sm">
                        <span className="text-muted-foreground">Nama</span>
                        <span className="font-medium">{account.name}</span>
                    </div>
                    <div className="flex items-center justify-between gap-4 py-3 text-sm">
                        <span className="text-muted-foreground">Username</span>
                        <span className="font-medium">{account.username}</span>
                    </div>
                    <div className="flex items-center justify-between gap-4 py-3 text-sm">
                        <span className="text-muted-foreground">
                            Nomor pendaftaran
                        </span>
                        <span className="font-medium tabular-nums">
                            {applicant.registration_number}
                        </span>
                    </div>
                    <div className="flex items-center justify-between gap-4 py-3 text-sm">
                        <span className="text-muted-foreground">Gelombang</span>
                        <span className="font-medium">
                            {applicant.unit} · {applicant.wave}
                        </span>
                    </div>
                </section>

                <div className="space-y-2">
                    <Button asChild variant="outline" className="w-full">
                        <Link href={editSecurity.url()}>
                            <KeyRound />
                            Ubah kata sandi
                        </Link>
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        className="w-full text-destructive hover:text-destructive"
                        onClick={() => router.post(logout.url())}
                    >
                        <LogOut />
                        Keluar
                    </Button>
                </div>
            </div>
        </StudentPortalLayout>
    );
}

StudentPortalAccount.layout = (page: ReactNode) => page;
