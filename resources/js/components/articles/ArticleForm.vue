<script setup lang="ts">
import { CircleAlert, CircleCheck, ImagePlus } from '@lucide/vue';
import {
    computed,
    defineAsyncComponent,
    onMounted,
    ref,
    useTemplateRef,
} from 'vue';
import FeedbackList from '@/components/articles/FeedbackList.vue';
import PicturePicker from '@/components/articles/PicturePicker.vue';
import ReadingList from '@/components/articles/ReadingList.vue';
import SourceList from '@/components/articles/SourceList.vue';
import TagField from '@/components/articles/TagField.vue';
import AreaField from '@/components/form/AreaField.vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import { Button } from '@/components/ui/button';
import type { useArticleDraft } from '@/composables/useArticleDraft';
import type { ArticleDesk, ArticlePicture } from '@/types';

const props = defineProps<{
    desk: ArticleDesk;
    draft: ReturnType<typeof useArticleDraft>;
    picturesUrl: string;
    canUpload: boolean;
    canEdit: boolean;
    /** Where an earlier version is put back, or null where that is not offered. */
    versionsUrl: string | null;
}>();
const Editor = defineAsyncComponent(
    () => import('@/components/articles/ArticleEditor.vue'),
);
// The editor needs a browser.
const isReady = ref(false);
onMounted(() => (isReady.value = true));

const { document: doc, errors, missing, warnings, state } = props.draft;
const words = ref(0);
const sources = useTemplateRef<InstanceType<typeof SourceList>>('sources');

const children = computed(
    () =>
        props.desk.options.categories.find(
            (row) => row.value === doc.category_id,
        )?.children ?? [],
);

function chooseCategory(value: string | number | null | undefined) {
    doc.category_id = value ? Number(value) : null;
    doc.subcategory_id = null;
}

const picture = ref(props.desk.picture);
const isPicking = ref(false);
const hasPicked = ref(false);

function choosePicture() {
    hasPicked.value = true;
    isPicking.value = true;
}

function setPicture(chosen: ArticlePicture | null) {
    picture.value = chosen;
    doc.featured_image = chosen?.path ?? null;
    doc.image_caption = chosen?.caption ?? null;
}

const todo = computed(() => Object.values(missing.value));
const seoTitle = computed(() => doc.seo_title || doc.title || 'Title');
const seoText = computed(
    () => doc.seo_description || doc.excerpt || 'Your introduction',
);
const field = (name: string) => errors.value[name];
</script>

<template>
    <div
        v-if="state === 'conflict'"
        class="mb-6 rounded-xl border border-warn bg-warn-soft p-5"
        role="alert"
    >
        <p class="font-semibold">
            This article was changed in another window or by someone else
        </p>
        <p class="mt-1 text-sm">
            Nothing is lost. The version you do not choose stays under Earlier
            versions, or on your screen until you leave.
        </p>
        <div class="mt-3 flex flex-wrap gap-3">
            <Button type="button" @click="draft.keepMine()"
                >Keep what I have here</Button
            >
            <Button type="button" variant="outline" @click="draft.useTheirs()"
                >Open the other version</Button
            >
        </div>
    </div>
    <fieldset
        :disabled="!canEdit"
        class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]"
    >
        <div class="grid min-w-0 gap-6">
            <div class="panel grid gap-4">
                <TextField
                    v-model="doc.title"
                    label="Title"
                    :maxlength="200"
                    :error="field('title')"
                    required
                />
                <TextField
                    v-model="doc.subtitle"
                    label="Subtitle"
                    :maxlength="250"
                    :error="field('subtitle')"
                    optional
                />
                <AreaField
                    v-model="doc.excerpt"
                    label="Introduction"
                    hint="One or two sentences. Readers see this in lists and at the top of the article."
                    :rows="3"
                    :maxlength="500"
                    :error="field('excerpt')"
                    plain
                    required
                />
            </div>
            <div class="min-w-0">
                <Editor
                    v-if="isReady"
                    v-model="doc.content"
                    :sources="doc.references"
                    :pictures-url="picturesUrl"
                    :can-upload="canUpload"
                    :editable="canEdit"
                    @words="words = $event"
                    @add-source="sources?.add()"
                />
                <div
                    v-else
                    class="h-[32rem] animate-pulse rounded-xl border bg-card"
                />
                <p
                    v-if="field('content')"
                    class="mt-2 text-sm text-destructive"
                    role="alert"
                >
                    {{ field('content') }}
                </p>
                <p class="mt-2 text-right text-xs text-muted-foreground">
                    {{ words }} {{ words === 1 ? 'word' : 'words' }}, about
                    {{ Math.max(1, Math.ceil(words / 200)) }} min to read
                </p>
            </div>
            <SourceList
                ref="sources"
                v-model="doc.references"
                :errors="errors"
            />
            <ReadingList v-model="doc.suggested_reading" :errors="errors" />
        </div>

        <aside class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-6">
            <FeedbackList v-if="desk.feedback.length" :items="desk.feedback" />
            <section class="panel text-sm" aria-live="polite">
                <h2 class="text-base font-semibold">Before you send it</h2>
                <ul v-if="todo.length" class="mt-3 grid gap-2">
                    <li
                        v-for="item in todo"
                        :key="item"
                        class="flex gap-2 text-muted-foreground"
                    >
                        <CircleAlert
                            class="mt-0.5 size-4 shrink-0 text-warn"
                            aria-hidden="true"
                        />{{ item }}
                    </li>
                </ul>
                <p v-else class="mt-3 flex gap-2">
                    <CircleCheck
                        class="mt-0.5 size-4 shrink-0 text-good"
                        aria-hidden="true"
                    />Everything needed is there.
                </p>
                <template v-if="warnings.length">
                    <h3 class="mt-4 font-medium">Please look at this again</h3>
                    <ul class="mt-2 grid gap-2 text-muted-foreground">
                        <li v-for="item in warnings" :key="item">
                            {{ item }}
                        </li>
                    </ul>
                </template>
            </section>
            <section class="panel grid gap-4">
                <h2 class="font-semibold">Where it belongs</h2>
                <SelectField
                    :model-value="doc.category_id"
                    label="Category"
                    placeholder="Choose a category"
                    :options="desk.options.categories"
                    :error="field('category_id')"
                    @update:model-value="chooseCategory"
                />
                <SelectField
                    v-if="children.length"
                    v-model="doc.subcategory_id"
                    label="Subcategory"
                    placeholder="Choose a subcategory"
                    :options="children"
                    :error="field('subcategory_id')"
                />
                <TagField
                    v-model="doc.tags"
                    label="Tags"
                    hint="Up to 10. Press Enter after each one."
                    :error="field('tags')"
                />
            </section>
            <section class="panel grid gap-3">
                <h2 class="font-semibold">Main picture</h2>
                <template v-if="picture">
                    <img
                        :src="picture.url"
                        :alt="picture.alt ?? ''"
                        class="aspect-video w-full rounded-lg object-cover"
                    />
                    <TextField
                        v-model="doc.image_caption"
                        label="Caption"
                        :maxlength="300"
                        :error="field('image_caption')"
                        optional
                    />
                    <p class="flex gap-4 text-sm">
                        <button
                            type="button"
                            class="link"
                            @click="choosePicture"
                        >
                            Replace
                        </button>
                        <button
                            type="button"
                            class="text-destructive"
                            @click="setPicture(null)"
                        >
                            Remove
                        </button>
                    </p>
                </template>
                <button
                    v-else
                    type="button"
                    class="flex aspect-video flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed text-sm font-medium hover:border-primary"
                    @click="choosePicture"
                >
                    <ImagePlus class="size-6 text-primary" aria-hidden="true" />
                    Choose a picture
                </button>
            </section>
            <section class="panel grid gap-4">
                <h2 class="font-semibold">Author</h2>
                <div class="flex items-center gap-3">
                    <PersonAvatar
                        :name="desk.author.name"
                        :photo="desk.author.photo"
                        class="size-12 text-base"
                    />
                    <p class="min-w-0 text-sm">
                        <strong class="block">{{ desk.author.name }}</strong>
                        {{ desk.author.title }}
                    </p>
                </div>
                <p class="text-xs text-muted-foreground">
                    The name, title and photo come from the practitioner’s
                    profile.
                </p>
                <Combobox
                    v-model="doc.specialisation_ids"
                    label="Related specialisations"
                    hint="From your profile. Readers who want help see practitioners who work with these."
                    :options="desk.options.specialisations"
                    :error="field('specialisation_ids')"
                    multiple
                    optional
                />
                <Combobox
                    v-model="doc.service_ids"
                    label="Related services"
                    :options="desk.options.services"
                    :error="field('service_ids')"
                    multiple
                    optional
                />
                <SelectField
                    v-model="doc.ai_use"
                    label="Use of AI tools"
                    hint="Readers see a note when AI was used."
                    :options="[
                        { value: 'none', label: 'No AI was used' },
                        {
                            value: 'editing',
                            label: 'To improve language only',
                        },
                        {
                            value: 'drafting',
                            label: 'To help draft, then checked by me',
                        },
                    ]"
                    :error="field('ai_use')"
                />
            </section>
            <section class="panel grid gap-4">
                <h2 class="font-semibold">Search engines</h2>
                <div class="rounded-lg bg-muted/60 p-3 text-sm">
                    <p class="line-clamp-1 font-medium text-info">
                        {{ seoTitle }}
                    </p>
                    <p class="truncate text-xs text-good">
                        /articles/{{ doc.slug || 'made-from-the-title' }}
                    </p>
                    <p class="mt-1 line-clamp-2 text-xs text-muted-foreground">
                        {{ seoText }}
                    </p>
                </div>
                <TextField
                    v-model="doc.seo_title"
                    label="Title in search results"
                    hint="Leave empty to use the article’s title."
                    :maxlength="65"
                    :error="field('seo_title') ?? missing.seo_title"
                    optional
                />
                <AreaField
                    v-model="doc.seo_description"
                    label="Description in search results"
                    hint="Leave empty to use the introduction."
                    :rows="3"
                    :maxlength="160"
                    :error="field('seo_description') ?? missing.seo_description"
                    plain
                    optional
                />
                <TextField
                    v-model="doc.slug"
                    label="Web address"
                    hint="Leave empty to make it from the title. Old addresses keep working."
                    placeholder="made-from-the-title"
                    :maxlength="200"
                    :error="field('slug')"
                    optional
                />
            </section>
            <section v-if="desk.versions.length" class="panel">
                <h2 class="font-semibold">Earlier versions</h2>
                <ul class="mt-3 max-h-72 divide-y overflow-y-auto text-sm">
                    <li
                        v-for="(version, index) in desk.versions"
                        :key="version.id"
                        class="flex items-center justify-between gap-3 py-2.5"
                    >
                        <span class="min-w-0"
                            >{{ version.when }}
                            <span class="block text-xs text-muted-foreground"
                                >{{ version.kind }}, {{ version.who }}</span
                            ></span
                        >
                        <ConfirmButton
                            v-if="index > 0 && versionsUrl && canEdit"
                            size="sm"
                            :title="`Go back to ${version.when}?`"
                            description="That text comes back into the editor. What you have now stays in this list."
                            confirm="Put it back"
                            :destructive="false"
                            :url="`${versionsUrl}/${version.id}`"
                            >Restore</ConfirmButton
                        >
                    </li>
                </ul>
            </section>
        </aside>
        <PicturePicker
            v-if="hasPicked"
            v-model:open="isPicking"
            :url="picturesUrl"
            :can-upload="canUpload"
            @pick="setPicture"
        />
    </fieldset>
</template>
