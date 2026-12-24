<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: moderation (warnings, restrictions), account deactivation/deletion,
 * legal re-consent, provider settings and message redaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('message', 1000);                     // shown to the member
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'acknowledged_at']);
        });

        Schema::create('member_restrictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);                          // introductions | messaging | hidden
            $table->string('reason', 500);                        // internal, staff only
            $table->timestamp('ends_at')->nullable();             // null = until lifted
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lift_note', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type', 'lifted_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            // self | staff — who deactivated the account (self-deactivation is undone by signing in).
            $table->string('deactivated_by', 10)->nullable()->after('suspension_reason');
            $table->timestamp('deactivated_at')->nullable()->after('deactivated_by');
            $table->timestamp('deletion_requested_at')->nullable()->after('deactivated_at');
            $table->timestamp('deletion_due_at')->nullable()->index()->after('deletion_requested_at');
            $table->timestamp('anonymised_at')->nullable()->after('deletion_due_at');
        });

        Schema::table('legal_documents', function (Blueprint $table) {
            // Material change: members must accept this version before continuing.
            $table->boolean('requires_reconsent')->default(false)->after('body');
            $table->string('change_summary', 500)->nullable()->after('requires_reconsent');
        });

        Schema::table('messages', function (Blueprint $table) {
            // Set when the sender's account was deleted and the text was wiped.
            $table->timestamp('redacted_at')->nullable()->after('read_at');
        });

        // Provider credentials and options edited in the admin panel (values encrypted at rest).
        Schema::create('provider_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();               // config path, e.g. zaryab.sms.kavenegar.api_key
            $table->text('value');                                // encrypted
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_settings');
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn('redacted_at'));
        Schema::table('legal_documents', fn (Blueprint $t) => $t->dropColumn(['requires_reconsent', 'change_summary']));
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['deletion_due_at']);
            $table->dropColumn(['deactivated_by', 'deactivated_at', 'deletion_requested_at', 'deletion_due_at', 'anonymised_at']);
        });
        Schema::dropIfExists('member_restrictions');
        Schema::dropIfExists('member_warnings');
    }
};
