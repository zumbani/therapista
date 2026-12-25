<?php

namespace App\Services;

use App\Models\Therapist;
use App\Models\TherapistVerificationDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Private, encrypted storage for verification documents. Files have no public URL. */
class DocumentVault
{
    public const DISK = 'verification';

    public function __construct(
        private readonly VirusScanner $scanner,
        private readonly AuditLogger $audit,
    ) {}

    public function store(Therapist $therapist, UploadedFile $file, string $type): TherapistVerificationDocument
    {
        $scan = $this->scanner->scan($file->getRealPath());

        if ($scan === VirusScanner::INFECTED) {
            $this->audit->record('document.infected', $therapist, 'An upload was refused by the virus scanner.');

            throw ValidationException::withMessages(['file' => 'This file did not pass our security scan and was not saved.']);
        }

        $uuid = (string) Str::uuid();
        $path = "{$therapist->id}/{$uuid}.{$file->extension()}";
        Storage::disk(self::DISK)->put($path, Crypt::encryptString($file->getContent()));

        $document = $therapist->documents()->create([
            'uuid' => $uuid,
            'type' => $type,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 240, ''),
            'path' => $path,
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
            'scan_status' => $scan,
        ]);
        $this->audit->record('document.uploaded', $document);

        return $document;
    }

    public function download(TherapistVerificationDocument $document, User $viewer): StreamedResponse
    {
        $this->audit->record('document.viewed', $document, "Viewed by {$viewer->name}");

        $contents = Crypt::decryptString((string) Storage::disk(self::DISK)->get($document->path));

        return response()->streamDownload(fn () => print $contents, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(TherapistVerificationDocument $document): void
    {
        Storage::disk(self::DISK)->delete($document->path);
        $this->audit->record('document.deleted', $document);
        $document->delete();
    }
}
