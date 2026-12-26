import { useHttp } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { MediaItem } from '@/types';

export const ACCEPTED: Record<MediaItem['kind'], string> = {
    image: '.jpg,.jpeg,.png,.webp',
    video: '.mp4,.webm',
    document: '.pdf,.docx,.xlsx,.pptx',
};

/** Sends files to the media library one after another, and says which were refused. */
export function useMediaUpload() {
    const http = useHttp<{ file: File | null }, MediaItem>({ file: null });
    const isSending = ref(false);
    const problems = ref<string[]>([]);
    const note = ref('');

    async function upload(files: File[]): Promise<MediaItem[]> {
        const added: MediaItem[] = [];
        isSending.value = true;
        problems.value = [];

        for (const [index, file] of files.entries()) {
            note.value = `Uploading ${index + 1} of ${files.length}: ${file.name}`;
            http.clearErrors();
            http.file = file;

            // A refused file answers with nothing and leaves an error. Anything else throws.
            const item = await http.post('/admin/media').catch(() => undefined);

            if (item) {
                added.push(item);
            } else {
                problems.value.push(
                    http.errors.file ??
                        `${file.name} could not be uploaded. It may be too large, or the connection dropped.`,
                );
            }
        }

        isSending.value = false;
        note.value = '';

        return added;
    }

    return { upload, isSending, problems, note, http };
}
