<script setup lang="ts">
import { Check, Link2, Mail, MessageCircle, Share2 } from '@lucide/vue';
import { computed, ref } from 'vue';

const props = defineProps<{ title: string; url: string }>();
const emit = defineEmits<{ share: [] }>();
const isCopied = ref(false);

const links = computed(() => {
    const url = encodeURIComponent(props.url);
    const title = encodeURIComponent(props.title);

    return [
        {
            label: 'WhatsApp',
            icon: MessageCircle,
            href: `https://wa.me/?text=${title}%20${url}`,
        },
        {
            label: 'Facebook',
            letter: 'f',
            href: `https://www.facebook.com/sharer/sharer.php?u=${url}`,
        },
        {
            label: 'LinkedIn',
            letter: 'in',
            href: `https://www.linkedin.com/sharing/share-offsite/?url=${url}`,
        },
        {
            label: 'Email',
            icon: Mail,
            href: `mailto:?subject=${title}&body=${url}`,
        },
    ];
});

async function copy() {
    await navigator.clipboard.writeText(props.url).catch(() => undefined);
    isCopied.value = true;
    emit('share');
    setTimeout(() => (isCopied.value = false), 3000);
}
const style =
    'flex size-10 items-center justify-center rounded-full border bg-card text-sm font-semibold text-foreground/80 hover:border-primary hover:text-primary';
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2"
        role="group"
        aria-label="Share"
    >
        <Share2 class="mr-1 size-4 text-muted-foreground" aria-hidden="true" />
        <a
            v-for="item in links"
            :key="item.label"
            :href="item.href"
            :class="style"
            :target="item.href.startsWith('http') ? '_blank' : undefined"
            rel="noopener"
            :title="item.label"
            :aria-label="`Share by ${item.label}`"
            @click="emit('share')"
        >
            <component :is="item.icon" v-if="item.icon" class="size-4.5" />
            <span v-else aria-hidden="true">{{ item.letter }}</span>
        </a>
        <button
            type="button"
            :class="style"
            title="Copy link"
            :aria-label="isCopied ? 'Link copied' : 'Copy link'"
            @click="copy"
        >
            <Check v-if="isCopied" class="size-4.5 text-good" />
            <Link2 v-else class="size-4.5" />
        </button>
        <span class="text-sm text-muted-foreground" role="status">{{
            isCopied ? 'Link copied' : ''
        }}</span>
    </div>
</template>
