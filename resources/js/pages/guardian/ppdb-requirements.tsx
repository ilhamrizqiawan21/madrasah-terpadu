import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import GuardianPpdbController from '@/actions/App/Http/Controllers/Guardian/PpdbController';
import { StagedRequirements } from '@/components/ppdb/staged-requirements';
import type { RequirementsSummary } from '@/components/ppdb/staged-requirements';
import { Button } from '@/components/ui/button';
import GuardianLayout from '@/layouts/guardian-layout';

type Props = {
    applicant: {
        id: number;
        name: string;
        registration_number: string;
        unit: string;
        wave: string;
        converted: boolean;
    };
    requirementsSummary: RequirementsSummary;
};

/** Persyaratan PPDB bertahap diisi wali atas nama anak (ADR-056 butir 3). */
export default function GuardianPpdbRequirements({
    applicant,
    requirementsSummary,
}: Props) {
    return (
        <GuardianLayout title="Persyaratan PPDB" requireChild={false}>
            <Head title={`Persyaratan PPDB · ${applicant.name}`} />

            <div className="space-y-4">
                <Link
                    href="/wali"
                    className="inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-medium text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <ArrowLeft className="size-4" strokeWidth={1.75} />
                    Kembali ke beranda
                </Link>

                <div>
                    <h2 className="text-lg font-semibold">{applicant.name}</h2>
                    <p className="text-sm text-muted-foreground">
                        {applicant.registration_number} · {applicant.unit} ·{' '}
                        {applicant.wave}
                    </p>
                </div>

                <StagedRequirements
                    summary={requirementsSummary}
                    converted={applicant.converted}
                    answersUrl={GuardianPpdbController.storeAnswers.url(
                        applicant.id,
                    )}
                    uploadUrl={GuardianPpdbController.uploadDocument.url(
                        applicant.id,
                    )}
                    downloadUrl={(id) =>
                        GuardianPpdbController.downloadDocument.url(id)
                    }
                    lockedAction={
                        <Button asChild size="sm">
                            <Link href="/wali/tagihan">Buka Tagihan</Link>
                        </Button>
                    }
                />
            </div>
        </GuardianLayout>
    );
}
