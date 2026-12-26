<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ArticleForm from '@/components/articles/ArticleForm.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';
import { useArticleDraft } from '@/composables/useArticleDraft';
import type { ArticleDesk } from '@/types';

const props = defineProps<ArticleDesk>();
const draft = useArticleDraft(props, `/admin/articles/${props.article.id}`);
const { status, state } = draft;
</script>

<template>
    <PageShell title="Edit article">
        <template #above
            ><Link :href="`/admin/articles/${article.id}`">{{
                article.title
            }}</Link></template
        >
        <template #actions>
            <span class="text-sm text-muted-foreground" role="status">{{
                status
            }}</span>
            <Button
                type="button"
                :disabled="state === 'saving'"
                @click="draft.save()"
                >Save</Button
            >
        </template>
        <p
            v-if="article.live_url && !article.is_update"
            class="mb-6 rounded-xl bg-warn-soft px-5 py-4 text-sm"
        >
            This article is published. Readers see every change as soon as it is
            saved.
        </p>
        <ArticleForm
            :desk="props"
            :draft="draft"
            :pictures-url="`/admin/articles/${article.id}/pictures`"
            :versions-url="null"
            :can-upload="false"
            can-edit
        />
    </PageShell>
</template>
