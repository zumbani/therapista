<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\SubscriptionPayment;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

class InvoiceService
{
    public function __construct(private readonly Settings $settings) {}

    public function issue(SubscriptionPayment $payment): Invoice
    {
        $user = $payment->therapist->user;
        $vat = $this->settings->integer('billing.vat_percent');

        $invoice = Invoice::firstOrCreate(['subscription_payment_id' => $payment->id], [
            'therapist_id' => $payment->therapist_id,
            'billed_to' => $user->name,
            'billed_email' => $user->email,
            'description' => "Therapista {$payment->plan->name} package, {$payment->billing_interval->label()} ({$payment->purpose->label()})",
            'subtotal_cents' => $payment->list_cents,
            'discount_cents' => $payment->discount_cents + $payment->credit_cents,
            'vat_cents' => $vat > 0 ? (int) round($payment->amount_cents * $vat / (100 + $vat)) : 0,
            'total_cents' => $payment->amount_cents,
            'issued_at' => now(),
        ]);

        if ($invoice->number === null) {
            $invoice->update(['number' => sprintf('THP-%s-%06d', now()->format('Y'), $invoice->id)]);
        }

        return $invoice;
    }

    public function download(Invoice $invoice): Response
    {
        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice->loadMissing('payment'),
            'company' => [
                'name' => $this->settings->string('billing.company_name'),
                'address' => $this->settings->string('billing.company_address'),
                'vat' => $this->settings->string('billing.vat_number'),
                'email' => $this->settings->string('contact.email'),
            ],
        ])->setPaper('a4')->download("{$invoice->number}.pdf");
    }
}
