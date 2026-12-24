<?php

namespace App\Modules\Questionnaires\Services;

use App\Models\User;
use App\Modules\Questionnaires\Enums\VersionStatus;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\QuestionCondition;
use App\Modules\Questionnaires\Models\Questionnaire;
use App\Modules\Questionnaires\Models\QuestionnaireAssignment;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Models\QuestionnaireVersionItem;
use App\Modules\Questionnaires\Models\QuestionVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read side for members: offered questionnaires, their published items and the member's answers. */
class MemberBank
{
    /** @var array<int, list<array>> */
    private array $itemCache = [];

    /** @return Collection<int, QuestionnaireVersion> published versions of active questionnaires */
    public function publishedVersions(): Collection
    {
        return QuestionnaireVersion::with('questionnaire.domain')
            ->where('status', VersionStatus::Published->value)
            ->whereHas('questionnaire', fn ($q) => $q->where('is_active', true))
            ->get()
            ->sortBy(fn ($v) => [$v->questionnaire->isBasic() ? 0 : 1, $v->questionnaire->domain?->sort_order ?? 0, $v->questionnaire->sort_order, $v->questionnaire_id])
            ->values();
    }

    public function basicVersion(): ?QuestionnaireVersion
    {
        return $this->publishedVersions()->first(fn ($v) => $v->questionnaire->key === 'basic');
    }

    /**
     * Questionnaires this member is offered. Without assignment rows a published, active
     * questionnaire is offered to every member; with rows, the member must match one of them
     * (audience and availability window). The basic questionnaire is always offered.
     */
    public function offered(User $user): Collection
    {
        return $this->availability($user)['versions'];
    }

    /**
     * Offered versions, and which questionnaires a matching assignment marks as required.
     *
     * @return array{versions: Collection<int, QuestionnaireVersion>, required: array<int, bool>}
     */
    public function availability(User $user): array
    {
        $versions = $this->publishedVersions();
        $assignments = QuestionnaireAssignment::whereIn('questionnaire_id', $versions->pluck('questionnaire_id'))->get()->groupBy('questionnaire_id');
        $facts = [];
        $required = [];

        $offered = $versions->filter(function (QuestionnaireVersion $version) use ($user, $assignments, &$facts, &$required) {
            $rows = $assignments->get($version->questionnaire_id);
            if ($rows === null || $version->questionnaire->isBasic()) {
                return true;
            }
            $matching = $rows->filter(fn (QuestionnaireAssignment $a) => $this->matches($a, $user, $facts));
            if ($matching->contains('is_required', true)) {
                $required[$version->questionnaire_id] = true;
            }

            return $matching->isNotEmpty();
        })->values();

        return ['versions' => $offered, 'required' => $required];
    }

    /** Whether an assignment row offers its questionnaire to this member right now. */
    private function matches(QuestionnaireAssignment $a, User $user, array &$facts): bool
    {
        if (! $a->isOpen()) {
            return false;
        }

        return match ($a->audience) {
            'manual' => $a->user_id === $user->id,
            'after_basic' => $facts['basic'] ??= app(ProgressService::class)->basicComplete($user),
            'women', 'men' => ($facts['gender'] ??= (string) DB::table('member_profiles')->where('user_id', $user->id)->value('gender')) === ($a->audience === 'women' ? 'female' : 'male'),
            default => true,
        };
    }

    /**
     * Items of a version in order, with their question versions and conditions.
     *
     * @return list<array{item: QuestionnaireVersionItem, key: string, version: QuestionVersion, required: bool, conditions: list<list<array>>}>
     */
    public function items(QuestionnaireVersion $version): array
    {
        if (isset($this->itemCache[$version->id])) {
            return $this->itemCache[$version->id];
        }
        // Pages usually need every published questionnaire (progress, hub, dashboard): load the
        // requested version together with all published ones, in a fixed number of queries.
        if ($version->status === VersionStatus::Published) {
            $this->load(QuestionnaireVersion::where('status', VersionStatus::Published->value)->pluck('id')->push($version->id)->unique()->all());
        } else {
            $this->load([$version->id]);
        }

        return $this->itemCache[$version->id] ?? [];
    }

    /** @param  list<int>  $versionIds */
    private function load(array $versionIds): void
    {
        $conditions = QuestionCondition::whereIn('questionnaire_version_id', $versionIds)->orderBy('group_no')->orderBy('id')->get()
            ->groupBy(fn ($c) => $c->questionnaire_version_id.':'.$c->question_version_id);
        $rows = QuestionnaireVersionItem::with(['questionVersion.question.domain', 'questionVersion.options', 'subdomain'])
            ->whereIn('questionnaire_version_id', $versionIds)->orderBy('sort_order')->orderBy('id')->get();
        foreach ($versionIds as $id) {
            $this->itemCache[$id] = [];
        }
        foreach ($rows as $item) {
            $groups = [];
            foreach ($conditions->get($item->questionnaire_version_id.':'.$item->question_version_id, collect()) as $c) {
                $groups[$c->group_no][] = ['key' => $c->depends_on_question_key, 'facet' => $c->facet, 'operator' => $c->operator, 'value' => $c->value];
            }
            $this->itemCache[$item->questionnaire_version_id][] = [
                'item' => $item, 'key' => $item->questionVersion->question->key, 'version' => $item->questionVersion,
                'required' => $item->isRequired(), 'conditions' => array_values($groups),
            ];
        }
    }

    /**
     * The member's answers keyed by question key.
     *
     * @return array<string, array{payload: array, needs_reconfirmation: bool, complete: bool, shared: bool, version_id: ?int, model: MemberAnswer}>
     */
    public function answers(User $user): array
    {
        $out = [];
        foreach (MemberAnswer::with('question:id,key')->where('user_id', $user->id)->get() as $answer) {
            $out[$answer->question->key] = [
                'payload' => $answer->payload ?? [], 'needs_reconfirmation' => $answer->needs_reconfirmation,
                'complete' => ProgressService::answerIsComplete($answer), 'shared' => $answer->shared,
                'version_id' => $answer->question_version_id, 'model' => $answer,
            ];
        }

        return $out;
    }

    /**
     * The page an item belongs to in the member's questionnaire: the basic questionnaire is
     * paged by domain, the others by subdomain. Shared by the form and the review page.
     *
     * @return array{key: string, title: string}
     */
    public static function pageOf(QuestionnaireVersion $version, array $item): array
    {
        $domain = $item['version']->question->domain;

        return $version->questionnaire->isBasic()
            ? ['key' => 'd'.($domain?->id ?? 0), 'title' => $domain?->title ?? 'ترجیحات و اطلاعات پایه']
            : ['key' => 's'.($item['item']->questionnaire_subdomain_id ?? 0), 'title' => $item['item']->subdomain?->title ?? $version->questionnaire->title];
    }

    public function forget(): void
    {
        $this->itemCache = [];
    }

    public function questionnaireByKey(string $key): ?Questionnaire
    {
        return Questionnaire::where('key', $key)->first();
    }
}
