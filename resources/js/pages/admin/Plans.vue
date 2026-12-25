<script setup lang="ts">
import { ref } from 'vue';
import PlanForm from '@/components/admin/PlanForm.vue';
import type { AdminPlan } from '@/components/admin/PlanForm.vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    plans: AdminPlan[];
    features: { id: number; name: string; type: string }[];
}>();
const isAdding = ref(false);
const blank: AdminPlan = {
    id: null,
    name: '',
    tagline: '',
    trial_days: 0,
    rank: props.plans.length + 1,
    is_public: false,
    is_active: false,
    monthly: 0,
    annual: 0,
    features: {},
};
</script>

<template>
    <PageShell
        title="Packages"
        description="New prices apply from each subscriber’s next payment. Tell them beforehand."
    >
        <template #actions>
            <Button v-if="!isAdding" variant="outline" @click="isAdding = true"
                >Add a package</Button
            >
        </template>
        <div class="grid gap-10">
            <section v-if="isAdding" class="panel">
                <h2 class="display mb-5 text-2xl">New package</h2>
                <PlanForm
                    :plan="blank"
                    :features="features"
                    @saved="isAdding = false"
                />
            </section>
            <section v-for="plan in plans" :key="plan.id ?? 0" class="panel">
                <h2 class="display mb-5 text-2xl">{{ plan.name }}</h2>
                <PlanForm :plan="plan" :features="features" />
            </section>
        </div>
    </PageShell>
</template>
