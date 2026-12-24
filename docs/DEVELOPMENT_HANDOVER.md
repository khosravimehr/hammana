# Development handover · 2026-12-19

2026-12-24 · Updated resources/views/home.blade.php with the escaped site.tagline headline, a passage on shared perspectives in marriage, feature descriptions and FAQs. Blank slogans use a Persian fallback. No schema or configuration changes. FoundationTest passed (11 tests, 77 assertions), npm run build passed and node scripts/check-home.cjs passed against the local preview. The general browser smoke script now checks stable homepage copy independently of the configured slogan.

FamilyService::incomingProfiles now includes accepted incoming introductions. The reply deadline only filters pending requests. FamilyHome counts exclude overdue pending requests. Confirmed one eligible profile in the read-only local preview and verified the Livewire render. FamilyTest and IntroductionTest passed 25 tests with 191 assertions.

2026-12-24 · Replaced the meeting invitation flow with FamilyService::incomingProfiles and the existing introductions permission on FamilyHome. No migration needed. The unused family_meetings table and migration entry from the earlier local preview were left intact to preserve data. The introduction dashboard and credit flow remain unchanged.

2026-12-24 · AppointmentService and the member and center Livewire screens now manage contact sharing. Apply 2026_12_24_000001_add_contact_sharing_to_counseling_appointments.php before serving these changes. Applied only to local preview and verified earlier records stayed private. Counseling tests passed on SQLite including revocation, center isolation and staff restrictions.

2026-12-24 · CreditLedger and MyCredits implement member transfers on /credits. OtpService binds the credit_transfer purpose to a specific intent. The code is consumed before retryable ledger writes. Accounts are locked in ascending order. Each source lot creates a transfer_out entry paired with a transfer_in entry and a new lot retaining expiry. No migration. Deploy updated LotKind and TransactionType readers together before allowing writes. Verify SMS delivery in staging. The otp_credit_transfer template uses code, amount and last four digits, with the existing gateway text fallback when no provider template is mapped. CreditTransferTest passed 7 tests with 107 assertions including simulated recipient write failure. No live SMS or MySQL concurrency test.

Admin verification regression results on 2026-12-24 — 349 SQLite memory tests passed with 3493 assertions. The final focused run passed 31 tests with 157 assertions. Live Zohal and interactive browser checks remain unverified.

2026-12-24 · UserShow and IdentityVerificationService support an explicit admin_direct lookup regardless of member automation. Requires identity.view and identity.retry, checked at submission and execution. Manual approval and rejection require identity.override. RunIdentityVerification carries a random request key matched against the pending result_code to prevent stale execution. A timed-out job becomes an error after 15 minutes via identity:retry-due. No schema change. Confirm provider configuration and restart queue workers before deploying. Tests use simulated Zohal responses.

2026-12-24 · Final identity review regression run passed 345 tests with 3466 assertions on SQLite memory. No real Zohal requests or browser session were used for this change.

2026-12-24 · Added identity.direct_lookup in config/zaryab-settings.php. Existing settings permissions and identity.override govern configuration and review. IdentityVerificationService resolves adapters only when needed. Settings are scoped per request or queue job. Manual submissions use result_code manual_pending, the existing attempt ID and subject hash to reject stale decisions. Results, timestamps and reviewer IDs are recorded in the existing attempt and audit tables. The current review reason stays on the protected verification record. No migration or external integration changes. The scheduler skips manual requests. The operations doctor reports explicitly selected manual mode and still flags missing credentials in direct mode. Restart long-running workers when deploying these changes.

2026-12-24 · Renamed the application and Composer package to hammana. Persian copy uses هم‌مانا. Updated layouts, account and dashboard views, SMS defaults, seeds and documentation. branded_text renders legacy platform copy without modifying stored records. Local APP_NAME changed while pinning previous session, cache and Redis prefixes. Keep existing technical namespaces, provider identifiers, database paths and demo credentials for compatibility. No migration. SQLite memory tests passed with 341 tests and 3437 assertions. Local public routes and Chrome login layouts passed. External delivery was not tested.

2026-12-22 · Accounts, family, counseling, staff creation, admin lookups, demo data and browser scripts use mobile. The User model hides the mandatory legacy username column and fills it with random bytes encoded as hex for new accounts. Old values cannot authenticate. No schema or existing account changes. Throttling groups equivalent number formats. SQLite memory suite passed 340 tests with 3424 assertions. scripts/check-login.cjs verified the local login form at 390 and 1280 pixels. Full interactive sign-in was covered by Livewire tests only.

2026-12-22 · ReferralService now extends membership and grants a referral credit lot in one transaction using the reward ID for deduplication. Added referrals.credits_per_friend to config/zaryab-settings.php. MyCredits reads historical days and original grant amounts from existing records. Membership and referral views share referrals/reward-terms.blade.php. The 15-minute evaluator also handles unpaid groups after a threshold reduction. No migration or retroactive credit for previously paid groups. SQLite memory suite passed 339 tests with 3431 assertions. Focused ReferralTest including the added scheduler case passed 11 tests with 102 assertions. Browser and MySQL concurrency checks remain unverified for this change.

2026-12-22 · ReferralService checks sender identity before creating a referral or sending SMS. ReferralsPage and referrals/page.blade.php use the same eligibility rule. ReferralTest passed 9 tests with 86 assertions in SQLite memory, including direct submissions with neither or only one verified check. No schema or configuration changes. Browser and live SMS delivery were not tested for this change.

Read [project status](PROJECT_STATUS.md), [business rules](BUSINESS_RULES.md) and [counseling](COUNSELING_MODULE.md). The workspace is a source snapshot without .git. There are no new schema migrations, dependencies, application configuration changes, commits or deployments. Leave existing databases and .env untouched.

## Changes

- app/Modules/Counseling/Services/CenterApplications.php and CounselorRegistry.php, Livewire/Center/CounselorEditor.php, resources/views/components/layouts/app.blade.php and resources/views/counseling/center/{dashboard,counselors,counselor-editor}.blade.php expose pre-approval preparation and clarify formal submission. Center decisions clear memoized membership data.
- Services/ApprovalWorkflow.php and CounselingDocuments.php serialize document changes and approval checks. Livewire/Concerns/HandlesDocuments.php explains deletion restrictions.
- Models/Counselor.php hydrates the inverse method relationship for in-person location display. Services/ScheduleService.php, AvailabilityService.php and AppointmentService.php enforce booking locks, breaks, closure conflicts, time conversion, member conflicts and expiry checks. Livewire/Center/Appointments.php explains failures. Services/CounselingNotifier.php sends suspension follow-up notices.
- app/Modules/Questionnaires/Services/ProgressService.php handles competing first writes to a member/version progress row. The parallel introduction test reproduced a duplicate key during eligibility checks.
- tests/Feature/Counseling/{ApplicationsTest,BookingsTest}.php, tests/Concurrency/{ConcurrencyTest,worker}.php and tests/TestCase.php add coverage and an opt-in forward-only memory test path. Updated AGENTS.md, BUSINESS_RULES.md, PROJECT_STATUS.md, COUNSELING_MODULE.md, COUNSELING-DESIGN.md and this handover.

## Decisions and follow-up

1. Original D3 delayed counselor registration. The takeover explicitly permits preparing profiles and credentials earlier. Formal submission still waits for center approval. Confirm whether parallel formal review is desired.
2. Keep existing confirmed sessions on suspension. Notify both sides for individual follow-up. Closures overlapping active appointments require resolving those appointments first. Shortening a session by rescheduling into a changed duration is blocked.
3. Pending holds last until session start. Ensure the scheduler runs counseling:expire-pending every 15 minutes. Confirm any desired shorter hold policy before changing it.
4. Verify live provider behavior in authorized staging, production-equivalent MySQL 8 locking, long session recovery, mobile modals, schedule exceptions and full admin permissions. The existing browser smoke and default MySQL suite need isolation review before running.
5. The configured database was never inspected for installed versions, pending migrations or bank counts. Verify those separately before release.

## Verification

Baseline used PHP 8.3.36 with isolated SQLite forward migrations and seeds, passing 312 tests and 2,814 assertions. Headless Chrome exercised a separate temporary SQLite fixture through Laravel's development router. Registration page, login, dashboard, counselor list and editor loaded RTL with Livewire and no horizontal overflow at 375px. The editor fit 1280px too. Browser OTP and real SMS were outside this check. See PROJECT_STATUS.md for coverage boundaries.

Final Unit and Feature run via AGENTS.md passed 318 tests, 2,872 assertions. The focused counseling run passed 15 tests, 119 assertions. A separate local MariaDB 10.4.32 instance with a new temporary data directory, forward migrations, test drivers and explicit_defaults_for_timestamp=1 passed all six multi-process tests, 81 assertions. Eight workers contested one counselor slot across two methods with exactly one success. The initial MariaDB default rejected an existing ends_at migration. Explicit timestamp defaults applied only to the temporary process. Temporary launcher files were removed from the project. Temporary database and browser profiles may remain under the Windows temporary directory.

## Review and overnight scheduling · 2026-12-21

Changed Counseling services ApprovalWorkflow, CenterApplications, CounselorRegistry and AvailabilityService, Admin Livewire concern ReviewsCounselingApplication, both admin counseling review Blade views and feature tests ReviewTest and BookingsTest. No migrations, dependencies or environment changes.

Fixed broken counselor review rendering, read-only review controls, stale duplicate review transitions and missing required-field checks at approval. Combined overlapping same-method windows and preserved overnight slot cadence with following-day closure checks. See COUNSELING_MODULE.md.

SQLite baseline passed 15 counseling tests with 119 assertions. Unit and Feature passed 323 tests with 2,909 assertions. One additional stale-review regression was then added and the final counseling suite passed 21 tests with 160 assertions. Chrome on isolated SQLite at 375×390 verified RTL admin login, counselor review, scrollable correction dialog, visible footer and persisted feedback after reload. Temporary launchers removed. No live integrations or concurrency suites rerun. Next verify actual browser uploads, parallel document decisions and multi-day calendar boundaries.

## Local verification and integrations · 2026-12-21

Local preview runs at http://127.0.0.1:8096 with a newly seeded, ignored storage/app/private/zaryab-preview.sqlite. Restart on this machine with scripts\preview.cmd after the current server stops. The script requires the existing preview file and uses loopback, database sessions, synchronous queue and existing local test drivers. Demo access is described in README.md. Do not expose this development server publicly. The configured MySQL service was unavailable. No .env, production, schema, package or existing database changes. No scheduler was started.

Changes include Counselor::scheduledFor, CounselingPage, CenterProfile, center Appointments and the member counselor Blade template. GoogleAuthController checks callback intent and provider ID. ZohalClient and ZohalNationalIdentityVerifier reject invalid success data and avoid redirects. KavenegarSmsGateway checks acknowledgement status. ZarinpalGateway requires successful HTTP, a known success code and a numeric reference. Indeterminate verification stays available for reconciliation. Tests added in BookingsTest, QuestionnaireTest, ProviderBoundaryTest and ConcurrencyTest with worker.php. Browser and MariaDB launchers used temporary test data and were removed.

Baseline 324 tests / 2,913 assertions. Final isolated SQLite Unit and Feature 330 / 3,219. Separate disposable MariaDB 10.4 with explicit timestamp defaults and forward-only migrations 7 / 89. Chrome used a temporary copy of the demo DB, 375px manager/member and 1280px administrator. Verified 19 routes, PDF upload after reload, next week, booking redirect and session ping HTTP 204. Temporary test profiles and databases may remain in Windows temp.

Remaining release checks include MySQL 8, scheduler and workers, staging OAuth, SMS, both identity calls, payment settlement, long idle browser recovery and infrastructure security. No real identities, SMS or financial transactions were sent. Configure live credentials only through approved provider settings or secret storage.

## Counselor credential feedback · 2026-12-21

HandlesDocuments, the shared counseling document partial and ReviewTest now cover per-type confirmation after storage, oversized and empty file feedback, upload failures and retries. Chrome on an isolated preview copy verified a manager selecting a counselor's documents, oversized and malformed PDF rejection, a Persian-named PNG, replacement PDF and persistence after reload. Counseling suite passed 23 tests with 173 assertions. The original silent failure was not reproduced with a valid PDF. The old control lacked success feedback. Credential management remains scoped to authorized managers and administrators.

## Credential upload handoff · 2026-12-21

This supersedes the earlier upload feedback entry. The preview received temporary files without a final save request. The exact client-side cause was not reproduced in isolated Chrome. The shared document partial now posts a single authenticated, CSRF-protected multipart request to counseling.document.upload. CounselingFileController scopes the application and calls CounselingDocuments. Livewire refreshes the list only after persistence. A network timeout clears progress and prompts verification before retrying. HandlesDocuments still manages listing and deletion. No schema or permission changes.

Both reported PDFs passed in isolated Chrome, including success feedback and persistence after reload. The updated ReviewTest covers invalid content, successful uploads and cross-center denial. Counseling suite passed 23 tests with 174 assertions. No test uploads were attached to the user's preview records.

## Preview upload response fix · 2026-12-21

Confirmed PHP request startup emitted a temporary file fallback notice before JSON because the preview process could not write to the XAMPP upload directory. scripts/preview.cmd now sets and checks a private writable upload_tmp_dir and disables displayed PHP errors for this process only. Restarted port 8096. A multipart probe returned clean JSON. Chrome verified two 4 MB center uploads on an isolated SQLite copy with the same sandbox restrictions, both HTTP 201 and visible after reload. The original preview's saved pending document was preserved.

## Persian validation · 2026-12-22

lang/fa/validation.php covers all 135 message templates shipped by the installed Laravel version, including file, number, array, string and password variants. Field translations cover common, nested and dynamic inputs with Persian fallbacks. lang/fa.json supplies validation summaries. Existing local overrides and validation rules remain in place. tests/Feature/Foundation/PersianValidationTest.php checks the installed catalog and representative rendered messages. The focused run passed both tests. Browser-native messages and external provider text are outside this catalog.

## Questionnaire ranges · 2026-12-22

AnswerValidator names the missing «از» or «تا» endpoint and explains reversed ranges. The question partial renders nested errors once. QuestionnaireForm clears stale errors for that question on autosave. The Livewire regression covers both missing endpoints, reversed values and correction using Persian digits. Questionnaire suite passed 27 tests with 1,076 assertions.

## Referral reminders · 2026-12-22

The invitation form explains the configured threshold before sending. Register checks the verified session mobile for an active invitation. The shared Persian reminder also appears on the invited member dashboard while the referral is registered, with profile and identity links. Qualification, reward calculations and SMS templates are unchanged. Referral, registration and dashboard tests passed (19 tests, 144 assertions).
