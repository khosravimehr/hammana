<?php

namespace App\Modules\Questionnaires\Models;

use Illuminate\Database\Eloquent\Model;

class MemberSensitiveConsent extends Model
{
    protected $fillable = ['user_id', 'questionnaire_domain_id', 'consented_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
