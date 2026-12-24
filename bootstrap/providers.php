<?php

use App\Modules\Accounts\AccountsServiceProvider;
use App\Modules\Admin\AdminServiceProvider;
use App\Modules\Counseling\CounselingServiceProvider;
use App\Modules\Family\FamilyServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Introductions\IntroductionsServiceProvider;
use App\Modules\Matching\MatchingServiceProvider;
use App\Modules\Members\MembersServiceProvider;
use App\Modules\Membership\MembershipServiceProvider;
use App\Modules\Messaging\MessagingServiceProvider;
use App\Modules\Notifications\NotificationsServiceProvider;
use App\Modules\Operations\OperationsServiceProvider;
use App\Modules\Questionnaires\QuestionnairesServiceProvider;
use App\Modules\Referrals\ReferralsServiceProvider;
use App\Modules\Wallet\WalletServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    NotificationsServiceProvider::class,
    AccountsServiceProvider::class,
    IdentityServiceProvider::class,
    MembersServiceProvider::class,
    QuestionnairesServiceProvider::class,
    MatchingServiceProvider::class,
    WalletServiceProvider::class,
    MembershipServiceProvider::class,
    IntroductionsServiceProvider::class,
    ReferralsServiceProvider::class,
    MessagingServiceProvider::class,
    FamilyServiceProvider::class,
    CounselingServiceProvider::class,
    AdminServiceProvider::class,
    OperationsServiceProvider::class,
];
