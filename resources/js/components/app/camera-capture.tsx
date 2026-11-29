import { Camera, RotateCcw, Upload } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';

type Props = {
    /** Foto tersimpan sebelumnya (mis. saat mengubah data). */
    currentUrl?: string | null;
    onChange: (file: File | null) => void;
    label?: string;
};

/**
 * Ambil foto dari kamera perangkat (getUserMedia), dengan cadangan unggah berkas bila kamera
 * tidak tersedia atau izin ditolak. Hasil berupa File JPEG untuk dikirim lewat form.
 */
export function CameraCapture({ currentUrl, onChange, label = 'Foto' }: Props) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const fileRef = useRef<HTMLInputElement>(null);
    const [live, setLive] = useState(false);
    const [preview, setPreview] = useState<string | null>(currentUrl ?? null);
    const [error, setError] = useState<string | null>(null);

    const stop = (): void => {
        streamRef.current?.getTracks().forEach((t) => t.stop());
        streamRef.current = null;
        setLive(false);
    };

    useEffect(() => stop, []);

    const start = async (): Promise<void> => {
        setError(null);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user' },
                audio: false,
            });
            streamRef.current = stream;
            setLive(true);
            requestAnimationFrame(() => {
                if (videoRef.current) {
                    videoRef.current.srcObject = stream;
                    void videoRef.current.play();
                }
            });
        } catch {
            setError(
                'Kamera tidak bisa dibuka. Izinkan akses kamera atau unggah foto dari berkas.',
            );
        }
    };

    const snap = (): void => {
        const video = videoRef.current;
        if (!video || video.videoWidth === 0) {
            return;
        }
        const canvas = document.createElement('canvas');
        const scale = Math.min(1, 800 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas
            .getContext('2d')
            ?.drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(
            (blob) => {
                if (!blob) {
                    return;
                }
                const file = new File([blob], 'foto-tamu.jpg', {
                    type: 'image/jpeg',
                });
                setPreview(URL.createObjectURL(blob));
                onChange(file);
                stop();
            },
            'image/jpeg',
            0.85,
        );
    };

    const pickFile = (file: File | null): void => {
        if (!file) {
            return;
        }
        setPreview(URL.createObjectURL(file));
        onChange(file);
    };

    return (
        <div className="space-y-2">
            <span className="text-sm font-medium">{label}</span>
            <div className="flex flex-wrap items-start gap-3">
                <div className="flex size-32 items-center justify-center overflow-hidden rounded-lg border border-border bg-muted">
                    {live ? (
                        <video
                            ref={videoRef}
                            muted
                            playsInline
                            className="size-full object-cover"
                            aria-label="Pratinjau kamera"
                        />
                    ) : preview ? (
                        <img
                            src={preview}
                            alt="Foto tamu"
                            className="size-full object-cover"
                        />
                    ) : (
                        <Camera
                            className="size-8 text-muted-foreground"
                            strokeWidth={1.5}
                        />
                    )}
                </div>
                <div className="flex flex-col gap-2">
                    {live ? (
                        <>
                            <Button type="button" size="sm" onClick={snap}>
                                <Camera className="size-4" />
                                Ambil foto
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={stop}
                            >
                                Batal
                            </Button>
                        </>
                    ) : (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => void start()}
                            >
                                {preview ? (
                                    <RotateCcw className="size-4" />
                                ) : (
                                    <Camera className="size-4" />
                                )}
                                {preview ? 'Foto ulang' : 'Nyalakan kamera'}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => fileRef.current?.click()}
                            >
                                <Upload className="size-4" />
                                Unggah berkas
                            </Button>
                        </>
                    )}
                    <input
                        ref={fileRef}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        capture="user"
                        className="hidden"
                        onChange={(e) => pickFile(e.target.files?.[0] ?? null)}
                    />
                </div>
            </div>
            {error && <p className="text-xs text-destructive">{error}</p>}
        </div>
    );
}
