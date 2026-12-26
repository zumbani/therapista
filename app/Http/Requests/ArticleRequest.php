<?php

namespace App\Http\Requests;

use App\Models\Article;
use App\Services\Articles\ArticleWriter;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** A draft may be unfinished, so this only refuses what cannot be stored. ArticleChecks decides what is complete. */
class ArticleRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            'autosave' => ['boolean'],
            'title' => ['present', 'nullable', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:250'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['present', 'nullable', 'string', 'max:400000'],
            'slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', $this->freeAddress(...)],
            'category_id' => ['nullable', 'integer', 'exists:article_categories,id'],
            'subcategory_id' => ['nullable', 'integer', 'exists:article_categories,id'],
            'tags' => ['array', 'max:10'],
            'tags.*' => ['string', 'max:50'],
            'featured_image' => ['nullable', 'string', 'max:255'],
            'image_caption' => ['nullable', 'string', 'max:300'],
            'service_ids' => ['array', 'max:20'],
            'service_ids.*' => ['integer'],
            'specialisation_ids' => ['array', 'max:6'],
            'specialisation_ids.*' => ['integer'],
            'suggested_reading' => ['array', 'max:10'],
            'suggested_reading.*.title' => ['required', 'string', 'max:200'],
            'suggested_reading.*.url' => ['required', 'string', 'max:500', 'regex:#^(https?://[^\s/]+\S*|/(?!/)\S*)$#i'],
            'references' => ['array', 'max:60'],
            'references.*.key' => ['required', 'string', 'regex:/^[a-z0-9]{4,12}$/', 'distinct'],
            'references.*.title' => ['required', 'string', 'max:300'],
            'references.*.author' => ['nullable', 'string', 'max:300'],
            'references.*.publication' => ['nullable', 'string', 'max:200'],
            'references.*.published_on' => ['nullable', 'string', 'max:40'],
            'references.*.doi' => ['nullable', 'string', 'max:150', 'regex:#^(https?://(dx\.)?doi\.org/|doi:\s*)?10\.\d{4,9}/\S+$#i'],
            'references.*.url' => ['nullable', 'url:https,http', 'max:500'],
            'references.*.notes' => ['nullable', 'string', 'max:500'],
            'seo_title' => ['nullable', 'string', 'max:65'],
            'seo_description' => ['nullable', 'string', 'max:160'],
            'ai_use' => ['nullable', 'in:none,editing,drafting'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Use small letters, numbers and single dashes only.',
            'suggested_reading.*.title.required' => 'Give each suggestion a title.',
            'suggested_reading.*.url.*' => 'Use a full address that starts with https://, or a page on this site that starts with /.',
            'references.*.title.required' => 'Give each source a title.',
            'references.*.doi.regex' => 'A DOI starts with 10. and has a slash, for example 10.1000/xyz123.',
            'references.*.url.url' => 'Use a full address that starts with https://.',
        ];
    }

    private function freeAddress(string $attribute, mixed $value, Closure $fail): void
    {
        $article = $this->route('article');

        if (is_string($value) && $article instanceof Article && $value !== $article->slug && ArticleWriter::isTaken(Str::slug($value), $article)) {
            $fail('Another page already uses this address.');
        }
    }
}
