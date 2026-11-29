import { Head, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ExportButtons } from '@/components/app/export-buttons';
import { FilterSelect } from '@/components/app/filter-select';
import { PageHeader } from '@/components/app/page-header';
import { StatTile } from '@/components/app/stat-tile';
import { ChartCard } from '@/components/charts/chart-card';
import { ColumnChart } from '@/components/charts/column-chart';
import StaffLayout from '@/layouts/staff-layout';
import { formatRupiah } from '@/lib/format';
import { dashboard } from '@/routes/admin';

type Option = { value: string; label: string };

type Row = {
    unit: string;
    wave: string;
    quota: number;
    registered: number;
    paid: number;
    passed: number;
    failed: number;
    converted: number;
    male: number;
    female: number;
    fee_total: number;
};

type Props = {
    rows: Row[];
    summary: {
        registered: number;
        paid: number;
        passed: number;
        converted: number;
        male: number;
        female: number;
        fee_total: number;
        quota: number;
    };
    ages: { label: string; value: number }[];
    filters: { unit_id: number | null; academic_year_id: number | null };
    units: Option[];
    years: Option[];
};

const pct = (a: number, b: number): string =>
    b > 0 ? `${Math.round((a / b) * 100)}%` : '—';

export default function PpdbReport({
    rows,
    summary,
    ages,
    filters,
    units,
    years,
}: Props) {
    const params = (extra: Record<string, string> = {}): string =>
        new URLSearchParams(
            Object.fromEntries(
                Object.entries({
                    unit_id: filters.unit_id ? String(filters.unit_id) : '',
                    academic_year_id: filters.academic_year_id
                        ? String(filters.academic_year_id)
                        : '',
                    ...extra,
                }).filter(([, v]) => v !== ''),
            ),
        ).toString();

    const visit = (changes: Record<string, string>): void =>
        router.get(
            `${PpdbController.report.url()}?${params(changes)}`,
            {},
            { preserveState: true, replace: true },
        );

    const columns: DataTableColumn<Row>[] = [
        {
            key: 'wave',
            label: 'Gelombang',
            render: (r) => (
                <div>
                    <div className="font-medium">{r.wave}</div>
                    <div className="text-xs text-muted-foreground">
                        {r.unit}
                    </div>
                </div>
            ),
        },
        ...(
            [
                ['quota', 'Kuota'],
                ['registered', 'Pendaftar'],
                ['paid', 'Lunas formulir'],
                ['passed', 'Lulus'],
                ['failed', 'Tidak lulus'],
                ['converted', 'Jadi siswa'],
                ['male', 'L'],
                ['female', 'P'],
            ] as const
        ).map(([key, label]): DataTableColumn<Row> => ({
            key,
            label,
            align: 'right',
            className: 'tabular-nums',
            render: (r) => r[key],
        })),
        {
            key: 'fee_total',
            label: 'Biaya formulir',
            align: 'right',
            className: 'tabular-nums',
            render: (r) => formatRupiah(r.fee_total),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard() },
                { title: 'Pendaftar PPDB', href: PpdbController.report() },
            ]}
        >
            <Head title="Laporan PPDB" />

            <div className="@container space-y-4">
                <PageHeader
                    title="Konversi & Demografi PPDB"
                    description="Rekap pendaftar per gelombang: pembayaran formulir, hasil seleksi, konversi menjadi siswa, dan sebaran jenis kelamin serta usia."
                    actions={
                        <ExportButtons
                            pdfHref={`${PpdbController.report.url()}?${params({ export: 'pdf' })}`}
                            excelHref={`${PpdbController.report.url()}?${params({ export: 'excel' })}`}
                        />
                    }
                />

                <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <FilterSelect
                        label="Saring tahun ajaran"
                        all="Tahun ajaran terbaru"
                        value={
                            filters.academic_year_id
                                ? String(filters.academic_year_id)
                                : ''
                        }
                        options={years}
                        onChange={(v) => visit({ academic_year_id: v })}
                    />
                    <FilterSelect
                        label="Saring unit"
                        all="Semua unit"
                        value={filters.unit_id ? String(filters.unit_id) : ''}
                        options={units}
                        onChange={(v) => visit({ unit_id: v })}
                    />
                </div>

                <div className="grid grid-cols-2 gap-3 @3xl:grid-cols-4">
                    <StatTile
                        label="Pendaftar"
                        value={summary.registered}
                        hint={`Kuota ${summary.quota} kursi`}
                        accent="blue"
                    />
                    <StatTile
                        label="Lunas formulir"
                        value={summary.paid}
                        hint={pct(summary.paid, summary.registered)}
                        accent="teal"
                    />
                    <StatTile
                        label="Lulus seleksi"
                        value={summary.passed}
                        hint={pct(summary.passed, summary.registered)}
                        accent="violet"
                    />
                    <StatTile
                        label="Jadi siswa"
                        value={summary.converted}
                        hint={`Konversi ${pct(summary.converted, summary.passed)} dari yang lulus`}
                        accent="amber"
                    />
                </div>

                <div className="grid gap-4 @3xl:grid-cols-2">
                    <ChartCard
                        title="Usia pendaftar"
                        description={`Laki-laki ${summary.male} · Perempuan ${summary.female} · Biaya formulir ${formatRupiah(summary.fee_total)}`}
                    >
                        {ages.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Belum ada tanggal lahir pendaftar.
                            </p>
                        ) : (
                            <ColumnChart
                                ariaLabel="Jumlah pendaftar per usia"
                                data={ages.map((a) => ({
                                    label: a.label,
                                    values: { count: a.value },
                                }))}
                                series={[
                                    {
                                        key: 'count',
                                        label: 'Pendaftar',
                                        accent: 'blue',
                                    },
                                ]}
                            />
                        )}
                    </ChartCard>
                </div>

                <DataTable
                    columns={columns}
                    data={rows}
                    rowKey={(r) => `${r.unit}-${r.wave}`}
                    empty={{
                        title: 'Belum ada gelombang PPDB',
                        description: 'Buat gelombang di Pengaturan PPDB.',
                    }}
                />
            </div>
        </StaffLayout>
    );
}

PpdbReport.layout = (page: ReactNode) => page;
