import { Head } from '@inertiajs/react';
import { CalendarDays, ExternalLink } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import GuardianLayout from '@/layouts/guardian-layout';

type AgendaItem = {
    key: string;
    kind: 'event' | 'holiday';
    title: string;
    starts_on: string;
    ends_on: string | null;
    time_text: string | null;
    location: string | null;
    description: string | null;
};

type Post = {
    id: number;
    title: string;
    category: string;
    published_at: string | null;
    url: string;
};

type Props = { agenda: AgendaItem[]; posts: Post[] };

export default function GuardianAgenda({ agenda, posts }: Props) {
    return (
        <GuardianLayout title="Agenda & Pengumuman">
            <Head title="Agenda & Pengumuman" />

            <div className="space-y-6">
                <section aria-labelledby="agenda-title" className="space-y-3">
                    <h1
                        id="agenda-title"
                        className="text-lg font-semibold tracking-tight"
                    >
                        Agenda sekolah
                    </h1>
                    {agenda.length === 0 ? (
                        <EmptyState
                            icon={CalendarDays}
                            title="Belum ada agenda"
                            description="Agenda dan hari libur yang akan datang muncul di sini."
                        />
                    ) : (
                        <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                            {agenda.map((item) => (
                                <li key={item.key} className="flex gap-3 p-4">
                                    <div className="w-24 shrink-0 text-xs text-muted-foreground">
                                        <DateText value={item.starts_on} />
                                        {item.ends_on &&
                                            item.ends_on !== item.starts_on && (
                                                <>
                                                    {' – '}
                                                    <DateText
                                                        value={item.ends_on}
                                                    />
                                                </>
                                            )}
                                    </div>
                                    <div className="min-w-0 space-y-1">
                                        <p className="text-sm font-medium text-foreground">
                                            {item.title}
                                        </p>
                                        {item.kind === 'holiday' && (
                                            <StatusBadge variant="attention">
                                                Libur
                                            </StatusBadge>
                                        )}
                                        {(item.time_text || item.location) && (
                                            <p className="text-xs text-muted-foreground">
                                                {[item.time_text, item.location]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        )}
                                        {item.kind === 'event' &&
                                            item.description && (
                                                <p className="text-xs text-muted-foreground">
                                                    {item.description}
                                                </p>
                                            )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="posts-title" className="space-y-3">
                    <h2
                        id="posts-title"
                        className="text-lg font-semibold tracking-tight"
                    >
                        Pengumuman & berita
                    </h2>
                    {posts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada pengumuman.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                            {posts.map((post) => (
                                <li key={post.id}>
                                    <a
                                        href={post.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="flex items-start justify-between gap-3 p-4 transition-colors hover:bg-muted/50"
                                    >
                                        <span className="min-w-0">
                                            <span className="block text-sm font-medium text-foreground">
                                                {post.title}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {post.category}
                                                {post.published_at && (
                                                    <>
                                                        {' · '}
                                                        <DateText
                                                            value={
                                                                post.published_at
                                                            }
                                                        />
                                                    </>
                                                )}
                                            </span>
                                        </span>
                                        <ExternalLink
                                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                                            aria-hidden
                                        />
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </GuardianLayout>
    );
}
