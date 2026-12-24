# Takeover audit · 2026-12-19

Public homepage · 2026-12-24 · COMPLETE for Persian feature copy and settings-driven headline. Verified with FoundationTest and Chrome at 390 and 1280 px.

Family summaries now include accepted and active incoming introductions after the original reply deadline. Verified the local family page renders the expected requester without their mobile number.

2026-12-24 · Family access restored to read-only. The introductions section shows five limited fields for eligible pending incoming requests. Tests cover permissions, expiry, blocked senders, revocation and privacy.

2026-12-24 · Counseling contact visibility implemented and checked with 25 counseling tests and 193 assertions. Local preview migration verified. Browser behavior unverified.

2026-12-24 · Introduction credit transfer in My Credits, verified through Livewire and SQLite. Includes SMS authorization, bilateral blocks, paired transfer history, original expiry, notifications and audit. Live delivery and simultaneous MySQL operations remain unverified.

2026-12-24 · User management offers independent manual and provider checks for national identity and mobile ownership. Livewire and simulated Zohal HTTP tests cover both adapters, mixed methods, missing credentials, permissions, timeouts and duplicate actions. No live external calls were made.

2026-12-24 · Identity review implemented in SettingsEditor, IdentityCenter, IdentityVerificationIndex and UserShow. Reviewed submissions use the existing pending, verified and failed states. Livewire tests cover separate approvals, denial, resubmission, permissions and queue handling. Live provider integration remains unverified.

2026-12-24 · hammana (هم‌مانا) branding is active. Six local public pages, Chrome login layouts at 390 and 1280 pixels, and 341 SQLite tests passed.

2026-12-22 · Password sign-in uses mobile across roles. Registration, security, administrative searches and demo tooling no longer require a separate login name. SQLite tests and local Chrome login layout checks passed.

2026-12-22 · Referral rewards and My Credit verified in SQLite memory tests. Admin settings control group size, days and credits per friend. The member sees lifetime awarded days and credits, current membership end and spendable credits separately. The scheduler retries eligible unpaid groups.

2026-12-22 · Referral sender eligibility verified in SQLite memory tests. Both identity checks are required to send. The Persian page retains progress and history and links unverified members to identity verification.

Initial inventory before changes. No Git metadata in this workspace. The roadmap predates the redesigned workflows. Status describes evidence here. Feature tests use a seeded in-memory database, never live provider accounts. See DEVELOPMENT_HANDOVER.md for subsequent results.

|Module and features|Initial status|Evidence and outstanding verification|
|---|---|---|
|Accounts, legal, access control|UNVERIFIED|Accounts registration, authentication, OTP, recovery, account lifecycle, legal versions and role middleware present. Check SMS delivery and optional Google configuration separately.|
|Identity|UNVERIFIED|Two provider checks, retry scheduling and send gate in Introductions. Verify real provider contracts separately.|
|Members, family, privacy|UNVERIFIED|Profile attributes, location, photo and family access paths have feature suites. Check actual storage visibility.|
|Questionnaires and matching|UNVERIFIED|Bank installer, versioned authoring, member answers and compatibility vectors. Check installed bank counts, conditional progress, missing answers and explanations against COMPATIBILITY-DESIGN.md.|
|Introductions and messaging|UNVERIFIED|Send and acceptance checks, locked transitions, configurable expiry and rejection refund. MySQL credit races and private chat need verification.|
|Membership, wallet, referrals|UNVERIFIED|Separate modules, payment drivers and configurable reward threshold and duration. Verify callbacks, carry and replay on isolated infrastructure.|
|Admin, moderation, reports, notifications|UNVERIFIED|Admin Livewire screens, permission checks, provider configuration, audit and SMS services. Verify staff matrix and delivery.|
|Operations and UI|UNVERIFIED|Health, pruning, scheduled work, session.js heartbeat and draft recovery, scrollable ui/modal. Check worker, 419 recovery, RTL and phone viewport in browser.|
|Counseling onboarding and discovery|UNVERIFIED|Both routes through shared services exist. Legacy tests mostly cover consent and referrals. See COUNSELING_MODULE.md.|
|Counseling booking and decisions|BROKEN|Booking discards locked counselor, confirmation checks time only, expiry writes stale rows. Rescheduling and case scheduling omit member conflict checks.|
|Counseling suspension|PARTIAL|New discovery gated, existing appointments retained. Verify explicit follow-up and block pending confirmations.|

## Verification after implementation

The baseline Unit and Feature suites passed 312 tests. The expanded run passed 318 tests with 2,872 assertions, including the original account, identity, questionnaire, matching, family, introduction, finance, administration, security, moderation, operations and notification suites. Those suites exercise local behavior with test providers. The initial UNVERIFIED rows remain subject to the live checks listed above.

|Counseling feature|Current status|Verification and remaining scope|
|---|---|---|
|Center OTP signup and admin draft creation|COMPLETE|Feature tests for both entry points. Chrome checked the registration page, login and panel. Real SMS delivery remains external.|
|Credential preparation before approval|COMPLETE|Owner uploaded counselor PDFs during center review. Cross-center download and editor access denied. Test pending decision timing separately if policy changes.|
|Review, corrections and history|PARTIAL|Admin feedback, resubmission, separate approvals and actor history tested. Full reviewer role matrix and concurrent document changes need further integration coverage.|
|Member discovery and booking|PARTIAL|Discovery, center, booking, confirmation, calendar and cancellation passed Livewire tests. Check all filter combinations and large histories.|
|Schedules and restrictions|PARTIAL|Breaks, closures, weekly overlap, stale suspensions and reschedule conflicts tested. Verify combined temporary hours, cross-midnight exceptions and changes after confirmation.|
|Notifications and consent|PARTIAL|In-app suspension notice, case consent and private notes tested. Verify production scheduler and SMS templates.|
|Browser layout|PARTIAL|Chrome at 375px for registration, login, dashboard, counselor list and editor. Editor also checked at 1280px. Long-session and modal interactions remain unverified.|

The MariaDB multi-process run passed all six tests after repairing a first-write collision in questionnaire progress during introduction eligibility checks. **COMPLETE** for the tested identical-slot exclusion across methods, one charge per simultaneous identical introduction, credit and wallet overdraft guards, and callback idempotency on this test engine. MySQL 8 remains unverified. See DEVELOPMENT_HANDOVER.md for engine settings.

## Review and overnight scheduling · 2026-12-21

|Feature|Status|Evidence and gaps|
|---|---|---|
|Admin counselor review page|COMPLETE|Fixed catalog references. Chrome opened a submitted counselor, scrolled the RTL dialog and saved a correction visible after reload.|
|Document management and approval|PARTIAL|Livewire tests cover upload, rejection, replacement, required fields, read-only denial, application scoping and stale reviewer opens. Browser file selection and simultaneous upload/review races remain untested.|
|Temporary hours|PARTIAL|Overnight cadence, UTC input, following-day closure and overlapping extra hours passed. Verify longer multi-day shifts and calendar presentation separately.|

## Local verification and integrations · 2026-12-21

|Area|Status|Evidence and remaining checks|
|---|---|---|
|Counseling filters, upload and booking|COMPLETE for tested paths|Combined location, specialty, enabled method and actual schedule tested. Chrome verified PDF upload after reload, calendar navigation and booking redirect. MariaDB covered credential races.|
|Questionnaire bank|COMPLETE for seeded bank|Every bank key maps once to its intended published form across 18 domains. Eleven basic and 269 domain questions plus ten separate basic questions. Existing tests cover autosave, weights, deal breakers and missing answers. Statistical validity is outside this check.|
|Membership, introductions and referrals|COMPLETE for tested local rules|Suite covers package purchase, acceptance and send charges, expiry and cancellation refunds, configurable rejection, five-referral rewards and carryover. Multi-process tests cover credits, spending and callbacks.|
|Google, SMS, identity and payment providers|PARTIAL|Local adapter and error handling tests passed. No live credentials verified. Validate purchased endpoint contracts and successful staging transactions before launch.|
|Browser and security|PARTIAL|19 authenticated pages across three roles loaded RTL with Livewire and no horizontal overflow in tested viewports. Local session heartbeat, permission, privacy and throttling tests passed. No independent penetration test or production configuration review.|
|Local preview|COMPLETE|Loopback SQLite demo at http://127.0.0.1:8096. Configured MySQL was unavailable. See DEVELOPMENT_HANDOVER.md.|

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
