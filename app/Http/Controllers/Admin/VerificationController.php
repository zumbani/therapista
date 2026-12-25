<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Therapist\VerificationController as TherapistVerificationController;
use App\Models\TherapistVerification;
use App\Services\VerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verification) {}

    public function index(Request $request): Response
    {
        Gate::authorize(Permission::ReviewVerifications->value);
        $isOpen = $request->string('view')->toString() !== 'decided';
        $open = [VerificationStatus::Pending, VerificationStatus::UnderReview];

        return Inertia::render('admin/Verifications', [
            'view' => $isOpen ? 'open' : 'decided',
            'verifications' => TherapistVerification::with(['therapist.disciplines', 'reviewer'])
                ->when($isOpen, fn ($q) => $q->whereIn('status', $open)->oldest('submitted_at'), fn ($q) => $q->whereNotIn('status', $open)->latest('decided_at'))
                ->paginate(25)->withQueryString()->through(fn (TherapistVerification $row) => [
                    'id' => $row->id, 'name' => $row->therapist->display_name, 'discipline' => $row->therapist->primaryDiscipline()?->name,
                    'status' => $row->status->value, 'status_label' => $row->status->label(), 'submitted' => $row->submitted_at->diffForHumans(), 'reviewer' => $row->reviewer?->name,
                ]),
        ]);
    }

    public function show(Request $request, TherapistVerification $verification): Response
    {
        Gate::authorize(Permission::ReviewVerifications->value);
        $therapist = $verification->therapist->load(['user', 'disciplines.authorities', 'registrations.authority', 'qualifications', 'memberships']);

        return Inertia::render('admin/Verification', [
            'verification' => [
                ...$verification->only(['id', 'register_checked', 'qualification_checked', 'title_checked', 'message_to_therapist', 'internal_notes']),
                'status' => $verification->status->value, 'status_label' => $verification->status->label(), 'is_open' => $verification->decided_at === null,
                'expires_on' => $verification->expires_on?->format('Y-m-d'), 'submitted' => $verification->submitted_at->setTimezone(config('therapista.timezone'))->format('j F Y, H:i'), 'reviewer' => $verification->reviewer?->name,
            ],
            'therapist' => [
                'id' => $therapist->id, 'display_name' => $therapist->display_name, 'legal_name' => $therapist->user->name, 'title' => $therapist->professional_title,
                'status_label' => $therapist->verification_status->label(),
                'disciplines' => $therapist->disciplines->map(fn ($row) => ['name' => $row->name, 'protected' => $row->is_protected_title, 'authorities' => $row->authorities->pluck('abbreviation')]),
                'registrations' => $therapist->registrations->map(fn ($row) => [
                    'authority' => $row->authority->name, 'abbreviation' => $row->authority->abbreviation, 'register_url' => $row->authority->register_url,
                    'number' => $row->registration_number, 'category' => $row->category, 'expires' => $row->expires_on?->format('j F Y'),
                ]),
                'qualifications' => $therapist->qualifications->map(fn ($row) => $row->only(['name', 'institution', 'year'])),
                'memberships' => $therapist->memberships->map(fn ($row) => $row->only(['organisation', 'membership_number'])),
            ],
            'documents' => $therapist->documents()->latest()->get()->map(fn ($row) => [
                'uuid' => $row->uuid, 'name' => $row->original_name, 'type' => TherapistVerificationController::TYPES[$row->type] ?? 'Document', 'scan' => $row->scan_status, 'date' => $row->created_at?->format('j M Y'),
            ]),
            'previous' => $therapist->verifications()->whereKeyNot($verification->id)->latest('id')->get()->map(fn ($row) => ['id' => $row->id, 'status_label' => $row->status->label(), 'date' => $row->submitted_at->format('j M Y'), 'notes' => $row->internal_notes]),
            'documentsUrl' => '/documents',
        ]);
    }

    public function start(Request $request, TherapistVerification $verification): RedirectResponse
    {
        Gate::authorize(Permission::ReviewVerifications->value);
        $this->verification->startReview($verification, $request->user());

        return back();
    }

    public function decide(Request $request, TherapistVerification $verification): RedirectResponse
    {
        Gate::authorize(Permission::ReviewVerifications->value);
        abort_if($verification->decided_at !== null, 409, 'This submission has already been decided.');
        $data = $request->validate([
            'decision' => ['required', 'in:verified,information_required,rejected'],
            'register_checked' => ['required', 'boolean'], 'qualification_checked' => ['required', 'boolean'], 'title_checked' => ['required', 'boolean'],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'message_to_therapist' => ['nullable', 'required_unless:decision,verified', 'string', 'max:2000'], 'internal_notes' => ['nullable', 'string', 'max:3000'],
        ], ['message_to_therapist.required_unless' => 'Tell the practitioner what is needed or why.']);
        $this->verification->decide($verification, VerificationStatus::from($data['decision']), $data, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Decision saved and sent.']);

        return to_route('admin.verifications.index');
    }
}
