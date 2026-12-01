import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Accent } from '@/components/app/accent';
import { accentClass } from '@/components/app/accent';
import { groupAccents, groupIcons, useActiveNavGroup } from '@/lib/staff-nav';
import { cn } from '@/lib/utils';

type PageHeaderProps = {
    title: string;
    description?: string;
    actions?: ReactNode;
    className?: string;
    /**
     * Ikon modul berwarna di samping judul (ADR-032). Tanpa ikon, judul memakai ikon dan warna
     * grup menu staf yang memuat halaman ini; di luar area staf tidak ada ikon.
     */
    icon?: LucideIcon;
    accent?: Accent;
};

export function PageHeader({
    title,
    description,
    actions,
    className,
    icon,
    accent,
}: PageHeaderProps) {
    const group = useActiveNavGroup();
    const Icon = icon ?? (group ? groupIcons[group.icon ?? ''] : undefined);
    const tone =
        accent ?? (group ? groupAccents[group.key] : undefined) ?? 'teal';
    return (
        <div
            className={cn(
                // Baris boleh melipat: bila judul + aksi tidak muat, aksi turun ke baris berikutnya
                // alih-alih menekan judul sampai terlipat per kata.
                'flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between',
                className,
            )}
        >
            <div className="flex min-w-0 items-start gap-3 sm:min-w-64 sm:flex-1">
                {Icon && (
                    <span
                        aria-hidden
                        className={cn(
                            'mt-0.5 hidden size-10 shrink-0 place-items-center rounded-xl sm:grid',
                            accentClass[tone].chip,
                        )}
                    >
                        <Icon className="size-5" strokeWidth={1.75} />
                    </span>
                )}
                <div className="min-w-0 space-y-1">
                    <h1 className="text-xl font-semibold tracking-tight text-foreground sm:text-2xl">
                        {title}
                    </h1>
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
            </div>
            {actions && (
                <div className="flex max-w-full flex-wrap items-center gap-2 sm:justify-end">
                    {actions}
                </div>
            )}
        </div>
    );
}
