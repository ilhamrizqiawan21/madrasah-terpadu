import { Head, router } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
import LedgerAccountController from '@/actions/App/Http/Controllers/Admin/Accounting/LedgerAccountController';
import { EmptyState } from '@/components/app/empty-state';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';

type Option = { value: string; label: string };
type Row = {
    id: number;
    name: string;
    direction: 'in' | 'out';
    ledger_account_id: number | null;
    default_label: string;
};

type Props = {
    unitId: number;
    unitOptions: Option[];
    rows: Row[];
    ledgerOptions: Option[];
};

const DEFAULT = 'bawaan';

export default function LedgerMappings({
    unitId,
    unitOptions,
    rows,
    ledgerOptions,
}: Props) {
    const [draft, setDraft] = useState<Record<number, string>>({});
    const [saving, setSaving] = useState<number | null>(null);

    const current = (r: Row) =>
        draft[r.id] ??
        (r.ledger_account_id === null ? DEFAULT : String(r.ledger_account_id));

    const save = (r: Row) => {
        const value = current(r);
        router.put(
            LedgerAccountController.updateMapping.url(r.id),
            { ledger_account_id: value === DEFAULT ? null : value },
            {
                preserveScroll: true,
                onStart: () => setSaving(r.id),
                onFinish: () => setSaving(null),
            },
        );
    };

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                {
                    title: 'Pemetaan Akun Biaya',
                    href: LedgerAccountController.mappings.url(),
                },
            ]}
        >
            <Head title="Pemetaan Akun Biaya" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Link2}
                    accent="violet"
                    title="Pemetaan Akun Biaya"
                    description="Tentukan akun pembukuan untuk setiap pos Buku Kas. Setiap transaksi kas otomatis menjadi jurnal: kas masuk mendebit Kas/Bank dan mengkredit akun pos, kas keluar sebaliknya. Pos tanpa pemetaan memakai akun bawaan."
                />

                <Select
                    value={String(unitId)}
                    onValueChange={(v) =>
                        router.get(
                            LedgerAccountController.mappings.url(),
                            { unit: v },
                            { preserveScroll: true, replace: true },
                        )
                    }
                >
                    <SelectTrigger
                        className="w-full @lg:w-64"
                        aria-label="Pilih unit"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {unitOptions.map((o) => (
                            <SelectItem key={o.value} value={o.value}>
                                {o.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>

                {rows.length === 0 ? (
                    <EmptyState
                        title="Belum ada pos kas"
                        description="Pos kas muncul otomatis saat ada tagihan dibayar atau saat ditambahkan di Kategori Akun."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-border bg-primary/[0.04] text-center text-xs text-muted-foreground">
                                    <th className="px-3 py-2 font-medium">
                                        Pos Buku Kas
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Akun pembukuan
                                    </th>
                                    <th className="px-3 py-2 font-medium">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {rows.map((r) => {
                                    const value = current(r);
                                    const original =
                                        r.ledger_account_id === null
                                            ? DEFAULT
                                            : String(r.ledger_account_id);

                                    return (
                                        <tr key={r.id}>
                                            <td className="px-3 py-2.5 text-left">
                                                <span className="font-medium">
                                                    {r.name}
                                                </span>
                                                <span className="ml-2">
                                                    {r.direction === 'in' ? (
                                                        <StatusBadge variant="success">
                                                            Pendapatan
                                                        </StatusBadge>
                                                    ) : (
                                                        <StatusBadge variant="attention">
                                                            Pengeluaran
                                                        </StatusBadge>
                                                    )}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <Select
                                                    value={value}
                                                    onValueChange={(v) =>
                                                        setDraft((d) => ({
                                                            ...d,
                                                            [r.id]: v,
                                                        }))
                                                    }
                                                >
                                                    <SelectTrigger
                                                        className="w-full min-w-64"
                                                        aria-label={`Akun untuk ${r.name}`}
                                                    >
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            value={DEFAULT}
                                                        >
                                                            Bawaan:{' '}
                                                            {r.default_label}
                                                        </SelectItem>
                                                        {ledgerOptions.map(
                                                            (o) => (
                                                                <SelectItem
                                                                    key={
                                                                        o.value
                                                                    }
                                                                    value={
                                                                        o.value
                                                                    }
                                                                >
                                                                    {o.label}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </td>
                                            <td className="px-3 py-2.5 text-center">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={
                                                        value === original ||
                                                        saving === r.id
                                                    }
                                                    onClick={() => save(r)}
                                                >
                                                    Simpan
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </StaffLayout>
    );
}
