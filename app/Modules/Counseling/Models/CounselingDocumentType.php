<?php

namespace App\Modules\Counseling\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Admin-configurable list of documents a center or a counselor must upload. */
class CounselingDocumentType extends Model
{
    protected $fillable = ['applies_to', 'title', 'description', 'is_required', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_required' => 'bool', 'is_active' => 'bool'];
    }

    public function scopeFor(Builder $query, string $appliesTo): Builder
    {
        return $query->where(['applies_to' => $appliesTo, 'is_active' => true])->orderBy('sort_order')->orderBy('id');
    }
}
