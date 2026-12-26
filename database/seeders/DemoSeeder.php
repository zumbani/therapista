<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\ClientStatus;
use App\Enums\ConsultationMode;
use App\Enums\EnquiryStatus;
use App\Enums\MedicalAidAcceptance;
use App\Enums\OnlineChannel;
use App\Enums\PlanScope;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Models\Booking;
use App\Models\Category;
use App\Models\ClientPopulation;
use App\Models\Enquiry;
use App\Models\FeaturedListing;
use App\Models\Language;
use App\Models\MedicalScheme;
use App\Models\Suburb;
use App\Models\Therapist;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\TherapistListingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

/** Invented people for trying the site out. It refuses to run in production. */
class DemoSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string|null, 4: string, 5: string, 6: int, 7: list<string>, 8: list<string>, 9: array<string, list<string>|string>, 10: string}> */
    private const PEOPLE = [
        ['Naledi Mokoena', 'clinical-psychologists', 'johannesburg', 'rosebank-johannesburg', 'premium', 'both', 1100, ['Anxiety / Panic', 'Trauma', 'Depression', 'EMDR / EMI', 'CBT'], ['english', 'setswana', 'isizulu'], ['discovery-health' => ['Classic Comprehensive', 'Executive Plan'], 'gems' => 'all'], 'I help adults who are living with anxiety, trauma or long-term stress to feel steadier and more in charge of their days.'],
        ['Pieter van Wyk', 'counselling-psychologists', 'pretoria', 'brooklyn-pretoria', 'premium', 'both', 950, ['Relationship / Couples', 'Divorce', 'Stress / Lifestyle', 'Imago Relationship Therapy'], ['afrikaans', 'english'], ['bonitas' => 'all', 'momentum' => 'ask'], 'I work with couples and individuals who feel stuck, using clear conversation and practical steps between sessions.'],
        ['Ayesha Patel', 'social-workers', 'durban', 'umhlanga', 'premium', 'both', 650, ['Family / Parenting', 'Adolescents / Teens', 'Divorce', 'Children'], ['english', 'gujarati', 'hindi'], ['discovery-health' => 'all', 'bestmed' => 'all'], 'I support families through change, from blended homes to teenage years, with patience and practical guidance.'],
        ['Themba Dlamini', 'registered-counsellors', 'johannesburg', 'orlando-soweto', 'basic', 'in_person', 400, ['Stress / Lifestyle', 'Bereavement / Grief', "Men's Issues", 'Addiction'], ['isizulu', 'english', 'sesotho'], [], 'A relaxed, respectful space in Soweto for men and women dealing with loss, pressure at work or changes at home.'],
        ['Sarah Lewis', 'clinical-psychologists', 'cape-town', 'claremont-cape-town', 'premium', 'both', 1200, ['Eating Disorders', 'Anxiety / Panic', 'DBT', 'Adolescents / Teens'], ['english'], ['discovery-health' => ['Classic Comprehensive', 'Classic Priority'], 'fedhealth' => 'ask'], 'I offer structured, compassionate help for eating difficulties and strong emotions, often alongside your doctor or dietitian.'],
        ['Lindiwe Khumalo', 'educational-psychologists', 'sandton', 'morningside-johannesburg', 'premium', 'both', 1050, ['Assessments', 'ADHD / Learning Difficulties', 'Children', 'Career Counselling'], ['english', 'isizulu'], ['discovery-health' => 'all', 'medihelp' => 'all'], 'Assessments and support for learners, with feedback that parents and schools can use.'],
        ['Johan Botha', 'psychotherapists', 'bloemfontein', 'westdene-bloemfontein', 'basic', 'both', 700, ['Depression', 'Mindfulness', 'Life Stage Changes', 'Retrenchment / Retirement'], ['afrikaans', 'english'], ['medihelp' => 'all'], 'I help people through midlife questions, retrenchment and low mood, at a pace that feels manageable.'],
        ['Zanele Ndlovu', 'occupational-therapists', 'pretoria', 'menlo-park-pretoria', 'premium', 'in_person', 780, ['Occupational Therapy', 'Autism', 'Children', 'ADHD / Learning Difficulties'], ['english', 'isizulu', 'sepedi'], ['gems' => 'all', 'bonitas' => 'all'], 'Play-based sessions that build attention, movement and everyday confidence in young children.'],
        ['Michael Adams', 'registered-counsellors', 'cape-town', 'observatory-cape-town', 'premium', 'both', 480, ['LGBTIQ+', 'Anxiety / Panic', 'Gender Identity / Transition', 'Personal Growth'], ['english', 'afrikaans'], [], 'An affirming space for LGBTIQ+ people and anyone working out who they are and what they need.'],
        ['Nomvula Sithole', 'social-workers', 'mbombela', null, 'basic', 'both', 520, ['Trauma', 'Woman / Child Abuse', 'HIV / AIDS', 'Bereavement / Grief'], ['siswati', 'english', 'isizulu'], ['gems' => 'all', 'polmed' => 'all'], 'Trauma counselling for individuals and families across Mpumalanga, in person and online.'],
        ['Rebecca Stein', 'life-coaches', 'johannesburg', 'parkhurst-johannesburg', 'basic', 'online', 600, ['Career Counselling', 'Personal Growth', 'Stress / Lifestyle'], ['english', 'hebrew'], [], 'Coaching for people at a turning point at work. This is coaching, not psychological treatment.'],
        ['Kagiso Molefe', 'industrial-psychologists', 'midrand', 'waterfall-midrand', 'premium', 'both', 1300, ['Industrial', 'Career Counselling', 'Stress / Lifestyle', 'Assessments'], ['english', 'setswana'], ['momentum' => 'all'], 'Career assessments and support for burnout, leadership and difficult teams.'],
        ['Fatima Ebrahim', 'counselling-psychologists', 'durban', 'musgrave-durban', 'premium', 'both', 900, ['Depression', 'Depression - Post Natal', 'Relationship / Couples', 'Anxiety / Panic'], ['english', 'arabic', 'urdu'], ['discovery-health' => 'all', 'bonitas' => 'ask'], 'I support women through pregnancy, new parenthood and the years after, including low mood after a birth.'],
        ['Werner Coetzee', 'psychiatrists', 'cape-town', 'milnerton-cape-town', 'basic', 'both', 2200, ['Bipolar', 'Depression', 'Anxiety / Panic', 'Addiction'], ['afrikaans', 'english'], ['discovery-health' => 'ask', 'medshield' => 'all'], 'Assessment and medication review for adults, working closely with your therapist or GP.'],
        ['Precious Maluleke', 'registered-counsellors', 'polokwane', 'bendor-polokwane', 'basic', 'both', 420, ['Relationship / Couples', 'Stress / Lifestyle', 'Family / Parenting'], ['xitsonga', 'sepedi', 'english'], ['gems' => 'all'], 'Short-term counselling for couples and families in Limpopo.'],
        ['Emma Fourie', 'clinical-psychologists', 'gqeberha', 'walmer-gqeberha', 'premium', 'both', 980, ['Trauma', 'EMDR / EMI', 'Sleep Disorders', 'Phobias / Fears'], ['english', 'afrikaans'], ['bestmed' => 'all', 'bonitas' => 'all'], 'Trauma-focused therapy, including EMDR, for adults after accidents, crime or medical events.'],
        ['Sipho Radebe', 'counselling-psychologists', 'johannesburg', 'melville-johannesburg', 'premium', 'both', 850, ['Anxiety / Panic', "Men's Issues", 'Trauma', 'Mindfulness'], ['english', 'isizulu', 'sesotho'], ['discovery-health' => ['Classic Comprehensive', 'KeyCare Plus'], 'bonitas' => 'all'], 'Calm, down-to-earth therapy for anxiety, past trauma and the pressure to keep it all together.'],
        ['Chantelle Jacobs', 'arts-therapists', 'cape-town', 'woodstock-cape-town', 'basic', 'in_person', 680, ['Art Therapy', 'Children', 'Autism', 'Trauma'], ['afrikaans', 'english'], [], 'Art therapy for children and adults who find it easier to make something than to talk about it.'],
    ];

    public function run(TherapistListingService $listings, BookingService $bookings): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be added to production.');
        }

        // Nothing here should reach a mailbox.
        Notification::fake();
        Queue::fake();

        $this->staff();
        $client = User::factory()->create(['first_name' => 'Demo', 'last_name' => 'Client', 'email' => 'client@example.com', 'phone' => '082 000 0000']);
        $client->assignRole(Role::Client->value);

        $therapists = collect(self::PEOPLE)->map(fn (array $person) => $this->therapist($listings, $person));
        /** @var Therapist $first */
        $first = $therapists->first();

        $client->favourites()->attach($therapists->take(3)->pluck('id'));
        $this->activity($bookings, $first, $client);

        foreach ([1, 5, 16] as $index) {
            FeaturedListing::create(['therapist_id' => $therapists[$index]->id, 'placement' => 'homepage', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'price_cents' => 50000]);
        }

        FeaturedListing::create(['therapist_id' => $therapists[4]->id, 'placement' => 'search', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'price_cents' => 35000]);

        // Someone waiting for the verification team.
        $waiting = Therapist::factory()->complete('clinical-psychologists', 'cape-town')->create(['display_name' => 'Thandi Example']);
        $waiting->user->update(['first_name' => 'Thandi', 'last_name' => 'Example', 'email' => 'pending@example.com']);
        $waiting->update(['verification_status' => VerificationStatus::Pending]);
        $waiting->verifications()->create(['status' => VerificationStatus::Pending, 'submitted_at' => now()->subHours(5)]);
    }

    /** All demo accounts use the password "password". */
    private function staff(): void
    {
        foreach (['admin' => Role::Administrator, 'verifier' => Role::VerificationAdministrator, 'support' => Role::SupportAdministrator] as $name => $role) {
            User::factory()->create(['first_name' => 'Demo', 'last_name' => Str::ucfirst($name), 'email' => "{$name}@example.com"])->assignRole($role->value);
        }
    }

    /** @param array{0: string, 1: string, 2: string, 3: string|null, 4: string, 5: string, 6: int, 7: list<string>, 8: list<string>, 9: array<string, list<string>|string>, 10: string} $person */
    private function therapist(TherapistListingService $listings, array $person): Therapist
    {
        [$name, $discipline, $city, $suburb, $plan, $modes, $fee, $categories, $languages, $schemes, $intro] = $person;
        [$firstName, $lastName] = explode(' ', $name, 2);
        $suburb = Suburb::where('slug', (string) $suburb)->exists() ? $suburb : null;

        $therapist = Therapist::factory()->listed($plan, $discipline, $city, $suburb)->create([
            'display_name' => $name, 'short_intro' => $intro, 'years_experience' => 4 + (strlen($name) % 17),
            'biography' => "{$intro}\n\nIn a first session we look at what brings you, what you have tried and what you would like to be different. We then agree on how often to meet and how we will know whether it is helping.\n\nThis is a demonstration profile. {$name} is not a real person.",
            'treatment_approach' => 'I draw on evidence-based approaches and adapt them to the person. You can ask at any time why I suggest something.',
            'philosophy' => 'People do better when they feel heard first.',
            'online_session_details' => $modes === 'in_person' ? null : 'Online sessions use a secure video link that I send on the day. Please find a private space with a stable connection.',
            'payment_arrangements' => 'Payment by card or EFT on the day of the session.',
            'client_status' => strlen($name) % 5 === 0 ? ClientStatus::Limited : ClientStatus::Accepting,
            'medical_aid_acceptance' => $schemes === [] ? MedicalAidAcceptance::No : MedicalAidAcceptance::Selected,
            'gender' => null,
        ]);
        $therapist->user->update(['first_name' => $firstName, 'last_name' => $lastName, 'email' => Str::slug($firstName).'@example.com']);

        $ids = Category::whereIn('name', $categories)->pluck('id');
        $therapist->categories()->sync($ids->mapWithKeys(fn (int $id, int $i) => [$id => ['is_primary' => $i < 2]]));
        $therapist->languages()->sync(Language::whereIn('slug', $languages)->pluck('id'));
        $groups = array_intersect(['Children', 'Adolescents / Teens', 'Family / Parenting', 'Relationship / Couples'], $categories);
        $therapist->populations()->sync(ClientPopulation::whereIn('slug', ['adults', ...array_map(fn (string $group) => ['Children' => 'children', 'Adolescents / Teens' => 'adolescents', 'Family / Parenting' => 'families', 'Relationship / Couples' => 'couples'][$group], $groups)])->pluck('id'));

        $this->services($therapist, $modes, $fee, $categories);

        foreach ($schemes as $slug => $plans) {
            $scheme = MedicalScheme::where('slug', $slug)->firstOrFail();
            $row = $therapist->medicalSchemes()->create([
                'medical_scheme_id' => $scheme->id, 'confirmed_at' => now(),
                'plan_scope' => match (true) {
                    $plans === 'all' => PlanScope::All, is_array($plans) => PlanScope::Selected, default => PlanScope::Unconfirmed
                },
                'direct_billing' => $slug === 'gems', 'client_claims' => $slug !== 'gems', 'preauthorisation_required' => $slug === 'bonitas',
                'conditions' => is_array($plans) ? 'You pay on the day and claim back from your scheme.' : null,
            ]);

            if (is_array($plans)) {
                $row->plans()->sync($scheme->plans()->whereIn('name', $plans)->pluck('id'));
            }
        }

        $listings->refresh($therapist->refresh());

        return $therapist;
    }

    /** @param list<string> $categories */
    private function services(Therapist $therapist, string $modes, int $fee, array $categories): void
    {
        $location = $therapist->locations()->firstOrFail();
        $individual = $therapist->services()->firstOrFail();
        $individual->update(['name' => 'Individual session', 'description' => 'A one-to-one session.', 'accepts_medical_aid' => true]);
        $individual->modes()->where('mode', ConsultationMode::Online)->update(['fee_cents' => ($fee - 100) * 100, 'offers_telephone' => true]);
        $individual->modes()->where('mode', ConsultationMode::InPerson)->update(['fee_cents' => $fee * 100]);

        if ($modes === 'online') {
            $individual->modes()->where('mode', ConsultationMode::InPerson)->delete();
            $individual->locations()->detach();
        } elseif ($modes === 'in_person') {
            $individual->modes()->where('mode', ConsultationMode::Online)->delete();
        }

        if (in_array('Relationship / Couples', $categories, true)) {
            $couples = $therapist->services()->create(['name' => 'Couples session', 'description' => 'For partners who want to work on communication or a decision.', 'sort_order' => 1]);
            $couples->locations()->attach($location);
            $couples->modes()->create(['mode' => ConsultationMode::Online, 'fee_cents' => ($fee + 300) * 100, 'duration_minutes' => 90, 'offers_video' => true]);
            $couples->modes()->create(['mode' => ConsultationMode::InPerson, 'fee_cents' => ($fee + 400) * 100, 'duration_minutes' => 90]);
        }

        // Offered online for sessions, but only at the rooms for assessments.
        if (in_array('Assessments', $categories, true)) {
            $assessment = $therapist->services()->create(['name' => 'Full assessment', 'description' => 'Testing, a written report and a feedback session. At the practice only.', 'sort_order' => 2, 'accepts_medical_aid' => true]);
            $assessment->locations()->attach($location);
            $assessment->modes()->create(['mode' => ConsultationMode::InPerson, 'fee_cents' => 480000, 'duration_minutes' => 120]);
        }
    }

    private function activity(BookingService $bookings, Therapist $therapist, User $client): void
    {
        $therapist->bookingSettings()->update(['slot_interval_minutes' => 60]);
        $service = $therapist->services()->with('modes')->firstOrFail();
        $day = CarbonImmutable::now(config('therapista.timezone'))->addWeek()->startOfWeek();
        $details = ['first_name' => 'Demo', 'last_name' => 'Client', 'email' => $client->email, 'phone' => '082 000 0000'];

        $bookings->create($therapist, $service, ConsultationMode::Online, null, OnlineChannel::Video, $day->addDays(1)->setTime(10, 0), $details, $client);
        $therapist->bookingSettings()->update(['confirmation_mode' => 'approval']);
        $bookings->create($therapist->refresh(), $service, ConsultationMode::InPerson, $therapist->locations()->value('id'), null, $day->addDays(2)->setTime(14, 0), $details, $client);

        foreach ([[70, 5, 'Felt listened to from the first minute. Clear about fees and next steps.'], [40, 5, 'Punctual and easy to talk to. The online session worked well.'], [15, 4, 'Helpful session. Parking was a little tricky.']] as $i => [$ago, $rating, $text]) {
            $start = CarbonImmutable::now()->subDays($ago)->setTime(8, 0);
            $booking = Booking::create([
                'reference' => "DEMO-{$i}", 'therapist_id' => $therapist->id, 'therapist_service_id' => $service->id, 'user_id' => $client->id, 'mode' => ConsultationMode::Online, 'online_channel' => OnlineChannel::Video,
                'starts_at' => $start, 'ends_at' => $start->addHour(), 'blocked_from' => $start, 'blocked_until' => $start->addHour(), 'status' => BookingStatus::Completed, 'service_name' => $service->name, 'duration_minutes' => 60, 'fee_cents' => 100000,
                ...$details, 'cancel_notice_hours' => 24, 'reschedule_notice_hours' => 24, 'terms_accepted_at' => $start,
            ]);
            $therapist->reviews()->create(['booking_id' => $booking->id, 'user_id' => $client->id, 'display_name' => ['T.M.', 'Lerato', 'A client'][$i], 'rating' => $rating, 'body' => $text, 'status' => $i === 2 ? ReviewStatus::Pending : ReviewStatus::Approved]);
        }

        foreach (range(1, 60) as $ago) {
            $therapist->dailyStats()->create(['date' => now()->subDays($ago), 'profile_views' => 12 + ($ago * 7) % 19, 'contact_clicks' => $ago % 4, 'enquiries' => $ago % 6 === 0 ? 1 : 0, 'bookings' => $ago % 9 === 0 ? 1 : 0]);
        }

        foreach ([['Karabo M.', 'Hello, do you have an evening slot for online sessions? I would prefer to start next month.'], ['Janine F.', 'Hi, I would like to know whether you see couples as well. Thank you.']] as [$name, $message]) {
            $enquiry = Enquiry::create(['uuid' => (string) Str::uuid(), 'therapist_id' => $therapist->id, 'name' => $name, 'email' => Str::slug($name).'@example.com', 'contact_method' => 'email', 'preferred_mode' => ConsultationMode::Online, 'message' => $message, 'fingerprint' => Str::random(64), 'consented_at' => now()]);
            $enquiry->history()->create(['to_status' => 'new']);
        }

        // One conversation with a reply that the client has not read yet.
        $client = User::where('email', 'client@example.com')->first();
        $answered = Enquiry::create(['uuid' => (string) Str::uuid(), 'therapist_id' => $therapist->id, 'user_id' => $client?->id, 'name' => $client->name ?? 'Client', 'email' => 'client@example.com', 'contact_method' => 'email', 'message' => 'Hello, is parking available at your practice?', 'status' => EnquiryStatus::Contacted, 'therapist_unread' => false, 'client_unread' => true, 'read_at' => now(), 'fingerprint' => Str::random(64), 'consented_at' => now()]);
        $answered->messages()->create(['user_id' => $therapist->user_id, 'is_from_client' => false, 'body' => 'Good day. Yes, there is free parking behind the building. Please use the second gate.', 'emailed_at' => now()]);
    }
}
