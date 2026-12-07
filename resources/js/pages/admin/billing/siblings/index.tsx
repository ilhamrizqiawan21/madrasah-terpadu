import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, GraduationCap, Home, Users, UserX } from 'lucide-react';
import { useState } from 'react';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import SiblingFamilyController from '@/actions/App/Http/Controllers/Admin/SiblingFamilyController';
import StudentController from '@/actions/App/Http/Controllers/Admin/StudentController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { ErrorState } from '@/components/app/error-state';
import { ExportButtons } from '@/components/app/export-buttons';
import { PageHeader } from '@/components/app/page-header';
import { RowActions } from '@/components/app/row-actions';
import { StatTile } from '@/components/app/stat-tile';
import type { StatusBadgeVariant } from '@/components/app/status-badge';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import StaffLayout from '@/layouts/staff-layout';
import type { PaginatedResource } from '@/types';

type ChildDiscount = {
    id: number;
    fee_type_name: string;
    label: string;
    reason: string;
};

type ChildRow = {
    id: number;
    nis: string;
    name: string;
    unit_id: number;
    unit_code: string;
    unit_name: string;
    classroom_name: string | null;
    birth_date: string | null;
    rank: number | null;
    missing_birth_date: boolean;
    manual_discounts: ChildDiscount[];
    arrears_total: number;
};

type FamilyRow = {
    id: number;
    primary_guardian_id: number;
    primary_guardian_name: string;
    primary_guardian_phone: string;
    primary_guardian_relation_label: string;
    children_count: number;
    children: ChildRow[];
    has_incomplete_data: boolean;
    has_manual_discount: boolean;
    discount_status: 'incomplete' | 'manual_discount' | 'rule_inactive';
    discount_status_label: string;
    total_arrears: number;
};

type Filters = {
    search: string;
    unit_id: string;
    children_count: string;
    status: string;
};

type Props = {
    summary: {
        family_count: number;
        student_count: number;
        four_plus_count: number;
        students_without_guardian_count: number;
    };
    families: PaginatedResource<FamilyRow>;
    units: { value: string; label: string }[];
    filters: Filters;
    canViewStudents: boolean;
};

const ALL_VALUE = 'semua';

function discountBadgeVariant(
    status: FamilyRow['discount_status'],
): StatusBadgeVariant {
    if (status === 'incomplete') {
        return 'warning';
    }
    if (status === 'manual_discount') {
        return 'success';
    }

    return 'muted';
}

export default function SiblingFamiliesIndex({
    summary,
    families,
    units,
    filters,
    canViewStudents,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);

    const hasActiveFilter =
        Boolean(filters.search) ||
        Boolean(filters.unit_id) ||
        Boolean(filters.children_count) ||
        Boolean(filters.status);

    function visitFilters(next: Partial<Filters>, page?: number) {
        const merged: Filters = {
            search,
            unit_id: filters.unit_id,
            children_count: filters.children_count,
            status: filters.status,
            ...next,
        };

        router.get(
            SiblingFamilyController.index.url({
                query: {
                    search: merged.search || undefined,
                    unit_id: merged.unit_id || undefined,
                    children_count: merged.children_count || undefined,
                    status: merged.status || undefined,
                    page: page && page > 1 ? page : undefined,
                },
            }),
            {},
            {
                preserveState: true,
                replace: true,
                onStart: () => {
                    setLoading(true);
                    setLoadFailed(false);
                },
                onFinish: () => setLoading(false),
                onError: () => setLoadFailed(true),
            },
        );
    }

    function resetFilters() {
        setSearch('');
        visitFilters({
            search: '',
            unit_id: '',
            children_count: '',
            status: '',
        });
    }

    const columns: DataTableColumn<FamilyRow>[] = [
        {
            key: 'guardian',
            label: 'Wali',
            align: 'left',
            render: (row) => (
                <div className="min-w-36">
                    <Link
                        href={SiblingFamilyController.show.url(
                            row.primary_guardian_id,
                        )}
                        className="font-medium text-foreground hover:text-primary hover:underline"
                    >
                        {row.primary_guardian_name}
                    </Link>
                    <div className="text-xs text-muted-foreground">
                        {row.primary_guardian_relation_label}
                        <span className="tabular-nums md:hidden">
                            {' '}
                            · {row.primary_guardian_phone}
                        </span>
                    </div>
                </div>
            ),
        },
        {
            key: 'phone',
            label: 'HP',
            className: 'hidden md:table-cell',
            render: (row) => (
                <span className="text-xs text-muted-foreground tabular-nums">
                    {row.primary_guardian_phone}
                </span>
            ),
        },
        {
            key: 'children_count',
            label: 'Anak',
            align: 'center',
            render: (row) => (
                <span className="font-semibold text-foreground tabular-nums">
                    {row.children_count}
                </span>
            ),
        },
        {
            key: 'children',
            label: 'Anak-anak (urutan)',
            align: 'left',
            render: (row) => (
                <div className="flex flex-col gap-1.5">
                    {row.children.map((child) => (
                        <div
                            key={child.id}
                            className="flex flex-wrap items-center gap-1.5 text-sm"
                        >
                            <span
                                className="inline-flex size-5 shrink-0 items-center justify-center rounded-full border border-border bg-muted text-xs font-semibold text-foreground tabular-nums"
                                title={
                                    child.rank !== null
                                        ? `Anak ke-${child.rank}`
                                        : 'Urutan belum tersedia'
                                }
                            >
                                {child.rank ?? '?'}
                            </span>
                            <span className="font-medium text-foreground">
                                {child.name}
                            </span>
                            <span className="inline-flex items-center rounded border border-border bg-muted/60 px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                {child.unit_code}
                            </span>
                            {child.classroom_name && (
                                <span className="text-xs text-muted-foreground">
                                    {child.classroom_name}
                                </span>
                            )}
                            {child.missing_birth_date && (
                                <StatusBadge variant="warning">
                                    Tanggal lahir kosong
                                </StatusBadge>
                            )}
                        </div>
                    ))}
                </div>
            ),
        },
        {
            key: 'discount_status',
            label: 'Diskon saudara',
            align: 'left',
            render: (row) => (
                <div className="flex flex-col items-start gap-1">
                    <StatusBadge
                        variant={discountBadgeVariant(row.discount_status)}
                    >
                        {row.discount_status_label}
                    </StatusBadge>
                    {row.has_manual_discount && (
                        <span className="text-xs text-muted-foreground">
                            {row.children
                                .filter((c) => c.manual_discounts.length > 0)
                                .map((c) => c.name)
                                .join(', ')}
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'center',
            render: (row) => (
                <RowActions
                    itemName={`Keluarga ${row.primary_guardian_name}`}
                    viewHref={SiblingFamilyController.show.url(
                        row.primary_guardian_id,
                    )}
                />
            ),
        },
    ];

    return (
        <StaffLayout
            breadcrumbs={[
                {
                    title: 'Keuangan Siswa',
                    href: InvoiceController.index.url(),
                },
                {
                    title: 'Siswa Bersaudara',
                    href: SiblingFamilyController.index.url(),
                },
            ]}
        >
            <Head title="Siswa Bersaudara" />

            <div className="space-y-6">
                <PageHeader
                    icon={Users}
                    accent="teal"
                    title="Siswa Bersaudara"
                    description="Keluarga dengan dua anak aktif atau lebih yang berbagi akun wali di yayasan."
                    actions={
                        <ExportButtons
                            current
                            disabled={families.data.length === 0}
                        />
                    }
                />

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatTile
                        label="Keluarga bersaudara"
                        value={summary.family_count}
                        icon={Home}
                        accent="teal"
                    />
                    <StatTile
                        label="Siswa dalam keluarga"
                        value={summary.student_count}
                        icon={GraduationCap}
                        accent="blue"
                    />
                    <StatTile
                        label="Keluarga 4+ anak"
                        value={summary.four_plus_count}
                        icon={Users}
                        accent="violet"
                    />
                    <StatTile
                        label="Siswa belum punya wali"
                        value={
                            canViewStudents &&
                            summary.students_without_guardian_count > 0 ? (
                                <Link
                                    href={StudentController.index.url()}
                                    className="underline decoration-border underline-offset-4 hover:text-primary"
                                >
                                    {summary.students_without_guardian_count}
                                </Link>
                            ) : (
                                summary.students_without_guardian_count
                            )
                        }
                        hint={
                            summary.students_without_guardian_count > 0
                                ? 'Lengkapi data wali di menu Siswa'
                                : 'Semua siswa aktif punya wali'
                        }
                        icon={
                            summary.students_without_guardian_count > 0
                                ? AlertTriangle
                                : UserX
                        }
                        accent="amber"
                        tone={
                            summary.students_without_guardian_count > 0
                                ? 'text-warning-foreground dark:text-warning'
                                : undefined
                        }
                    />
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            visitFilters({ search });
                        }}
                        className="min-w-56 flex-1"
                    >
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama wali, HP, atau nama/NIS anak..."
                            aria-label="Cari keluarga bersaudara"
                            className="bg-card"
                        />
                    </form>

                    <Select
                        value={filters.unit_id || ALL_VALUE}
                        onValueChange={(value) =>
                            visitFilters({
                                unit_id: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-44 bg-card"
                            aria-label="Filter unit"
                        >
                            <SelectValue placeholder="Unit: Semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Unit: Semua
                            </SelectItem>
                            {units.map((u) => (
                                <SelectItem key={u.value} value={u.value}>
                                    {u.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.children_count || ALL_VALUE}
                        onValueChange={(value) =>
                            visitFilters({
                                children_count:
                                    value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-48 bg-card"
                            aria-label="Filter jumlah anak"
                        >
                            <SelectValue placeholder="Jumlah anak: Semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Jumlah anak: Semua
                            </SelectItem>
                            <SelectItem value="2">2 anak</SelectItem>
                            <SelectItem value="3">3 anak</SelectItem>
                            <SelectItem value="4_plus">4+ anak</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || ALL_VALUE}
                        onValueChange={(value) =>
                            visitFilters({
                                status: value === ALL_VALUE ? '' : value,
                            })
                        }
                    >
                        <SelectTrigger
                            className="w-48 bg-card"
                            aria-label="Filter status diskon"
                        >
                            <SelectValue placeholder="Diskon: Semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL_VALUE}>
                                Diskon: Semua
                            </SelectItem>
                            <SelectItem value="incomplete">
                                Perlu dilengkapi
                            </SelectItem>
                            <SelectItem value="manual_discount">
                                Diskon manual aktif
                            </SelectItem>
                            <SelectItem value="rule_inactive">
                                Aturan belum aktif
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    {hasActiveFilter && (
                        <Button
                            type="button"
                            variant="ghost"
                            onClick={resetFilters}
                        >
                            Atur ulang
                        </Button>
                    )}
                </div>

                {loadFailed ? (
                    <ErrorState
                        title="Gagal memuat daftar siswa bersaudara"
                        description="Periksa koneksi Anda lalu coba muat ulang daftar keluarga."
                        onRetry={() => visitFilters({})}
                    />
                ) : (
                    <DataTable
                        columns={columns}
                        data={families.data}
                        rowKey={(row) => row.id}
                        loading={loading}
                        empty={{
                            title: hasActiveFilter
                                ? 'Tidak ada keluarga yang cocok'
                                : 'Belum ada data siswa bersaudara',
                            description: hasActiveFilter
                                ? 'Coba ubah kata kunci pencarian atau atur ulang saringan.'
                                : 'Hubungan bersaudara terbentuk otomatis bila dua siswa aktif atau lebih tertaut ke akun wali yang sama.',
                            action: hasActiveFilter ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={resetFilters}
                                >
                                    Atur ulang filter
                                </Button>
                            ) : canViewStudents ? (
                                <Button variant="outline" asChild>
                                    <Link href={StudentController.index.url()}>
                                        Buka data siswa
                                    </Link>
                                </Button>
                            ) : undefined,
                        }}
                        pagination={{
                            currentPage: families.meta.current_page,
                            lastPage: families.meta.last_page,
                            perPage: families.meta.per_page,
                            total: families.meta.total,
                            from: families.meta.from,
                            to: families.meta.to,
                        }}
                        onPageChange={(page) => visitFilters({}, page)}
                    />
                )}
            </div>
        </StaffLayout>
    );
}
