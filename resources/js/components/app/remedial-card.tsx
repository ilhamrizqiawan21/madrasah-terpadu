import { BookCheck } from 'lucide-react';
import { StatusBadge } from '@/components/app/status-badge';
import { formatDate } from '@/lib/format';

export type StudentRemedialItem = {
    id: number;
    subject: string;
    component_label: string;
    method_label: string;
    scheduled_on: string | null;
    status: string;
    status_label: string;
    applied_score: string | null;
    scored_at: string | null;
};

export function RemedialCard({ items }: { items: StudentRemedialItem[] }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <section
            aria-label="Remedial"
            className="rounded-lg border border-border bg-card p-4 shadow-xs"
        >
            <h3 className="mb-3 flex items-center gap-2 text-sm font-semibold">
                <BookCheck className="size-4 text-primary" />
                Remedial
            </h3>
            <ul className="divide-y divide-border">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0"
                    >
                        <div className="min-w-0">
                            <p className="truncate text-sm font-medium">
                                {item.subject}
                            </p>
                            <p className="truncate text-xs text-muted-foreground">
                                {item.component_label} · {item.method_label}
                                {item.scheduled_on
                                    ? ` · ${formatDate(item.scheduled_on)}`
                                    : ''}
                            </p>
                        </div>
                        <div className="shrink-0 text-right">
                            <StatusBadge
                                variant={
                                    item.status === 'dinilai'
                                        ? 'success'
                                        : 'attention'
                                }
                            >
                                {item.status === 'dinilai' &&
                                item.applied_score !== null
                                    ? `Nilai ${item.applied_score}`
                                    : 'Terjadwal'}
                            </StatusBadge>
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}
