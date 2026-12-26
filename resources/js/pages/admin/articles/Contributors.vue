<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import CheckField from '@/components/form/CheckField.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import Modal from '@/components/site/Modal.vue';
import Pager from '@/components/site/Pager.vue';
import PageShell from '@/components/site/PageShell.vue';
import SearchBox from '@/components/site/SearchBox.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import type { Option, Paginated } from '@/types';

type Row = {
    id: number;
    name: string;
    title: string | null;
    is_verified: boolean;
    articles: number;
    live: number;
    in_package: boolean;
    is_paused: boolean;
    pause_reason: string | null;
    recognitions: string[];
};
const props = defineProps<{
    q: string;
    recognitions: Option[];
    contributors: Paginated<Row>;
}>();

const chosen = ref<Row | null>(null);
const isOpen = computed({
    get: () => chosen.value !== null,
    set: (open) => {
        if (!open) {
            chosen.value = null;
        }
    },
});
const form = useForm({
    is_paused: false,
    pause_reason: '' as string | null,
    recognitions: [] as string[],
});

function edit(row: Row) {
    form.clearErrors();
    form.is_paused = row.is_paused;
    form.pause_reason = row.pause_reason ?? '';
    form.recognitions = [...row.recognitions];
    chosen.value = row;
}
const toggle = (value: string, on: boolean) =>
    (form.recognitions = on
        ? [...form.recognitions, value]
        : form.recognitions.filter((item) => item !== value));
const save = () =>
    form.put(`/admin/articles/contributors/${chosen.value?.id}`, {
        preserveScroll: true,
        onSuccess: () => (chosen.value = null),
    });
const labels = (row: Row) =>
    props.recognitions
        .filter((item) => row.recognitions.includes(String(item.value)))
        .map((item) => item.label)
        .join(', ');
const access = (row: Row) =>
    row.is_paused
        ? ['suspended', 'Paused']
        : !row.in_package
          ? ['quiet', 'Not in package']
          : row.is_verified
            ? ['active', 'Can submit']
            : ['pending', 'Drafts only, not verified'];
</script>

<template>
    <PageShell
        title="Contributors"
        description="Whether a practitioner can write articles depends on their package and verification. Here you can pause someone, or thank them with a recognition. Search to find practitioners who have not written yet."
    >
        <SearchBox
            url="/admin/articles/contributors"
            label="Search practitioners"
            :value="q"
        />
        <TableBox v-if="contributors.data.length" class="mt-5">
            <thead>
                <tr>
                    <th>Practitioner</th>
                    <th class="text-right">Published</th>
                    <th class="text-right">All articles</th>
                    <th>Access</th>
                    <th>Recognition</th>
                    <th><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in contributors.data" :key="row.id">
                    <td>
                        <Link
                            :href="`/admin/articles?view=all&author=${row.id}`"
                            class="link"
                            >{{ row.name }}</Link
                        >
                        <span class="block text-xs text-muted-foreground">{{
                            row.title
                        }}</span>
                    </td>
                    <td class="text-right tabular-nums">{{ row.live }}</td>
                    <td class="text-right tabular-nums">{{ row.articles }}</td>
                    <td>
                        <StatusBadge
                            :status="access(row)[0]"
                            :label="access(row)[1]"
                        />
                    </td>
                    <td>{{ labels(row) || '–' }}</td>
                    <td class="text-right">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            :aria-label="`Change ${row.name}`"
                            @click="edit(row)"
                            >Change</Button
                        >
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <EmptyState
            v-else
            class="mt-5"
            :title="q ? 'Nobody found' : 'Nobody has written an article yet'"
        />
        <Pager :page="contributors" class="mt-8" />
        <Modal v-model:open="isOpen" :title="chosen?.name ?? ''">
            <form class="grid gap-5" @submit.prevent="save">
                <fieldset class="grid gap-3">
                    <legend class="mb-3 font-medium">Recognition</legend>
                    <CheckField
                        v-for="item in recognitions"
                        :key="item.value"
                        :model-value="
                            form.recognitions.includes(String(item.value))
                        "
                        :label="item.label"
                        @update:model-value="
                            toggle(String(item.value), $event === true)
                        "
                    />
                    <p class="text-xs text-muted-foreground">
                        Thanks for writing. It says nothing about clinical skill
                        or accreditation, and readers are told so.
                    </p>
                </fieldset>
                <CheckField
                    v-model="form.is_paused"
                    label="Pause this practitioner’s access to articles"
                    hint="They can still read their articles. Published articles stay online."
                />
                <AreaField
                    v-if="form.is_paused"
                    v-model="form.pause_reason"
                    label="Reason, which the practitioner sees"
                    :rows="3"
                    :maxlength="1000"
                    :error="form.errors.pause_reason"
                    plain
                />
                <div class="flex justify-end gap-3">
                    <Button type="button" variant="ghost" @click="chosen = null"
                        >Go back</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Save</Button
                    >
                </div>
            </form>
        </Modal>
    </PageShell>
</template>
