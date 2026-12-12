<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Carry over only the existing accounts the Filament panel already authorized.
        $emails = config('studydesk.admin_emails', []);
        $owners = DB::table('users')->whereIn(DB::raw('LOWER(email)'), $emails)->pluck('id');
        if (DB::table('users')->exists() && $owners->isEmpty()) {
            throw new RuntimeException('No existing StudyDesk admin matches STUDYDESK_ADMIN_EMAILS. Configure the current owner before migrating.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_super_admin')->default(false);
            $table->timestamp('blocked_at')->nullable();
        });

        DB::table('users')->whereIn('id', $owners)->update(['is_super_admin' => true]);
        DB::table('users')->whereNotIn('id', $owners)->update(['blocked_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_super_admin', 'blocked_at']));
    }
};
