import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Percent, ReceiptText, Users } from 'lucide-react';
import GuardianController from '@/actions/App/Http/Controllers/Admin/GuardianController';
import InvoiceController from '@/actions/App/Http/Controllers/Admin/InvoiceController';
import SiblingFamilyController from '@/actions/App/Http/Controllers/Admin/SiblingFamilyController';
import StudentProfileController from '@/actions/App/Http/Controllers/Admin/StudentProfileController';
import StudentDiscountController from '@/actions/App/Http/Controllers/Admin/StudentDiscountController';
import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';

type GuardianItem = {
    id: number;
    name: string;
    phone: string;
    relation: string;
    relation_label: string;
    is_primary: boolean;
};

type ChildDiscount = {
    id: number;
    fee_type_name: string;
    label: string;
    reason: string;
};

type ChildItem = {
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

type FamilyDetail = {
    id: number;
    primary_guardian_id: number;
    primary_guardian_name: string;
    primary_guardian_phone: string;
    primary_guardian_relation_label: string;
    guardians: GuardianItem[];
    children_count: number;
    children: ChildItem[];
    has_incomplete_data: boolean;
    has_manual_discount: boolean;
    discount_status: 'incomplete' | 'manual_discount' | 'rule_inactive';
    discount_status_label: string;
    total_arrears: number;
};

type Props = {
    family: FamilyDetail;
    canViewStudents: boolean;
    canViewGuardians: boolean;
    canViewDiscounts: boolean;
    canViewInvoices: boolean;
};

export default function SiblingFamilyShow({
    family,
    canViewStudents,
    canViewGuardians,
    canViewDiscounts,
    canViewInvoices,
}: Props) {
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
                {
                    title: `Keluarga ${family.primary_guardian_name}`,
                    href: SiblingFamilyController.show.url(
                        family.primary_guardian_id,
                    ),
                },
            ]}
        >
            <Head title={`Keluarga ${family.primary_guardian_name}`} />

            <div className="space-y-6">
                <PageHeader
                    icon={Users}
                    accent="teal"
                    title={`Keluarga ${family.primary_guardian_name}`}
                    description={`${family.children_count} anak aktif · ${family.primary_guardian_relation_label} · ${family.primary_guardian_phone}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" asChild>
                                <Link
                                    href={SiblingFamilyController.index.url()}
                                >
                                    <ArrowLeft
                                        className="size-4"
                                        strokeWidth={1.75}
                                    />
                                    Kembali
                                </Link>
                            </Button>
                            {canViewGuardians && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={GuardianController.index.url({
                                            query: {
                                                search: family.primary_guardian_phone,
                                            },
                                        })}
                                    >
                                        Buka data wali
                                    </Link>
                                </Button>
                            )}
                            {canViewDiscounts && (
                                <Button variant="outline" asChild>
                                    <Link
                                        href={StudentDiscountController.index.url()}
                                    >
                                        <Percent
                                            className="size-4"
                                            strokeWidth={1.75}
                                        />
                                        Diskon &amp; Beasiswa
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                {family.guardians.length > 1 && (
                    <div className="rounded-xl border border-border bg-card p-4">
                        <h2 className="text-sm font-semibold text-foreground">
                            Wali yang terhubung ({family.guardians.length})
                        </h2>
                        <div className="mt-2 flex flex-wrap gap-3">
                            {family.guardians.map((g) => (
                                <div
                                    key={g.id}
                                    className="rounded-lg border border-border bg-muted/40 px-3 py-2 text-sm"
                                >
                                    <span className="font-medium text-foreground">
                                        {g.name}
                                    </span>{' '}
                                    <span className="text-xs text-muted-foreground">
                                        ({g.relation_label} ·{' '}
                                        <span className="tabular-nums">
                                            {g.phone}
                                        </span>
                                        )
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div className="overflow-x-auto rounded-xl border border-border bg-card shadow-xs lg:col-span-2">
                        <table className="w-full text-sm">
                            <thead className="border-b border-border bg-table-header text-xs font-semibold text-foreground">
                                <tr>
                                    <th className="px-3 py-2.5 text-center">
                                        #
                                    </th>
                                    <th className="px-3 py-2.5 text-left">
                                        Anak
                                    </th>
                                    <th className="px-3 py-2.5 text-center">
                                        Tgl lahir
                                    </th>
                                    <th className="px-3 py-2.5 text-left">
                                        Potongan aktif
                                    </th>
                                    <th className="px-3 py-2.5 text-right">
                                        Tunggakan
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {family.children.map((child) => (
                                    <tr key={child.id}>
                                        <td className="px-3 py-3 text-center">
                                            <span className="inline-flex size-6 items-center justify-center rounded-full border border-border bg-muted text-xs font-semibold text-foreground tabular-nums">
                                                {child.rank ?? '?'}
                                            </span>
                                        </td>
                                        <td className="px-3 py-3 text-left">
                                            {canViewStudents ? (
                                                <Link
                                                    href={StudentProfileController.url(
                                                        child.id,
                                                    )}
                                                    className="font-medium text-foreground hover:text-primary hover:underline"
                                                >
                                                    {child.name}
                                                </Link>
                                            ) : (
                                                <span className="font-medium text-foreground">
                                                    {child.name}
                                                </span>
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                <span className="tabular-nums">
                                                    {child.nis}
                                                </span>{' '}
                                                · {child.unit_code}
                                                {child.classroom_name
                                                    ? ` · ${child.classroom_name}`
                                                    : ''}
                                            </div>
                                        </td>
                                        <td className="px-3 py-3 text-center">
                                            {child.birth_date ? (
                                                <DateText
                                                    value={child.birth_date}
                                                />
                                            ) : (
                                                <StatusBadge variant="warning">
                                                    Tanggal lahir kosong
                                                </StatusBadge>
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-left">
                                            {child.manual_discounts.length >
                                            0 ? (
                                                <div className="flex flex-wrap gap-1">
                                                    {child.manual_discounts.map(
                                                        (d) => (
                                                            <StatusBadge
                                                                key={d.id}
                                                                variant="success"
                                                            >
                                                                {d.label}
                                                            </StatusBadge>
                                                        ),
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <MoneyText
                                                    amount={child.arrears_total}
                                                    className={
                                                        child.arrears_total > 0
                                                            ? 'font-semibold text-destructive'
                                                            : 'text-foreground'
                                                    }
                                                />
                                                {canViewInvoices && (
                                                    <Link
                                                        href={InvoiceController.studentCard.url(
                                                            child.id,
                                                        )}
                                                        aria-label={`Kartu SPP ${child.name}`}
                                                        title={`Buka kartu SPP ${child.name}`}
                                                        className="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                                                    >
                                                        <ReceiptText
                                                            className="size-3.5"
                                                            strokeWidth={1.75}
                                                        />
                                                    </Link>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t border-border bg-muted/40">
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-3 py-2.5 text-right text-xs font-medium text-muted-foreground"
                                    >
                                        Total tunggakan keluarga
                                    </td>
                                    <td className="px-3 py-2.5 text-right font-semibold">
                                        <MoneyText
                                            amount={family.total_arrears}
                                            className={
                                                family.total_arrears > 0
                                                    ? 'text-destructive'
                                                    : undefined
                                            }
                                        />
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <aside className="space-y-4 rounded-xl border border-border bg-card p-5">
                        <h2 className="text-base font-semibold text-foreground">
                            Cara urutan dihitung
                        </h2>
                        <dl className="space-y-3 text-sm">
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Dasar urutan
                                </dt>
                                <dd className="mt-0.5 font-medium text-foreground">
                                    Tanggal lahir, tertua = anak ke-1
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Siswa dihitung
                                </dt>
                                <dd className="mt-0.5 font-medium text-foreground">
                                    Siswa berstatus aktif saja
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Bila saudara keluar
                                </dt>
                                <dd className="mt-0.5 font-medium text-foreground">
                                    Urutan dihitung ulang otomatis
                                </dd>
                            </div>
                            <div>
                                <dt className="text-xs text-muted-foreground">
                                    Pengaturan diskon
                                </dt>
                                <dd className="mt-0.5 text-foreground">
                                    Diskon dikelola manual per siswa melalui
                                    menu Diskon &amp; Beasiswa.
                                </dd>
                            </div>
                        </dl>
                    </aside>
                </div>
            </div>
        </StaffLayout>
    );
}
