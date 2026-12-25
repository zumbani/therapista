<script setup lang="ts">
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import type { Challenge } from '@/types';

/** A field people never see, plus Cloudflare Turnstile where it is switched on. */
const props = defineProps<{ challenge: Challenge }>();
const company = defineModel<string>('company');
const token = defineModel<string>('token');
const box = useTemplateRef<HTMLElement>('box');

type Turnstile = {
    render: (element: HTMLElement, options: Record<string, unknown>) => string;
    remove: (id: string) => void;
};
const source = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
let widget: string | undefined;
const turnstile = () =>
    (window as unknown as { turnstile?: Turnstile }).turnstile;

function render() {
    if (box.value && props.challenge.site_key) {
        widget = turnstile()?.render(box.value, {
            sitekey: props.challenge.site_key,
            callback: (value: string) => (token.value = value),
            'expired-callback': () => (token.value = ''),
        });
    }
}

onMounted(() => {
    if (!props.challenge.site_key) {
        return;
    }

    if (turnstile()) {
        render();

        return;
    }

    const script =
        document.querySelector<HTMLScriptElement>(`script[src="${source}"]`) ??
        document.head.appendChild(
            Object.assign(document.createElement('script'), {
                src: source,
                async: true,
            }),
        );
    script.addEventListener('load', render);
});

onBeforeUnmount(() => widget && turnstile()?.remove(widget));
</script>

<template>
    <div class="absolute -left-[9999px]" aria-hidden="true">
        <label
            >Company website
            <input
                v-model="company"
                type="text"
                name="company_website"
                tabindex="-1"
                autocomplete="off"
        /></label>
    </div>
    <div v-if="challenge.site_key" ref="box" />
</template>
