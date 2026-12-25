<?php

namespace Tests\Feature;

use App\Enums\AccountType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\DataSubjectRequest;
use App\Models\Therapist;
use App\Models\User;
use App\Services\DocumentVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsForms;
use Tests\TestCase;

class SecurityRulesTest extends TestCase
{
    use BuildsForms;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_every_admin_page_refuses_everyone_else(): void
    {
        $client = User::factory()->create();
        $therapist = Therapist::factory()->listed()->create()->user;
        $urls = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'admin'))
            ->map(fn (RouteDefinition $route) => [$route->methods()[0], '/'.preg_replace('/\{resource\??\}/', 'categories', (string) preg_replace('/\{(?!resource)[^}]+\}/', '1', $route->uri()))]);

        $this->assertGreaterThan(35, $urls->count());

        foreach ($urls as [$method, $url]) {
            auth()->logout();
            $this->call($method, $url)->assertRedirect('/login');

            foreach ([$client, $therapist] as $user) {
                $status = $this->actingAs($user)->call($method, $url)->getStatusCode();
                $this->assertContains($status, [403, 404], "{$method} {$url} answered {$status}.");
            }
        }
    }

    public function test_staff_roles_only_reach_their_own_work(): void
    {
        $this->actingAs(User::factory()->staff(Role::VerificationAdministrator)->create())->get('/admin/verifications')->assertOk();
        $this->get('/admin/payments')->assertForbidden();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/data/categories')->assertForbidden();
        $this->post('/admin/staff', ['email' => 'x@example.com'])->assertForbidden();
    }

    public function test_staff_must_set_up_two_factor_login(): void
    {
        $admin = User::factory()->create(['account_type' => AccountType::Staff]);
        $admin->assignRole(Role::Administrator->value);

        $this->actingAs($admin)->get('/admin')->assertRedirect('/settings/security');
    }

    public function test_nobody_can_register_as_staff(): void
    {
        $this->post('/register', ['account_type' => 'staff', 'first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.com', 'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery', 'terms' => true, 'privacy' => true])
            ->assertSessionHasErrors('account_type');
        $this->assertFalse(User::withTrashed()->where('email', 'a@example.com')->exists());
    }

    public function test_verification_documents_are_private_and_every_view_is_recorded(): void
    {
        Storage::fake('local');
        Storage::fake('private');
        $therapist = Therapist::factory()->listed()->create();
        $document = app(DocumentVault::class)->store($therapist, UploadedFile::fake()->createWithContent('id.pdf', "%PDF-1.4\n"), 'registration_certificate');

        $this->get("/documents/{$document->uuid}")->assertRedirect('/login');
        $this->actingAs(Therapist::factory()->listed()->create()->user)->get("/documents/{$document->uuid}")->assertForbidden();
        $this->actingAs($therapist->user)->get("/documents/{$document->uuid}")->assertOk();
        $this->actingAs(User::factory()->staff()->create())->get("/documents/{$document->uuid}")->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'like', 'document.%view%')->count());

        // A real file, because the fake kind reports its type from the name alone.
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, '<?php echo 1;');
        $this->actingAs($therapist->user)->post('/practice/verification/documents', ['type' => 'registration_certificate', 'file' => new UploadedFile($path, 'shell.pdf', test: true)])
            ->assertSessionHasErrors('file');
    }

    public function test_a_practitioner_cannot_change_someone_elses_records(): void
    {
        $owner = Therapist::factory()->listed()->create();
        $service = $owner->services()->firstOrFail();
        $location = $owner->locations()->firstOrFail();

        $this->actingAs(Therapist::factory()->listed()->create()->user);
        $this->delete("/practice/setup/services/{$service->id}")->assertNotFound();
        $this->delete("/practice/setup/locations/{$location->id}")->assertNotFound();
        $this->post('/practice/setup/services', ['name' => 'Borrowed rooms', 'in_person' => ['fee' => 1, 'duration_minutes' => 60, 'locations' => [$location->id]]])->assertSessionHasErrors('in_person.locations.0');
        $this->assertNotNull($service->fresh());
    }

    public function test_responses_carry_security_headers(): void
    {
        $response = $this->get('/')->assertOk();

        foreach (['X-Content-Type-Options', 'Referrer-Policy', 'Content-Security-Policy'] as $header) {
            $this->assertNotNull($response->headers->get($header), $header);
        }
    }

    public function test_written_content_cannot_run_scripts(): void
    {
        $therapist = Therapist::factory()->listed()->create(['biography' => '<script>alert(1)</script>']);

        $this->get("/therapists/{$therapist->slug}")->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_erasing_an_account_removes_the_person_and_keeps_the_tax_records(): void
    {
        $this->travelTo($this->openDay('08:00')->subDays(7));
        $therapist = Therapist::factory()->listed()->create();
        $client = User::factory()->create(['email' => 'lerato@example.com']);
        $this->actingAs($client)->post("/therapists/{$therapist->slug}/book", $this->bookingInput($therapist, ['message' => 'Something private']))->assertSessionHasNoErrors();
        $this->post('/privacy-requests', $this->human(['name' => 'Lerato', 'email' => 'lerato@example.com', 'type' => 'deletion']))->assertSessionHasNoErrors();
        $request = DataSubjectRequest::firstOrFail();

        $this->actingAs(User::factory()->staff()->create());
        $this->get("/admin/privacy/{$request->id}/export")->assertOk();
        $this->post("/admin/privacy/{$request->id}", ['status' => 'completed', 'outcome' => 'Erased', 'erase' => true, 'confirm' => 'wrong'])->assertSessionHasErrors('confirm');
        $this->post("/admin/privacy/{$request->id}", ['status' => 'completed', 'outcome' => 'Erased', 'erase' => true, 'confirm' => $request->reference])->assertSessionHasNoErrors();

        $this->assertFalse(User::withTrashed()->where('email', 'lerato@example.com')->exists());
        $booking = Booking::firstOrFail();
        $this->assertNull($booking->message);
        $this->assertNotSame('lerato@example.com', $booking->email);
    }
}
