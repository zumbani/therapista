<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { computed, ref, useTemplateRef, watch } from 'vue';
import CheckField from '@/components/form/CheckField.vue';
import TextField from '@/components/form/TextField.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import type { ArticlePicture, Paginated } from '@/types';

/** The author's own picture library. Our editors choose from it too, and add Therapista's pictures. */
const props = defineProps<{ url: string; canUpload: boolean }>();
const emit = defineEmits<{ pick: [picture: ArticlePicture] }>();
const open = defineModel<boolean>('open', { required: true });

const list = useHttp<Record<string, never>, Paginated<ArticlePicture>>({});
const upload = useHttp<
    {
        file: File | null;
        alt: string;
        caption: string;
        credit: string;
        licence: boolean;
    },
    ArticlePicture
>({ file: null, alt: '', caption: '', credit: '', licence: false });
const removal = useHttp<Record<string, never>, unknown>({});
const files = ref<ArticlePicture[]>([]);
const page = ref({ now: 1, last: 1 });
const term = ref('');
const isAdding = ref(false);
const problem = ref('');
const input = useTemplateRef<HTMLInputElement>('input');
const local = ref<string>();
const isEmpty = computed(() => !files.value.length && !list.processing);

async function load(number = 1) {
    problem.value = '';

    try {
        const found = await list.get(
            `${props.url}?${new URLSearchParams({ q: term.value, page: String(number) })}`,
        );
        files.value =
            number === 1 ? found.data : [...files.value, ...found.data];
        page.value = { now: found.current_page, last: found.last_page };
    } catch {
        problem.value = 'Your pictures could not be loaded. Please try again.';
    }
}

function choose(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    upload.file = file;
    upload.clearErrors();

    if (local.value) {
        URL.revokeObjectURL(local.value);
    }

    local.value = file ? URL.createObjectURL(file) : undefined;
}

async function add() {
    problem.value = '';

    try {
        // A refused picture leaves its errors on the form.
        const added = await upload.post(props.url);

        if (added) {
            use(added);
            upload.reset();
            local.value = undefined;
        }
    } catch {
        problem.value =
            'The picture could not be uploaded. It may be too large, or the connection dropped.';
    }
}

async function remove(picture: ArticlePicture) {
    problem.value = '';
    removal.clearErrors();
    const done = await removal
        .delete(`${props.url}/${picture.id}`)
        .catch(() => null);

    if (done) {
        files.value = files.value.filter((item) => item.id !== picture.id);
    } else {
        problem.value =
            (removal.errors as Record<string, string>).delete ??
            'That did not work. Please try again.';
    }
}

function use(picture: ArticlePicture) {
    emit('pick', picture);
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
            isAdding.value = false;
            void load();
        }
    },
    { immediate: true },
);
</script>

<template>
    <Modal v-model:open="open" title="Choose a picture" wide>
        <form v-if="isAdding" class="grid gap-4" @submit.prevent="add">
            <button
                type="button"
                class="flex min-h-40 w-full items-center justify-center overflow-hidden rounded-xl border-2 border-dashed bg-muted/40 text-sm font-medium hover:border-primary"
                @click="input?.click()"
            >
                <img v-if="local" :src="local" alt="" class="max-h-64" />
                <span v-else class="p-6"
                    >Choose a JPG, PNG or WebP file, up to 10 MB</span
                >
            </button>
            <input
                ref="input"
                type="file"
                class="hidden"
                accept=".jpg,.jpeg,.png,.webp"
                aria-label="Picture file"
                @change="choose"
            />
            <p
                v-if="upload.errors.file"
                class="text-sm text-destructive"
                role="alert"
            >
                {{ upload.errors.file }}
            </p>
            <TextField
                v-model="upload.alt"
                label="Description"
                hint="Say what it shows, for people who cannot see it."
                :maxlength="255"
                :error="upload.errors.alt"
                required
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <TextField
                    v-model="upload.caption"
                    label="Caption"
                    :maxlength="300"
                    :error="upload.errors.caption"
                    optional
                />
                <TextField
                    v-model="upload.credit"
                    label="Credit"
                    hint="The photographer or source, if the licence asks for it."
                    :maxlength="200"
                    :error="upload.errors.credit"
                    optional
                />
            </div>
            <CheckField
                v-model="upload.licence"
                label="I own this picture or have a licence to publish it, and anyone who can be recognised in it has agreed."
                :error="upload.errors.licence"
            />
            <p v-if="problem" class="text-sm text-destructive" role="alert">
                {{ problem }}
            </p>
            <div class="flex flex-wrap justify-end gap-3">
                <Button type="button" variant="ghost" @click="isAdding = false"
                    >Go back</Button
                >
                <Button
                    type="submit"
                    :disabled="!upload.file || upload.processing"
                    >{{
                        upload.processing
                            ? `Uploading ${Math.round(upload.progress?.percentage ?? 0)}%`
                            : 'Upload and use'
                    }}</Button
                >
            </div>
        </form>
        <div v-else class="grid gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <TextField
                    v-model="term"
                    type="search"
                    label="Search pictures"
                    class="min-w-52 flex-1"
                    @keydown.enter.prevent
                />
                <Button v-if="canUpload" type="button" @click="isAdding = true"
                    >Upload a picture</Button
                >
            </div>
            <ul
                v-if="files.length"
                class="grid max-h-[26rem] grid-cols-2 gap-3 overflow-y-auto p-1 sm:grid-cols-4"
            >
                <li v-for="item in files" :key="item.id" class="relative">
                    <button
                        type="button"
                        class="block w-full rounded-lg text-left ring-primary hover:ring-2"
                        @click="use(item)"
                    >
                        <img
                            :src="item.url"
                            :alt="item.alt ?? item.name"
                            loading="lazy"
                            class="aspect-[4/3] w-full rounded-lg object-cover"
                        />
                        <span
                            class="mt-1 block truncate text-xs text-muted-foreground"
                            >{{ item.alt || item.name }}</span
                        >
                    </button>
                    <button
                        v-if="canUpload"
                        type="button"
                        class="absolute top-1.5 right-1.5 rounded-md bg-card/90 p-1.5 text-muted-foreground hover:text-destructive"
                        :aria-label="`Delete ${item.alt || item.name}`"
                        @click="remove(item)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </li>
            </ul>
            <p v-if="isEmpty" class="py-6 text-center text-muted-foreground">
                {{
                    term
                        ? 'No pictures match.'
                        : 'There are no pictures here yet.'
                }}
            </p>
            <Button
                v-if="page.now < page.last"
                type="button"
                variant="ghost"
                class="justify-self-center"
                :disabled="list.processing"
                @click="load(page.now + 1)"
                >Show more</Button
            >
            <p v-if="problem" class="text-sm text-destructive" role="alert">
                {{ problem }}
            </p>
        </div>
    </Modal>
</template>
