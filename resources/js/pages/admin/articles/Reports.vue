<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import RichText from '@/components/site/RichText.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TabLinks from '@/components/site/TabLinks.vue';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

type Report = {
    id: number;
    reason: string;
    is_urgent: boolean;
    description: string | null;
    date: string;
    article: {
        id: number;
        title: string;
        author: string;
        status: string;
        status_label: string;
    };
    outcome: string | null;
    handled: string | null;
};
defineProps<{ status: 'open' | 'closed'; reports: Paginated<Report> }>();

const chosen = ref<Report | null>(null);
const isOpen = computed({
    get: () => chosen.value !== null,
    set: (open) => {
        if (!open) {
            chosen.value = null;
        }
    },
});
const form = useForm({ outcome: '' });
const close = () =>
    form.post(`/admin/articles/reports/${chosen.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            chosen.value = null;
            form.reset();
        },
    });
</script>

<template>
    <PageShell
        title="Reports from readers"
        description="Open the article to change it or take it offline, then close the report with what you decided."
    >
        <TabLinks
            label="Reports"
            :items="[
                {
                    label: 'Open',
                    href: '/admin/articles/reports',
                    active: status === 'open',
                },
                {
                    label: 'Closed',
                    href: '/admin/articles/reports?status=closed',
                    active: status === 'closed',
                },
            ]"
        />
        <ul v-if="reports.data.length" class="mt-6 grid gap-4">
            <li v-for="row in reports.data" :key="row.id" class="panel">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2">
                            <strong>{{ row.reason }}</strong>
                            <StatusBadge
                                v-if="row.is_urgent"
                                status="failed"
                                label="Urgent"
                            />
                            <span class="text-sm text-muted-foreground">{{
                                row.date
                            }}</span>
                        </p>
                        <p class="mt-1 text-sm">
                            <Link
                                :href="`/admin/articles/${row.article.id}`"
                                class="link"
                                >{{ row.article.title }}</Link
                            >
                            by {{ row.article.author }} ({{
                                row.article.status_label.toLowerCase()
                            }})
                        </p>
                    </div>
                    <Button
                        v-if="status === 'open'"
                        type="button"
                        variant="outline"
                        @click="chosen = row"
                        >Close report</Button
                    >
                </div>
                <p v-if="row.description" class="mt-3 whitespace-pre-line">
                    {{ row.description }}
                </p>
                <div
                    v-if="row.outcome"
                    class="mt-4 rounded-lg bg-muted/60 p-4 text-sm"
                >
                    <RichText :text="row.outcome" />
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ row.handled }}
                    </p>
                </div>
            </li>
        </ul>
        <EmptyState v-else class="mt-6" title="No reports here" />
        <Pager :page="reports" class="mt-8" />
        <Modal v-model:open="isOpen" title="Close this report?">
            <form class="grid gap-4" @submit.prevent="close">
                <AreaField
                    v-model="form.outcome"
                    label="What you decided"
                    :rows="4"
                    :maxlength="2000"
                    :error="form.errors.outcome"
                    required
                />
                <div class="flex justify-end gap-3">
                    <Button type="button" variant="ghost" @click="chosen = null"
                        >Go back</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Close report</Button
                    >
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
