<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counseling centers: self-registration, documents, approval, schedules and appointments
 * (docs/COUNSELING-DESIGN.md). Extends the existing tables and keeps their data:
 *  - centers: is_active → status (approved | suspended)
 *  - counselors: names copied from the account, status approved, is_manager → center users
 *  - cases: appointment_at/appointment_mode → counseling_appointments (confirmed)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('counseling_centers', function (Blueprint $table) {
            // draft | submitted | under_review | needs_info | approved | rejected | suspended
            $table->string('status', 20)->default('draft')->after('name');
            $table->string('source', 10)->default('admin')->after('status');     // self | admin
            $table->string('center_type', 40)->nullable();
            $table->json('specialties')->nullable();
            $table->string('license_issuer', 120)->nullable();
            $table->date('license_expires_on')->nullable();
            $table->string('email', 120)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('logo_path', 200)->nullable();
            $table->string('representative_name', 120)->nullable();
            $table->string('representative_position', 80)->nullable();
            $table->string('representative_mobile', 11)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_message', 1000)->nullable();                // last message to the center
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['status', 'city_id']);
        });
        DB::table('counseling_centers')->update([
            'status' => DB::raw("CASE WHEN is_active = 1 THEN 'approved' ELSE 'suspended' END"),
            'approved_at' => DB::raw('created_at'),
        ]);
        Schema::table('counseling_centers', fn (Blueprint $table) => $table->dropColumn('is_active'));

        Schema::create('counseling_center_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counseling_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();   // one center per account
            $table->string('role', 10);                                                    // owner | manager | staff
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('counselors', function (Blueprint $table) {
            $table->string('first_name', 60)->default('')->after('counseling_center_id');
            $table->string('last_name', 80)->default('')->after('first_name');
            $table->string('mobile', 11)->nullable()->after('last_name');
            $table->string('status', 20)->default('draft')->after('mobile');
            $table->string('degree', 40)->nullable();
            $table->string('field_of_study', 120)->nullable();
            $table->json('expertise')->nullable();
            $table->string('license_issuer', 120)->nullable();
            $table->date('license_expires_on')->nullable();
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->json('languages')->nullable();
            $table->string('photo_path', 200)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_message', 1000)->nullable();
            $table->index(['counseling_center_id', 'status']);
        });
        Schema::table('counselors', fn (Blueprint $table) => $table->foreignId('user_id')->nullable()->change());

        $now = now();
        foreach (DB::table('counselors')->join('users', 'users.id', '=', 'counselors.user_id')
            ->get(['counselors.id', 'counselors.counseling_center_id', 'counselors.user_id', 'counselors.is_manager', 'counselors.created_at', 'users.first_name', 'users.last_name', 'users.mobile']) as $c) {
            DB::table('counselors')->where('id', $c->id)->update([
                'first_name' => $c->first_name, 'last_name' => $c->last_name, 'mobile' => $c->mobile,
                'status' => 'approved', 'approved_at' => $c->created_at,
            ]);
            if ($c->is_manager) {
                DB::table('counseling_center_users')->insertOrIgnore([
                    'counseling_center_id' => $c->counseling_center_id, 'user_id' => $c->user_id, 'role' => 'manager',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        Schema::create('counseling_document_types', function (Blueprint $table) {
            $table->id();
            $table->string('applies_to', 10);                // center | counselor
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['applies_to', 'is_active']);
        });

        Schema::create('counseling_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counseling_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counselor_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained('counseling_document_types')->restrictOnDelete();
            $table->string('disk', 20);
            $table->string('path', 200);
            $table->string('original_name', 150);
            $table->string('mime', 60);
            $table->unsignedInteger('size_bytes');
            $table->string('status', 10)->default('pending');   // pending | accepted | rejected
            $table->string('review_note', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['counseling_center_id', 'counselor_id']);
        });

        Schema::create('counseling_status_events', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 12);              // center | counselor | appointment
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('counseling_center_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('message', 1000)->nullable();       // shown to the center (or member)
            $table->string('internal_note', 1000)->nullable(); // admins only
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('counselor_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counselor_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10);                    // in_person | online
            $table->boolean('is_enabled')->default(false);
            $table->unsignedSmallInteger('session_minutes')->default(50);
            $table->unsignedSmallInteger('buffer_minutes')->default(10);
            $table->string('location_mode', 10)->default('center');   // center | custom (in person)
            $table->string('location_address', 300)->nullable();
            $table->string('online_provider', 30)->nullable();         // link | skyroom | google_meet | …
            $table->text('meeting_link')->nullable();                  // encrypted
            $table->unsignedBigInteger('fee_rial')->nullable();        // informational; no payment
            $table->timestamps();
            $table->unique(['counselor_id', 'method']);
        });

        Schema::create('counselor_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counselor_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');           // 0 = Saturday … 6 = Friday
            $table->time('starts_at');
            $table->time('ends_at');
            $table->json('methods');                          // ["in_person","online"]
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->timestamps();
            $table->index(['counselor_id', 'weekday']);
        });

        Schema::create('counselor_schedule_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counseling_center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('counselor_id')->nullable()->constrained()->cascadeOnDelete();  // null = whole center
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('kind', 10);                       // closed | extra
            $table->json('methods')->nullable();              // for extra hours
            $table->string('reason', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Explicit names: the generated ones exceed MySQL's 64-character limit.
            $table->index(['counseling_center_id', 'starts_at'], 'cse_center_starts_idx');
            $table->index(['counselor_id', 'starts_at'], 'cse_counselor_starts_idx');
        });

        Schema::create('counseling_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('counseling_center_id')->constrained()->restrictOnDelete();
            $table->foreignId('counselor_id')->constrained()->restrictOnDelete();
            $table->foreignId('counseling_case_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // pending | confirmed | rejected | cancelled | completed | no_show
            $table->string('status', 12);
            $table->string('topic', 30)->nullable();
            $table->string('member_note', 1000)->nullable();
            $table->string('location_text', 300)->nullable();
            $table->text('meeting_link')->nullable();          // encrypted, set on confirmation
            // "counselorId@Y-m-d H:i" while pending/confirmed, null otherwise: unique, so one
            // counselor can never hold two active bookings starting at the same time.
            $table->string('active_slot', 40)->nullable()->unique();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['counselor_id', 'starts_at']);
            $table->index(['counseling_center_id', 'status', 'starts_at'], 'cappt_center_status_starts_idx');
            $table->index(['member_id', 'starts_at']);
        });

        foreach (DB::table('counseling_cases')->whereNotNull('appointment_at')->whereNotNull('counselor_id')->get() as $case) {
            $start = \Carbon\CarbonImmutable::parse($case->appointment_at);
            DB::table('counseling_appointments')->insert([
                'member_id' => $case->member_id, 'counseling_center_id' => $case->counseling_center_id,
                'counselor_id' => $case->counselor_id, 'counseling_case_id' => $case->id,
                'method' => $case->appointment_mode === 'in_person' ? 'in_person' : 'online',
                'starts_at' => $start, 'ends_at' => $start->addMinutes(50),
                'status' => $start->isPast() ? 'completed' : 'confirmed', 'topic' => $case->topic,
                'active_slot' => $start->isPast() ? null : $case->counselor_id.'@'.$start->format('Y-m-d H:i'),
                'created_at' => $case->updated_at, 'updated_at' => $case->updated_at,
            ]);
        }
        Schema::table('counseling_cases', fn (Blueprint $table) => $table->dropColumn(['appointment_at', 'appointment_mode']));

        // Manager rows that no case refers to were accounts, not practicing counselors.
        DB::table('counselors')->where('is_manager', true)
            ->whereNotExists(fn ($q) => $q->from('counseling_cases')->whereColumn('counseling_cases.counselor_id', 'counselors.id'))
            ->whereNotExists(fn ($q) => $q->from('counseling_appointments')->whereColumn('counseling_appointments.counselor_id', 'counselors.id'))
            ->delete();
        Schema::table('counselors', fn (Blueprint $table) => $table->dropColumn('is_manager'));
    }

    public function down(): void
    {
        Schema::table('counselors', fn (Blueprint $table) => $table->boolean('is_manager')->default(false));
        foreach (DB::table('counseling_center_users')->whereIn('role', ['owner', 'manager'])->get() as $m) {
            $exists = DB::table('counselors')->where('user_id', $m->user_id)->exists();
            $exists
                ? DB::table('counselors')->where('user_id', $m->user_id)->update(['is_manager' => true])
                : DB::table('counselors')->insert(['user_id' => $m->user_id, 'counseling_center_id' => $m->counseling_center_id, 'is_manager' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('counseling_cases', function (Blueprint $table) {
            $table->timestamp('appointment_at')->nullable();
            $table->string('appointment_mode', 20)->nullable();
        });
        foreach (['counseling_appointments', 'counselor_schedule_exceptions', 'counselor_availabilities', 'counselor_methods',
            'counseling_status_events', 'counseling_documents', 'counseling_document_types', 'counseling_center_users'] as $t) {
            Schema::dropIfExists($t);
        }
        DB::table('counselors')->whereNull('user_id')->delete();
        Schema::table('counselors', function (Blueprint $table) {
            $table->dropIndex(['counseling_center_id', 'status']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['first_name', 'last_name', 'mobile', 'status', 'degree', 'field_of_study', 'expertise', 'license_issuer',
                'license_expires_on', 'experience_years', 'languages', 'photo_path', 'submitted_at', 'approved_at', 'review_message']);
        });
        Schema::table('counseling_centers', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
        DB::table('counseling_centers')->update(['is_active' => DB::raw("CASE WHEN status = 'approved' THEN 1 ELSE 0 END")]);
        Schema::table('counseling_centers', function (Blueprint $table) {
            $table->dropIndex(['status', 'city_id']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['status', 'source', 'center_type', 'specialties', 'license_issuer', 'license_expires_on', 'email', 'postal_code',
                'website', 'logo_path', 'representative_name', 'representative_position', 'representative_mobile', 'submitted_at', 'approved_at', 'review_message']);
        });
    }
};
