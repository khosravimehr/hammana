<?php

namespace App\Modules\Questionnaires\Services;

use App\Modules\Members\Rules\NoContactDetails;
use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Enums\QuestionType;
use App\Modules\Questionnaires\Models\QuestionVersion;
use App\Support\Iran\Digits;
use App\Support\Iran\Jalali;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises one answer (all facets) against its question version.
 * Input uses form values (strings from Livewire); the result is the stored payload.
 */
class AnswerValidator
{
    /**
     * @param  array<string, mixed>  $input  facet => form value
     * @return array<string, mixed>|null normalised payload, or null when nothing is answered
     *
     * @throws ValidationException errors keyed "facet"
     */
    public function validate(QuestionVersion $v, array $input, bool $dealBreakerAllowed): ?array
    {
        $undecided = $v->hasFacet(Facet::Undecided) && filter_var($input['undecided'] ?? false, FILTER_VALIDATE_BOOL);
        $declined = $v->hasFacet(Facet::Declined) && filter_var($input['declined'] ?? false, FILTER_VALIDATE_BOOL);

        $rules = [];
        $names = [];
        foreach ($v->valueFacets() as $facet) {
            $names[$facet->value] = $v->facetPrompt($facet);
            $names[$facet->value.'.min'] = 'مقدار «از»';
            $names[$facet->value.'.max'] = 'مقدار «تا»';
            if ($undecided || $declined) {
                continue;
            }
            foreach ($this->valueRules($v, $facet) as $field => $fieldRules) {
                $rules[$field] = $fieldRules;
            }
        }
        if ($v->hasFacet(Facet::Importance)) {
            $rules['importance'] = ['nullable', Rule::in(array_map('strval', array_keys(Facet::importanceLevels($dealBreakerAllowed))))];
        }
        if ($v->hasFacet(Facet::Flexibility)) {
            $rules['flexibility'] = ['nullable', Rule::in(['0', '1', '2'])];
        }
        if ($v->hasFacet(Facet::Confidence)) {
            $rules['confidence'] = ['nullable', Rule::in(['1', '2', '3'])];
        }
        if ($v->hasFacet(Facet::Explanation)) {
            $rules['explanation'] = ['nullable', 'string', 'max:500', new NoContactDetails];
        }

        // Members type Persian digits; numbers are validated in Latin digits (free text keeps its own).
        $latin = function (mixed $value) use (&$latin): mixed {
            return match (true) {
                is_array($value) => array_map($latin, $value),
                is_int($value) => (string) $value,
                is_string($value) => Digits::toLatin($value),
                default => $value,
            };
        };
        $data = $input;
        foreach ($data as $facet => $value) {
            if ($facet !== 'explanation' && ! ($v->type->isFreeText() && in_array($facet, Facet::VALUE_FACETS, true))) {
                $data[$facet] = $latin($value);
            }
        }
        Validator::make($data, $rules, [
            '*.min.required_with' => 'مقدار «از» را وارد کنید.',
            '*.max.required_with' => 'مقدار «تا» را وارد کنید.',
            '*.min.required' => 'مقدار «از» را وارد کنید.',
            '*.max.required' => 'مقدار «تا» را وارد کنید.',
            '*.max.gte' => 'مقدار «تا» باید برابر با «از» یا بیشتر از آن باشد.',
            'importance.in' => 'سطح اهمیت معتبر نیست.',
        ], $names + ['importance' => 'اهمیت', 'flexibility' => 'انعطاف', 'confidence' => 'اطمینان', 'explanation' => 'توضیح'])->validate();

        $payload = [];
        if ($undecided) {
            $payload['undecided'] = true;
        } elseif ($declined) {
            $payload['declined'] = true;
        } else {
            foreach ($v->valueFacets() as $facet) {
                $value = $this->normalise($v, $facet, $input[$facet->value] ?? null);
                if ($value !== null) {
                    $payload[$facet->value] = $value;
                }
            }
        }

        $hasValue = $undecided || $declined || array_intersect_key($payload, array_flip(Facet::VALUE_FACETS)) !== [];
        if (! $hasValue) {
            return null;
        }
        // The primary value is what the question is about; without it the extras mean nothing.
        if (! $undecided && ! $declined && ! array_key_exists($v->primary_facet, $payload)) {
            throw ValidationException::withMessages([$v->primary_facet => 'ابتدا به بخش اصلی این پرسش پاسخ دهید.']);
        }

        foreach (['importance', 'flexibility', 'confidence'] as $meta) {
            if ($v->hasFacet($meta) && filled($input[$meta] ?? null)) {
                $payload[$meta] = (int) Digits::toLatin((string) $input[$meta]);
            }
        }
        if ($v->hasFacet(Facet::Explanation) && filled($input['explanation'] ?? null)) {
            $payload['explanation'] = trim((string) $input['explanation']);
        }

        return $payload;
    }

    /** @return array<string, array<int, mixed>> */
    private function valueRules(QuestionVersion $v, Facet $facet): array
    {
        $field = $facet->value;
        $options = array_keys($v->optionMap());
        $required = $facet->value === $v->primary_facet && $v->is_required ? 'required' : 'nullable';

        // Expectations are accepted sets (option types) or ranges (numbers).
        if ($facet === Facet::Expectation) {
            if ($v->type->hasOptions() || $v->type === QuestionType::Boolean) {
                $allowed = $v->type === QuestionType::Boolean ? ['1', '0'] : $options;

                return [$field => [$required, 'array'], $field.'.*' => ['string', Rule::in($allowed)]];
            }
            $bounds = $this->bounds($v);

            return [
                $field.'.min' => ["required_with:{$field}.max", 'nullable', 'integer', ...$bounds],
                $field.'.max' => ["required_with:{$field}.min", 'nullable', 'integer', "gte:{$field}.min", ...$bounds],
            ];
        }

        return match ($v->type) {
            QuestionType::Single, QuestionType::Select, QuestionType::Scenario => [$field => [$required, 'string', Rule::in($options)]],
            QuestionType::Multiple => [
                $field => array_values(array_filter([$required, 'array', $v->max_choices ? 'max:'.$v->max_choices : null])),
                $field.'.*' => ['string', Rule::in($options)],
            ],
            QuestionType::Ranking => [$field => [$required, 'array', 'size:'.count($options)], $field.'.*' => ['string', 'distinct', Rule::in($options)]],
            QuestionType::Boolean => [$field => [$required, Rule::in(['1', '0'])]],
            QuestionType::Scale, QuestionType::Number => [$field => [$required, 'integer', ...$this->bounds($v)]],
            QuestionType::Range => [
                $field.'.min' => [$required === 'required' ? 'required' : "required_with:{$field}.max", 'nullable', 'integer', ...$this->bounds($v)],
                $field.'.max' => [$required === 'required' ? 'required' : "required_with:{$field}.min", 'nullable', 'integer', "gte:{$field}.min", ...$this->bounds($v)],
            ],
            QuestionType::Date => [$field => [$required, 'string', function (string $attribute, mixed $value, Closure $fail) {
                if (filled($value) && Jalali::parseDate((string) $value) === null) {
                    $fail('تاریخ را به شکل ۱۴۰۲/۰۶/۱۵ وارد کنید.');
                }
            }]],
            QuestionType::Text => [$field => [$required, 'string', 'max:500', new NoContactDetails]],
            QuestionType::LongText => [$field => [$required, 'string', 'max:2000', new NoContactDetails]],
        };
    }

    /** @return list<string> */
    private function bounds(QuestionVersion $v): array
    {
        return array_values(array_filter([$v->min !== null ? 'min:'.$v->min : null, $v->max !== null ? 'max:'.$v->max : null]));
    }

    public function normalise(QuestionVersion $v, Facet $facet, mixed $value): mixed
    {
        $int = fn ($x) => (int) Digits::toLatin((string) $x);

        if ($facet === Facet::Expectation) {
            if ($v->type->hasOptions() || $v->type === QuestionType::Boolean) {
                $list = array_values(array_unique(array_filter((array) $value, 'filled')));

                return $list === [] ? null : array_values(array_map('strval', $list));
            }

            return blank($value['min'] ?? null) || blank($value['max'] ?? null) ? null : ['min' => $int($value['min']), 'max' => $int($value['max'])];
        }

        return match ($v->type) {
            QuestionType::Multiple, QuestionType::Ranking => ($list = array_values(array_unique(array_filter((array) $value, 'filled')))) === [] ? null : array_map('strval', $list),
            QuestionType::Boolean => $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOL),
            QuestionType::Scale, QuestionType::Number => blank($value) ? null : $int($value),
            QuestionType::Range => blank($value['min'] ?? null) || blank($value['max'] ?? null) ? null : ['min' => $int($value['min']), 'max' => $int($value['max'])],
            QuestionType::Date => blank($value) ? null : Jalali::parseDate((string) $value)?->format('Y-m-d'),
            default => blank($value) ? null : trim((string) $value),
        };
    }

    /** Form values (for Livewire binding) from a stored payload. */
    public function formValues(QuestionVersion $v, ?array $payload): array
    {
        $payload ??= [];
        $form = [];
        foreach ($v->valueFacets() as $facet) {
            $value = $payload[$facet->value] ?? null;
            $form[$facet->value] = match (true) {
                $facet === Facet::Expectation && ($v->type->hasOptions() || $v->type === QuestionType::Boolean) => array_map('strval', (array) ($value ?? [])),
                $facet === Facet::Expectation, $v->type === QuestionType::Range => ['min' => (string) ($value['min'] ?? ''), 'max' => (string) ($value['max'] ?? '')],
                $v->type === QuestionType::Multiple => array_map('strval', (array) ($value ?? [])),
                $v->type === QuestionType::Ranking => $value ? array_map('strval', (array) $value) : array_keys($v->optionMap()),
                $v->type === QuestionType::Boolean => $value === null ? '' : ($value ? '1' : '0'),
                $v->type === QuestionType::Date => $value ? Jalali::toInput(CarbonImmutable::parse($value)) : '',
                default => $value === null ? '' : (string) $value,
            };
        }
        foreach (['importance', 'flexibility', 'confidence'] as $meta) {
            $form[$meta] = isset($payload[$meta]) ? (string) $payload[$meta] : '';
        }
        $form['undecided'] = (bool) ($payload['undecided'] ?? false);
        $form['declined'] = (bool) ($payload['declined'] ?? false);
        $form['explanation'] = (string) ($payload['explanation'] ?? '');

        return $form;
    }
}
