import { Head, Link, useForm } from '@inertiajs/react';
import { Check, CircleAlert } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import PpdbController from '@/actions/App/Http/Controllers/Admin/PpdbController';
import PpdbSelectionSessionController from '@/actions/App/Http/Controllers/Admin/PpdbSelectionSessionController';
import { DateTimeInput } from '@/components/app/date-time-input';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { FeeTab, type SppOption } from '@/components/ppdb/wave/fee-tab';
import { GeneralTab } from '@/components/ppdb/wave/general-tab';
import { InfoTab } from '@/components/ppdb/wave/info-tab';
import { Field, Panel } from '@/components/ppdb/wave/panel';
import { RequirementsTab } from '@/components/ppdb/wave/requirements-tab';
import {
    type InterviewSchedule,
    ScheduleTab,
} from '@/components/ppdb/wave/schedule-tab';
import type { PublicStatus, WaveDetail } from '@/components/ppdb/wave/types';
import { Button } from '@/components/ui/button';
import StaffLayout from '@/layouts/staff-layout';
import { cn } from '@/lib/utils';

type Props = {
    canManage?: boolean;
    wave: WaveDetail;
    publicStatuses: Record<PublicStatus, string>;
    tab: string;
    interview: InterviewSchedule;
    canEditInterview: boolean;
    sppTypes: SppOption[];
    selectedSppName: string | null;
    canViewSchoolCalendar: boolean;
};

/** Gelombang yang masih memakai alur lama: satu-satunya pilihan adalah beralih ke alur bertahap. */
function SwitchFlowPanel({ wave }: { wave: WaveDetail }) {
    const form = useForm({ flow: 'staged', selection_booking_deadline: '' });
    const submit = (e: FormEvent): void => {
        e.preventDefault();
        form.put(PpdbSelectionSessionController.configureFlow.url(wave.id), {
            preserveScroll: true,
        });
    };

    return (
        <form onSubmit={submit}>
            <Panel
                title="Gelombang ini memakai alur lama"
                description="Jadwal seleksi, uang pangkal, dan persyaratan bertahap tersedia setelah beralih. Hanya bisa dilakukan sebelum ada pendaftar."
                footer={
                    <Button
                        type="submit"
                        disabled={form.processing || wave.applicants_count > 0}
                    >
                        Beralih ke alur bertahap
                    </Button>
                }
            >
                <div className="max-w-sm">
                    <Field
                        id="sw-deadline"
                        label="Batas pilih jadwal seleksi (WITA)"
                        error={
                            form.errors.selection_booking_deadline ??
                            form.errors.flow
                        }
                    >
                        <DateTimeInput
                            id="sw-deadline"
                            value={form.data.selection_booking_deadline}
                            onChange={(v) =>
                                form.setData('selection_booking_deadline', v)
                            }
                        />
                    </Field>
                </div>
            </Panel>
        </form>
    );
}

export default function PpdbWaveDetail({
    canManage = true,
    wave,
    publicStatuses,
    tab,
    interview,
    canEditInterview,
    canViewSchoolCalendar,
    sppTypes,
    selectedSppName,
}: Props) {
    const staged = wave.flow === 'staged';
    const tabs: {
        key: string;
        label: string;
        ready?: boolean;
        content: ReactNode;
    }[] = [
        {
            key: 'pendaftaran',
            label: 'Pendaftaran',
            ready: wave.opens_on !== null && wave.closes_on !== null,
            content: <GeneralTab wave={wave} />,
        },
        {
            key: 'jadwal',
            label: 'Jadwal seleksi',
            ready: staged || undefined,
            content: staged ? (
                <ScheduleTab
                    waveId={wave.id}
                    interview={interview}
                    canEdit={canEditInterview}
                    canViewSchoolCalendar={canViewSchoolCalendar}
                />
            ) : (
                <SwitchFlowPanel wave={wave} />
            ),
        },
        ...(staged
            ? [
                  {
                      key: 'uang-pangkal',
                      label: 'Uang pangkal & SPP',
                      ready: wave.entrance_fee !== null,
                      content: (
                          <FeeTab
                              wave={wave}
                              sppTypes={sppTypes}
                              selectedSppName={selectedSppName}
                          />
                      ),
                  },
                  {
                      key: 'persyaratan',
                      label: 'Persyaratan',
                      ready: wave.requirement_definitions.length > 0,
                      content: (
                          <RequirementsTab
                              key={wave.requirement_definitions
                                  .map((d) => d.key)
                                  .join()}
                              wave={wave}
                          />
                      ),
                  },
              ]
            : []),
        {
            key: 'informasi',
            label: 'Informasi',
            content: <InfoTab wave={wave} />,
        },
    ];
    const active = tabs.find((t) => t.key === tab) ?? tabs[0];
    const missing = tabs.filter((t) => t.ready === false);

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Pengaturan PPDB', href: PpdbController.waves.url() },
                {
                    title: wave.name,
                    href: PpdbController.showWave.url(wave.id),
                },
            ]}
        >
            <Head title={`${wave.name} · Pengaturan PPDB`} />

            <div className="@container space-y-4">
                <PageHeader
                    title={wave.name}
                    description={`${wave.unit}, tahun ajaran ${wave.academic_year}. ${wave.applicants_count} pendaftar.`}
                    actions={
                        <StatusBadge
                            variant={
                                wave.public_status === 'open'
                                    ? 'success'
                                    : 'muted'
                            }
                        >
                            {wave.announced_at
                                ? 'Hasil sudah diumumkan'
                                : `Pendaftaran: ${publicStatuses[wave.public_status]}`}
                        </StatusBadge>
                    }
                />

                <nav
                    aria-label="Pengaturan gelombang"
                    className="flex flex-wrap gap-1 rounded-lg border border-border bg-card p-1"
                >
                    {tabs.map((t) => (
                        <Link
                            key={t.key}
                            href={PpdbController.showWave.url(wave.id, {
                                query: { tab: t.key },
                            })}
                            preserveScroll
                            aria-current={
                                t.key === active.key ? 'page' : undefined
                            }
                            className={cn(
                                'flex shrink-0 items-center gap-1.5 rounded-md px-3 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                t.key === active.key
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                            )}
                        >
                            {t.ready === undefined ? null : t.ready ? (
                                <Check className="size-4" aria-hidden />
                            ) : (
                                <CircleAlert className="size-4" aria-hidden />
                            )}
                            {t.label}
                            {t.ready === false ? (
                                <span className="sr-only">(belum diatur)</span>
                            ) : null}
                        </Link>
                    ))}
                </nav>

                {missing.length > 0 && wave.announced_at === null ? (
                    <p className="text-sm text-muted-foreground">
                        Belum diatur:{' '}
                        <span className="font-medium text-foreground">
                            {missing
                                .map((t) =>
                                    t.key === 'pendaftaran'
                                        ? 'Tanggal pendaftaran'
                                        : t.label,
                                )
                                .join(', ')}
                        </span>
                    </p>
                ) : null}

                <fieldset
                    key={`${wave.id}-${active.key}`}
                    disabled={!canManage}
                    className="min-w-0 space-y-4 border-0 p-0"
                >
                    {active.content}
                </fieldset>
            </div>
        </StaffLayout>
    );
}

PpdbWaveDetail.layout = (page: ReactNode) => page;
