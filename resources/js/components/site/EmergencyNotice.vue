<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';
import NoticeText from '@/components/content/NoticeText.vue';
import { useContent } from '@/composables/useContent';

const page = usePage();
const { text } = useContent(() => page.props.layout.notices);
</script>

<template>
    <aside
        class="flex gap-3 rounded-xl bg-clay-soft p-4 text-sm leading-relaxed"
        aria-label="Emergency information"
    >
        <LifeBuoy class="mt-0.5 size-5 shrink-0 text-clay" aria-hidden="true" />
        <p>
            <strong>{{ text('emergency.title') }}</strong>{{ ' '
            }}<NoticeText :text="text('emergency.text')" link-class="link" />
            {{ ' '
            }}<Link href="/emergency-help" class="link">More numbers</Link>
        </p>
    </aside>
</template>
