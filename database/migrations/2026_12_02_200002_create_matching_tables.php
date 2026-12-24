<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 3 matching and discovery: rules, the pair compatibility cache, favorites,
 * blocks, reports, and public profile handles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table) {
            // Opaque handle for profile URLs; user ids are never exposed to members.
            $table->string('public_id', 16)->nullable()->unique()->after('user_id');
            // Touched whenever data used by matching changes (profile, attributes, answers).
            $table->timestamp('matching_updated_at')->nullable()->after('completed_at');
        });

        foreach (DB::table('member_profiles')->whereNull('public_id')->pluck('id') as $id) {
            DB::table('member_profiles')->where('id', $id)->update(['public_id' => Str::lower(Str::random(12)), 'matching_updated_at' => now()]);
        }

        Schema::table('profile_attributes', function (Blueprint $table) {
            $table->boolean('is_filterable')->default(false)->after('visible_to_members');
        });

        Schema::create('matching_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('kind', 20);                         // mandatory | weighted
            $table->unsignedTinyInteger('weight')->default(1);  // 1–10, weighted rules only
            // equal | overlap | in_set | in_range | near
            $table->string('comparison', 20);
            // Viewer side ("what I want / what I am"): question:{key} | profile:{field} | attribute:{key}
            $table->string('left_source', 80);
            // Candidate side ("what they are")
            $table->string('right_source', 80);
            $table->unsignedSmallInteger('tolerance')->nullable(); // for "near"
            $table->string('explanation', 200);                 // shown when this factor matches well
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Cache of directional pair results (viewer → candidate). Internal only.
        Schema::create('compatibility_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->nullable();   // 0–100; NULL = not enough information
            $table->boolean('mandatory_ok');
            $table->json('factors');
            $table->char('signature', 40);
            $table->timestamp('computed_at');

            $table->unique(['user_id', 'candidate_id']);
            $table->index(['user_id', 'mandatory_ok', 'score']);
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'target_id']);
        });

        Schema::create('blocked_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'blocked_user_id']);
            $table->index('blocked_user_id');
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 30);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open');      // open | resolved | dismissed
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['reported_user_id', 'status']);
            $table->index(['reporter_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('blocked_members');
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('compatibility_results');
        Schema::dropIfExists('matching_rules');
        Schema::table('profile_attributes', fn (Blueprint $t) => $t->dropColumn('is_filterable'));
        Schema::table('member_profiles', function (Blueprint $table) {
            $table->dropUnique(['public_id']);
            $table->dropColumn(['public_id', 'matching_updated_at']);
        });
    }
};
