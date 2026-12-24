<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\DocumentStatus;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingDocument;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Models\Counselor;
use App\Support\Audit\AuditLogger;
use GdImage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Center and counselor documents, the center logo and counselor photos. Files live on the
 * private `counseling` disk under random names; the original file name is kept only as a label.
 * The type is decided from the file's content, never from its name or the browser's claim.
 */
class CounselingDocuments
{
    public const DISK = 'counseling';

    /** Detected MIME type → stored extension. */
    private const DOCUMENT_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly CenterAccess $access, private readonly AuditLogger $audit) {}

    /**
     * @throws InvalidArgumentException('type'|'size'|'content'|'locked')
     * @throws AuthorizationException
     */
    public function upload(CounselingCenter $center, ?Counselor $counselor, CounselingDocumentType $type, UploadedFile $file, User $actor): CounselingDocument
    {
        $this->authorizeWrite($center, $actor);
        if ($counselor !== null && $counselor->counseling_center_id !== $center->id) {
            throw new AuthorizationException;
        }
        if (! $type->is_active || $type->applies_to !== ($counselor ? 'counselor' : 'center')) {
            throw new InvalidArgumentException('type');
        }
        [$mime, $ext] = $this->inspect($file);
        $path = $center->id.'/'.($counselor ? 'c'.$counselor->id.'/' : '').Str::uuid().'.'.$ext;
        Storage::disk(self::DISK)->put($path, (string) file_get_contents($file->getRealPath()));

        try {
            $document = DB::transaction(function () use ($center, $counselor, $type, $file, $actor, $path, $mime) {
                $this->lockSubject($center->id, $counselor?->id, $actor);
                // A new upload for the same document replaces older ones that were not accepted.
                $old = CounselingDocument::where(['counseling_center_id' => $center->id, 'counselor_id' => $counselor?->id, 'document_type_id' => $type->id])
                    ->where('status', '!=', DocumentStatus::Accepted->value)->lockForUpdate()->get();
                foreach ($old as $doc) {
                    $this->deleteFile($doc);
                }

                return CounselingDocument::forceCreate([
                    'counseling_center_id' => $center->id, 'counselor_id' => $counselor?->id, 'document_type_id' => $type->id,
                    'disk' => self::DISK, 'path' => $path,
                    'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 150) ?: 'document',
                    'mime' => $mime, 'size_bytes' => (int) $file->getSize(), 'status' => DocumentStatus::Pending,
                    'uploaded_by' => $actor->id,
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        $this->audit->log('counseling.document_uploaded', $document, ['type' => $type->id, 'counselor' => $counselor?->id], $actor);

        return $document;
    }

    /** Admin decision on one document. */
    public function review(CounselingDocument $document, DocumentStatus $status, ?string $note, User $admin): void
    {
        if (! $admin->can('counseling.review')) {
            throw new AuthorizationException;
        }
        if ($status === DocumentStatus::Rejected && blank($note)) {
            throw new InvalidArgumentException('note');
        }
        DB::transaction(function () use ($document, $status, $note, $admin) {
            $this->lockSubject($document->counseling_center_id, $document->counselor_id);
            $document = CounselingDocument::lockForUpdate()->findOrFail($document->id);
            $document->forceFill([
                'status' => $status, 'review_note' => filled($note) ? mb_substr(trim($note), 0, 500) : null,
                'reviewed_by' => $admin->id, 'reviewed_at' => now(),
            ])->save();
            $this->audit->log('counseling.document_'.$status->value, $document, [], $admin);
        });
        $document->refresh();
    }

    /** The center removes a document that was not accepted yet. */
    public function delete(CounselingDocument $document, User $actor): void
    {
        $this->authorizeWrite($document->center, $actor);
        DB::transaction(function () use ($document, $actor) {
            $this->lockSubject($document->counseling_center_id, $document->counselor_id, $actor);
            $document = CounselingDocument::lockForUpdate()->findOrFail($document->id);
            if ($document->status === DocumentStatus::Accepted && ! $actor->can('counseling.manage')) {
                throw new InvalidArgumentException('locked');
            }
            $this->deleteFile($document);
            $this->audit->log('counseling.document_deleted', $document->center, ['document' => $document->id], $actor);
        });
    }

    /** Who may open a document: the center's owners/managers and admins with counseling.view. */
    public function canView(User $user, CounselingDocument $document): bool
    {
        return $user->can('counseling.view') || $user->can('counseling.manage') || $user->can('counseling.review')
            || $this->access->belongsTo($user, $document->counseling_center_id, 'manage');
    }

    /**
     * @return array{done: bool, missing: list<string>} required document types still missing
     *                                                    (none uploaded, or the upload was rejected)
     */
    public function completeness(CounselingCenter $center, ?Counselor $counselor, bool $requireAccepted = false): array
    {
        $types = CounselingDocumentType::for($counselor ? 'counselor' : 'center')->where('is_required', true)->get();
        $docs = CounselingDocument::where(['counseling_center_id' => $center->id, 'counselor_id' => $counselor?->id])->get()->groupBy('document_type_id');
        $missing = [];
        foreach ($types as $type) {
            $statuses = ($docs[$type->id] ?? collect())->pluck('status');
            $ok = $requireAccepted ? $statuses->contains(DocumentStatus::Accepted)
                : $statuses->contains(fn ($s) => $s !== DocumentStatus::Rejected);
            if (! $ok) {
                $missing[] = $type->title;
            }
        }

        return ['done' => $missing === [], 'missing' => $missing];
    }

    // ── Public images (logo, counselor photo) ─────────────────────────────

    public function setLogo(CounselingCenter $center, UploadedFile $file, User $actor): void
    {
        $this->authorizeWrite($center, $actor);
        $path = $this->storeImage($file, $center->id.'/logo-'.Str::uuid().'.jpg');
        $old = $center->logo_path;
        $center->forceFill(['logo_path' => $path])->save();
        if ($old) {
            Storage::disk(self::DISK)->delete($old);
        }
        $this->audit->log('counseling.logo_changed', $center, [], $actor);
    }

    public function setPhoto(Counselor $counselor, UploadedFile $file, User $actor): void
    {
        $this->authorizeWrite($counselor->center, $actor);
        $path = $this->storeImage($file, $counselor->counseling_center_id.'/c'.$counselor->id.'/photo-'.Str::uuid().'.jpg');
        $old = $counselor->photo_path;
        $counselor->forceFill(['photo_path' => $path])->save();
        if ($old) {
            Storage::disk(self::DISK)->delete($old);
        }
        $this->audit->log('counseling.photo_changed', $counselor, [], $actor);
    }

    /** @return array{0: string, 1: string} [mime, extension] */
    private function inspect(UploadedFile $file): array
    {
        $max = (int) setting('counseling.max_document_kb') * 1024;
        if (! $file->isValid() || $file->getSize() <= 0 || $file->getSize() > $max) {
            throw new InvalidArgumentException('size');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $ext = self::DOCUMENT_TYPES[$mime] ?? throw new InvalidArgumentException('type');

        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 8);
        $valid = $mime === 'application/pdf' ? str_starts_with($head, '%PDF-') : @getimagesize($file->getRealPath()) !== false;
        if (! $valid) {
            throw new InvalidArgumentException('content');
        }

        return [$mime, $ext];
    }

    /** Re-encodes an image as JPEG (drops metadata and anything that is not pixels). */
    private function storeImage(UploadedFile $file, string $path): string
    {
        if (! $file->isValid() || $file->getSize() > 4 * 1024 * 1024) {
            throw new InvalidArgumentException('size');
        }
        $info = @getimagesize($file->getRealPath());
        if ($info === false || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) || $info[0] * $info[1] > 40_000_000) {
            throw new InvalidArgumentException('type');
        }
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('content');
        }
        $scale = min(1, 600 / max(imagesx($image), imagesy($image)));
        $w = max(1, (int) round(imagesx($image) * $scale));
        $h = max(1, (int) round(imagesy($image) * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image));
        ob_start();
        imagejpeg($out, null, 85);
        Storage::disk(self::DISK)->put($path, (string) ob_get_clean());

        return $path;
    }

    private function authorizeWrite(CounselingCenter $center, User $actor): void
    {
        if (! $actor->can('counseling.manage') && ! $this->access->belongsTo($actor, $center->id, 'manage')) {
            throw new AuthorizationException;
        }
    }

    /** Serialize document changes with review decisions on the same application. */
    private function lockSubject(int $centerId, ?int $counselorId, ?User $writer = null): void
    {
        $subject = $counselorId
            ? Counselor::where('counseling_center_id', $centerId)->lockForUpdate()->findOrFail($counselorId)
            : CounselingCenter::lockForUpdate()->findOrFail($centerId);
        if ($writer && ! $writer->can('counseling.manage') && $subject->status->isPending()) {
            throw new InvalidArgumentException('locked');
        }
    }

    private function deleteFile(CounselingDocument $document): void
    {
        $disk = $document->disk;
        $path = $document->path;
        $document->delete();
        DB::afterCommit(fn () => Storage::disk($disk)->delete($path));
    }
}
