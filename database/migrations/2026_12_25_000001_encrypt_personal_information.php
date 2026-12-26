<?php

use App\Services\PersonalDataEncrypter;
use App\Support\BlindIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes room for encrypted values and encrypts what is already stored. Email
 * addresses also get a keyed fingerprint, for signing in and unique checks.
 */
return new class extends Migration
{
    /** @var array<string, array<string, bool>> Table, then column and whether it may be empty. */
    private const COLUMNS = [
        'users' => ['name' => false, 'first_name' => false, 'last_name' => false, 'email' => false, 'phone' => true],
        'notifications' => ['data' => false],
        'enquiries' => ['name' => false, 'email' => false, 'phone' => true],
        'bookings' => ['first_name' => false, 'last_name' => false, 'email' => false, 'phone' => false, 'cancellation_reason' => true],
        'booking_status_history' => ['note' => true],
        'booking_reschedule_requests' => ['reason' => true],
        'waiting_list_entries' => ['name' => false, 'email' => false, 'phone' => true],
        'newsletter_subscribers' => ['email' => false],
        'contact_messages' => ['name' => false, 'email' => false, 'subject' => false, 'message' => false],
        'data_subject_requests' => ['name' => false, 'email' => false, 'outcome' => true],
        'consent_records' => ['email' => false, 'ip_address' => true],
        'audit_logs' => ['summary' => true, 'changes' => true, 'ip_address' => true],
        'invoices' => ['billed_to' => false, 'billed_email' => false],
        'calendar_integrations' => ['account_email' => true],
        'calendar_sync_events' => ['message' => true],
        'therapist_calendar_blocks' => ['reason' => true],
        'therapist_availability_exceptions' => ['reason' => true],
        'therapists' => ['telephone' => true, 'whatsapp' => true],
        'practice_locations' => ['street_address' => true, 'building' => true, 'floor_suite' => true, 'postal_code' => true, 'telephone' => true, 'directions' => true],
        'professional_memberships' => ['membership_number' => true],
        'therapist_verifications' => ['message_to_therapist' => true, 'internal_notes' => true],
        'therapist_verification_documents' => ['original_name' => false, 'sha256' => false],
        'therapist_reviews' => ['display_name' => false, 'body' => false, 'response' => true, 'dispute_reason' => true],
        'review_reports' => ['reason' => false],
        'subscription_history' => ['note' => true],
        'entitlement_overrides' => ['reason' => false],
    ];

    public function up(): void
    {
        // The new keys come first: MySQL keeps an index that a foreign key still needs.
        foreach (self::COLUMNS as $table => $columns) {
            if (isset($columns['email'])) {
                Schema::table($table, function (Blueprint $blueprint) use ($table): void {
                    $blueprint->char('email_hash', 64)->nullable()->after('email');

                    match ($table) {
                        'users', 'newsletter_subscribers' => $blueprint->unique('email_hash'),
                        'waiting_list_entries' => $blueprint->unique(['therapist_id', 'email_hash']),
                        default => $blueprint->index('email_hash'),
                    };
                });
            }
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropUnique(['email']));
        Schema::table('newsletter_subscribers', fn (Blueprint $table) => $table->dropUnique(['email']));
        Schema::table('waiting_list_entries', fn (Blueprint $table) => $table->dropUnique(['therapist_id', 'email']));

        foreach (['enquiries', 'bookings', 'consent_records'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropIndex(['email']));
        }

        $encrypter = new PersonalDataEncrypter;

        foreach (self::COLUMNS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column => $isNullable) {
                    $table->text($column)->nullable($isNullable)->change();
                }
            });
            $encrypter->table($name, array_keys($columns));
        }

        $encrypter->documents();

        DB::table('enquiries')->select(['id', 'fingerprint'])->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('enquiries')->where('id', $row->id)->update(['fingerprint' => BlindIndex::of($row->fingerprint)]);
            }
        });

        // Reset links are stored under the fingerprint from now on. The old ones last an hour.
        DB::table('password_reset_tokens')->delete();
    }

    public function down(): void
    {
        throw new RuntimeException('Personal information stays encrypted. To go back, restore the backup made before this migration.');
    }
};
