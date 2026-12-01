import { Head } from '@inertiajs/react';
import { Scale } from 'lucide-react';
import { useState } from 'react';
import LedgerReportController from '@/actions/App/Http/Controllers/Admin/Accounting/LedgerReportController';
import { LedgerFilter } from '@/components/accounting/ledger-filter';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';

type Option = { value: string; label: string };
type Line = {
    id: number;
    code: string;
    name: string;
    open_d: number;
    open_k: number;
    debit: number;
    credit: number;
    close_d: number;
    close_k: number;
};
type Totals = Omit<Line, 'id' | 'code' | 'name'>;
type LedgerRow = {
    date: string;
    ref: string;
    description: string;
    source: string;
    debit: number;
    credit: number;
    balance: number;
};
type Props = {
    filters: {
        unit: number;
        from: string;
        to: string;
        account: number | null;
    };
    unitOptions: Option[];
    accountOptions: Option[];
    lines: Line[];
    totals: Totals;
    ledger: { account: string; opening: number; rows: LedgerRow[] } | null;
};

const NONE = 'semua';
const formatDate = (iso: string) => iso.split('-').reverse().join('/');
const cell = (n: number) => (n === 0 ? '—' : <MoneyText amount={n} />);

export default function LedgerReport({
    filters,
    unitOptions,
    accountOptions,
    lines,
    totals,
    ledger,
}: Props) {
    const [range, setRange] = useState({ from: filters.from, to: filters.to });
    const [account, setAccount] = useState(
        filters.account === null ? NONE : String(filters.account),
    );
    const url = LedgerReportController.trialBalance.url();

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Akuntansi & Kas', href: '#' },
                { title: 'Laporan Akuntansi', href: url },
            ]}
        >
            <Head title="Laporan Akuntansi" />
            <div className="@container space-y-4">
                <PageHeader
                    icon={Scale}
                    accent="teal"
                    title="Laporan Akuntansi"
                    description="Neraca saldo dan buku besar dari Buku Kas Umum dan jurnal manual. Pilih satu akun untuk melihat rincian buku besarnya."
                    actions={<ExportButtons current />}
                />

                <LedgerFilter
                    url={url}
                    unit={filters.unit}
                    unitOptions={unitOptions}
                    extra={{ account: account === NONE ? null : account }}
                    from={range.from}
                    to={range.to}
                    onChange={(c) => setRange((r) => ({ ...r, ...c }))}
                >
                    <Select value={account} onValueChange={setAccount}>
                        <SelectTrigger
                            className="w-full @lg:w-64"
                            aria-label="Akun buku besar"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE}>
                                Buku besar: pilih akun
                            </SelectItem>
                            {accountOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </LedgerFilter>

                <section className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                    <h2 className="border-b border-border px-4 py-3 text-sm font-semibold">
                        Neraca Saldo
                    </h2>
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="bg-primary/[0.04] text-xs text-muted-foreground">
                                <th className="px-3 py-2 text-left font-medium">
                                    Kode
                                </th>
                                <th className="px-3 py-2 text-left font-medium">
                                    Akun
                                </th>
                                {[
                                    'Saldo awal (D)',
                                    'Saldo awal (K)',
                                    'Mutasi (D)',
                                    'Mutasi (K)',
                                    'Saldo akhir (D)',
                                    'Saldo akhir (K)',
                                ].map((h) => (
                                    <th
                                        key={h}
                                        className="px-3 py-2 text-right font-medium"
                                    >
                                        {h}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {lines.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-3 py-2 tabular-nums">
                                        {l.code}
                                    </td>
                                    <td className="px-3 py-2 text-left font-medium">
                                        {l.name}
                                    </td>
                                    {[
                                        l.open_d,
                                        l.open_k,
                                        l.debit,
                                        l.credit,
                                        l.close_d,
                                        l.close_k,
                                    ].map((n, i) => (
                                        <td
                                            key={i}
                                            className="px-3 py-2 text-right"
                                        >
                                            {cell(n)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t border-border bg-muted/30 font-semibold">
                                <td className="px-3 py-2" colSpan={2}>
                                    Total
                                </td>
                                {[
                                    totals.open_d,
                                    totals.open_k,
                                    totals.debit,
                                    totals.credit,
                                    totals.close_d,
                                    totals.close_k,
                                ].map((n, i) => (
                                    <td
                                        key={i}
                                        className="px-3 py-2 text-right"
                                    >
                                        <MoneyText amount={n} />
                                    </td>
                                ))}
                            </tr>
                        </tfoot>
                    </table>
                </section>

                <section className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                    <h2 className="border-b border-border px-4 py-3 text-sm font-semibold">
                        Buku Besar{ledger ? `: ${ledger.account}` : ''}
                    </h2>
                    {ledger === null ? (
                        <p className="px-4 py-3 text-sm text-muted-foreground">
                            Pilih akun di atas lalu klik Terapkan untuk melihat
                            buku besar.
                        </p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="bg-primary/[0.04] text-xs text-muted-foreground">
                                    <th className="px-3 py-2 text-left font-medium">
                                        Tanggal
                                    </th>
                                    <th className="px-3 py-2 text-left font-medium">
                                        Referensi
                                    </th>
                                    <th className="px-3 py-2 text-left font-medium">
                                        Keterangan
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Debit
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Kredit
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Saldo
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                <tr className="text-muted-foreground">
                                    <td className="px-3 py-2" colSpan={5}>
                                        Saldo awal
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        <MoneyText amount={ledger.opening} />
                                    </td>
                                </tr>
                                {ledger.rows.length === 0 && (
                                    <tr>
                                        <td
                                            className="px-3 py-3 text-muted-foreground"
                                            colSpan={6}
                                        >
                                            Tidak ada mutasi pada periode ini.
                                        </td>
                                    </tr>
                                )}
                                {ledger.rows.map((r, i) => (
                                    <tr key={i}>
                                        <td className="px-3 py-2 whitespace-nowrap tabular-nums">
                                            {formatDate(r.date)}
                                        </td>
                                        <td className="px-3 py-2 whitespace-nowrap">
                                            {r.ref}
                                        </td>
                                        <td className="px-3 py-2 text-left">
                                            {r.description}
                                            <span className="ml-2 text-xs text-muted-foreground">
                                                {r.source}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            {cell(r.debit)}
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            {cell(r.credit)}
                                        </td>
                                        <td className="px-3 py-2 text-right">
                                            <MoneyText amount={r.balance} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </StaffLayout>
    );
}
