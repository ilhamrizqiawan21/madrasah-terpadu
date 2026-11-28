import { Head, router } from '@inertiajs/react';
import { Database, DownloadCloud } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import SystemSettingController from '@/actions/App/Http/Controllers/Admin/SystemSettingController';
import type { DataTableColumn } from '@/components/app/data-table';
import { DataTable } from '@/components/app/data-table';
import { SettingsShell } from '@/components/app/settings-shell';
import { StatTile } from '@/components/app/stat-tile';
import { Button } from '@/components/ui/button';

type BackupRow = {
    name: string;
    size_kb: number;
    created_at: string;
};

type Props = {
    database: {
        connection: string;
        units_count: number;
        students_count: number;
        users_count: number;
    };
    backups: BackupRow[];
};

export default function BackupSettings({ database, backups }: Props) {
    const [creating, setCreating] = useState(false);

    const createBackup = (): void => {
        router.post(
            SystemSettingController.createBackup.url(),
            {},
            {
                preserveScroll: true,
                onStart: () => setCreating(true),
                onFinish: () => setCreating(false),
            },
        );
    };

    const columns: DataTableColumn<BackupRow>[] = [
        {
            key: 'name',
            label: 'Berkas Snapshot',
            render: (row) => (
                <span className="font-mono text-xs font-medium">
                    {row.name}
                </span>
            ),
        },
        {
            key: 'size_kb',
            label: 'Ukuran',
            align: 'center',
            className: 'tabular-nums',
            render: (row) => `${row.size_kb} KB`,
        },
        {
            key: 'created_at',
            label: 'Waktu Dibuat',
            align: 'right',
            className: 'tabular-nums',
            render: (row) => row.created_at,
        },
    ];

    return (
        <SettingsShell
            title="Cadangan Data"
            description="Status basis data dan pembuatan snapshot konfigurasi dasar sekolah."
            wide
            actions={
                <Button
                    type="button"
                    onClick={createBackup}
                    disabled={creating}
                >
                    <DownloadCloud className="size-4" strokeWidth={1.75} />
                    Buat Snapshot Baru
                </Button>
            }
        >
            <Head title="Cadangan Data" />

            <div className="space-y-6">
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <StatTile
                        label="Driver DB"
                        value={database.connection.toUpperCase()}
                        icon={Database}
                        accent="blue"
                    />
                    <StatTile
                        label="Unit Sekolah"
                        value={database.units_count}
                        accent="teal"
                    />
                    <StatTile
                        label="Total Siswa"
                        value={database.students_count}
                        accent="violet"
                    />
                    <StatTile
                        label="Total Pengguna"
                        value={database.users_count}
                        accent="amber"
                    />
                </div>

                <DataTable
                    columns={columns}
                    data={backups}
                    rowKey={(row) => row.name}
                    empty={{
                        title: 'Belum ada snapshot cadangan',
                        description:
                            'Klik Buat Snapshot Baru untuk menyimpan salinan konfigurasi unit, tahun ajaran, dan pengaturan.',
                    }}
                />
            </div>
        </SettingsShell>
    );
}

BackupSettings.layout = (page: ReactNode) => page;
