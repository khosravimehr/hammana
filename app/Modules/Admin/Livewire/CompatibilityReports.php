<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Questionnaires\Services\AssessmentReports;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Aggregate questionnaire and compatibility figures (k-anonymous; no individual answers). */
#[Layout('components.layouts.admin')]
class CompatibilityReports extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    public bool $fresh = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('compatibility.reports'), 403);
    }

    public function refreshReport(): void
    {
        $this->fresh = true;
    }

    public function render(AssessmentReports $reports)
    {
        $data = $reports->build($this->fresh);
        $this->fresh = false;
        $questions = collect($data['questions']);
        if (trim($this->search) !== '') {
            $questions = $questions->filter(fn ($q) => str_contains($q['title'], trim($this->search)) || str_contains($q['domain'], trim($this->search)));
        }

        return view('admin.questionnaires.reports', [
            'data' => $data, 'questions' => $questions->values(), 'minGroup' => AssessmentReports::MIN_GROUP,
        ])->title('گزارش‌های ارزیابی هم‌خوانی');
    }
}
