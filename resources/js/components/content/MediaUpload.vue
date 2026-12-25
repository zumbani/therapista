<script setup lang="ts">
import { Upload } from '@lucide/vue';
import { ref, useTemplateRef } from 'vue';
import { ACCEPTED, useMediaUpload } from '@/composables/useMediaUpload';
import type { MediaItem } from '@/types';

const props = defineProps<{ kinds?: MediaItem['kind'][] }>();
const emit = defineEmits<{ added: [items: MediaItem[]] }>();
const input = useTemplateRef<HTMLInputElement>('input');
const isOver = ref(false);
const { upload, isSending, problems, note, http } = useMediaUpload();
const kinds = props.kinds ?? (['image', 'video', 'document'] as const);
const limits = {
    image: 'Pictures (JPG, PNG, WebP) up to 10 MB',
    video: 'Video (MP4, WebM) up to 100 MB',
    document: 'Documents (PDF, Word, Excel, PowerPoint) up to 20 MB',
};

async function send(files: FileList | null | undefined) {
    isOver.value = false;

    if (!files?.length || isSending.value) {
        return;
    }

    const added = await upload([...files]);

    if (input.value) {
        input.value.value = '';
    }

    if (added.length) {
        emit('added', added);
    }
}
</script>

<template>
    <div>
        <button
            type="button"
            class="flex w-full flex-col items-center gap-1 rounded-xl border-2 border-dashed px-4 py-6 text-center text-sm hover:border-primary"
            :class="isOver ? 'border-primary bg-mist' : ''"
            :disabled="isSending"
            @click="input?.click()"
            @dragover.prevent="isOver = true"
            @dragleave="isOver = false"
            @drop.prevent="send($event.dataTransfer?.files)"
        >
            <Upload class="size-5 text-primary" aria-hidden="true" />
            <span class="font-medium" aria-live="polite">{{
                isSending ? note : 'Choose files or drop them here'
            }}</span>
            <progress
                v-if="isSending"
                class="mt-1 w-56 accent-primary"
                :value="http.progress?.percentage ?? 0"
                max="100"
                aria-label="Upload progress"
            />
            <span v-else class="text-xs text-muted-foreground"
                >{{ kinds.map((kind) => limits[kind]).join('. ') }}. Everything
                here is public.</span
            >
        </button>
        <input
            ref="input"
            type="file"
            multiple
            class="hidden"
            aria-label="Files to upload"
            :accept="kinds.map((kind) => ACCEPTED[kind]).join(',')"
            @change="send(($event.target as HTMLInputElement).files)"
        />
        <ul
            v-if="problems.length"
            class="mt-2 space-y-1 text-sm text-destructive"
            role="alert"
        >
            <li v-for="problem in problems" :key="problem">{{ problem }}</li>
        </ul>
    </div>
</template>
