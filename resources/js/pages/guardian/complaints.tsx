import { Head, useForm } from '@inertiajs/react';
import { MessageSquareWarning } from 'lucide-react';
import type { FormEvent } from 'react';
import ComplaintController from '@/actions/App/Http/Controllers/Guardian/ComplaintController';
import { EmptyState } from '@/components/app/empty-state';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import GuardianLayout from '@/layouts/guardian-layout';
import { formatDate } from '@/lib/format';

type Ticket = {
    id: number;
    code: string;
    category: string;
    subject: string;
    description: string;
    status: 'open' | 'in_progress' | 'resolved' | 'closed';
    status_label: string;
    response: string | null;
    created_at: string;
    responded_at: string | null;
};

type Props = {
    tickets: Ticket[];
    categoryOptions: { value: string; label: string }[];
};

const statusVariant: Record<Ticket['status'], StatusBadgeVariant> = {
    open: 'attention',
    in_progress: 'default',
    resolved: 'success',
    closed: 'muted',
};

export default function GuardianComplaints({
    tickets,
    categoryOptions,
}: Props) {
    const form = useForm({
        category: categoryOptions[0]?.value ?? 'lainnya',
        subject: '',
        description: '',
    });

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.post(ComplaintController.store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset('subject', 'description'),
        });
    };

    return (
        <GuardianLayout title="Pengaduan">
            <Head title="Pengaduan" />

            <div className="space-y-5">
                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-xl border border-border bg-card p-4 shadow-xs"
                >
                    <div>
                        <h1 className="text-base font-semibold text-foreground">
                            Sampaikan pengaduan atau saran
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Pengaduan dibaca pihak sekolah. Tanggapannya muncul
                            di halaman ini.
                        </p>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="complaint-category">Kategori</Label>
                        <Select
                            value={form.data.category}
                            onValueChange={(value) =>
                                form.setData('category', value)
                            }
                        >
                            <SelectTrigger
                                id="complaint-category"
                                className="min-h-11"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {categoryOptions.map((option) => (
                                    <SelectItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.category} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="complaint-subject">Judul</Label>
                        <Input
                            id="complaint-subject"
                            className="min-h-11"
                            maxLength={160}
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                        />
                        <InputError message={form.errors.subject} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="complaint-description">Uraian</Label>
                        <Textarea
                            id="complaint-description"
                            rows={4}
                            maxLength={2000}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                        />
                        <InputError message={form.errors.description} />
                    </div>

                    <Button
                        type="submit"
                        className="min-h-11 w-full"
                        disabled={form.processing}
                    >
                        Kirim pengaduan
                    </Button>
                </form>

                <section className="space-y-2">
                    <h2 className="text-sm font-semibold text-foreground">
                        Pengaduan saya
                    </h2>
                    {tickets.length === 0 ? (
                        <EmptyState
                            icon={MessageSquareWarning}
                            title="Belum ada pengaduan"
                            description="Pengaduan yang Anda kirim akan tercatat di sini."
                        />
                    ) : (
                        <ul className="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                            {tickets.map((t) => (
                                <li
                                    key={t.id}
                                    className="space-y-1.5 p-4 text-sm"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <p className="font-medium text-foreground">
                                            {t.subject}
                                        </p>
                                        <StatusBadge
                                            variant={statusVariant[t.status]}
                                        >
                                            {t.status_label}
                                        </StatusBadge>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {t.code} · {t.category} ·{' '}
                                        {formatDate(t.created_at)}
                                    </p>
                                    <p className="whitespace-pre-line text-muted-foreground">
                                        {t.description}
                                    </p>
                                    {t.response && (
                                        <div className="rounded-lg border border-primary/20 bg-primary/5 p-3">
                                            <p className="text-xs font-medium text-primary">
                                                Tanggapan sekolah
                                            </p>
                                            <p className="mt-1 whitespace-pre-line text-foreground">
                                                {t.response}
                                            </p>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </GuardianLayout>
    );
}
