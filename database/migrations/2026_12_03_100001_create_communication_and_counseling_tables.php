<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: conversations and messages, editable notification templates, family
 * participation with consent history, and counseling (centers, counselors, cases,
 * consents, notes). Message bodies and counseling notes are encrypted at rest.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── Messaging ─────────────────────────────────────────────────────
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('introduction_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_a_id')->constrained('users')->cascadeOnDelete();   // lower user id
            $table->foreignId('user_b_id')->constrained('users')->cascadeOnDelete();   // higher user id
            $table->string('status', 20)->default('open');                             // open | closed
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['user_a_id', 'last_message_at']);
            $table->index(['user_b_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');                       // encrypted
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['conversation_id', 'id']);
            $table->index(['conversation_id', 'sender_id', 'read_at']);
        });

        // ── Notification templates (overrides of config/zaryab-sms.php) ───
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('sms_text');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
        });

        // ── Family participation ──────────────────────────────────────────
        Schema::create('family_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // the relative's account
            $table->string('name', 80);
            $table->string('relation', 20);                       // mother | father | sibling | other
            $table->char('mobile_hash', 64);
            $table->string('mobile_masked', 20);
            $table->char('token_hash', 64)->unique();             // invitation link token (hashed)
            $table->string('status', 20)->default('invited');     // invited | active | revoked
            $table->json('permissions');                          // granted sections
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('family_permission_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_participant_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30);                          // invited | accepted | permissions_changed | revoked
            $table->json('permissions');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('family_participant_id');
        });

        // ── Counseling ────────────────────────────────────────────────────
        Schema::create('counseling_centers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 300)->nullable();
            $table->string('phone', 30)->nullable();              // public business phone
            $table->string('license_no', 60)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('counselors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('counseling_center_id')->constrained()->restrictOnDelete();
            $table->boolean('is_manager')->default(false);        // center manager
            $table->string('title', 60)->nullable();              // e.g. دکتر
            $table->string('specialty', 150)->nullable();
            $table->text('qualifications')->nullable();
            $table->string('license_no', 60)->nullable();
            $table->text('bio')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('counseling_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('counseling_center_id')->constrained()->restrictOnDelete();
            $table->foreignId('counselor_id')->nullable()->constrained()->nullOnDelete();
            // awaiting_consent | requested | accepted | in_progress | completed | declined | cancelled
            $table->string('status', 20);
            $table->string('topic', 30);
            $table->text('member_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('appointment_at')->nullable();
            $table->string('appointment_mode', 20)->nullable();   // in_person | phone | online
            $table->string('status_note', 500)->nullable();
            $table->timestamps();

            $table->index(['member_id', 'status']);
            $table->index(['counseling_center_id', 'status']);
            $table->index(['counselor_id', 'status']);
        });

        Schema::create('counseling_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counseling_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->json('scope');                                // shared sections
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();

            $table->index(['counseling_case_id', 'revoked_at']);
        });

        Schema::create('counseling_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counseling_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');                                 // encrypted
            $table->timestamp('created_at')->useCurrent();

            $table->index('counseling_case_id');
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (['family_permission_events', 'counseling_notes'] as $t) {
                DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
                DB::unprepared("CREATE TRIGGER {$t}_no_delete BEFORE DELETE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['family_permission_events', 'counseling_notes'] as $t) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_update");
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_delete");
            }
        }
        foreach (['counseling_notes', 'counseling_consents', 'counseling_cases', 'counselors', 'counseling_centers',
            'family_permission_events', 'family_participants', 'notification_templates', 'messages', 'conversations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
