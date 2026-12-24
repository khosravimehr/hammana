<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 identity: one current verification per (user, service) plus an
 * append-only attempt log. Identity data returned by providers (names,
 * father's name) is never stored, only the outcome and provider reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('service', 1);                           // A (national identity) | B (mobile ownership)
            $table->string('status', 20)->default('unverified');  // unverified | pending | verified | failed | error
            // Keyed hash of the national ID (and, for B, the mobile) this result belongs to.
            $table->char('subject_hash', 64)->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('provider_reference', 120)->nullable();
            $table->string('result_code', 60)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedTinyInteger('auto_retries')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('override_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'service']);
            $table->index(['status', 'next_retry_at']);
            $table->index(['service', 'status']);
        });

        Schema::create('identity_verification_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('identity_verification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('service', 1);
            $table->string('trigger', 20);                        // member | auto_retry | admin
            $table->string('outcome', 20);                        // verified | failed | error
            $table->string('result_code', 60)->nullable();
            $table->string('provider', 30);
            $table->string('provider_reference', 120)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'service', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER identity_attempts_no_update BEFORE UPDATE ON identity_verification_attempts FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'identity_verification_attempts is append-only'
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS identity_attempts_no_update');
        }
        Schema::dropIfExists('identity_verification_attempts');
        Schema::dropIfExists('identity_verifications');
    }
};
