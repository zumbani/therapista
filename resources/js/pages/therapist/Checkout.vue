<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';

defineProps<{
    item: string;
    list: string;
    discount: string | null;
    credit: string | null;
    amount: string;
    interval: string;
    checkout: { action: string; fields: Record<string, string> };
}>();
</script>

<template>
    <PageShell title="Check your order" narrow>
        <div class="panel max-w-lg">
            <h2 class="font-semibold">{{ item }}</h2>
            <dl class="mt-4 grid gap-2">
                <div class="flex justify-between">
                    <dt>Price</dt>
                    <dd>{{ list }}</dd>
                </div>
                <div v-if="discount" class="flex justify-between">
                    <dt>Promotion</dt>
                    <dd>-{{ discount }}</dd>
                </div>
                <div v-if="credit" class="flex justify-between">
                    <dt>Credit for unused time</dt>
                    <dd>-{{ credit }}</dd>
                </div>
                <div
                    class="flex justify-between border-t pt-3 text-lg font-semibold"
                >
                    <dt>To pay now</dt>
                    <dd>{{ amount }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-sm leading-relaxed text-muted-foreground">
                PayFast keeps your card safely, and we charge it every
                {{ interval }} until you cancel. Therapista never sees your card
                number.
            </p>
            <form :action="checkout.action" method="post" class="mt-5">
                <input
                    v-for="(value, name) in checkout.fields"
                    :key="name"
                    type="hidden"
                    :name="name"
                    :value="value"
                />
                <Button type="submit" size="lg" class="w-full"
                    ><Lock aria-hidden="true" />Pay with PayFast</Button
                >
            </form>
            <Link
                href="/practice/subscription"
                class="link mt-4 inline-block text-sm"
                >Go back</Link
            >
        </div>
    </PageShell>
</template>
