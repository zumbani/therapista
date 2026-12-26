<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ArticleForm from '@/components/articles/ArticleForm.vue';
import PreviewDialog from '@/components/articles/PreviewDialog.vue';
import CheckField from '@/components/form/CheckField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import Modal from '@/components/site/Modal.vue';
import PageShell from '@/components/site/PageShell.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useArticleDraft } from '@/composables/useArticleDraft';
import type { ArticleDesk } from '@/types';

const props = defineProps<
    ArticleDesk & { canEdit: boolean; isVerified: boolean }
>();
const url = `/practice/articles/${props.article.id}`;
const draft = useArticleDraft(props, url);
const { status, state, missing } = draft;
const isComplete = computed(() => !Object.keys(missing.value).length);

const isPreviewing = ref(false);
const isSubmitting = ref(false);
const form = useForm({
    accuracy: false,
    confidentiality: false,
    rights: false,
    licence: false,
    preferred_publish_at: props.article.preferred_publish_at ?? '',
});

/** The preview and our editors read what is on the server. */
async function after(open: () => void) {
    if (!props.canEdit || (await draft.save(state.value === 'saved'))) {
        open();
    }
}
const submit = () =>
    form.post(`/practice/articles/${props.article.id}/submit`, {
        preserveScroll: true,
    });
</script>

<template>
    <PageShell :title="article.is_update ? 'Change article' : 'Edit article'">
        <template #above
            ><Link href="/practice/articles">My articles</Link></template
        >
        <template #actions>
            <span
                v-if="canEdit"
                class="text-sm"
                :class="
                    ['failed', 'refused', 'conflict'].includes(state)
                        ? 'text-destructive'
                        : 'text-muted-foreground'
                "
                role="status"
                >{{ status }}</span
            >
            <Button
                type="button"
                variant="outline"
                @click="after(() => (isPreviewing = true))"
                >Preview</Button
            >
            <template v-if="canEdit">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="state === 'saving'"
                    @click="draft.save()"
                    >Save draft</Button
                >
                <Button
                    type="button"
                    @click="after(() => (isSubmitting = true))"
                    >Submit for review</Button
                >
            </template>
        </template>
        <div class="mb-6 flex flex-wrap items-center gap-3 text-sm">
            <StatusBadge
                :status="article.status"
                :label="article.status_label"
            />
            <StatusBadge
                v-if="article.changes"
                :status="article.changes.status"
                :label="article.changes.label"
            />
            <span v-if="article.scheduled"
                >Will be published on {{ article.scheduled }}</span
            >
            <a
                v-if="article.live_url"
                :href="article.live_url"
                class="link"
                target="_blank"
                >View the published article</a
            >
            <ConfirmButton
                v-if="canEdit && article.is_update"
                size="sm"
                title="Discard your changes?"
                description="The published article stays as it is. Your changes stay under Earlier versions."
                confirm="Discard changes"
                :url="`/practice/articles/${article.id}/discard`"
                >Discard changes</ConfirmButton
            >
        </div>
        <p
            v-if="canEdit && article.live_url"
            class="mb-6 rounded-xl bg-info-soft px-5 py-4 text-sm"
        >
            Readers keep seeing the published version until our editors have
            approved your changes.
        </p>
        <p
            v-else-if="!canEdit"
            class="mb-6 rounded-xl bg-info-soft px-5 py-4 text-sm"
        >
            You cannot change this article right now, because it is with our
            editors, archived or closed, or your access to articles has ended.
        </p>
        <ArticleForm
            :desk="props"
            :draft="draft"
            pictures-url="/practice/articles/pictures"
            :versions-url="`/practice/articles/${article.id}/versions`"
            :can-edit="canEdit"
            can-upload
        />
        <PreviewDialog
            v-model:open="isPreviewing"
            :url="`/practice/articles/${article.id}/preview`"
        />
        <Modal
            v-model:open="isSubmitting"
            title="Submit for review"
            description="Our editors read every article before it is published. You cannot change it while they do."
        >
            <div v-if="!isVerified" class="text-sm">
                Your profile must be verified before you can submit an article.
                Your draft is safe.
                <Link href="/practice/verification" class="link"
                    >Go to verification</Link
                >
            </div>
            <div v-else-if="!isComplete" class="text-sm">
                <p>A few things are missing:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li v-for="item in missing" :key="item">{{ item }}</li>
                </ul>
            </div>
            <form v-else class="grid gap-4" @submit.prevent="submit">
                <CheckField
                    v-model="form.accuracy"
                    label="I wrote this article, it is accurate as far as I know, and I listed the sources I used."
                    :error="form.errors.accuracy"
                />
                <CheckField
                    v-model="form.confidentiality"
                    label="Nothing in it can identify a client, and it does not diagnose readers or promise results."
                    :error="form.errors.confidentiality"
                />
                <CheckField
                    v-model="form.rights"
                    label="I own or have a licence for all text and pictures, and I said whether I used AI tools."
                    :error="form.errors.rights"
                />
                <CheckField v-model="form.licence" :error="form.errors.licence">
                    I accept the
                    <a href="/contribute" target="_blank" class="link"
                        >guidelines and the terms for publication</a
                    >. I keep ownership of my article.
                </CheckField>
                <TextField
                    v-model="form.preferred_publish_at"
                    type="datetime-local"
                    label="Date you would prefer"
                    hint="South African time. Our editors decide the date."
                    :error="form.errors.preferred_publish_at"
                    optional
                />
                <FormErrors :keys="['form']" />
                <div class="flex justify-end gap-3">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="isSubmitting = false"
                        >Go back</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Send to our editors</Button
                    >
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
