<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Mail, MailOpen } from '@lucide/vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import StatusBadge from '@/components/site/StatusBadge.vue';
import type { EnquiryRow } from '@/types';

/** Enquiries as an email list: unread ones are bold with a dot. */
const props = defineProps<{ rows: EnquiryRow[]; base: string }>();

const mark = (row: EnquiryRow) =>
    router.patch(
        `${props.base}/${row.uuid}`,
        { unread: !row.is_unread },
        { preserveScroll: true },
    );
/** Open and new say nothing that the bold text does not. */
const isWorthSaying = (status?: string) =>
    status !== undefined && !['new', 'read'].includes(status);
</script>

<template>
    <ul class="divide-y">
        <li
            v-for="row in rows"
            :key="row.uuid"
            class="relative flex items-center gap-3 px-4 py-3.5 hover:bg-accent sm:gap-4 sm:px-6"
            :class="{ 'bg-primary/5': row.is_unread }"
        >
            <span
                class="size-2.5 shrink-0 rounded-full"
                :class="row.is_unread ? 'bg-primary' : 'bg-transparent'"
                aria-hidden="true"
            />
            <PersonAvatar
                :name="row.name"
                :photo="row.photo"
                class="size-10 shrink-0 rounded-full! text-sm!"
            />
            <div class="min-w-0 flex-1">
                <div class="flex items-baseline justify-between gap-3">
                    <Link
                        :href="`${base}/${row.uuid}`"
                        class="truncate after:absolute after:inset-0"
                        :class="row.is_unread ? 'font-bold' : 'font-medium'"
                        ><span v-if="row.is_unread" class="sr-only"
                            >Unread: </span
                        >{{ row.name }}
                        <span
                            v-if="row.count > 1"
                            class="text-sm font-normal text-muted-foreground"
                            :aria-label="`${row.count} messages`"
                            >({{ row.count }})</span
                        ></Link
                    >
                    <span
                        class="shrink-0 text-xs whitespace-nowrap"
                        :class="
                            row.is_unread
                                ? 'font-semibold text-primary'
                                : 'text-muted-foreground'
                        "
                        >{{ row.time }}</span
                    >
                </div>
                <div class="mt-0.5 flex items-center gap-3">
                    <p
                        class="min-w-0 flex-1 truncate text-sm"
                        :class="
                            row.is_unread
                                ? 'font-medium'
                                : 'text-muted-foreground'
                        "
                    >
                        <template v-if="row.preview"
                            ><span v-if="row.is_mine">You: </span
                            >{{ row.preview }}</template
                        >
                    </p>
                    <StatusBadge
                        v-if="isWorthSaying(row.status)"
                        class="max-sm:hidden"
                        :status="row.status!"
                        :label="row.status_label!"
                    />
                </div>
            </div>
            <button
                type="button"
                class="relative z-1 flex size-10 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-card hover:text-foreground"
                :title="row.is_unread ? 'Mark as read' : 'Mark as unread'"
                :aria-label="`Mark ${row.name} as ${row.is_unread ? 'read' : 'unread'}`"
                @click="mark(row)"
            >
                <MailOpen v-if="row.is_unread" class="size-4.5" />
                <Mail v-else class="size-4.5" />
            </button>
        </li>
    </ul>
</template>
