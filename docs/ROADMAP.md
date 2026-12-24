# hammana roadmap

Design baseline: [ARCHITECTURE.md](ARCHITECTURE.md). Each phase ends with migrations, validation, authorization, UI, tests on MySQL (and SQLite), the browser smoke test, and an update to this file.

| Phase | Status |
|---|---|
| 1 Foundation | **Done** (2026-12-02) |
| 2 Members | **Done** (2026-12-02) |
| 3 Questionnaires & matching | **Done** (2026-12-02) |
| 4 Introductions | **Done** (2026-12-02) |
| 5 Membership & finance | **Done** (2026-12-02) |
| 6 Communication & counseling | **Done** (2026-12-03) |
| 7 Administration & security | **Done** (2026-12-03) |
| 8 Testing & deployment | **Done** (2026-12-03) |
| Compatibility assessment system | **Done** (2026-12-05) |

## Phase 1: Foundation (done)

- Laravel 12.75, Livewire 3.8, spatie/laravel-permission 8.5, morilog/jalali 3.5, Tailwind 4.3.3 + Vite 6, self-hosted Vazirmatn. MySQL 8.4.
- Modular layout under `app/Modules` (Accounts, Members, Notifications, Admin) plus `app/Support` (Iran helpers, Settings, Audit, KeyedHash).
- **Accounts**: 3-step registration wizard (mobile and terms → SMS code → name, password). The account is created only after the mobile is proven, and whether a number is already registered is revealed only after the code. Login with mobile (any Iranian format, Persian digits), with throttling per account+IP and per IP. Password reset by SMS with no account enumeration. Password change and sign-out of other devices. Suspension and reactivation (sessions end immediately, SMS notice, audit), with the `active` middleware also applied on Livewire requests. Versioned terms and privacy policy, with each user's consent recorded.
- **OTP**: HMAC-stored codes, TTL, attempt limit, resend cooldown, hourly limits per mobile and per IP, all admin-configurable.
- **SMS port**: `SmsGateway` with Kavenegar (verify/lookup + send) and `fake` (local outbox at `/_dev/sms`; refused in production). Queued, encrypted `SendSmsJob` with retry for temporary failures. The `sms_messages` log stores no body for OTP templates.
- **Roles**: 7 roles and 31 permissions synced from `config/zaryab-permissions.php`. `super_admin` passes every check. Staff are created with `php artisan zaryab:create-staff`.
- **Settings**: typed, validated, audited `system_settings` (site and security groups).
- **Audit**: append-only `audit_logs` (model guard plus MySQL triggers), with secrets redacted.
- **Admin panel** (RTL): dashboard with real counts and a 14-day registration chart, user search and filters (masked mobiles), user detail with suspend and reactivate, staff role assignment (super admin only), settings editor, role-permission matrix, audit log.
- **UI**: design tokens (teal brand, gold accent, warm sand), components under `components/ui`, and public, auth, member and admin layouts. Jalali dates and Persian digits throughout.
- **Tests**: 79 PHPUnit tests (375 assertions), green on MySQL and SQLite. Browser smoke test: `node scripts/browser-smoke.cjs` (20 steps, desktop and mobile).

### Carried forward

- Google login (optional OAuth) moves to Phase 2 with the profile work.
- Admin editing of legal documents and SMS templates comes in Phase 7 and Phase 6. Phase 1 seeds version 1.
- The legal texts in `LegalDocumentsSeeder` are starter drafts and need legal review before launch.

## Phase 2: Members (done)

- **Profiles** (`member_profiles`): 4-step wizard (basic details → location and work → about me with configurable fields → photo and privacy). Each step saves on its own. Jalali birth date picker with a minimum age (setting). Iran's 31 provinces and 219 cities (`LocationsSeeder`). Completion is tracked in `completed_at` and recalculated when the required fields change. A dashboard checklist (profile, photo, identity) and a "how others see you" preview card (`members/partials/profile-card`, reused by discovery in Phase 3). Contact details are refused in free text.
- **Configurable profile fields** (`profile_attributes` and values): text, long text, number, single choice, multiple choice and yes/no. Each can be required, active, or visible to members. Option keys are stable, the type is locked once members have answered, and fields are deactivated, never deleted. Admin screen at `/admin/profile-attributes`. Five starter fields are seeded.
- **Photos**: one primary photo. Uploads are validated (type, size, dimensions and real image content, with a decompression-bomb guard), then re-encoded with GD. This drops EXIF and GPS data and anything appended to the file. Each photo is stored as a 1200 px image plus a 360 px thumbnail on the private `photos` disk. They are served only by `/photos/{uuid}` through `ProfilePhotoPolicy` (owner, staff, or members allowed by the owner's visibility), with `no-store` and `nosniff`; unauthorized viewers get a 404. Moderation queue at `/admin/photos` with reason presets, approval notices, and audit.
- **Identity verification** (new `Identity` module): `NationalIdentityVerifier` (Service A) and `MobileOwnershipVerifier` (Service B) ports, Zohal adapters (configurable paths and token), and deterministic fake adapters (refused in production). A state machine runs through `identity_verifications` and an append-only `identity_verification_attempts` log. Checks run in a queued job holding only IDs. Results apply only if the data hash still matches. Temporary errors get scheduled retries with backoff (`identity:retry-due`, every minute), there is a daily attempt limit per member, and B starts automatically after A. Member page at `/identity`, with polling while a check runs and only the masked national ID shown. Admin overview at `/admin/identity`, plus retry, override (with reason) and reset on the user page. `isFullyVerified()` is the gate for Phase 4.
- **National ID**: encrypted at rest (`encrypted` cast) and found through a unique keyed hash, so one national ID can belong to only one account. A duplicate gets a generic message plus a staff audit entry. Values are masked everywhere, marked `#[\SensitiveParameter]`, and stack traces carry no arguments (`zend.exception_ignore_args`).
- **Google sign-in (optional)**: Socialite, state-checked. A member links Google from the security page (unlinking needs the password); Google then only signs in to linked accounts and never creates one. No route or button exists unless credentials are configured. No OAuth tokens are stored.
- **Settings**: new groups for members (minimum age, photo size) and identity (attempts per day, automatic retries, backoff, and whether identity is required to accept a request).
- **Tests**: 129 PHPUnit tests (639 assertions), green on MySQL and SQLite. Browser smoke test: 33 steps, covering the profile wizard, photo upload, identity verification, photo moderation, the identity overview and profile fields.

### Carried forward

- Zohal endpoint paths and response fields must be checked against the purchased plan before go-live (they are configurable).
- The photo setting "after accepted introduction" becomes effective with introductions in Phase 4.
- Mobile number change (which must reset Service B) is not offered yet. When it is added, it must call `IdentityVerificationService::invalidate()`.

## Phase 3: Questionnaires & matching (done)

- **Questionnaire engine** (`Questionnaires` module): questionnaires, then categories, then questions, then options. Eight types: single choice, dropdown selection, multiple choice, yes/no, number, date (Jalali input), text, and range. Admins set required, active, "used in matching", "shown on profile" and display order. Options have stable keys. Questions and options are deactivated, never deleted. The type is locked once answered. A version number is bumped when options change, and each answer records the version it answered. Admin screens at `/admin/questionnaires`. A starter questionnaire (13 questions in 3 sections) is seeded when none exists.
- **Member answers** at `/questionnaire`: progress per questionnaire, a sectioned form, validation per type, Persian digits accepted, and contact details refused in text answers. Answers can be updated or cleared at any time. Changes to matching data stamp `member_profiles.matching_updated_at`.
- **Matching rules** (`Matching` module, `/admin/matching-rules`): each rule compares a value from the viewer side (a question, a profile field or a profile attribute) with a value from the candidate side. Five comparisons: equal, overlap, in set, in range, near (with tolerance). Mandatory rules filter in both directions; weighted rules have weights from 1 to 10. The rule's explanation is plain language. 11 starter rules (2 mandatory). Changes are audited.
- **Compatibility engine**: deterministic. It combines both directions into a weighted mean, ignores missing data, and returns null when nothing can be evaluated. Results are cached per pair in `compatibility_results`; a signature built from the rules version and both members' data stamps invalidates them. A `CompatibilityAdvisor` port (deterministic default) turns factors into Persian sentences. Members see only a level, strengths and like-for-like differences, never the score.
- **Discovery** at `/discover`: eligible members only (opposite gender, active, member role, complete profile, minimum age, not blocked either way, mandatory rules pass both ways). Filters: age, province and city, education, marital status, height, verified only, with photo, and admin-chosen profile fields (`is_filterable`). Sort by best match or newest. Cards show first name, age, city, education, a verified badge, the compatibility level and a favorite toggle. Photos appear only when the photo policy allows. Browsing is free.
- **Member profile page** at `/members/{public_id}`: returns 404 unless the viewer is allowed to see that member. Shows the photo per policy, profile details, visible profile fields, public answers, compatibility explanation and disclaimer, favorite, report and block. Never shows the last name, contact details, birth date or national ID.
- **Favorites and blocks** at `/favorites`, with tabs for favorites and blocked members (unblock). Blocking is silent and removes favorites both ways.
- **Reports** (`Moderation` module): reporting form with categories; one open report per pair; daily limit. Admin `/admin/reports` (`reports.view`; closing needs `reports.handle`) with status tabs, a detail view, the count of other reports about the same member, resolve or dismiss with a note, and audit. The admin member page shows the report count.
- **Member navigation** reorganised into main links (dashboard, discover, favorites, questionnaire, my profile) and a user menu (identity, security, admin, logout). The dashboard checklist gains the questionnaire step and a "browse members" button.
- **Demo data**: 20 extra demo members (`09151000000`–`09151000019`) with varied profiles, answers and identity states.
- **Tests**: 154 PHPUnit tests (799 assertions), green on MySQL and SQLite. Browser smoke test: 46 steps.

### Carried forward

- An AI advisor adapter is optional and not built. When added, it receives only rule names, explanations and factor strengths.
- If membership grows well beyond the candidate cap, precompute compatibility in a queue job (Phase 8 performance work).

## Phase 4: Introductions (done)

- **Credit ledger** (`Membership` module): `credit_accounts` (balance is only a cache), `credit_lots` (trial, paid, referral, admin and refund credits, kept separate, each with its own expiry) and `credit_transactions`. Transactions are append-only: a model guard plus MySQL triggers block UPDATE and DELETE, and every entry has a unique idempotency key. Credits are spent from the soonest-expiring lot first. Accounts are row-locked during writes, and two accounts are always locked in ascending user-id order. `credits:expire` writes off expired lots. Trial credits are granted when a member registers. Staff can grant or deduct credits on the member page (`credits.adjust`), with a reason and an audit entry.
- **Introduction requests** (`Introductions` module): a state machine (`IntroductionStatus::allowedNext()`) with a history table that cannot be edited. Each state change and its credit entry happen in one database transaction. Duplicate active requests are impossible in either direction: `active_pair_key` has a unique index.
  - Sending is checked against: an active member account, a complete profile, identity A and B, recipient eligibility (blocks and mandatory rules both ways), no active request already between the pair, the rejection cooldown, the pending, daily and weekly limits, and an available credit.
  - The mutual rule: if B sends to A while A→B is pending, A's request is accepted instead, with no duplicate charge or duplicate request.
  - Accepting costs the recipient one credit. Without a credit it is refused with a clear message, and the request stays pending.
  - Credit outcomes: refund on cancel and on expiry, and optionally on rejection (setting). Withdrawing has no refund. Blocks, suspensions and admin action close requests.
  - Each credit action has its own key (`intro:{id}:send` / `accept` / `refund`), so nothing is charged or refunded twice.
- **Scheduler**: `introductions:expire` every 5 minutes, `credits:expire` hourly.
- **Settings**: expiry days, pending, daily and weekly limits, rejection cooldown, refund on rejection, trial days and credits, refund validity.
- **Member UI**:
  - A request panel on profile pages: send (with a confirmation that shows the cost), cancel, accept or decline, end an introduction. When sending isn't possible it shows the exact reason, linking to identity, credits or profile.
  - `/requests`, with tabs: incoming, outgoing, active, not accepted, expired, cancelled, ended.
  - `/credits`: balance, credit lots with expiry, full history, how to get credits.
  - A pending-count badge in the navigation; dashboard notifications link to the relevant request.
- **Notifications**: in-app notices (received, accepted, not accepted, expired with refund, ended) and SMS for received and accepted, with no names.
- **Admin UI**: `/admin/introductions` (status counts, filters, detail view with history, closing with a reason). Credits panel and manual adjustment on the member page.
- **Fixes**: discovery showed men to every viewer, because the gender check compared an enum cast with a string (found while seeding demo requests; a regression test was added). Photos with "after an accepted introduction" visibility now work.
- **Tests**: 179 PHPUnit tests (917 assertions), green on MySQL and SQLite, covering idempotency, the database-level duplicate protection, every transition, the mutual rule and refunds. Browser smoke test: 53 steps.

### Carried forward

- The membership gate for send and accept (§8.2) arrives with memberships in Phase 5.
- Conversations open after acceptance in Phase 6 (messaging).

## Phase 5: Membership & finance (done)

- **Membership** (`Membership` module):
  - **Trial at registration**: a 30-day period plus 3 credits that expire with it (both settings).
  - **Single package**: price, credits, validity and whether credits expire are all configurable. Each change saves a new version, so past purchases keep theirs. Admin page `/admin/membership` shows the active versions, trial members, purchases and 30-day revenue.
  - **Stacking periods**: `memberships` records each period with its source (trial, package, referral reward, admin).
  - **Membership gate**: sending and accepting introductions now require an active membership.
  - **Member page `/membership`**: status, the package, buying, and period history.
- **Purchase** (`membership_purchases`): paid from the wallet. If the balance is short, the member pays the difference at the gateway, and the purchase completes automatically after the verified payment (`PaymentSucceeded` event). The wallet debit, the period and the paid credits are written in one transaction (`purchase:{uuid}` keys). Staff can refund an unused purchase (`payments.refund`): the money returns to the wallet, the period is revoked and the credits are removed.
- **Wallet** (`Wallet` module): a Rial wallet whose balance is a cache of an append-only ledger (`wallet_transactions` with a unique idempotency key, row locks, MySQL triggers). Balance can never go negative, and wallet money is kept completely separate from introduction credits. Member page `/wallet`: balance, top-up, ledger, recent payments. Staff can record a payout to a bank account as a withdrawal (`payments.refund`, audited).
- **Payments**: a `PaymentGateway` port with a Zarinpal v4 adapter (configurable URLs, sandbox-ready) and a fake local bank (`/_dev/bank`, refused in production).
  - **Flow**: a payment record, then the redirect, then the callback, which only identifies the payment. The gateway then verifies server-to-server, and the result is applied once, under a lock, in a single transaction that credits the wallet (`payment:{uuid}`).
  - **Edge cases**: replayed or forged callbacks have no effect. When the gateway can't be reached, the payment fails cleanly. `payments:reconcile` settles lost callbacks and expires old payments.
  - **Admin page `/admin/payments`**: gateway payments, purchases (with refund), and the wallet ledger.
- **Referrals** (`Referrals` module): members invite by mobile number with a configurable SMS. Only a keyed hash and a masked number are stored. A registration from an invited number is linked to the invitation. The referral qualifies only once the invitee is a genuine member: verified mobile, complete profile, identity A and B, active account. Qualification is checked on the `ProfileCompleted` and `IdentityFullyVerified` events, plus a 15-minute sweep.
  - **Rewards**: every 5 qualified referrals add 30 days of membership. Leftover progress carries over, nothing is paid in cash, and each referral counts only once (rewards are append-only).
  - **Abuse**: self-referrals, existing members and duplicate invitations are refused; there is a daily invitation limit.
  - **Admin `/admin/referrals`**: status tabs, suspicious-activity flags, marking a referral invalid. Member page `/referrals`: invitation form, progress, history.
- **Settings**: wallet deposit limits; referral threshold, reward days, daily invitations and SMS text.
- **Admin member page**: membership and wallet card, granting membership days, recording a withdrawal.
- **Tests**: 202 PHPUnit tests (1,064 assertions), green on MySQL and SQLite, including forged and replayed callbacks, reconciliation, the Zarinpal adapter (faked HTTP), refund rules and referral carry-over. Browser smoke test: 63 steps, including package purchase and wallet top-up through the fake bank, and sending an invitation.

### Carried forward

- Automatic bank refunds through the gateway API are not offered: refunds go to the wallet, and bank payouts are recorded manually.

## Phase 6: Communication & counseling (done)

- **Messaging** (`Messaging` module):
  - **Conversations**: one per accepted introduction (opened by the `IntroductionAccepted` event), and read-only once the introduction ends (`IntroductionEnded`).
  - **Messages**: encrypted bodies, read receipts, and polling for new messages.
  - **Access**: `ConversationPolicy` and a 404 for anyone who isn't a participant, re-checked on every request including Livewire updates.
  - **Limits**: contact details refused by default, a rate limit, throttled in-app and SMS alerts.
  - **Inside a conversation**: link to the profile (and report), end the introduction, block.
  - **Pages**: `/messages` and `/messages/{id}`, with an unread badge in the navigation.
- **Notifications**: a notification center at `/notifications` (bell with unread count, mark all read, follows only same-site links) and a generic `MemberNotice`.
  - **New notices**: payment succeeded, referral reward, new message, counseling updates, and a membership-expiry reminder (`memberships:remind`, daily, once per end date).
  - **SMS templates**: editable at `/admin/notification-templates` (`notifications.manage`) with placeholder validation and reset to default. OTP texts are excluded.
- **Family participation** (`Family` module):
  - **Setup**: the member invites up to 3 relatives by SMS (`/family-access`) and chooses what they see: profile, photo, questionnaire, request counts and limited incoming requester profiles.
  - **Joining**: the relative proves the invited mobile with an OTP (`/family/join/{token}`) and gets a read-only `family` account, or accepts with their existing account.
  - **Viewing**: the relative's page `/family` shows only the granted sections. The photo policy now allows relatives with the photo permission.
  - **Consent**: permission changes and revocation take effect immediately and are recorded in `family_permission_events`, which can't be edited.
  - **Never shared**: messages, identity data and contact details.
- **Counseling** (`Counseling` module):
  - **Admin** (`/admin/counseling`): centers and counselor or manager accounts (no password shown; the counselor sets one by SMS reset), activation, staff referrals and a case overview.
  - **Members** (`/counseling`): request a consultation, choose what to share, see which center and counselor can access their data, give or revoke consent.
  - **Counselors and managers** (`/counselor`): see only cases referred to their center with active consent; managers assign and decline. Counselors schedule appointments (member notified), complete cases, and keep encrypted notes that can't be edited or deleted.
- **Roles and landing pages**: new `family` role. `homeRoute()` sends members to the dashboard, staff to `/admin`, counselors to `/counselor` and relatives to `/family`. The member navigation was reorganised: main bar plus a user menu.
- **Tests**: 226 PHPUnit tests (1,220 assertions), green on MySQL and SQLite. Browser smoke test: 73 steps, including messaging, a counseling request and a manager accepting it, a family invitation and the notification center.

### Carried forward

- E-mail notifications are optional and not built; they would be a Laravel mail channel on the same notifications.
- Video calls and in-platform counseling chat are out of scope. Appointments record a mode: in person, phone or online.

## Phase 7: Administration & security (done)

- **Administrator dashboard** (§18): live figures for 7, 30 or 90 days (`stats.view`).
  - **Members**: total, active, suspended and deactivated, new, fully verified, and active memberships.
  - **Activity**: introductions with acceptance and rejection rates, payments and their success rate, purchases and refunds, wallet balances and flows, referrals, counseling.
  - **Work queues** for each permission: reports, photos, identity errors, restrictions.
- **Member dashboard** (§18): credits, wallet balance, incoming and outgoing requests, active introductions, referral progress and unread messages, plus warnings and active restrictions.
- **Moderation** (`Moderation` module):
  - **Warnings** that the member acknowledges.
  - **Restrictions** on introductions, messaging or visibility, timed or until lifted. They are enforced in `IntroductionService`, `MessagingService` and `DiscoveryService`.
  - **Where**: managed on the admin member page, optionally linked to a report (`?report=`). Everything is audited and the member is notified.
- **Account deactivation and deletion**: self-service on `/account/security`.
  - **Deactivation**: password-confirmed; signing in again restores the account.
  - **Deletion**: a 30-day grace period, then anonymisation by `accounts:purge-deleted` (daily). Ledgers, audit logs and consents are kept.
  - **Admin view**: the member page shows the pending deletion or the anonymised state. Reactivation refuses anonymised accounts.
- **Legal documents** (`/admin/legal`, `legal.manage`): draft, preview, publish or discard. Published versions are frozen. Each version shows how many users accepted it. "Material change" versions send members to `/legal/review` until they accept.
- **Provider settings** (`/admin/providers`, `providers.configure`): SMS, identity and payment credentials and options, stored encrypted and applied over `.env`. Secrets are write-only and changes are audited without values. Test drivers are hidden in production.
- **Security**:
  - **CSP**: a nonce-based Content-Security-Policy.
  - **Re-authentication**: password re-confirmation (`/confirm-password`) for provider settings and role changes.
  - **Audit log**: filters by action, actor, member and period, with labels for the new actions.
  - **Review**: `docs/SECURITY.md` maps every §19 requirement to its implementation and lists the remaining risks.
- **Tests**: 249 PHPUnit tests (1,628 assertions), green on MySQL and SQLite, including `SecurityReviewTest`:
  - every admin route needs `admin.access` plus its own permission;
  - members get 403 and guests are redirected;
  - every admin Livewire component re-checks its permission in `boot()`;
  - every parameter-free page is either reviewed as public or requires sign-in;
  - CSP nonce and headers are present.
- **Browser smoke test**: 80 steps. The new steps cover the 90-day dashboard, warning and restricting a member, a legal draft, the password confirmation and provider settings, and the warned member acknowledging the warning and opening the account-closing options.

### Carried forward

- Alpine's CSP build would remove `'unsafe-eval'` from the CSP (see `SECURITY.md` §7).
- Two-factor sign-in for staff is recommended but not in the spec.

## Phase 8: Testing & deployment (done)

- **Tests**:
  - 261 PHPUnit tests (1,774 assertions), green on MySQL and SQLite.
  - New: health and readiness, retention, perf seed, query budgets, and the batched discovery search.
  - A separate **Concurrency** suite of 5 real multi-process races on MySQL: credit spending, a repeated idempotency key, identical introduction requests, wallet spending and parallel payment callbacks.
  - `docs/TESTING.md` maps every spec §22 requirement to its tests.
  - CI workflow: `.github/workflows/ci.yml`.
- **Bug found by the concurrency tests**: simultaneous spending deadlocked, failing 6 of 8 spends. The cause was a shared-to-exclusive lock upgrade in `CreditLedger::lockAccounts` and `WalletLedger::lock`. Fixed by locking before inserting, plus deadlock retries on all money transactions.
- **Performance review** (`docs/PERFORMANCE.md`), measured on 5,030 users, 4,000 requests and 100,000 audit rows:
  - **Cold discovery**: 931 → 394 ms. Rules are compiled once per search, the data loader uses an index-friendly plan, and candidates are fetched in two steps using a new `users(status, last_login_at, id)` index.
  - **Admin dashboard**: 209 → 121 ms. One aggregate pass, plus an `identity_verifications(status, user_id, service)` index.
  - **Audit log**: simple pagination.
  - **Load test** through Apache with OPcache and concurrent signed-in users: 0 error responses in 2,250 requests. Discovery handles about 35 searches per second on the dev laptop.
  - **Tooling**: `zaryab:perf-seed` and `zaryab:benchmark`.
- **Production configuration**:
  - `zaryab:doctor` runs a readiness review of environment, providers, database, triggers, PHP and seed data, and fails on anything unsafe for production.
  - `zaryab:health` and `GET /up` check runtime health using scheduler and queue heartbeats.
  - `zaryab:prune` handles data retention, with admin-editable settings.
  - `TRUSTED_PROXIES` supports a CDN.
  - `.env.example` has the operations settings.
- **VPS deployment** (`docs/DEPLOYMENT.md`):
  - a step-by-step Ubuntu 24.04 guide;
  - ready-to-copy Nginx, PHP-FPM, php.ini, MySQL, supervisor, cron and logrotate files in `deploy/`;
  - `scripts/deploy.sh` (maintenance mode, migrations, caches, worker restart, readiness review);
  - `scripts/backup.sh` (dump with triggers, photos, row counts, checksums, optional GPG and off-site copy);
  - `scripts/restore.sh` (drill into a scratch database with verification, or a live recovery with confirmation);
  - a go-live checklist with the real providers, monitoring and troubleshooting;
  - optional Docker Compose.
- **Backup and restore drill** run on the development database: 60 tables with matching row counts, all 15 triggers, the photo archive, decryption with the same `APP_KEY`, and tampering detected.

### Open items before go-live

- **Staging**:
  - Deploy to a staging VPS following `DEPLOYMENT.md`.
  - Repeat the load test and the restore drill there.
  - Validate the Docker files if containers are wanted; they could not be run in the development environment.
- **External penetration test** of staging (`SECURITY.md` §7).
- **Real providers**: Kavenegar template approval, the paths and fields of the Zohal plan, and the Zarinpal merchant (`DEPLOYMENT.md` §10).
- **Business rules**: ARCHITECTURE §8, decisions 1–82, need confirmation from the product owner.
- **Carried from Phase 7**: Alpine's CSP build (to drop `'unsafe-eval'`) and two-factor sign-in for staff.

## Compatibility assessment system (done, 2026-12-05)

Design: [COMPATIBILITY-DESIGN.md](COMPATIBILITY-DESIGN.md), approved with the default answers to §9. Decisions 73–82 in ARCHITECTURE §8.

- **Question bank**: 18 domains, 280 Persian questions (`database/seeders/Bank/data`), installed by `php artisan questionnaires:install-bank`. The command is idempotent, never overwrites admin edits, and runs on every deploy.
- **Versioning**: questions have immutable versions; questionnaires move draft → published → archived, frozen by the models and by MySQL triggers. Changed answer schemas ask members to reconfirm.
- **Answers**: encrypted facet payloads (self, preference, expectation, importance, flexibility, confidence, undecided), with an append-only history. The Phase 3 answers were migrated, and `wants_children`, `work_after_marriage` and `relocation` were replaced by bank questions.
- **Member questionnaire**: a hub (`/questionnaire`) with progress per domain and consent for sensitive domains. The form is paged and autosaves, with conditional questions, deal-breaker marking, reconfirmation and per-answer sharing.
- **Scoring 2.0**: a pure scorer over compiled vectors: similarity, complementarity and constraints, importance and flexibility, deal breakers, and coverage thresholds that give «اطلاعات کافی نیست» rather than a guess.
- **Integration**:
  - Discovery sorts by the assessment band and hides hard incompatibilities both ways.
  - The profile page shows a detailed report: domain bands and template explanations, never another member's raw answers.
  - Introduction requests need the basic questionnaire.
  - Counseling and family sharing respect answer visibility.
  - The account anonymiser erases answers, history, vectors, consents and calculations.
- **Admin**:
  - questionnaire list and editor (drafts, questions, options, conditions, match rules, publish needing `questionnaires.publish`);
  - preview, domains and weights;
  - k-anonymous reports (`compatibility.reports`).
- **Tests**: 285 in total (11 unit tests for the scorer, 13 for questionnaires, 7 for assessment integration, and the existing suites updated), green on MySQL and SQLite. The browser walk-through has 89 steps.
- **Performance**: see `PERFORMANCE.md` §7. Cold discovery on 5,000 members rose from 394 to about 812 ms; warm is about 130 ms.

### Open items

- The product owner should review the 280 questions' wording, weights and deal-breaker list. All of them are editable in the admin without a deploy.
- If cold discovery time matters at larger scale, precompute vectors and pair summaries in a queue job (`PERFORMANCE.md` §7).

## Member panel questionnaires (done, 2026-12-06)

ARCHITECTURE decisions 83–86.

- **Main menu item «پرسشنامه‌های من»** with a "new questionnaire" badge, plus a dashboard card: completion, new and required questionnaires, unfinished ones, and readiness for analysis.
- **Hub** (`/questionnaire`):
  - responsive cards with category, purpose, question and answer counts, percentage, estimated time, status, last update, and Start, Continue or Review;
  - reminders for new, required, unfinished and reconfirm items;
  - summary figures;
  - «وضعیت تحلیل هم‌خوانی»: domains ready or needing answers, and results with accepted introductions;
  - deal breakers.
- **Form**: step indicator, resumes at the first unanswered page, a link to the review, and about-me and expectation blocks labelled apart.
- **Review page** (`/questionnaire/{id}/review`): read-only answers by page; about-me and expectations side by side; importance, flexibility and confidence; the member's own explanations; an edit link per page.
- **Admin**: card «دسترسی اعضا» in the questionnaire editor (audience, date window, required). Adding and removing rules is audited.
- **Performance**: question items, progress rows and consents are loaded in batches. Both new pages are in `QueryBudgetTest`.
- **Tests**: `Questionnaires/MemberQuestionnairesTest` (10 tests covering the acceptance criteria). The browser walk-through has 91 steps (menu item, hub on desktop and mobile, review, resume, admin availability).
