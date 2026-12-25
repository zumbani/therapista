<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** Every address written in the interface must lead to a route. */
class LinksTest extends TestCase
{
    private const PAGES = ['about', 'how-it-works', 'faq', 'terms', 'privacy', 'cookies', 'emergency-help'];

    public function test_addresses_in_the_interface_exist(): void
    {
        $dead = [];
        $count = 0;

        foreach (File::allFiles(resource_path('js')) as $file) {
            if (! in_array($file->getExtension(), ['vue', 'ts'], true) || preg_match('#^(actions|routes|wayfinder)/#', $file->getRelativePathname())) {
                continue;
            }

            preg_match_all('#(?:\b(href|url)=["\']|(?:href|url): ["\'`]|router\.(\w+)\(\s*["\'`]|\w*[fF]orm\.(\w+)\(\s*["\'`]|:(?:href|url)="`)(/[^"\'`\s]*)#', $file->getContents(), $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $path = (string) preg_replace('/\$\{[^}]*\}/', '1', (string) preg_replace('/[?#].*$/', '', $match[4]));

                if (str_contains($path, '$') || str_starts_with($path, '//')) {
                    continue;
                }

                $count++;

                // Some routes take a number where the page has a variable, others one of a few words.
                if (! $this->leadsSomewhere($path) && ! $this->leadsSomewhere(str_replace('photo/1', 'photo/cover', $path))) {
                    $dead[] = "{$file->getRelativePathname()}: {$path}";
                }
            }
        }

        $this->assertGreaterThan(100, $count);
        $this->assertSame([], $dead);
    }

    private function leadsSomewhere(string $path): bool
    {
        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            try {
                $route = Route::getRoutes()->match(Request::create($path, $method));

                // The last route takes any word, so check that such a page was written.
                if ($route->getName() !== 'page' || in_array(trim($path, '/'), self::PAGES, true)) {
                    return true;
                }
            } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
                continue;
            }
        }

        return false;
    }
}
