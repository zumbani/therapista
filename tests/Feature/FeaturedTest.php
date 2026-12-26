<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\City;
use App\Models\FeaturedListing;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FeaturedTest extends TestCase
{
    private Therapist $therapist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->therapist = Therapist::factory()->listed()->create();
        $this->actingAs(User::factory()->staff()->create());
    }

    public function test_a_featured_therapist_appears_on_the_homepage_until_stopped(): void
    {
        $this->feature()->assertSessionHasNoErrors();
        $this->assertHomepageShows(1);

        $row = FeaturedListing::sole();
        $this->assertEqualsWithDelta(30, now()->diffInDays($row->ends_at), 0.01);
        $this->assertSame(25050, $row->price_cents);

        $this->post("/admin/featured/{$row->id}/extend", ['days' => 7])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(37, now()->diffInDays($row->refresh()->ends_at), 0.01);

        $this->post("/admin/featured/{$row->id}/stop");
        $this->assertHomepageShows(0);
        $this->post("/admin/featured/{$row->id}/extend", ['days' => 7])->assertNotFound();
        $this->get('/admin/featured')->assertInertia(fn (AssertableInertia $page) => $page->has('current', 0)->has('past', 1)->etc());
    }

    public function test_a_later_start_waits_for_midnight_in_south_africa(): void
    {
        $this->travelTo('2027-03-01 10:00:00');
        $this->feature(['starts_on' => '2027-03-05'])->assertSessionHasNoErrors();
        $this->assertSame('2027-03-04 22:00:00', FeaturedListing::sole()->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertHomepageShows(0);

        $this->travelTo('2027-03-04 22:01:00');
        $this->assertHomepageShows(1);
    }

    public function test_mistakes_are_explained(): void
    {
        $this->feature(['placement' => 'location'])->assertSessionHasErrors('target_id');
        $this->feature(['placement' => 'location', 'target_id' => 999999])->assertSessionHasErrors('target_id');
        $this->feature(['starts_on' => now()->subDays(2)->format('Y-m-d')])->assertSessionHasErrors('starts_on');
        $this->feature(['therapist_id' => Therapist::factory()->create()->id])->assertSessionHasErrors('therapist_id');
        $this->assertSame(0, FeaturedListing::count());

        $this->feature()->assertSessionHasNoErrors();
        $this->feature()->assertSessionHasErrors('therapist_id');
        $this->feature(['placement' => 'location', 'target_id' => City::value('id')])->assertSessionHasNoErrors();
        $this->assertSame(2, FeaturedListing::count());
    }

    public function test_only_staff_who_manage_subscriptions_may_feature(): void
    {
        $this->actingAs(User::factory()->staff(Role::VerificationAdministrator)->create());

        $this->get('/admin/featured')->assertForbidden();
        $this->feature()->assertForbidden();
        $this->get('/admin')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('featured', null)->has('waiting', 1)->etc());
    }

    /** @param array<string, mixed> $changes */
    private function feature(array $changes = []): TestResponse
    {
        return $this->post('/admin/featured', ['therapist_id' => $this->therapist->id, 'placement' => 'homepage', 'days' => 30, 'price' => '250.50', ...$changes]);
    }

    private function assertHomepageShows(int $count): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->has('featured', $count)->etc());
    }
}
