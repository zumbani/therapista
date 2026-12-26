<?php

namespace App\Services;

use App\Enums\ConsultationMode;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\VerificationStatus;
use App\Models\Article;
use App\Models\ArticleReport;
use App\Models\Booking;
use App\Models\BookingRescheduleRequest;
use App\Models\DataSubjectRequest;
use App\Models\Enquiry;
use App\Models\NewsletterSubscriber;
use App\Models\ProfessionalRegistration;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Therapist;
use App\Models\TherapistReview;
use App\Models\User;
use App\Models\WaitingListEntry;
use App\Notifications\PlatformNotification;
use App\Support\Money;
use App\Support\RichText;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** All outgoing messages, in one place. Each method is one event. */
class NotificationCentre
{
    /** Topics people can switch off, with the audience that sees them. */
    public const TOPICS = [
        'enquiries' => ['label' => 'New enquiries', 'audience' => 'therapist'],
        'bookings' => ['label' => 'Booking requests and changes', 'audience' => 'both'],
        'reminders' => ['label' => 'Appointment reminders', 'audience' => 'both'],
        'reviews' => ['label' => 'Reviews', 'audience' => 'both'],
        'articles' => ['label' => 'Article submissions', 'audience' => 'therapist'],
        'waiting_list' => ['label' => 'Waiting list activity', 'audience' => 'therapist'],
    ];

    public function __construct(
        private readonly Settings $settings,
        private readonly SubscriptionEntitlementService $entitlements,
        private readonly SiteContent $content,
    ) {}

    // Accounts ------------------------------------------------------------------

    /** An administrator made the account, so the link is also how the address is confirmed. */
    public function therapistInvited(Therapist $therapist, string $token): void
    {
        $therapist->user->notify(new PlatformNotification('account', 'Your Therapista account', [
            'We have made a Therapista account for you. Set a password to open it, check your profile and choose a package.',
            'By setting a password you accept our terms: '.url('/terms'),
            'How we handle your information: '.url('/privacy'),
            'The link works for '.config('auth.passwords.users.expire').' minutes. After that, choose "Forgot password" on the login page to receive a new one.',
        ], 'Set your password', route('password.reset', ['token' => $token, 'email' => $therapist->user->email]), essential: true));
    }

    public function signInAddressChanged(string $oldAddress, string $name): void
    {
        $this->guest($oldAddress, 'account', 'Your Therapista login address has changed', [
            "{$name}, our team changed the email address you log in with. This address no longer opens your account.",
            "If you did not ask for this, write to {$this->settings->string('contact.email')} straight away.",
        ]);
    }

    // Enquiries -----------------------------------------------------------------

    public function enquiryReceived(Enquiry $enquiry): void
    {
        $therapist = $enquiry->therapist;

        $therapist->user->notify(new PlatformNotification(
            topic: 'enquiries',
            subject: "New enquiry from {$enquiry->name}",
            lines: $this->lines([
                "{$enquiry->name} sent you an enquiry through Therapista.",
                'Preferred contact: '.ucfirst($enquiry->contact_method).'.',
                $enquiry->preferred_mode ? "Preferred consultation: {$enquiry->preferred_mode->label()}." : null,
                "Email: {$enquiry->email}",
                $enquiry->phone ? "Telephone: {$enquiry->phone}" : null,
                'For privacy, the message itself is in your dashboard. You can also reply to this email to write to the client.',
            ]),
            actionText: 'Read the message',
            actionUrl: route('therapist.enquiries.show', $enquiry),
            dashboardText: "New enquiry from {$enquiry->name}",
            essential: true,
            replyTo: $enquiry->email,
        ));

        $this->guest($enquiry->email, 'enquiries', "Your enquiry to {$therapist->display_name}", [
            "We have passed your enquiry to {$therapist->display_name}, who will contact you directly.",
            'If you do not hear back within a few working days, you are welcome to contact another practitioner.',
            $this->crisisLine(),
        ], 'View the profile', (string) $therapist->profileUrl());
    }

    // Bookings ------------------------------------------------------------------

    public function bookingCreated(Booking $booking): void
    {
        $confirmed = $booking->status->isAgreed();
        $when = $this->when($booking);

        $this->toTherapist($booking,
            $confirmed ? "New booking: {$when}" : "Booking request: {$when}",
            [$confirmed ? "{$booking->clientName()} booked an appointment." : "{$booking->clientName()} asked for an appointment. Please approve or decline it.", ...$this->details($booking)],
            $confirmed ? "New booking from {$booking->clientName()}, {$when}" : "Booking request from {$booking->clientName()}, {$when}",
        );

        $this->toClient($booking,
            $confirmed ? "Appointment confirmed: {$when}" : 'We have sent your booking request',
            [
                $confirmed ? "Your appointment with {$booking->therapist->display_name} is confirmed."
                    : "{$booking->therapist->display_name} will approve or decline your request. The time is held for you until then.",
                ...$this->details($booking, forClient: true),
                RichText::plain($this->content->text('notices', 'payment', 'booking')),
            ],
            $confirmed ? "Therapista: your appointment is confirmed for {$when}." : null,
        );
    }

    public function bookingConfirmed(Booking $booking): void
    {
        $this->toClient($booking, "Appointment confirmed: {$this->when($booking)}", [
            "{$booking->therapist->display_name} has confirmed your appointment.",
            ...$this->details($booking, forClient: true),
            RichText::plain($this->content->text('notices', 'payment', 'booking')),
        ], "Therapista: your appointment is confirmed for {$this->when($booking)}.");
    }

    public function bookingDeclined(Booking $booking, ?string $reason): void
    {
        $this->toClient($booking, 'Your booking request was not accepted', $this->lines([
            "{$booking->therapist->display_name} could not accept your request for {$this->when($booking)}.",
            $reason ? 'Message from the practitioner: '.RichText::plain($reason) : null,
            'You can choose another time on their profile, or look for another practitioner.',
        ]));
    }

    public function bookingCancelled(Booking $booking, bool $byClient): void
    {
        $when = $this->when($booking);
        $reason = $booking->cancellation_reason ? 'Reason given: '.RichText::plain($booking->cancellation_reason) : null;

        if ($byClient) {
            $this->toTherapist($booking, "Appointment cancelled: {$when}", $this->lines([
                "{$booking->clientName()} cancelled the appointment on {$when}. The time is open for booking again.", $reason,
            ]), "{$booking->clientName()} cancelled {$when}");
            $this->toClient($booking, 'Your appointment is cancelled', ["Your appointment with {$booking->therapist->display_name} on {$when} has been cancelled."]);

            return;
        }

        $this->toClient($booking, "Appointment cancelled: {$when}", $this->lines([
            "{$booking->therapist->display_name} had to cancel your appointment on {$when}.", $reason,
            'You can book another time on their profile.',
        ]), "Therapista: your appointment on {$when} was cancelled by the practitioner.");
    }

    public function rescheduleRequested(BookingRescheduleRequest $request): void
    {
        $booking = $request->booking;
        $proposed = $request->proposed_starts_at->setTimezone($booking->timezone)->format('D j M Y, H:i');

        $this->toTherapist($booking, "Reschedule request from {$booking->clientName()}", $this->lines([
            "{$booking->clientName()} would like to move the appointment on {$this->when($booking)} to {$proposed}.",
            $request->reason ? 'Reason given: '.RichText::plain($request->reason) : null,
            'The original time stays reserved until you decide.',
        ]), "{$booking->clientName()} asked to move to {$proposed}");
    }

    public function rescheduleDeclined(Booking $booking): void
    {
        $this->toClient($booking, 'Your appointment stays at the original time', [
            "{$booking->therapist->display_name} could not move your appointment. It is still booked for {$this->when($booking)}.",
        ]);
    }

    public function bookingRescheduled(Booking $booking, bool $byClient): void
    {
        $when = $this->when($booking);
        $this->toClient($booking, "New appointment time: {$when}", [
            $byClient ? "Your appointment with {$booking->therapist->display_name} has been moved."
                : "{$booking->therapist->display_name} moved your appointment. If the new time does not suit you, you can cancel or ask for another time.",
            ...$this->details($booking, forClient: true),
        ], "Therapista: your appointment is now on {$when}.");

        if ($byClient) {
            $this->toTherapist($booking, "Appointment moved to {$when}", ["{$booking->clientName()} moved their appointment.", ...$this->details($booking)], "{$booking->clientName()} moved to {$when}");
        }
    }

    public function bookingReminder(Booking $booking, string $lead): void
    {
        $when = $this->when($booking);
        $this->toClient($booking, "Reminder: appointment {$lead}", [
            "This is a reminder of your appointment with {$booking->therapist->display_name}.",
            ...$this->details($booking, forClient: true),
        ], "Therapista reminder: appointment {$when}.", topic: 'reminders');
        $this->toTherapist($booking, "Reminder: {$booking->clientName()}, {$when}", $this->details($booking), null, topic: 'reminders');
    }

    public function reviewInvitation(Booking $booking): void
    {
        $this->toClient($booking, 'How was your experience?', [
            "Your appointment with {$booking->therapist->display_name} is marked as completed. If you would like to, you can leave a short review to help others choose.",
            'Please do not mention why you attended or any health details. Reviews are public once approved.',
        ], topic: 'reviews');
    }

    // Subscriptions ---------------------------------------------------------------

    public function paymentReceived(SubscriptionPayment $payment): void
    {
        $this->billing($payment->therapist, 'Payment received', [
            'We received your payment of '.Money::format($payment->amount_cents)." for the {$payment->plan->name} package.",
            'Your subscription runs until '.$payment->period_end?->setTimezone(config('therapista.timezone'))->format('j F Y').'.',
            'Your invoice is in your dashboard.',
        ], 'View subscription');
    }

    public function paymentFailed(Subscription $subscription, string $reason): void
    {
        $this->billing($subscription->therapist, 'Action needed: subscription payment', [
            "We could not take the payment for your {$subscription->plan->name} package. {$reason}",
            'Your profile stays live until '.$subscription->grace_ends_at?->setTimezone(config('therapista.timezone'))->format('j F Y').'. Please pay before then to avoid interruption.',
        ], 'Pay now');
    }

    public function subscriptionEnded(Subscription $subscription): void
    {
        $this->billing($subscription->therapist, 'Your Therapista subscription has ended', [
            'Your profile is no longer listed and new bookings are switched off.',
            'Your profile, enquiries, appointments and history are all kept. Renew at any time to go live again.',
        ], 'Renew subscription');
    }

    public function subscriptionCancelled(Subscription $subscription): void
    {
        $this->billing($subscription->therapist, 'Your subscription will not renew', [
            'Your profile stays live until '.$subscription->current_period_end?->setTimezone(config('therapista.timezone'))->format('j F Y').'. No further payments will be taken.',
        ], 'View subscription');
    }

    public function renewalReminder(Subscription $subscription, int $amountCents, bool $isTrial): void
    {
        $date = $subscription->current_period_end?->setTimezone(config('therapista.timezone'))->format('j F Y');
        $hasCard = $subscription->gateway_token !== null;

        $this->billing($subscription->therapist, $isTrial ? "Your free trial ends on {$date}" : "Your subscription renews on {$date}", [
            $hasCard ? 'We will charge '.Money::format($amountCents)." to your card on {$date}."
                : 'Add a payment before then to stay listed. The amount is '.Money::format($amountCents).'.',
            'You can change package or cancel at any time in your dashboard.',
        ], $hasCard ? 'View subscription' : 'Pay now');
    }

    // Verification ------------------------------------------------------------------

    public function verificationDecided(Therapist $therapist, VerificationStatus $status, ?string $message): void
    {
        [$subject, $line] = match ($status) {
            VerificationStatus::Verified => ['You are verified on Therapista', 'We checked your registration and qualifications. The Verified by Therapista badge now shows on your profile.'],
            VerificationStatus::InformationRequired => ['We need more information to verify you', 'Please update your verification submission.'],
            VerificationStatus::Rejected => ['Your verification was not approved', 'We could not verify the details you submitted.'],
            VerificationStatus::Suspended => ['Your verification has been suspended', 'The verified badge has been removed from your profile.'],
            VerificationStatus::Expired => ['Your verification has expired', 'Please submit your current registration so that we can verify you again.'],
            default => ['Your verification status changed', "Your status is now: {$status->label()}."],
        };

        $therapist->user->notify(new PlatformNotification('verification', $subject,
            $this->lines([$line, $message ? 'Note from the team: '.RichText::plain($message) : null]),
            'View verification', route('therapist.verification'), $subject, essential: true));
    }

    public function registrationExpiring(ProfessionalRegistration $registration): void
    {
        $date = $registration->expires_on?->format('j F Y');
        $registration->therapist->user->notify(new PlatformNotification('verification', "Your registration expires on {$date}", [
            "Your {$registration->authority->abbreviation} registration on Therapista expires on {$date}.",
            'Update the expiry date and upload your new certificate to keep your verified badge.',
        ], 'Update registration', route('therapist.verification'), "Registration expires {$date}", essential: true));
    }

    // Community ---------------------------------------------------------------------

    public function reviewPublished(TherapistReview $review): void
    {
        $review->therapist->user->notify(new PlatformNotification('reviews', 'You have a new review', [
            "A client left a {$review->rating}-star review. You can respond or dispute it from your dashboard.",
        ], 'Read the review', route('therapist.reviews'), "New {$review->rating}-star review"));
    }

    // Articles in the Knowledge Hub ----------------------------------------------------

    public function articleSubmitted(Article $article, bool $again): void
    {
        $title = $this->titleOf($article);
        $author = $article->therapist->display_name;
        $isUpdate = $article->pending !== null;
        $this->toAuthor($article, 'We received your article', ["Thank you for sending \"{$title}\". An editor will read it and you will hear from us either way.", $isUpdate ? 'The published version stays online in the meantime.' : null], "Submitted: {$title}");
        $this->toEditors($again ? 'Article resubmitted' : ($isUpdate ? 'Changes to an article submitted' : 'Article submitted'), "\"{$title}\" by {$author} is waiting for a review.", $article);
    }

    public function articleInReview(Article $article): void
    {
        $title = $this->titleOf($article);
        $this->toAuthor($article, 'Your article is being reviewed', ["An editor has started to read \"{$title}\"."], "In review: {$title}");
    }

    public function articleNeedsChanges(Article $article, string $comments): void
    {
        $title = $this->titleOf($article);
        $this->toAuthor($article, 'Your article needs changes', ["Please look at \"{$title}\" again and send it back when you are ready.", 'From the editor: '.RichText::plain($comments)], "Changes requested: {$title}");
    }

    public function articleApproved(Article $article, ?string $comments, bool $isUpdate): void
    {
        $title = $this->titleOf($article);
        $this->toAuthor($article, $isUpdate ? 'Your changes are online' : 'Your article is approved', [
            $isUpdate ? "Your changes to \"{$title}\" were approved and readers see them now." : "\"{$title}\" was approved. We will tell you when it is published.",
            $comments ? 'From the editor: '.RichText::plain($comments) : null,
        ], $isUpdate ? "Changes online: {$title}" : "Approved: {$title}");
    }

    public function articleRejected(Article $article, string $comments, bool $isUpdate): void
    {
        $title = $this->titleOf($article);
        $this->toAuthor($article, $isUpdate ? 'Your changes were not approved' : 'Your article was not accepted', [
            $isUpdate ? "\"{$title}\" stays online as it was." : "We will not publish \"{$title}\".", 'From the editor: '.RichText::plain($comments),
        ], ($isUpdate ? 'Changes not approved: ' : 'Not accepted: ').$title);
    }

    public function articleCommented(Article $article, string $comments): void
    {
        $title = $this->titleOf($article);
        $this->toAuthor($article, 'An editor commented on your article', ["About \"{$title}\":", RichText::plain($comments)], "New comment: {$title}");
    }

    public function articlePublished(Article $article): void
    {
        $this->toAuthor($article, 'Your article is published', ["\"{$article->title}\" is now in the Therapista Knowledge Hub.", 'Share the link with clients and colleagues. Your dashboard shows how it is read.'], "Published: {$article->title}", 'Read the article', $article->url());
    }

    public function articleScheduled(Article $article): void
    {
        $when = $article->scheduled_at?->setTimezone(config('therapista.timezone'))->format('l j F Y, H:i');
        $this->toAuthor($article, 'Your article has a publication date', ["\"{$article->title}\" will be published on {$when}, South African time."], "Scheduled for {$when}: {$article->title}");
    }

    public function articleUnpublished(Article $article, string $reason): void
    {
        $this->toAuthor($article, 'Your article is offline', ["\"{$article->title}\" is no longer in the Knowledge Hub.", 'Reason: '.RichText::plain($reason)], "Offline: {$article->title}");
    }

    public function articleReported(ArticleReport $report): void
    {
        $isUrgent = $report->reason->isUrgent();
        $this->toEditors($isUrgent ? 'Urgent: article reported' : 'Article reported', "\"{$report->article->title}\" was reported. Reason: {$report->reason->label()}.".($isUrgent ? ' Please look at it today.' : ''), $report->article, essential: $isUrgent);
    }

    public function waitingListJoined(WaitingListEntry $entry): void
    {
        $entry->therapist->user->notify(new PlatformNotification('waiting_list', 'Someone joined your waiting list', [
            "{$entry->name} would like to know when you have availability.",
        ], 'View waiting list', route('therapist.waiting-list'), "{$entry->name} joined your waiting list"));
    }

    public function waitingListAvailable(WaitingListEntry $entry): void
    {
        $this->guest($entry->email, 'waiting_list', "{$entry->therapist->display_name} has availability", [
            'You asked us to let you know when this practitioner has space. Times can fill quickly, and this message does not reserve one.',
        ], 'See available times', (string) $entry->therapist->profileUrl());
    }

    public function newsletterConfirmation(NewsletterSubscriber $subscriber): void
    {
        $this->guest($subscriber->email, 'newsletter', 'Please confirm your subscription', [
            'Confirm that you would like occasional mental health and wellness updates from Therapista. If this was not you, ignore this email.',
        ], 'Confirm subscription', URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), ['subscriber' => $subscriber->id]));
    }

    public function dataRequestReceived(DataSubjectRequest $request): void
    {
        $this->guest($request->email, 'privacy', "We received your privacy request {$request->reference}", [
            'We will respond by '.$request->due_on->format('j F Y').'. We may contact you first to confirm your identity.',
        ]);
        $this->operations('New privacy request', "Request {$request->reference} ({$request->type}) is due by {$request->due_on->format('j F Y')}.", $this->settings->string('privacy.officer_email'));
    }

    public function operations(string $subject, string $message, ?string $email = null): void
    {
        $address = $email ?: (config('therapista.ops_email') ?: $this->settings->string('contact.email'));

        if (filled($address)) {
            $this->guest($address, 'operations', "[Therapista] {$subject}", [$message]);
        }
    }

    // Helpers -------------------------------------------------------------------------

    /** @param list<string|null> $lines */
    private function toAuthor(Article $article, string $subject, array $lines, string $dashboard, string $action = 'Open the article', ?string $url = null): void
    {
        $article->therapist->user->notify(new PlatformNotification('articles', $subject, $this->lines($lines), $action, $url ?? route('therapist.articles.edit', $article), $dashboard));
    }

    /** Everyone who may publish, except the author. */
    private function toEditors(string $subject, string $line, Article $article, bool $essential = false): void
    {
        $editors = User::permission(Permission::ManageContent->value)->where('status', 'active')->whereKeyNot($article->therapist->user_id)->get();
        Notification::send($editors, new PlatformNotification('articles', $subject, [$line], 'Open the article', route('admin.articles.show', $article), "{$subject}: {$this->titleOf($article)}", essential: $essential));
    }

    private function titleOf(Article $article): string
    {
        return (string) ($article->pending['title'] ?? $article->name());
    }

    /** @param list<string> $lines */
    private function guest(string $email, string $topic, string $subject, array $lines, ?string $action = null, ?string $url = null): void
    {
        Notification::route('mail', $email)->notify(new PlatformNotification($topic, $subject, $lines, $action, $url));
    }

    /** @param list<string> $lines */
    private function billing(Therapist $therapist, string $subject, array $lines, string $action): void
    {
        $therapist->user->notify(new PlatformNotification('billing', $subject, $lines, $action, route('therapist.subscription'), $subject, essential: true));
    }

    /**
     * Leaves out the lines that do not apply.
     *
     * @param  list<string|null>  $lines
     * @return list<string>
     */
    private function lines(array $lines): array
    {
        return array_values(array_filter($lines));
    }

    /** @param list<string> $lines */
    private function toTherapist(Booking $booking, string $subject, array $lines, ?string $dashboard, string $topic = 'bookings'): void
    {
        $booking->therapist->user->notify(new PlatformNotification($topic, $subject, $lines, 'Open appointment', route('therapist.bookings.show', $booking), $dashboard));
    }

    /** @param list<string> $lines */
    private function toClient(Booking $booking, string $subject, array $lines, ?string $sms = null, string $topic = 'bookings'): void
    {
        $notification = new PlatformNotification(
            $topic, $subject, $lines, 'Manage your booking', $booking->manageUrl(),
            $booking->user === null ? null : $subject,
            $this->entitlements->allows($booking->therapist, Feature::Reminders) ? $sms : null,
        );

        // A guest booked with an email address, a client with an account.
        $booking->user === null
            ? Notification::route('mail', $booking->email)->notify($notification)
            : $booking->user->notify($notification);
    }

    private function when(Booking $booking): string
    {
        return $booking->localStart()->format('D j M Y, H:i');
    }

    /** @return list<string> */
    private function details(Booking $booking, bool $forClient = false): array
    {
        $lines = [
            "Service: {$booking->service_name} ({$booking->duration_minutes} minutes)",
            "When: {$this->when($booking)} (South African time)",
            'Consultation: '.$booking->mode->label().($booking->online_channel ? ", {$booking->online_channel->label()}" : ''),
        ];

        if ($booking->mode === ConsultationMode::InPerson && $booking->location !== null) {
            // A private address is only given once the appointment is agreed.
            $lines[] = 'Where: '.($booking->status->isAgreed() || ! $booking->location->hide_address
                ? "{$booking->location->name}, {$booking->location->fullAddress()}"
                : "{$booking->location->areaLabel()} (full address sent on confirmation)");
        }

        $instructions = $booking->therapist->bookingSettings?->online_instructions;

        if ($forClient && $booking->mode === ConsultationMode::Online && $booking->status->isAgreed() && $instructions) {
            $lines[] = 'How to join: '.Str::squish(RichText::plain($instructions));
        }

        $lines[] = "Reference: {$booking->reference}";

        return $lines;
    }

    private function crisisLine(): string
    {
        return "Therapista is not an emergency service. If you are in crisis, call the Suicide Crisis Helpline on {$this->settings->string('crisis.suicide_line')} at any time.";
    }
}
