<?php

namespace App\Http\Controllers\Marketplace;

use App\Enums\Permission;
use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticlePresenter;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\MediaFile;
use App\Models\NewsletterSubscriber;
use App\Models\Redirect;
use App\Services\BotCheck;
use App\Services\ConsentService;
use App\Services\NotificationCentre;
use App\Services\PrivacyService;
use App\Services\SeoService;
use App\Services\SiteContent;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ContentController extends Controller
{
    public function __construct(private readonly SeoService $seo, private readonly ArticlePresenter $articles, private readonly SiteContent $content) {}

    public function resources(Request $request): Response
    {
        $category = $request->filled('category') ? BlogCategory::where('slug', $request->string('category'))->firstOrFail() : null;

        return Inertia::render('marketplace/Resources', [
            'content' => $content = $this->content->for('resources'),
            'categories' => BlogCategory::whereHas('posts', fn ($query) => $query->published())->orderBy('name')->get(['name', 'slug']),
            'category' => $category?->slug,
            'posts' => BlogPost::published()->with(['category', 'therapist'])->when($category, fn ($query) => $query->where('blog_category_id', $category?->id))
                ->latest('published_at')->paginate(9)->withQueryString()->through($this->articles->card(...)),
            'seo' => $this->seo->edited($content, route('resources.index'), index: $category === null),
        ]);
    }

    public function article(BlogPost $post): Response
    {
        $isLive = $post->status === PostStatus::Published && $post->published_at?->isPast() === true;
        abort_unless($isLive || $this->isEditor(), 404);
        $card = $this->articles->card($post->load(['category', 'therapist']));

        return Inertia::render('marketplace/Article', [
            'post' => [...$card, 'body' => ArticlePresenter::html($post->body), 'reviewed_by' => $post->reviewed_by, 'image_alt' => MediaFile::altFor($post->image_path), 'is_draft' => ! $isLive, 'author_slug' => $post->therapist?->is_listed ? $post->therapist->slug : null],
            'more' => BlogPost::published()->whereKeyNot($post->id)->with(['category', 'therapist'])->latest('published_at')->limit(3)->get()->map($this->articles->card(...)),
            'seo' => $this->seo->page($post->seo_title ?: "{$post->title} | Therapista", $post->seo_description ?: $card['excerpt'], route('resources.show', $post), index: $isLive,
                breadcrumbs: [['name' => 'Home', 'url' => route('home')], ['name' => 'Resources', 'url' => route('resources.index')], ['name' => $post->title, 'url' => route('resources.show', $post)]],
                schema: [array_filter([
                    '@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $post->title, 'datePublished' => $post->published_at?->toIso8601String(),
                    'dateModified' => $post->updated_at?->toIso8601String(), 'author' => ['@type' => $post->therapist ? 'Person' : 'Organization', 'name' => $card['author']],
                    'image' => $card['image'] ? url($card['image']) : null,
                ])], image: $card['image']),
        ]);
    }

    /** Last route in the file: an editable page, then a saved redirect, then 404. */
    public function page(Request $request, string $slug): Response|RedirectResponse
    {
        $page = CmsPage::where('slug', $slug)->unless($this->isEditor(), fn ($query) => $query->published())->first();

        if ($page === null) {
            return self::redirectOr404($request);
        }

        $faqs = $slug === 'faq' ? Faq::where('is_active', true)->orderBy('audience')->orderBy('sort_order')->get(['question', 'answer', 'audience']) : collect();

        return Inertia::render('marketplace/Page', [
            'page' => ['title' => $page->title, 'slug' => $page->slug, 'body' => ArticlePresenter::html($page->body), 'updated' => $page->updated_at?->format('j F Y'), 'image' => MediaFile::url($page->image_path), 'image_alt' => MediaFile::altFor($page->image_path), 'is_draft' => ! $page->isLive()],
            'faqs' => $faqs,
            'seo' => $this->seo->page($page->seo_title ?: "{$page->title} | Therapista", $page->seo_description ?: strip_tags(ArticlePresenter::html($page->body)), index: $page->isLive(), image: MediaFile::url($page->image_path),
                schema: $faqs->isEmpty() ? [] : [$this->seo->faqSchema($faqs->toArray())]),
        ]);
    }

    /** For an address that has moved. */
    public static function redirectOr404(Request $request): RedirectResponse
    {
        $redirect = Redirect::where('from_path', '/'.$request->path())->firstOrFail();

        return redirect($redirect->to_path, $redirect->status_code);
    }

    /** Editors can open a page before the public can. */
    private function isEditor(): bool
    {
        return Auth::user()?->can(Permission::ManageContent->value) === true;
    }

    public function contact(Settings $settings, BotCheck $botCheck): Response
    {
        return Inertia::render('marketplace/Contact', [
            'content' => $content = $this->content->for('contact'),
            'email' => $settings->string('contact.email'), 'phone' => $settings->string('contact.phone'),
            'challenge' => $botCheck->challenge(),
            'seo' => $this->seo->edited($content),
        ]);
    }

    public function sendContact(Request $request, BotCheck $botCheck, NotificationCentre $notifications): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email:rfc', 'max:190'],
            'subject' => ['required', 'string', 'max:150'], 'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);
        $botCheck->ensureHuman($request);
        ContactMessage::create($data);
        $notifications->operations("Contact form: {$data['subject']}", 'A new message is waiting under Admin, Support.');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. We will reply by email.']);

        return back();
    }

    public function privacyRequest(Request $request, Settings $settings, BotCheck $botCheck): Response
    {
        return Inertia::render('marketplace/PrivacyRequest', [
            'content' => $content = $this->content->for('privacy_requests'),
            'officer' => ['name' => $settings->string('privacy.officer_name'), 'email' => $settings->string('privacy.officer_email')],
            'client' => $request->user()?->only(['name', 'email']),
            'challenge' => $botCheck->challenge(),
            'seo' => $this->seo->edited($content),
        ]);
    }

    public function sendPrivacyRequest(Request $request, BotCheck $botCheck, PrivacyService $privacy): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email:rfc', 'max:190'],
            'type' => ['required', 'in:access,correction,deletion,objection'], 'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $botCheck->ensureHuman($request);
        $opened = $privacy->open($data, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Request {$opened->reference} received. We will respond within 30 days."]);

        return back();
    }

    public function subscribe(Request $request, BotCheck $botCheck, NotificationCentre $notifications): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190'], 'consent' => ['accepted']]);
        $botCheck->ensureHuman($request);
        $subscriber = NewsletterSubscriber::firstOrNew(['email' => mb_strtolower($data['email'])]);

        if ($subscriber->status !== 'confirmed') {
            $subscriber->fill(['status' => 'pending', 'consented_at' => now(), 'unsubscribed_at' => null])->save();
            $notifications->newsletterConfirmation($subscriber);
        }

        // The same answer either way, so the form does not reveal who is subscribed.
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Almost done. Please confirm using the link we emailed you.']);

        return back();
    }

    public function confirmSubscription(Request $request, NewsletterSubscriber $subscriber, ConsentService $consents): RedirectResponse
    {
        if ($subscriber->status !== 'confirmed') {
            $subscriber->update(['status' => 'confirmed', 'confirmed_at' => now()]);
            $consents->record($subscriber->email, 'newsletter', null, $request->ip());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'You are subscribed.']);

        return to_route('home');
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): RedirectResponse
    {
        $subscriber->update(['status' => 'unsubscribed', 'unsubscribed_at' => now()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'You have been unsubscribed.']);

        return to_route('home');
    }
}
