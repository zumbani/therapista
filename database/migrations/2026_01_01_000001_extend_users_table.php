<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('first_name', 100)->default('')->after('name');
            $table->string('last_name', 100)->default('')->after('first_name');
            $table->string('phone', 30)->nullable()->after('email');
            $table->string('account_type', 20)->default('client')->index()->after('phone');
            $table->string('status', 20)->default('active')->index()->after('account_type');
            $table->timestamp('last_login_at')->nullable();
            $table->softDeletes();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        // One row per user, topic and channel. A missing row means the default applies.
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 50);
            $table->string('channel', 20);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['user_id', 'topic', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['first_name', 'last_name', 'phone', 'account_type', 'status', 'last_login_at']);
        });
    }
};
