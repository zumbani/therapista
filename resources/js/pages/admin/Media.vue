<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import MediaThumb from '@/components/content/MediaThumb.vue';
import MediaUpload from '@/components/content/MediaUpload.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import { ACCEPTED } from '@/composables/useMediaUpload';
import type { MediaItem, Paginated } from '@/types';

type OwnedItem = MediaItem & { owner: string | null };
const props = defineProps<{
    files: Paginated<OwnedItem>;
    kind: MediaItem['kind'] | null;
    q: string;
    owner: string | null;
}>();
const tabs = computed(() => [
    ...[
        { key: null, label: 'Everything' },
        { key: 'image', label: 'Pictures' },
        { key: 'video', label: 'Video' },
        { key: 'document', label: 'Documents' },
    ].map((tab) => ({
        label: tab.label,
        href: tab.key ? `/admin/media?kind=${tab.key}` : '/admin/media',
        active: !props.owner && props.kind === tab.key,
    })),
    {
        label: 'From practitioners',
        href: '/admin/media?owner=practitioners',
        active: props.owner !== null,
    },
]);

const chosen = ref<OwnedItem | null>(null);
const isOpen = computed({
    get: () => chosen.value !== null,
    set: (open) => {
        if (!open) {
            chosen.value = null;
        }
    },
});
const form = useForm({
    name: '',
    alt: '',
    file: null as File | null,
    captions: null as File | null,
});

function edit(item: OwnedItem) {
    chosen.value = item;
    form.clearErrors();
    form.name = item.name;
    form.alt = item.alt ?? '';
    form.file = null;
    form.captions = null;
}

const save = () =>
    form.post(`/admin/media/${chosen.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => (chosen.value = null),
    });
const first = (event: Event) =>
    (event.target as HTMLInputElement).files?.[0] ?? null;

async function copy(item: MediaItem) {
    await navigator.clipboard.writeText(location.origin + item.url);
    toast.success('Address copied.');
}
</script>

<template>
    <PageShell
        title="Media library"
        description="Pictures, video and documents for the website. Practitioners' verification documents are kept separately and are never shown here."
    >
        <p v-if="owner" class="rounded-xl bg-info-soft px-5 py-4 text-sm">
            Pictures that practitioners uploaded for their own articles. Taking
            one down removes it from every article at once.
        </p>
        <MediaUpload v-else @added="router.reload()" />
        <div class="mt-8 flex flex-wrap items-end justify-between gap-4">
            <TabLinks label="Type of file" :items="tabs" />
            <SearchBox
                :value="q"
                url="/admin/media"
                :keep="{ kind, owner }"
                label="Search files"
            />
        </div>
        <ul
            v-if="files.data.length"
            class="mt-6 grid grid-cols-2 gap-5 sm:grid-cols-3 lg:grid-cols-5"
        >
            <li v-for="item in files.data" :key="item.id">
                <button
                    type="button"
                    class="group block w-full text-left"
                    :aria-label="`Edit ${item.name}`"
                    @click="edit(item)"
                >
                    <MediaThumb :item="item" class="w-full" />
                    <span
                        class="mt-2 block truncate text-sm font-medium group-hover:text-primary"
                        >{{ item.name }}</span
                    >
                    <span class="block text-xs text-muted-foreground"
                        >{{ item.type }}, {{ item.size
                        }}<template v-if="item.kind === 'image' && !item.alt"
                            >, no description</template
                        ><template
                            v-if="item.kind === 'video' && !item.captions"
                            >, no captions</template
                        ></span
                    >
                </button>
            </li>
        </ul>
        <EmptyState
            v-else
            class="mt-8"
            title="No files here"
            text="Add your first file above, or try another search."
        />
        <Pager :page="files" class="mt-8" />

        <Modal v-model:open="isOpen" :title="chosen?.name ?? ''" wide>
            <form
                v-if="chosen"
                class="grid gap-6 md:grid-cols-2"
                @submit.prevent="save"
            >
                <div>
                    <video
                        v-if="chosen.kind === 'video'"
                        :src="chosen.url"
                        controls
                        preload="metadata"
                        class="w-full rounded-lg bg-deep"
                    />
                    <img
                        v-else-if="chosen.kind === 'image'"
                        :src="chosen.url"
                        alt=""
                        class="max-h-80 rounded-lg"
                    />
                    <MediaThumb v-else :item="chosen" />
                    <p class="mt-3 text-sm text-muted-foreground">
                        {{ chosen.type }}, {{ chosen.size
                        }}<template v-if="chosen.width"
                            >, {{ chosen.width }} ×
                            {{ chosen.height }}</template
                        >. Added {{ chosen.date
                        }}<template v-if="chosen.owner">
                            by {{ chosen.owner }}</template
                        >.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" as-child
                            ><a
                                :href="chosen.url"
                                target="_blank"
                                rel="noopener"
                                >Open</a
                            ></Button
                        >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="copy(chosen)"
                            >Copy address</Button
                        >
                    </div>
                </div>
                <div class="grid content-start gap-5">
                    <FormErrors :keys="['file', 'captions']" />
                    <TextField
                        v-model="form.name"
                        label="Name"
                        required
                        :error="form.errors.name"
                    />
                    <TextField
                        v-if="chosen.kind !== 'document'"
                        v-model="form.alt"
                        label="Description"
                        hint="Say what it shows, for people who cannot see it. It is used the next time you place this file, and at once where it is a page's own picture."
                        optional
                        :error="form.errors.alt"
                    />
                    <label class="grid gap-1.5 text-sm font-medium"
                        >Replace the file
                        <input
                            type="file"
                            :accept="ACCEPTED[chosen.kind]"
                            class="text-sm font-normal"
                            @change="form.file = first($event)"
                        /><span
                            class="text-xs font-normal text-muted-foreground"
                            >Every page that uses it shows the new one.</span
                        ></label
                    >
                    <label
                        v-if="chosen.kind === 'video'"
                        class="grid gap-1.5 text-sm font-medium"
                        >{{ chosen.captions ? 'Replace captions' : 'Captions' }}
                        <input
                            type="file"
                            accept=".vtt"
                            class="text-sm font-normal"
                            @change="form.captions = first($event)"
                        /><span
                            class="text-xs font-normal text-muted-foreground"
                            >A .vtt file, for people who cannot hear the
                            video.</span
                        ></label
                    >
                    <div class="flex flex-wrap justify-between gap-3">
                        <Button type="submit" :disabled="form.processing">{{
                            form.processing ? 'Saving…' : 'Save'
                        }}</Button>
                        <ConfirmButton
                            :title="
                                chosen.owner
                                    ? `Take down ${chosen.name}?`
                                    : `Delete ${chosen.name}?`
                            "
                            :description="
                                chosen.owner
                                    ? 'It disappears from every article of this practitioner and cannot be brought back.'
                                    : 'Links to this file from other sites will stop working.'
                            "
                            :confirm="chosen.owner ? 'Take down' : 'Delete'"
                            method="delete"
                            :url="`/admin/media/${chosen.id}`"
                            >{{
                                chosen.owner ? 'Take down' : 'Delete'
                            }}</ConfirmButton
                        >
                    </div>
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
