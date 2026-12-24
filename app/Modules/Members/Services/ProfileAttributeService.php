<?php

namespace App\Modules\Members\Services;

use App\Models\User;
use App\Modules\Members\Enums\AttributeType;
use App\Modules\Members\Jobs\RecomputeProfileCompletion;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Models\ProfileAttributeValue;
use App\Modules\Members\Rules\NoContactDetails;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/** Admin-defined profile fields: definitions, validation rules and member values. */
class ProfileAttributeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, ProfileAttribute> */
    public function active(): Collection
    {
        return ProfileAttribute::active()->get();
    }

    /**
     * Validation rules for member input, keyed "{$prefix}{key}".
     *
     * @param  Collection<int, ProfileAttribute>  $attributes
     * @return array<string, array<int, mixed>>
     */
    public function rules(Collection $attributes, string $prefix = 'extra.'): array
    {
        $rules = [];

        foreach ($attributes as $attribute) {
            $base = [$attribute->is_required ? 'required' : 'nullable'];
            $field = $prefix.$attribute->key;

            switch ($attribute->type) {
                case AttributeType::Text:
                    $rules[$field] = [...$base, 'string', 'max:200', new NoContactDetails];
                    break;
                case AttributeType::Textarea:
                    $rules[$field] = [...$base, 'string', 'max:1000', new NoContactDetails];
                    break;
                case AttributeType::Number:
                    $rules[$field] = array_values(array_filter([...$base, 'integer',
                        $attribute->min !== null ? 'min:'.$attribute->min : null,
                        $attribute->max !== null ? 'max:'.$attribute->max : null,
                    ]));
                    break;
                case AttributeType::Select:
                    $rules[$field] = [...$base, 'string', Rule::in(array_keys($attribute->optionMap()))];
                    break;
                case AttributeType::Multiselect:
                    $rules[$field] = [...$base, 'array'];
                    $rules[$field.'.*'] = ['string', Rule::in(array_keys($attribute->optionMap()))];
                    break;
                case AttributeType::Boolean:
                    $rules[$field] = [...$base, Rule::in(['1', '0', 1, 0, true, false])];
                    break;
            }
        }

        return $rules;
    }

    /** @return array<string, string> validation attribute names */
    public function labels(Collection $attributes, string $prefix = 'extra.'): array
    {
        return $attributes->mapWithKeys(fn ($a) => [$prefix.$a->key => $a->label])->all();
    }

    /** @return array<string, mixed> key => stored value (only active attributes) */
    public function valuesFor(User $user): array
    {
        return ProfileAttributeValue::query()
            ->join('profile_attributes', 'profile_attributes.id', '=', 'profile_attribute_values.profile_attribute_id')
            ->where('profile_attribute_values.user_id', $user->id)
            ->where('profile_attributes.is_active', true)
            ->get(['profile_attributes.key', 'profile_attribute_values.value'])
            ->mapWithKeys(fn ($row) => [$row->key => $row->value])
            ->all();
    }

    /**
     * Stores already-validated input for the given attributes. Empty values delete the row.
     *
     * @param  Collection<int, ProfileAttribute>  $attributes
     * @param  array<string, mixed>  $input  key => value
     */
    public function save(User $user, Collection $attributes, array $input): void
    {
        DB::transaction(function () use ($user, $attributes, $input) {
            foreach ($attributes as $attribute) {
                $value = $this->normalizeValue($attribute, $input[$attribute->key] ?? null);

                if ($value === null) {
                    ProfileAttributeValue::where(['user_id' => $user->id, 'profile_attribute_id' => $attribute->id])->delete();

                    continue;
                }

                ProfileAttributeValue::updateOrCreate(
                    ['user_id' => $user->id, 'profile_attribute_id' => $attribute->id],
                    ['value' => $value],
                );
            }

            MemberProfile::touchMatching($user->id);
        });
    }

    /** @return list<string> labels of required active attributes the member has not answered */
    public function missingRequired(User $user): array
    {
        $answered = array_keys($this->valuesFor($user));

        return ProfileAttribute::active()->where('is_required', true)->get()
            ->reject(fn ($a) => in_array($a->key, $answered, true))
            ->pluck('label')->values()->all();
    }

    // ── Administration ────────────────────────────────────────────────────

    /**
     * Creates or updates a definition. Option values are stable keys: existing keys
     * are kept, new options get a fresh key. The type cannot change once values exist.
     *
     * @param  array{label: string, type: string, help_text?: ?string, min?: ?int, max?: ?int, is_required?: bool, is_active?: bool, visible_to_members?: bool, sort_order?: int, options?: list<array{value?: ?string, label: string}>}  $data
     */
    public function saveDefinition(?ProfileAttribute $attribute, array $data, User $actor): ProfileAttribute
    {
        if (! $actor->can('profile_attributes.manage')) {
            throw new AuthorizationException;
        }

        $type = AttributeType::from($data['type']);
        $attribute ??= new ProfileAttribute(['key' => $this->uniqueKey($data['label'])]);

        if ($attribute->exists && $attribute->type !== $type && $attribute->values()->exists()) {
            throw new InvalidArgumentException('type_locked');
        }

        $options = null;
        if ($type->hasOptions()) {
            $options = collect($data['options'] ?? [])
                ->map(fn ($o) => ['value' => filled($o['value'] ?? null) ? (string) $o['value'] : 'o'.Str::lower(Str::random(6)), 'label' => trim((string) $o['label'])])
                ->filter(fn ($o) => $o['label'] !== '')
                ->unique('value')
                ->values()->all();

            if (count($options) < 2) {
                throw new InvalidArgumentException('options_required');
            }
        }

        $wasRequired = $attribute->exists && $attribute->is_required && $attribute->is_active;

        $attribute->fill([
            'label' => trim($data['label']),
            'type' => $type,
            'options' => $options,
            'help_text' => filled($data['help_text'] ?? null) ? trim($data['help_text']) : null,
            'min' => $type === AttributeType::Number ? ($data['min'] ?? null) : null,
            'max' => $type === AttributeType::Number ? ($data['max'] ?? null) : null,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'visible_to_members' => (bool) ($data['visible_to_members'] ?? true),
            'is_filterable' => (bool) ($data['is_filterable'] ?? false) && in_array($type, [AttributeType::Select, AttributeType::Boolean], true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        $isNew = ! $attribute->exists;
        $attribute->save();

        $this->audit->log($isNew ? 'profile_attribute.created' : 'profile_attribute.updated', $attribute, [
            'key' => $attribute->key, 'type' => $type->value, 'required' => $attribute->is_required, 'active' => $attribute->is_active,
        ], $actor);

        // Required-ness changed: profile completion must be re-evaluated for everyone.
        if ($wasRequired !== ($attribute->is_required && $attribute->is_active)) {
            RecomputeProfileCompletion::dispatch()->afterCommit();
        }

        return $attribute;
    }

    private function normalizeValue(ProfileAttribute $attribute, mixed $value): mixed
    {
        return match ($attribute->type) {
            AttributeType::Multiselect => ($v = array_values(array_unique(array_filter((array) $value, 'filled')))) === [] ? null : $v,
            AttributeType::Boolean => $value === null || $value === '' ? null : filter_var($value, FILTER_VALIDATE_BOOL),
            AttributeType::Number => $value === null || $value === '' ? null : (int) $value,
            default => blank($value) ? null : trim((string) $value),
        };
    }

    private function uniqueKey(string $label): string
    {
        $base = Str::slug(Str::ascii($label), '_') ?: 'field';
        $base = Str::limit($base, 40, '');
        $key = $base;
        $i = 2;
        while (ProfileAttribute::where('key', $key)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }
}
