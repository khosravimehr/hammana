<?php

namespace App\Modules\Questionnaires;

use App\Modules\Questionnaires\Console\InstallBankCommand;
use App\Modules\Questionnaires\Livewire\QuestionnaireForm;
use App\Modules\Questionnaires\Livewire\QuestionnaireList;
use App\Modules\Questionnaires\Livewire\QuestionnaireReview;
use App\Modules\Questionnaires\Services\MemberBank;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class QuestionnairesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Published items are immutable, so caching them for one request/job is safe.
        $this->app->scoped(MemberBank::class);
    }

    public function boot(): void
    {
        Livewire::component('questionnaires.list', QuestionnaireList::class);
        Livewire::component('questionnaires.form', QuestionnaireForm::class);
        Livewire::component('questionnaires.review', QuestionnaireReview::class);

        if ($this->app->runningInConsole()) {
            $this->commands([InstallBankCommand::class]);
        }

        Route::middleware(['web', 'auth', 'active', 'role:member'])->group(function () {
            Route::get('/questionnaire', QuestionnaireList::class)->name('questionnaires.index');
            Route::get('/questionnaire/{questionnaire}', QuestionnaireForm::class)->whereNumber('questionnaire')->name('questionnaires.show');
            Route::get('/questionnaire/{questionnaire}/review', QuestionnaireReview::class)->whereNumber('questionnaire')->name('questionnaires.review');
        });
    }
}
