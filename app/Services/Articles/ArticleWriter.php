<?php

namespace App\Services\Articles;

use App\Enums\ArticleStatus;
use App\Exceptions\ArticleConflictException;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\ArticleReference;
use App\Models\ArticleRevision;
use App\Models\ArticleTag;
use App\Models\Category;
use App\Models\MediaFile;
use App\Models\Redirect;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only code that changes what an article says. A "document" is everything the
 * editor works on, as one array: it is what versions and pending changes hold.
 *
 * @phpstan-type Document array{title: string, subtitle: string|null, excerpt: string|null, content: string, slug: string|null, category_id: int|null, subcategory_id: int|null, tags: list<string>, featured_image: string|null, image_caption: string|null, service_ids: list<int>, specialisation_ids: list<int>, suggested_reading: list<array{title: string, url: string}>, references: list<array<string, string|null>>, seo_title: string|null, seo_description: string|null, ai_use: string}
 */
class ArticleWriter
{
    private const COLUMNS = ['title', 'subtitle', 'excerpt', 'content', 'category_id', 'subcategory_id', 'featured_image', 'image_caption', 'suggested_reading', 'seo_title', 'seo_description', 'ai_use'];

    /** Automatic saves within this time replace each other, so that the history stays readable. */
    private const AUTOSAVE_MINUTES = 10;

    private const KEPT_REVISIONS = 50;

    /** Addresses the Knowledge Hub itself uses. */
    public const RESERVED = ['search', 'authors', 'category', 'categories', 'tags', 'feed', 'create', 'new'];

    public function __construct(private readonly ArticleHtml $html, private readonly ArticleCache $cache) {}

    /** A new draft, or the last one if nothing was ever written in it. */
    public function start(Therapist $therapist): Article
    {
        $blank = $therapist->articles()->where('status', ArticleStatus::Draft)->where('title', '')->where('content', '')->whereNull('featured_image')->latest('id')->first();

        return $blank ?? $therapist->articles()->create(['slug' => Article::placeholderAddress(), 'suggested_reading' => []]);
    }

    /** @return Document What the editor shows: the waiting changes if there are any. */
    public function document(Article $article): array
    {
        /** @var Document $document */
        $document = $article->pending ?? $this->current($article);

        return $document;
    }

    /** @return Document What the article itself says. */
    public function current(Article $article): array
    {
        /** @var Document $document */
        $document = [
            ...$article->only(self::COLUMNS),
            'ai_use' => $article->ai_use ?? 'none',
            'suggested_reading' => $article->suggested_reading ?? [],
            'slug' => $article->address(),
            'tags' => $article->tags()->pluck('name')->all(),
            'service_ids' => $article->services()->pluck('therapist_services.id')->all(),
            'specialisation_ids' => $article->specialisations()->pluck('categories.id')->all(),
            'references' => $article->references()->get()->map(fn (ArticleReference $row) => $row->only(ArticleReference::FIELDS))->all(),
        ];

        return $document;
    }

    /**
     * @param  array<string, mixed>  $input  Validated fields of a document. Missing ones keep their value.
     * @param  int|null  $version  The version the editor started from, or null to save regardless.
     *
     * @throws ArticleConflictException
     */
    public function save(Article $article, array $input, ?int $version, ?User $user, string $kind = 'saved'): Article
    {
        $saved = DB::transaction(function () use ($article, $input, $version, $user, $kind) {
            $locked = Article::whereKey($article->id)->lockForUpdate()->firstOrFail();

            if ($version !== null && $version !== $locked->lock_version) {
                throw new ArticleConflictException;
            }

            $fields = Arr::only($input, [...self::COLUMNS, 'slug', 'tags', 'service_ids', 'specialisation_ids', 'references']);
            $document = $this->tidy($locked, [...$this->document($locked), ...$fields]);
            $isAuthor = $user?->therapist?->id === $locked->therapist_id;

            // Readers keep the approved text until an administrator has seen the author's changes.
            if ($locked->pending !== null || ($locked->status === ArticleStatus::Published && $isAuthor)) {
                $locked->pending = $document;
                $locked->pending_status ??= ArticleStatus::Draft;
            } else {
                $this->apply($locked, $document);
            }

            $locked->lock_version++;
            $locked->save();
            $this->record($locked, $document, $user, $kind);

            return $locked;
        });

        if ($saved->isLive()) {
            $this->cache->flush();
        }

        return $saved;
    }

    /** The article as it would look with the waiting changes in place. Nothing is stored. */
    public function preview(Article $article): Article
    {
        $document = $this->document($article);
        $preview = $article->replicate()->forceFill([...Arr::only($document, self::COLUMNS), 'slug' => $document['slug'] ?? $article->slug, 'published_at' => $article->published_at ?? now()]);
        $words = ArticleHtml::words($document['content']);
        $preview->forceFill(['id' => $article->id, 'content_text' => $words, 'reading_minutes' => ArticleHtml::minutes($words), 'content_updated_at' => null]);

        return $preview->setRelations([
            'therapist' => $article->therapist,
            'category' => ArticleCategory::find($document['category_id']),
            'subcategory' => ArticleCategory::find($document['subcategory_id']),
            'tags' => collect($document['tags'])->map(fn (string $name) => new ArticleTag(['name' => $name, 'slug' => Str::slug($name)])),
            'references' => collect($document['references'])->map(fn (array $row) => new ArticleReference($row)),
            'specialisations' => Category::public()->whereKey($document['specialisation_ids'])->orderBy('name')->get(),
            'services' => $article->therapist->services()->whereKey($document['service_ids'])->get(),
        ]);
    }

    /** @param Document $document */
    public function apply(Article $article, array $document): void
    {
        $old = $article->address();
        $words = ArticleHtml::words($document['content']);
        $article->fill([
            ...Arr::only($document, self::COLUMNS),
            'slug' => $document['slug'] ?? $article->slug,
            'content_text' => $words,
            'reading_minutes' => ArticleHtml::minutes($words),
            'content_updated_at' => now(),
        ])->save();

        $tags = array_map(fn (string $name) => (ArticleTag::where('name', $name)->first() ?? ArticleTag::create(['name' => $name]))->id, $document['tags']);
        $article->tags()->sync($tags);
        $article->services()->sync($article->therapist->services()->whereKey($document['service_ids'])->pluck('id'));
        $article->specialisations()->sync($article->therapist->categories()->whereKey($document['specialisation_ids'])->pluck('categories.id'));
        $article->references()->delete();

        foreach ($document['references'] as $order => $reference) {
            $article->references()->create([...Arr::only($reference, ArticleReference::FIELDS), 'sort_order' => $order]);
        }

        // Links and search results keep working when a published article moves.
        if ($old !== null && $old !== $article->slug && $article->published_at !== null) {
            Redirect::where('from_path', "/articles/{$article->slug}")->delete();
            Redirect::where('to_path', "/articles/{$old}")->update(['to_path' => "/articles/{$article->slug}"]);
            Redirect::updateOrCreate(['from_path' => "/articles/{$old}"], ['to_path' => "/articles/{$article->slug}", 'status_code' => 301]);
        }
    }

    /** @param Document $document */
    public function record(Article $article, array $document, ?User $user, string $kind): ArticleRevision
    {
        $last = $article->revisions()->latest('revision_number')->first();

        if ($kind === 'autosave' && $last?->kind === 'autosave' && $last->editor_user_id === $user?->id && $last->created_at?->isAfter(now()->subMinutes(self::AUTOSAVE_MINUTES))) {
            $last->update(['revision_content' => $document]);

            return $last;
        }

        $revision = $article->revisions()->create(['editor_user_id' => $user?->id, 'revision_number' => ($last->revision_number ?? 0) + 1, 'kind' => $kind, 'revision_content' => $document]);

        // What was submitted or approved is part of the editorial record and is never thinned out.
        $old = $article->revisions()->whereIn('kind', ['autosave', 'saved'])->latest('revision_number')->skip(self::KEPT_REVISIONS)->take(100)->pluck('id');
        $article->revisions()->whereKey($old)->delete();

        return $revision;
    }

    /** An address made from the title that nothing else uses. */
    public function makeAddress(string $title, ?Article $article = null): string
    {
        $base = Str::limit(Str::slug($title), 180, '') ?: 'article';

        for ($slug = $base, $n = 2; self::isTaken($slug, $article); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /** Articles and categories share /articles/, so an address can only be used once. */
    public static function isTaken(string $slug, ?Article $article = null): bool
    {
        $id = $article->id ?? 0;

        return in_array($slug, self::RESERVED, true)
            || Article::withTrashed()->where('slug', $slug)->whereKeyNot($id)->exists()
            || Article::where('pending->slug', $slug)->whereKeyNot($id)->exists()
            || ArticleCategory::where('slug', $slug)->exists();
    }

    /**
     * @param  array<string, mixed>  $document
     * @return Document
     */
    private function tidy(Article $article, array $document): array
    {
        $document['title'] = Str::squish((string) $document['title']);
        $document['content'] = $this->html->clean($document['content']);
        $document['slug'] = filled($document['slug']) ? Str::slug($document['slug']) : null;
        $document['ai_use'] ??= 'none';
        $document['tags'] = collect((array) ($document['tags'] ?? []))->map(fn ($tag) => Str::limit(Str::squish((string) $tag), 50, ''))
            ->filter(fn (string $tag) => Str::slug($tag) !== '')->unique(fn (string $tag) => Str::slug($tag))->take(10)->values()->all();
        $document['service_ids'] = array_values(array_map(intval(...), $document['service_ids'] ?? []));
        $document['specialisation_ids'] = array_values(array_map(intval(...), $document['specialisation_ids'] ?? []));
        $document['suggested_reading'] = array_values($document['suggested_reading'] ?? []);
        $document['references'] = array_values($document['references'] ?? []);

        // A subcategory only makes sense inside its own category.
        if ($document['subcategory_id'] !== null && ! ArticleCategory::whereKey($document['subcategory_id'])->where('parent_id', $document['category_id'])->exists()) {
            $document['subcategory_id'] = null;
        }

        // Pictures come from the author's own library or Therapista's, never from another practitioner's.
        $used = array_filter([...ArticleHtml::pictures($document['content']), $document['featured_image']]);
        $allowed = MediaFile::whereIn('path', $used)->where('kind', 'image')
            ->where(fn ($query) => $query->whereNull('therapist_id')->orWhere('therapist_id', $article->therapist_id))->pluck('path')->all();

        foreach (array_diff($used, $allowed) as $path) {
            $document['content'] = $this->html->withoutPicture($document['content'], $path);
            $document['featured_image'] = $document['featured_image'] === $path ? null : $document['featured_image'];
        }

        /** @var Document $document */
        return $document;
    }
}
