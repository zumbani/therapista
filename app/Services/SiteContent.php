<?php

namespace App\Services;

use App\Enums\Permission;
use App\Http\Presenters\ArticlePresenter;
use App\Models\MediaFile;
use App\Models\SiteContentPage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * The wording, order and visibility of sections on the public pages. Administrators
 * change it under Admin, Website; config/content.php says what exists and the defaults.
 *
 * Stored form: ['order' => section keys, 'hidden' => section keys, 'text' => section => field => value].
 *
 * @phpstan-type Stored array{order: list<string>, hidden: list<string>, text: array<string, array<string, mixed>>}
 */
class SiteContent
{
    private const CACHE_KEY = 'site-content';

    /**
     * Ready for the page to show: hidden sections are gone, Markdown is HTML and pictures are addresses.
     *
     * @return array{order: list<string>, text: array<string, array<string, mixed>>}
     */
    public function for(string $page): array
    {
        return self::present($page, $this->stored($page));
    }

    /**
     * The wording as written in the code, for when nothing can be loaded.
     *
     * @return array{order: list<string>, text: array<string, array<string, mixed>>}
     */
    public static function defaults(string $page): array
    {
        return self::present($page, self::complete($page, null));
    }

    public function text(string $page, string $section, string $field): string
    {
        return (string) $this->stored($page)['text'][$section][$field];
    }

    /** @return Stored What the editor works on: the draft if there is one. */
    public function editing(string $page): array
    {
        $row = $this->row($page);

        return self::complete($page, $row->draft ?? $row?->published);
    }

    public function row(string $page): ?SiteContentPage
    {
        return SiteContentPage::where('page', $page)->first();
    }

    /** @param Stored $values */
    public function saveDraft(string $page, array $values): SiteContentPage
    {
        return SiteContentPage::updateOrCreate(['page' => $page], ['draft' => $values, 'updated_by' => Auth::id()]);
    }

    /** @param Stored $values */
    public function publish(string $page, array $values): SiteContentPage
    {
        $row = SiteContentPage::firstOrNew(['page' => $page]);

        if (! $row->exists) {
            // Publish the original wording first, so that it is a version to go back to.
            $row->fill(['published' => self::complete($page, null)])->save();
            $row = $row->fresh() ?? $row;
        }

        $row->fill(['published' => $values, 'draft' => null, 'updated_by' => Auth::id()])->save();
        Cache::forget(self::CACHE_KEY);

        return $row;
    }

    public function discardDraft(string $page): void
    {
        $this->row($page)?->update(['draft' => null]);
    }

    /** @return Stored */
    private function stored(string $page): array
    {
        if ($this->isPreview()) {
            return $this->editing($page);
        }

        /** @var array<string, Stored|null> $all */
        $all = Cache::rememberForever(self::CACHE_KEY, fn () => SiteContentPage::query()->pluck('published', 'page')->all());

        return self::complete($page, $all[$page] ?? null);
    }

    /** Editors see drafts on the real pages by adding ?preview=1. Nobody else does. */
    public function isPreview(): bool
    {
        return request()->boolean('preview') && Auth::user()?->can(Permission::ManageContent->value) === true;
    }

    /**
     * Fills gaps from the defaults, so sections and fields added to the code later appear by themselves.
     *
     * @param  array<string, mixed>|null  $stored
     * @return Stored
     */
    private static function complete(string $page, ?array $stored): array
    {
        $sections = (array) config("content.{$page}.sections");
        $known = array_keys($sections);
        $order = array_values(array_intersect($stored['order'] ?? $known, $known));

        foreach (array_diff($known, $order) as $added) {
            // Put a new section after the one it follows in the code.
            $before = array_search($added, $known, true) - 1;
            $at = $before < 0 ? 0 : (int) array_search($known[$before], $order, true) + 1;
            array_splice($order, $at, 0, [$added]);
        }

        $text = [];

        foreach ($sections as $section => $definition) {
            foreach ($definition['fields'] as $field => $about) {
                $text[$section][$field] = $stored['text'][$section][$field] ?? $about['default'];
            }
        }

        return [
            'order' => $order,
            'hidden' => array_values(array_filter($known, fn (string $key) => ! ($sections[$key]['fixed'] ?? false)
                && (isset($stored) && in_array($key, $stored['order'], true) ? in_array($key, $stored['hidden'], true) : ($sections[$key]['hidden'] ?? false)))),
            'text' => $text,
        ];
    }

    /**
     * @param  Stored  $values
     * @return array{order: list<string>, text: array<string, array<string, mixed>>}
     */
    private static function present(string $page, array $values): array
    {
        foreach ((array) config("content.{$page}.sections") as $section => $definition) {
            foreach ($definition['fields'] as $field => $about) {
                $value = $values['text'][$section][$field];
                $values['text'][$section][$field] = match ($about['type']) {
                    'markdown' => ArticlePresenter::html($value),
                    'image' => (string) MediaFile::url($value),
                    default => $value,
                };

                if ($about['type'] === 'image') {
                    $values['text'][$section]["{$field}_alt"] = MediaFile::altFor($value);
                }
            }
        }

        $order = array_values(array_diff($values['order'], $values['hidden']));

        return ['order' => $order, 'text' => Arr::only($values['text'], $order)];
    }
}
