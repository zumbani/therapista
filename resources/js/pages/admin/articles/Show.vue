<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { CircleAlert, Flag, Pin } from '@lucide/vue';
import { computed, ref } from 'vue';
import ArticleBody from '@/components/articles/ArticleBody.vue';
import FeedbackList from '@/components/articles/FeedbackList.vue';
import PreviewDialog from '@/components/articles/PreviewDialog.vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type {
    ArticleAuthor,
    ArticleFeedback,
    ArticleRow,
    ArticleVersion,
    KnowledgeArticle,
    Option,
} from '@/types';

const props = defineProps<{
    article: ArticleRow & {
        is_urgent: boolean;
        is_pinned: boolean;
        is_deleted: boolean;
        preferred: string | null;
        live_url: string | null;
        scheduled_input: string | null;
    };
    page: KnowledgeArticle;
    author: ArticleAuthor & { id: number };
    search: {
        title: string | null;
        description: string | null;
        slug: string | null;
    };
    changed: string[] | null;
    warnings: string[];
    missing: string[];
    canManage: boolean;
    actions: string[];
    feedback: ArticleFeedback[];
    history: {
        id: number;
        from: string | null;
        to: string;
        is_update: boolean;
        note: string | null;
        who: string;
        when: string;
    }[];
    versions: ArticleVersion[];
    placements: Option[];
    placed: string[];
    reports: {
        id: number;
        reason: string;
        description: string | null;
        status: string;
        date: string;
    }[];
    counts: Record<
        | 'views_count'
        | 'bookmarks_count'
        | 'shares_count'
        | 'helpful_count'
        | 'not_helpful_count',
        number
    >;
}>();

const can = (action: string) => props.actions.includes(action);
const base = `/admin/articles/${props.article.id}`;

/** Decisions that come with words or a date. */
const dialogs: Record<
    string,
    { title: string; text: string; button: string; label?: string }
> = {
    approve: {
        title: 'Approve this article?',
        text: 'Check the facts, the sources and the author’s claims first.',
        button: 'Approve',
        label: 'Comment for the author',
    },
    'request-changes': {
        title: 'Request changes',
        text: 'The article goes back to the author, who sees your comments.',
        button: 'Send back',
        label: 'What needs to change',
    },
    reject: {
        title: 'Reject this article?',
        text: 'The author is told, with your reason. They can still copy it into a new draft.',
        button: 'Reject',
        label: 'Reason',
    },
    comment: {
        title: 'Comment to the author',
        text: 'Only the author and our editors see this.',
        button: 'Send',
        label: 'Comment',
    },
    schedule: {
        title: 'Choose a publication date',
        text: 'South African time. The article is published by itself.',
        button: 'Schedule',
    },
    unpublish: {
        title: 'Take this article offline?',
        text: 'Readers can no longer open it. The author is told why.',
        button: 'Unpublish',
        label: 'Reason',
    },
};
const asking = ref<string | null>(null);
const isAsking = computed({
    get: () => asking.value !== null,
    set: (open) => {
        if (!open) {
            asking.value = null;
        }
    },
});
const dialog = computed(() => dialogs[asking.value ?? '']);
const form = useForm({
    comments: '',
    at: props.article.scheduled_input ?? '',
    publish: false,
    needs_changes: false,
});

function ask(action: string) {
    form.reset();
    form.clearErrors();
    asking.value = action;
}
const send = () =>
    form.post(`${base}/${asking.value}`, {
        preserveScroll: true,
        onSuccess: () => (asking.value = null),
    });
const act = (action: string) =>
    router.post(`${base}/${action}`, {}, { preserveScroll: true });

const places = useForm({ placements: [...props.placed] });
const place = (value: string, on: boolean) => {
    places.placements = on
        ? [...places.placements, value]
        : places.placements.filter((item) => item !== value);
    places.put(`${base}/placements`, { preserveScroll: true });
};
const isPreviewing = ref(false);
</script>

<template>
    <PageShell title="Article">
        <template #above><Link href="/admin/articles">Articles</Link></template>
        <template #actions>
            <Button
                v-if="!article.is_deleted"
                type="button"
                variant="outline"
                @click="isPreviewing = true"
                >Preview</Button
            >
            <Button v-if="can('edit')" as-child variant="outline"
                ><Link :href="`${base}/edit`">Edit</Link></Button
            >
            <Button
                v-if="can('start')"
                type="button"
                variant="outline"
                @click="act('start')"
                >Start review</Button
            >
            <Button
                v-if="can('request-changes')"
                type="button"
                variant="outline"
                @click="ask('request-changes')"
                >Request changes</Button
            >
            <Button
                v-if="can('reject')"
                type="button"
                variant="outline"
                @click="ask('reject')"
                >Reject</Button
            >
            <Button v-if="can('approve')" type="button" @click="ask('approve')"
                >Approve</Button
            >
            <Button
                v-if="can('schedule')"
                type="button"
                variant="outline"
                @click="ask('schedule')"
                >{{ article.scheduled ? 'Move date' : 'Schedule' }}</Button
            >
            <Button
                v-if="can('cancel-schedule')"
                type="button"
                variant="outline"
                @click="act('cancel-schedule')"
                >Cancel schedule</Button
            >
            <Button v-if="can('publish')" type="button" @click="act('publish')"
                >Publish now</Button
            >
            <Button
                v-if="can('unpublish')"
                type="button"
                variant="outline"
                @click="ask('unpublish')"
                >Unpublish</Button
            >
            <Button
                v-if="can('undelete')"
                type="button"
                @click="act('undelete')"
                >Bring back</Button
            >
        </template>

        <div class="mb-6 flex flex-wrap items-center gap-3 text-sm">
            <StatusBadge
                :status="article.status"
                :label="article.is_deleted ? 'Deleted' : article.status_label"
            />
            <StatusBadge
                v-if="article.changes"
                :status="article.changes.status"
                :label="article.changes.label"
            />
            <span v-if="article.scheduled"
                >Goes online on {{ article.scheduled }}</span
            >
            <span v-if="article.preferred" class="text-muted-foreground"
                >The author would prefer {{ article.preferred }}</span
            >
            <a
                v-if="article.live_url"
                :href="article.live_url"
                class="link"
                target="_blank"
                >View the published article</a
            >
        </div>
        <p
            v-if="!canManage"
            class="mb-6 rounded-xl bg-info-soft px-5 py-4 text-sm"
        >
            This is your own article, so another editor has to decide about it.
        </p>
        <FormErrors
            class="mb-6"
            :keys="['comments', 'at', 'scheduled_at', 'delete']"
        />

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <article class="panel min-w-0 sm:p-10">
                <div class="mx-auto max-w-3xl">
                    <p
                        v-if="changed"
                        class="mb-6 rounded-lg bg-info-soft p-4 text-sm"
                    >
                        <strong
                            >These are changes to a published article.</strong
                        >
                        {{
                            changed.length
                                ? `Changed: ${changed.join(', ')}.`
                                : 'Nothing differs from the published version.'
                        }}
                    </p>
                    <p class="text-sm font-medium text-clay">
                        {{ page.category?.name ?? 'No category yet'
                        }}<template v-if="page.subcategory"
                            >, {{ page.subcategory.name }}</template
                        >
                    </p>
                    <h2 class="display mt-2 text-3xl leading-tight">
                        {{ article.title }}
                    </h2>
                    <p v-if="page.subtitle" class="mt-2 text-lg">
                        {{ page.subtitle }}
                    </p>
                    <p class="mt-4 leading-relaxed text-muted-foreground">
                        {{ page.excerpt }}
                    </p>
                    <figure v-if="page.image" class="mt-6">
                        <img
                            :src="page.image.src"
                            :srcset="page.image.srcset ?? undefined"
                            sizes="(min-width: 768px) 720px, 100vw"
                            :alt="page.image.alt"
                            class="w-full rounded-xl"
                        />
                        <figcaption
                            v-if="page.caption"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            {{ page.caption }}
                        </figcaption>
                    </figure>
                    <ArticleBody class="mt-8" :article="page" />
                </div>
            </article>

            <aside class="grid min-w-0 gap-6 text-sm">
                <section class="panel">
                    <h2 class="text-base font-semibold">{{ author.name }}</h2>
                    <p class="text-muted-foreground">
                        {{ author.title
                        }}<template v-if="author.province"
                            >, {{ author.province }}</template
                        >
                    </p>
                    <p class="mt-2">
                        <span v-if="author.verified" class="text-good"
                            >Verified</span
                        ><span v-else class="text-destructive"
                            >Not verified</span
                        ><template
                            v-for="row in author.credentials"
                            :key="row.number"
                            >, {{ row.abbreviation }} {{ row.number }}</template
                        >
                    </p>
                    <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
                        <Link
                            :href="`/admin/therapists/${author.id}`"
                            class="link"
                            >Account</Link
                        >
                        <Link
                            :href="`/admin/articles?view=all&author=${author.id}`"
                            class="link"
                            >Other articles</Link
                        >
                    </p>
                </section>
                <section v-if="missing.length || warnings.length" class="panel">
                    <h2 class="text-base font-semibold">Look at this again</h2>
                    <ul class="mt-3 grid gap-2">
                        <li
                            v-for="item in [...missing, ...warnings]"
                            :key="item"
                            class="flex gap-2"
                        >
                            <CircleAlert
                                class="mt-0.5 size-4 shrink-0 text-warn"
                                aria-hidden="true"
                            />{{ item }}
                        </li>
                    </ul>
                </section>
                <section v-if="reports.length" class="panel">
                    <h2 class="text-base font-semibold">Reports</h2>
                    <ul class="mt-2 divide-y">
                        <li v-for="row in reports" :key="row.id" class="py-2.5">
                            <strong>{{ row.reason }}</strong>, {{ row.date }}
                            <p class="text-muted-foreground">
                                {{ row.description }}
                            </p>
                        </li>
                    </ul>
                    <Link href="/admin/articles/reports" class="link"
                        >Answer reports</Link
                    >
                </section>
                <section v-if="can('place')" class="panel">
                    <h2 class="text-base font-semibold">Where it is shown</h2>
                    <div class="mt-3 grid gap-3">
                        <CheckField
                            v-for="item in placements"
                            :key="item.value"
                            :model-value="
                                places.placements.includes(String(item.value))
                            "
                            :label="item.label"
                            @update:model-value="
                                place(String(item.value), $event === true)
                            "
                        />
                    </div>
                    <Link
                        href="/admin/articles/placements"
                        class="link mt-3 inline-block"
                        >Order and dates</Link
                    >
                </section>
                <section
                    v-if="actions.length && !article.is_deleted"
                    class="panel flex flex-wrap gap-2"
                >
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="ask('comment')"
                        >Comment</Button
                    >
                    <Button
                        v-if="can('urgent')"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="act('urgent')"
                        ><Flag />
                        {{
                            article.is_urgent ? 'Not urgent' : 'Mark urgent'
                        }}</Button
                    >
                    <Button
                        v-if="can('pin')"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="act('pin')"
                        ><Pin />
                        {{ article.is_pinned ? 'Unpin' : 'Pin to top' }}</Button
                    >
                    <ConfirmButton
                        v-if="can('archive')"
                        size="sm"
                        title="Archive this article?"
                        description="Readers can no longer open it. You can restore it later."
                        confirm="Archive"
                        :url="`${base}/archive`"
                        >Archive</ConfirmButton
                    >
                    <Button
                        v-if="can('restore')"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="act('restore')"
                        >Restore</Button
                    >
                    <ConfirmButton
                        v-if="can('delete')"
                        size="sm"
                        title="Delete this article?"
                        description="It disappears from the site and from the author’s list. Editors still find it under Deleted, and the audit log records it."
                        confirm="Delete"
                        method="delete"
                        :url="base"
                        >Delete</ConfirmButton
                    >
                </section>
                <section class="panel">
                    <h2 class="text-base font-semibold">Search engines</h2>
                    <dl class="mt-2 grid gap-2">
                        <div>
                            <dt class="text-muted-foreground">Address</dt>
                            <dd class="break-all">
                                /articles/{{
                                    search.slug ?? 'made from the title'
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Title</dt>
                            <dd>{{ search.title ?? article.title }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Description</dt>
                            <dd>{{ search.description ?? page.excerpt }}</dd>
                        </div>
                    </dl>
                </section>
                <section v-if="article.published" class="panel">
                    <h2 class="text-base font-semibold">Readers</h2>
                    <p class="mt-2">
                        {{ counts.views_count }} views,
                        {{ counts.shares_count }} shares,
                        {{ counts.bookmarks_count }} saved,
                        {{ counts.helpful_count }} found it helpful and
                        {{ counts.not_helpful_count }} did not.
                    </p>
                </section>
                <FeedbackList v-if="feedback.length" :items="feedback" />
                <section class="panel">
                    <h2 class="text-base font-semibold">History</h2>
                    <ol class="mt-2 max-h-96 divide-y overflow-y-auto">
                        <li v-for="row in history" :key="row.id" class="py-2.5">
                            <strong class="font-medium"
                                >{{ row.is_update ? 'Changes: ' : ''
                                }}{{ row.to }}</strong
                            ><template v-if="row.note"
                                >. {{ row.note }}</template
                            >
                            <span class="block text-xs text-muted-foreground"
                                >{{ row.who }}, {{ row.when }}</span
                            >
                        </li>
                        <li
                            v-if="!history.length"
                            class="py-2.5 text-muted-foreground"
                        >
                            Not submitted yet.
                        </li>
                    </ol>
                </section>
            </aside>
        </div>

        <PreviewDialog v-model:open="isPreviewing" :url="`${base}/preview`" />
        <Modal
            v-model:open="isAsking"
            :title="dialog?.title ?? ''"
            :description="dialog?.text"
        >
            <form v-if="dialog" class="grid gap-4" @submit.prevent="send">
                <AreaField
                    v-if="dialog.label"
                    v-model="form.comments"
                    :label="dialog.label"
                    :rows="5"
                    :maxlength="5000"
                    :error="form.errors.comments"
                    :optional="asking === 'approve'"
                />
                <TextField
                    v-if="asking === 'schedule'"
                    v-model="form.at"
                    type="datetime-local"
                    label="Date and time"
                    :error="
                        form.errors.at ??
                        (form.errors as Record<string, string>).scheduled_at
                    "
                    required
                />
                <CheckField
                    v-if="asking === 'approve' && !changed"
                    v-model="form.publish"
                    label="Publish it straight away"
                />
                <p
                    v-if="asking === 'approve' && changed"
                    class="text-sm text-muted-foreground"
                >
                    Readers see the changes at once.
                </p>
                <CheckField
                    v-if="asking === 'unpublish'"
                    v-model="form.needs_changes"
                    label="The author has to change it before it can come back"
                />
                <FormErrors :keys="['form']" />
                <div class="flex justify-end gap-3">
                    <Button type="button" variant="ghost" @click="asking = null"
                        >Go back</Button
                    >
                    <Button
                        type="submit"
                        :variant="
                            ['reject', 'unpublish'].includes(asking ?? '')
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="form.processing"
                        >{{ dialog.button }}</Button
                    >
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
