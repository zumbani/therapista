<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessPayFastNotification;
use App\Models\WebhookEvent;
use App\Services\AuditLogger;
use App\Services\Billing\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * PayFast instant transaction notifications. This checks where the message came
 * from and that it is signed, stores it once, and leaves the work to a job.
 */
class PayFastWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentGateway $gateway, AuditLogger $audit): Response
    {
        // Read the raw body: the signature covers field order and empty values,
        // which the framework's input middleware would change.
        parse_str($request->getContent(), $parsed);
        $data = array_map(strval(...), array_filter($parsed, is_scalar(...)));

        if (! $this->isFromPayFast((string) $request->ip()) || ! $gateway->hasValidSignature($data) || ($data['merchant_id'] ?? '') !== (string) config('therapista.payfast.merchant_id')) {
            $audit->record('payfast.notification_refused', null, 'A payment notification failed its origin or signature check.');

            return response('Refused', 400);
        }

        $event = WebhookEvent::firstOrCreate(
            ['gateway' => 'payfast', 'event_key' => ($data['pf_payment_id'] ?? '').':'.($data['payment_status'] ?? '')],
            ['payload' => $data, 'status' => 'received'],
        );

        if ($event->wasRecentlyCreated || $event->status === 'failed') {
            ProcessPayFastNotification::dispatch($event->id);
        }

        return response('OK');
    }

    private function isFromPayFast(string $ip): bool
    {
        if (app()->environment('local', 'testing') && config('therapista.payfast.sandbox') && IpUtils::isPrivateIp($ip)) {
            return true;
        }

        return IpUtils::checkIp($ip, array_map(trim(...), explode(',', (string) config('therapista.payfast.ip_ranges'))))
            || collect((array) config('therapista.payfast.hosts'))->flatMap(fn (string $host) => gethostbynamel($host) ?: [])->contains($ip);
    }
}
