<?php

namespace Tests\Feature;

use App\Http\Presenters\ArticlePresenter;
use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\MediaFile;
use App\Models\SiteContentPage;
use App\Models\User;
use App\Services\SiteContent;
use App\Support\SiteLinks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** What administrators can change on the public site, and who sees it when. */
class WebsiteTest extends TestCase
{
    private const HEADLINE = 'text.hero.headline';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_a_draft_is_seen_only_by_staff_until_it_is_published(): void
    {
        $this->asStaff();
        $values = $this->values('home', [self::HEADLINE => 'New words']);
        $this->put('/admin/website/home', $values)->assertSessionHasNoErrors();
        $this->assertHeadline('/', 'Find the Right Therapist for Your Journey.');
        $this->assertHeadline('/?preview=1', 'New words');
        auth()->logout();
        $this->assertHeadline('/?preview=1', 'Find the Right Therapist for Your Journey.');

        $this->asStaff();
        $this->put('/admin/website/home', [...$values, 'publish' => true])->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertHeadline('/', 'New words');
    }

    public function test_sections_can_be_moved_and_hidden_but_fixed_ones_stay(): void
    {
        $this->asStaff();
        $values = $this->values('home', []);
        $values['order'] = array_reverse($values['order']);
        $values['hidden'] = ['custom', 'newsletter'];
        $this->put('/admin/website/home', [...$values, 'publish' => true])->assertSessionHasNoErrors();
        $order = app(SiteContent::class)->for('home')['order'];
        $this->assertSame('hero', $order[0]);
        $this->assertSame('articles', $order[1]);
        $this->assertNotContains('newsletter', $order);

        $this->put('/admin/website/home', [...$values, 'hidden' => ['hero']])->assertSessionHasErrors('hidden.0');
    }

    public function test_an_earlier_version_comes_back_as_a_draft(): void
    {
        $this->asStaff();
        $this->put('/admin/website/home', [...$this->values('home', [self::HEADLINE => 'Second']), 'publish' => true]);
        $row = SiteContentPage::where('page', 'home')->firstOrFail();
        $this->assertCount(2, $row->versionList());
        $this->post("/admin/website/versions/{$row->versionList()[1]['id']}/restore")->assertSessionHasNoErrors();
        $this->assertHeadline('/', 'Second');
        $this->assertHeadline('/?preview=1', 'Find the Right Therapist for Your Journey.');
        $this->delete('/admin/website/home/draft');
        $this->assertHeadline('/?preview=1', 'Second');
    }

    public function test_menus_cannot_point_nowhere_and_notices_keep_their_numbers(): void
    {
        $this->asStaff();
        $links = fn (string $url) => $this->values('menus', ['text.header.links' => [['label' => 'A link', 'url' => $url]]]);

        foreach (['/no-such-page', 'javascript:alert(1)', '//evil.example', '/storage/media/missing.pdf', 'about'] as $url) {
            $this->put('/admin/website/menus', $links($url))->assertSessionHasErrors('text.header.links.0.url');
        }

        foreach (['/about', '/join#packages', '/therapists?mode=online', 'https://example.com/a', 'mailto:help@example.com', 'tel:0800567567'] as $url) {
            $this->put('/admin/website/menus', $links($url))->assertSessionHasNoErrors();
        }

        $this->put('/admin/website/notices', $this->values('notices', ['text.emergency.text' => 'Call someone.']))->assertSessionHasErrors('text.emergency.text');
        $this->put('/admin/website/home', $this->values('home', [self::HEADLINE => '']))->assertSessionHasErrors(self::HEADLINE);
    }

    public function test_links_in_the_original_wording_all_work(): void
    {
        foreach ((array) config('content.menus.sections') as $section) {
            foreach ($section['fields']['links']['default'] ?? [] as $row) {
                $this->assertNull(app(SiteLinks::class)->problem($row['url']), $row['url']);
            }
        }
    }

    public function test_a_scheduled_page_appears_when_its_time_comes(): void
    {
        $page = CmsPage::create(['title' => 'Open day', 'slug' => 'open-day', 'body' => 'Come and see.', 'is_published' => true, 'published_at' => now()->addDay()]);
        $this->get('/open-day')->assertNotFound();
        $this->asStaff();
        $this->get('/open-day')->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('page.is_draft', true));
        auth()->logout();
        $this->travelTo($page->published_at?->addMinute());
        $this->get('/open-day')->assertOk()->assertInertia(fn (AssertableInertia $inertia) => $inertia->where('page.is_draft', false));
    }

    public function test_changing_an_address_leaves_a_redirect_and_built_in_addresses_are_refused(): void
    {
        $this->asStaff();
        $page = CmsPage::create(['title' => 'Partners', 'slug' => 'partners', 'body' => 'Text', 'is_published' => true]);
        $save = fn (string $slug) => $this->put("/admin/data/pages/{$page->id}", ['title' => 'Partners', 'slug' => $slug, 'body' => 'Text', 'is_published' => true]);
        $save('therapists')->assertSessionHasErrors('slug');
        $save('our-partners')->assertSessionHasNoErrors();
        $this->get('/partners')->assertRedirect('/our-partners');
        $save('partners')->assertSessionHasNoErrors();
        $this->get('/partners')->assertOk();
        $this->get('/our-partners')->assertRedirect('/partners');

        $about = CmsPage::where('slug', 'about')->firstOrFail();
        $this->put("/admin/data/pages/{$about->id}", ['title' => 'About', 'slug' => 'about-us', 'body' => 'Text', 'is_published' => true])->assertSessionHasErrors('slug');

        $post = BlogPost::firstOrFail();
        $old = $post->slug;
        $this->put("/admin/data/articles/{$post->id}", ['title' => $post->title, 'slug' => 'a-new-address', 'body' => $post->body, 'status' => 'published'])->assertSessionHasNoErrors();
        $this->get("/resources/{$old}")->assertRedirect('/resources/a-new-address');
        $this->get('/resources/never-existed')->assertNotFound();
    }

    public function test_restoring_a_page_brings_back_its_text(): void
    {
        $this->asStaff();
        $page = CmsPage::where('slug', 'about')->firstOrFail();
        $original = $page->body;
        $page->update(['body' => 'Changed']);
        $this->post("/admin/website/versions/{$page->versionList()[1]['id']}/restore")->assertSessionHasNoErrors();
        $this->assertSame($original, $page->fresh()?->body);
    }

    public function test_pictures_video_and_documents_can_be_added_and_used(): void
    {
        $this->asStaff();
        $picture = $this->upload(UploadedFile::fake()->image('Our rooms.jpg', 3000, 1500));
        $this->assertSame([2000, 1000], [$picture->width, $picture->height]);
        $this->assertStringEndsWith('our-rooms.webp', $picture->path);

        $video = $this->upload($this->file('welcome.mp4', "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom"));
        $pdf = $this->upload($this->file('Fees 2026.pdf', "%PDF-1.4\n%%EOF"));
        $this->assertSame(['video', 'document'], [$video->kind, $pdf->kind]);
        $this->assertStringContainsString('<video controls', ArticlePresenter::html('![Welcome]('.MediaFile::url($video->path).')'));
        $this->getJson('/admin/media?kind=document')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Fees 2026');

        $this->post("/admin/media/{$video->id}", ['name' => 'Welcome', 'captions' => $this->file('c.vtt', "WEBVTT\n\n00:01.000 --> 00:02.000\nHello")])->assertSessionHasNoErrors();
        $this->assertStringContainsString('<track kind="captions"', ArticlePresenter::html('![Welcome]('.MediaFile::url($video->path).')'));
        $this->post("/admin/media/{$video->id}", ['name' => 'Welcome', 'captions' => $this->file('c.vtt', '<script>')])->assertSessionHasErrors('captions');

        $page = CmsPage::where('slug', 'about')->firstOrFail();
        $page->update(['body' => '[Fees]('.MediaFile::url($pdf->path).')']);
        $this->put('/admin/website/home', $this->values('home', ['text.hero.image' => $picture->path]))->assertSessionHasNoErrors();

        foreach ([$pdf, $picture] as $used) {
            $this->delete("/admin/media/{$used->id}")->assertSessionHasErrors('delete');
        }

        $this->delete("/admin/media/{$video->id}")->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing([$video->path, "{$video->path}.vtt"]);
    }

    public function test_a_file_that_is_not_what_it_says_is_refused(): void
    {
        $this->asStaff();
        $files = [$this->file('page.html', '<html><script>alert(1)</script></html>'), $this->file('notes.pdf', '<html><script>alert(1)</script></html>'), $this->file('shell.php', '<?php echo 1;'), $this->file('drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')];

        foreach ($files as $file) {
            $this->postJson('/admin/media', ['file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
        }

        $this->assertSame(0, MediaFile::count());
    }

    public function test_only_staff_who_manage_content_can_change_the_website(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['/admin/website', '/admin/website/home', '/admin/media'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->put('/admin/website/home', $this->values('home', []))->assertForbidden();
        $this->postJson('/admin/media', ['file' => UploadedFile::fake()->image('a.jpg')])->assertForbidden();
        $this->postJson('/admin/website/preview', ['text' => 'a'])->assertForbidden();
    }

    private function asStaff(): void
    {
        $this->actingAs(User::factory()->staff()->create());
    }

    private function upload(UploadedFile $file): MediaFile
    {
        return MediaFile::findOrFail($this->postJson('/admin/media', ['file' => $file])->assertCreated()->json('id'));
    }

    /** A file whose type is read from its contents, unlike the ones Laravel fakes. */
    private function file(string $name, string $contents): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'media');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function values(string $page, array $changes): array
    {
        $values = [...app(SiteContent::class)->editing($page), 'publish' => false];

        foreach ($changes as $key => $value) {
            data_set($values, $key, $value);
        }

        return $values;
    }

    private function assertHeadline(string $url, string $expected): void
    {
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('content.text.hero.headline', $expected));
    }
}
