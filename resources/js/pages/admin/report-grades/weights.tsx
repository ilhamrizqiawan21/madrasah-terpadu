import { Head, useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import ReportGradeController from '@/actions/App/Http/Controllers/Admin/ReportGradeController';
import InputError from '@/components/input-error';
import type { AssignmentHeaderProps } from '@/components/report/report-shared';
import {
    AssignmentHeader,
    IntervalLegend,
} from '@/components/report/report-shared';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import StaffLayout from '@/layouts/staff-layout';
import { dashboard } from '@/routes/admin';

type Config = {
    kktp: number;
    mid_weight_summative: number;
    mid_weight_test: number;
    final_weight_summative: number;
    final_weight_mid_test: number;
    final_weight_final_test: number;
};

type Props = AssignmentHeaderProps & {
    config: Config;
    defaultKktp: number;
    submittedTerms: ('mid' | 'final')[];
};

/**
 * Bobot (rapor-sts layar 08): KKTP mapel dan bobot Sumatif LM : STS (serta bobot rapor akhir).
 * Total tidak harus 100; sistem menormalkan (rata-rata tertimbang).
 */
export default function ReportGradeWeights(props: Props) {
    const {
        assignment,
        term,
        terms,
        config,
        defaultKktp,
        submittedTerms,
        can,
    } = props;
    const finalCode = terms.find((t) => t.value === 'final')?.code ?? 'SAS';
    const form = useForm<Config>(config);
    const midSent = submittedTerms.includes('mid');
    const finalSent = submittedTerms.includes('final');
    const editable = can.edit && !finalSent;
    // Kiriman STS mengunci KKTP & bobot STS; bobot rapor akhir masih bisa diatur.
    const locked = (key: keyof Config): boolean =>
        !editable ||
        (midSent &&
            ['kktp', 'mid_weight_summative', 'mid_weight_test'].includes(key));

    const submit = (event: FormEvent): void => {
        event.preventDefault();
        form.put(ReportGradeController.updateConfig.url(assignment.id), {
            preserveScroll: true,
        });
    };

    const field = (key: keyof Config, label: string, suffix = '%') => (
        <div className="space-y-2">
            <Label htmlFor={`w-${key}`}>{label}</Label>
            <div className="flex items-center gap-2">
                <Input
                    id={`w-${key}`}
                    type="number"
                    min={key === 'kktp' ? 1 : 0}
                    max={100}
                    className="w-24 text-center tabular-nums"
                    value={form.data[key]}
                    disabled={locked(key)}
                    onChange={(e) => form.setData(key, Number(e.target.value))}
                />
                {suffix && (
                    <span className="text-sm text-muted-foreground">
                        {suffix}
                    </span>
                )}
            </div>
            <InputError message={form.errors[key]} />
        </div>
    );

    return (
        <StaffLayout
            breadcrumbs={[
                { title: 'Beranda', href: dashboard().url },
                {
                    title: 'Penilaian Rapor',
                    href: ReportGradeController.index.url({ query: { term } }),
                },
                {
                    title: `${assignment.subject} · ${assignment.classroom}`,
                    href: ReportGradeController.show.url(assignment.id, {
                        query: { term },
                    }),
                },
                { title: 'Bobot', href: '#' },
            ]}
        >
            <Head
                title={`Bobot ${assignment.subject} ${assignment.classroom}`}
            />

            <div className="@container space-y-4">
                <AssignmentHeader
                    props={props}
                    active="weights"
                    title={`Bobot · ${assignment.subject} ${assignment.classroom}`}
                />

                <form
                    onSubmit={submit}
                    className="max-w-3xl space-y-6 rounded-xl border bg-card p-5"
                >
                    {(midSent || finalSent) && (
                        <p className="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm">
                            {finalSent
                                ? `Nilai ${finalCode} sudah dikirim. KKTP dan semua bobot terkunci sampai kiriman dibatalkan wali kelas atau operator.`
                                : `Nilai STS sudah dikirim. KKTP dan bobot STS terkunci; bobot rapor ${finalCode} masih bisa diatur.`}
                        </p>
                    )}
                    <InputError
                        message={
                            (form.errors as Record<string, string | undefined>)
                                .config
                        }
                    />

                    <section className="space-y-3">
                        <h2 className="text-base font-semibold">
                            Nilai batas ketercapaian (KKTP) mapel
                        </h2>
                        {field('kktp', 'KKTP', '')}
                        <p className="text-xs text-muted-foreground">
                            Bawaan dari operator: {defaultKktp}. Dipakai untuk
                            predikat nilai rapor dan sebagai KKTP awal lingkup
                            materi baru.
                        </p>
                        <IntervalLegend kktp={form.data.kktp || defaultKktp} />
                    </section>

                    <section className="space-y-3">
                        <h2 className="text-base font-semibold">
                            Bobot Nilai Rapor STS
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Nilai Rapor STS = (Rerata Sumatif Lingkup Materi ×
                            bobot Sumatif) + (Nilai STS × bobot STS). Jika
                            madrasah tidak menyelenggarakan tes STS, isi bobot
                            STS dengan 0.
                        </p>
                        <div className="flex flex-wrap gap-6">
                            {field('mid_weight_summative', 'Sumatif (SUM)')}
                            {field('mid_weight_test', 'STS')}
                        </div>
                    </section>

                    <section className="space-y-3">
                        <h2 className="text-base font-semibold">
                            Bobot Nilai Rapor {finalCode}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Dipakai untuk rapor akhir semester. Sumatif (SUM)
                            dihitung dari semua lingkup materi semester ini.
                        </p>
                        <div className="flex flex-wrap gap-6">
                            {field('final_weight_summative', 'Sumatif (SUM)')}
                            {field('final_weight_mid_test', 'STS')}
                            {field('final_weight_final_test', finalCode)}
                        </div>
                    </section>

                    {editable && (
                        <Button type="submit" disabled={form.processing}>
                            <Save className="size-4" strokeWidth={1.75} />
                            Simpan
                        </Button>
                    )}
                </form>
            </div>
        </StaffLayout>
    );
}

ReportGradeWeights.layout = (page: ReactNode) => page;
