<?php

namespace App\Modules\Admin;

use App\Modules\Admin\Livewire\AuditLogIndex;
use App\Modules\Admin\Livewire\CompatibilityReports;
use App\Modules\Admin\Livewire\CounselingAdmin;
use App\Modules\Admin\Livewire\IdentityVerificationIndex;
use App\Modules\Admin\Livewire\IntroductionIndex;
use App\Modules\Admin\Livewire\LegalDocuments;
use App\Modules\Admin\Livewire\MatchingRuleIndex;
use App\Modules\Admin\Livewire\MembershipAdmin;
use App\Modules\Admin\Livewire\NotificationTemplates;
use App\Modules\Admin\Livewire\PaymentsAdmin;
use App\Modules\Admin\Livewire\PhotoModeration;
use App\Modules\Admin\Livewire\ProfileAttributeIndex;
use App\Modules\Admin\Livewire\ProviderSettingsPage;
use App\Modules\Admin\Livewire\QuestionnaireDomains;
use App\Modules\Admin\Livewire\QuestionnaireEditor;
use App\Modules\Admin\Livewire\QuestionnaireIndex;
use App\Modules\Admin\Livewire\QuestionnairePreview;
use App\Modules\Admin\Livewire\ReferralsAdmin;
use App\Modules\Admin\Livewire\ReportIndex;
use App\Modules\Admin\Livewire\SettingsEditor;
use App\Modules\Admin\Livewire\UserIndex;
use App\Modules\Admin\Livewire\UserShow;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AdminServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Livewire::component('admin.user-index', UserIndex::class);
        Livewire::component('admin.user-show', UserShow::class);
        Livewire::component('admin.settings-editor', SettingsEditor::class);
        Livewire::component('admin.audit-log-index', AuditLogIndex::class);
        Livewire::component('admin.photo-moderation', PhotoModeration::class);
        Livewire::component('admin.identity-index', IdentityVerificationIndex::class);
        Livewire::component('admin.profile-attributes', ProfileAttributeIndex::class);
        Livewire::component('admin.questionnaire-index', QuestionnaireIndex::class);
        Livewire::component('admin.questionnaire-editor', QuestionnaireEditor::class);
        Livewire::component('admin.questionnaire-preview', QuestionnairePreview::class);
        Livewire::component('admin.questionnaire-domains', QuestionnaireDomains::class);
        Livewire::component('admin.compatibility-reports', CompatibilityReports::class);
        Livewire::component('admin.matching-rules', MatchingRuleIndex::class);
        Livewire::component('admin.reports', ReportIndex::class);
        Livewire::component('admin.introductions', IntroductionIndex::class);
        Livewire::component('admin.membership', MembershipAdmin::class);
        Livewire::component('admin.payments', PaymentsAdmin::class);
        Livewire::component('admin.referrals', ReferralsAdmin::class);
        Livewire::component('admin.counseling', CounselingAdmin::class);
        Livewire::component('admin.counseling-center', \App\Modules\Admin\Livewire\CounselingCenterReview::class);
        Livewire::component('admin.counseling-counselor', \App\Modules\Admin\Livewire\CounselingCounselorReview::class);
        Livewire::component('admin.notification-templates', NotificationTemplates::class);
        Livewire::component('admin.legal', LegalDocuments::class);
        Livewire::component('admin.providers', ProviderSettingsPage::class);

        Route::middleware(['web', 'auth', 'active', 'can:admin.access'])
            ->prefix('admin')
            ->name('admin.')
            ->group(__DIR__.'/routes.php');
    }
}
