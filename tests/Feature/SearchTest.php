<?php

namespace Tests\Feature;

use App\Enums\ConsultationMode;
use App\Enums\MedicalAidAcceptance;
use App\Enums\PlanScope;
use App\Models\FeaturedListing;
use App\Models\MedicalScheme;
use App\Models\Therapist;
use App\Services\Search\SearchFilters;
use App\Services\Search\TherapistSearchService;
use App\Services\TherapistListingService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SearchTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function names(array $input): array
    {
        $names = app(TherapistSearchService::class)->search(SearchFilters::from($input), 50)->pluck('display_name')->sort()->values()->all();

        return array_values($names);
    }

    private function therapist(string $name, string $city = 'johannesburg', string $plan = 'premium', string $discipline = 'counselling-psychologists'): Therapist
    {
        return Therapist::factory()->listed($plan, $discipline, $city)->create(['display_name' => $name]);
    }

    /** @param list<string> $plans */
    private function accepts(Therapist $therapist, string $scheme, PlanScope $scope, array $plans = [], ?ConsultationMode $mode = null): void
    {
        $scheme = MedicalScheme::where('slug', $scheme)->firstOrFail();
        $therapist->update(['medical_aid_acceptance' => MedicalAidAcceptance::Yes]);
        $row = $therapist->medicalSchemes()->create(['medical_scheme_id' => $scheme->id, 'plan_scope' => $scope, 'covered_mode' => $mode, 'confirmed_at' => now()]);
        $row->plans()->sync($scheme->plans()->whereIn('name', $plans)->pluck('id'));
    }

    public function test_medical_aid_search_goes_down_to_the_plan(): void
    {
        $this->accepts($this->therapist('Whole Scheme'), 'discovery-health', PlanScope::All);
        $this->accepts($this->therapist('Right Plan'), 'discovery-health', PlanScope::Selected, ['Classic Comprehensive']);
        $this->accepts($this->therapist('Other Plan'), 'discovery-health', PlanScope::Selected, ['KeyCare Plus']);
        $this->accepts($this->therapist('Never Said'), 'discovery-health', PlanScope::Unconfirmed);
        $this->accepts($this->therapist('Other Scheme'), 'bonitas', PlanScope::All);
        $this->therapist('Private Only');
        $plan = MedicalScheme::where('slug', 'discovery-health')->firstOrFail()->plans()->where('name', 'Classic Comprehensive')->firstOrFail();

        $this->assertSame(['Right Plan', 'Whole Scheme'], $this->names(['scheme' => 'discovery-health', 'plan' => (string) $plan->id]));
        $this->assertSame(['Never Said', 'Other Plan', 'Right Plan', 'Whole Scheme'], $this->names(['scheme' => 'discovery-health']));
        $this->assertCount(5, $this->names(['medical_aid' => '1']));
    }

    public function test_a_featured_practitioner_must_match_the_search(): void
    {
        $scheme = MedicalScheme::where('slug', 'discovery-health')->firstOrFail();
        $wanted = $scheme->plans()->where('name', 'Classic Comprehensive')->firstOrFail();
        $other = $scheme->plans()->where('name', 'KeyCare Plus')->firstOrFail();
        $featured = $this->therapist('Paid For A Place');
        $this->accepts($featured, 'discovery-health', PlanScope::Selected, ['KeyCare Plus']);
        FeaturedListing::create(['therapist_id' => $featured->id, 'placement' => 'search', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $this->get("/therapists?plan={$wanted->id}")->assertInertia(fn (AssertableInertia $page) => $page->has('featured', 0)->etc());
        $this->get("/therapists?plan={$other->id}")->assertInertia(fn (AssertableInertia $page) => $page->has('featured', 1)->etc());
    }

    public function test_a_scheme_that_only_covers_face_to_face_does_not_match_an_online_search(): void
    {
        $this->accepts($this->therapist('Rooms Only'), 'bonitas', PlanScope::All, mode: ConsultationMode::InPerson);

        $this->assertSame([], $this->names(['scheme' => 'bonitas', 'mode' => 'online']));
        $this->assertSame(['Rooms Only'], $this->names(['scheme' => 'bonitas', 'mode' => 'in_person']));
    }

    public function test_mode_and_fee_must_belong_to_the_same_service(): void
    {
        $therapist = $this->therapist('Split Fees');
        $service = $therapist->services()->firstOrFail();
        $service->modes()->where('mode', 'online')->update(['fee_cents' => 40000]);
        $service->modes()->where('mode', 'in_person')->update(['fee_cents' => 120000]);
        app(TherapistListingService::class)->refresh($therapist);

        $this->assertSame(['Split Fees'], $this->names(['mode' => 'online', 'max_fee' => '500']));
        $this->assertSame([], $this->names(['mode' => 'in_person', 'max_fee' => '500']));
    }

    public function test_an_online_search_covers_the_whole_country(): void
    {
        $this->therapist('Joburg');
        $this->therapist('Cape', 'cape-town');

        $this->assertSame(['Joburg'], $this->names(['city' => 'johannesburg']));
        $this->assertSame(['Joburg'], $this->names(['city' => 'johannesburg', 'mode' => 'in_person']));
        $this->assertSame(['Cape', 'Joburg'], $this->names(['city' => 'johannesburg', 'mode' => 'online']));
        $this->assertSame(['Joburg'], $this->names(['city' => 'pretoria', 'radius' => '100']));
    }

    public function test_professions_and_specialisations_are_separate_filters(): void
    {
        $this->therapist('Psychologist');
        $this->therapist('Worker', discipline: 'social-workers');

        $this->assertSame(['Psychologist', 'Worker'], $this->names(['specialisation' => 'anxiety-panic']));
        $this->assertSame(['Worker'], $this->names(['specialisation' => 'anxiety-panic', 'discipline' => 'social-workers']));
    }

    public function test_only_paid_verified_and_complete_profiles_are_listed(): void
    {
        $this->therapist('Live');
        Therapist::factory()->complete()->create(['display_name' => 'Unpaid']);
        $suspended = $this->therapist('Suspended');
        $suspended->user->forceFill(['status' => 'suspended'])->save();
        app(TherapistListingService::class)->refresh($suspended);

        $this->assertSame(['Live'], $this->names([]));
        $this->get("/therapists/{$suspended->refresh()->slug}")->assertNotFound();
    }

    public function test_a_package_never_changes_the_order(): void
    {
        $source = (string) file_get_contents(app_path('Services/Search/TherapistSearchService.php'));
        $relevance = substr($source, (int) strpos($source, 'function relevance'));

        $this->assertDoesNotMatchRegularExpression('/subscription|plan_id|premium|featured/i', substr($relevance, 0, (int) strpos($relevance, "\n    }")));
    }

    public function test_the_results_page_and_landing_pages(): void
    {
        $this->therapist('Joburg');

        $this->get('/therapists?city=johannesburg&specialisation=anxiety-panic')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('marketplace/Search')->has('results.data', 1)->where('results.data.0.name', 'Joburg'));
        // Too few practitioners to be worth an index entry, but still useful to a person.
        $this->get('/specialisations/anxiety-panic/johannesburg')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('seo.index', false)->etc());
        $this->get('/sitemap.xml')->assertOk()->assertSee('/therapists/');
    }

    /** Query counts do not depend on how fast the machine is. */
    public function test_a_page_of_results_takes_a_fixed_number_of_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/therapists')->assertOk();

            return count(DB::getQueryLog());
        };
        $this->therapist('One');
        $this->therapist('Two', 'cape-town');
        $count();
        $few = $count();

        Therapist::factory()->count(8)->listed()->create();

        $this->assertLessThanOrEqual($few + 1, $count());
    }
}
