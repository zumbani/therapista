<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import MediaThumb from '@/components/content/MediaThumb.vue';
import MediaUpload from '@/components/content/MediaUpload.vue';
import TextField from '@/components/form/TextField.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import type { MediaItem, Paginated } from '@/types';

/** Choose a file from the media library, or add one on the spot. */
const props = defineProps<{ kind: MediaItem['kind'] }>();
const emit = defineEmits<{ pick: [item: MediaItem] }>();
const open = defineModel<boolean>('open', { required: true });
const titles = {
    image: 'Choose a picture',
    video: 'Choose a video',
    document: 'Choose a document',
};

const list = useHttp<Record<string, never>, Paginated<MediaItem>>({});
const details = useHttp<{ name: string; alt: string }, MediaItem>({
    name: '',
    alt: '',
});
const files = ref<MediaItem[]>([]);
const term = ref('');
const number = ref(1);
const last = ref(1);
const chosen = ref<MediaItem | null>(null);
const failed = ref(false);

async function load(page = 1) {
    failed.value = false;

    try {
        const query = new URLSearchParams({
            picker: '1',
            kind: props.kind,
            q: term.value,
            page: String(page),
        });
        const found = await list.get(`/admin/media?${query}`);
        files.value = page === 1 ? found.data : [...files.value, ...found.data];
        number.value = found.current_page;
        last.value = found.last_page;
    } catch {
        failed.value = true;
    }
}

function choose(item: MediaItem) {
    chosen.value = item;
    details.name = item.name;
    details.alt = item.alt ?? '';
}

function added(items: MediaItem[]) {
    files.value = [...items.toReversed(), ...files.value];
    choose(items[0]);
}

async function use() {
    let item = chosen.value;

    if (item && details.alt !== (item.alt ?? '')) {
        item =
            (await details
                .post(`/admin/media/${item.id}`)
                .catch(() => undefined)) ?? null;
        failed.value = item === null;
    }

    if (!item) {
        return;
    }

    emit('pick', item);
    open.value = false;
}

let timer: ReturnType<typeof setTimeout>;
watch(term, () => {
    clearTimeout(timer);
    timer = setTimeout(() => void load(), 300);
});
watch(
    open,
    (isOpen) => {
        if (isOpen) {
            chosen.value = null;
            term.value = '';
            void load();
        }
    },
    // It may be created already open.
    { immediate: true },
);
</script>

<template>
    <Modal v-model:open="open" :title="titles[kind]" wide>
        <div class="grid gap-5">
            <MediaUpload :kinds="[kind]" @added="added" />
            <TextField
                v-model="term"
                type="search"
                label="Search the library"
                @keydown.enter.prevent
            />
            <ul
                v-if="files.length"
                class="grid max-h-72 grid-cols-2 gap-3 overflow-y-auto p-1 sm:grid-cols-4"
            >
                <li v-for="item in files" :key="item.id">
                    <button
                        type="button"
                        class="block w-full rounded-lg p-1 text-left ring-primary"
                        :class="{ 'ring-2': chosen?.id === item.id }"
                        :aria-pressed="chosen?.id === item.id"
                        @click="choose(item)"
                    >
                        <MediaThumb :item="item" class="w-full" />
                        <span class="mt-1 block truncate text-xs">{{
                            item.name
                        }}</span>
                    </button>
                </li>
            </ul>
            <p
                v-else-if="!list.processing && !failed"
                class="text-sm text-muted-foreground"
            >
                Nothing here yet. Add a file above.
            </p>
            <Button
                v-if="number < last"
                type="button"
                variant="ghost"
                class="justify-self-center"
                :disabled="list.processing"
                @click="load(number + 1)"
                >Show more</Button
            >
            <p v-if="failed" class="text-sm text-destructive" role="alert">
                That did not work. Please try again.
            </p>
            <TextField
                v-if="chosen && kind !== 'document'"
                v-model="details.alt"
                label="Description"
                :maxlength="255"
                hint="Say what it shows, for people who cannot see it. Leave empty if it is only decoration."
                optional
            />
            <div class="flex justify-end gap-3">
                <Button type="button" variant="ghost" @click="open = false"
                    >Go back</Button
                >
                <Button
                    type="button"
                    :disabled="!chosen || details.processing"
                    @click="use"
                    >Use this file</Button
                >
            </div>
        </div>
    </Modal>
</template>
