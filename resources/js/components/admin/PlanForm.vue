<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import CheckField from '@/components/form/CheckField.vue';
import TextField from '@/components/form/TextField.vue';
import TableBox from '@/components/site/TableBox.vue';
import { Button } from '@/components/ui/button';

export type AdminPlan = {
    id: number | null;
    name: string;
    tagline: string | null;
    trial_days: number;
    rank: number;
    is_public: boolean;
    is_active: boolean;
    monthly: number;
    annual: number;
    features: Record<
        string,
        { is_enabled: boolean; limit_value: number | null }
    >;
};

const props = defineProps<{
    plan: AdminPlan;
    features: { id: number; name: string; type: string }[];
}>();
const emit = defineEmits<{ saved: [] }>();

const { id, ...values } = props.plan;
const form = useForm({
    ...values,
    features: Object.fromEntries(
        props.features.map((feature) => [
            feature.id,
            props.plan.features[feature.id] ?? {
                is_enabled: false,
                limit_value: null,
            },
        ]),
    ) as AdminPlan['features'],
});
</script>

<template>
    <form
        class="grid gap-6"
        @submit.prevent="
            form.post(id ? `/admin/plans/${id}` : '/admin/plans', {
                preserveScroll: true,
                onSuccess: () => emit('saved'),
            })
        "
    >
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <TextField
                v-model="form.name"
                class="lg:col-span-2"
                label="Name"
                required
                :error="form.errors.name"
            />
            <TextField
                v-model="form.tagline"
                class="lg:col-span-2"
                label="Tagline"
                optional
                :error="form.errors.tagline"
            />
            <TextField
                v-model="form.monthly"
                type="number"
                step="0.01"
                prefix="R"
                label="Price per month"
                required
                :error="form.errors.monthly"
            />
            <TextField
                v-model="form.annual"
                type="number"
                step="0.01"
                prefix="R"
                label="Price per year"
                required
                :error="form.errors.annual"
            />
            <TextField
                v-model="form.trial_days"
                type="number"
                label="Free trial (days)"
                required
                :error="form.errors.trial_days"
            />
            <TextField
                v-model="form.rank"
                type="number"
                label="Order"
                hint="Higher means a bigger package."
                required
                :error="form.errors.rank"
            />
        </div>
        <TableBox>
            <thead>
                <tr>
                    <th>Included feature</th>
                    <th>Limit</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="feature in features" :key="feature.id">
                    <td>
                        <CheckField
                            v-model="form.features[feature.id].is_enabled"
                            :label="feature.name"
                        />
                    </td>
                    <td class="w-48">
                        <TextField
                            v-if="
                                feature.type === 'limit' &&
                                form.features[feature.id].is_enabled
                            "
                            v-model="form.features[feature.id].limit_value"
                            type="number"
                            min="0"
                            hide-label
                            placeholder="No limit"
                            :label="`Limit for ${feature.name}`"
                        />
                    </td>
                </tr>
            </tbody>
        </TableBox>
        <div class="flex flex-wrap gap-x-8 gap-y-3">
            <CheckField v-model="form.is_active" label="Can be bought" />
            <CheckField
                v-model="form.is_public"
                label="Shown on the pricing page"
            />
        </div>
        <Button
            type="submit"
            class="justify-self-start"
            :disabled="form.processing"
            >Save package</Button
        >
    </form>
</template>
