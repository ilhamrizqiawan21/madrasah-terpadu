import { Head, Link } from '@inertiajs/react';
import { AlertCircle, Check, Phone } from 'lucide-react';
import type { ReactNode } from 'react';
import PpdbPortalController from '@/actions/App/Http/Controllers/Student/PpdbPortalController';
import { SelectionSchedule } from '@/components/ppdb/selection-schedule';
import type { SelectionPayload } from '@/components/ppdb/selection-schedule';
import { Button } from '@/components/ui/button';
import type { PortalApplicantHeader } from '@/layouts/student-portal-layout';
import StudentPortalLayout from '@/layouts/student-portal-layout';
import { cn } from '@/lib/utils';

type ActionNeeded = {
    title: string;
    description: string;
    action_label: string;
    target: 'documents' | 'billing' | 'announcements';
};

type TimelineStep = {
    step: number;
    title: string;
    meta: string;
    state: 'done' | 'now' | 'upcoming' | 'skip';
};

type Props = {
    applicant: PortalApplicantHeader;
    summary: {
        action_needed: ActionNeeded | null;
        timeline: TimelineStep[];
        contact: string | null;
    };
    selection?: SelectionPayload | null;
};

export default function StudentPortalHome({
    applicant,
    summary,
    selection = null,
}: Props) {
    const actionHref = (target: ActionNeeded['target']): string => {
        if (target === 'documents') {
            return PpdbPortalController.documents.url();
        }
        if (target === 'billing') {
            return PpdbPortalController.billing.url();
        }

        return PpdbPortalController.announcements.url();
    };

    return (
        <StudentPortalLayout applicant={applicant}>
            <Head title="Beranda Pendaftaran" />

            <div className="space-y-4">
                <div>
                    <h2 className="text-lg font-semibold">{applicant.name}</h2>
                    <p className="text-sm text-muted-foreground">
                        {applicant.registration_number} · {applicant.unit}
                    </p>
                </div>

                {summary.action_needed ? (
                    <section
                        aria-label="Perlu tindakan"
                        className="space-y-3 rounded-lg border border-amber-500/40 bg-amber-500/10 p-4"
                    >
                        <div className="flex min-w-0 items-start gap-2.5">
                            <AlertCircle className="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400" />
                            <div className="min-w-0">
                                <p className="text-sm font-semibold text-foreground">
                                    {summary.action_needed.title}
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    {summary.action_needed.description}
                                </p>
                            </div>
                        </div>
                        <Button asChild className="w-full">
                            <Link
                                href={actionHref(summary.action_needed.target)}
                            >
                                {summary.action_needed.action_label}
                            </Link>
                        </Button>
                    </section>
                ) : null}

                {selection && !selection.finished ? (
                    <SelectionSchedule
                        selection={selection}
                        bookUrl={PpdbPortalController.bookSession.url()}
                        billingHref={PpdbPortalController.billing.url()}
                    />
                ) : null}

                <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                    <h3 className="mb-3 text-sm font-semibold">Tahapan</h3>
                    <ol className="space-y-3">
                        {summary.timeline.map((item) => (
                            <li
                                key={item.step}
                                className="flex items-start gap-3"
                            >
                                <span
                                    aria-hidden="true"
                                    data-timeline-state={item.state}
                                    className={cn(
                                        'mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums',
                                        item.state === 'done' &&
                                            'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
                                        item.state === 'now' &&
                                            'bg-primary text-primary-foreground',
                                        item.state === 'upcoming' &&
                                            'bg-muted text-muted-foreground',
                                        item.state === 'skip' &&
                                            'border border-dashed border-border bg-muted/60 text-muted-foreground',
                                    )}
                                >
                                    {item.state === 'done' ? (
                                        <Check className="size-3.5" />
                                    ) : item.state === 'skip' ? (
                                        '–'
                                    ) : (
                                        item.step
                                    )}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <p
                                        className={cn(
                                            'text-sm font-medium',
                                            item.state === 'upcoming' &&
                                                'text-muted-foreground',
                                            item.state === 'skip' &&
                                                'text-muted-foreground',
                                        )}
                                    >
                                        {item.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.meta}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </section>

                {summary.contact ? (
                    <section className="rounded-lg border border-border bg-card p-4 shadow-xs">
                        <h3 className="mb-1 flex items-center gap-2 text-sm font-semibold">
                            <Phone className="size-4 text-primary" />
                            Narahubung panitia
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            {summary.contact}
                        </p>
                    </section>
                ) : null}
            </div>
        </StudentPortalLayout>
    );
}

StudentPortalHome.layout = (page: ReactNode) => page;
