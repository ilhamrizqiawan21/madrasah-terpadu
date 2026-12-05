import { Form, Head, router } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import type { ReactNode } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import StudentLayout from '@/layouts/student-layout';
import { logout } from '@/routes';

type Props = {
    student: {
        id: number;
        name: string;
        nis: string;
        nisn: string | null;
        unit: string;
        classroom: string | null;
        homeroom_teacher: string | null;
    };
    account: { username: string | null };
    passwordRules: string;
};

export default function StudentAccount({
    student,
    account,
    passwordRules,
}: Props) {
    return (
        <>
            <Head title="Akun siswa" />

            <div className="space-y-5">
                <section className="flex items-center gap-3 rounded-xl border border-border bg-card p-4 shadow-xs">
                    <div className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary/10 text-lg font-semibold text-primary">
                        {student.name
                            .split(' ')
                            .slice(0, 2)
                            .map((part) => part[0])
                            .join('')}
                    </div>
                    <div className="min-w-0">
                        <h2 className="truncate text-base font-semibold">
                            {student.name}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {account.username ?? student.nis}
                        </p>
                    </div>
                </section>

                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                    <h2 className="mb-2 text-sm font-semibold">Biodata</h2>
                    <dl className="divide-y divide-border text-sm">
                        <Info label="NIS">{student.nis}</Info>
                        <Info label="NISN">{student.nisn ?? '—'}</Info>
                        <Info label="Kelas">
                            {student.classroom ?? 'Belum ditempatkan'}
                        </Info>
                        <Info label="Wali kelas">
                            {student.homeroom_teacher ?? '—'}
                        </Info>
                    </dl>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Data biodata diubah melalui wali kelas atau admin
                        sekolah.
                    </p>
                </section>

                <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
                    <h2 className="mb-1 text-sm font-semibold">Ubah sandi</h2>
                    <p className="mb-4 text-xs text-muted-foreground">
                        Gunakan kata sandi yang mudah kamu ingat tetapi sulit
                        ditebak orang lain.
                    </p>
                    <Form
                        {...SecurityController.update.form()}
                        options={{ preserveScroll: true }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        className="space-y-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <Field
                                    id="current_password"
                                    label="Kata sandi saat ini"
                                    name="current_password"
                                    autoComplete="current-password"
                                    error={errors.current_password}
                                />
                                <Field
                                    id="password"
                                    label="Kata sandi baru"
                                    name="password"
                                    autoComplete="new-password"
                                    passwordRules={passwordRules}
                                    error={errors.password}
                                />
                                <Field
                                    id="password_confirmation"
                                    label="Ulangi kata sandi baru"
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                    passwordRules={passwordRules}
                                    error={errors.password_confirmation}
                                />
                                <Button
                                    disabled={processing}
                                    data-test="student-update-password-button"
                                >
                                    Simpan kata sandi
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                <Button
                    variant="outline"
                    className="w-full"
                    onClick={() => router.post(logout.url())}
                >
                    <LogOut className="size-4" />
                    Keluar
                </Button>
            </div>
        </>
    );
}

function Info({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-center justify-between gap-4 py-2">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium">{children}</dd>
        </div>
    );
}

function Field({
    id,
    label,
    name,
    autoComplete,
    passwordRules,
    error,
}: {
    id: string;
    label: string;
    name: string;
    autoComplete: string;
    passwordRules?: string;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <PasswordInput
                id={id}
                name={name}
                autoComplete={autoComplete}
                passwordrules={passwordRules}
                placeholder={label}
            />
            <InputError message={error} />
        </div>
    );
}

StudentAccount.layout = (page: ReactNode) => (
    <StudentLayout title="Akun">{page}</StudentLayout>
);
