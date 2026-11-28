import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Accent } from '@/components/app/accent';
import { accentClass } from '@/components/app/accent';
import { cn } from '@/lib/utils';

type PageHeaderProps = {
    title: string;
    description?: string;
    actions?: ReactNode;
    className?: string;
    /** Ikon modul berwarna di samping judul (ADR-032). */
    icon?: LucideIcon;
    accent?: Accent;
};

export function PageHeader({
    title,
    description,
    actions,
    className,
    icon: Icon,
    accent = 'teal',
}: PageHeaderProps) {
    return (
        <div
            className={cn(
                'flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between',
                className,
            )}
        >
            <div className="flex min-w-0 items-start gap-3">
                {Icon && (
                    <span
                        aria-hidden
                        className={cn(
                            'mt-0.5 hidden size-10 shrink-0 place-items-center rounded-xl sm:grid',
                            accentClass[accent].chip,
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
                <div className="flex shrink-0 flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </div>
    );
}
