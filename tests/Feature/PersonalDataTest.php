<?php

namespace Tests\Feature;

use App\Console\Commands\EncryptPersonalData;
use App\Logging\RedactingFormatter;
use App\Models\Booking;
use App\Models\Enquiry;
use App\Models\Therapist;
use App\Models\User;
use App\Services\DocumentVault;
use App\Services\HealthCheck;
use App\Services\PersonalDataEncrypter;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Support\BuildsForms;
use Tests\TestCase;

class PersonalDataTest extends TestCase
{
    use BuildsForms;

    /**
     * Columns with a personal-sounding name that hold nothing private. A new
     * column that is neither here nor encrypted fails the test below.
     */
    private const PUBLIC_COLUMNS = [
        // Published on the profile and searched there.
        'therapists.display_name', 'therapists.gender', 'therapists.show_telephone', 'therapists.show_whatsapp', 'practice_locations.hide_address', 'practice_locations.accessibility_notes',
        // Fingerprints, dates and switches.
        'users.email_verified_at', 'password_reset_tokens.email', 'service_modes.offers_telephone', 'enquiry_messages.emailed_at', 'enquiry_messages.email_failed_at',
        // Database sessions are not used; Redis holds them, encrypted.
        'sessions.ip_address',
        // The payment company's own wording, such as "Declined".
        'payment_transactions.message',
        // Bylines of published articles.
        'blog_posts.author_name',
    ];

    public function test_nothing_people_type_can_be_read_in_the_database_or_on_disk(): void
    {
        Storage::fake(DocumentVault::DISK);
        $this->travelTo($this->openDay('08:00')->subDays(7));
        $therapist = Therapist::factory()->listed()->create();
        $therapist->bookingSettings()->updateOrCreate([], ['waiting_list_enabled' => true]);
        $person = ['name' => 'Zanele Qwabe', 'email' => 'zanele.qwabe@example.com', 'phone' => '083 765 4321'];

        $this->post('/register', [
            'account_type' => 'client', 'first_name' => 'Zanele', 'last_name' => 'Qwabe', 'email' => $person['email'], 'phone' => $person['phone'],
            'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery', 'terms' => true, 'privacy' => true,
        ])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/forgot-password', ['email' => $person['email']])->assertSessionHasNoErrors();
        $this->post("/therapists/{$therapist->slug}/book", $this->bookingInput($therapist, ['first_name' => 'Zanele', 'last_name' => 'Qwabe', 'email' => $person['email'], 'phone' => $person['phone'], 'message' => 'My private worry']))->assertSessionHasNoErrors();
        $this->post("/therapists/{$therapist->slug}/enquiries", $this->human([...$person, 'contact_method' => 'email', 'message' => 'My private worry, in more words.', 'consent' => true]))->assertSessionHasNoErrors();
        $this->actingAs($therapist->user)->post('/practice/enquiries/'.Enquiry::firstOrFail()->uuid.'/replies', ['body' => 'Zanele, about your private worry'])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post("/therapists/{$therapist->slug}/waiting-list", $this->human([...$person, 'consent' => true]))->assertSessionHasNoErrors();
        $this->post('/contact', $this->human([...$person, 'subject' => 'About my private worry', 'message' => 'My private worry, once more.']))->assertSessionHasNoErrors();
        $this->post('/newsletter', $this->human(['email' => $person['email'], 'consent' => true]))->assertSessionHasNoErrors();
        $this->post('/privacy-requests', $this->human([...$person, 'type' => 'access', 'details' => 'My private worry']))->assertSessionHasNoErrors();
        app(DocumentVault::class)->store($therapist, UploadedFile::fake()->createWithContent('Zanele Qwabe.pdf', "%PDF-1.4\nZanele Qwabe\n"), 'registration_certificate');
        app(DocumentVault::class)->download($therapist->documents()->firstOrFail(), User::factory()->create(['first_name' => 'Zanele', 'last_name' => 'Qwabe']));
        $booking = Booking::firstOrFail();
        $this->actingAs($therapist->user)->post("/practice/bookings/{$booking->reference}", ['action' => 'cancel', 'reason' => 'Zanele asked for my private worry'])->assertSessionHasNoErrors();

        foreach (['bookings', 'enquiries', 'enquiry_messages', 'waiting_list_entries', 'contact_messages', 'newsletter_subscribers', 'data_subject_requests', 'consent_records', 'notifications', 'password_reset_tokens'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), "{$table} should have been written to");
        }

        foreach (Schema::getTableListing(schema: DB::getDatabaseName(), schemaQualified: false) as $table) {
            $stored = (string) json_encode(DB::table($table)->get(), JSON_UNESCAPED_SLASHES);

            foreach (['zanele', 'qwabe', '765 4321', 'private worry', '127.0.0.1'] as $trace) {
                $this->assertStringNotContainsStringIgnoringCase($trace, $stored, "Readable in {$table}");
            }
        }

        foreach (Storage::disk(DocumentVault::DISK)->allFiles() as $file) {
            $this->assertStringNotContainsString('Zanele', (string) Storage::disk(DocumentVault::DISK)->get($file));
        }
    }

    public function test_every_personal_column_is_encrypted_and_new_ones_cannot_be_forgotten(): void
    {
        $this->seed(DemoSeeder::class);
        $encrypted = EncryptPersonalData::columns();

        foreach ($encrypted as $table => $columns) {
            foreach (DB::table($table)->get($columns) as $row) {
                foreach ((array) $row as $column => $value) {
                    $this->assertTrue($value === null || Encrypter::appearsEncrypted($value), "{$table}.{$column}");
                }
            }
        }

        foreach (Schema::getTableListing(schema: DB::getDatabaseName(), schemaQualified: false) as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                if (preg_match('/email|phone|whatsapp|first_name|last_name|display_name|author_name|birth|gender|id_number|address|ip_address|_notes$|^message$/', $column) === 1 && ! str_ends_with($column, '_hash')) {
                    $isKnown = in_array($column, $encrypted[$table] ?? [], true) || in_array("{$table}.{$column}", self::PUBLIC_COLUMNS, true);
                    $this->assertTrue($isKnown, "{$table}.{$column} looks personal. Encrypt it (see docs/SECURITY.md) or list it as public.");
                }
            }
        }
    }

    public function test_an_encrypted_email_can_still_be_found_and_used_once(): void
    {
        $user = User::factory()->create(['email' => 'Nandi@Example.com']);

        $this->assertTrue(User::where('email', 'nandi@example.com')->firstOrFail()->is($user));
        $this->assertTrue(User::where(['email' => 'NANDI@example.com', 'status' => 'active'])->firstOrFail()->is($user));
        $this->assertTrue(User::where('id', 0)->orWhere('email', 'nandi@example.com')->firstOrFail()->is($user));
        $this->assertArrayNotHasKey('email_hash', $user->toArray());

        $this->post('/register', [
            'account_type' => 'client', 'first_name' => 'A', 'last_name' => 'B', 'email' => 'nandi@example.com',
            'password' => 'correct horse battery', 'password_confirmation' => 'correct horse battery', 'terms' => true, 'privacy' => true,
        ])->assertSessionHasErrors(['email' => 'The email has already been taken.']);
    }

    public function test_queries_the_database_cannot_answer_fail_instead_of_finding_nothing(): void
    {
        $attempts = [
            fn () => User::where('phone', '082')->get(),
            fn () => User::where('email', 'like', '%a%')->get(),
            fn () => User::query()->whereLike('name', '%a%')->get(),
            fn () => User::query()->orderBy('name')->get(),
            fn () => Booking::query()->whereIn('email', ['a@example.com'])->get(),
            fn () => Booking::query()->update(['email' => 'a@example.com']),
        ];

        foreach ($attempts as $number => $attempt) {
            try {
                $attempt();
                $this->fail("Attempt {$number} should not be allowed.");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_staff_can_still_search(): void
    {
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::factory()->staff()->create(['first_name' => 'Searching', 'last_name' => 'Person']));
        $total = fn (string $url, string $prop) => $this->get($url)->assertOk()->viewData('page')['props'][$prop]['total'];

        $this->assertSame(1, $total('/admin/therapists?q=pending@exam', 'therapists'));
        $this->assertSame(0, $total('/admin/therapists?q=nobody@exam', 'therapists'));
        $this->assertGreaterThan(0, $total('/admin/bookings?q=Client@example.com', 'bookings'));
        $this->get('/admin/audit?q=searching')->assertOk();
    }

    public function test_changing_the_key_keeps_everything_readable(): void
    {
        Storage::fake(DocumentVault::DISK);
        $user = User::factory()->withTwoFactor()->create(['email' => 'nandi@example.com', 'phone' => '083 765 4321']);
        $therapist = Therapist::factory()->create();
        $document = app(DocumentVault::class)->store($therapist, UploadedFile::fake()->createWithContent('id.pdf', "%PDF-1.4\n"), 'registration_certificate');
        $oldKey = Crypt::getKey();

        $this->useKeys($newKey = random_bytes(32), [$oldKey]);
        $this->assertTrue(User::where('email', 'nandi@example.com')->firstOrFail()->is($user), 'Sign-in works before the command has run.');
        $this->actingAs($user->refresh())->patch('/settings/profile', ['first_name' => 'New', 'last_name' => 'Name', 'email' => 'nandi@example.com', 'phone' => '083 765 4321'])->assertSessionHasNoErrors();
        $this->assertNotNull($user->refresh()->email_verified_at, 'Saving an unchanged address does not ask for it to be confirmed again.');

        $this->artisan('privacy:encrypt')->assertSuccessful();
        $this->useKeys($newKey, []);

        $this->assertSame('083 765 4321', User::where('email', 'nandi@example.com')->firstOrFail()->phone);
        $this->assertSame('secret', decrypt($user->refresh()->two_factor_secret));
        $this->assertSame("%PDF-1.4\n", $this->actingAs($therapist->user->refresh())->get("/documents/{$document->uuid}")->assertOk()->streamedContent());
        $this->assertSame(0, app(PersonalDataEncrypter::class)->documents(), 'A second run has nothing to do.');
    }

    public function test_older_plain_records_are_encrypted_and_an_unknown_key_stops_the_work(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['name' => 'Plain Person', 'email' => 'plain@example.com', 'email_hash' => null, 'phone' => null]);

        $this->assertSame(1, app(PersonalDataEncrypter::class)->table('users', ['name', 'email', 'phone']));
        $found = User::where('email', 'plain@example.com')->firstOrFail();
        $this->assertSame(['Plain Person', null], [$found->name, $found->phone]);

        $this->useKeys(random_bytes(32), []);
        $before = DB::table('users')->where('id', $user->id)->value('name');
        rescue(fn () => app(PersonalDataEncrypter::class)->table('users', ['name']), fn () => $this->addToAssertionCount(1), report: false);
        $this->assertSame($before, DB::table('users')->where('id', $user->id)->value('name'));
    }

    public function test_signing_out_clears_the_encrypted_browser_history(): void
    {
        $this->assertTrue($this->get('/')->viewData('page')['encryptHistory'] ?? false);
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');
        $this->assertTrue($this->get('/')->viewData('page')['clearHistory'] ?? false);
    }

    public function test_logs_leave_out_contact_details(): void
    {
        $line = RedactingFormatter::redact('Mail to nandi.k@example.co.za or nandi%40example.com, call 082 123 4567, +27821234567. Booking 20270302 at 2027-03-02 10:00:00, id 1234567890123.');

        $this->assertSame('Mail to [email] or [email], call [phone], [phone]. Booking 20270302 at 2027-03-02 10:00:00, id 1234567890123.', $line);
    }

    public function test_the_health_page_reports_missing_protection(): void
    {
        config(['app.url' => 'https://therapista.co.za', 'app.debug' => false, 'session.encrypt' => true, 'session.secure' => true, 'backup.backup.password' => null]);
        $check = fn () => collect(app(HealthCheck::class)->run())->firstWhere('name', 'Encryption');

        $this->assertStringContainsString('BACKUP_ARCHIVE_PASSWORD', $check()['detail']);
        config(['backup.backup.password' => 'long password']);
        $this->assertTrue($check()['ok'], $check()['detail']);
    }

    /** @param list<string> $previous */
    private function useKeys(string $key, array $previous): void
    {
        $this->app->instance('encrypter', (new Encrypter($key, config('app.cipher')))->previousKeys($previous));
        Crypt::clearResolvedInstances();
        Model::encryptUsing(null);
    }
}
