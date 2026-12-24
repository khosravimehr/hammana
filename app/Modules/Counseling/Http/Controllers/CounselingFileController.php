<?php

namespace App\Modules\Counseling\Http\Controllers;

use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingDocument;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CenterAccess;
use App\Modules\Counseling\Services\CounselingDocuments;
use App\Modules\Counseling\Models\CounselingDocumentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use League\Flysystem\FilesystemException;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams private counseling files after an authorization check. Storage paths are never
 * exposed; unauthorized requests get 404 so existence is not confirmed.
 */
class CounselingFileController
{
    private const HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public function upload(Request $request, CenterAccess $access, CounselingDocuments $documents, int $center, int $type, ?int $counselor = null): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->can('counseling.manage') || $access->belongsTo($actor, $center, 'manage'), 404);
        $application = CounselingCenter::findOrFail($center);
        $person = $counselor === null ? null : $application->counselors()->findOrFail($counselor);
        $category = CounselingDocumentType::for($person ? 'counselor' : 'center')->findOrFail($type);
        $request->validate(['document' => ['required', 'file']]);

        try {
            $documents->upload($application, $person, $category, $request->file('document'), $actor);
        } catch (InvalidArgumentException $e) {
            $message = match ($e->getMessage()) {
                'size' => 'حجم فایل مجاز نیست.',
                'type', 'content' => 'فقط فایل PDF یا تصویر (JPG، PNG، WebP) سالم پذیرفته می‌شود.',
                'locked' => 'درخواست در حال بررسی است؛ تا اعلام نتیجه نمی‌توانید مدارک را تغییر دهید.',
                default => 'بارگذاری انجام نشد.',
            };

            return response()->json(['message' => $message], 422);
        } catch (FilesystemException) {
            return response()->json(['message' => 'ذخیره مدرک انجام نشد. دوباره تلاش کنید.'], 503);
        }

        return response()->json(['saved' => true], 201, self::HEADERS);
    }

    public function document(Request $request, CounselingDocument $document, CounselingDocuments $documents): StreamedResponse
    {
        abort_unless($documents->canView($request->user(), $document), 404);
        $disk = Storage::disk($document->disk);
        abort_unless($disk->exists($document->path), 404);
        $name = 'document-'.$document->id.'.'.pathinfo($document->path, PATHINFO_EXTENSION);
        $inline = $document->mime === 'application/pdf' || str_starts_with($document->mime, 'image/');

        return $disk->response($document->path, $name, self::HEADERS + [
            'Content-Type' => $document->mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** Center logo: public to signed-in users once the center is operational; always to its own team and admins. */
    public function logo(Request $request, CounselingCenter $center, CenterAccess $access): StreamedResponse
    {
        abort_unless($center->logo_path && ($center->isOperational() || $this->manages($request, $center->id, $access)), 404);

        return $this->image($center->logo_path);
    }

    public function photo(Request $request, Counselor $counselor, CenterAccess $access): StreamedResponse
    {
        abort_unless($counselor->photo_path && ($counselor->isBookable() || $this->manages($request, $counselor->counseling_center_id, $access)), 404);

        return $this->image($counselor->photo_path);
    }

    private function manages(Request $request, int $centerId, CenterAccess $access): bool
    {
        $user = $request->user();

        return $user->can('counseling.view') || $user->can('counseling.manage') || $access->belongsTo($user, $centerId);
    }

    private function image(string $path): StreamedResponse
    {
        $disk = Storage::disk('counseling');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, self::HEADERS + ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'inline']);
    }
}
