<?php

namespace App\Modules\Members\Models;

use App\Modules\Members\Enums\AttributeType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Admin-defined profile field. Attributes are deactivated, never deleted, so stored
 * values stay meaningful. Option values are stable keys; only labels change.
 *
 * @property AttributeType $type
 * @property ?array<int, array{value: string, label: string}> $options
 */
class ProfileAttribute extends Model
{
    protected $fillable = [
        'key', 'label', 'type', 'options', 'help_text', 'min', 'max',
        'is_required', 'is_active', 'visible_to_members', 'is_filterable', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'type' => AttributeType::class,
            'options' => 'array',
            'min' => 'int',
            'max' => 'int',
            'is_required' => 'bool',
            'is_active' => 'bool',
            'visible_to_members' => 'bool',
            'is_filterable' => 'bool',
            'sort_order' => 'int',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(ProfileAttributeValue::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** @return array<string, string> value => label */
    public function optionMap(): array
    {
        return collect($this->options ?? [])->pluck('label', 'value')->all();
    }

    /** Human-readable form of a stored value. */
    public function display(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        return match ($this->type) {
            AttributeType::Boolean => $value ? 'بله' : 'خیر',
            AttributeType::Select => $this->optionMap()[$value] ?? '—',
            AttributeType::Multiselect => collect((array) $value)->map(fn ($v) => $this->optionMap()[$v] ?? null)->filter()->join('، ') ?: '—',
            AttributeType::Number => fa_num((int) $value),
            default => (string) $value,
        };
    }
}
