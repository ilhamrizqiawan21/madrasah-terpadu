import { Head, Link } from '@inertiajs/react';
import { Download, FileSpreadsheet, Upload } from 'lucide-react';
import type { ReactNode } from 'react';
import StudentImportController from '@/actions/App/Http/Controllers/Admin/StudentImportController';
import { SettingsShell } from '@/components/app/settings-shell';
import { Button } from '@/components/ui/button';

export default function ImportHubSettings() {
    return (
        <SettingsShell
            title="Impor Data"
            description="Pusat impor data induk sekolah dari berkas Excel (.xlsx) atau CSV."
        >
            <Head title="Impor Data" />

            <div className="space-y-4">
                <div className="flex flex-col justify-between gap-4 rounded-lg border bg-card p-5 sm:flex-row sm:items-center">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 font-medium">
                            <FileSpreadsheet className="size-4 text-primary" />
                            <span>Impor Siswa & Akun Orang Tua</span>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Unggah berkas Excel untuk mendaftarkan siswa baru,
                            rombel aktif, dan akun wali secara massal.
                        </p>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <Button asChild variant="outline" size="sm">
                            <a href={StudentImportController.template.url()}>
                                <Download className="size-4" />
                                Template
                            </a>
                        </Button>
                        <Button asChild size="sm">
                            <Link href={StudentImportController.create.url()}>
                                <Upload className="size-4" />
                                Mulai Impor
                            </Link>
                        </Button>
                    </div>
                </div>
            </div>
        </SettingsShell>
    );
}

ImportHubSettings.layout = (page: ReactNode) => page;
