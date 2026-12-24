<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Counselor note: encrypted, append-only, visible only to counselors with case access. */
class CounselingNote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['counseling_case_id', 'author_id', 'body'];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Counseling notes cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Counseling notes cannot be deleted.'));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
