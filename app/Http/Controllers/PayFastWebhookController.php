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
    /** Published by PayFast. DNS lookups of its hosts are checked as well. */
    private const RANGES = ['197.97.145.144/28', '41.74.179.192/27', '102.216.36.0/28', '102.216.36.128/28', '144.126.193.139/32'];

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

        return IpUtils::checkIp($ip, self::RANGES)
            || collect((array) config('therapista.payfast.hosts'))->flatMap(fn (string $host) => gethostbynamel($host) ?: [])->contains($ip);
    }
}
