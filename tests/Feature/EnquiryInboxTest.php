<?php

namespace Tests\Feature;

use App\Enums\EnquiryStatus;
use App\Models\Enquiry;
use App\Models\EnquiryMessage;
use App\Models\Therapist;
use App\Models\User;
use App\Notifications\EnquiryReply;
use App\Services\PrivacyService;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\Support\BuildsForms;
use Tests\TestCase;

class EnquiryInboxTest extends TestCase
{
    use BuildsForms;

    private Therapist $therapist;

    private User $client;

    /** @var list<Email> */
    private array $emails = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->therapist = Therapist::factory()->listed()->create();
        $this->client = User::factory()->create(['email' => 'lerato@example.com']);
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            $this->emails[] = $event->message;
        });
    }

    private function enquire(?User $as = null, string $message = 'Do you have a time on Fridays?'): Enquiry
    {
        $as === null ? $this->app['auth']->logout() : $this->actingAs($as);
        $this->post("/therapists/{$this->therapist->slug}/enquiries", $this->human([
            'name' => 'Lerato', 'email' => 'lerato@example.com', 'contact_method' => 'email', 'message' => $message, 'consent' => true,
        ]))->assertSessionHasNoErrors();

        return Enquiry::latest('id')->firstOrFail();
    }

    private function folder(string $url): Assert
    {
        $page = null;
        $this->get($url)->assertOk()->assertInertia(function (Assert $inertia) use (&$page): void {
            $page = $inertia;
        });

        return $page;
    }

    public function test_messages_are_unread_until_opened_and_can_be_marked_again(): void
    {
        $enquiry = $this->enquire($this->client);
        $url = "/practice/enquiries/{$enquiry->uuid}";
        $this->actingAs($this->therapist->user);

        $this->folder('/practice/enquiries')->where('enquiries.data.0.is_unread', true)->where('enquiries.data.0.preview', 'Do you have a time on Fridays?')->where('waiting.0.count', 1);
        $this->get($url)->assertOk();
        $this->folder('/practice/enquiries')->where('enquiries.data.0.is_unread', false)->where('waiting.0.count', 0);

        // From the message itself, the list opens. Going back to the message would mark it as read again.
        $this->from($url)->patch($url, ['unread' => true])->assertRedirect('/practice/enquiries');
        $this->folder('/practice/enquiries?status=unread')->has('enquiries.data', 1);
        $this->from('/practice/enquiries?status=unread')->patch($url, ['unread' => false])->assertRedirect('/practice/enquiries?status=unread');
        $this->folder('/practice/enquiries?status=unread')->has('enquiries.data', 0);
    }

    public function test_a_reply_is_emailed_through_therapista_and_waits_unread_for_the_client(): void
    {
        $enquiry = $this->enquire($this->client);
        $this->emails = [];
        $this->actingAs($this->therapist->user)->post("/practice/enquiries/{$enquiry->uuid}/replies", ['body' => "Yes, **Friday** at 10:00.\n\nIs that fine?"])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->emails);
        $email = $this->emails[0];
        $this->assertSame('lerato@example.com', $email->getTo()[0]->getAddress());
        $this->assertSame("{$this->therapist->display_name} via Therapista", $email->getFrom()[0]->getName());
        $this->assertSame(config('mail.from.address'), $email->getFrom()[0]->getAddress());
        $text = html_entity_decode((string) $email->getTextBody(), ENT_QUOTES);
        $this->assertStringContainsString('Yes, Friday at 10:00.', $text);
        $this->assertStringContainsString("{$this->therapist->display_name} sent you this email through Therapista.", $text);
        // Neither the client's own words nor the therapist's sign-in address belong in it.
        $this->assertStringNotContainsString('time on Fridays', $text);
        $this->assertStringNotContainsString($this->therapist->user->email, $email->toString());

        $this->folder("/practice/enquiries/{$enquiry->uuid}")->where('enquiry.status', 'contacted')->where('enquiry.messages.1.email', 'sent');
        $this->assertStringNotContainsString('Friday', (string) DB::table('enquiry_messages')->value('body'));

        $this->actingAs($this->client);
        $this->folder('/account/enquiries')->where('enquiries.data.0.is_unread', true)->where('counts.unread', 1)->where('waiting.0.count', 1);
        $this->assertSame(1, $this->client->unreadNotifications()->count());
        $this->folder("/account/enquiries/{$enquiry->uuid}")->has('enquiry.messages', 2)->where('waiting.0.count', 0);
        $this->patch("/account/enquiries/{$enquiry->uuid}", ['unread' => true]);
        $this->folder('/account/enquiries?show=unread')->has('enquiries.data', 1);
    }

    public function test_a_client_answer_brings_an_archived_enquiry_back(): void
    {
        $enquiry = $this->enquire($this->client);
        $this->actingAs($this->therapist->user)->patch("/practice/enquiries/{$enquiry->uuid}", ['status' => 'archived'])->assertSessionHasNoErrors();
        $this->emails = [];
        $this->actingAs($this->client)->post("/account/enquiries/{$enquiry->uuid}/replies", ['body' => 'My private answer'])->assertSessionHasNoErrors();

        $enquiry->refresh();
        $this->assertTrue($enquiry->therapist_unread);
        $this->assertSame(EnquiryStatus::Read, $enquiry->status);
        $this->assertCount(1, $this->emails);
        $this->assertSame($this->therapist->user->email, $this->emails[0]->getTo()[0]->getAddress());
        $this->assertStringNotContainsString('My private answer', $this->emails[0]->toString());
    }

    public function test_a_client_without_an_account_answers_through_the_link(): void
    {
        $this->client->update(['email' => 'someone.else@example.com']);
        $enquiry = $this->enquire();
        $this->actingAs($this->therapist->user)->post("/practice/enquiries/{$enquiry->uuid}/replies", ['body' => 'Yes, Friday.']);
        $this->app['auth']->logout();
        $link = $enquiry->refresh()->clientUrl();
        $query = parse_url($link, PHP_URL_QUERY);

        $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page->component('marketplace/Enquiry')->has('enquiry.messages', 2));
        $this->post("/enquiries/{$enquiry->uuid}/replies?{$query}", ['body' => 'Thank you'])->assertSessionHasNoErrors();
        $this->assertTrue($enquiry->refresh()->therapist_unread);

        $this->get("/enquiries/{$enquiry->uuid}")->assertForbidden();
        $this->post("/enquiries/{$enquiry->uuid}/replies", ['body' => 'Not me'])->assertForbidden();
        $other = $this->enquire(message: 'Another question from me.');
        $this->get("/enquiries/{$other->uuid}?{$query}")->assertForbidden();
        $this->travel(61)->days();
        $this->get($link)->assertForbidden();
    }

    public function test_only_the_two_people_in_a_conversation_can_open_it(): void
    {
        $enquiry = $this->enquire($this->client);
        $strangers = [User::factory()->create(), Therapist::factory()->listed()->create()->user, User::factory()->staff()->create()];

        foreach ($strangers as $stranger) {
            $this->actingAs($stranger);

            foreach (['practice', 'account'] as $area) {
                $this->assertContains($this->get("/{$area}/enquiries/{$enquiry->uuid}")->status(), [302, 403]);
                $this->assertContains($this->patch("/{$area}/enquiries/{$enquiry->uuid}", ['unread' => false])->status(), [302, 403]);
                $this->assertContains($this->post("/{$area}/enquiries/{$enquiry->uuid}/replies", ['body' => 'Hello'])->status(), [302, 403]);
            }
        }

        $this->assertSame(0, EnquiryMessage::count());
        $this->assertTrue($enquiry->refresh()->therapist_unread);
    }

    public function test_a_guest_enquiry_shows_only_for_a_confirmed_address(): void
    {
        $enquiry = $this->enquire();
        $this->assertNull($enquiry->user_id);
        $this->actingAs($this->client)->get("/account/enquiries/{$enquiry->uuid}")->assertOk();

        $this->client->forceFill(['email_verified_at' => null])->save();
        $this->assertSame(0, Enquiry::forClient($this->client)->count());
    }

    public function test_spam_cannot_be_answered_and_a_failed_email_shows(): void
    {
        $enquiry = $this->enquire($this->client);
        $enquiry->update(['is_spam' => true]);
        $this->actingAs($this->therapist->user)->post("/practice/enquiries/{$enquiry->uuid}/replies", ['body' => 'Hello'])->assertStatus(422);
        $enquiry->update(['is_spam' => false]);

        $message = $enquiry->messages()->create(['is_from_client' => false, 'body' => 'Hello']);
        (new EnquiryReply($message))->failed(new RuntimeException('No answer'));
        $this->folder("/practice/enquiries/{$enquiry->uuid}")->where('enquiry.messages.1.email', 'failed');
    }

    public function test_replies_are_exported_and_erased_with_the_client(): void
    {
        $enquiry = $this->enquire($this->client);
        $this->post("/account/enquiries/{$enquiry->uuid}/replies", ['body' => 'One more thing']);
        $privacy = app(PrivacyService::class);

        $this->assertSame('One more thing', $privacy->export($this->client)['enquiries'][0]['replies'][0]['body']);
        $privacy->erase($this->client);
        $this->assertSame(0, EnquiryMessage::count());
    }
}
