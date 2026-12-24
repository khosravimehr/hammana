<?php

namespace App\Modules\Counseling\Models;

use App\Models\User;
use App\Modules\Counseling\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An uploaded center or counselor document. Stored on the private `counseling` disk and
 * streamed only by CounselingDocumentController after the policy check. Never mass-assigned
 * from user input: the service sets every column.
 */
class CounselingDocument extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['disk', 'path'];

    protected function casts(): array
    {
        return ['status' => DocumentStatus::class, 'reviewed_at' => 'datetime'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(CounselingDocumentType::class, 'document_type_id');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(CounselingCenter::class, 'counseling_center_id');
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(Counselor::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function sizeLabel(): string
    {
        return fa_num(max(1, (int) round($this->size_bytes / 1024))).' کیلوبایت';
    }
}
