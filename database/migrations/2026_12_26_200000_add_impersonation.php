<?php

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/** Administrators can sign in as a therapist, and the audit log keeps who it really was. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('impersonator_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
        });

        // A new site gets its permissions from the seeder. A running one needs this one added.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $administrator = RoleModel::where('name', Role::Administrator->value)->first();

        if ($administrator !== null) {
            $administrator->givePermissionTo(PermissionModel::findOrCreate(Permission::ImpersonateTherapists->value, 'web'));
        }
    }

    public function down(): void
    {
        PermissionModel::where('name', Permission::ImpersonateTherapists->value)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('impersonator_id'));
    }
};
