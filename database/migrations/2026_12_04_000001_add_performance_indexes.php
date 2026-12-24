<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 performance review (docs/PERFORMANCE.md): indexes found with EXPLAIN on a
 * 5,000-member synthetic dataset.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Discovery reads active members by most recent login and stops at the candidate cap:
            // a backward index scan instead of sorting every member.
            $table->index(['status', 'last_login_at', 'id'], 'users_status_last_login_index');
        });

        Schema::table('identity_verifications', function (Blueprint $table) {
            // "Fully verified" counts group verified rows by member: covering index, no table reads.
            $table->index(['status', 'user_id', 'service'], 'identity_verifications_status_user_index');
        });
    }

    public function down(): void
    {
        Schema::table('identity_verifications', fn (Blueprint $table) => $table->dropIndex('identity_verifications_status_user_index'));
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex('users_status_last_login_index'));
    }
};
