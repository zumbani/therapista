<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditLogger
{
    /** Values that must never be copied into the audit trail. */
    private const REDACTED = ['password', 'message', 'body', 'token', 'secret', 'path', 'sha256', 'biography'];

    /** @param array<int|string, mixed>|null $changes */
    public function record(string $action, ?Model $subject = null, ?string $summary = null, ?array $changes = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => Auth::id(),
            // Resolved here because Impersonation itself writes to the log.
            'impersonator_id' => app(Impersonation::class)->admin()?->id,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'summary' => $summary === null ? null : Str::limit($summary, 490),
            'changes' => $changes === null ? null : $this->redact($changes),
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /**
     * @param  array<int|string, mixed>  $changes
     * @return array<int|string, mixed>
     */
    private function redact(array $changes): array
    {
        foreach ($changes as $key => $value) {
            if (Str::contains((string) $key, self::REDACTED)) {
                $changes[$key] = '[changed]';
            } elseif (is_string($value)) {
                $changes[$key] = Str::limit($value, 200);
            }
        }

        return $changes;
    }
}
