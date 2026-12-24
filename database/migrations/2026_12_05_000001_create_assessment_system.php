<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-dimensional questionnaire and compatibility system (docs/COMPATIBILITY-DESIGN.md §3).
 *
 * - Questions become stable identities with immutable versions; questionnaires get versions
 *   (draft → published → archived) that freeze their items, conditions and match rules.
 * - Answers carry facets (self, preference, expectation, importance, …), are encrypted at rest,
 *   and every change is kept in an append-only history.
 * - Pair results are stored with the versions they were computed under.
 *
 * Existing questions become version 1 of the "basic" questionnaire and existing answers are
 * converted in place: nothing a member answered is lost. questionnaire_categories is kept
 * (unused from now on; subdomains replace it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_domains', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->string('purpose_text', 500)->nullable();           // why we ask, shown to members
            $table->decimal('weight', 4, 2)->default(1);
            $table->boolean('hard_constraints_allowed')->default(false);
            $table->string('default_sensitivity', 10)->default('low');  // low | medium | high
            $table->unsignedTinyInteger('min_coverage_pct')->default(60);
            $table->unsignedTinyInteger('min_comparable')->default(3);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('questionnaire_subdomains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_domain_id')->constrained()->restrictOnDelete();
            $table->string('key', 40);
            $table->string('title', 150);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['questionnaire_domain_id', 'key']);
        });

        Schema::table('questionnaires', function (Blueprint $table) {
            $table->string('key', 60)->nullable()->unique()->after('id');
            $table->string('kind', 20)->default('assessment')->after('key');     // basic | assessment
            $table->foreignId('questionnaire_domain_id')->nullable()->after('kind')->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('estimated_minutes')->nullable()->after('description');
        });

        Schema::create('questionnaire_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 12)->default('draft');           // draft | published | archived
            $table->string('change_summary', 500)->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['questionnaire_id', 'version']);
            $table->index(['status', 'questionnaire_id']);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('questionnaire_category_id')->nullable()->change();   // legacy grouping
            $table->foreignId('questionnaire_domain_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->foreignId('questionnaire_subdomain_id')->nullable()->after('questionnaire_domain_id')->constrained()->nullOnDelete();
        });

        Schema::create('question_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 400);
            $table->string('topic', 80)->nullable();                   // short noun phrase for explanations
            $table->string('description', 600)->nullable();
            $table->string('example_text', 400)->nullable();
            $table->string('purpose_text', 400)->nullable();           // why the question is asked
            $table->string('type', 20);
            $table->json('facets');                                    // e.g. ["self","expectation","importance"]
            $table->string('primary_facet', 12)->default('self');     // what legacy readers and the profile show
            $table->json('facet_labels')->nullable();                  // per-facet prompt overrides
            $table->integer('min')->nullable();
            $table->integer('max')->nullable();
            $table->unsignedSmallInteger('step')->nullable();
            $table->string('unit', 30)->nullable();
            $table->string('min_label', 120)->nullable();              // scale end labels
            $table->string('max_label', 120)->nullable();
            $table->unsignedTinyInteger('max_choices')->nullable();    // multiple choice limit
            $table->boolean('is_required')->default(false);
            $table->string('sensitivity', 10)->default('low');
            $table->string('visibility', 12)->default('summary');      // private | summary | shareable | public
            $table->boolean('affects_score')->default(true);
            $table->boolean('dealbreaker_allowed')->default(false);
            $table->unsignedTinyInteger('default_importance')->default(2);
            $table->unsignedTinyInteger('weight')->default(2);         // 1–5
            $table->string('matching_strategy', 20)->default('none');  // similarity | complementarity | constraint | none
            $table->string('complementary_question_key', 60)->nullable();
            $table->char('answer_schema_hash', 64);
            $table->timestamps();

            $table->unique(['question_id', 'version']);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('current_version_id')->nullable()->after('questionnaire_subdomain_id')->constrained('question_versions')->nullOnDelete();
        });

        Schema::table('questionnaires', function (Blueprint $table) {
            $table->foreignId('current_version_id')->nullable()->after('questionnaire_domain_id')->constrained('questionnaire_versions')->nullOnDelete();
        });

        // The foreign key on question_id relies on the old unique index: give it its own first.
        Schema::table('question_options', fn (Blueprint $table) => $table->index('question_id', 'question_options_question_id_index'));
        Schema::table('question_options', function (Blueprint $table) {
            $table->dropUnique(['question_id', 'value']);
            $table->foreignId('question_version_id')->nullable()->after('question_id')->constrained()->cascadeOnDelete();
            $table->string('description', 300)->nullable()->after('label');
            $table->smallInteger('ordinal')->nullable()->after('description');   // position on an ordered scale
            $table->unique(['question_version_id', 'value']);
        });

        Schema::create('questionnaire_version_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('questionnaire_subdomain_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('required_override')->nullable();
            $table->timestamps();

            $table->unique(['questionnaire_version_id', 'question_version_id'], 'qv_items_unique');
        });

        Schema::create('question_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_version_id')->constrained()->restrictOnDelete();   // the question shown conditionally
            $table->unsignedTinyInteger('group_no')->default(1);       // groups are OR-ed; conditions in a group are AND-ed
            $table->string('depends_on_question_key', 60);
            $table->string('facet', 12)->default('self');
            $table->string('operator', 12);                            // eq | in | not_in | gte | lte | answered | not_answered
            $table->json('value')->nullable();
            $table->timestamps();

            $table->index(['questionnaire_version_id', 'question_version_id'], 'q_conditions_target');
        });

        Schema::create('question_match_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_version_id')->constrained()->cascadeOnDelete();
            $table->string('strategy', 20);                            // similarity | complementarity | constraint
            $table->string('method', 20);                              // matrix | ordinal | jaccard | rank | contains | sum_target
            $table->string('left_facet', 12)->default('self');
            $table->string('right_facet', 12)->default('self');
            $table->string('right_question_key', 60)->nullable();      // cross-question rules (e.g. receive vs give)
            $table->json('params')->nullable();
            $table->string('combine', 6)->default('mean');             // mean | min of the two directions
            $table->decimal('share', 4, 3)->default(1);                // portion of the question's weight
            $table->timestamps();
        });

        Schema::create('questionnaire_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('questionnaire_id')->constrained()->cascadeOnDelete();
            $table->string('audience', 20)->default('all_members');    // all_members | after_basic | manual
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('is_required')->default(false);
            $table->timestamp('available_from')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->timestamps();
        });

        Schema::create('member_questionnaire_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('questionnaire_version_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('not_started');      // not_started | in_progress | completed
            $table->unsignedSmallInteger('visible_count')->default(0);
            $table->unsignedSmallInteger('answered_count')->default(0);
            $table->unsignedSmallInteger('required_count')->default(0);
            $table->unsignedSmallInteger('required_answered')->default(0);
            $table->unsignedSmallInteger('skipped_count')->default(0);
            $table->string('last_question_key', 60)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'questionnaire_version_id'], 'progress_user_version');
        });

        // --- Answers: facets, encryption, revisions -------------------------------------------
        Schema::table('member_answers', function (Blueprint $table) {
            $table->foreignId('question_version_id')->nullable()->after('question_id')->constrained()->restrictOnDelete();
            $table->text('payload')->nullable()->after('question_version_id');   // encrypted JSON of all facets
            $table->unsignedInteger('revision')->default(1)->after('payload');
            $table->boolean('needs_reconfirmation')->default(false)->after('revision');
            $table->boolean('shared')->default(false)->after('needs_reconfirmation');   // owner shares it after an accepted introduction
        });

        Schema::create('member_answer_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_answer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->text('payload');                                   // encrypted
            $table->timestamp('answered_at');
            $table->timestamp('replaced_at');
            $table->string('source', 12)->default('member');           // member | migration | removed
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'question_id', 'revision']);
        });

        Schema::create('member_compatibility_vectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('ruleset_hash', 40);
            $table->string('source_stamp', 40);                        // member_profiles.matching_updated_at it was built from
            $table->longText('payload');                               // encrypted compiled answers
            $table->char('signature', 40);
            $table->timestamp('compiled_at');
        });

        Schema::create('member_sensitive_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('questionnaire_domain_id')->constrained()->cascadeOnDelete();
            $table->timestamp('consented_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'questionnaire_domain_id', 'revoked_at'], 'sensitive_consent_lookup');
        });

        // --- Results ---------------------------------------------------------------------------
        Schema::create('compatibility_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_low_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_high_id')->constrained('users')->cascadeOnDelete();
            $table->string('scoring_version', 10);
            $table->char('ruleset_hash', 40);
            $table->char('inputs_signature', 40);
            $table->string('status', 20);                              // complete | insufficient | hard_incompatible
            $table->unsignedTinyInteger('overall_score')->nullable();
            $table->string('overall_band', 10)->nullable();
            $table->string('confidence', 10);
            $table->unsignedTinyInteger('coverage_pct');
            $table->unsignedSmallInteger('comparable_count');
            $table->unsignedSmallInteger('missing_count');
            $table->timestamp('computed_at');
            $table->timestamp('superseded_at')->nullable();

            $table->index(['user_low_id', 'user_high_id', 'superseded_at'], 'calc_pair_current');
        });

        Schema::create('compatibility_domain_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compatibility_calculation_id')->constrained(indexName: 'compat_domain_results_calc_fk')->cascadeOnDelete();
            $table->foreignId('questionnaire_domain_id')->constrained()->restrictOnDelete();
            $table->string('status', 12);                              // valid | insufficient
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('band', 10)->nullable();
            $table->unsignedTinyInteger('coverage_pct');
            $table->unsignedSmallInteger('comparable_count');
            $table->unsignedSmallInteger('missing_count');
            $table->unsignedSmallInteger('similar_count')->default(0);
            $table->unsignedSmallInteger('complementary_count')->default(0);
            $table->unsignedSmallInteger('discuss_count')->default(0);
        });

        Schema::create('compatibility_explanations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compatibility_calculation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('questionnaire_domain_id')->constrained()->restrictOnDelete();
            $table->foreignId('question_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 16);                                // similar | complementary | discuss | compromise | missing
            $table->unsignedTinyInteger('severity')->default(1);
            $table->string('template_key', 40);
        });

        Schema::create('deal_breaker_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compatibility_calculation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('holder_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->restrictOnDelete();
            $table->string('outcome', 20);                             // satisfied | hard_incompatible | insufficient
        });

        Schema::table('compatibility_results', function (Blueprint $table) {
            $table->boolean('hard_incompatible')->default(false)->after('mandatory_ok');
            $table->string('assessment_status', 20)->nullable()->after('hard_incompatible');
            $table->unsignedTinyInteger('assessment_score')->nullable()->after('assessment_status');
        });

        $this->convertExistingData();

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER member_answer_history_no_update BEFORE UPDATE ON member_answer_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'member_answer_history is append-only'");
            DB::unprepared("CREATE TRIGGER question_versions_frozen BEFORE UPDATE ON question_versions FOR EACH ROW
                BEGIN
                    IF EXISTS (SELECT 1 FROM questionnaire_version_items i JOIN questionnaire_versions v ON v.id = i.questionnaire_version_id
                               WHERE i.question_version_id = OLD.id AND v.status <> 'draft') THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'question version is used by a published questionnaire';
                    END IF;
                END");
        }
    }

    /** Existing questions → version 1 of the basic questionnaire; answers → encrypted facets. */
    private function convertExistingData(): void
    {
        $now = now();

        foreach (DB::table('questionnaires')->orderBy('id')->get() as $i => $questionnaire) {
            DB::table('questionnaires')->where('id', $questionnaire->id)->update([
                'key' => $i === 0 ? 'basic' : 'legacy_'.$questionnaire->id,
                'kind' => 'basic',
            ]);
            $versionId = DB::table('questionnaire_versions')->insertGetId([
                'questionnaire_id' => $questionnaire->id, 'version' => 1,
                'status' => $questionnaire->is_active ? 'published' : 'draft',
                'change_summary' => 'نسخهٔ نخست (پیش از نظام ارزیابی چندبعدی)',
                'published_at' => $questionnaire->is_active ? $now : null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('questionnaires')->where('id', $questionnaire->id)->update(['current_version_id' => $versionId]);

            $questions = DB::table('questions as q')
                ->join('questionnaire_categories as c', 'c.id', '=', 'q.questionnaire_category_id')
                ->where('c.questionnaire_id', $questionnaire->id)
                ->orderBy('c.sort_order')->orderBy('q.sort_order')->orderBy('q.id')
                ->select('q.*', 'c.is_active as category_active')->get();

            foreach ($questions as $position => $q) {
                $facet = str_starts_with($q->key, 'pref_') ? 'expectation' : 'self';
                $qvId = DB::table('question_versions')->insertGetId([
                    'question_id' => $q->id, 'version' => 1, 'title' => $q->text, 'description' => $q->help_text,
                    'type' => $q->type, 'facets' => json_encode([$facet]), 'primary_facet' => $facet,
                    'min' => $q->min, 'max' => $q->max, 'unit' => $q->unit, 'is_required' => $q->is_required,
                    'sensitivity' => 'low', 'visibility' => $q->is_public ? 'public' : 'summary',
                    'affects_score' => false, 'matching_strategy' => 'none',
                    // Same formula as QuestionVersion::schemaHash() (bounds only count for scales; none here).
                    'answer_schema_hash' => hash('sha256', implode('|', [$q->type, $facet, '', '',
                        DB::table('question_options')->where('question_id', $q->id)->pluck('value')->sort()->join(',')])),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('questions')->where('id', $q->id)->update(['current_version_id' => $qvId]);
                DB::table('question_options')->where('question_id', $q->id)->update(['question_version_id' => $qvId]);

                if ($q->is_active && $q->category_active) {
                    DB::table('questionnaire_version_items')->insert([
                        'questionnaire_version_id' => $versionId, 'question_version_id' => $qvId,
                        'sort_order' => ($position + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }

                foreach (DB::table('member_answers')->where('question_id', $q->id)->get(['id', 'value']) as $answer) {
                    DB::table('member_answers')->where('id', $answer->id)->update([
                        'question_version_id' => $qvId,
                        'payload' => Crypt::encryptString(json_encode([$facet => json_decode($answer->value, true)], JSON_UNESCAPED_UNICODE)),
                    ]);
                }
            }
        }

        // Answers to questions outside any questionnaire (should not exist) cannot be converted safely.
        DB::table('member_answers')->whereNull('payload')->delete();

        Schema::table('member_answers', function (Blueprint $table) {
            $table->dropColumn(['value', 'question_version']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS member_answer_history_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS question_versions_frozen');
        }

        Schema::table('compatibility_results', fn (Blueprint $t) => $t->dropColumn(['hard_incompatible', 'assessment_status', 'assessment_score']));
        foreach (['deal_breaker_results', 'compatibility_explanations', 'compatibility_domain_results', 'compatibility_calculations',
            'member_sensitive_consents', 'member_compatibility_vectors', 'member_answer_history'] as $table) {
            Schema::dropIfExists($table);
        }

        // Answers go back to a plain primary value (other facets are lost).
        Schema::table('member_answers', function (Blueprint $table) {
            $table->json('value')->nullable()->after('question_id');
            $table->unsignedInteger('question_version')->default(1)->after('value');
        });
        foreach (DB::table('member_answers as a')->join('question_versions as v', 'v.id', '=', 'a.question_version_id')->get(['a.id', 'a.payload', 'v.primary_facet']) as $row) {
            $payload = json_decode(Crypt::decryptString($row->payload), true);
            DB::table('member_answers')->where('id', $row->id)->update(['value' => json_encode($payload[$row->primary_facet] ?? null)]);
        }
        Schema::table('member_answers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('question_version_id');
            $table->dropColumn(['payload', 'revision', 'needs_reconfirmation', 'shared']);
        });

        foreach (['member_questionnaire_progress', 'questionnaire_assignments', 'question_match_rules', 'question_conditions', 'questionnaire_version_items'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('question_options', function (Blueprint $table) {
            $table->dropUnique(['question_version_id', 'value']);
            $table->dropConstrainedForeignId('question_version_id');
            $table->dropColumn(['description', 'ordinal']);
            $table->unique(['question_id', 'value']);
        });
        Schema::table('questionnaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_version_id');
        });
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_version_id');
            $table->dropConstrainedForeignId('questionnaire_subdomain_id');
            $table->dropConstrainedForeignId('questionnaire_domain_id');
        });
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('questionnaire_versions');
        Schema::table('questionnaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('questionnaire_domain_id');
            $table->dropUnique(['key']);
            $table->dropColumn(['key', 'kind', 'estimated_minutes']);
        });
        Schema::dropIfExists('questionnaire_subdomains');
        Schema::dropIfExists('questionnaire_domains');
    }
};
