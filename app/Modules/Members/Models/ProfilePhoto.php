<?php

namespace App\Modules\Members\Models;

use App\Models\User;
use App\Modules\Members\Enums\PhotoStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member photo on a private disk. Files are only served through
 * PhotoController after ProfilePhotoPolicy::view; the uuid is the route key.
 *
 * @property PhotoStatus $status
 */
class ProfilePhoto extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'disk', 'path', 'thumb_path', 'width', 'height', 'size_bytes', 'status'];

    protected $hidden = ['disk', 'path', 'thumb_path'];

    protected function casts(): array
    {
        return [
            'status' => PhotoStatus::class,
            'reviewed_at' => 'datetime',
            'width' => 'int',
            'height' => 'int',
            'size_bytes' => 'int',
        ];
    }

    /** Only the uuid column is a UUID; the primary key stays an auto-increment id. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function url(string $variant = 'full'): string
    {
        return route('photos.show', ['photo' => $this, 'variant' => $variant]);
    }
}
