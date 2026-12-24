<?php

namespace App\Modules\Questionnaires\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Who a questionnaire is offered to, and whether it is required. Without a row, it is offered to all members. */
class QuestionnaireAssignment extends Model
{
    public const AUDIENCES = [
        'all_members' => 'همهٔ اعضا',
        'after_basic' => 'اعضایی که پرسشنامهٔ پایه را کامل کرده‌اند',
        'women' => 'بانوان',
        'men' => 'آقایان',
        'manual' => 'عضو مشخص',
    ];

    protected $fillable = ['questionnaire_id', 'audience', 'user_id', 'is_required', 'available_from', 'available_until'];

    protected function casts(): array
    {
        return ['is_required' => 'bool', 'available_from' => 'datetime', 'available_until' => 'datetime'];
    }

    /** Inside its availability window (open-ended when unset). */
    public function isOpen(): bool
    {
        return ! ($this->available_from?->isFuture() || $this->available_until?->isPast());
    }

    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(Questionnaire::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
