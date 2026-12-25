<?php

namespace Tests\Feature;

use App\Enums\VerificationStatus;
use App\Models\City;
use App\Models\Discipline;
use App\Models\Enquiry;
use App\Models\MedicalScheme;
use App\Models\SubscriptionPlan;
use App\Models\Therapist;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsForms;
use Tests\TestCase;

/** From an empty form to a live profile, through the same requests the browser sends. */
class OnboardingTest extends TestCase
{
    use BuildsForms;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('private');
    }

    public function test_a_practitioner_signs_up_is_verified_and_goes_live(): void
    {
        $this->post('/register', [
            'account_type' => 'therapist', 'first_name' => 'Nomsa', 'last_name' => 'Dube', 'email' => 'nomsa@example.com', 'phone' => '082 555 0101',
            'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery', 'terms' => true, 'privacy' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', 'nomsa@example.com')->firstOrFail();
        $this->assertDatabaseCount('consent_records', 2);
        $this->get('/practice')->assertRedirect('/email/verify');
        $user->markEmailAsVerified();
        $this->actingAs($user);
        $therapist = $user->therapist()->firstOrFail();

        $profession = Discipline::where('slug', 'clinical-psychologists')->with('authorities')->firstOrFail();
        $council = $profession->authorities->firstOrFail();
        $ok = fn ($response) => $response->assertSessionHasNoErrors()->assertRedirect();

        $ok($this->put('/practice/setup/classification', ['disciplines' => [$profession->id], 'primary' => $profession->id]));
        $ok($this->post('/practice/setup/registrations', ['professional_authority_id' => $council->id, 'discipline_id' => $profession->id, 'registration_number' => 'PS 0099999']));
        $ok($this->post('/practice/setup/qualifications', ['type' => 'highest', 'name' => 'MA Clinical Psychology', 'institution' => 'Example University', 'year' => 2015]));
        $ok($this->put('/practice/setup/specialisations', ['categories' => ['anxiety-panic', 'trauma'], 'primary' => ['trauma']]));

        $city = City::where('slug', 'cape-town')->firstOrFail();
        $ok($this->post('/practice/setup/locations', ['name' => 'Rooms', 'premises_type' => 'private_practice', 'province_id' => $city->province_id, 'city_id' => $city->id, 'street_address' => '1 Example Street', 'is_primary' => true, 'is_active' => true]));
        $location = $therapist->locations()->firstOrFail();
        $ok($this->post('/practice/setup/services', [
            'name' => 'Individual session', 'accepts_medical_aid' => true, 'is_active' => true, 'is_bookable' => true, 'accepts_new_clients' => true,
            'online' => ['fee' => 900, 'duration_minutes' => 50, 'video' => true], 'in_person' => ['fee' => 1000, 'duration_minutes' => 60, 'locations' => [$location->id]],
        ]));
        $scheme = MedicalScheme::where('slug', 'discovery-health')->with('plans')->firstOrFail();
        $ok($this->put('/practice/setup/medical-aid', ['acceptance' => 'yes', 'schemes' => [['medical_scheme_id' => $scheme->id, 'plan_scope' => 'selected', 'plans' => [$scheme->plans->firstOrFail()->id]]]]));
        $ok($this->put('/practice/setup/profile', ['display_name' => 'Nomsa Dube', 'professional_title' => 'Clinical Psychologist', 'short_intro' => 'Therapy for adults.', 'biography' => 'I work with adults.', 'client_status' => 'accepting', 'languages' => [], 'populations' => [], 'social_links' => []]));
        $ok($this->post('/practice/setup/submit'));

        $basic = SubscriptionPlan::where('key', 'basic')->firstOrFail();
        app(SubscriptionService::class)->grant($therapist->refresh(), $basic, 30, 'Test');
        $this->assertFalse($therapist->refresh()->is_listed, 'Nobody is listed before a person has checked them.');

        $pdf = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test\n");
        $ok($this->post('/practice/verification/documents', ['type' => 'registration_certificate', 'file' => $pdf('council.pdf')]));
        $ok($this->post('/practice/verification/documents', ['type' => 'qualification_certificate', 'file' => $pdf('degree.pdf')]));
        $ok($this->post('/practice/verification/submit'));
        $case = $therapist->verifications()->latest('id')->firstOrFail();

        $decision = ['decision' => 'verified', 'register_checked' => true, 'qualification_checked' => true, 'title_checked' => false];
        $this->actingAs($user)->post("/admin/verifications/{$case->id}/decide", $decision)->assertForbidden();
        $this->actingAs(User::factory()->staff()->create())->post("/admin/verifications/{$case->id}/decide", $decision)->assertSessionHasErrors('decision');
        $ok($this->post("/admin/verifications/{$case->id}/decide", [...$decision, 'title_checked' => true]));

        $therapist->refresh();
        $this->assertSame(VerificationStatus::Verified, $therapist->verification_status);
        $this->assertTrue($therapist->is_listed);
        $this->get("/therapists/{$therapist->slug}")->assertOk();
    }

    public function test_a_plan_must_belong_to_its_scheme(): void
    {
        $therapist = Therapist::factory()->complete()->create();
        $scheme = MedicalScheme::where('slug', 'discovery-health')->firstOrFail();
        $foreign = MedicalScheme::where('slug', 'bonitas')->firstOrFail()->plans()->firstOrFail();

        $this->actingAs($therapist->user)->put('/practice/setup/medical-aid', ['acceptance' => 'yes', 'schemes' => [['medical_scheme_id' => $scheme->id, 'plan_scope' => 'selected', 'plans' => [$foreign->id]]]])
            ->assertSessionHasErrors('schemes.0.plans');
    }

    public function test_a_protected_title_needs_the_matching_profession(): void
    {
        $coach = Therapist::factory()->complete('life-coaches')->create();
        $input = ['display_name' => 'A Coach', 'client_status' => 'accepting', 'languages' => [], 'populations' => [], 'social_links' => []];

        $this->actingAs($coach->user)->put('/practice/setup/profile', [...$input, 'professional_title' => 'Psychologist'])->assertSessionHasErrors('professional_title');
        $this->put('/practice/setup/profile', [...$input, 'professional_title' => 'Career coach'])->assertSessionHasNoErrors();
    }

    public function test_a_changed_registration_sends_a_verified_profile_back_for_checking(): void
    {
        $therapist = Therapist::factory()->listed()->create();
        $registration = $therapist->registrations()->firstOrFail();

        $this->actingAs($therapist->user)->post("/practice/setup/registrations/{$registration->id}", [
            'professional_authority_id' => $registration->professional_authority_id, 'discipline_id' => $registration->discipline_id, 'registration_number' => 'PS 1111111',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($therapist->refresh()->isVerified());
        $this->assertFalse($therapist->is_listed);
    }

    public function test_an_enquiry_reaches_the_practitioner_and_robots_do_not(): void
    {
        $therapist = Therapist::factory()->listed('basic')->create();
        $input = ['name' => 'Karabo', 'email' => 'karabo@example.com', 'contact_method' => 'email', 'message' => 'I would like to know about your fees.', 'consent' => true];

        $this->post("/therapists/{$therapist->slug}/enquiries", $input)->assertSessionHasErrors('form');
        $this->post("/therapists/{$therapist->slug}/enquiries", [...$this->human($input), 'company_website' => 'https://spam.example'])->assertSessionHasErrors('form');
        $this->post("/therapists/{$therapist->slug}/enquiries", $this->human([...$input, 'consent' => false]))->assertSessionHasErrors('consent');
        $this->assertSame(0, Enquiry::count());

        $this->post("/therapists/{$therapist->slug}/enquiries", $this->human($input))->assertSessionHasNoErrors();
        $enquiry = Enquiry::firstOrFail();
        $this->actingAs($therapist->user)->get("/practice/enquiries/{$enquiry->getRouteKey()}")->assertOk();
        $this->actingAs(Therapist::factory()->listed()->create()->user)->get("/practice/enquiries/{$enquiry->getRouteKey()}")->assertForbidden();
    }
}
