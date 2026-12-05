import { Link, usePage } from '@inertiajs/react';
import {
    FileUp,
    Home,
    LockKeyhole,
    Megaphone,
    ReceiptText,
    User,
} from 'lucide-react';
import type { ReactNode } from 'react';
import HomeController from '@/actions/App/Http/Controllers/Student/HomeController';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { cn } from '@/lib/utils';

export type PortalApplicantHeader = {
    id: number;
    name: string;
    registration_number: string;
    unit: string;
    wave: string;
    flow?: string;
    academic_year: string;
    status: string;
    converted: boolean;
    access?: { documents: boolean; announcements: boolean };
};

type SharedProps = {
    name: string;
    branding?: {
        appName: string;
        foundationName: string;
        logoUrl: string | null;
    };
};

type StudentPortalLayoutProps = {
    title?: string;
    applicant: PortalApplicantHeader;
    children: ReactNode;
};

export default function StudentPortalLayout({
    title,
    applicant,
    children,
}: StudentPortalLayoutProps) {
    const page = usePage<SharedProps>();
    const currentPath = page.url.split('?')[0];
    const appName = page.props.branding?.appName || page.props.name;
    const subtitle = `${applicant.unit} · ${appName}`;

    const navItems = [
        {
            key: 'home',
            label: 'Beranda',
            href: HomeController.url(),
            icon: Home,
            active: currentPath === '/siswa',
        },
        {
            key: 'documents',
            label: 'Berkas',
            href: PpdbPortalController.documents.url(),
            icon: FileUp,
            active: currentPath.startsWith('/siswa/berkas'),
        },
        {
            key: 'billing',
            label: 'Tagihan',
            href: PpdbPortalController.billing.url(),
            icon: ReceiptText,
            active: currentPath.startsWith('/siswa/tagihan'),
        },
        {
            key: 'announcements',
            label: 'Pengumuman',
            href: PpdbPortalController.announcements.url(),
            icon: Megaphone,
            active: currentPath.startsWith('/siswa/pengumuman'),
        },
        {
            key: 'account',
            label: 'Akun',
            href: PpdbPortalController.account.url(),
            icon: User,
            active: currentPath.startsWith('/siswa/akun'),
        },
    ];

    return (
        <div className="min-h-screen bg-background text-foreground">
            <div className="mx-auto flex min-h-screen max-w-xl flex-col">
                <header className="sticky top-0 z-20 border-b border-border bg-card px-4 py-3">
                    <div className="flex items-center justify-between gap-3">
                        <div className="min-w-0 flex-1">
                            <div className="truncate text-xs text-muted-foreground">
                                {subtitle}
                            </div>
                            <h1 className="text-base font-semibold break-words">
                                {title ??
                                    `PPDB ${applicant.academic_year} · ${applicant.wave}`}
                            </h1>
                        </div>
                        <span className="shrink-0 rounded-md border border-border bg-muted px-2 py-0.5 text-xs font-medium text-foreground tabular-nums">
                            {applicant.registration_number}
                        </span>
                    </div>
                </header>

                <main className="flex-1 px-4 pt-4 pb-24">{children}</main>

                <nav
                    aria-label="Menu portal calon siswa"
                    className="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card"
                >
                    <div className="mx-auto grid max-w-xl grid-cols-5">
                        {[...navItems]
                            .sort(
                                (a, b) =>
                                    [
                                        'home',
                                        'billing',
                                        'announcements',
                                        'documents',
                                        'account',
                                    ].indexOf(a.key) -
                                    [
                                        'home',
                                        'billing',
                                        'announcements',
                                        'documents',
                                        'account',
                                    ].indexOf(b.key),
                            )
                            .map((item) => {
                                const Icon = item.icon;
                                const locked =
                                    (item.key === 'documents' &&
                                        applicant.access?.documents ===
                                            false) ||
                                    (item.key === 'announcements' &&
                                        applicant.access?.announcements ===
                                            false);

                                if (locked) {
                                    return (
                                        <span
                                            key={item.key}
                                            aria-disabled="true"
                                            title={
                                                item.key === 'documents'
                                                    ? 'Terbuka setelah uang pangkal lunas'
                                                    : 'Menunggu pengumuman hasil seleksi'
                                            }
                                            className="flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-2 text-xs text-muted-foreground opacity-60"
                                        >
                                            <LockKeyhole className="size-5" />
                                            <span>{item.label}</span>
                                        </span>
                                    );
                                }

                                return (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        aria-current={
                                            item.active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'relative flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-2 text-xs transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                            item.active
                                                ? 'font-semibold text-foreground'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {item.active && (
                                            <span
                                                aria-hidden
                                                className="absolute top-0 h-0.5 w-8 rounded-full bg-primary"
                                            />
                                        )}
                                        <Icon
                                            className="size-5"
                                            strokeWidth={item.active ? 2 : 1.75}
                                        />
                                        <span className="truncate">
                                            {item.label}
                                        </span>
                                    </Link>
                                );
                            })}
                    </div>
                </nav>
            </div>
        </div>
    );
}
