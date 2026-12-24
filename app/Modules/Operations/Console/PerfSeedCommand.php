<?php

namespace App\Modules\Operations\Console;

use App\Models\User;
use App\Modules\Members\Models\City;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\QuestionVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Synthetic load data for the performance review (docs/PERFORMANCE.md). Local and testing
 * only, and meant for a separate database (e.g. DB_DATABASE=zaryab_perf): rows are bulk
 * inserted, so introductions carry no ledger entries. Never run against real data.
 */
class PerfSeedCommand extends Command
{
    protected $signature = 'zaryab:perf-seed
        {--members=5000 : Members to create}
        {--introductions=4000 : Introduction requests between random members}
        {--audit=100000 : Audit log rows}
        {--assessment=40 : Detailed assessment questions answered per member}';

    protected $description = 'Bulk-create synthetic members, answers, introductions and audit rows for load testing (local only)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('zaryab:perf-seed only runs in the local or testing environment.');

            return self::FAILURE;
        }
        if (str_ends_with((string) config('database.connections.'.config('database.default').'.database'), 'zaryab') && ! $this->confirm('This is the main development database. Add synthetic members to it anyway?')) {
            return self::FAILURE;
        }

        mt_srand(8);
        $members = max(10, (int) $this->option('members'));
        $start = (int) (DB::table('users')->max('id') ?? 0) + 1;
        $now = now();
        $password = Hash::make('zaryab1404');
        $cities = City::query()->get(['id', 'province_id'])->all();
        $memberRole = DB::table('roles')->where('name', 'member')->value('id');
        $attributes = ProfileAttribute::whereIn('key', ['smoking', 'religiosity'])->pluck('id', 'key');
        $questions = Question::with('currentVersion')->whereIn('key', ['pref_age_range', 'pref_marital', 'pref_education', 'pref_smoking', 'children.want', 'life_priority', 'hobbies'])->get()->keyBy('key');
        // Scored assessment questions for synthetic detailed answers (non-sensitive, unconditional).
        $bank = QuestionVersion::with('options')->whereIn('id', Question::whereNotNull('current_version_id')->pluck('current_version_id'))
            ->where('affects_score', true)->where('sensitivity', '!=', 'high')->get()->values();
        $perMember = min((int) $this->option('assessment'), $bank->count());
        $educations = ['diploma', 'associate', 'bachelor', 'bachelor', 'master', 'master', 'doctorate'];
        $hobbies = ['reading', 'sport', 'travel', 'nature', 'music', 'cinema', 'cooking', 'art', 'volunteer', 'tech'];
        $pick = fn (array $a) => $a[mt_rand(0, count($a) - 1)];

        $bar = $this->output->createProgressBar($members);
        foreach (array_chunk(range(0, $members - 1), 500) as $chunk) {
            $users = $roles = $profiles = $values = $answers = $identity = [];
            foreach ($chunk as $i) {
                $id = $start + $i;
                $female = $i % 2 === 0;
                $age = mt_rand(20, 45);
                $created = $now->copy()->subMinutes(mt_rand(0, 365 * 24 * 60));
                $users[] = [
                    'id' => $id, 'mobile' => '0917'.str_pad((string) $id, 7, '0', STR_PAD_LEFT), 'mobile_verified_at' => $created,
                    'username' => bin2hex(random_bytes(16)), 'first_name' => $female ? 'کاربر' : 'عضو', 'last_name' => 'آزمایشی '.$id,
                    'password' => $password, 'status' => mt_rand(1, 50) === 1 ? 'suspended' : 'active',
                    'password_changed_at' => $created, 'last_login_at' => $now->copy()->subMinutes(mt_rand(0, 60 * 24 * 60)),
                    'created_at' => $created, 'updated_at' => $created,
                ];
                $roles[] = ['role_id' => $memberRole, 'model_type' => User::class, 'model_id' => $id];
                $city = $pick($cities);
                $profiles[] = [
                    'user_id' => $id, 'public_id' => Str::lower(Str::random(12)), 'gender' => $female ? 'female' : 'male',
                    'birth_date' => $now->copy()->subYears($age)->subDays(mt_rand(0, 360))->toDateString(),
                    'marital_status' => mt_rand(1, 6) === 1 ? 'divorced' : 'single', 'height_cm' => $female ? mt_rand(155, 175) : mt_rand(168, 190),
                    'province_id' => $city->province_id, 'city_id' => $city->id, 'education' => $pick($educations), 'occupation' => 'کارمند',
                    'bio' => 'متن آزمایشی برای بررسی کارایی.', 'photo_visibility' => 'verified_members',
                    'completed_at' => $created, 'matching_updated_at' => $created, 'created_at' => $created, 'updated_at' => $created,
                ];
                foreach (['smoking' => mt_rand(1, 5) === 1 ? 'sometimes' : 'no', 'religiosity' => $pick(['high', 'medium', 'low'])] as $key => $value) {
                    if (isset($attributes[$key])) {
                        $values[] = ['user_id' => $id, 'profile_attribute_id' => $attributes[$key], 'value' => json_encode($value), 'created_at' => $created, 'updated_at' => $created];
                    }
                }
                $shuffled = $hobbies;
                shuffle($shuffled);
                $answerValues = [
                    'pref_age_range' => $female ? ['min' => $age - 1, 'max' => $age + 9] : ['min' => $age - 9, 'max' => $age + 1],
                    'pref_marital' => mt_rand(1, 3) === 1 ? ['single', 'divorced'] : ['single'],
                    'pref_education' => array_slice(['bachelor', 'master', 'doctorate', 'associate', 'diploma'], 0, mt_rand(2, 5)),
                    'pref_smoking' => mt_rand(1, 3) === 1 ? ['no', 'sometimes'] : ['no'],
                    'children.want' => $pick(['yes', 'yes', 'probably', 'no']),
                    'life_priority' => $pick(['family', 'career', 'balance', 'education', 'faith']),
                    'hobbies' => array_slice($shuffled, 0, 3),
                ];
                foreach ($answerValues as $key => $value) {
                    if ($q = $questions[$key] ?? null) {
                        $answers[] = ['user_id' => $id, 'question_id' => $q->id, 'question_version_id' => $q->current_version_id,
                            'payload' => Crypt::encryptString(json_encode([$q->currentVersion->primary_facet => $value], JSON_UNESCAPED_UNICODE)), 'answered_at' => $created, 'created_at' => $created, 'updated_at' => $created];
                    }
                }
                foreach ($bank->random($perMember) as $v) {
                    if ($v->question_id === ($questions['children.want']->id ?? 0)) {
                        continue;
                    }
                    $payload = $this->syntheticPayload($v);
                    if ($payload !== null) {
                        $answers[] = ['user_id' => $id, 'question_id' => $v->question_id, 'question_version_id' => $v->id,
                            'payload' => Crypt::encryptString(json_encode($payload, JSON_UNESCAPED_UNICODE)), 'answered_at' => $created, 'created_at' => $created, 'updated_at' => $created];
                    }
                }
                if (mt_rand(1, 10) <= 7) {
                    foreach (['A', 'B'] as $service) {
                        $identity[] = ['user_id' => $id, 'service' => $service, 'status' => 'verified', 'provider' => 'perf', 'result_code' => 'perf_seed', 'checked_at' => $created, 'verified_at' => $created, 'created_at' => $created, 'updated_at' => $created];
                    }
                }
            }
            DB::transaction(function () use ($users, $roles, $profiles, $values, $answers, $identity) {
                DB::table('users')->insert($users);
                DB::table('model_has_roles')->insert($roles);
                DB::table('member_profiles')->insert($profiles);
                DB::table('profile_attribute_values')->insert($values);
                foreach (array_chunk($answers, 1000) as $chunk) {   // MySQL allows 65,535 placeholders per statement
                    DB::table('member_answers')->insert($chunk);
                }
                DB::table('identity_verifications')->insert($identity);
            });
            $bar->advance(count($chunk));
        }
        $bar->finish();
        $this->newLine();

        $this->introductions($start, $members, (int) $this->option('introductions'));
        $this->audit($start, $members, (int) $this->option('audit'));
        app()['cache']->forget('spatie.permission.cache');

        $this->info("Created {$members} synthetic members.");

        return self::SUCCESS;
    }

    private function introductions(int $start, int $members, int $count): void
    {
        $rows = [];
        $pairs = [];
        $statuses = ['pending', 'pending', 'accepted', 'rejected', 'expired', 'cancelled'];
        for ($n = 0; $n < $count; $n++) {
            $a = $start + 2 * mt_rand(0, intdiv($members, 2) - 1);   // women are even offsets
            $b = $start + 2 * mt_rand(0, intdiv($members, 2) - 1) + 1;
            [$sender, $recipient] = mt_rand(0, 1) ? [$a, $b] : [$b, $a];
            $key = min($a, $b).':'.max($a, $b);
            if (isset($pairs[$key])) {
                continue;
            }
            $pairs[$key] = true;
            $status = $statuses[mt_rand(0, count($statuses) - 1)];
            $created = now()->subMinutes(mt_rand(0, 90 * 24 * 60));
            $rows[] = [
                'sender_id' => $sender, 'recipient_id' => $recipient, 'status' => $status,
                'active_pair_key' => in_array($status, ['pending', 'accepted'], true) ? $key : null,
                'expires_at' => $created->copy()->addDays(7), 'responded_at' => $status === 'pending' ? null : $created->copy()->addDay(),
                'created_at' => $created, 'updated_at' => $created,
            ];
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('introduction_requests')->insert($chunk);
        }
        $this->line(count($rows).' introduction requests.');
    }

    private function audit(int $start, int $members, int $count): void
    {
        $actions = ['auth.login', 'profile.updated', 'photo.approved', 'identity.verified', 'settings.updated', 'member.warned', 'wallet.deposit'];
        for ($done = 0; $done < $count; $done += 2000) {
            $rows = [];
            for ($n = 0; $n < min(2000, $count - $done); $n++) {
                $subject = $start + mt_rand(0, $members - 1);
                $rows[] = [
                    'actor_id' => $subject, 'action' => $actions[mt_rand(0, count($actions) - 1)], 'subject_type' => 'user', 'subject_id' => $subject,
                    'properties' => json_encode(['perf' => true]), 'ip' => '127.0.0.1', 'created_at' => now()->subMinutes(mt_rand(0, 365 * 24 * 60)),
                ];
            }
            DB::table('audit_logs')->insert($rows);
        }
        $this->line("{$count} audit log rows.");
    }

    /** A plausible random answer for a scored question (synthetic load data only). */
    private function syntheticPayload(QuestionVersion $v): ?array
    {
        $options = $v->options->pluck('value')->all();
        $value = match ($v->type->value) {
            'single', 'select', 'scenario' => $options[array_rand($options)] ?? null,
            'multiple' => $options === [] ? null : array_values(array_intersect_key($options, array_flip((array) array_rand($options, min(2, count($options)))))),
            'ranking' => (function () use ($options) {
                shuffle($options);

                return $options;
            })(),
            'scale' => mt_rand($v->min ?? 1, $v->max ?? 5),
            'number' => $v->unit === 'درصد' ? 10 * mt_rand(3, 7) : mt_rand(20, 50),
            default => null,
        };
        if ($value === null) {
            return null;
        }
        $payload = [$v->primary_facet => $value];
        foreach ($v->facets as $facet) {
            if ($facet === $v->primary_facet || ! in_array($facet, ['self', 'preference', 'expectation'], true)) {
                continue;
            }
            $payload[$facet] = $facet === 'expectation'
                ? ($options !== [] ? array_values(array_unique([is_array($value) ? $options[0] : $value, $options[array_rand($options)]])) : ['min' => (int) $value - 2, 'max' => (int) $value + 2])
                : $value;
        }
        if (in_array('importance', $v->facets, true)) {
            $payload['importance'] = mt_rand(1, 3);
        }

        return $payload;
    }
}
