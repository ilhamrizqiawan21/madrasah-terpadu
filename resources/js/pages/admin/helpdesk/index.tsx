import { Head, router, useForm } from '@inertiajs/react';
import { MessageSquareReply } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import HelpdeskController from '@/actions/App/Http/Controllers/Admin/HelpdeskController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { FormDialog } from '@/components/app/form-dialog';
import { PageHeader } from '@/components/app/page-header';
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
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';
import type { PaginatedResource } from '@/types';

type TicketRow = {
    id: number;
    ticket_code: string;
    unit: string;
    reporter_name: string | null;
    category_label: string;
    priority: string;
    priority_label: string;
    subject: string;
    description: string;
    status: string;
    status_label: string;
    response: string | null;
    responder_name: string | null;
    responded_at: string | null;
    created_at: string;
};

type Option = { value: string; label: string };

type Props = {
    tickets: PaginatedResource<TicketRow>;
    units: { id: number; code: string; name: string }[];
    statusOptions: Option[];
    filters: {
        unit_id: number | null;
        status: string;
        search: string;
    };
};

const ALL_VALUE = 'semua';

export default function HelpdeskIndex({
    tickets,
    units,
    statusOptions,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [target, setTarget] = useState<TicketRow | null>(null);

    const form = useForm({
        status: 'in_progress',
        response: '',
    });

    const applyFilters = (next: {
        unit_id?: number | null;
        status?: string;
        search?: string;
        page?: number;
    }): void => {
        const nextUnit =
            next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const nextStatus =
            next.status !== undefined ? next.status : filters.status;
        const nextSearch = (next.search ?? search).trim();

        router.get(
            HelpdeskController.index.url(),
            {
                unit_id: nextUnit ?? undefined,
                status: nextStatus || undefined,
                search: nextSearch || undefined,
                page: next.page ?? undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const openRespond = (ticket: TicketRow): void => {
        setTarget(ticket);
        form.clearErrors();
        form.setData({
            status: ticket.status === 'open' ? 'resolved' : ticket.status,
            response: ticket.response ?? '',
        });
    };

    const submitRespond = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        if (!target) {
            return;
        }

        form.post(HelpdeskController.respond.url(target.id), {
            preserveScroll: true,
            onSuccess: () => setTarget(null),
        });
    };

    const columns: DataTableColumn<TicketRow>[] = [
        {
            key: 'ticket',
            label: 'Tiket & Pelapor',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.subject}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.ticket_code} · {row.unit} · {row.reporter_name} ·{' '}
                        {row.created_at}
                    </div>
                    <div className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                        {row.description}
                    </div>
                </div>
            ),
        },
        {
            key: 'category',
            label: 'Kategori & Prioritas',
            render: (row) => (
                <div className="text-sm">
                    <div>{row.category_label}</div>
                    <div className="text-xs text-muted-foreground">
                        Prioritas: {row.priority_label}
                    </div>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            render: (row) =>
                row.status === 'resolved' || row.status === 'closed' ? (
                    <StatusBadge variant="success">
                        {row.status_label}
                    </StatusBadge>
                ) : row.status === 'in_progress' ? (
                    <StatusBadge variant="default">
                        {row.status_label}
                    </StatusBadge>
                ) : (
                    <StatusBadge variant="warning">
                        {row.status_label}
                    </StatusBadge>
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            render: (row) => (
                <Button
                    type="button"
                    size="sm"
                    variant="soft"
                    onClick={() => openRespond(row)}
                >
                    <MessageSquareReply className="size-4" strokeWidth={1.75} />
                    Tanggapi
                </Button>
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Tanggapi Pengaduan',
                    href: HelpdeskController.index.url(),
                },
            ]}
        >
            <Head title="Tanggapi Pengaduan" />

            <div className="space-y-6">
                <PageHeader
                    title="Tanggapi Pengaduan"
                    description="Kelola tiket pengaduan yang masuk dari guru dan staf serta berikan tindak lanjut."
                />

                <div className="flex flex-wrap items-center gap-3">
                    <Select
                        value={
                            filters.unit_id
                                ? String(filters.unit_id)
                                : ALL_VALUE
                        }
                        onValueChange={(value) =>
                            applyFilters({
                                unit_id:
                                    value === ALL_VALUE ? null : Number(value),
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Semua unit" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua unit
                            </SelectItem>
                            {units.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>
                                    {u.code} — {u.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || ALL_VALUE}
                        onValueChange={(value) =>
                            applyFilters({
                                status: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="Semua status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Semua status
                            </SelectItem>
                            {statusOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <form
                        className="flex flex-1 items-center gap-2 sm:max-w-xs"
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search });
                        }}
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari kode / judul / pelapor..."
                        />
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    data={tickets.data}
                    rowKey={(row) => row.id}
                    pagination={{
                        currentPage: tickets.meta.current_page,
                        lastPage: tickets.meta.last_page,
                        perPage: tickets.meta.per_page,
                        total: tickets.meta.total,
                        from: tickets.meta.from,
                        to: tickets.meta.to,
                    }}
                    onPageChange={(page) => applyFilters({ page })}
                    empty={{
                        title: 'Belum ada tiket pengaduan',
                        description:
                            'Tiket pengaduan baru dari guru atau staf akan muncul di sini.',
                    }}
                />
            </div>

            <FormDialog
                open={target !== null}
                onOpenChange={(open) => !open && setTarget(null)}
                title={
                    target
                        ? `Tanggapi · ${target.ticket_code}`
                        : 'Tanggapi Pengaduan'
                }
                description={target?.subject}
                submitLabel="Simpan tanggapan"
                onSubmit={submitRespond}
                processing={form.processing}
            >
                <div className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="hd-resp-status">Status</Label>
                        <Select
                            value={form.data.status}
                            onValueChange={(value) =>
                                form.setData('status', value)
                            }
                        >
                            <SelectTrigger id="hd-resp-status">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {statusOptions.map((o) => (
                                    <SelectItem key={o.value} value={o.value}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.status} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="hd-resp-text">Tanggapan</Label>
                        <Textarea
                            id="hd-resp-text"
                            rows={4}
                            value={form.data.response}
                            onChange={(e) =>
                                form.setData('response', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.response} />
                    </div>
                </div>
            </FormDialog>
        </StaffLayout>
    );
}

HelpdeskIndex.layout = (page: ReactNode) => page;
