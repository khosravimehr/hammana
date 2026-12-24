<?php

use App\Modules\Admin\Http\Controllers\DashboardController;
use App\Modules\Admin\Http\Controllers\RolesController;
use App\Modules\Admin\Livewire\AuditLogIndex;
use App\Modules\Admin\Livewire\CompatibilityReports;
use App\Modules\Admin\Livewire\CounselingAdmin;
use App\Modules\Admin\Livewire\CounselingCenterReview;
use App\Modules\Admin\Livewire\CounselingCounselorReview;
use App\Modules\Counseling\Livewire\Center\ApplicationForm;
use App\Modules\Counseling\Livewire\Center\CounselorEditor;
use App\Modules\Counseling\Livewire\Center\CounselorSchedule;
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

// Group middleware (AdminServiceProvider): web, auth, active, can:admin.access.

Route::get('/', DashboardController::class)->name('dashboard');

Route::get('/users', UserIndex::class)->middleware('can:members.view')->name('users.index');
Route::get('/users/{user}', UserShow::class)->middleware('can:members.view')->name('users.show');

Route::get('/roles', RolesController::class)->middleware('can:roles.view')->name('roles');
Route::get('/settings', SettingsEditor::class)->middleware('can:settings.manage')->name('settings');
Route::get('/audit', AuditLogIndex::class)->middleware('can:audit.view')->name('audit');

Route::get('/photos', PhotoModeration::class)->middleware('can:photos.moderate')->name('photos');
Route::get('/identity', IdentityVerificationIndex::class)->middleware('can:identity.view')->name('identity');
Route::get('/profile-attributes', ProfileAttributeIndex::class)->middleware('can:profile_attributes.manage')->name('profile-attributes');

Route::get('/questionnaires', QuestionnaireIndex::class)->middleware('can:questionnaires.manage')->name('questionnaires.index');
Route::get('/questionnaires/{questionnaire}', QuestionnaireEditor::class)->middleware('can:questionnaires.manage')->whereNumber('questionnaire')->name('questionnaires.edit');
Route::get('/questionnaires/{questionnaire}/preview', QuestionnairePreview::class)->middleware('can:questionnaires.manage')->whereNumber('questionnaire')->name('questionnaires.preview');
Route::get('/questionnaire-domains', QuestionnaireDomains::class)->middleware('can:questionnaires.manage')->name('questionnaire-domains');
Route::get('/compatibility-reports', CompatibilityReports::class)->middleware('can:compatibility.reports')->name('compatibility-reports');
Route::get('/matching-rules', MatchingRuleIndex::class)->middleware('can:matching.manage')->name('matching-rules');
Route::get('/reports', ReportIndex::class)->middleware('can:reports.view')->name('reports');
Route::get('/introductions', IntroductionIndex::class)->middleware('can:introductions.view')->name('introductions');

Route::get('/membership', MembershipAdmin::class)->middleware('can:membership.manage')->name('membership');
Route::get('/payments', PaymentsAdmin::class)->middleware('can:payments.view')->name('payments');
Route::get('/referrals', ReferralsAdmin::class)->middleware('can:referrals.view')->name('referrals');
Route::get('/counseling', CounselingAdmin::class)->middleware('can:counseling.view')->name('counseling');
Route::get('/counseling/centers/{center}', CounselingCenterReview::class)->middleware('can:counseling.view')->name('counseling.center');
Route::get('/counseling/centers/{center}/edit', ApplicationForm::class)->middleware('can:counseling.manage')->name('counseling.center.edit');
Route::get('/counseling/centers/{center}/counselors/new', CounselorEditor::class)->middleware('can:counseling.manage')->name('counseling.center.counselor.create');
Route::get('/counseling/counselors/{counselor}', CounselingCounselorReview::class)->middleware('can:counseling.view')->name('counseling.counselor');
Route::get('/counseling/counselors/{counselor}/edit', CounselorEditor::class)->middleware('can:counseling.manage')->whereNumber('counselor')->name('counseling.counselor.edit');
Route::get('/counseling/counselors/{counselor}/schedule', CounselorSchedule::class)->middleware('can:counseling.manage')->whereNumber('counselor')->name('counseling.counselor.schedule');
Route::get('/legal', LegalDocuments::class)->middleware('can:legal.manage')->name('legal');
Route::get('/providers', ProviderSettingsPage::class)->middleware(['can:providers.configure', 'password.recent'])->name('providers');
Route::get('/notification-templates', NotificationTemplates::class)->middleware('can:notifications.manage')->name('notification-templates');
