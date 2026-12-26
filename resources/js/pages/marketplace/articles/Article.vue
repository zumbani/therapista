<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bookmark } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import ArticleBody from '@/components/articles/ArticleBody.vue';
import ArticleFeedback from '@/components/articles/ArticleFeedback.vue';
import AuthorCard from '@/components/articles/AuthorCard.vue';
import KnowledgeGrid from '@/components/articles/KnowledgeGrid.vue';
import ShareBar from '@/components/articles/ShareBar.vue';
import TherapistCard from '@/components/marketplace/TherapistCard.vue';
import Crumbs from '@/components/site/Crumbs.vue';
import PersonAvatar from '@/components/site/PersonAvatar.vue';
import SeoHead from '@/components/site/SeoHead.vue';
import { Button } from '@/components/ui/button';
import { followReader } from '@/lib/articleEvents';
import type { ReaderEvent } from '@/lib/articleEvents';
import type {
    ArticleAuthor,
    Challenge,
    KnowledgeArticle,
    KnowledgeCard,
    Option,
    Seo,
    TherapistCard as Card,
} from '@/types';

const props = defineProps<{
    article: KnowledgeArticle;
    author: ArticleAuthor;
    disclaimer: string;
    related: KnowledgeCard[];
    practitioners: Card[] | null;
    isSaved: boolean;
    isPreview: boolean;
    reasons: Option[];
    challenge: Challenge | null;
    seo: Seo;
}>();

const user = computed(() => usePage().props.auth.user);
const reader = ref<ReturnType<typeof followReader>>();
onMounted(() => {
    if (!props.isPreview) {
        reader.value = followReader(props.article.id);
    }
});
onBeforeUnmount(() => reader.value?.stop());
const track = (event: ReaderEvent) => reader.value?.track(event);

const isSaving = ref(false);
const save = () =>
    router.post(
        `/articles/${props.article.id}/save`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: ['isSaved'],
            onStart: () => (isSaving.value = true),
            onFinish: () => (isSaving.value = false),
        },
    );
const topic = computed(() => props.article.specialisations[0]);
</script>

<template>
    <SeoHead :seo="seo" />
    <p
        v-if="isPreview"
        class="bg-info-soft px-4 py-3 text-center text-sm"
        role="note"
    >
        Preview. Only the author and our editors can see this.
    </p>
    <article class="shell pt-8">
        <header class="mx-auto max-w-3xl">
            <Crumbs :items="seo.breadcrumbs.slice(0, -1)" />
            <p v-if="article.category" class="mt-6 font-medium text-clay">
                <Link
                    :href="`/articles/${(article.subcategory ?? article.category).slug}`"
                    class="hover:underline"
                    >{{ (article.subcategory ?? article.category).name }}</Link
                >
            </p>
            <h1
                class="display mt-2 text-4xl leading-tight sm:text-5xl sm:leading-tight"
            >
                {{ article.title }}
            </h1>
            <p v-if="article.subtitle" class="mt-4 text-xl leading-relaxed">
                {{ article.subtitle }}
            </p>
            <p class="mt-4 text-lg leading-relaxed text-muted-foreground">
                {{ article.excerpt }}
            </p>
            <div
                class="mt-7 flex flex-wrap items-center justify-between gap-5 border-y py-4"
            >
                <div class="flex items-center gap-3">
                    <PersonAvatar
                        :name="author.name"
                        :photo="author.photo"
                        class="size-12 shrink-0 rounded-full! text-base!"
                    />
                    <p class="text-sm leading-snug">
                        <Link
                            :href="
                                author.is_listed
                                    ? `/therapists/${author.slug}`
                                    : `/articles/authors/${author.slug}`
                            "
                            class="font-medium hover:underline"
                            @click="author.is_listed && track('profile')"
                            >{{ author.name }}</Link
                        ><template v-if="author.title"
                            >, {{ author.title }}</template
                        >
                        <span class="block text-muted-foreground"
                            ><time>{{ article.date }}</time
                            ><template v-if="article.updated"
                                >, updated {{ article.updated }}</template
                            >, {{ article.minutes }} min read</span
                        >
                    </p>
                </div>
                <Button
                    v-if="!isPreview && user"
                    type="button"
                    variant="outline"
                    :disabled="isSaving"
                    :aria-pressed="isSaved"
                    @click="save"
                    ><Bookmark
                        :class="{ 'fill-primary text-primary': isSaved }"
                    />
                    {{ isSaved ? 'Saved' : 'Save' }}</Button
                >
                <Button v-else-if="!isPreview" variant="outline" as-child
                    ><Link href="/login" title="Log in to save articles"
                        ><Bookmark /> Save</Link
                    ></Button
                >
            </div>
        </header>

        <figure v-if="article.image" class="mx-auto mt-8 max-w-5xl">
            <img
                :src="article.image.src"
                :srcset="article.image.srcset ?? undefined"
                sizes="(min-width: 1024px) 1024px, 100vw"
                :alt="article.image.alt"
                :width="article.image.width ?? undefined"
                :height="article.image.height ?? undefined"
                fetchpriority="high"
                class="aspect-[16/9] w-full rounded-2xl bg-mist object-cover"
            />
            <figcaption
                v-if="article.caption"
                class="mt-2.5 text-sm text-muted-foreground"
            >
                {{ article.caption }}
            </figcaption>
        </figure>

        <div
            class="mx-auto mt-10 grid max-w-3xl gap-12 xl:max-w-6xl xl:grid-cols-[14rem_minmax(0,1fr)_14rem]"
        >
            <nav
                v-if="article.contents.length > 2"
                class="text-sm xl:col-start-1"
                aria-label="In this article"
            >
                <div class="xl:sticky xl:top-28">
                    <p class="font-semibold">In this article</p>
                    <ul
                        class="mt-2 border-l [&_a]:block [&_a]:py-1.5 [&_a]:pl-4 [&_a:hover]:text-primary"
                    >
                        <li v-for="item in article.contents" :key="item.id">
                            <a :href="`#${item.id}`">{{ item.text }}</a>
                        </li>
                    </ul>
                </div>
            </nav>
            <div class="min-w-0 xl:col-start-2">
                <ArticleBody :article="article" />
                <ul
                    v-if="article.tags.length"
                    class="mt-10 flex flex-wrap gap-2"
                    aria-label="Tags"
                >
                    <li v-for="tag in article.tags" :key="tag.slug">
                        <Link
                            :href="`/articles/search?tag=${tag.slug}`"
                            class="block rounded-lg bg-muted px-3 py-1.5 text-sm hover:bg-accent"
                            >{{ tag.name }}</Link
                        >
                    </li>
                </ul>
                <ShareBar
                    v-if="!isPreview"
                    class="mt-8"
                    :title="article.title"
                    :url="article.url"
                    @share="track('share')"
                />
                <p
                    class="mt-8 rounded-xl border-l-4 border-primary bg-muted/60 p-5 text-sm leading-relaxed"
                >
                    {{ disclaimer }}
                </p>
                <p
                    v-if="article.ai_note"
                    class="mt-4 text-sm text-muted-foreground"
                >
                    {{ article.ai_note }}
                </p>
                <ArticleFeedback
                    v-if="challenge"
                    class="mt-8"
                    :article-id="article.id"
                    :reasons="reasons"
                    :challenge="challenge"
                    @answer="track($event ? 'helpful' : 'not_helpful')"
                />
            </div>
        </div>

        <section class="mx-auto mt-14 max-w-3xl">
            <h2 class="display mb-5 text-2xl">About the author</h2>
            <AuthorCard
                :author="author"
                @profile="track('profile')"
                @booking="track('booking')"
            />
            <div v-if="article.services.length" class="mt-6">
                <h3 class="font-semibold">
                    How {{ author.name }} can help with this
                </h3>
                <ul class="mt-3 divide-y border-y">
                    <li
                        v-for="item in article.services"
                        :key="item.id"
                        class="flex flex-wrap items-center justify-between gap-3 py-3"
                    >
                        {{ item.name }}
                        <Link
                            :href="
                                item.bookable
                                    ? `/therapists/${author.slug}/book?service=${item.id}`
                                    : `/therapists/${author.slug}#services`
                            "
                            class="link text-sm"
                            @click="track('service')"
                            >{{
                                item.bookable
                                    ? 'See open times'
                                    : 'See this service'
                            }}</Link
                        >
                    </li>
                </ul>
            </div>
        </section>
    </article>

    <section v-if="topic" class="shell pt-20">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="display text-3xl">
                    Would you like to talk to someone?
                </h2>
                <p class="mt-2 max-w-2xl text-muted-foreground">
                    <template v-if="practitioners?.length"
                        >These practitioners say on their own profiles that they
                        work with
                        {{
                            article.specialisations
                                .map((item) => item.name)
                                .join(', ')
                        }}.</template
                    ><template v-else
                        >Compare practitioners who work with {{ topic.name }},
                        online or near you.</template
                    >
                </p>
            </div>
            <Button variant="outline" as-child
                ><Link
                    :href="`/specialisations/${topic.slug}`"
                    @click="track('other_profile')"
                    >Find help with {{ topic.name }}</Link
                ></Button
            >
        </div>
        <div
            v-if="practitioners?.length"
            class="mt-6 grid gap-5 md:grid-cols-3"
        >
            <TherapistCard
                v-for="item in practitioners"
                :key="item.id"
                :therapist="item"
                compact
                @click="track('other_profile')"
            />
        </div>
    </section>
    <KnowledgeGrid
        v-if="related.length"
        class="shell pt-20"
        title="Related articles"
        :articles="related"
    />
</template>
