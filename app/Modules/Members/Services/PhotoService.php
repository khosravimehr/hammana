<?php

namespace App\Modules\Members\Services;

use App\Models\User;
use App\Modules\Members\Enums\PhotoStatus;
use App\Modules\Members\Models\ProfilePhoto;
use App\Modules\Members\Notifications\PhotoReviewed;
use App\Support\Audit\AuditLogger;
use GdImage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Profile photos: one primary photo per member.
 * - Uploads are decoded and re-encoded as JPEG with GD. This drops EXIF/GPS metadata and
 *   anything appended to the file (polyglots), and proves the content is a real image.
 * - Files live on the private "photos" disk and are streamed only by PhotoController.
 * - A new upload waits for moderation; the current approved photo stays visible until
 *   the new one is approved. Rejected, replaced and removed files are deleted.
 */
class PhotoService
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function current(User $user): ?ProfilePhoto
    {
        return ProfilePhoto::where(['user_id' => $user->id, 'status' => PhotoStatus::Approved->value])->latest('id')->first();
    }

    public function pending(User $user): ?ProfilePhoto
    {
        return ProfilePhoto::where(['user_id' => $user->id, 'status' => PhotoStatus::Pending->value])->latest('id')->first();
    }

    public function lastRejected(User $user): ?ProfilePhoto
    {
        $latest = ProfilePhoto::where('user_id', $user->id)->latest('id')->first();

        return $latest?->status === PhotoStatus::Rejected ? $latest : null;
    }

    /**
     * Processes and stores an upload (already validated for type and size by the form).
     *
     * @throws InvalidArgumentException not_image | too_small | too_large
     */
    public function upload(User $user, UploadedFile $file): ProfilePhoto
    {
        $source = $file->getRealPath();
        $info = @getimagesize($source);

        if ($info === false || ! in_array($info['mime'] ?? '', self::MIMES, true)) {
            throw new InvalidArgumentException('not_image');
        }

        [$width, $height] = $info;
        if ($width * $height > config('zaryab.photos.max_pixels')) {
            throw new InvalidArgumentException('too_large');
        }
        if (min($width, $height) < config('zaryab.photos.min_edge')) {
            throw new InvalidArgumentException('too_small');
        }

        $image = @imagecreatefromstring((string) file_get_contents($source));
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('not_image');
        }

        $image = $this->orient($image, $info['mime'], $source);
        $full = $this->fit($image, (int) config('zaryab.photos.max_edge'));
        $thumb = $this->squareThumb($image, (int) config('zaryab.photos.thumb_edge'));

        $disk = (string) config('zaryab.photos.disk');
        $name = (string) Str::uuid();
        $path = "{$user->id}/{$name}.jpg";
        $thumbPath = "{$user->id}/{$name}_t.jpg";
        $fullBytes = $this->jpeg($full);

        Storage::disk($disk)->put($path, $fullBytes);
        Storage::disk($disk)->put($thumbPath, $this->jpeg($thumb));

        try {
            $photo = DB::transaction(function () use ($user, $disk, $path, $thumbPath, $full, $fullBytes) {
                // A newer upload supersedes a photo still waiting for review.
                $stale = ProfilePhoto::where(['user_id' => $user->id, 'status' => PhotoStatus::Pending->value])->lockForUpdate()->get();
                foreach ($stale as $old) {
                    $this->discard($old, PhotoStatus::Removed);
                }

                return ProfilePhoto::create([
                    'user_id' => $user->id,
                    'disk' => $disk,
                    'path' => $path,
                    'thumb_path' => $thumbPath,
                    'width' => imagesx($full),
                    'height' => imagesy($full),
                    'size_bytes' => strlen($fullBytes),
                    'status' => PhotoStatus::Pending,
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk($disk)->delete([$path, $thumbPath]);

            throw $e;
        }

        $this->audit->log('photo.uploaded', $user, ['photo' => $photo->uuid], $user);

        return $photo;
    }

    /** Member removes their photo(s): both the approved and any pending one. */
    public function removeAll(User $user): void
    {
        DB::transaction(function () use ($user) {
            ProfilePhoto::where('user_id', $user->id)
                ->whereIn('status', [PhotoStatus::Approved->value, PhotoStatus::Pending->value])
                ->lockForUpdate()->get()
                ->each(fn (ProfilePhoto $p) => $this->discard($p, PhotoStatus::Removed));
        });

        $this->audit->log('photo.removed', $user, [], $user);
    }

    public function approve(ProfilePhoto $photo, User $moderator): void
    {
        $this->authorize($moderator);

        DB::transaction(function () use ($photo, $moderator) {
            $photo = ProfilePhoto::whereKey($photo->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($photo);

            ProfilePhoto::where(['user_id' => $photo->user_id, 'status' => PhotoStatus::Approved->value])
                ->lockForUpdate()->get()
                ->each(fn (ProfilePhoto $old) => $this->discard($old, PhotoStatus::Replaced));

            $photo->forceFill([
                'status' => PhotoStatus::Approved,
                'reviewed_by' => $moderator->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ])->save();
        });

        $this->audit->log('photo.approved', $photo->user, ['photo' => $photo->uuid], $moderator);
        $photo->user->notify(new PhotoReviewed(approved: true));
    }

    public function reject(ProfilePhoto $photo, User $moderator, string $reason): void
    {
        $this->authorize($moderator);
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) {
            throw new InvalidArgumentException('reason');
        }

        DB::transaction(function () use ($photo, $moderator, $reason) {
            $photo = ProfilePhoto::whereKey($photo->id)->lockForUpdate()->firstOrFail();
            $this->assertPending($photo);

            $photo->forceFill([
                'reviewed_by' => $moderator->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);
            $this->discard($photo, PhotoStatus::Rejected);
        });

        $this->audit->log('photo.rejected', $photo->user, ['photo' => $photo->uuid, 'reason' => $reason], $moderator);
        $photo->user->notify(new PhotoReviewed(approved: false, reason: $reason));
    }

    /** Sets a final status and deletes the files after the transaction commits. */
    private function discard(ProfilePhoto $photo, PhotoStatus $status): void
    {
        $files = array_filter([$photo->path, $photo->thumb_path]);
        $disk = $photo->disk;

        $photo->forceFill(['status' => $status, 'path' => null, 'thumb_path' => null])->save();

        DB::afterCommit(fn () => $files === [] ? null : Storage::disk($disk)->delete($files));
    }

    private function assertPending(ProfilePhoto $photo): void
    {
        if ($photo->status !== PhotoStatus::Pending) {
            throw new InvalidArgumentException('not_pending');
        }
    }

    private function authorize(User $moderator): void
    {
        if (! $moderator->can('photos.moderate')) {
            throw new AuthorizationException;
        }
    }

    /** Applies the EXIF orientation of camera JPEGs before the metadata is discarded. */
    private function orient(GdImage $image, string $mime, string $path): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function fit(GdImage $image, int $maxEdge): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $maxEdge / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        return $this->resample($image, 0, 0, $w, $h, $nw, $nh);
    }

    private function squareThumb(GdImage $image, int $edge): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        // Portraits: keep the upper part, where faces usually are.
        $x = (int) (($w - $side) / 2);
        $y = $h > $w ? (int) (($h - $side) / 4) : 0;

        return $this->resample($image, $x, $y, $side, $side, min($edge, $side), min($edge, $side));
    }

    private function resample(GdImage $src, int $x, int $y, int $w, int $h, int $nw, int $nh): GdImage
    {
        $dst = imagecreatetruecolor($nw, $nh);
        // Flatten transparency (PNG/WebP) onto white.
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $nw, $nh, $w, $h);

        return $dst;
    }

    private function jpeg(GdImage $image): string
    {
        ob_start();
        $ok = imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();

        if (! $ok || $bytes === '') {
            throw new RuntimeException('JPEG encoding failed.');
        }

        return $bytes;
    }
}
