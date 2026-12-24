<?php

namespace App\Modules\Counseling\Livewire\Concerns;

use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\CounselingDocument;
use App\Modules\Counseling\Models\CounselingDocumentType;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CounselingDocuments;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\WithFileUploads;

/**
 * Upload / remove documents for the center (or one of its counselors). A file is sent as soon
 * as it is chosen; the browser shows upload progress and the server checks type, size and content.
 */
trait HandlesDocuments
{
    use WithFileUploads;

    abstract protected function documentOwner(): array;   // [CounselingCenter, ?Counselor]

    public function deleteDocument(int $id): void
    {
        [$center, $counselor] = $this->documentOwner();
        $document = CounselingDocument::where(['counseling_center_id' => $center->id, 'counselor_id' => $counselor?->id])->findOrFail($id);
        try {
            app(CounselingDocuments::class)->delete($document, Auth::user());
        } catch (InvalidArgumentException) {
            $this->addError('documents', 'هنگام بررسی درخواست یا پس از پذیرش مدرک، حذف آن امکان‌پذیر نیست.');
        }
    }

    /** Document types with the uploads for this owner. */
    protected function documentRows(): array
    {
        [$center, $counselor] = $this->documentOwner();
        $docs = CounselingDocument::where(['counseling_center_id' => $center->id, 'counselor_id' => $counselor?->id])->latest('id')->get()->groupBy('document_type_id');

        $target = ['center' => $center->id, 'counselor' => $counselor?->id];

        return CounselingDocumentType::for($counselor ? 'counselor' : 'center')->get()
            ->map(fn ($type) => ['type' => $type, 'uploadUrl' => route('counseling.document.upload', $target + ['type' => $type->id], false), 'documents' => $docs[$type->id] ?? collect()])->all();
    }
}
