<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Matching\Models\MatchingRule;
use App\Modules\Matching\Services\CompatibilityEngine;
use App\Modules\Matching\Services\CompatibilityService;
use App\Modules\Matching\Support\MatchProfile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompatibilityTest extends TestCase
{
    private function rule(string $comparison, string $kind = 'weighted', int $weight = 1, ?int $tolerance = null): MatchingRule
    {
        return new MatchingRule(['name' => 'r', 'kind' => $kind, 'weight' => $weight, 'comparison' => $comparison,
            'left_source' => 'l', 'right_source' => 'r', 'tolerance' => $tolerance, 'explanation' => 'x']);
    }

    private function answer(User $user, string $key, mixed $value): void
    {
        $this->storeAnswer($user, $key, $value);
    }

    public function test_comparisons(): void
    {
        $e = new CompatibilityEngine;

        $this->assertSame(1.0, $e->compare($this->rule('equal'), 'yes', 'yes'));
        $this->assertSame(0.0, $e->compare($this->rule('equal'), 'yes', 'no'));
        $this->assertSame(1.0, $e->compare($this->rule('equal'), ['b', 'a'], ['a', 'b']));
        $this->assertNull($e->compare($this->rule('equal'), null, 'yes'));

        $this->assertEqualsWithDelta(1 / 3, $e->compare($this->rule('overlap'), ['a', 'b'], ['b', 'c']), 0.001);
        $this->assertSame(0.0, $e->compare($this->rule('overlap'), ['a'], ['c']));

        $this->assertSame(1.0, $e->compare($this->rule('in_set'), ['bachelor', 'master'], 'master'));
        $this->assertSame(0.0, $e->compare($this->rule('in_set'), ['bachelor'], 'diploma'));
        $this->assertSame(1.0, $e->compare($this->rule('in_set'), ['1'], true));

        $this->assertSame(1.0, $e->compare($this->rule('in_range'), ['min' => 25, 'max' => 30], 30));
        $this->assertSame(0.0, $e->compare($this->rule('in_range'), ['min' => 25, 'max' => 30], 31));

        $this->assertSame(1.0, $e->compare($this->rule('near', tolerance: 10), 170, 170));
        $this->assertSame(0.75, $e->compare($this->rule('near', tolerance: 10), 170, 175));
        $this->assertSame(0.0, $e->compare($this->rule('near', tolerance: 10), 170, 185));
    }

    public function test_pair_combines_both_directions(): void
    {
        $e = new CompatibilityEngine;
        $age = new MatchingRule(['kind' => 'mandatory', 'comparison' => 'in_range', 'left_source' => 'question:range', 'right_source' => 'profile:age', 'weight' => 1]);
        $age->id = 1;
        $kids = new MatchingRule(['kind' => 'weighted', 'comparison' => 'equal', 'left_source' => 'question:kids', 'right_source' => 'question:kids', 'weight' => 4]);
        $kids->id = 2;
        $rules = collect([$age, $kids]);

        $a = new MatchProfile(1, ['question:range' => ['min' => 25, 'max' => 35], 'profile:age' => 30, 'question:kids' => 'yes']);
        $b = new MatchProfile(2, ['question:range' => ['min' => 28, 'max' => 40], 'profile:age' => 33, 'question:kids' => 'yes']);
        $result = $e->pair($rules, $a, $b);
        $this->assertTrue($result['mandatory_ok']);
        $this->assertSame(100, $result['score']);

        // B is outside A's range: a mandatory failure in one direction excludes the pair.
        $b2 = new MatchProfile(3, ['question:range' => ['min' => 28, 'max' => 40], 'profile:age' => 36, 'question:kids' => 'no']);
        $result = $e->pair($rules, $a, $b2);
        $this->assertFalse($result['mandatory_ok']);
        $this->assertSame(0, $result['score']);

        // Missing data neither fails a mandatory rule nor counts toward the score.
        $c = new MatchProfile(4, ['profile:age' => 50]);
        $result = $e->pair(collect([$kids]), $a, $c);
        $this->assertTrue($result['mandatory_ok']);
        $this->assertNull($result['score']);
    }

    public function test_seeded_rules_produce_explanations_without_numbers(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        foreach ([$woman, $man] as $u) {
            $this->answer($u, 'pref_age_range', ['min' => 20, 'max' => 40]);
            $this->answer($u, 'pref_marital', ['single']);
            $this->answer($u, 'life_priority', 'family');
            $this->answer($u, 'hobbies', ['reading', 'travel']);
        }

        $service = app(CompatibilityService::class);
        $result = $service->forPair($woman, $man);
        $this->assertTrue($result['mandatory_ok']);
        $this->assertGreaterThanOrEqual(75, $result['score']);

        $view = $service->presentation($result);
        $this->assertSame('هم‌خوانی زیاد', $view['band']);
        $this->assertContains('اولویت اصلی زندگی‌تان در سال‌های پیش رو یکسان است.', $view['strengths']);
        $this->assertStringNotContainsString((string) $result['score'], json_encode($view, JSON_UNESCAPED_UNICODE));
    }

    public function test_differences_never_reveal_private_preferences(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $this->answer($woman, 'life_priority', 'family');
        $this->answer($man, 'life_priority', 'career');
        $this->answer($man, 'pref_education', ['doctorate']);   // the woman (bachelor) is outside his preference

        $view = app(CompatibilityService::class)->presentation(app(CompatibilityService::class)->forPair($woman, $man));

        $this->assertContains('در «اولویت‌های زندگی» دیدگاه یا شرایط شما متفاوت است.', $view['differences']);
        $this->assertStringNotContainsString('تحصیلات', implode(' ', $view['differences']));
    }

    public function test_results_are_cached_and_invalidated_by_data_or_rule_changes(): void
    {
        $woman = $this->completeMember(gender: 'female');
        $man = $this->completeMember(gender: 'male');
        $this->answer($woman, 'life_priority', 'family');
        $this->answer($man, 'life_priority', 'career');

        $service = app(CompatibilityService::class);
        $first = $service->forPair($woman, $man);
        $signature = DB::table('compatibility_results')->where(['user_id' => $woman->id, 'candidate_id' => $man->id])->value('signature');

        // Unchanged: served from the cache.
        DB::table('compatibility_results')->where('user_id', $woman->id)->update(['score' => 99]);
        $this->assertSame(99, $service->forPair($woman, $man)['score']);

        // The candidate changes an answer: recomputed.
        $this->travel(2)->seconds();
        $this->answer($man, 'life_priority', 'family');
        $this->assertGreaterThan($first['score'], $service->forPair($woman, $man)['score']);

        // A rule changes: recomputed with a new signature.
        $this->travel(2)->seconds();
        MatchingRule::where('name', 'اولویت‌های زندگی')->first()->update(['weight' => 10]);
        $service->forgetRules();
        $service->forPair($woman, $man);
        $this->assertNotSame($signature, DB::table('compatibility_results')->where(['user_id' => $woman->id, 'candidate_id' => $man->id])->value('signature'));
    }
}
