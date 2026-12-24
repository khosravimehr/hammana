<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Enums\MatchStrategy;
use App\Modules\Questionnaires\Enums\QuestionType;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Support\Iran\Jalali;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One immutable version of a question: wording, type, facets, options and matching rules.
 * Frozen as soon as a published questionnaire version uses it (FrozenGuard + MySQL trigger).
 *
 * @property QuestionType $type
 * @property list<string> $facets
 */
class QuestionVersion extends Model
{
    protected $fillable = [
        'question_id', 'version', 'title', 'topic', 'description', 'example_text', 'purpose_text', 'type', 'facets', 'primary_facet',
        'facet_labels', 'min', 'max', 'step', 'unit', 'min_label', 'max_label', 'max_choices', 'is_required', 'sensitivity', 'visibility',
        'affects_score', 'dealbreaker_allowed', 'default_importance', 'weight', 'matching_strategy', 'complementary_question_key',
        'answer_schema_hash',
    ];

    protected function casts(): array
    {
        return [
            'type' => QuestionType::class, 'facets' => 'array', 'facet_labels' => 'array', 'version' => 'int',
            'min' => 'int', 'max' => 'int', 'step' => 'int', 'max_choices' => 'int', 'is_required' => 'bool',
            'sensitivity' => Sensitivity::class, 'visibility' => Visibility::class, 'affects_score' => 'bool',
            'dealbreaker_allowed' => 'bool', 'default_importance' => 'int', 'weight' => 'int', 'matching_strategy' => MatchStrategy::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (self $v) => FrozenGuard::assertQuestionVersionEditable($v->id));
        static::deleting(fn (self $v) => FrozenGuard::assertQuestionVersionEditable($v->id));
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(QuestionMatchRule::class)->orderBy('id');
    }

    public function hasFacet(Facet|string $facet): bool
    {
        return in_array($facet instanceof Facet ? $facet->value : $facet, $this->facets ?? [], true);
    }

    /** @return list<Facet> value facets in display order */
    public function valueFacets(): array
    {
        return array_values(array_filter([Facet::Self, Facet::Preference, Facet::Expectation], fn (Facet $f) => $this->hasFacet($f)));
    }

    public function facetPrompt(Facet $facet): string
    {
        return $this->facet_labels[$facet->value] ?? $facet->prompt();
    }

    /** @return array<string, string> value => label of the options members may pick */
    public function optionMap(): array
    {
        return $this->options->where('is_active', true)->pluck('label', 'value')->all();
    }

    /** Human-readable form of one facet value. */
    public function display(mixed $value, Facet $facet = Facet::Self): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        $labels = $this->options->pluck('label', 'value');
        $unit = $this->unit ? ' '.$this->unit : '';
        $list = fn ($values) => collect((array) $values)->map(fn ($v) => $labels[$v] ?? null)->filter()->join('، ') ?: '—';

        if ($facet === Facet::Expectation) {
            return is_array($value) && isset($value['min'])
                ? 'از '.fa_num((int) $value['min']).' تا '.fa_num((int) $value['max']).$unit
                : $list($value);
        }

        return match ($this->type) {
            QuestionType::Single, QuestionType::Select, QuestionType::Scenario => (string) ($labels[$value] ?? '—'),
            QuestionType::Multiple => $list($value),
            QuestionType::Ranking => collect((array) $value)->map(fn ($v, $i) => fa_num($i + 1).'. '.($labels[$v] ?? '—'))->join('  '),
            QuestionType::Boolean => $value ? 'بله' : 'خیر',
            QuestionType::Scale => fa_num((int) $value).' از '.fa_num((int) $this->max),
            QuestionType::Number => fa_num((int) $value).$unit,
            QuestionType::Date => Jalali::format(CarbonImmutable::parse((string) $value), 'j F Y'),
            QuestionType::Range => 'از '.fa_num((int) ($value['min'] ?? 0)).' تا '.fa_num((int) ($value['max'] ?? 0)).$unit,
            QuestionType::Text, QuestionType::LongText => (string) $value,
        };
    }

    /**
     * Hash of what stored answers mean: type, facets, scale bounds and option keys. Wording
     * changes keep it, so answers stay valid; a new meaning asks members to confirm again.
     */
    public static function schemaHash(string $type, array $facets, ?int $min, ?int $max, array $optionValues): string
    {
        sort($facets);
        sort($optionValues);

        return hash('sha256', implode('|', [$type, implode(',', $facets), (string) $min, (string) $max, implode(',', $optionValues)]));
    }
}
