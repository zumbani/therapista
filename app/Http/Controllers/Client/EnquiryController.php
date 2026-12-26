<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Presenters\EnquiryPresenter;
use App\Models\Enquiry;
use App\Services\EnquiryService;
use App\Services\SeoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

/** The client's side of an enquiry, in their account or through the link in an email. */
class EnquiryController extends Controller
{
    public function __construct(private readonly EnquiryService $enquiries, private readonly EnquiryPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $isUnread = $request->string('show')->toString() === 'unread';
        $all = fn () => Enquiry::forClient($request->user());

        return Inertia::render('client/Enquiries', [
            'show' => $isUnread ? 'unread' : 'all',
            'counts' => ['all' => $all()->count(), 'unread' => $all()->where('client_unread', true)->count()],
            'enquiries' => $all()->when($isUnread, fn ($q) => $q->where('client_unread', true))->forInbox()->with('therapist')
                ->paginate(20)->withQueryString()->through($this->presenter->forClient(...)),
        ]);
    }

    public function show(Enquiry $enquiry): Response
    {
        Gate::authorize('converse', $enquiry);
        $enquiry->update(['client_unread' => false]);

        return Inertia::render('client/Enquiry', ['enquiry' => $this->presenter->conversation($enquiry)]);
    }

    public function update(Request $request, Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('converse', $enquiry);
        $enquiry->update(['client_unread' => $request->validate(['unread' => ['required', 'boolean']])['unread']]);

        return $this->awayFrom(route('client.enquiries.show', $enquiry), route('client.enquiries'));
    }

    public function reply(Request $request, Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('converse', $enquiry);

        return $this->send($request, $enquiry);
    }

    public function guest(Request $request, Enquiry $enquiry, SeoService $seo): Response
    {
        $this->authorizeLink($request, $enquiry);
        $enquiry->update(['client_unread' => false]);

        return Inertia::render('marketplace/Enquiry', [
            'enquiry' => $this->presenter->conversation($enquiry),
            // The signature travels with the reply, so a guest needs no account.
            'signature' => $request->only(['signature', 'expires']),
            'seo' => $seo->page('Your enquiry | Therapista', 'Your conversation with a practitioner.', index: false),
        ]);
    }

    public function guestReply(Request $request, Enquiry $enquiry): RedirectResponse
    {
        $this->authorizeLink($request, $enquiry);

        return $this->send($request, $enquiry);
    }

    private function send(Request $request, Enquiry $enquiry): RedirectResponse
    {
        abort_if($enquiry->therapist->trashed(), 422, 'This practitioner is no longer on Therapista.');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->enquiries->replyAsClient($enquiry, $data['body'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your reply has been sent.']);

        return back();
    }

    private function authorizeLink(Request $request, Enquiry $enquiry): void
    {
        $signed = URL::hasValidSignature(Request::create(
            route('enquiries.guest', $enquiry).'?'.http_build_query($request->only(['expires', 'signature'])),
        ));

        abort_unless($signed, 403, 'This link is not valid or has expired. Create an account with the same email address to see your enquiries.');
    }
}
