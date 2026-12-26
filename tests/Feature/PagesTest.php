<?php

namespace Tests\Feature;

use App\Admin\ResourceRegistry;
use App\Models\Article;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Models\TherapistVerification;
use App\Models\User;
use App\Services\ReportService;
use App\Services\SetupProgress;
use Database\Seeders\ArticleDemoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Opens every page in the application, for each kind of person, against the demo data. */
class PagesTest extends TestCase
{
    /** Needs something this test cannot set up: a signature, a file, an OAuth answer or a payment in progress. */
    private const SKIPPED = ['newsletter.confirm', 'newsletter.unsubscribe', 'bookings.manage', 'enquiries.guest', 'bookings.availability', 'documents.show', 'invoices.show', 'therapist.google.callback', 'therapist.subscription.checkout', 'admin.privacy.export', 'privacy.export', 'security.edit', 'page'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_every_public_page_opens(): void
    {
        $this->seed([DemoSeeder::class, ArticleDemoSeeder::class]);

        foreach ($this->urls(fn (RouteDefinition $route) => ! in_array('auth', $route->gatherMiddleware(), true)) as $url) {
            $this->get($url)->assertOk();
        }

        foreach (['about', 'how-it-works', 'faq', 'terms', 'privacy', 'cookies', 'emergency-help'] as $page) {
            $this->get("/{$page}")->assertOk();
        }
    }

    public function test_every_practice_page_opens(): void
    {
        $this->seed([DemoSeeder::class, ArticleDemoSeeder::class]);
        $this->actingAs(User::where('email', 'naledi@example.com')->firstOrFail());

        foreach ($this->urls(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'practice')) as $url) {
            $this->followingRedirects()->get($url)->assertOk();
        }

        foreach (array_keys(SetupProgress::STEPS) as $step) {
            if (! in_array($step, ['package', 'verification'], true)) {
                $this->get("/practice/setup/{$step}")->assertOk();
            }
        }
    }

    public function test_every_client_page_opens(): void
    {
        $this->seed([DemoSeeder::class, ArticleDemoSeeder::class]);
        $this->actingAs(User::where('email', 'client@example.com')->firstOrFail());

        foreach (['/account', '/account/appointments', '/account/appointments?view=past', '/account/favourites', '/account/articles', '/account/enquiries', '/account/enquiries?show=unread', '/notifications', '/settings/profile', '/settings/notifications', '/settings/appearance'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_every_admin_page_opens(): void
    {
        $this->seed([DemoSeeder::class, ArticleDemoSeeder::class]);
        $this->actingAs(User::factory()->staff()->create());

        foreach ($this->urls(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'admin') && ! str_contains($route->uri(), '{resource}')) as $url) {
            $this->get($url)->assertOk();
        }

        foreach (app(ResourceRegistry::class)->all() as $key => $resource) {
            $this->get("/admin/data/{$key}?q=a")->assertOk();
            $row = $resource->model::query()->first();

            if ($resource->canCreate) {
                $this->get("/admin/data/{$key}/create")->assertOk();
            }

            if ($row !== null) {
                $this->get("/admin/data/{$key}/{$row->getKey()}")->assertOk();
            }
        }

        foreach (array_keys((array) config('content')) as $page) {
            $this->get("/admin/website/{$page}")->assertOk();
        }

        foreach (array_keys(ReportService::REPORTS) as $report) {
            $this->get("/admin/reports/{$report}")->assertOk();
        }
    }

    /**
     * @param  callable(RouteDefinition): bool  $filter
     * @return list<string>
     */
    private function urls(callable $filter): array
    {
        $therapist = Therapist::listed()->firstOrFail();
        $values = [
            'therapist' => $therapist->slug, 'category' => 'anxiety-panic', 'discipline' => 'clinical-psychologists', 'province' => 'gauteng', 'city' => 'johannesburg', 'suburb' => 'rosebank-johannesburg',
            'scheme' => 'discovery-health', 'post' => 'choosing-a-therapist', 'slug' => $therapist->slug, 'list' => 'disciplines', 'step' => 'profile', 'enquiry' => Enquiry::value('uuid'),
            'booking' => $therapist->bookings()->value('reference'), 'key' => 'revenue', 'page' => 'home', 'article' => Article::where('therapist_id', $therapist->id)->value('id'), 'verification' => TherapistVerification::value('id'),
        ];
        $urls = [];

        foreach (Route::getRoutes()->getRoutesByMethod()['GET'] as $route) {
            $name = (string) $route->getName();

            if (in_array($name, self::SKIPPED, true) || ! $filter($route) || preg_match('~^(_|storage|up|sanctum|login|register|forgot|reset|two-factor|user/|passkey|settings|email|\.well)~', $route->uri()) === 1) {
                continue;
            }

            $uri = match ($name) {
                'admin.therapists.show' => "admin/therapists/{$therapist->id}",
                'articles.show' => 'articles/anxiety',
                default => preg_replace_callback('/\{(\w+)(?::\w+)?\??\}/', fn (array $match) => $values[$match[1]] ?? $this->fail("No value for {$match[0]} in {$route->uri()}"), $route->uri()),
            };
            $urls[] = '/'.$uri.match ($name) {
                'therapists.availability' => '?month='.now()->addMonth()->format('Y-m').'&mode=online&service='.$therapist->services()->value('id'),
                'suggest.locations', 'api.v1.locations' => '?q=jo',
                'admin.reports.export' => '?format=xlsx',
                default => '',
            };
        }

        $this->assertNotEmpty($urls);

        return $urls;
    }
}
