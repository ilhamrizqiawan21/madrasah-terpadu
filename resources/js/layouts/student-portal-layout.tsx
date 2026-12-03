import { Link, usePage } from '@inertiajs/react';
import { FileUp, Home, Megaphone, ReceiptText, User } from 'lucide-react';
import type { ReactNode } from 'react';
import HomeController from '@/actions/App/Http/Controllers/Student/HomeController';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { Toaster } from '@/components/ui/sonner';
import { cn } from '@/lib/utils';

export type PortalApplicantHeader = {
    id: number;
    name: string;
    registration_number: string;
    unit: string;
    wave: string;
    academic_year: string;
    status: string;
    converted: boolean;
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
    const appName = brandingName(page.props);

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
        <div className="min-h-svh bg-background text-foreground">
            <Toaster position="top-center" />
            <header className="sticky top-0 z-20 border-b border-primary/20 bg-primary text-primary-foreground shadow-xs">
                <div className="mx-auto flex max-w-lg items-center justify-between gap-3 px-4 py-3">
                    <div className="min-w-0">
                        <p className="truncate text-xs text-primary-foreground/80">
                            {appName}
                        </p>
                        <h1 className="truncate text-sm font-semibold">
                            {title ??
                                `PPDB ${applicant.academic_year} · ${applicant.wave}`}
                        </h1>
                    </div>
                    <span className="shrink-0 rounded-md bg-primary-foreground/15 px-2 py-0.5 text-xs font-medium tabular-nums">
                        {applicant.registration_number}
                    </span>
                </div>
            </header>

            <main className="mx-auto max-w-lg px-4 py-4 pb-24">{children}</main>

            <nav
                aria-label="Menu portal calon siswa"
                className="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card/95 backdrop-blur supports-[backdrop-filter]:bg-card/85"
            >
                <div className="mx-auto grid max-w-lg grid-cols-5">
                    {navItems.map((item) => {
                        const Icon = item.icon;

                        return (
                            <Link
                                key={item.key}
                                href={item.href}
                                aria-current={item.active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-14 flex-col items-center justify-center gap-1 px-1 py-1.5 text-[11px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    item.active
                                        ? 'text-primary'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon
                                    className={cn(
                                        'size-5',
                                        item.active && 'stroke-[2.2]',
                                    )}
                                />
                                <span className="truncate">{item.label}</span>
                            </Link>
                        );
                    })}
                </div>
            </nav>
        </div>
    );
}

function brandingName(props: SharedProps): string {
    return props.branding?.appName || props.name || 'Madrasah Terpadu';
}
