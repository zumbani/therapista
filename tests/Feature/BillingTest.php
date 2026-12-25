<?php

namespace Tests\Feature;

use App\Enums\BillingInterval;
use App\Enums\Feature;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use App\Services\Billing\SubscriptionService;
use App\Services\SubscriptionEntitlementService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BillingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['therapista.payfast.sandbox' => true, 'therapista.payfast.merchant_id' => '10000100', 'therapista.payfast.merchant_key' => 'test-key', 'therapista.payfast.passphrase' => 'test phrase']);
        SubscriptionPlan::query()->update(['trial_days' => 0]);
    }

    private function plan(string $key): SubscriptionPlan
    {
        return SubscriptionPlan::where('key', $key)->firstOrFail();
    }

    /** What PayFast posts to us after a payment. @param array<string, string> $changes */
    private function notify(SubscriptionPayment $payment, array $changes = [], bool $sign = true): TestResponse
    {
        $data = [
            'm_payment_id' => $payment->reference, 'pf_payment_id' => '9000001', 'payment_status' => 'COMPLETE', 'item_name' => 'Therapista Premium',
            'item_description' => '', 'amount_gross' => number_format($payment->amount_cents / 100, 2, '.', ''), 'amount_fee' => '-4.60', 'amount_net' => '100.00',
            'merchant_id' => '10000100', 'token' => 'card-token-1', ...$changes,
        ];
        $body = http_build_query($data);
        $data['signature'] = $sign ? md5($body.'&passphrase=test+phrase') : 'forged';

        return $this->call('POST', '/webhooks/payfast', server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'REMOTE_ADDR' => '127.0.0.1'], content: http_build_query($data));
    }

    private function fakePayFast(bool $approved = true): void
    {
        Http::fake([
            '*/eng/query/validate' => Http::response('VALID'),
            '*/adhoc*' => Http::response(['code' => 200, 'data' => ['response' => $approved, 'message' => $approved ? 'Transaction was successful' : 'Insufficient funds', 'pf_payment_id' => $approved ? '9000777' : null]]),
        ]);
    }

    public function test_a_practitioner_subscribes_and_the_payment_message_opens_access(): void
    {
        $this->fakePayFast();
        $therapist = Therapist::factory()->complete()->create();

        $this->actingAs($therapist->user)->post('/practice/subscription', ['plan' => 'premium', 'interval' => 'month'])->assertSessionHasNoErrors()->assertRedirect();
        $payment = SubscriptionPayment::firstOrFail();
        $this->assertSame(19900, $payment->amount_cents);
        $this->assertFalse(app(SubscriptionEntitlementService::class)->allows($therapist->refresh(), Feature::OnlineBooking));

        $this->notify($payment)->assertOk();

        $subscription = Subscription::firstOrFail();
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('card-token-1', $subscription->gateway_token);
        $this->assertTrue($subscription->current_period_end->isSameDay(now()->addMonthNoOverflow()));
        $this->assertTrue(app(SubscriptionEntitlementService::class)->allows($therapist->refresh(), Feature::OnlineBooking));
        $this->assertSame(1, Invoice::count());

        // PayFast repeats messages. The second one changes nothing.
        $this->notify($payment)->assertOk();
        $this->assertSame(1, Invoice::count());
        $this->assertTrue($subscription->refresh()->current_period_end->isSameDay(now()->addMonthNoOverflow()));

        $invoice = Invoice::firstOrFail();
        $this->get("/invoices/{$invoice->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs(Therapist::factory()->complete()->create()->user)->get("/invoices/{$invoice->id}")->assertForbidden();
    }

    public function test_forged_unconfirmed_and_wrong_amount_messages_do_not_pay(): void
    {
        $therapist = Therapist::factory()->complete()->create();
        $payment = app(SubscriptionService::class)->subscribe($therapist, $this->plan('premium'), BillingInterval::Month);
        $this->assertNotNull($payment);

        $this->fakePayFast();
        $this->notify($payment, sign: false)->assertBadRequest();
        $this->notify($payment, ['merchant_id' => '99'])->assertBadRequest();
        $this->notify($payment, ['amount_gross' => '1.00'])->assertOk();
        $this->assertNotSame(PaymentStatus::Paid, $payment->refresh()->status);

        // The browser returning from PayFast is not proof of payment either.
        $this->actingAs($therapist->user)->get('/practice/subscription/return')->assertOk();
        $this->assertNotSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_renewal_charges_the_saved_card_once(): void
    {
        $this->fakePayFast();
        $subscription = $this->due();

        $this->artisan('billing:run')->assertSuccessful();
        $this->artisan('billing:run')->assertSuccessful();

        $this->assertSame(1, SubscriptionPayment::where('status', PaymentStatus::Paid)->count());
        $this->assertTrue($subscription->refresh()->current_period_end->isFuture());
        Http::assertSentCount(1);
    }

    public function test_a_failed_renewal_is_retried_then_ends_after_the_grace_period(): void
    {
        $this->fakePayFast(approved: false);
        $subscription = $this->due();

        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->refresh()->status);
        $this->assertTrue($subscription->therapist->refresh()->is_listed, 'The profile stays up during the grace period.');

        $this->travel(2)->days();
        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame(2, $subscription->refresh()->failed_attempts);

        $this->travel(10)->days();
        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Expired, $subscription->refresh()->status);
        $this->assertFalse($subscription->therapist->refresh()->is_listed);
    }

    public function test_an_unanswered_charge_is_never_sent_twice(): void
    {
        Http::fake(['*' => Http::response('Gateway timeout', 504)]);
        $this->due();

        $this->artisan('billing:run')->assertSuccessful();
        $this->travel(2)->days();
        $this->artisan('billing:run')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame(PaymentStatus::Processing, SubscriptionPayment::firstOrFail()->status);
    }

    public function test_cancelling_keeps_the_time_already_paid_for(): void
    {
        $therapist = Therapist::factory()->listed()->create();
        $this->actingAs($therapist->user)->post('/practice/subscription/cancel', ['reason' => 'Moving abroad'])->assertSessionHasNoErrors();

        $this->assertTrue($therapist->subscription()->firstOrFail()->cancel_at_period_end);
        $this->assertTrue($therapist->refresh()->is_listed);

        $this->travel(2)->months();
        $this->artisan('billing:run')->assertSuccessful();
        $this->assertSame(SubscriptionStatus::Cancelled, $therapist->subscription()->firstOrFail()->status);
        $this->assertFalse($therapist->refresh()->is_listed);
    }

    public function test_a_downgrade_waits_for_the_period_to_end_and_an_upgrade_charges_the_difference(): void
    {
        $service = app(SubscriptionService::class);
        $premium = Therapist::factory()->listed()->create();
        $service->change($premium->subscription, $this->plan('basic'), BillingInterval::Month);
        $this->assertSame('premium', $premium->subscription->refresh()->plan->key);
        $this->assertSame('basic', $premium->subscription->pendingPlan?->key);

        $basic = Therapist::factory()->listed('basic')->create();
        $change = $service->change($basic->subscription, $this->plan('premium'), BillingInterval::Month);
        $this->assertNotNull($change['payment']);
        $this->assertGreaterThan(0, $change['payment']->amount_cents);
        $this->assertLessThanOrEqual(19900, $change['payment']->amount_cents);
        $this->assertSame('basic', $basic->subscription->refresh()->plan->key, 'The upgrade waits for the money.');
    }

    public function test_a_promotion_reduces_the_price_and_can_be_used_once(): void
    {
        $this->fakePayFast();
        Coupon::create(['code' => 'LAUNCH50', 'type' => 'percent', 'value' => 50, 'is_active' => true, 'max_redemptions' => 1]);
        $service = app(SubscriptionService::class);
        $therapist = Therapist::factory()->complete()->create();
        $payment = $service->subscribe($therapist, $this->plan('premium'), BillingInterval::Month, 'launch50');
        $this->assertSame(9950, $payment?->amount_cents);

        $this->notify($payment)->assertOk();
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);

        $second = Therapist::factory()->complete()->create();
        $this->actingAs($second->user)->post('/practice/subscription', ['plan' => 'premium', 'interval' => 'month', 'coupon' => 'LAUNCH50'])->assertSessionHasErrors();
    }

    public function test_packages_limit_what_a_practitioner_can_add(): void
    {
        $therapist = Therapist::factory()->listed('basic')->create();
        $entitlements = app(SubscriptionEntitlementService::class);
        $this->assertSame(1, $entitlements->limit($therapist, Feature::Locations));

        $location = $therapist->locations()->firstOrFail();
        $this->actingAs($therapist->user)->post('/practice/setup/locations', [
            'name' => 'Second rooms', 'premises_type' => $location->premises_type->value, 'province_id' => $location->province_id, 'city_id' => $location->city_id, 'street_address' => '2 Example Street',
        ])->assertSessionHasErrors();
        $this->assertSame(1, $therapist->locations()->count());

        // Hiding a menu item is not enough: the pages themselves refuse.
        $this->put('/practice/calendar/hours', ['hours' => []])->assertSessionHasErrors();
    }

    private function due(): Subscription
    {
        $subscription = Therapist::factory()->listed()->create()->subscription()->firstOrFail();
        $subscription->update(['gateway' => 'payfast', 'gateway_token' => 'card-token-1', 'current_period_start' => now()->subMonth(), 'current_period_end' => now()->subHour()]);

        return $subscription;
    }
}
