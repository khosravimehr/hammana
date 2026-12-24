<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: introduction credit ledger and introduction requests.
 * credit_transactions and introduction_state_histories are append-only (model guards
 * plus MySQL triggers). credit_accounts.balance is a cache of the ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('balance')->default(0);   // spendable credits (non-expired lots)
            $table->timestamps();
        });

        Schema::create('credit_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_account_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);                         // trial | paid | admin | referral | refund
            $table->unsignedInteger('amount');
            $table->unsignedInteger('remaining');
            $table->timestamp('expires_at')->nullable();
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['credit_account_id', 'remaining', 'expires_at']);
            $table->index(['expires_at', 'remaining']);
        });

        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                         // grant | debit | refund | expire | adjust
            $table->integer('amount');                          // signed
            $table->unsignedInteger('balance_after');
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 120)->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['credit_account_id', 'id']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('introduction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            // pending | accepted | rejected | cancelled | expired | withdrawn | closed
            $table->string('status', 20)->default('pending');
            // "minId:maxId" while pending or accepted, NULL otherwise: the unique index makes a
            // second active request between the same two members impossible, in either direction.
            $table->string('active_pair_key', 41)->nullable()->unique();
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 300)->nullable();
            $table->boolean('mutual')->default(false);          // accepted through the mutual-request rule
            $table->foreignId('sender_credit_tx_id')->nullable()->constrained('credit_transactions')->nullOnDelete();
            $table->foreignId('recipient_credit_tx_id')->nullable()->constrained('credit_transactions')->nullOnDelete();
            $table->timestamps();

            $table->index(['sender_id', 'status']);
            $table->index(['recipient_id', 'status']);
            $table->index(['status', 'expires_at']);
            $table->index(['sender_id', 'created_at']);
            $table->index(['sender_id', 'recipient_id', 'status']);
        });

        Schema::create('introduction_state_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('introduction_request_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('introduction_request_id');
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (['credit_transactions', 'introduction_state_histories'] as $t) {
                DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
                DB::unprepared("CREATE TRIGGER {$t}_no_delete BEFORE DELETE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['credit_transactions', 'introduction_state_histories'] as $t) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_update");
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_delete");
            }
        }
        Schema::dropIfExists('introduction_state_histories');
        Schema::dropIfExists('introduction_requests');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('credit_lots');
        Schema::dropIfExists('credit_accounts');
    }
};
