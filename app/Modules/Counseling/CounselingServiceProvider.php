<?php

namespace App\Modules\Counseling;

use App\Modules\Counseling\Console\ExpirePendingAppointments;
use App\Modules\Counseling\Http\Controllers\CounselingFileController;
use App\Modules\Counseling\Livewire\Center;
use App\Modules\Counseling\Livewire\CounselingPage;
use App\Modules\Counseling\Livewire\CounselorCase;
use App\Modules\Counseling\Livewire\CounselorWorkspace;
use App\Modules\Counseling\Livewire\Member;
use App\Modules\Counseling\Meetings\MeetingProviders;
use App\Modules\Counseling\Services\CenterAccess;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class CounselingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per request: which center the signed-in user works for.
        $this->app->scoped(CenterAccess::class);
        $this->app->singleton(MeetingProviders::class);
    }

    public function boot(): void
    {
        Livewire::component('counseling.page', CounselingPage::class);
        Livewire::component('counseling.workspace', CounselorWorkspace::class);
        Livewire::component('counseling.case', CounselorCase::class);
        Livewire::component('counseling.member.center', Member\CenterProfile::class);
        Livewire::component('counseling.member.counselor', Member\CounselorBooking::class);
        Livewire::component('counseling.member.appointments', Member\MyAppointments::class);
        Livewire::component('counseling.center.dashboard', Center\Dashboard::class);
        Livewire::component('counseling.center.application', Center\ApplicationForm::class);
        Livewire::component('counseling.center.counselors', Center\CounselorList::class);
        Livewire::component('counseling.center.counselor-editor', Center\CounselorEditor::class);
        Livewire::component('counseling.center.schedule', Center\CounselorSchedule::class);
        Livewire::component('counseling.center.holidays', Center\Holidays::class);
        Livewire::component('counseling.center.appointments', Center\Appointments::class);
        Livewire::component('counseling.center.team', Center\Team::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ExpirePendingAppointments::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('counseling:expire-pending')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
        });

        Route::middleware(['web', 'auth', 'active'])->group(function () {
            // Members: discovery, booking, own appointments and consent-based cases.
            Route::middleware('role:member')->group(function () {
                Route::get('/counseling', CounselingPage::class)->name('counseling');
                Route::get('/counseling/appointments', Member\MyAppointments::class)->name('counseling.appointments');
                Route::get('/counseling/centers/{center}', Member\CenterProfile::class)->whereNumber('center')->name('counseling.center');
                Route::get('/counseling/counselors/{counselor}', Member\CounselorBooking::class)->whereNumber('counselor')->name('counseling.counselor');
            });

            // Counselors (own cases) and center managers (their center's cases).
            Route::middleware('role:counselor|center_manager')->group(function () {
                Route::get('/counselor', CounselorWorkspace::class)->name('counselor.index');
                Route::get('/counselor/cases/{case}', CounselorCase::class)->whereNumber('case')->name('counselor.case');
            });

            // Center panel: the center is always the signed-in user's own (CenterAccess).
            Route::middleware('role:center_manager')->prefix('center')->name('center.')->group(function () {
                Route::get('/', Center\Dashboard::class)->name('dashboard');
                Route::get('/application', Center\ApplicationForm::class)->name('application');
                Route::get('/counselors', Center\CounselorList::class)->name('counselors');
                Route::get('/counselors/new', Center\CounselorEditor::class)->name('counselors.create');
                Route::get('/counselors/{counselor}', Center\CounselorEditor::class)->whereNumber('counselor')->name('counselors.edit');
                Route::get('/counselors/{counselor}/schedule', Center\CounselorSchedule::class)->whereNumber('counselor')->name('counselors.schedule');
                Route::get('/holidays', Center\Holidays::class)->name('holidays');
                Route::get('/appointments', Center\Appointments::class)->name('appointments');
                Route::get('/team', Center\Team::class)->name('team');
            });

            // Private files: authorized per request, never public URLs.
            Route::post('/counseling/centers/{center}/documents/{type}/{counselor?}', [CounselingFileController::class, 'upload'])
                ->middleware('throttle:30,1')->whereNumber(['center', 'type', 'counselor'])->name('counseling.document.upload');
            Route::get('/counseling/documents/{document}', [CounselingFileController::class, 'document'])->whereNumber('document')->name('counseling.document');
            Route::get('/counseling/media/center/{center}', [CounselingFileController::class, 'logo'])->whereNumber('center')->name('counseling.logo');
            Route::get('/counseling/media/counselor/{counselor}', [CounselingFileController::class, 'photo'])->whereNumber('counselor')->name('counseling.photo');
        });
    }
}
