<?php

namespace App\Http\Controllers\Therapist;

use App\Enums\EnquiryStatus;
use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Services\EnquiryService;
use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EnquiryController extends Controller
{
    public function __construct(private readonly EnquiryService $enquiries, private readonly Impersonation $impersonation) {}

    public function index(Request $request, Therapist $therapist): Response
    {
        $tab = $request->string('status')->toString();
        $counts = $therapist->enquiries()->where('is_spam', false)->selectRaw('status, COUNT(*) total')->groupBy('status')->toBase()->pluck('total', 'status');

        $query = $therapist->enquiries()->latest();
        match (true) {
            $tab === 'spam' => $query->where('is_spam', true),
            in_array($tab, EnquiryStatus::values(), true) => $query->where('is_spam', false)->where('status', $tab),
            default => $query->where('is_spam', false)->where('status', '!=', EnquiryStatus::Archived),
        };

        return Inertia::render('therapist/Enquiries', [
            'tab' => $tab ?: 'open',
            'tabs' => [
                ['value' => 'open', 'label' => 'All open', 'count' => (int) $counts->except('archived')->sum()],
                ...array_map(fn (array $option) => [...$option, 'count' => (int) ($counts[$option['value']] ?? 0)], EnquiryStatus::options()),
                ['value' => 'spam', 'label' => 'Suspected spam', 'count' => $therapist->enquiries()->where('is_spam', true)->count()],
            ],
            'enquiries' => $query->paginate(20)->withQueryString()->through($this->row(...)),
        ]);
    }

    public function show(Request $request, Enquiry $enquiry): Response
    {
        Gate::authorize('manage', $enquiry);
        // An administrator looking does not count as the therapist having read it.
        $hides = $this->impersonation->hidesClientMessages();

        if (! $this->impersonation->active() && $enquiry->status === EnquiryStatus::New && ! $enquiry->is_spam) {
            $this->enquiries->changeStatus($enquiry, EnquiryStatus::Read, $request->user());
        }

        $enquiry->load(['notes.user', 'location.city', 'location.suburb', 'history']);

        return Inertia::render('therapist/Enquiry', [
            'enquiry' => [
                ...$this->row($enquiry),
                'email' => $enquiry->email, 'phone' => $enquiry->phone, 'message' => $hides ? null : $enquiry->message,
                'contact_method' => ucfirst($enquiry->contact_method), 'location' => $enquiry->location?->name,
                'received' => $enquiry->created_at?->setTimezone(config('therapista.timezone'))->format('l, j F Y, H:i'),
                'is_spam' => $enquiry->is_spam,
                'notes' => $hides ? [] : $enquiry->notes->sortByDesc('id')->values()->map(fn ($note) => ['id' => $note->id, 'body' => $note->body, 'at' => $note->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i')]),
                'history' => $enquiry->history->map(fn ($row) => ['label' => $row->to_status->label(), 'at' => $row->created_at?->setTimezone(config('therapista.timezone'))->format('j M Y, H:i')]),
            ],
            'statuses' => EnquiryStatus::options(),
        ]);
    }

    public function update(Request $request, Enquiry $enquiry): RedirectResponse
    {
        Gate::authorize('manage', $enquiry);
        $data = $request->validate(['status' => ['required', Rule::enum(EnquiryStatus::class)]]);
        $this->enquiries->changeStatus($enquiry, EnquiryStatus::from($data['status']), $request->user());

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

    /** @return array<string, mixed> */
    private function row(Enquiry $enquiry): array
    {
        return [
            'uuid' => $enquiry->uuid, 'name' => $enquiry->name, 'status' => $enquiry->status->value, 'status_label' => $enquiry->status->label(),
            'mode' => $enquiry->preferred_mode?->label(), 'ago' => $enquiry->created_at?->diffForHumans(),
        ];
    }
}
