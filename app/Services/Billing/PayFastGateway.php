<?php

namespace App\Services\Billing;

use App\Models\SubscriptionPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PayFast tokenised payments (subscription_type 2).
 *
 * The first payment happens on PayFast's page and returns a card token. Later
 * charges go through the ad hoc API, which leaves dates, retries, upgrades and
 * price changes under Therapista's control.
 */
class PayFastGateway implements PaymentGateway
{
    private const API = 'https://api.payfast.co.za';

    public function name(): string
    {
        return 'payfast';
    }

    public function checkout(SubscriptionPayment $payment, string $itemName): array
    {
        $user = $payment->therapist->user;

        // PayFast signs the fields in this documented order, not alphabetically.
        $fields = array_filter([
            'merchant_id' => (string) config('therapista.payfast.merchant_id'),
            'merchant_key' => (string) config('therapista.payfast.merchant_key'),
            'return_url' => route('therapist.subscription.return'),
            'cancel_url' => route('therapist.subscription.cancelled'),
            'notify_url' => route('webhooks.payfast'),
            'name_first' => Str::limit(Str::ascii($user->first_name), 95, ''),
            'name_last' => Str::limit(Str::ascii($user->last_name), 95, ''),
            'email_address' => $user->email,
            'm_payment_id' => $payment->reference,
            'amount' => number_format($payment->amount_cents / 100, 2, '.', ''),
            'item_name' => Str::limit($itemName, 95, ''),
            'subscription_type' => '2',
        ], fn (string $value) => $value !== '');

        $fields['signature'] = $this->sign($fields);

        return ['action' => $this->host().'/eng/process', 'fields' => $fields];
    }

    public function hasValidSignature(array $data): bool
    {
        $given = $data['signature'] ?? '';
        unset($data['signature']);

        return $given !== '' && hash_equals($this->sign($data), $given);
    }

    public function confirmsNotification(array $data): bool
    {
        unset($data['signature']);

        $response = Http::timeout(20)->withBody($this->encode($data), 'application/x-www-form-urlencoded')
            ->post($this->host().'/eng/query/validate')
            ->throw();

        return str_starts_with(trim($response->body()), 'VALID');
    }

    public function charge(string $token, SubscriptionPayment $payment, string $itemName): ChargeResult
    {
        $body = [
            'amount' => $payment->amount_cents,
            'item_name' => Str::limit($itemName, 95, ''),
            'm_payment_id' => $payment->reference,
        ];

        try {
            $response = $this->api($body)->post($this->url("/subscriptions/{$token}/adhoc"), $body);
        } catch (ConnectionException $exception) {
            return ChargeResult::unknown($exception->getMessage());
        }

        if ($response->serverError()) {
            return ChargeResult::unknown("PayFast returned HTTP {$response->status()}.");
        }

        // Our own credentials were refused. That is not the practitioner's fault, so do not
        // count it as a declined card.
        if (in_array($response->status(), [401, 403], true)) {
            return ChargeResult::unknown('PayFast refused our merchant details. Check the passphrase and merchant ID.');
        }

        $message = (string) ($response->json('data.message') ?: 'The payment was declined.');
        $approved = $response->successful() && filter_var($response->json('data.response'), FILTER_VALIDATE_BOOL);

        if (! $approved) {
            return ChargeResult::declined(Str::limit($message, 200));
        }

        $id = $response->json('data.pf_payment_id');

        return is_scalar($id) && (string) $id !== ''
            ? ChargeResult::paid((string) $id)
            : ChargeResult::unknown('PayFast approved the charge without returning a payment id.');
    }

    public function revokeToken(string $token): bool
    {
        try {
            return $this->api()->put($this->url("/subscriptions/{$token}/cancel"))->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    private function host(): string
    {
        return config('therapista.payfast.sandbox') ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za';
    }

    private function url(string $path): string
    {
        return self::API.$path.(config('therapista.payfast.sandbox') ? '?testing=true' : '');
    }

    /** @param array<string, string|int> $body */
    private function api(array $body = []): PendingRequest
    {
        $headers = [
            'merchant-id' => (string) config('therapista.payfast.merchant_id'),
            'version' => 'v1',
            'timestamp' => now()->format('Y-m-d\TH:i:sO'),
        ];

        // The API signature, unlike the form signature, is alphabetical.
        $signed = [...$headers, ...$body, 'passphrase' => (string) config('therapista.payfast.passphrase')];
        ksort($signed);

        return Http::timeout(30)->acceptJson()->withHeaders([
            ...$headers,
            'signature' => md5($this->encode(array_map(strval(...), $signed))),
        ]);
    }

    /** @param array<int|string, string> $data */
    private function sign(array $data): string
    {
        $passphrase = (string) config('therapista.payfast.passphrase');

        return md5($this->encode($data).($passphrase === '' ? '' : '&passphrase='.urlencode($passphrase)));
    }

    /** @param array<int|string, string> $data */
    private function encode(array $data): string
    {
        return implode('&', array_map(
            fn (int|string $key, string $value) => $key.'='.urlencode(trim($value)),
            array_keys($data),
            $data,
        ));
    }
}
