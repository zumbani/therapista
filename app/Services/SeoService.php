<?php

namespace App\Services;

use App\Models\SeoLandingPage;
use App\Models\Therapist;
use App\Support\RichText;
use App\Support\Settings;
use Illuminate\Support\Str;

/** Page titles, canonical URLs, indexing rules and structured data. */
class SeoService
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  list<array{name: string, url: string}>  $breadcrumbs
     * @param  list<array<string, mixed>>  $schema
     * @param  array{published: string|null, modified: string|null, section: string|null, author: string}|null  $article  Set when the page is an article.
     * @return array<string, mixed>
     */
    public function page(string $title, string $description, ?string $canonical = null, bool $index = true, array $breadcrumbs = [], array $schema = [], ?string $image = null, ?string $imageAlt = null, ?array $article = null): array
    {
        if ($breadcrumbs !== []) {
            $schema[] = [
                '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn (array $crumb, int $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'name' => $crumb['name'], 'item' => $crumb['url'],
                ], $breadcrumbs, array_keys($breadcrumbs)),
            ];
        }

        return [
            'title' => Str::limit($title, 65, ''),
            'description' => Str::limit(Str::squish(RichText::plain($description)), 158),
            'canonical' => $canonical ?? url()->current(),
            'index' => $index,
            'image' => $image === null ? asset('images/share.png') : url($image),
            'image_alt' => $image === null ? 'Therapista' : (string) $imageAlt,
            'article' => $article,
            'breadcrumbs' => $breadcrumbs,
            // Escaped so that profile text can never close the script element.
            'schema' => array_map(fn (array $item) => json_encode($item, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $schema),
        ];
    }

    /**
     * For a page whose title and description are edited under Admin, Website.
     *
     * @param  array{order: list<string>, text: array<string, array<string, mixed>>}  $content
     * @param  list<array{name: string, url: string}>  $breadcrumbs
     * @param  list<array<string, mixed>>  $schema
     * @return array<string, mixed>
     */
    public function edited(array $content, ?string $canonical = null, bool $index = true, array $breadcrumbs = [], array $schema = []): array
    {
        return $this->page($content['text']['seo']['title'], $content['text']['seo']['description'], $canonical, $index, $breadcrumbs, $schema);
    }

    /** Thin pages stay reachable for people but out of search indexes. */
    public function hasEnoughInventory(int $count): bool
    {
        return $count >= $this->settings->integer('seo.min_inventory');
    }

    public function landingCopy(string $path): ?SeoLandingPage
    {
        return SeoLandingPage::where('path', '/'.ltrim($path, '/'))->first();
    }

    /**
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    public function therapistSchema(Therapist $therapist, array $profile): array
    {
        $location = $therapist->locations->first();

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'mainEntity' => array_filter([
                '@type' => 'Person',
                'name' => $therapist->display_name,
                'jobTitle' => $profile['title'],
                'description' => RichText::plain($therapist->short_intro),
                'image' => $therapist->photoUrl() ? url($therapist->photoUrl()) : null,
                'url' => $therapist->profileUrl(),
                'knowsAbout' => $profile['specialisations'],
                'knowsLanguage' => $therapist->languages->pluck('name')->all(),
                'workLocation' => $location === null ? null : [
                    '@type' => 'Place',
                    'address' => ['@type' => 'PostalAddress', 'addressLocality' => $location->city->name, 'addressRegion' => $location->province->name, 'addressCountry' => 'ZA'],
                ],
            ]),
        ];
    }

    /**
     * @param  iterable<array{question: string, answer: string}>  $faqs
     * @return array<string, mixed>
     */
    public function faqSchema(iterable $faqs): array
    {
        return [
            '@context' => 'https://schema.org', '@type' => 'FAQPage',
            'mainEntity' => array_values(collect($faqs)->map(fn (array $faq) => [
                '@type' => 'Question', 'name' => $faq['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => RichText::plain($faq['answer'])],
            ])->all()),
        ];
    }
}
