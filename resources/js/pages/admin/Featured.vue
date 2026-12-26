<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Combobox from '@/components/form/Combobox.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import ConfirmButton from '@/components/site/ConfirmButton.vue';
import EmptyState from '@/components/site/EmptyState.vue';
import PageShell from '@/components/site/PageShell.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Option } from '@/types';

type Row = {
    id: number;
    state: string;
    state_label: string;
    therapist: { id: number; name: string; photo: string | null };
    place: string;
    target: string | null;
    from: string;
    until: string;
    days_left: number | null;
    price: string | null;
};
const props = defineProps<{
    current: Row[];
    past: Row[];
    therapists: Option[];
    chosen: number | null;
    placements: Option[];
    targets: Record<string, Option[]>;
}>();

const lengths = [
    { value: 7, label: '1 week' },
    { value: 14, label: '2 weeks' },
    { value: 30, label: '30 days' },
    { value: 90, label: '3 months' },
    { value: 180, label: '6 months' },
    { value: 365, label: '1 year' },
];
const form = useForm({
    therapist_id: props.chosen,
    placement: 'homepage',
    target_id: null as number | null,
    days: 30,
    starts_on: '',
    price: '',
});
const choices = computed(() => props.targets[form.placement]);
watch(
    () => form.placement,
    () => (form.target_id = null),
);

const save = () =>
    form.post('/admin/featured', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            form.therapist_id = null;
        },
    });
const extend = (row: Row, days: number) =>
    router.post(
        `/admin/featured/${row.id}/extend`,
        { days },
        { preserveScroll: true },
    );
</script>

<template>
    <PageShell
        title="Featured therapists"
        description="Featured therapists appear in their own strip, always labelled Featured. The order of ordinary search results never changes."
    >
        <div class="grid items-start gap-6 xl:grid-cols-[22rem_minmax(0,1fr)]">
            <form class="panel grid gap-4" @submit.prevent="save">
                <h2 class="font-semibold">Feature a therapist</h2>
                <Combobox
                    v-model="form.therapist_id"
                    label="Therapist"
                    placeholder="Type a name"
                    :options="therapists"
                    :error="form.errors.therapist_id"
                />
                <SelectField
                    v-model="form.placement"
                    label="Where"
                    :options="placements"
                    :error="form.errors.placement"
                />
                <Combobox
                    v-if="choices"
                    :key="form.placement"
                    v-model="form.target_id"
                    label="Which page"
                    placeholder="Type to search"
                    :options="choices"
                    :error="form.errors.target_id"
                />
                <SelectField
                    v-model="form.days"
                    label="For how long"
                    :options="lengths"
                    :error="form.errors.days"
                />
                <TextField
                    v-model="form.starts_on"
                    type="date"
                    label="Starts on"
                    hint="Leave empty to start now."
                    optional
                    :error="form.errors.starts_on"
                />
                <TextField
                    v-model="form.price"
                    type="number"
                    min="0"
                    step="0.01"
                    label="Price charged"
                    prefix="R"
                    hint="For your reports. Nothing is charged from here."
                    optional
                    :error="form.errors.price"
                />
                <Button type="submit" :disabled="form.processing"
                    >Feature this therapist</Button
                >
            </form>

            <div class="grid min-w-0 gap-6">
                <section>
                    <h2 class="mb-3 font-semibold">Now and coming up</h2>
                    <TableBox v-if="current.length">
                        <thead>
                            <tr>
                                <th>Therapist</th>
                                <th>Where</th>
                                <th>Until</th>
                                <th>Status</th>
                                <th><span class="sr-only">Change</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in current" :key="row.id">
                                <td>
                                    <span class="flex items-center gap-3">
                                        <PersonAvatar
                                            :name="row.therapist.name"
                                            :photo="row.therapist.photo"
                                            class="w-9 shrink-0 rounded-full! text-sm!"
                                        />
                                        <Link
                                            :href="`/admin/therapists/${row.therapist.id}`"
                                            class="link"
                                            >{{ row.therapist.name }}</Link
                                        >
                                    </span>
                                </td>
                                <td>
                                    {{ row.place }}
                                    <span
                                        v-if="row.target"
                                        class="block text-muted-foreground"
                                        >{{ row.target }}</span
                                    >
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ row.until }}
                                    <span class="block text-muted-foreground">{{
                                        row.days_left === null
                                            ? `From ${row.from}`
                                            : row.days_left === 1
                                              ? 'Last day'
                                              : `${row.days_left} days left`
                                    }}</span>
                                </td>
                                <td>
                                    <StatusBadge
                                        :status="row.state"
                                        :label="row.state_label"
                                    />
                                </td>
                                <td>
                                    <span class="flex justify-end gap-2">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    :aria-label="`Add time for ${row.therapist.name}`"
                                                    >Add time</Button
                                                >
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    v-for="item in lengths"
                                                    :key="item.value"
                                                    @select="
                                                        extend(row, item.value)
                                                    "
                                                    >{{
                                                        item.label
                                                    }}</DropdownMenuItem
                                                >
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                        <ConfirmButton
                                            title="Stop featuring?"
                                            :description="`${row.therapist.name} leaves this position now. The ordinary listing stays.`"
                                            confirm="Stop"
                                            size="sm"
                                            variant="ghost"
                                            :aria-label="`Stop featuring ${row.therapist.name}`"
                                            :url="`/admin/featured/${row.id}/stop`"
                                            >Stop</ConfirmButton
                                        >
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </TableBox>
                    <EmptyState
                        v-else
                        title="Nobody is featured"
                        text="Choose a therapist in the form. The strip on the homepage stays hidden until then."
                    />
                </section>
                <section v-if="past.length">
                    <h2 class="mb-3 font-semibold">Earlier</h2>
                    <TableBox>
                        <thead>
                            <tr>
                                <th>Therapist</th>
                                <th>Where</th>
                                <th>From</th>
                                <th>Until</th>
                                <th>Price</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in past" :key="row.id">
                                <td>{{ row.therapist.name }}</td>
                                <td>
                                    {{ row.place }}
                                    <span
                                        v-if="row.target"
                                        class="block text-muted-foreground"
                                        >{{ row.target }}</span
                                    >
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ row.from }}
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ row.until }}
                                </td>
                                <td>{{ row.price ?? 'Free' }}</td>
                                <td>
                                    <StatusBadge
                                        :status="row.state"
                                        :label="row.state_label"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </TableBox>
                </section>
            </div>
        </div>
    </PageShell>
</template>
