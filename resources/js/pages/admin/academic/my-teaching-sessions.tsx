import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import TeachingSessionController from '@/actions/App/Http/Controllers/Admin/TeachingSessionController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import StaffLayout from '@/layouts/staff-layout';
import type { BreadcrumbItem } from '@/types';

type OpenRow = {
    id: number;
    date_label: string;
    time: string;
    classroom: string;
    subject: string;
    from: string;
    note: string | null;
    conflict: string | null;
};
type Mine = {
    key: string;
    cell_id: number;
    date: string;
    date_label: string;
    time: string;
    classroom: string;
    subject: string;
    session_id: number | null;
    status: 'taught' | 'substituted' | 'absent' | 'open' | null;
    actual: string | null;
};
type Props = {
    open: OpenRow[];
    upcoming: Mine[];
    statusLabels: Record<string, string>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Akademik', href: TeachingSessionController.mine.url() },
    { title: 'JP Pengganti', href: TeachingSessionController.mine.url() },
];

export default function MyTeachingSessions({
    open,
    upcoming,
    statusLabels,
}: Props) {
    const [releasing, setReleasing] = useState<Mine | null>(null);
    const form = useForm({ cell_id: 0, date: '', note: '' });

    const releaseError =
        (form.errors as Record<string, string | undefined>).cell ??
        form.errors.date ??
        form.errors.note;

    const submitRelease = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(TeachingSessionController.release.url(), {
            preserveScroll: true,
            onSuccess: () => setReleasing(null),
        });
    };

    const openColumns: DataTableColumn<OpenRow>[] = [
        {
            key: 'when',
            label: 'Waktu',
            render: (r) => (
                <div>
                    <div className="font-medium text-foreground">
                        {r.date_label}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {r.time}
                    </div>
                </div>
            ),
        },
        {
            key: 'what',
            label: 'Kelas · Mapel',
            render: (r) => (
                <div>
                    {r.classroom} · {r.subject}
                    <div className="text-xs text-muted-foreground">
                        Dilepas {r.from}
                        {r.note ? ` — ${r.note}` : ''}
                    </div>
                </div>
            ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (r) =>
                r.conflict ? (
                    <span className="text-xs text-muted-foreground">
                        Bentrok jadwal Anda
                    </span>
                ) : (
                    <Button
                        type="button"
                        size="sm"
                        onClick={() =>
                            router.post(
                                TeachingSessionController.claim.url(r.id),
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Ambil JP
                    </Button>
                ),
        },
    ];

    const mineColumns: DataTableColumn<Mine>[] = [
        {
            key: 'when',
            label: 'Waktu',
            render: (r) => (
                <div>
                    <div className="font-medium text-foreground">
                        {r.date_label}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {r.time}
                    </div>
                </div>
            ),
        },
        {
            key: 'what',
            label: 'Kelas · Mapel',
            render: (r) => `${r.classroom} · ${r.subject}`,
        },
        {
            key: 'status',
            label: 'Keterangan',
            render: (r) =>
                r.status === null ? (
                    <span className="text-muted-foreground">Terjadwal</span>
                ) : (
                    <div className="space-y-0.5">
                        <StatusBadge
                            variant={
                                r.status === 'taught' ? 'success' : 'warning'
                            }
                        >
                            {statusLabels[r.status]}
                        </StatusBadge>
                        {r.status === 'substituted' && r.actual && (
                            <div className="text-xs text-muted-foreground">
                                Pengganti: {r.actual}
                            </div>
                        )}
                    </div>
                ),
        },
        {
            key: 'actions',
            label: '',
            align: 'right',
            render: (r) => {
                if (r.status === null) {
                    return (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                form.clearErrors();
                                form.setData({
                                    cell_id: r.cell_id,
                                    date: r.date,
                                    note: '',
                                });
                                setReleasing(r);
                            }}
                        >
                            Lepas JP
                        </Button>
                    );
                }

                if (r.status === 'open' && r.session_id !== null) {
                    return (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.delete(
                                    TeachingSessionController.withdraw.url(
                                        r.session_id as number,
                                    ),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Tarik kembali
                        </Button>
                    );
                }

                return null;
            },
        },
    ];

    return (
        <StaffLayout breadcrumbs={breadcrumbs}>
            <Head title="JP Pengganti" />
            <div className="space-y-8">
                <PageHeader
                    title="JP Pengganti"
                    description="Lepas JP yang tidak bisa Anda ajar, atau ambil JP yang dilepas guru lain. Jika beberapa guru mengambil bersamaan, hanya satu yang berhasil."
                />
                <section className="space-y-3">
                    <h2 className="text-base font-semibold text-foreground">
                        JP tersedia untuk diambil
                    </h2>
                    <DataTable
                        columns={openColumns}
                        data={open}
                        rowKey={(r) => r.id}
                        empty={{
                            title: 'Tidak ada JP yang dilepas',
                            description:
                                'Anda akan mendapat notifikasi saat guru lain melepas JP pada jam yang tidak bentrok dengan jadwal Anda.',
                        }}
                    />
                </section>
                <section className="space-y-3">
                    <h2 className="text-base font-semibold text-foreground">
                        Jadwal saya 14 hari ke depan
                    </h2>
                    <DataTable
                        columns={mineColumns}
                        data={upcoming}
                        rowKey={(r) => r.key}
                        empty={{
                            title: 'Tidak ada jadwal mengajar',
                            description:
                                'Anda belum memiliki JP pada 14 hari ke depan.',
                        }}
                    />
                </section>
            </div>

            <FormDialog
                open={releasing !== null}
                onOpenChange={(o) => !o && setReleasing(null)}
                title="Lepas JP"
                description={
                    releasing
                        ? `${releasing.subject} ${releasing.classroom}, ${releasing.date_label} (${releasing.time}). Guru lain yang bebas pada jam itu akan diberi tahu. Honor JP ini berpindah ke pengganti.`
                        : undefined
                }
                onSubmit={submitRelease}
                submitLabel="Lepas JP"
                processing={form.processing}
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="rel-note">Alasan (opsional)</Label>
                    <Input
                        id="rel-note"
                        value={form.data.note}
                        maxLength={255}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                    {releaseError && (
                        <p className="text-xs text-destructive">
                            {releaseError}
                        </p>
                    )}
                </div>
            </FormDialog>
        </StaffLayout>
    );
}
