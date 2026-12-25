<?php

namespace App\Http\Controllers\Therapist;

use App\Http\Controllers\Controller;
use App\Models\Therapist;
use App\Models\TherapistVerificationDocument;
use App\Services\DocumentVault;
use App\Services\SetupProgress;
use App\Services\VerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationController extends Controller
{
    public const TYPES = [
        'registration_certificate' => 'Registration certificate or annual practising card',
        'qualification_certificate' => 'Qualification certificate',
        'membership_document' => 'Professional membership document',
        'other' => 'Other supporting document',
    ];

    public function __construct(private readonly VerificationService $verification, private readonly DocumentVault $vault) {}

    public function show(Therapist $therapist, SetupProgress $progress): Response
    {
        $latest = $therapist->verifications()->latest('id')->first();

        return Inertia::render('therapist/Verification', [
            'setup' => $progress->for($therapist),
            'status' => $therapist->verification_status->value,
            'statusLabel' => $therapist->verification_status->label(),
            'expires' => $therapist->verification_expires_on?->format('j F Y'),
            'message' => $latest?->message_to_therapist,
            'missing' => $this->verification->missing($therapist),
            'inReview' => $latest !== null && in_array($latest->status->value, ['pending', 'under_review'], true),
            'documentTypes' => collect(self::TYPES)->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'documents' => $therapist->documents()->latest()->get()->map(fn (TherapistVerificationDocument $document) => [
                'uuid' => $document->uuid, 'name' => $document->original_name, 'type' => self::TYPES[$document->type] ?? 'Document',
                'size' => number_format($document->size_bytes / 1024).' KB', 'date' => $document->created_at?->format('j M Y'),
                'can_delete' => $document->therapist_verification_id === null,
            ]),
        ]);
    }

    public function upload(Request $request, Therapist $therapist): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', array_keys(self::TYPES))],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
        ], ['file.mimes' => 'Upload a PDF, JPG or PNG.', 'file.max' => 'Files can be up to 10 MB.']);
        abort_if($therapist->documents()->count() >= 40, 422, 'You have reached the document limit. Please contact support.');
        $this->vault->store($therapist, $data['file'], $data['type']);

        return back();
    }

    public function download(Request $request, TherapistVerificationDocument $document): StreamedResponse
    {
        Gate::authorize('view', $document);

        return $this->vault->download($document, $request->user());
    }

    public function destroy(TherapistVerificationDocument $document): RedirectResponse
    {
        Gate::authorize('delete', $document);
        $this->vault->delete($document);

        return back();
    }

    public function submit(Therapist $therapist): RedirectResponse
    {
        $this->verification->submit($therapist);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent to our verification team. We will email you with the outcome.']);

        return back();
    }
}
