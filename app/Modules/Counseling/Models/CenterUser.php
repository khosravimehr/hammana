<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use App\Modules\Counseling\Enums\CenterRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sign-in account working for one center (owner, manager or reception staff). */
class CenterUser extends Model
{
    protected $table = 'counseling_center_users';

    protected $fillable = ['counseling_center_id', 'user_id', 'role', 'added_by'];

    protected function casts(): array
    {
        return ['role' => CenterRole::class];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(CounselingCenter::class, 'counseling_center_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
