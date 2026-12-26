<?php

namespace App\Admin;

use App\Enums\Permission;
use App\Enums\PostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\CategoryFaq;
use App\Models\CategoryType;
use App\Models\City;
use App\Models\ClientPopulation;
use App\Models\CmsPage;
use App\Models\Coupon;
use App\Models\Discipline;
use App\Models\Faq;
use App\Models\FeaturedListing;
use App\Models\Language;
use App\Models\LocationAlias;
use App\Models\MedicalScheme;
use App\Models\MedicalSchemeAdministrator;
use App\Models\MedicalSchemeAlias;
use App\Models\MedicalSchemePlan;
use App\Models\Municipality;
use App\Models\NewsletterSubscriber;
use App\Models\ProfessionalAuthority;
use App\Models\Province;
use App\Models\PublicHoliday;
use App\Models\Redirect;
use App\Models\SeoLandingPage;
use App\Models\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use App\Models\Suburb;
use App\Models\Therapist;
use App\Services\NotificationCentre;
use App\Support\SiteLinks;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ResourceRegistry
{
    /** @var array<string, AdminResource>|null */
    private ?array $resources = null;

    public function find(string $key): AdminResource
    {
        return $this->all()[$key] ?? throw new NotFoundHttpException;
    }

    /** @return array<string, AdminResource> */
    public function all(): array
    {
        return $this->resources ??= collect([
            ...$this->taxonomy(), ...$this->medicalAid(), ...$this->locations(), ...$this->content(), ...$this->commercial(),
        ])->keyBy('key')->all();
    }

    /** @return list<AdminResource> */
    private function taxonomy(): array
    {
        $reference = Permission::ManageReferenceData;

        return [
            new AdminResource('categories', 'Specialisations', 'specialisation', 'Taxonomy', $reference, Category::class,
                ['name' => 'Name', 'types.*.name' => 'Groups', 'is_popular' => 'Popular', 'is_active' => 'Active', 'mergedInto.name' => 'Merged into'],
                fn () => [
                    Field::text('name', 'Name', 120)->required(), Field::text('slug', 'Web address', 140)->also('alpha_dash')->help('Leave empty to make one from the name.'),
                    Field::relation('types', 'Groups', $this->options(CategoryType::class))->required(),
                    Field::select('parent_id', 'Parent', $this->options(Category::class)),
                    Field::area('description', 'Description'), Field::image('image_path', 'Picture on the landing page'), Field::text('icon', 'Icon', 50)->help('A Lucide icon name, for example cloud-rain.'),
                    Field::number('sort_order', 'Order')->default(0),
                    Field::toggle('is_active', 'Active'), Field::toggle('is_searchable', 'Shown in search'), Field::toggle('is_popular', 'Shown on the homepage', false),
                    Field::text('seo_title', 'Page title for search engines'), Field::area('seo_description', 'Description for search engines', 320), Field::markdown('landing_content', 'Landing page introduction'),
                ], ['name', 'description'], 'name', with: ['types', 'mergedInto'], canMerge: true, deleteBlocker: $this->inUse('therapist_category', 'category_id', 'Therapists use it. Switch it off or merge it instead.')),
            new AdminResource('category-faqs', 'Specialisation FAQs', 'question', 'Taxonomy', $reference, CategoryFaq::class,
                ['category.name' => 'Specialisation', 'question' => 'Question'],
                fn () => [Field::select('category_id', 'Specialisation', $this->options(Category::class))->required(), Field::text('question', 'Question')->required(), Field::area('answer', 'Answer', 3000)->required(), Field::number('sort_order', 'Order')->default(0)],
                ['question'], 'category_id', with: ['category']),
            new AdminResource('disciplines', 'Professional disciplines', 'discipline', 'Taxonomy', $reference, Discipline::class,
                ['name' => 'Name', 'group' => 'Group', 'is_protected_title' => 'Protected title', 'requires_registration' => 'Registration needed', 'authorities.*.abbreviation' => 'Authorities', 'is_active' => 'Active'],
                fn () => [
                    Field::text('name', 'Name', 120)->required(), Field::text('plural_name', 'Plural name', 120)->required(), Field::text('slug', 'Web address', 140)->also('alpha_dash'),
                    Field::text('group', 'Group', 60)->required(), Field::area('description', 'Description'),
                    Field::toggle('is_protected_title', 'Title protected by law', false), Field::toggle('requires_registration', 'Registration needed to be listed', false),
                    Field::relation('authorities', 'Accepted authorities', $this->options(ProfessionalAuthority::class, 'abbreviation'), ['is_required' => true]),
                    Field::number('sort_order', 'Order')->default(0), Field::toggle('is_active', 'Active'),
                ], ['name'], 'sort_order', with: ['authorities'], deleteBlocker: $this->inUse('therapist_disciplines', 'discipline_id', 'Therapists use it. Switch it off instead.')),
            new AdminResource('authorities', 'Professional authorities', 'authority', 'Taxonomy', $reference, ProfessionalAuthority::class,
                ['abbreviation' => 'Short name', 'name' => 'Name', 'is_statutory' => 'Statutory', 'is_active' => 'Active'],
                fn () => [
                    Field::text('name', 'Name', 200)->required(), Field::text('abbreviation', 'Short name', 30)->required(), Field::toggle('is_statutory', 'Statutory council', false),
                    Field::text('website', 'Website')->also('url:https,http'), Field::text('register_url', 'Public register')->also('url:https,http'), Field::text('number_hint', 'Example of a registration number'), Field::toggle('is_active', 'Active'),
                ], ['name', 'abbreviation'], 'name', deleteBlocker: $this->inUse('professional_registrations', 'professional_authority_id', 'Registrations refer to it. Switch it off instead.')),
            new AdminResource('languages', 'Languages', 'language', 'Taxonomy', $reference, Language::class, ['name' => 'Name', 'is_official' => 'Official'],
                fn () => [Field::text('name', 'Name', 80)->required(), Field::text('slug', 'Web address', 90)->also('alpha_dash'), Field::toggle('is_official', 'Official language', false), Field::number('sort_order', 'Order')->default(50)],
                ['name'], 'sort_order', deleteBlocker: $this->inUse('therapist_languages', 'language_id', 'Therapists use it.')),
            new AdminResource('populations', 'Client groups', 'client group', 'Taxonomy', $reference, ClientPopulation::class, ['name' => 'Name', 'kind' => 'Kind', 'age_range' => 'Ages'],
                fn () => [Field::text('name', 'Name', 100)->required(), Field::text('slug', 'Web address', 120)->also('alpha_dash'), Field::select('kind', 'Kind', $this->values(['age' => 'Age group', 'format' => 'Couples, families, groups', 'community' => 'Community']))->required(), Field::text('age_range', 'Ages', 40), Field::number('sort_order', 'Order')->default(0)],
                ['name'], 'sort_order', deleteBlocker: $this->inUse('therapist_populations', 'client_population_id', 'Therapists use it.')),
        ];
    }

    /** @return list<AdminResource> */
    private function medicalAid(): array
    {
        $reference = Permission::ManageReferenceData;

        return [
            new AdminResource('schemes', 'Medical schemes', 'scheme', 'Medical aid', $reference, MedicalScheme::class,
                ['short_name' => 'Name', 'membership_type' => 'Membership', 'administrator.name' => 'Administrator', 'is_active' => 'Active', 'reviewed_on' => 'Last checked', 'mergedInto.short_name' => 'Merged into'],
                fn () => [
                    Field::text('name', 'Registered name', 150)->required(), Field::text('short_name', 'Short name', 80)->required(), Field::text('slug', 'Web address', 160)->also('alpha_dash'),
                    Field::select('administrator_id', 'Administrator', $this->options(MedicalSchemeAdministrator::class))->help('The company that runs the scheme. It is not the scheme itself.'),
                    Field::select('membership_type', 'Membership', $this->values(['open' => 'Open to anyone', 'restricted' => 'Restricted to a group']))->required(),
                    Field::area('description', 'Description', 3000), Field::text('website', 'Website')->also('url:https,http'),
                    Field::toggle('is_popular', 'Shown first', false), Field::toggle('is_active', 'Active'), Field::number('sort_order', 'Order')->default(100),
                    Field::date('effective_from', 'Active from'), Field::date('reviewed_on', 'Last checked')->default(now()->format('Y-m-d')), Field::text('source_url', 'Source')->also('url:https,http'),
                ], ['name', 'short_name', 'aliases.alias'], 'short_name', with: ['administrator', 'mergedInto'], canMerge: true, deleteBlocker: $this->inUse('therapist_medical_schemes', 'medical_scheme_id', 'Therapists accept it. Switch it off or merge it instead.')),
            new AdminResource('scheme-plans', 'Medical aid plans', 'plan', 'Medical aid', $reference, MedicalSchemePlan::class,
                ['name' => 'Plan', 'scheme.short_name' => 'Scheme', 'series' => 'Option or series', 'network' => 'Network', 'is_active' => 'Active', 'reviewed_on' => 'Last checked'],
                fn () => [
                    Field::select('medical_scheme_id', 'Scheme', $this->options(MedicalScheme::class, 'short_name'))->required(), Field::text('name', 'Plan name', 120)->required(), Field::text('series', 'Option or series', 80),
                    Field::text('network', 'Network', 120), Field::text('benefit_category', 'Benefit category', 80), Field::number('benefit_year', 'Benefit year', 2020, 2100),
                    Field::toggle('is_active', 'Active')->help('Switch off plans the scheme no longer offers.'), Field::date('reviewed_on', 'Last checked')->default(now()->format('Y-m-d')), Field::number('sort_order', 'Order')->default(0),
                ], ['name', 'series', 'scheme.short_name'], 'medical_scheme_id', with: ['scheme'], deleteBlocker: $this->inUse('therapist_medical_scheme_plans', 'medical_scheme_plan_id', 'Therapists accept it. Switch it off instead.')),
            new AdminResource('scheme-aliases', 'Scheme aliases', 'alias', 'Medical aid', $reference, MedicalSchemeAlias::class, ['alias' => 'Alias', 'scheme.short_name' => 'Scheme'],
                fn () => [Field::select('medical_scheme_id', 'Scheme', $this->options(MedicalScheme::class, 'short_name'))->required(), Field::text('alias', 'Alias', 150)->required()],
                ['alias', 'scheme.short_name'], 'alias', with: ['scheme'], help: 'Other names people type when they mean a scheme.'),
            new AdminResource('scheme-administrators', 'Scheme administrators', 'administrator', 'Medical aid', $reference, MedicalSchemeAdministrator::class, ['name' => 'Name', 'is_active' => 'Active'],
                fn () => [Field::text('name', 'Name', 150)->required(), Field::text('website', 'Website')->also('url:https,http'), Field::toggle('is_active', 'Active')],
                ['name'], 'name', deleteBlocker: $this->inUse('medical_schemes', 'administrator_id', 'Schemes refer to it.')),
        ];
    }

    /** @return list<AdminResource> */
    private function locations(): array
    {
        $reference = Permission::ManageReferenceData;
        $coordinates = fn () => [Field::number('latitude', 'Latitude', -35, -22), Field::number('longitude', 'Longitude', 16, 33)->help('Used for distance search. The centre of the area is enough.')];
        $used = 'Practice locations use it. Switch it off instead.';

        return [
            new AdminResource('provinces', 'Provinces', 'province', 'Locations', $reference, Province::class, ['name' => 'Name', 'code' => 'Code', 'is_active' => 'Active'],
                fn () => [Field::text('name', 'Name', 100)->required(), Field::text('slug', 'Web address', 120)->also('alpha_dash'), Field::text('code', 'Code', 5)->required(), ...$coordinates(), Field::area('description', 'Landing page text', 3000), Field::number('sort_order', 'Order')->default(0), Field::toggle('is_active', 'Active')],
                ['name'], 'sort_order', deleteBlocker: $this->inUse('cities', 'province_id', 'Cities belong to it.')),
            new AdminResource('municipalities', 'Municipalities', 'municipality', 'Locations', $reference, Municipality::class, ['name' => 'Name', 'type' => 'Type', 'province.name' => 'Province', 'is_active' => 'Active'],
                fn () => [Field::select('province_id', 'Province', $this->options(Province::class))->required(), Field::text('name', 'Name', 150)->required(), Field::text('slug', 'Web address', 160)->also('alpha_dash'), Field::select('type', 'Type', $this->values(['metropolitan' => 'Metropolitan', 'district' => 'District', 'local' => 'Local']))->required(), Field::toggle('is_active', 'Active')],
                ['name'], 'name', with: ['province'], deleteBlocker: $this->inUse('cities', 'municipality_id', 'Cities belong to it.')),
            new AdminResource('cities', 'Cities and towns', 'city', 'Locations', $reference, City::class, ['name' => 'Name', 'municipality.name' => 'Municipality', 'province.name' => 'Province', 'is_popular' => 'Popular', 'is_active' => 'Active'],
                fn () => [Field::select('province_id', 'Province', $this->options(Province::class))->required(), Field::select('municipality_id', 'Municipality', $this->options(Municipality::class)), Field::text('name', 'Name', 120)->required(), Field::text('slug', 'Web address', 140)->also('alpha_dash'), ...$coordinates(), Field::area('description', 'Landing page text', 3000), Field::toggle('is_popular', 'Popular', false), Field::toggle('is_active', 'Active')],
                ['name', 'province.name'], 'name', with: ['province', 'municipality'], deleteBlocker: $this->inUse('practice_locations', 'city_id', $used)),
            new AdminResource('suburbs', 'Suburbs and areas', 'suburb', 'Locations', $reference, Suburb::class, ['name' => 'Name', 'city.name' => 'City', 'postal_code' => 'Postal code', 'is_active' => 'Active'],
                fn () => [Field::select('city_id', 'City', $this->options(City::class))->required(), Field::text('name', 'Name', 120)->required(), Field::text('slug', 'Web address', 160)->also('alpha_dash'), Field::text('postal_code', 'Postal code', 10), ...$coordinates(), Field::toggle('is_active', 'Active')],
                ['name', 'postal_code', 'city.name'], 'name', with: ['city'], deleteBlocker: $this->inUse('practice_locations', 'suburb_id', $used)),
            new AdminResource('location-aliases', 'Location aliases', 'alias', 'Locations', $reference, LocationAlias::class, ['alias' => 'Alias', 'locatable.name' => 'Means'],
                fn () => [
                    Field::text('alias', 'Alias', 150)->required()->help('Another name or spelling people use, for example Joburg.'),
                    Field::select('locatable_type', 'Kind of place', $this->values([(new Province)->getMorphClass() => 'Province', (new City)->getMorphClass() => 'City or town', (new Suburb)->getMorphClass() => 'Suburb']))->required(),
                    Field::number('locatable_id', 'Place number', 1)->required()->help('The number shown in the first column of the place list.'),
                ], ['alias'], 'alias', with: ['locatable']),
            new AdminResource('holidays', 'Public holidays', 'holiday', 'Locations', $reference, PublicHoliday::class, ['date' => 'Date', 'name' => 'Name'],
                fn () => [Field::date('date', 'Date')->required(), Field::text('name', 'Name', 120)->required()], ['name'], 'date', help: 'Therapists can choose to be closed on these days.'),
        ];
    }

    /** @return list<AdminResource> */
    private function content(): array
    {
        $content = Permission::ManageContent;
        $seo = fn () => [Field::text('seo_title', 'Page title for search engines'), Field::area('seo_description', 'Description for search engines', 320)];

        return [
            new AdminResource('pages', 'Pages', 'page', 'Content', $content, CmsPage::class, ['title' => 'Title', 'slug' => 'Address', 'is_published' => 'Published', 'updated_at' => 'Updated'],
                fn () => [Field::text('title', 'Title', 200)->required(), Field::text('slug', 'Web address', 120)->also('alpha_dash'), Field::markdown('body', 'Text')->required(), Field::image('image_path', 'Picture at the top'), ...$seo(), Field::toggle('is_published', 'Published'), Field::dateTime('published_at', 'Publish at')->help('Leave empty to publish straight away.')],
                ['title', 'body'], 'title', deleteBlocker: fn (Model $page) => $page->getAttribute('is_system') ? 'The site links to this page. Edit it instead.' : '',
                saved: fn (Model $page) => $this->moved($page, '/'), check: $this->checkPage(...), address: fn (Model $page) => '/'.$page->getAttribute('slug')),
            new AdminResource('faqs', 'Frequently asked questions', 'question', 'Content', $content, Faq::class, ['question' => 'Question', 'audience' => 'For', 'is_active' => 'Active'],
                fn () => [Field::select('audience', 'For', $this->values(['clients' => 'Clients', 'therapists' => 'Therapists']))->required(), Field::text('question', 'Question')->required(), Field::area('answer', 'Answer', 3000)->required(), Field::number('sort_order', 'Order')->default(0), Field::toggle('is_active', 'Active')],
                ['question', 'answer'], 'sort_order'),
            new AdminResource('articles', 'Articles', 'article', 'Content', $content, BlogPost::class, ['title' => 'Title', 'status' => 'Status', 'therapist.display_name' => 'Submitted by', 'category.name' => 'Category', 'published_at' => 'Published'],
                fn () => [
                    Field::text('title', 'Title', 200)->required(), Field::text('slug', 'Web address', 220)->also('alpha_dash'), Field::select('blog_category_id', 'Category', $this->options(BlogCategory::class)),
                    Field::area('excerpt', 'Summary', 400), Field::image('image_path', 'Picture'), Field::markdown('body', 'Text')->required(), Field::text('author_name', 'Author shown', 150), Field::text('reviewed_by', 'Clinically reviewed by', 150),
                    Field::select('status', 'Status', fn () => PostStatus::options())->required(), Field::dateTime('published_at', 'Publish at')->help('Leave empty to publish as soon as the status is Published.'),
                    Field::area('editor_note', 'Note to the practitioner', 1000), ...$seo(),
                ], ['title', 'body'], 'created_at', 'desc', ['therapist', 'category'], saved: $this->articleSaved(...), address: fn (Model $post) => '/resources/'.$post->getAttribute('slug')),
            new AdminResource('article-categories', 'Article categories', 'category', 'Content', $content, BlogCategory::class, ['name' => 'Name'],
                fn () => [Field::text('name', 'Name', 100)->required(), Field::text('slug', 'Web address', 120)->also('alpha_dash'), Field::text('description', 'Description')], ['name'], 'name'),
            new AdminResource('landing-pages', 'Landing page text', 'landing page', 'Content', $content, SeoLandingPage::class, ['path' => 'Address', 'heading' => 'Heading', 'force_noindex' => 'Hidden from search engines'],
                fn () => [Field::text('path', 'Address', 190)->required()->also('starts_with:/')->help('For example /specialisations/anxiety/johannesburg.'), Field::text('heading', 'Heading')->required(), ...$seo(), Field::markdown('intro', 'Introduction'), Field::toggle('force_noindex', 'Hide from search engines', false)],
                ['path', 'heading'], 'path', address: fn (Model $page) => (string) $page->getAttribute('path'), help: 'Your own text for a specialisation, city, profession or medical aid page.'),
            new AdminResource('redirects', 'Redirects', 'redirect', 'Content', $content, Redirect::class, ['from_path' => 'From', 'to_path' => 'To', 'status_code' => 'Code'],
                fn () => [Field::text('from_path', 'From', 190)->required()->also('starts_with:/', 'different:to_path'), Field::text('to_path', 'To')->required()->also('starts_with:/'), Field::select('status_code', 'Kind', fn () => [['value' => 301, 'label' => 'Permanent (301)'], ['value' => 302, 'label' => 'Temporary (302)']])->required()],
                ['from_path', 'to_path'], 'from_path'),
            new AdminResource('subscribers', 'Newsletter subscribers', 'subscriber', 'Content', $content, NewsletterSubscriber::class, ['email' => 'Email', 'status' => 'Status', 'confirmed_at' => 'Confirmed'],
                fn () => [Field::select('status', 'Status', $this->values(['pending' => 'Not confirmed', 'confirmed' => 'Confirmed', 'unsubscribed' => 'Unsubscribed']))->required()], ['email'], 'created_at', 'desc', canCreate: false),
        ];
    }

    /** @return list<AdminResource> */
    private function commercial(): array
    {
        $billing = Permission::ManageSubscriptions;

        return [
            new AdminResource('featured', 'Featured listings', 'featured listing', 'Commercial', $billing, FeaturedListing::class, ['therapist.display_name' => 'Practitioner', 'placement' => 'Shown on', 'starts_at' => 'From', 'ends_at' => 'Until', 'is_active' => 'Active'],
                fn () => [
                    Field::select('therapist_id', 'Practitioner', fn () => Therapist::listed()->orderBy('display_name')->get(['id', 'display_name'])->map(fn (Therapist $row) => ['value' => $row->id, 'label' => $row->display_name])->all())->required(),
                    Field::select('placement', 'Shown on', $this->values(['homepage' => 'Homepage', 'search' => 'Search results', 'category' => 'One specialisation', 'location' => 'One city', 'medical_aid' => 'One medical scheme']))->required(),
                    Field::number('target_id', 'Specialisation, city or scheme number', 1)->also('required_unless:placement,homepage,search')->help('The number in the first column of that list. Not needed for the homepage or search results.'),
                    Field::dateTime('starts_at', 'From')->required(), Field::dateTime('ends_at', 'Until')->required()->also('after:starts_at'), Field::money('price_cents', 'Price charged (R)'), Field::toggle('is_active', 'Active'),
                ], ['therapist.display_name'], 'starts_at', 'desc', ['therapist'], help: 'Featured practitioners appear in a separate strip labelled Featured. They never change the order of search results.'),
            new AdminResource('coupons', 'Promotions', 'promotion', 'Commercial', $billing, Coupon::class, ['code' => 'Code', 'type' => 'Type', 'value' => 'Value', 'trial_days' => 'Trial days', 'ends_at' => 'Ends', 'is_active' => 'Active'],
                fn () => [
                    Field::text('code', 'Code', 40)->required()->also('alpha_dash', 'uppercase'), Field::text('description', 'Description'),
                    Field::select('type', 'Type', $this->values(['percent' => 'Percentage off', 'fixed' => 'Amount off, in cents', 'trial' => 'Longer free trial']))->required(),
                    Field::number('value', 'Value')->default(0)->help('20 means 20%, or 2000 means R20.00 for an amount.'), Field::number('trial_days', 'Free trial days', 0, 365)->default(0), Field::number('duration_payments', 'Payments it applies to', 1, 120)->default(1)->help('Leave empty for every payment.'),
                    Field::select('subscription_plan_id', 'Only for package', $this->options(SubscriptionPlan::class)), Field::select('billing_interval', 'Only for billing', $this->values(['month' => 'Monthly', 'year' => 'Annual'])),
                    Field::number('max_redemptions', 'Maximum uses', 1), Field::dateTime('starts_at', 'From'), Field::dateTime('ends_at', 'Until'), Field::toggle('is_active', 'Active'),
                ], ['code', 'description'], 'created_at', 'desc', deleteBlocker: $this->inUse('coupon_redemptions', 'coupon_id', 'It has been used. Switch it off instead.')),
            new AdminResource('features', 'Package features', 'feature', 'Commercial', $billing, SubscriptionFeature::class, ['name' => 'Name', 'type' => 'Type', 'is_visible' => 'In comparison table'],
                fn () => [Field::text('name', 'Name', 120)->required(), Field::text('description', 'Description'), Field::toggle('is_visible', 'Shown in the comparison table'), Field::number('sort_order', 'Order')->default(0)],
                ['name'], 'sort_order', canCreate: false, deleteBlocker: fn () => 'The system relies on this feature. Switch it off per package instead.', help: 'Turn features on and off for each package under Packages.'),
        ];
    }

    /** Keeps old links and search results working when an address changes. */
    private function moved(Model $row, string $prefix): void
    {
        $address = $prefix.$row->getAttribute('slug');
        Redirect::where('from_path', $address)->delete();

        if (! $row->wasRecentlyCreated && $row->wasChanged('slug')) {
            $old = $prefix.$row->getPrevious()['slug'];
            Redirect::where('to_path', $old)->update(['to_path' => $address]);
            Redirect::updateOrCreate(['from_path' => $old], ['to_path' => $address, 'status_code' => 301]);
        }
    }

    /** @return array<string, string> */
    private function checkPage(Model $page): array
    {
        $slug = (string) $page->getAttribute('slug');

        return match (true) {
            $page->getAttribute('is_system') && $page->isDirty('slug') => ['slug' => 'The site links to this page, so its address stays as it is.'],
            $slug !== '' && app(SiteLinks::class)->isBuiltIn("/{$slug}") => ['slug' => 'The site already uses this address. Choose another.'],
            default => [],
        };
    }

    private function articleSaved(Model $post): void
    {
        /** @var BlogPost $post */
        $this->moved($post, '/resources/');

        if ($post->status === PostStatus::Published && $post->published_at === null) {
            $post->updateQuietly(['published_at' => now()]);
        }

        if ($post->wasChanged('status') && $post->therapist_id !== null && in_array($post->status, [PostStatus::Published, PostStatus::Rejected], true)) {
            app(NotificationCentre::class)->articleDecided($post, $post->status === PostStatus::Published);
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @return Closure(): list<array{value: mixed, label: string}>
     */
    private function options(string $model, string $label = 'name'): Closure
    {
        return fn () => array_values($model::query()->orderBy($label)->get(['id', $label])->map(fn (Model $row) => ['value' => $row->getKey(), 'label' => (string) $row->getAttribute($label)])->all());
    }

    /**
     * @param  array<string, string>  $values
     * @return Closure(): list<array{value: string, label: string}>
     */
    private function values(array $values): Closure
    {
        return fn () => array_map(fn (string $value) => ['value' => $value, 'label' => $values[$value]], array_keys($values));
    }

    private function inUse(string $table, string $column, string $message): Closure
    {
        return fn (Model $row) => DB::table($table)->where($column, $row->getKey())->exists() ? $message : '';
    }
}
