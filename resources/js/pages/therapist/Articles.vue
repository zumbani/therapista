<script setup lang="ts">
import RichText from '@/components/site/RichText.vue';
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import UpgradeNotice from '@/components/site/UpgradeNotice.vue';
import { Button } from '@/components/ui/button';

type Post = {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    body: string;
    blog_category_id: number | null;
    editor_note: string | null;
    status: string;
    status_label: string;
    updated: string;
};
defineProps<{
    canWrite: boolean;
    categories: { id: number; name: string }[];
    articles: Post[];
}>();

const isOpen = ref(false);
const editing = ref<Post | null>(null);
const form = useForm({
    title: '',
    excerpt: '' as string | null,
    body: '',
    blog_category_id: null as number | null,
});

function open(post: Post | null) {
    editing.value = post;
    form.clearErrors();
    form.title = post?.title ?? '';
    form.excerpt = post?.excerpt ?? '';
    form.body = post?.body ?? '';
    form.blog_category_id = post?.blog_category_id ?? null;
    isOpen.value = true;
}

function save(submit: boolean) {
    form.transform((data) => ({ ...data, submit })).post(
        `/practice/articles${editing.value ? `/${editing.value.id}` : ''}`,
        { preserveScroll: true, onSuccess: () => (isOpen.value = false) },
    );
}
</script>

<template>
    <PageShell
        title="Articles"
        description="Write for the resources section. Your name and a link to your profile appear with each article."
        narrow
    >
        <template v-if="canWrite" #actions>
            <Button @click="open(null)"
                ><Plus aria-hidden="true" />New article</Button
            >
        </template>
        <UpgradeNotice
            v-if="!canWrite && !articles.length"
            title="Share what you know"
            text="Publish articles under your own name. Our editors check each one first."
        />
        <ul v-else-if="articles.length" class="divide-y border-y">
            <li
                v-for="row in articles"
                :key="row.id"
                class="flex flex-wrap items-start justify-between gap-4 py-4"
            >
                <div>
                    <p class="font-medium">
                        <a
                            v-if="row.status === 'published'"
                            :href="`/resources/${row.slug}`"
                            class="hover:underline"
                            >{{ row.title }}</a
                        ><template v-else>{{ row.title }}</template>
                    </p>
                    <p
                        class="mt-1 flex items-center gap-2 text-sm text-muted-foreground"
                    >
                        <StatusBadge
                            :status="row.status"
                            :label="row.status_label"
                        />{{ row.updated }}
                    </p>
                    <RichText
                        v-if="row.editor_note"
                        class="mt-2 rounded-lg bg-warn-soft p-3 text-sm"
                        lead="From the editor:"
                        :text="row.editor_note"
                    />
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="canWrite && row.status !== 'published'"
                        size="sm"
                        variant="outline"
                        @click="open(row)"
                        >Edit</Button
                    >
                    <ConfirmButton
                        size="sm"
                        variant="ghost"
                        title="Delete this article?"
                        description="It is removed from Therapista."
                        confirm="Delete"
                        method="delete"
                        :url="`/practice/articles/${row.id}`"
                        >Delete</ConfirmButton
                    >
                </div>
            </li>
        </ul>
        <EmptyState
            v-else
            title="No articles yet"
            text="Good topics answer a question your clients often ask."
        />
        <Modal
            v-model:open="isOpen"
            wide
            :title="editing ? 'Edit article' : 'New article'"
        >
            <form class="grid gap-4" @submit.prevent="save(true)">
                <TextField
                    v-model="form.title"
                    label="Title"
                    required
                    :error="form.errors.title"
                />
                <SelectField
                    v-model="form.blog_category_id"
                    label="Topic"
                    placeholder="Choose a topic"
                    :options="
                        categories.map((item) => ({
                            value: item.id,
                            label: item.name,
                        }))
                    "
                    :error="form.errors.blog_category_id"
                />
                <AreaField
                    v-model="form.excerpt"
                    label="Summary"
                    optional
                    :rows="2"
                    :maxlength="400"
                    :error="form.errors.excerpt"
                />
                <AreaField
                    v-model="form.body"
                    tools="article"
                    label="Article"
                    :rows="14"
                    :maxlength="40000"
                    hint="Use ## for a heading, **bold** for bold and - for a list. Never include details that could identify a client."
                    :error="form.errors.body"
                />
                <FormErrors />
                <div class="flex flex-wrap justify-end gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="save(false)"
                        >Save draft</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Send to editors</Button
                    >
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
