<?php

namespace App\Modules\Moderation\Models;

use App\Models\User;
use App\Modules\Moderation\Enums\ReportCategory;
use App\Modules\Moderation\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ReportCategory $category
 * @property ReportStatus $status
 */
class Report extends Model
{
    protected $fillable = ['reporter_id', 'reported_user_id', 'category', 'description'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return [
            'category' => ReportCategory::class,
            'status' => ReportStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reported(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
