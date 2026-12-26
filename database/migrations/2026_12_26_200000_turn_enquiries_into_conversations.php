<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Replies on both sides, and whether each side has read the latest one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiry_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_from_client');
            $table->text('body');
            // Set for a therapist's reply, which is also sent by email.
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('email_failed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('enquiries', function (Blueprint $table) {
            $table->boolean('therapist_unread')->default(true)->after('read_at');
            $table->boolean('client_unread')->default(false)->after('therapist_unread');
            $table->timestamp('last_message_at')->nullable()->after('client_unread');
            $table->index(['therapist_id', 'last_message_at']);
            $table->index(['therapist_id', 'therapist_unread']);
            $table->index(['user_id', 'client_unread']);
        });

        DB::table('enquiries')->update(['last_message_at' => DB::raw('created_at'), 'updated_at' => DB::raw('updated_at')]);
        DB::table('enquiries')->where('status', '!=', 'new')->update(['therapist_unread' => false]);
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            // The foreign keys need an index of their own again before these can go.
            $table->index('therapist_id');
            $table->index('user_id');
            $table->dropIndex(['therapist_id', 'last_message_at']);
            $table->dropIndex(['therapist_id', 'therapist_unread']);
            $table->dropIndex(['user_id', 'client_unread']);
            $table->dropColumn(['therapist_unread', 'client_unread', 'last_message_at']);
        });
        Schema::dropIfExists('enquiry_messages');
    }
};
