import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/** Kotak satu kelompok pengaturan: judul, penjelasan singkat, isi, dan tombol simpan di bawah. */
export function Panel({
    title,
    description,
    action,
    footer,
    children,
}: {
    title: string;
    description?: string;
    action?: ReactNode;
    footer?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="rounded-lg border border-border bg-card shadow-xs">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-border px-4 py-3">
                <div className="min-w-0 flex-1">
                    <h2 className="text-base font-semibold">{title}</h2>
                    {description ? (
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            {description}
                        </p>
                    ) : null}
                </div>
                {action}
            </div>
            <div className="p-4">{children}</div>
            {footer ? (
                <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border px-4 py-3">
                    {footer}
                </div>
            ) : null}
        </section>
    );
}

export function Field({
    id,
    label,
    hint,
    error,
    wide = false,
    children,
}: {
    id: string;
    label: string;
    hint?: string;
    error?: string;
    wide?: boolean;
    children: ReactNode;
}) {
    return (
        <div
            className={cn(
                'grid content-start gap-1.5',
                wide && 'sm:col-span-2',
            )}
        >
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint ? (
                <p className="text-xs text-muted-foreground">{hint}</p>
            ) : null}
            <InputError message={error} />
        </div>
    );
}
