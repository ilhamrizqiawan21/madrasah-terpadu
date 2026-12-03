import { MoneyText } from '@/components/app/money-text';

export type UnitConsolidation = {
    columns: string[];
    rows: {
        label: string;
        values: Record<string, number>;
        is_money: boolean;
    }[];
};

type Props = {
    data: UnitConsolidation | null | undefined;
    title?: string;
};

export function UnitConsolidationTable({
    data,
    title = 'Ringkasan per jenjang (Konsolidasi)',
}: Props) {
    if (!data || data.columns.length === 0 || data.rows.length === 0) {
        return null;
    }

    return (
        <section className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
            <header className="border-b border-border px-4 py-2.5">
                <h2 className="text-sm font-semibold text-foreground">
                    {title}
                </h2>
            </header>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="border-b border-border bg-muted/40 text-xs text-muted-foreground">
                            <th className="px-4 py-2 text-left font-medium">
                                Indikator
                            </th>
                            {data.columns.map((col) => (
                                <th
                                    key={col}
                                    className="px-4 py-2 text-right font-medium"
                                >
                                    {col}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {data.rows.map((row) => (
                            <tr key={row.label}>
                                <td className="px-4 py-2 font-medium">
                                    {row.label}
                                </td>
                                {data.columns.map((col) => {
                                    const val = row.values[col] ?? 0;
                                    const isTotal = col === 'Total';

                                    return (
                                        <td
                                            key={col}
                                            className={`px-4 py-2 text-right tabular-nums ${isTotal ? 'font-semibold' : ''}`}
                                        >
                                            {row.is_money ? (
                                                <MoneyText amount={val} />
                                            ) : (
                                                val.toLocaleString('id-ID')
                                            )}
                                        </td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
