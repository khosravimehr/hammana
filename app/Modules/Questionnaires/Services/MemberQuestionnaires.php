<?php

namespace App\Modules\Questionnaires\Services;

use App\Models\User;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Matching\Assessment\AssessmentService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Questionnaires\Models\MemberSensitiveConsent;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Support\ConditionEvaluator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * «پرسشنامه‌های من»: what the member panel shows about the member's own questionnaires.
 * A read model over MemberBank (availability and assignments), ProgressService (counts and
 * status) and AssessmentService (readiness and stored results). It holds no business rules
 * of its own beyond presentation, and only ever reads the given member's data.
 */
class MemberQuestionnaires
{
    private const EPOCH_KEY = 'questionnaires:epoch';

    public function __construct(
        private readonly MemberBank $bank,
        private readonly ProgressService $progress,
    ) {}

    /**
     * Cards for every offered questionnaire, basic first, plus totals and reminders.
     *
     * @return array{cards: list<array>, totals: array, dealBreakers: list<array>, reconfirm: list<array>, new: list<array>}
     */
    public function overview(User $user): array
    {
        $availability = $this->bank->availability($user);
        $answers = $this->bank->answers($user);
        $payloads = array_map(fn ($a) => $a['payload'], $answers);
        $this->progress->refreshAll($user);
        $rows = $this->progress->forUser($user);
        $seenAt = $this->seenAt($user);
        $consented = MemberSensitiveConsent::where('user_id', $user->id)->whereNull('revoked_at')->pluck('questionnaire_domain_id')->flip();

        $cards = $dealBreakers = $reconfirm = [];
        foreach ($availability['versions'] as $version) {
            $q = $version->questionnaire;
            $domain = $q->domain;
            $p = $rows[$version->id] ?? null;
            $status = $p?->status ?? 'not_started';
            $lastAnswered = null;

            foreach ($this->bank->items($version) as $item) {
                $answer = $answers[$item['key']] ?? null;
                if ($answer === null || ! ConditionEvaluator::visible($item['conditions'], $payloads)) {
                    continue;
                }
                $at = $answer['model']->answered_at;
                if ($at && (! $lastAnswered || $at->gt($lastAnswered))) {
                    $lastAnswered = $at;
                }
                if ((int) ($answer['payload']['importance'] ?? 0) === 4) {
                    $dealBreakers[] = ['title' => $item['version']->topic ?: $item['version']->title, 'questionnaire' => $q];
                }
                if ($answer['needs_reconfirmation']) {
                    $reconfirm[] = ['title' => $item['version']->title, 'questionnaire' => $q];
                }
            }

            $cards[] = [
                'questionnaire' => $q,
                'version' => $version,
                'domain' => $domain,
                // The related category: the domain, unless the questionnaire is simply named after it.
                'category' => match (true) {
                    $q->isBasic() => 'پایه و ضروری',
                    $domain !== null && $domain->title !== $q->title => $domain->title,
                    default => 'ارزیابی تفصیلی'.($domain?->isSensitive() ? ' · حساس' : ''),
                },
                'purpose' => $domain?->purpose_text,
                'total' => $p?->visible_count ?? count($this->bank->items($version)),
                'answered' => $p?->answered_count ?? 0,
                'required_left' => $p ? max(0, $p->required_count - $p->required_answered) : 0,
                'percent' => $p?->percent() ?? 0,
                'minutes' => $q->estimated_minutes ?? ($q->isBasic() ? 10 : 5),
                'status' => $status,
                'status_label' => self::statusLabel($status),
                'updated_at' => $lastAnswered,
                'is_new' => $status === 'not_started' && $this->isNew($version, $seenAt),
                'required' => $q->isBasic() || isset($availability['required'][$q->id]),
                'sensitive' => $domain?->isSensitive() ?? false,
                'consented' => $domain !== null && $consented->has($domain->id),
            ];
        }

        $visible = array_sum(array_column($cards, 'total'));
        $answered = array_sum(array_column($cards, 'answered'));

        return [
            'cards' => $cards,
            'totals' => [
                'percent' => $visible > 0 ? (int) floor(100 * $answered / $visible) : 0,
                'answered' => $answered, 'visible' => $visible, 'count' => count($cards),
                'completed' => count(array_filter($cards, fn ($c) => $c['status'] === 'completed')),
                'in_progress' => count(array_filter($cards, fn ($c) => $c['status'] === 'in_progress')),
                'not_started' => count(array_filter($cards, fn ($c) => $c['status'] === 'not_started')),
                'required_open' => array_values(array_filter($cards, fn ($c) => $c['required'] && ($c['required_left'] > 0 || $c['status'] === 'not_started'))),
            ],
            'dealBreakers' => $dealBreakers,
            'reconfirm' => $reconfirm,
            'new' => array_values(array_filter($cards, fn ($c) => $c['is_new'])),
        ];
    }

    /**
     * The member's own readiness for compatibility analysis, and the stored results with
     * people they were introduced to (bands and template sentences only, never answers).
     *
     * @return array{readiness: array, domains: list<array>, needs_more: list<array>, results: list<array>}
     */
    public function analysis(User $user, array $cards): array
    {
        $assessment = app(AssessmentService::class);
        $readiness = $assessment->readiness($user);
        $byDomain = collect($cards)->filter(fn ($c) => $c['domain'] !== null && ! $c['questionnaire']->isBasic())->keyBy(fn ($c) => $c['domain']->id);

        $domains = [];
        foreach ($readiness['domains'] as $id => $d) {
            $card = $byDomain->get($id);
            $domains[] = $d + ['id' => $id, 'title' => $d['title'], 'questionnaire' => $card['questionnaire'] ?? null, 'sensitive' => $card['sensitive'] ?? false];
        }

        $results = [];
        $partners = IntroductionRequest::where('status', 'accepted')
            ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->latest('responded_at')->limit(10)->get(['sender_id', 'recipient_id'])
            ->map(fn ($r) => $r->sender_id === $user->id ? $r->recipient_id : $r->sender_id)->unique();
        if ($partners->isNotEmpty()) {
            $profiles = MemberProfile::with('user')->whereIn('user_id', $partners)->get()->keyBy('user_id');
            foreach ($partners as $partnerId) {
                $profile = $profiles->get($partnerId);
                if ($profile === null || $profile->user === null || ! $profile->user->isActive()) {
                    continue;
                }
                $present = $assessment->present($assessment->report($user, $profile->user), $user, 2);
                $results[] = ['profile' => $profile, 'name' => $profile->user->first_name] + $present;
            }
        }

        return [
            'readiness' => $readiness,
            'domains' => $domains,
            'needs_more' => array_values(array_filter($domains, fn ($d) => ! $d['ready'])),
            'results' => $results,
        ];
    }

    /** Questionnaires announced as new in the menu (cached briefly; cheap enough for every page). */
    public function newCount(User $user): int
    {
        $epoch = (int) Cache::get(self::EPOCH_KEY, 0);

        return Cache::remember("questionnaires:new:{$user->id}:{$epoch}", 600, function () use ($user) {
            $seenAt = $this->seenAt($user);
            $rows = $this->progress->forUser($user);

            return $this->bank->offered($user)
                ->filter(fn (QuestionnaireVersion $v) => ($rows[$v->id]->status ?? 'not_started') === 'not_started' && $this->isNew($v, $seenAt))
                ->count();
        });
    }

    /** The member opened the hub: what is there now is no longer "new". */
    public function markSeen(User $user): void
    {
        // Always one UPDATE (a model save skips it within the same second), so the page's
        // query count does not depend on timing.
        $now = now();
        User::whereKey($user->id)->update(['questionnaires_seen_at' => $now]);
        $user->forceFill(['questionnaires_seen_at' => $now])->syncOriginalAttribute('questionnaires_seen_at');
        $this->forget($user->id);
    }

    public function forget(int $userId): void
    {
        $epoch = (int) Cache::get(self::EPOCH_KEY, 0);
        Cache::forget("questionnaires:new:{$userId}:{$epoch}");
    }

    /** Publishing or changing availability can make questionnaires new for everyone. */
    public static function bumpEpoch(): void
    {
        Cache::forever(self::EPOCH_KEY, (int) Cache::get(self::EPOCH_KEY, 0) + 1);
    }

    public static function statusLabel(string $status): string
    {
        return ['not_started' => 'شروع نشده', 'in_progress' => 'در حال پاسخ', 'completed' => 'تکمیل‌شده'][$status] ?? 'شروع نشده';
    }

    private function seenAt(User $user): Carbon
    {
        return $user->questionnaires_seen_at ?? $user->created_at ?? now();
    }

    private function isNew(QuestionnaireVersion $version, Carbon $seenAt): bool
    {
        return ! $version->questionnaire->isBasic() && $version->published_at !== null && $version->published_at->gt($seenAt);
    }
}
