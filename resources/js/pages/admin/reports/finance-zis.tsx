import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FinanceReportController from '@/actions/App/Http/Controllers/Admin/Accounting/FinanceReportController';
import { ExportButtons } from '@/components/app/export-buttons';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { PeriodFilter } from '@/components/app/period-filter';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';

type Option = { value: string; label: string };
type Category = {
    key: string;
    label: string;
    opening: number;
    in: number;
    out: number;
    closing: number;
};
type Group = { label: string; count: number; amount: number };
type Filters = {
    period: string;
    from: string | null;
    to: string | null;
    unit: number | null;
};
type Props = {
    categories: Category[];
    recipients: Group[];
    donors: Group[];
    filters: Filters;
    periodLabel: string;
    periodOptions: Option[];
    unitOptions: Option[];
};

const ALL = 'semua';

export default function FinanceZisReport(props: Props) {
    const {
        categories,
        recipients,
        donors,
        filters,
        periodLabel,
        periodOptions,
        unitOptions,
    } = props;
    const url = FinanceReportController.zis.url();
    const params = (changes: Partial<Record<string, string | null>>) =>
        Object.fromEntries(
            Object.entries({
                period: filters.period,
                from: filters.from,
                to: filters.to,
                unit: filters.unit === null ? null : String(filters.unit),
                ...changes,
            }).filter(([, v]) => v !== null && v !== ''),
        ) as Record<string, string>;
    const visit = (changes: Partial<Record<string, string | null>>) =>
        router.get(url, params(changes), {
            preserveScroll: true,
            replace: true,
        });
    const qs = new URLSearchParams(params({})).toString();
    const total = (k: 'opening' | 'in' | 'out' | 'closing') =>
        categories.reduce((s, c) => s + c[k], 0);

    const groupList = (title: string, items: Group[]) => (
        <section className="rounded-xl border border-border bg-card p-4 shadow-xs">
            <h2 className="text-sm font-semibold">{title}</h2>
            {items.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Belum ada transaksi.
                </p>
            ) : (
                <ul className="mt-2 divide-y divide-border text-sm">
                    {items.map((g) => (
                        <li
                            key={g.label}
                            className="flex justify-between gap-2 py-1.5"
                        >
                            <span>
                                {g.label}
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {g.count} transaksi
                                </span>
                            </span>
                            <MoneyText
                                amount={g.amount}
                                className="font-medium"
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Laporan', href: '#' },
                { title: 'Kas ZIS', href: url },
            ]}
        >
            <Head title="Laporan Kas ZIS" />
            <div className="@container space-y-4">
                <PageHeader
                    title="Laporan Kas ZIS"
                    description="Mutasi dana zakat, infaq, dan shodaqoh per kategori: saldo awal, diterima, disalurkan, dan saldo akhir."
                    actions={
                        <ExportButtons
                            pdfHref={`${url}?${qs}&export=pdf`}
                            excelHref={`${url}?${qs}&export=excel`}
                        />
                    }
                />
                <div className="flex flex-wrap gap-2">
                    <PeriodFilter
                        value={filters}
                        options={periodOptions}
                        onChange={(c) =>
                            visit(
                                c as unknown as Partial<
                                    Record<string, string | null>
                                >,
                            )
                        }
                    />
                    <Select
                        value={
                            filters.unit === null ? ALL : String(filters.unit)
                        }
                        onValueChange={(v) =>
                            visit({ unit: v === ALL ? null : v })
                        }
                    >
                        <SelectTrigger
                            className="w-full @lg:w-52"
                            aria-label="Unit"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>Semua unit</SelectItem>
                            {unitOptions.map((o) => (
                                <SelectItem key={o.value} value={o.value}>
                                    {o.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 text-left font-medium">
                                    Kategori · {periodLabel}
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Saldo awal
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Diterima
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Disalurkan
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Saldo akhir
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {categories.map((c) => (
                                <tr key={c.key}>
                                    <td className="px-4 py-2 font-medium">
                                        {c.label}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        <MoneyText amount={c.opening} />
                                    </td>
                                    <td className="px-4 py-2 text-right text-success">
                                        <MoneyText amount={c.in} />
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        <MoneyText amount={c.out} />
                                    </td>
                                    <td className="px-4 py-2 text-right font-semibold">
                                        <MoneyText amount={c.closing} />
                                    </td>
                                </tr>
                            ))}
                            <tr className="bg-muted/30 font-semibold">
                                <td className="px-4 py-2">Jumlah</td>
                                <td className="px-4 py-2 text-right">
                                    <MoneyText amount={total('opening')} />
                                </td>
                                <td className="px-4 py-2 text-right">
                                    <MoneyText amount={total('in')} />
                                </td>
                                <td className="px-4 py-2 text-right">
                                    <MoneyText amount={total('out')} />
                                </td>
                                <td className="px-4 py-2 text-right">
                                    <MoneyText amount={total('closing')} />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div className="grid gap-4 @3xl:grid-cols-2">
                    {groupList('Penerimaan per asal dana', donors)}
                    {groupList('Penyaluran per golongan penerima', recipients)}
                </div>
            </div>
        </StaffLayout>
    );
}

FinanceZisReport.layout = (page: ReactNode) => page;
