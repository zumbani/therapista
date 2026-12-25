<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Presenters\ArticlePresenter;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\NewsletterSubscriber;
use App\Models\Redirect;
use App\Services\BotCheck;
use App\Services\ConsentService;
use App\Services\NotificationCentre;
use App\Services\PrivacyService;
use App\Services\SeoService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContentController extends Controller
{
    public function __construct(private readonly SeoService $seo, private readonly ArticlePresenter $articles) {}

    public function resources(Request $request): Response
    {
        $category = $request->filled('category') ? BlogCategory::where('slug', $request->string('category'))->firstOrFail() : null;

        return Inertia::render('marketplace/Resources', [
            'categories' => BlogCategory::whereHas('posts', fn ($query) => $query->published())->orderBy('name')->get(['name', 'slug']),
            'category' => $category?->slug,
            'posts' => BlogPost::published()->with(['category', 'therapist'])->when($category, fn ($query) => $query->where('blog_category_id', $category?->id))
                ->latest('published_at')->paginate(9)->withQueryString()->through($this->articles->card(...)),
            'seo' => $this->seo->page('Mental Health and Therapy Resources | Therapista', 'Plain guides to choosing a therapist, online and face-to-face therapy, medical aid and your first session.', route('resources.index'), index: $category === null),
        ]);
    }

    public function article(BlogPost $post): Response
    {
        abort_unless($post->status->value === 'published' && $post->published_at?->isPast(), 404);
        $card = $this->articles->card($post->load(['category', 'therapist']));

        return Inertia::render('marketplace/Article', [
            'post' => [...$card, 'body' => ArticlePresenter::html($post->body), 'reviewed_by' => $post->reviewed_by, 'author_slug' => $post->therapist?->is_listed ? $post->therapist->slug : null],
            'more' => BlogPost::published()->whereKeyNot($post->id)->with(['category', 'therapist'])->latest('published_at')->limit(3)->get()->map($this->articles->card(...)),
            'seo' => $this->seo->page($post->seo_title ?: "{$post->title} | Therapista", $post->seo_description ?: $card['excerpt'], route('resources.show', $post),
                breadcrumbs: [['name' => 'Home', 'url' => route('home')], ['name' => 'Resources', 'url' => route('resources.index')], ['name' => $post->title, 'url' => route('resources.show', $post)]],
                schema: [array_filter([
                    '@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $post->title, 'datePublished' => $post->published_at->toIso8601String(),
                    'dateModified' => $post->updated_at?->toIso8601String(), 'author' => ['@type' => $post->therapist ? 'Person' : 'Organization', 'name' => $card['author']],
                    'image' => $card['image'] ? url($card['image']) : null,
                ])], image: $card['image']),
        ]);
    }

    /** Last route in the file: an editable page, then a saved redirect, then 404. */
    public function page(Request $request, string $slug): Response|RedirectResponse
    {
        $page = CmsPage::where('slug', $slug)->where('is_published', true)->first();

        if ($page === null) {
            $redirect = Redirect::where('from_path', '/'.$request->path())->first();
            abort_if($redirect === null, 404);

            return redirect($redirect->to_path, $redirect->status_code);
        }

        $faqs = $slug === 'faq' ? Faq::where('is_active', true)->orderBy('audience')->orderBy('sort_order')->get(['question', 'answer', 'audience']) : collect();

        return Inertia::render('marketplace/Page', [
            'page' => ['title' => $page->title, 'slug' => $page->slug, 'body' => ArticlePresenter::html($page->body), 'updated' => $page->updated_at?->format('j F Y')],
            'faqs' => $faqs,
            'seo' => $this->seo->page($page->seo_title ?: "{$page->title} | Therapista", $page->seo_description ?: strip_tags(ArticlePresenter::html($page->body)),
                schema: $faqs->isEmpty() ? [] : [$this->seo->faqSchema($faqs->toArray())]),
        ]);
    }

    public function contact(Settings $settings, BotCheck $botCheck): Response
    {
        return Inertia::render('marketplace/Contact', [
            'email' => $settings->string('contact.email'), 'phone' => $settings->string('contact.phone'),
            'challenge' => $botCheck->challenge(),
            'seo' => $this->seo->page('Contact Therapista', 'Get help with your account, a listing or a booking.'),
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
            'officer' => ['name' => $settings->string('privacy.officer_name'), 'email' => $settings->string('privacy.officer_email')],
            'client' => $request->user()?->only(['name', 'email']),
            'challenge' => $botCheck->challenge(),
            'seo' => $this->seo->page('Your Personal Information | Therapista', 'Ask for a copy of your information, or have it corrected or deleted.'),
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
