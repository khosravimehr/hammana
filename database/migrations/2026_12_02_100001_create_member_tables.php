<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 members: locations, member profiles, configurable profile attributes,
 * profile photos and linked social (OAuth) accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provinces', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('province_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->boolean('is_capital')->default(false);

            $table->unique(['province_id', 'name']);
        });

        Schema::create('member_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('gender', 10)->nullable();            // male | female
            $table->date('birth_date')->nullable();
            // Encrypted (Laravel encrypter); duplicates are detected through the keyed hash.
            $table->text('national_id')->nullable();
            $table->char('national_id_hash', 64)->nullable()->unique();
            $table->string('marital_status', 20)->nullable();    // single | divorced | widowed
            $table->unsignedSmallInteger('height_cm')->nullable();
            $table->foreignId('province_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->nullOnDelete();
            $table->string('education', 20)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->text('lifestyle')->nullable();
            $table->text('expectations')->nullable();
            $table->text('bio')->nullable();
            $table->string('photo_visibility', 30)->default('verified_members');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            // Discovery filters (Phase 3).
            $table->index(['gender', 'completed_at']);
            $table->index('birth_date');
        });

        Schema::create('profile_attributes', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('label', 120);
            $table->string('type', 20);                           // text | textarea | number | select | multiselect | boolean
            $table->json('options')->nullable();                  // [{value, label}] for select types
            $table->string('help_text', 255)->nullable();
            $table->integer('min')->nullable();
            $table->integer('max')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('visible_to_members')->default(true); // false: only the owner and staff see it
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('profile_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_attribute_id')->constrained()->restrictOnDelete();
            $table->json('value');
            $table->timestamps();

            $table->unique(['user_id', 'profile_attribute_id']);
        });

        Schema::create('profile_photos', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();                       // public identifier; ids are never exposed
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 30);
            $table->string('path', 255)->nullable();              // NULL once the file is deleted
            $table->string('thumb_path', 255)->nullable();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('size_bytes');
            $table->string('status', 20)->default('pending');     // pending | approved | rejected | replaced | removed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_user_id', 191);
            $table->string('email', 191)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
        Schema::dropIfExists('profile_photos');
        Schema::dropIfExists('profile_attribute_values');
        Schema::dropIfExists('profile_attributes');
        Schema::dropIfExists('member_profiles');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('provinces');
    }
};
