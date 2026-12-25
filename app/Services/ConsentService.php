<?php

namespace App\Services;

use App\Models\ConsentRecord;
use App\Models\User;
use Illuminate\Support\Str;

class ConsentService
{
    public function record(string $email, string $purpose, ?User $user = null, ?string $ip = null, bool $granted = true): void
    {
        ConsentRecord::create([
            'user_id' => $user?->id,
            'email' => Str::lower($email),
            'purpose' => $purpose,
            'document_version' => config('therapista.terms_version'),
            'granted' => $granted,
            'ip_address' => $ip,
        ]);
    }
}
