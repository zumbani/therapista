<script setup lang="ts">
import { ThumbsDown, ThumbsUp } from '@lucide/vue';
import { ref } from 'vue';
import AreaField from '@/components/form/AreaField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import HumanCheck from '@/components/form/HumanCheck.vue';
import SelectField from '@/components/form/SelectField.vue';
import Modal from '@/components/site/Modal.vue';
import { Button } from '@/components/ui/button';
import { useHumanForm } from '@/composables/useHumanForm';
import type { Challenge, Option } from '@/types';

/** What readers can tell us. Nothing they write is ever shown on the site. */
const props = defineProps<{
    articleId: number;
    reasons: Option[];
    challenge: Challenge;
}>();
const emit = defineEmits<{ answer: [isHelpful: boolean] }>();
const answer = ref<boolean | null>(null);
const isReporting = ref(false);
const form = useHumanForm(props.challenge, {
    reason: null as string | null,
    description: '',
});

function say(isHelpful: boolean) {
    answer.value = isHelpful;
    emit('answer', isHelpful);
}
const send = () =>
    form.post(`/articles/${props.articleId}/report`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            isReporting.value = false;
            form.reset('reason', 'description');
        },
    });
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-2xl border bg-card p-5"
    >
        <p v-if="answer === null" class="font-medium">
            Did this article help you?
        </p>
        <p v-else role="status">
            {{
                answer
                    ? 'Thank you. We are glad it helped.'
                    : 'Thank you for telling us.'
            }}
        </p>
        <div class="flex flex-wrap items-center gap-2">
            <template v-if="answer === null">
                <Button type="button" variant="outline" @click="say(true)"
                    ><ThumbsUp /> Helpful</Button
                >
                <Button type="button" variant="outline" @click="say(false)"
                    ><ThumbsDown /> Not helpful</Button
                >
            </template>
            <button
                type="button"
                class="px-2 py-2 text-sm text-muted-foreground underline underline-offset-4 hover:text-foreground"
                @click="isReporting = true"
            >
                Report this article
            </button>
        </div>
        <Modal
            v-model:open="isReporting"
            title="Report this article"
            description="Our editors read every report. The author does not see who sent it."
        >
            <form class="relative grid gap-4" @submit.prevent="send">
                <SelectField
                    v-model="form.reason"
                    label="What is wrong?"
                    placeholder="Choose a reason"
                    :options="reasons"
                    :error="form.errors.reason"
                    required
                />
                <AreaField
                    v-model="form.description"
                    label="Tell us more"
                    hint="Please do not include private details about yourself or someone else."
                    :rows="4"
                    :maxlength="2000"
                    :error="form.errors.description"
                    plain
                    optional
                />
                <HumanCheck
                    v-model:company="form.company_website"
                    v-model:token="form.turnstile_token"
                    :challenge="challenge"
                />
                <FormErrors />
                <div class="flex justify-end gap-3">
                    <Button
                        type="button"
                        variant="ghost"
                        @click="isReporting = false"
                        >Go back</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Send report</Button
                    >
                </div>
            </form>
        </Modal>
    </div>
</template>
