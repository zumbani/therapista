<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { MapPin } from '@lucide/vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import VerifiedBadge from '@/components/site/VerifiedBadge.vue';
import { Button } from '@/components/ui/button';
import type { ArticleAuthor } from '@/types';

/** Who wrote it. Only what Therapista has checked is called a credential. */
defineProps<{ author: ArticleAuthor; hideArchive?: boolean }>();
const emit = defineEmits<{ profile: []; booking: [] }>();
</script>

<template>
    <div class="rounded-2xl bg-mist p-6 sm:p-8">
        <div class="flex flex-col gap-6 sm:flex-row">
            <PersonAvatar
                :name="author.name"
                :photo="author.photo"
                class="size-28 shrink-0"
            />
            <div class="min-w-0 flex-1">
                <p class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <strong class="font-display text-2xl font-medium">{{
                        author.name
                    }}</strong>
                    <VerifiedBadge v-if="author.verified" />
                </p>
                <p class="mt-1">{{ author.title }}</p>
                <p
                    v-if="author.city"
                    class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <MapPin class="size-4" aria-hidden="true" />
                    {{ author.city
                    }}<template v-if="author.province"
                        >, {{ author.province }}</template
                    >
                </p>
                <p v-if="author.credentials.length" class="mt-2 text-sm">
                    Registered with
                    <span
                        v-for="(row, index) in author.credentials"
                        :key="row.number"
                        ><template v-if="index">, </template
                        ><abbr :title="row.authority">{{
                            row.abbreviation
                        }}</abbr>
                        {{ row.number }}</span
                    >
                </p>
                <p
                    v-if="author.specialities.length"
                    class="mt-2 text-sm text-muted-foreground"
                >
                    Works with {{ author.specialities.join(', ') }}
                </p>
                <p v-if="author.bio" class="mt-3 leading-relaxed">
                    {{ author.bio }}
                </p>
                <p v-if="author.recognitions.length" class="mt-3 text-sm">
                    <span class="font-medium">{{
                        author.recognitions.join(', ')
                    }}</span
                    >. Our thanks for writing, not a statement about clinical
                    skill.
                </p>
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <Button v-if="author.can_book" as-child
                        ><Link
                            :href="`/therapists/${author.slug}/book`"
                            @click="emit('booking')"
                            >Book an appointment</Link
                        ></Button
                    >
                    <Button
                        v-if="author.is_listed"
                        :variant="author.can_book ? 'outline' : 'default'"
                        as-child
                        ><Link
                            :href="`/therapists/${author.slug}`"
                            @click="emit('profile')"
                            >View professional profile</Link
                        ></Button
                    >
                    <Link
                        v-if="!hideArchive"
                        :href="`/articles/authors/${author.slug}`"
                        class="link text-sm"
                        >All articles by {{ author.name }}</Link
                    >
                </div>
            </div>
        </div>
    </div>
</template>
