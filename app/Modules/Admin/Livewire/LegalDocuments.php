<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Accounts\Models\LegalDocument;
use App\Modules\Accounts\Services\LegalAdminService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Versioned terms and privacy policy (legal.manage). Published versions are read-only. */
#[Layout('components.layouts.admin')]
#[Title('قوانین و حریم خصوصی')]
class LegalDocuments extends Component
{
    #[Url(except: 'terms')]
    public string $type = 'terms';

    #[Locked]
    public ?int $draftId = null;

    public string $title = '';

    public string $body = '';

    public string $change_summary = '';

    public bool $requires_reconsent = false;

    public bool $preview = false;

    #[Locked]
    public ?int $viewId = null;

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('legal.manage'), 403);
    }

    public function mount(): void
    {
        $this->type = array_key_exists($this->type, LegalAdminService::TYPES) ? $this->type : 'terms';
        $this->loadDraft();
    }

    public function updatedType(): void
    {
        $this->type = array_key_exists($this->type, LegalAdminService::TYPES) ? $this->type : 'terms';
        $this->reset('viewId', 'preview', 'notice');
        $this->loadDraft();
    }

    public function startDraft(LegalAdminService $legal): void
    {
        $legal->draft($this->type, Auth::user());
        $this->loadDraft();
        $this->notice = 'پیش‌نویس نسخه تازه از روی متن فعلی ساخته شد.';
    }

    public function saveDraft(LegalAdminService $legal): void
    {
        $this->validateDraft();
        $legal->save($this->draft(), $this->payload(), Auth::user());
        $this->noticeTone = 'success';
        $this->notice = 'پیش‌نویس ذخیره شد. تا انتشار، برای کاربران نمایش داده نمی‌شود.';
    }

    public function publish(LegalAdminService $legal): void
    {
        $this->validateDraft();
        $draft = $this->draft();
        $legal->save($draft, $this->payload(), Auth::user());

        try {
            $legal->publish($draft->fresh(), Auth::user());
        } catch (InvalidArgumentException $e) {
            $this->noticeTone = 'danger';
            $this->notice = match ($e->getMessage()) {
                'summary_required' => 'برای نسخه‌ای که پذیرش دوباره می‌خواهد، خلاصه تغییرات را بنویسید؛ همین متن به اعضا نمایش داده می‌شود.',
                'too_short' => 'متن سند کامل نیست.',
                default => 'انتشار ممکن نیست.',
            };

            return;
        }

        $this->reset('draftId', 'title', 'body', 'change_summary', 'requires_reconsent', 'preview');
        $this->noticeTone = 'success';
        $this->notice = 'نسخه تازه منتشر شد'.($draft->requires_reconsent ? ' و اعضا در ورود بعدی باید آن را بپذیرند.' : '.');
    }

    public function discard(LegalAdminService $legal): void
    {
        $legal->discard($this->draft(), Auth::user());
        $this->reset('draftId', 'title', 'body', 'change_summary', 'requires_reconsent', 'preview');
        $this->notice = 'پیش‌نویس حذف شد.';
    }

    public function view(int $id): void
    {
        $this->viewId = LegalDocument::where('type', $this->type)->whereNotNull('published_at')->findOrFail($id)->id;
    }

    public function render()
    {
        $versions = LegalDocument::where('type', $this->type)->whereNotNull('published_at')->orderByDesc('version')->get();
        $acceptances = DB::table('user_consents')->whereIn('legal_document_id', $versions->pluck('id'))
            ->selectRaw('legal_document_id, COUNT(*) as total')->groupBy('legal_document_id')->pluck('total', 'legal_document_id');

        return view('admin.legal', [
            'types' => LegalAdminService::TYPES,
            'versions' => $versions,
            'current' => LegalDocument::current($this->type),
            'acceptances' => $acceptances,
            'viewing' => $this->viewId ? $versions->firstWhere('id', $this->viewId) : null,
            'previewHtml' => $this->draftId && $this->preview ? (new LegalDocument(['body' => $this->body]))->html() : null,
        ]);
    }

    private function loadDraft(): void
    {
        $draft = LegalDocument::where('type', $this->type)->whereNull('published_at')->first();
        $this->draftId = $draft?->id;
        $this->title = (string) $draft?->title;
        $this->body = (string) $draft?->body;
        $this->change_summary = (string) $draft?->change_summary;
        $this->requires_reconsent = (bool) $draft?->requires_reconsent;
    }

    private function draft(): LegalDocument
    {
        return LegalDocument::whereNull('published_at')->where('type', $this->type)->findOrFail($this->draftId);
    }

    private function validateDraft(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'min:200', 'max:100000'],
            'change_summary' => [$this->requires_reconsent ? 'required' : 'nullable', 'string', 'max:500'],
        ], [
            'body.min' => 'متن سند کوتاه‌تر از حد معمول است.',
            'change_summary.required' => 'برای درخواست پذیرش دوباره، خلاصه تغییرات را بنویسید.',
        ], ['title' => 'عنوان', 'body' => 'متن', 'change_summary' => 'خلاصه تغییرات']);
    }

    /** @return array{title: string, body: string, change_summary: ?string, requires_reconsent: bool} */
    private function payload(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'change_summary' => $this->change_summary ?: null, 'requires_reconsent' => $this->requires_reconsent];
    }
}
