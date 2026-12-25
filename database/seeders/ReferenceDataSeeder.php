<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\CategoryType;
use App\Models\City;
use App\Models\ClientPopulation;
use App\Models\Discipline;
use App\Models\Language;
use App\Models\LocationAlias;
use App\Models\MedicalScheme;
use App\Models\MedicalSchemeAdministrator;
use App\Models\Municipality;
use App\Models\ProfessionalAuthority;
use App\Models\Province;
use App\Models\PublicHoliday;
use App\Models\Suburb;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Safe to run again: it only adds what is missing and never undoes admin edits. */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $this->locations();
            $this->disciplines();
            $this->taxonomy();
            $this->people();
            $this->medicalAid();
            $this->holidays();
        });
    }

    private function locations(): void
    {
        $order = 0;

        foreach (require __DIR__.'/data/locations.php' as $provinceName => [$code, $lat, $lng, $municipalities]) {
            $province = Province::firstOrCreate(['name' => $provinceName], ['code' => $code, 'latitude' => $lat, 'longitude' => $lng, 'sort_order' => ++$order]);

            foreach ($municipalities as $municipalityName => [$type, $cities]) {
                $municipality = Municipality::firstOrCreate(['province_id' => $province->id, 'name' => $municipalityName], ['type' => $type]);

                foreach ($cities as $cityName => [$cityLat, $cityLng, $popular, $suburbs]) {
                    $city = City::firstOrCreate(['province_id' => $province->id, 'name' => $cityName], [
                        'municipality_id' => $municipality->id, 'latitude' => $cityLat, 'longitude' => $cityLng, 'is_popular' => $popular,
                    ]);

                    foreach ($suburbs as $suburbName => [$postalCode, $suburbLat, $suburbLng]) {
                        // Several cities share a suburb name, so the slug carries the city.
                        Suburb::firstOrCreate(['city_id' => $city->id, 'name' => $suburbName], [
                            'slug' => Str::slug("{$suburbName} {$cityName}"), 'postal_code' => $postalCode, 'latitude' => $suburbLat, 'longitude' => $suburbLng,
                        ]);
                    }
                }
            }
        }

        $aliases = [
            'Joburg' => 'Johannesburg', 'Jozi' => 'Johannesburg', 'JHB' => 'Johannesburg', 'Tshwane' => 'Pretoria', 'PTA' => 'Pretoria', 'CPT' => 'Cape Town',
            'eThekwini' => 'Durban', 'Port Elizabeth' => 'Gqeberha', 'PE' => 'Gqeberha', 'Nelspruit' => 'Mbombela', 'Witbank' => 'eMalahleni', 'PMB' => 'Pietermaritzburg',
            'Grahamstown' => 'Makhanda', 'Queenstown' => 'Komani', 'King William\'s Town' => 'Qonce', 'Uitenhage' => 'Kariega', 'Lydenburg' => 'Mashishing',
            'Pietersburg' => 'Polokwane', 'Mafikeng' => 'Mahikeng', 'Stanger' => 'KwaDukuza', 'Warmbaths' => 'Bela-Bela', 'Potgietersrus' => 'Mokopane', 'Ellisras' => 'Lephalale',
        ];

        foreach ($aliases as $alias => $cityName) {
            $city = City::where('name', $cityName)->firstOrFail();
            LocationAlias::firstOrCreate(['alias' => $alias, 'locatable_type' => $city->getMorphClass(), 'locatable_id' => $city->id]);
        }
    }

    private function disciplines(): void
    {
        $authorities = [
            'HPCSA' => ['Health Professions Council of South Africa', true, 'https://www.hpcsa.co.za', 'https://hpcsaonline.custhelp.com/app/iregister_home', 'For example PS 0123456 or PRC 0012345'],
            'SACSSP' => ['South African Council for Social Service Professions', true, 'https://www.sacssp.co.za', 'https://www.sacssp.co.za', 'For example 10-12345'],
            'SANC' => ['South African Nursing Council', true, 'https://www.sanc.co.za', 'https://www.sanc.co.za', null],
            'AHPCSA' => ['Allied Health Professions Council of South Africa', true, 'https://ahpcsa.co.za', 'https://ahpcsa.co.za', null],
            'ASCHP' => ['Association for Supportive Counsellors and Holistic Practitioners', false, 'https://www.aschp.net', null, null],
            'CCSA' => ['Council for Counsellors in South Africa', false, 'https://www.ccsa.org.za', null, null],
            'COMENSA' => ['Coaches and Mentors of South Africa', false, 'https://www.comensa.org.za', null, null],
        ];

        foreach ($authorities as $abbreviation => [$name, $statutory, $website, $register, $hint]) {
            ProfessionalAuthority::firstOrCreate(['abbreviation' => $abbreviation], [
                'name' => $name, 'is_statutory' => $statutory, 'website' => $website, 'register_url' => $register, 'number_hint' => $hint,
            ]);
        }

        // name, plural, group, protected title, registration required, required authorities, optional authorities, description
        $disciplines = [
            ['Clinical Psychologist', 'Clinical Psychologists', 'Psychology', true, true, ['HPCSA'], [], 'Registered psychologists trained to assess, diagnose and treat mental health conditions.'],
            ['Counselling Psychologist', 'Counselling Psychologists', 'Psychology', true, true, ['HPCSA'], [], 'Registered psychologists who help people with life challenges, relationships and wellbeing.'],
            ['Educational Psychologist', 'Educational Psychologists', 'Psychology', true, true, ['HPCSA'], [], 'Registered psychologists who focus on learning, development and school-related concerns.'],
            ['Industrial Psychologist', 'Industrial Psychologists', 'Psychology', true, true, ['HPCSA'], [], 'Registered psychologists who work with people and organisations in the workplace.'],
            ['Neuropsychologist', 'Neuropsychologists', 'Psychology', true, true, ['HPCSA'], [], 'Registered psychologists who assess and treat the effects of brain injury and illness.'],
            ['Research Psychologist', 'Research Psychologists', 'Psychology', true, true, ['HPCSA'], [], 'Registered psychologists who specialise in research and evaluation.'],
            ['Registered Counsellor', 'Registered Counsellors', 'Counselling', true, true, ['HPCSA'], [], 'HPCSA-registered counsellors who offer short-term support, screening and referral.'],
            ['Psychiatrist', 'Psychiatrists', 'Psychiatry', true, true, ['HPCSA'], [], 'Medical doctors who specialise in mental health and can prescribe medication.'],
            ['Social Worker', 'Social Workers', 'Social Work', true, true, ['SACSSP'], [], 'Registered professionals who support people, families and communities through social and emotional difficulties.'],
            ['Occupational Therapist', 'Occupational Therapists', 'Occupational Therapy', true, true, ['HPCSA'], [], 'Registered therapists who help people take part in daily life, school and work.'],
            ['Arts Therapist', 'Arts Therapists', 'Creative Therapies', true, true, ['HPCSA'], [], 'Registered art, drama, music and dance movement therapists.'],
            ['Psychotherapist', 'Psychotherapists', 'Psychotherapy', true, true, ['HPCSA', 'SACSSP'], ['ASCHP'], 'Practitioners trained in psychotherapy who hold registration with a statutory council.'],
            ['Psychiatric Nurse', 'Psychiatric Nurses', 'Nursing', true, true, ['SANC'], [], 'Registered nurses with specialised mental health training.'],
            ['Relationship and Marriage Counsellor', 'Relationship and Marriage Counsellors', 'Counselling', false, false, [], ['HPCSA', 'SACSSP', 'ASCHP', 'CCSA'], 'Counsellors who focus on couples and relationships. Training and registration vary, so check each profile.'],
            ['Wellness Counsellor', 'Wellness Counsellors', 'Counselling', false, false, [], ['ASCHP', 'CCSA'], 'Counsellors who offer supportive counselling. This is not a statutory registration category.'],
            ['Pastoral Counsellor', 'Pastoral Counsellors', 'Counselling', false, false, [], ['CCSA', 'ASCHP'], 'Counsellors who include faith and spirituality in their work.'],
            ['Life Coach', 'Life Coaches', 'Coaching and Wellness', false, false, [], ['COMENSA'], 'Coaches who help with goals and personal growth. Coaching is not psychotherapy or treatment.'],
            ['Wellness Practitioner', 'Wellness Practitioners', 'Coaching and Wellness', false, false, [], ['AHPCSA', 'ASCHP'], 'Practitioners who offer complementary wellness services. Not a substitute for medical care.'],
        ];

        foreach ($disciplines as $order => [$name, $plural, $group, $protected, $required, $must, $may, $description]) {
            $discipline = Discipline::firstOrCreate(['name' => $name], [
                'plural_name' => $plural, 'group' => $group, 'slug' => Str::slug($plural), 'description' => $description,
                'is_protected_title' => $protected, 'requires_registration' => $required, 'sort_order' => ($order + 1) * 10,
            ]);

            if ($discipline->wasRecentlyCreated) {
                foreach ([...$must, ...$may] as $abbreviation) {
                    $discipline->authorities()->attach(ProfessionalAuthority::where('abbreviation', $abbreviation)->firstOrFail()->id, ['is_required' => in_array($abbreviation, $must, true)]);
                }
            }
        }
    }

    private function taxonomy(): void
    {
        $types = [
            'I' => ['issue', 'Issues and concerns', 'What someone would like help with.'],
            'M' => ['modality', 'Therapy approaches', 'How a therapist works.'],
            'P' => ['population', 'Who it is for', 'The people a therapist works with.'],
            'D' => ['discipline', 'Professional disciplines', 'Fields of professional practice.'],
            'C' => ['context', 'Professional contexts', 'Assessments, workplaces, courts and other settings.'],
        ];
        $ids = [];

        foreach ($types as $letter => [$key, $name, $description]) {
            $ids[$letter] = CategoryType::firstOrCreate(['key' => $key], ['name' => $name, 'description' => $description, 'sort_order' => count($ids) + 1])->id;
        }

        foreach (require __DIR__.'/data/taxonomy.php' as $order => $row) {
            [$name, $letters, $description, $icon] = $row;
            $category = Category::firstOrCreate(['name' => $name], [
                'description' => $description, 'icon' => $icon, 'sort_order' => ($order + 1) * 10, 'is_popular' => $row[4] ?? false,
            ]);

            if ($category->wasRecentlyCreated) {
                $category->types()->sync(array_values(array_intersect_key($ids, array_flip(str_split($letters)))));
            }
        }
    }

    private function people(): void
    {
        $populations = [
            ['Babies and toddlers', 'age', '0 to 3'], ['Children', 'age', '4 to 12'], ['Adolescents', 'age', '13 to 17'], ['Young adults', 'age', '18 to 25'],
            ['Adults', 'age', '26 to 64'], ['Older adults', 'age', '65 and over'], ['Individuals', 'format', null], ['Couples', 'format', null],
            ['Families', 'format', null], ['Groups', 'format', null], ['Organisations', 'format', null],
        ];

        foreach ($populations as $order => [$name, $kind, $range]) {
            ClientPopulation::firstOrCreate(['name' => $name], ['kind' => $kind, 'age_range' => $range, 'sort_order' => $order + 1]);
        }

        $official = ['English', 'isiZulu', 'isiXhosa', 'Afrikaans', 'Sepedi', 'Setswana', 'Sesotho', 'Xitsonga', 'siSwati', 'Tshivenda', 'isiNdebele', 'South African Sign Language'];

        foreach ([...$official, 'Arabic', 'French', 'German', 'Greek', 'Gujarati', 'Hebrew', 'Hindi', 'Portuguese', 'Shona', 'Spanish', 'Swahili', 'Tamil', 'Urdu'] as $order => $name) {
            Language::firstOrCreate(['name' => $name], ['is_official' => in_array($name, $official, true), 'sort_order' => $order + 1]);
        }
    }

    private function medicalAid(): void
    {
        $data = require __DIR__.'/data/medical.php';
        $administrators = [];

        foreach ($data['administrators'] as $name) {
            $administrators[$name] = MedicalSchemeAdministrator::firstOrCreate(['name' => $name])->id;
        }

        $order = 0;

        foreach ($data['detailed'] as $name => [$short, $membership, $popular, $administrator, $aliases, $series, $source]) {
            $scheme = MedicalScheme::firstOrCreate(['name' => $name], [
                'short_name' => $short, 'slug' => Str::slug($short), 'membership_type' => $membership, 'is_popular' => $popular,
                'administrator_id' => $administrator ? $administrators[$administrator] : null,
                'reviewed_on' => $data['reviewed_on'], 'source_url' => $source, 'sort_order' => ++$order,
            ]);

            foreach ($aliases as $alias) {
                $scheme->aliases()->firstOrCreate(['alias' => $alias]);
            }

            $position = 0;

            foreach ($series as $seriesName => $plans) {
                foreach ($plans as $plan) {
                    $scheme->plans()->firstOrCreate(['name' => $plan], [
                        'series' => $seriesName ?: null, 'benefit_year' => 2026, 'reviewed_on' => $data['reviewed_on'], 'sort_order' => ++$position,
                    ]);
                }
            }
        }

        foreach (['open', 'restricted'] as $membership) {
            foreach ($data[$membership] as $name => $short) {
                MedicalScheme::firstOrCreate(['name' => $name], [
                    'short_name' => $short, 'slug' => Str::slug($short), 'membership_type' => $membership, 'reviewed_on' => $data['reviewed_on'],
                    'is_popular' => in_array($short, ['Polmed', 'Bankmed', 'Profmed', 'KeyHealth', 'Sizwe Hosmed', 'Cape Medical Plan'], true),
                ]);
            }
        }

        // Registered from 1 January 2027 and not taking members yet, so it starts switched off.
        MedicalScheme::firstOrCreate(['name' => 'Mint Medical Scheme'], [
            'short_name' => 'Mint', 'slug' => 'mint', 'membership_type' => 'open', 'administrator_id' => $administrators['Kaelo Prime Cure'],
            'effective_from' => '2027-01-01', 'is_active' => false, 'reviewed_on' => $data['reviewed_on'],
            'source_url' => 'https://www.moonstone.co.za/south-africa-gets-its-first-new-medical-scheme-in-20-years/',
        ]);
    }

    /** Fixed by the Public Holidays Act 36 of 1994. A Sunday holiday moves to Monday. */
    private function holidays(): void
    {
        foreach (range((int) now()->format('Y'), (int) now()->format('Y') + 3) as $year) {
            $easter = CarbonImmutable::create($year, 3, 21)->addDays(easter_days($year));
            $dates = [
                "{$year}-01-01" => "New Year's Day", "{$year}-03-21" => 'Human Rights Day', $easter->subDays(2)->format('Y-m-d') => 'Good Friday',
                $easter->addDay()->format('Y-m-d') => 'Family Day', "{$year}-04-27" => 'Freedom Day', "{$year}-05-01" => "Workers' Day",
                "{$year}-06-16" => 'Youth Day', "{$year}-08-09" => "National Women's Day", "{$year}-09-24" => 'Heritage Day',
                "{$year}-12-16" => 'Day of Reconciliation', "{$year}-12-25" => 'Christmas Day', "{$year}-12-26" => 'Day of Goodwill',
            ];

            foreach ($dates as $date => $name) {
                PublicHoliday::firstOrCreate(['date' => $date], ['name' => $name]);
                $day = CarbonImmutable::parse($date);

                if ($day->isSunday()) {
                    PublicHoliday::firstOrCreate(['date' => $day->addDay()->format('Y-m-d')], ['name' => "{$name} (observed)"]);
                }
            }
        }
    }
}
