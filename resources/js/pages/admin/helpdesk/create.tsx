import { Head, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import HelpdeskController from '@/actions/App/Http/Controllers/Admin/HelpdeskController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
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

type TicketRow = {
    id: number;
    ticket_code: string;
    unit: string;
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
    myTickets: TicketRow[];
    units: { id: number; code: string; name: string }[];
    categoryOptions: Option[];
    priorityOptions: Option[];
};

const GENERAL_UNIT = 'umum';

export default function HelpdeskCreate({
    myTickets,
    units,
    categoryOptions,
    priorityOptions,
}: Props) {
    const form = useForm({
        unit_id: '',
        category: categoryOptions[0]?.value ?? 'fasilitas',
        priority: 'normal',
        subject: '',
        description: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.post(HelpdeskController.store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset('subject', 'description'),
        });
    };

    const columns: DataTableColumn<TicketRow>[] = [
        {
            key: 'code',
            label: 'Kode & Judul',
            render: (row) => (
                <div>
                    <div className="font-medium text-foreground">
                        {row.subject}
                    </div>
                    <div className="text-xs text-muted-foreground tabular-nums">
                        {row.ticket_code} · {row.unit} · {row.category_label}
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
            key: 'response',
            label: 'Tanggapan',
            render: (row) =>
                row.response ? (
                    <div className="text-sm">
                        <div>{row.response}</div>
                        <div className="text-xs text-muted-foreground">
                            {row.responder_name} · {row.responded_at}
                        </div>
                    </div>
                ) : (
                    <span className="text-xs text-muted-foreground">
                        Belum ditanggapi
                    </span>
                ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard.url() },
                {
                    title: 'Buat Pengaduan',
                    href: HelpdeskController.create.url(),
                },
            ]}
        >
            <Head title="Buat Pengaduan" />

            <div className="space-y-6">
                <PageHeader
                    title="Buat Pengaduan"
                    description="Kirim laporan kendala fasilitas, layanan, atau permintaan bantuan ke pengelola sekolah."
                />

                <form
                    onSubmit={submit}
                    className="space-y-4 rounded-lg border bg-card p-5"
                >
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="hd-unit">Unit terkait</Label>
                            <Select
                                value={form.data.unit_id || GENERAL_UNIT}
                                onValueChange={(value) =>
                                    form.setData(
                                        'unit_id',
                                        value === GENERAL_UNIT ? '' : value,
                                    )
                                }
                            >
                                <SelectTrigger id="hd-unit">
                                    <SelectValue placeholder="Umum / Yayasan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value={GENERAL_UNIT}>
                                        Umum / Yayasan
                                    </SelectItem>
                                    {units.map((u) => (
                                        <SelectItem
                                            key={u.id}
                                            value={String(u.id)}
                                        >
                                            {u.code} — {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.unit_id} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="hd-category">Kategori</Label>
                            <Select
                                value={form.data.category}
                                onValueChange={(value) =>
                                    form.setData('category', value)
                                }
                            >
                                <SelectTrigger id="hd-category">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {categoryOptions.map((o) => (
                                        <SelectItem
                                            key={o.value}
                                            value={o.value}
                                        >
                                            {o.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.category} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="hd-priority">Prioritas</Label>
                            <Select
                                value={form.data.priority}
                                onValueChange={(value) =>
                                    form.setData('priority', value)
                                }
                            >
                                <SelectTrigger id="hd-priority">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {priorityOptions.map((o) => (
                                        <SelectItem
                                            key={o.value}
                                            value={o.value}
                                        >
                                            {o.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.priority} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="hd-subject">Judul pengaduan</Label>
                        <Input
                            id="hd-subject"
                            value={form.data.subject}
                            onChange={(e) =>
                                form.setData('subject', e.target.value)
                            }
                            placeholder="Ringkasan singkat kendala atau permintaan"
                            required
                        />
                        <InputError message={form.errors.subject} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="hd-description">Uraian lengkap</Label>
                        <Textarea
                            id="hd-description"
                            rows={4}
                            value={form.data.description}
                            onChange={(e) =>
                                form.setData('description', e.target.value)
                            }
                            placeholder="Jelaskan lokasi, waktu kejadian, atau detail yang perlu ditindaklanjuti..."
                            required
                        />
                        <InputError message={form.errors.description} />
                    </div>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            <Send className="size-4" strokeWidth={1.75} />
                            Kirim Pengaduan
                        </Button>
                    </div>
                </form>

                <div className="space-y-3">
                    <h2 className="text-base font-semibold">
                        Riwayat Pengaduan Saya
                    </h2>
                    <DataTable
                        columns={columns}
                        data={myTickets}
                        rowKey={(row) => row.id}
                        empty={{
                            title: 'Belum ada pengaduan',
                            description:
                                'Pengaduan yang Anda kirim akan tampil di sini beserta tanggapannya.',
                        }}
                    />
                </div>
            </div>
        </StaffLayout>
    );
}

HelpdeskCreate.layout = (page: ReactNode) => page;
