<?php

namespace App\Modules\Matching\Models;

use App\Modules\Questionnaires\Models\QuestionVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A structured explanation item; the text is rendered from templates and never contains answers. */
class CompatibilityExplanation extends Model
{
    public $timestamps = false;

    protected $fillable = ['compatibility_calculation_id', 'questionnaire_domain_id', 'question_version_id', 'kind', 'severity', 'template_key'];

    public function questionVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class);
    }
}
