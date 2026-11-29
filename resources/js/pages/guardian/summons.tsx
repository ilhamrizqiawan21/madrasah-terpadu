import { Head } from '@inertiajs/react';
import { FileText, MailWarning } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import GuardianLayout from '@/layouts/guardian-layout';
import { formatDateTime } from '@/lib/format';

type Letter = {
    id: number;
    letter_number: string;
    subject: string;
    meeting_at: string;
    place: string;
    note: string | null;
    is_upcoming: boolean;
    pdf_url: string;
};

type Props = {
    student: { id: number; name: string };
    letters: Letter[];
};

export default function GuardianSummons({ student, letters }: Props) {
    return (
        <GuardianLayout title="Surat Panggilan">
            <Head title={`Surat Panggilan — ${student.name}`} />

            <div className="space-y-4">
                <div>
                    <h1 className="text-lg font-semibold tracking-tight">
                        Surat panggilan orang tua
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Undangan pertemuan dari Bimbingan Konseling untuk{' '}
                        {student.name}.
                    </p>
                </div>

                {letters.length === 0 ? (
                    <EmptyState
                        icon={MailWarning}
                        title="Tidak ada surat panggilan"
                        description="Bila sekolah mengundang Anda untuk bertemu, suratnya muncul di sini."
                    />
                ) : (
                    <ul className="space-y-3">
                        {letters.map((letter) => (
                            <li
                                key={letter.id}
                                className="space-y-2 rounded-xl border border-border bg-card p-4 text-sm shadow-xs"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <p className="font-medium text-foreground">
                                        {letter.subject}
                                    </p>
                                    <StatusBadge
                                        variant={
                                            letter.is_upcoming
                                                ? 'attention'
                                                : 'muted'
                                        }
                                    >
                                        {letter.is_upcoming
                                            ? 'Akan datang'
                                            : 'Sudah lewat'}
                                    </StatusBadge>
                                </div>
                                <p className="text-muted-foreground">
                                    {formatDateTime(letter.meeting_at)} ·{' '}
                                    {letter.place}
                                </p>
                                {letter.note && (
                                    <p className="whitespace-pre-line text-muted-foreground">
                                        {letter.note}
                                    </p>
                                )}
                                <div className="flex items-center justify-between gap-2 pt-1">
                                    <span className="text-xs text-muted-foreground">
                                        No. {letter.letter_number}
                                    </span>
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="sm"
                                        className="min-h-9"
                                    >
                                        <a
                                            href={letter.pdf_url}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <FileText aria-hidden />
                                            Lihat surat
                                        </a>
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </GuardianLayout>
    );
}
