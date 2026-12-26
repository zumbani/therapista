<?php

namespace Tests\Feature;

use App\Enums\EnquiryStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\ConsentRecord;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Models\User;
use App\Notifications\PlatformNotification;
use App\Services\Impersonation;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\BuildsForms;
use Tests\TestCase;

/** Staff adding, changing and deleting therapists, and signing in as one. */
class ManageTherapistsTest extends TestCase
{
    use BuildsForms;

    private User $admin;

    private Therapist $therapist;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo($this->openDay('08:00')->subDays(7));
        $this->admin = User::factory()->staff()->create();
        $this->therapist = Therapist::factory()->listed()->create();
    }

    public function test_an_administrator_adds_a_therapist_who_sets_their_own_password(): void
    {
        $this->actingAs($this->admin)->post('/admin/therapists', ['first_name' => 'Lindiwe', 'last_name' => 'Khumalo', 'email' => 'Lindiwe@Example.com', 'phone' => '082 555 0199'])->assertSessionHasNoErrors();
        $user = User::where('email', 'lindiwe@example.com')->firstOrFail();

        $this->assertNotNull($user->therapist);
        $this->assertTrue($user->hasRole(Role::Therapist->value));
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, PlatformNotification::class, fn (PlatformNotification $mail) => str_contains((string) $mail->actionUrl, '/reset-password/'));

        auth()->logout();
        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->assertSame(['privacy', 'terms'], ConsentRecord::where('user_id', $user->id)->pluck('purpose')->sort()->values()->all());
    }

    public function test_a_changed_login_address_must_be_confirmed_and_the_old_one_is_told(): void
    {
        $old = $this->therapist->user->email;
        $data = ['first_name' => 'New', 'last_name' => 'Name', 'phone' => '0825550100'];
        $url = "/admin/therapists/{$this->therapist->id}/account";

        $this->actingAs($this->admin)->put($url, [...$data, 'email' => $old])->assertSessionHasNoErrors();
        $this->assertTrue($this->therapist->user->refresh()->hasVerifiedEmail());

        $this->put($url, [...$data, 'email' => $this->admin->email])->assertSessionHasErrors('email');
        $this->put($url, [...$data, 'email' => 'new@example.com'])->assertSessionHasNoErrors();
        $user = $this->therapist->user->refresh();
        $this->assertSame('new@example.com', $user->email);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentOnDemand(PlatformNotification::class, fn ($mail, $channels, $to) => $to->routes['mail'] === $old);
    }

    public function test_deleting_waits_until_appointments_are_cancelled(): void
    {
        $url = "/admin/therapists/{$this->therapist->id}";
        $booking = $this->booking();

        $this->actingAs($this->admin)->delete($url, ['reason' => 'Asked us to'])->assertSessionHasErrors('delete');
        $booking->update(['status' => 'cancelled_by_therapist']);
        $this->delete($url)->assertSessionHasErrors('reason');
        $this->delete($url, ['reason' => 'Asked us to'])->assertRedirect('/admin/therapists');
        $this->assertSoftDeleted($this->therapist);
        $this->assertSoftDeleted($this->therapist->user);
    }

    public function test_only_administrators_manage_and_sign_in_as_therapists(): void
    {
        foreach ([Role::SupportAdministrator, Role::VerificationAdministrator] as $role) {
            $this->actingAs(User::factory()->staff($role)->create());
            $this->post('/admin/therapists', [])->assertForbidden();
            $this->put("/admin/therapists/{$this->therapist->id}/account", [])->assertForbidden();
            $this->delete("/admin/therapists/{$this->therapist->id}", ['reason' => 'x'])->assertForbidden();
            $this->signIn()->assertForbidden();
        }
    }

    public function test_an_administrator_works_as_the_therapist_and_returns(): void
    {
        $this->actingAs($this->admin)->post("/admin/therapists/{$this->therapist->id}/impersonate")->assertSessionHasErrors('reason');
        $this->signIn()->assertRedirect('/practice');
        $this->get('/practice')->assertOk()->assertInertia(fn ($page) => $page->where('name', $this->therapist->display_name)
            ->where('auth.area', 'therapist')->where('auth.user.id', $this->therapist->user_id)->where('auth.impersonating.id', $this->therapist->id));

        $this->put('/practice/setup/experience', ['years_experience' => 12])->assertSessionHasNoErrors();
        $this->assertSame(12, $this->therapist->refresh()->years_experience);

        // The administration area is closed until they return, and the session stays theirs.
        $this->get('/admin')->assertForbidden();
        $this->assertSame($this->admin->id, auth()->id());

        $this->post('/impersonation/stop')->assertRedirect("/admin/therapists/{$this->therapist->id}");
        $this->get('/admin')->assertOk()->assertInertia(fn ($page) => $page->where('auth.impersonating', null));
        $this->get('/practice')->assertForbidden();

        $log = AuditLog::where('action', 'impersonation.changed')->sole();
        $this->assertSame([$this->therapist->user_id, $this->admin->id], [$log->user_id, $log->impersonator_id]);
        $this->assertSame('Helping with the profile', AuditLog::where('action', 'impersonation.started')->sole()->summary);
        $this->assertSame($this->admin->id, AuditLog::where('action', 'impersonation.ended')->sole()->user_id);
        $this->get('/admin/audit?q='.urlencode($this->admin->first_name))->assertOk()
            ->assertInertia(fn ($page) => $page->where('logs.data', fn ($rows) => collect($rows)->contains('who', $log->who())));
        $this->get("/admin/therapists/{$this->therapist->id}")->assertOk();
    }

    public function test_client_messages_stay_hidden_and_enquiries_untouched(): void
    {
        $enquiry = $this->enquiry();
        $enquiry->notes()->create(['body' => 'Secret note', 'user_id' => $this->therapist->user_id]);
        $booking = $this->booking();
        $this->actingAs($this->admin);
        $this->signIn();

        $this->get("/practice/enquiries/{$enquiry->uuid}")->assertOk()->assertDontSee('Secret')->assertInertia(fn ($page) => $page->where('enquiry.message', null)->where('enquiry.notes', []));
        $this->get("/practice/bookings/{$booking->reference}")->assertOk()->assertDontSee('Secret')->assertInertia(fn ($page) => $page->where('booking.message', null)->where('booking.hidden', true));
        $this->assertSame(EnquiryStatus::New, $enquiry->refresh()->status);
        $this->assertSame(2, AuditLog::where('action', 'impersonation.viewed')->where('impersonator_id', $this->admin->id)->count());

        $this->post("/practice/enquiries/{$enquiry->uuid}/notes", ['body' => 'Mine'])->assertSessionHasErrors('form');
        $this->patch("/practice/enquiries/{$enquiry->uuid}", ['status' => 'archived'])->assertSessionHasErrors('form');
        $this->assertSame(1, $enquiry->notes()->count());

        $this->post('/impersonation/stop');
        $this->actingAs($this->therapist->user)->get("/practice/enquiries/{$enquiry->uuid}")->assertSee('Secret message');
        $this->assertSame(EnquiryStatus::Read, $enquiry->refresh()->status);
    }

    public function test_the_therapists_login_money_and_other_areas_are_closed(): void
    {
        $this->actingAs($this->admin);
        $this->signIn();

        foreach (['/settings/profile', '/settings/security', '/settings/my-information', '/settings/notifications', '/account', '/admin/therapists', '/user/confirm-password', '/user/two-factor-recovery-codes', '/practice/google/callback'] as $page) {
            $this->assertContains($this->get($page)->getStatusCode(), [403, 404], $page);
        }

        $password = $this->therapist->user->password;
        $this->put('/settings/password', ['current_password' => 'password', 'password' => 'another good one', 'password_confirmation' => 'another good one'])->assertSessionHasErrors('form');
        $this->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('form');
        $this->post('/user/two-factor-authentication')->assertSessionHasErrors('form');
        $this->post('/practice/subscription/cancel')->assertSessionHasErrors('form');
        $this->post('/practice/calendar/google')->assertSessionHasErrors('form');
        $this->post('/notifications/read')->assertSessionHasErrors('form');
        $this->assertSame($password, $this->therapist->user->refresh()->password);
        $this->assertNotSoftDeleted($this->therapist->user);

        foreach (['/', '/notifications', '/practice/subscription', '/practice/calendar', '/practice/setup/profile', '/practice/verification', '/practice/articles'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_it_ends_by_itself(): void
    {
        $this->actingAs($this->admin);
        $this->signIn();
        $this->travel(Impersonation::MINUTES + 1)->minutes();
        $this->get('/practice')->assertRedirect('/dashboard');
        $this->get('/admin')->assertOk();

        $this->signIn();
        $this->therapist->user->forceFill(['status' => 'suspended'])->save();
        $this->put('/practice/setup/experience', ['years_experience' => 40])->assertRedirect('/dashboard');
        $this->assertNotSame(40, $this->therapist->refresh()->years_experience);
        $this->signIn()->assertSessionHasErrors('reason');
        $this->therapist->user->forceFill(['status' => 'active'])->save();

        // Rights are checked on every request.
        $this->signIn()->assertSessionHasNoErrors();
        $this->admin->syncRoles([Role::SupportAdministrator->value]);
        $this->get('/practice')->assertRedirect('/dashboard');
        $this->get('/practice')->assertForbidden();
    }

    public function test_logging_out_ends_the_administrators_login_and_leaves_the_therapists_alone(): void
    {
        $token = $this->therapist->user->remember_token;
        $this->actingAs($this->admin);
        $this->signIn();
        $this->post('/logout');
        $this->assertGuest();
        $this->assertSame($token, $this->therapist->user->refresh()->remember_token);
        $this->assertNull($this->therapist->user->last_login_at);
        $this->get('/practice')->assertRedirect('/login');
    }

    public function test_a_profile_can_be_prepared_before_the_address_is_confirmed(): void
    {
        $this->therapist->user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->therapist->user)->get('/practice')->assertRedirect();
        $this->actingAs($this->admin);
        $this->signIn();
        $this->get('/practice')->assertOk();
        $this->assertNull($this->therapist->user->refresh()->email_verified_at);
    }

    private function booking(): Booking
    {
        $this->post("/therapists/{$this->therapist->slug}/book", $this->bookingInput($this->therapist, ['message' => 'Secret message']))->assertSessionHasNoErrors();

        return $this->therapist->bookings()->firstOrFail();
    }

    private function enquiry(): Enquiry
    {
        return $this->therapist->enquiries()->create([
            'uuid' => (string) Str::uuid(), 'name' => 'Lerato', 'email' => 'lerato@example.com', 'contact_method' => 'email',
            'message' => 'Secret message', 'status' => EnquiryStatus::New, 'fingerprint' => Str::random(64), 'consented_at' => now(),
        ]);
    }

    /** @return TestResponse<Response> */
    private function signIn(): TestResponse
    {
        return $this->post("/admin/therapists/{$this->therapist->id}/impersonate", ['reason' => 'Helping with the profile']);
    }
}
