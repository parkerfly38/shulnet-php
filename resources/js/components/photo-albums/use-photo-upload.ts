import { useTranslation } from '@/hooks/use-translation';
import { useState } from 'react';

export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export interface UploadState {
    done: number;
    total: number;
    failures: { name: string; reason: string }[];
}

const xsrfToken = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

/** Sends photos one at a time, in order. A photo that fails doesn't stop the rest. */
export function usePhotoUpload(url: string, maxBytes: number, onFinish: () => void) {
    const { t } = useTranslation();
    const [state, setState] = useState<UploadState | null>(null);
    const [uploading, setUploading] = useState(false);

    /** Returns why the photo failed, or null when it is added. */
    const send = async (file: File): Promise<string | null> => {
        if (!PHOTO_TYPES.includes(file.type)) return t('This is not a JPEG, PNG or WebP photo.');
        if (file.size > maxBytes) return t('This photo is larger than :size MB.', { size: Math.floor(maxBytes / 1048576) });

        const body = new FormData();
        body.append('photo', file);
        try {
            const response = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() } });
            if (response.ok) return null;
            if (response.status === 419 || response.status === 401) return t('Your login has expired. Reload the page and try again.');
            const answer = await response.json().catch(() => null);
            return answer?.errors?.photo?.[0] ?? t('The server could not take this photo.');
        } catch {
            return t('The connection was lost.');
        }
    };

    const upload = async (files: File[]) => {
        if (uploading || files.length === 0) return;
        const failures: UploadState['failures'] = [];
        setUploading(true);
        setState({ done: 0, total: files.length, failures });
        for (const [index, file] of files.entries()) {
            const reason = await send(file);
            if (reason) failures.push({ name: file.name, reason });
            setState({ done: index + 1, total: files.length, failures: [...failures] });
        }
        setUploading(false);
        onFinish();
    };

    return { upload, uploading, state };
}
