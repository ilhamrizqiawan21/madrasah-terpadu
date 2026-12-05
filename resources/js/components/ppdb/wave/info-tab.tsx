import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { Field, Panel } from '@/components/ppdb/wave/panel';
import type { WaveDetail } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';

export function InfoTab({ wave }: { wave: WaveDetail }) {
    const [deleting, setDeleting] = useState<{
        id: number;
        title: string;
    } | null>(null);
    const form = useForm({ title: '', body: '' });
    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.post(PpdbController.storeAnnouncement.url(wave.id), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <div className="space-y-4">
            <form onSubmit={submit}>
                <Panel
                    title="Tulis informasi"
                    description="Tampil di menu Pengumuman pendaftar gelombang ini. Untuk mengumumkan kelulusan, buka menu Seleksi & Penerimaan."
                    footer={
                        <Button type="submit" disabled={form.processing}>
                            Kirim informasi
                        </Button>
                    }
                >
                    <div className="space-y-4">
                        <Field
                            id="ann-title"
                            label="Judul"
                            error={form.errors.title}
                        >
                            <Input
                                id="ann-title"
                                required
                                maxLength={150}
                                value={form.data.title}
                                onChange={(e) =>
                                    form.setData('title', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="ann-body"
                            label="Isi"
                            error={form.errors.body}
                        >
                            <Textarea
                                id="ann-body"
                                required
                                rows={4}
                                maxLength={2000}
                                value={form.data.body}
                                onChange={(e) =>
                                    form.setData('body', e.target.value)
                                }
                            />
                        </Field>
                    </div>
                </Panel>
            </form>

            <Panel title="Sudah dikirim">
                {wave.announcements.length === 0 ? (
                    <p className="text-sm text-muted-foreground">Belum ada.</p>
                ) : (
                    <ul className="divide-y divide-border">
                        {wave.announcements.map((a) => (
                            <li
                                key={a.id}
                                className="flex items-start gap-3 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{a.title}</p>
                                    <p className="text-sm whitespace-pre-line text-muted-foreground">
                                        {a.body}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {formatDate(a.published_at)}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Hapus informasi ${a.title}`}
                                    onClick={() => setDeleting(a)}
                                >
                                    <Trash2 className="size-4 text-destructive" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>

            <ConfirmDialog
                open={deleting !== null}
                onOpenChange={(o) => !o && setDeleting(null)}
                title="Hapus informasi?"
                description={`"${deleting?.title ?? ''}" tidak lagi terlihat oleh pendaftar.`}
                confirmLabel="Hapus"
                onConfirm={() => {
                    if (deleting) {
                        router.delete(
                            PpdbController.destroyAnnouncement.url(deleting.id),
                            {
                                preserveScroll: true,
                                onFinish: () => setDeleting(null),
                            },
                        );
                    }
                }}
            />
        </div>
    );
}
