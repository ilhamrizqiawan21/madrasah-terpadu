import QrScanner from 'qr-scanner';

export type ScanTone = 'success' | 'warning' | 'error';

export function playScanTone(tone: ScanTone): void {
    if (typeof window === 'undefined') {
        return;
    }

    const AudioCtx = window.AudioContext;

    if (!AudioCtx) {
        return;
    }

    try {
        const ctx = new AudioCtx();
        const now = ctx.currentTime;

        const playBeep = (
            frequency: number,
            startOffset: number,
            duration: number,
        ): void => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = tone === 'error' ? 'triangle' : 'sine';
            osc.frequency.setValueAtTime(frequency, now + startOffset);
            gain.gain.setValueAtTime(0.14, now + startOffset);
            gain.gain.exponentialRampToValueAtTime(
                0.001,
                now + startOffset + duration,
            );
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now + startOffset);
            osc.stop(now + startOffset + duration);
        };

        if (tone === 'success') {
            playBeep(880, 0, 0.12);
            playBeep(1174, 0.13, 0.16);
        } else if (tone === 'warning') {
            playBeep(660, 0, 0.16);
            playBeep(520, 0.18, 0.18);
        } else {
            playBeep(310, 0, 0.24);
        }

        window.setTimeout(() => {
            void ctx.close();
        }, 600);
    } catch {
        // Audio diblokir browser sebelum interaksi pengguna; abaikan.
    }
}

export type CameraScannerHandle = {
    stop: () => void;
};

/**
 * Pemindai QR kamera memakai `qr-scanner` saja. Pustaka ini sudah memakai BarcodeDetector
 * bawaan bila browser benar-benar mendukung `qr_code`, dan jatuh ke worker ZXing bila
 * tidak. Sebelumnya kita memanggil BarcodeDetector sendiri: di Chrome desktop (Windows/
 * Linux) objeknya ada tetapi `detect()` selalu gagal, galatnya ditelan per frame, dan
 * fallback tidak pernah jalan sehingga kamera tampak aktif tetapi QR tak pernah terbaca.
 */
export async function startQrCameraScanner(
    video: HTMLVideoElement,
    onDetected: (value: string) => void,
    onError: (message: string) => void,
): Promise<CameraScannerHandle> {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        onError(
            'Kamera hanya bisa dipakai lewat HTTPS. Buka aplikasi dengan alamat https:// atau gunakan scanner barcode.',
        );

        return { stop: () => undefined };
    }

    const scanner = new QrScanner(
        video,
        (result) => {
            const code = result.data?.trim();

            if (code) {
                onDetected(code);
            }
        },
        {
            preferredCamera: 'environment',
            highlightScanRegion: true,
            highlightCodeOutline: true,
            maxScansPerSecond: 10,
            // Kotak pindai persegi 75% sisi pendek video, didekode pada 600 px:
            // cukup tajam untuk QR kartu 25 mm dari jarak 10–25 cm, tetap ringan di HP.
            calculateScanRegion: (v) => {
                const size = Math.round(
                    Math.min(v.videoWidth, v.videoHeight) * 0.75,
                );
                const target = Math.min(size, 600);

                return {
                    x: Math.round((v.videoWidth - size) / 2),
                    y: Math.round((v.videoHeight - size) / 2),
                    width: size,
                    height: size,
                    downScaledWidth: target,
                    downScaledHeight: target,
                };
            },
            onDecodeError: () => {
                // Frame tanpa QR; normal, lanjut frame berikutnya.
            },
        },
    );

    try {
        await scanner.start();
    } catch (error) {
        console.warn('Kamera gerbang tidak dapat dibuka:', error);
        scanner.destroy();
        onError(
            'Kamera tidak dapat diakses. Pastikan izin kamera diaktifkan atau gunakan scanner barcode.',
        );

        return { stop: () => undefined };
    }

    return {
        stop: () => {
            scanner.stop();
            scanner.destroy();
        },
    };
}

/**
 * Rapikan teks sebelum diucapkan. Mesin suara membaca kata HURUF BESAR sebagai
 * singkatan dan mengejanya per huruf (mis. "ALESHA" → "A-L-E-S-H-A"), padahal nama
 * siswa disimpan kapital semua. Kata kapital diubah ke huruf kapital awal, dan
 * singkatan nama yang umum ("Muh.", "Moh.") dibaca utuh.
 */
export function textForSpeech(text: string): string {
    return text
        .replace(/\b(?:MUH|MOH|MOCH|MHD|MUHD)\b\.?/giu, 'Muhammad')
        .replace(
            /\p{Lu}{2,}/gu,
            (word) => word.charAt(0) + word.slice(1).toLocaleLowerCase('id-ID'),
        );
}

/**
 * Ucapkan teks dengan suara bahasa Indonesia (Web Speech API). Ucapan
 * sebelumnya dibatalkan agar antrean scan beruntun tidak menumpuk.
 * Tidak melakukan apa pun bila browser tidak mendukung.
 */
export function speakIndonesian(text: string): void {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) {
        return;
    }

    const synth = window.speechSynthesis;
    synth.cancel();

    const utterance = new SpeechSynthesisUtterance(textForSpeech(text));
    utterance.lang = 'id-ID';
    utterance.rate = 0.95;
    utterance.pitch = 1.05;

    const voice = synth
        .getVoices()
        .find((v) => v.lang.toLowerCase().replace('_', '-').startsWith('id'));

    if (voice) {
        utterance.voice = voice;
    }

    synth.speak(utterance);
}
