<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 questionnaires. Questions and options are deactivated, never deleted,
 * so historical answers keep their meaning. Option values are stable keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaires', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('questionnaire_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_id')->constrained()->restrictOnDelete();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_category_id')->constrained()->restrictOnDelete();
            $table->string('key', 60)->unique();                 // stable identifier used by matching rules and seeds
            $table->string('text', 300);
            $table->string('help_text', 300)->nullable();
            // single | select | multiple | boolean | number | date | text | range
            $table->string('type', 20);
            $table->integer('min')->nullable();
            $table->integer('max')->nullable();
            $table->string('unit', 30)->nullable();               // e.g. سال، سانتی‌متر
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('affects_matching')->default(false);
            $table->boolean('is_public')->default(false);         // shown on the member's profile to others
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedInteger('version')->default(1);       // bumped when the type or options change meaningfully
            $table->timestamps();

            $table->index(['questionnaire_category_id', 'is_active', 'sort_order']);
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->string('value', 60);
            $table->string('label', 150);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['question_id', 'value']);
        });

        Schema::create('member_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->json('value');
            $table->unsignedInteger('question_version')->default(1);
            $table->timestamp('answered_at');
            $table->timestamps();

            $table->unique(['user_id', 'question_id']);
            $table->index('question_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_answers');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('questionnaire_categories');
        Schema::dropIfExists('questionnaires');
    }
};
