<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Versioned terms of service / privacy policy. A new version is a new row;
 * published versions are never edited so consents always point at the exact text.
 */
class LegalDocument extends Model
{
    public const TERMS = 'terms';

    public const PRIVACY = 'privacy';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public static function current(string $type): ?self
    {
        return static::query()
            ->where('type', $type)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('version')
            ->first();
    }

    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /** Markdown → HTML with raw HTML stripped (bodies are written by admins, rendered for everyone). */
    public function html(): string
    {
        return Str::markdown(branded_text($this->body), ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
