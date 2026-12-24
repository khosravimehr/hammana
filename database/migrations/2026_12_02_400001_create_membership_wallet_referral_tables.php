<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: package and membership periods, purchases, the Rial wallet ledger,
 * gateway payments, referrals and referral rewards. Money is unsigned bigint Rials.
 * wallet_transactions and referral_rewards are append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_packages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->unsignedBigInteger('price_rial');
            $table->unsignedInteger('credits');
            $table->unsignedSmallInteger('validity_days');
            $table->boolean('credits_expire')->default(true);   // paid credits end with the package period
            $table->boolean('is_active')->default(false);       // exactly one active version at a time
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('source', 20);                       // trial | package | referral_reward | admin
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamp('revoked_at')->nullable();        // e.g. a refunded purchase
            $table->string('note', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'ends_at']);
            $table->unique(['user_id', 'source', 'source_type', 'source_id'], 'memberships_source_unique');
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('balance')->default(0);  // cache of the ledger
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                         // deposit | purchase | refund | withdrawal | adjust
            $table->bigInteger('amount');                       // signed Rials
            $table->unsignedBigInteger('balance_after');
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 120)->unique();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['wallet_id', 'id']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 20);                      // deposit | purchase
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->unsignedBigInteger('amount_rial');
            $table->string('gateway', 30);
            // created | redirected | paid | failed | cancelled | expired
            $table->string('status', 20)->default('created');
            $table->string('authority', 120)->nullable();
            $table->string('gateway_ref', 120)->nullable();
            $table->string('card_mask', 30)->nullable();
            $table->string('failure_code', 60)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['gateway', 'authority']);
            $table->index(['user_id', 'id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('membership_purchases', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_package_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('price_rial');
            // awaiting_payment | completed | cancelled | refunded
            $table->string('status', 20);
            $table->foreignId('payment_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('membership_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('credit_lot_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('refund_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->char('invitee_mobile_hash', 64);
            $table->string('invitee_mobile_masked', 20);
            // Hash while the invitation is live (not rejected): one live invitation per mobile.
            $table->char('active_key', 64)->nullable()->unique();
            $table->foreignId('invitee_user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('invited');   // invited | registered | qualified | rejected
            $table->string('rejection_reason', 60)->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->unsignedBigInteger('referral_reward_id')->nullable();
            $table->timestamps();

            $table->index(['referrer_id', 'status']);
            $table->index('invitee_mobile_hash');
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('referrals_count');
            $table->unsignedSmallInteger('days');   // the membership period points back via memberships.source_id
            $table->timestamp('created_at')->useCurrent();

            $table->index('user_id');
        });

        if (DB::getDriverName() === 'mysql') {
            foreach (['wallet_transactions', 'referral_rewards'] as $t) {
                DB::unprepared("CREATE TRIGGER {$t}_no_update BEFORE UPDATE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
                DB::unprepared("CREATE TRIGGER {$t}_no_delete BEFORE DELETE ON {$t} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$t} is append-only'");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['wallet_transactions', 'referral_rewards'] as $t) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_update");
                DB::unprepared("DROP TRIGGER IF EXISTS {$t}_no_delete");
            }
        }
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('membership_purchases');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('membership_packages');
    }
};
