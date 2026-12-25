<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Bot protection for public forms: a hidden field, a minimum time on the page,
 * and Cloudflare Turnstile when keys are configured.
 */
class BotCheck
{
    private const MINIMUM_SECONDS = 3;

    private const MAXIMUM_SECONDS = 86400;

    /** @return array{started: string, site_key: string|null} */
    public function challenge(): array
    {
        return [
            'started' => Crypt::encryptString((string) now()->getTimestamp()),
            'site_key' => config('therapista.turnstile.site_key') ?: null,
        ];
    }

    public function ensureHuman(Request $request): void
    {
        if (filled($request->input('company_website')) || ! $this->tookAHumanAmountOfTime($request)) {
            $this->reject('Please wait a moment and send the form again.');
        }

        if (filled(config('therapista.turnstile.secret_key'))) {
            $passed = rescue(fn () => Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('therapista.turnstile.secret_key'),
                'response' => $request->input('turnstile_token'),
                'remoteip' => $request->ip(),
            ])->json('success') === true, false);

            if (! $passed) {
                $this->reject('Please complete the security check and try again.');
            }
        }
    }

    private function tookAHumanAmountOfTime(Request $request): bool
    {
        try {
            $elapsed = now()->getTimestamp() - (int) Crypt::decryptString((string) $request->input('form_started'));
        } catch (Throwable) {
            return false;
        }

        return $elapsed >= self::MINIMUM_SECONDS && $elapsed <= self::MAXIMUM_SECONDS;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['form' => $message]);
    }
}
