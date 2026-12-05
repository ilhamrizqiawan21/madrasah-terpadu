import { Link, usePage } from '@inertiajs/react';
import { BookOpen, CalendarDays, Home, Star, User } from 'lucide-react';
import type { ReactNode } from 'react';
import StudentAssignmentController from '@/actions/App/Http/Controllers/Student/AssignmentController';
import StudentHomeController from '@/actions/App/Http/Controllers/Student/HomeController';
import StudentPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import StudentPointController from '@/actions/App/Http/Controllers/Student/PointController';
import StudentScheduleController from '@/actions/App/Http/Controllers/Student/ScheduleController';
import { cn } from '@/lib/utils';

export type StudentLayoutStudent = {
    id: number;
    name: string;
    nis: string;
    nisn: string | null;
    unit: string;
    classroom: string | null;
    homeroom_teacher?: string | null;
};

export type StudentFeatureFlags = {
    lesson_schedule: boolean;
    behavior: boolean;
    quran: boolean;
    attendance: boolean;
};

type SharedProps = {
    name: string;
    branding?: {
        appName: string;
        foundationName: string;
        logoUrl: string | null;
    };
    student?: StudentLayoutStudent | null;
    studentFeatures?: StudentFeatureFlags;
};

type StudentLayoutProps = {
    title?: string;
    children: ReactNode;
};

export default function StudentLayout({ title, children }: StudentLayoutProps) {
    const page = usePage<SharedProps>();
    const { name, branding, student } = page.props;
    const studentFeatures = page.props.studentFeatures ?? {
        lesson_schedule: true,
        behavior: true,
        quran: true,
        attendance: true,
    };
    const currentPath = page.url.split('?')[0];
    const appName = branding?.appName || name;
    const navItems = [
        {
            key: 'home',
            label: 'Beranda',
            href: StudentHomeController.url(),
            icon: Home,
            active: currentPath === '/siswa',
        },
        {
            key: 'assignments',
            label: 'Tugas',
            href: StudentAssignmentController.index.url(),
            icon: BookOpen,
            active: currentPath.startsWith('/siswa/tugas'),
        },
        ...(studentFeatures.lesson_schedule
            ? [
                  {
                      key: 'schedule',
                      label: 'Jadwal',
                      href: StudentScheduleController.url(),
                      icon: CalendarDays,
                      active: currentPath.startsWith('/siswa/jadwal'),
                  },
              ]
            : []),
        ...(studentFeatures.behavior
            ? [
                  {
                      key: 'points',
                      label: 'Poin',
                      href: StudentPointController.url(),
                      icon: Star,
                      active: currentPath.startsWith('/siswa/poin'),
                  },
              ]
            : []),
        {
            key: 'account',
            label: 'Akun',
            href: StudentPortalController.account.url(),
            icon: User,
            active: currentPath.startsWith('/siswa/akun'),
        },
    ];

    return (
        <div className="min-h-screen bg-background text-foreground">
            <div className="mx-auto flex min-h-screen max-w-5xl flex-col">
                <header className="sticky top-0 z-20 border-b border-border bg-card px-4 py-3 lg:px-6">
                    <div className="flex items-center justify-between gap-4">
                        <div className="min-w-0">
                            <div className="truncate text-xs text-muted-foreground">
                                {student?.unit ?? appName}
                            </div>
                            {title ? (
                                <h1 className="truncate text-base font-semibold">
                                    {title}
                                </h1>
                            ) : null}
                        </div>

                        <nav
                            aria-label="Navigasi siswa"
                            className="hidden shrink-0 items-center gap-1 lg:flex"
                        >
                            {navItems.map((item) => {
                                const Icon = item.icon;

                                return (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        aria-current={
                                            item.active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex min-h-11 items-center gap-2 rounded-md px-3 text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                            item.active
                                                ? 'bg-primary/10 font-semibold text-primary'
                                                : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                        )}
                                    >
                                        <Icon
                                            className="size-4"
                                            strokeWidth={item.active ? 2 : 1.75}
                                        />
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>
                </header>

                <main className="flex-1 px-4 pt-4 pb-24 lg:px-6 lg:pb-8">
                    {children}
                </main>

                <nav
                    aria-label="Navigasi siswa"
                    className="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card lg:hidden"
                >
                    <div className="mx-auto grid max-w-xl grid-cols-5">
                        {navItems.map((item) => {
                            const Icon = item.icon;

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
                                    {item.active ? (
                                        <span
                                            aria-hidden
                                            className="absolute top-0 h-0.5 w-8 rounded-full bg-primary"
                                        />
                                    ) : null}
                                    <Icon
                                        className="size-5"
                                        strokeWidth={item.active ? 2 : 1.75}
                                    />
                                    <span>{item.label}</span>
                                </Link>
                            );
                        })}
                    </div>
                </nav>
            </div>
        </div>
    );
}
