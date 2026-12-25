<script setup lang="ts">
import { Link, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import PageShell from '@/components/site/PageShell.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{ status: string | null; next: string }>();
const isPaid = computed(() => props.status === 'paid');
const hasFailed = computed(() => props.status === 'failed');
const isSlow = ref(false);
const { start, stop } = usePoll(4000, {}, { autoStart: false });

onMounted(() => {
    if (!isPaid.value && !hasFailed.value) {
        start();
        setTimeout(() => {
            isSlow.value = true;
            stop();
        }, 90_000);
    }
});
watch([isPaid, hasFailed], () => stop());
</script>

<template>
    <PageShell
        :title="
            isPaid
                ? 'Payment received'
                : hasFailed
                  ? 'The payment did not go through'
                  : 'Confirming your payment'
        "
        narrow
    >
        <div role="status" class="max-w-xl leading-relaxed">
            <template v-if="isPaid">
                <p>
                    Thank you. Your package is active and your invoice is ready.
                </p>
                <Button class="mt-6" as-child
                    ><a :href="next">Continue</a></Button
                >
            </template>
            <template v-else-if="hasFailed">
                <p>You have not been charged. You can try again.</p>
                <Button class="mt-6" as-child
                    ><Link href="/practice/subscription"
                        >Try again</Link
                    ></Button
                >
            </template>
            <template v-else>
                <p>
                    PayFast tells us directly when a payment succeeds. This
                    usually takes a few seconds, and this page updates by
                    itself.
                </p>
                <p v-if="isSlow" class="mt-3">
                    It is taking longer than usual. You can leave this page. We
                    will email you when the payment is confirmed, so please do
                    not pay again.
                </p>
                <Button variant="outline" class="mt-6" as-child
                    ><Link href="/practice/subscription"
                        >Back to billing</Link
                    ></Button
                >
            </template>
        </div>
    </PageShell>
</template>
