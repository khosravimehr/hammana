<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionnaireSubdomain extends Model
{
    protected $fillable = ['questionnaire_domain_id', 'key', 'title', 'description', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['sort_order' => 'int', 'is_active' => 'bool'];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(QuestionnaireDomain::class, 'questionnaire_domain_id');
    }
}
