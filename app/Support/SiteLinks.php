<?php

namespace App\Support;

use App\Models\CmsPage;
use App\Models\MediaFile;
use App\Models\Redirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Checks and suggests addresses for menus and buttons, so that none of them lead nowhere. */
class SiteLinks
{
    /** @return string|null What is wrong with this address, or null when it is fine. */
    public function problem(string $url): ?string
    {
        if (preg_match('#^(https?://[^\s/]+\S*|mailto:\S+@\S+|tel:\+?[\d ]+)$#i', $url)) {
            return null;
        }

        if (! str_starts_with($url, '/') || str_starts_with($url, '//') || preg_match('/[\s\\\\]/', $url)) {
            return 'Start with / for a page on this site, or https:// for another site.';
        }

        $path = (string) preg_replace('/[?#].*$/', '', $url);

        if (str_starts_with($path, '/storage/')) {
            return MediaFile::where('path', substr($path, 9))->exists() ? null : 'That file is not in the media library.';
        }

        return $this->isBuiltIn($path) || CmsPage::where('slug', trim($path, '/'))->exists() || Redirect::where('from_path', $path)->exists()
            ? null : "There is no page at {$path}.";
    }

    /** Whether the application itself answers at this address, which no editable page can then use. */
    public function isBuiltIn(string $path): bool
    {
        try {
            return Route::getRoutes()->match(Request::create($path))->getName() !== 'page';
        } catch (HttpException $exception) {
            // 405: something listens here, though not for a visitor opening the page.
            return $exception->getStatusCode() === 405;
        }
    }

    /** @return list<array{value: string, label: string}> */
    public function options(): array
    {
        $built = collect((array) config('content'))->reject(fn (array $page) => $page['shared'] ?? false)->map(fn (array $page) => ['value' => $page['url'], 'label' => $page['label']]);
        $pages = CmsPage::orderBy('title')->get(['slug', 'title'])->map(fn (CmsPage $page) => ['value' => "/{$page->slug}", 'label' => $page->title]);

        return [...$built->values()->all(), ...$pages->values()->all(), ['value' => '/login', 'label' => 'Log in'], ['value' => '/register', 'label' => 'Create an account']];
    }
}
