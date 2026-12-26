<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\EnquiryStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\EnquiryPresenter;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Services\EnquiryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EnquiryController extends Controller
{
    public function __construct(private readonly EnquiryService $enquiries, private readonly EnquiryPresenter $presenter) {}

    public function index(Request $request, Therapist $therapist): Response
    {
        $folders = [
            'open' => ['Inbox', fn ($query) => $query->where('is_spam', false)->where('status', '!=', EnquiryStatus::Archived)],
            'unread' => ['Unread', fn ($query) => $query->where('is_spam', false)->where('therapist_unread', true)],
            ...array_map(
                fn (EnquiryStatus $status) => [$status->label(), fn ($query) => $query->where('is_spam', false)->where('status', $status)],
                ['contacted' => EnquiryStatus::Contacted, 'resolved' => EnquiryStatus::Resolved, 'archived' => EnquiryStatus::Archived],
            ),
            'spam' => ['Suspected spam', fn ($query) => $query->where('is_spam', true)],
        ];
        $tab = $request->string('status')->toString();
        $tab = isset($folders[$tab]) ? $tab : 'open';

        return Inertia::render('therapist/Enquiries', [
            'tab' => $tab,
            'tabs' => array_map(
                fn (string $value, array $folder) => ['value' => $value, 'label' => $folder[0], 'count' => $folder[1]($therapist->enquiries())->count()],
                array_keys($folders), $folders,
            ),
            'enquiries' => $folders[$tab][1]($therapist->enquiries())->forInbox()->paginate(20)->withQueryString()->through($this->presenter->forTherapist(...)),
        ]);
    }

    public function show(Request $request, Enquiry $enquiry): Response
    {
        Gate::authorize('manage', $enquiry);
        $this->enquiries->markRead($enquiry, $request->user());
        $enquiry->load(['notes', 'messages', 'location', 'history']);

        return Inertia::render('therapist/Enquiry', [
            'enquiry' => [
                'uuid' => $enquiry->uuid, 'name' => $enquiry->name, 'email' => $enquiry->email, 'phone' => $enquiry->phone,
                'therapist' => $enquiry->therapist->display_name,
                'status' => $enquiry->status->value, 'is_spam' => $enquiry->is_spam,
                'mode' => $enquiry->preferred_mode?->label(), 'contact_method' => ucfirst($enquiry->contact_method), 'location' => $enquiry->location?->name,
                'messages' => $this->presenter->messages($enquiry),
                'notes' => $enquiry->notes->sortByDesc('id')->values()->map(fn ($note) => ['id' => $note->id, 'body' => $note->body, 'at' => $this->presenter->at($note->created_at)]),
                'history' => $enquiry->history->map(fn ($row) => ['label' => $row->to_status->label(), 'at' => $this->presenter->at($row->created_at)]),
            ],
            // Every enquiry on this page has been opened, so it can no longer be new.
            'statuses' => array_values(array_filter(EnquiryStatus::options(), fn (array $option) => $option['value'] !== EnquiryStatus::New->value)),
        ]);
    }

    public function update(Request $request, Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('manage', $enquiry);
        $data = $request->validate([
            'status' => ['required_without:unread', Rule::enum(EnquiryStatus::class)],
            'unread' => ['required_without:status', 'boolean'],
        ]);

        if (isset($data['status'])) {
            $this->enquiries->changeStatus($enquiry, EnquiryStatus::from($data['status']), $request->user());

            return back();
        }

        $data['unread'] ? $enquiry->update(['therapist_unread' => true]) : $this->enquiries->markRead($enquiry, $request->user());

        return $this->awayFrom(route('therapist.enquiries.show', $enquiry), route('therapist.enquiries.index'));
    }

    public function reply(Request $request, Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('manage', $enquiry);
        abort_if($enquiry->is_spam, 422, 'Mark this enquiry as not spam before you reply.');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $this->enquiries->replyAsTherapist($enquiry, $data['body'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your reply is on its way by email.']);

        return back();
    }

    public function notSpam(Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('manage', $enquiry);
        $this->enquiries->markNotSpam($enquiry);

        return back();
    }

    public function addNote(Request $request, Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('manage', $enquiry);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $enquiry->notes()->create([...$data, 'user_id' => $request->user()->id]);

        return back();
    }

    public function deleteNote(Enquiry $enquiry, int $note): RedirectResponse
    {
        Gate::authorize('manage', $enquiry);
        $enquiry->notes()->findOrFail($note)->delete();

        return back();
    }
}
