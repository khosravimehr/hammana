# hammana (هم‌مانا): Architecture

This document is the design baseline for hammana, an Iranian marriage introduction and matchmaking platform. It covers the architecture, the data model, the module layout, the external integrations, the phase plan and the business rules that needed a decision. `docs/ROADMAP.md` tracks progress.

## 1. Architecture overview

hammana is a **modular monolith** built on one Laravel 12 application:

| Layer | Choice |
|---|---|
| Runtime | PHP 8.3, Laravel 12 |
| UI | Blade, Livewire 3 (bundles Alpine.js), Tailwind CSS 4, self-hosted Vazirmatn font (no Google Fonts, which are unreliable in Iran) |
| Database | MySQL 8 (InnoDB, utf8mb4) |
| Cache, sessions, queue | `database` drivers (Redis optional later) |
| Authorization | `spatie/laravel-permission` (roles and permissions) plus Laravel Policies for record-level rules |
| Dates | `morilog/jalali` for Jalali display and parsing; the application timezone is Asia/Tehran (fixed UTC+03:30 since Iran dropped DST in 2022), and timestamps are stored in it |
| Files | Laravel filesystem: the `private` local disk by default, S3-compatible through config |

```
Browser ──HTTPS──> Nginx ──> PHP-FPM (Laravel)
                                 │   ├─ Livewire pages (member, admin, counseling)
                                 │   ├─ Controllers (payment callbacks, image serving, logout)
                                 │   └─ Module services (business rules, transactions)
                                 ├── MySQL 8 (data, sessions, cache, jobs)
                                 ├── queue:work (SMS, notifications, provider retries)
                                 └── schedule:run (expiry, membership ends, cleanups)
External: SMS gateway · identity Service A/B · payment gateway · (optional) AI provider
```

### Principles

- **Business rules live in services**, not in Livewire components or controllers. The UI calls services such as `IntroductionService::send()` and `CreditLedger::debit()`. The same service is used by the member UI, the admin UI, scheduled jobs and tests.
- **The state of money and credits is never edited in place.** Balances are caches of append-only ledgers. Every change is a ledger row written in the same database transaction as the cached balance, under a row lock (`SELECT … FOR UPDATE`).
- **State machines are explicit.** Introduction requests, payments, identity verifications and counseling referrals change state only through a transition service that checks the allowed transitions and writes a history row.
- **External providers sit behind interfaces.** Each interface has a production adapter and a `fake` adapter. The fake adapters are refused when `APP_ENV=production`.
- **Privacy by default.** National IDs are encrypted, with a keyed hash for duplicate checks. Sensitive values are masked in the UI and never logged. Photos are served only through an authorizing endpoint. Each role sees only its own modules.
- **Configurable rules** (limits, prices, durations, refund behaviour) live in `system_settings`. Each setting has a typed definition and a default in `config/zaryab-settings.php`. Administrators edit them, and every change is audited.

## 2. Module and folder structure

```
app/
  Models/User.php                    # kept at the Laravel default location (auth, packages)
  Support/                           # cross-cutting, no business rules
    Iran/        Mobile, NationalId, Digits, Jalali, PersianText
    Settings/    Settings (typed system_settings with defaults)
    Audit/       AuditLogger, AuditLog model
    helpers.php  fa_num(), jdate(), mask_mobile(), setting()
  Modules/
    Accounts/        registration, OTP, login, password reset, sessions, suspension, roles, legal consent
    Members/         member profiles, profile attributes, photos, favorites, blocks
    Identity/        identity verifications + providers (Service A, Service B)
    Questionnaires/  questionnaires, categories, questions, options, answers
    Matching/        matching rules, eligibility, compatibility engine, explanations, AI provider port
    Introductions/   requests, state machine, limits, expiry, mutual handling
    Messaging/       conversations, messages, read status
    Membership/      trial, the single package, memberships, credit ledger
    Wallet/          wallet ledger, payments, gateway adapters
    Referrals/       invitations, qualification, rewards
    Family/          family participants, permission grants, consent history
    Counseling/      centers, counselors, referrals, consents, notes
    Notifications/   SMS port and adapters, templates, SMS channel
    Moderation/      reports, moderation actions, restrictions
    Admin/           admin-only Livewire screens that call the other modules' services
  each module (only the folders it needs):
    Models/ Enums/ Services/ Contracts/ Providers/ (adapters)
    Http/Controllers/ Http/Middleware/ Livewire/ Policies/
    Events/ Listeners/ Jobs/ Notifications/ Console/
    routes.php                       # loaded by the module's service provider
    {Module}ServiceProvider.php      # bindings, Livewire registration, routes, policies
resources/views/
  layouts/        public, auth, app (member), admin
  components/ui/  design system (button, input, card, alert, badge, steps, modal, empty, stat…)
  {module}/       module views
config/
  zaryab.php                 # provider drivers, OTP and security settings (env-driven)
  zaryab-permissions.php     # permission catalog and role → permission map
  zaryab-settings.php        # admin-editable setting definitions and defaults
```

Modules talk to each other through services and events. For example, `Identity` raises `IdentityVerified`, and `Referrals` listens for it to check qualification. A module never writes another module's tables.

## 3. Roles and authorization

| Role (`name`) | Scope |
|---|---|
| `member` | Own account, profile, requests, conversations, wallet |
| `counselor` | Only cases explicitly referred to them, with an active member consent |
| `center_manager` | Their center, its counselors and the center's consented cases |
| `support_operator` | Read-mostly support: members (masked), requests, payments, reports |
| `moderator` | Reports, photo moderation, restrictions |
| `administrator` | Platform management, except role assignment and system-critical settings |
| `super_admin` | Everything, including roles, permissions and provider credentials |

- Permissions are granular (`members.view`, `members.suspend`, `credits.adjust`, `roles.assign` …). The catalog is in `config/zaryab-permissions.php`, and an idempotent seeder syncs it.
- Record-level access (IDOR protection) uses Policies. Examples: `ConversationPolicy` checks participation, and `CounselingCasePolicy` checks the counselor assignment plus an active consent.
- Staff accounts are ordinary `users` rows with staff roles. They cannot register publicly and are created by the `zaryab:create-staff` command or by a super admin.

## 4. Data model (ERD)

All tables use `bigint` keys, foreign keys with explicit `ON DELETE` behaviour, `utf8mb4`, and money as **unsigned bigint Rials**. Ledger tables have no `updated_at`, the models refuse updates and deletes, and MySQL triggers block `UPDATE` and `DELETE` on them.

```mermaid
erDiagram
  users ||--o| member_profiles : has
  users ||--o{ user_consents : accepts
  legal_documents ||--o{ user_consents : versioned
  users ||--o{ otp_codes : "by mobile"
  users ||--o{ identity_verifications : "A and B"
  member_profiles ||--o| profile_photos : primary
  member_profiles ||--o{ profile_attribute_values : has
  profile_attributes ||--o{ profile_attribute_values : defines
  questionnaires ||--o{ questionnaire_categories : groups
  questionnaire_categories ||--o{ questions : contains
  questions ||--o{ question_options : offers
  users ||--o{ member_answers : answers
  questions ||--o{ member_answers : answered
  matching_rules }o--|| questions : weights
  users ||--o{ compatibility_results : "pair cache"
  users ||--o{ favorites : saves
  users ||--o{ blocked_members : blocks
  users ||--o{ introduction_requests : "sends / receives"
  introduction_requests ||--o{ introduction_state_histories : transitions
  introduction_requests ||--o| conversations : opens
  conversations ||--o{ messages : contains
  membership_packages ||--o{ memberships : sold_as
  users ||--o{ memberships : holds
  users ||--|| credit_accounts : owns
  credit_accounts ||--o{ credit_lots : "trial / paid lots"
  credit_accounts ||--o{ credit_transactions : ledger
  users ||--|| wallets : owns
  wallets ||--o{ wallet_transactions : ledger
  users ||--o{ payment_transactions : pays
  users ||--o{ referrals : invites
  referrals }o--o| referral_rewards : counted_in
  users ||--o{ family_participants : invites
  family_participants ||--o{ family_permission_events : history
  counseling_centers ||--o{ counselors : employs
  users ||--o{ counseling_referrals : referred
  counseling_referrals ||--o{ counseling_consents : consent
  counseling_referrals ||--o{ counseling_notes : notes
  users ||--o{ reports : files
  reports ||--o{ moderation_actions : resolves
  users ||--o{ audit_logs : acts
```

### Key tables and constraints

| Table | Purpose and important columns |
|---|---|
| `users` | `mobile` (unique, normalised `09xxxxxxxxx`), `username` (legacy storage only), `password`, `status` (`active`/`suspended`/`deactivated`), `mobile_verified_at`, `first_name`, `last_name`, `suspended_at`, `suspension_reason`, `last_login_at`, `deactivation_requested_at` |
| `otp_codes` | `mobile`, `purpose`, `code_hash` (HMAC, never plaintext), `attempts`, `expires_at`, `consumed_at`, `ip` |
| `legal_documents`, `user_consents` | Versioned terms and privacy policy, and which version each user accepted (time and IP) |
| `member_profiles` | `user_id` (unique), `gender`, `birth_date`, `national_id` (encrypted), `national_id_hash` (unique HMAC), education, occupation, marital status, province and city, height, lifestyle, expectations, bio, `visibility` JSON, `completed_at` |
| `profile_attributes` / `profile_attribute_values` | Admin-defined extra profile fields (type, options, required, visibility, active) |
| `profile_photos` | `path` on the private disk, `status` (pending/approved/rejected), `visibility`, reviewer, `rejection_reason` |
| `identity_verifications` | `user_id`, `service` (`A`/`B`), `status` (pending/verified/failed/error), `attempts`, `provider`, `provider_reference`, `result_code`, `checked_at`, `next_retry_at`. No returned identity data is kept, only the match outcome. |
| `questionnaires` → `questionnaire_categories` → `questions` → `question_options` | `questions.type`, `required`, `sort_order`, `is_active`, `affects_matching`, `version`. Questions are deactivated, not deleted, so historical answers stay valid. |
| `member_answers` | `user_id`, `question_id`, `value` JSON, `answered_at`; unique (`user_id`, `question_id`) |
| `matching_rules` | `question_id` or `profile_field`, `kind` (`mandatory`/`weighted`), `weight`, `comparison` (equal, overlap, range, distance…), `explanation_template` |
| `compatibility_results` | Cache per ordered pair: `score`, `factors` JSON, `computed_at`, `rules_version`. Internal only. |
| `favorites`, `blocked_members` | Unique (`user_id`, `target_id`) |
| `introduction_requests` | `sender_id`, `recipient_id`, `status`, `active_pair_key` (**unique**, `min:max` while pending or accepted, `NULL` otherwise, which blocks duplicates in both directions at the database level), `expires_at`, `responded_at`, `sender_credit_tx_id`, `recipient_credit_tx_id`, `closed_reason` |
| `introduction_state_histories` | `from_status`, `to_status`, `actor_id`, `reason`, `created_at` (immutable) |
| `conversations`, `messages` | Conversation per accepted request; `messages.read_at`; body stored encrypted |
| `membership_packages` | The single package: `price_rial`, `credits`, `validity_days`, `credits_expire`, `is_active` (price history kept by versioned rows) |
| `memberships` | `user_id`, `source` (`trial`/`package`/`referral_reward`/`admin`), `starts_at`, `ends_at`, `source_id` |
| `credit_accounts` | `user_id` (unique), cached `balance` (locked row) |
| `credit_lots` | Grants with `kind` (`trial`/`paid`/`admin`), `amount`, `remaining`, `expires_at`. Credits are consumed earliest-expiring first. |
| `credit_transactions` | Immutable: `type` (grant/debit/refund/expire/adjust), `amount` (±), `balance_after`, `lot_id`, `reference_type/id`, **unique `idempotency_key`** (for example `intro:42:send`) |
| `wallets`, `wallet_transactions` | Same ledger pattern for Rials: cached balance plus immutable rows with a unique idempotency key |
| `payment_transactions` | `uuid`, `user_id`, `purpose`, `amount_rial`, `gateway`, `status` (created/redirected/verifying/paid/failed/cancelled), `authority`, `gateway_ref`, `card_mask`, `verified_at`; unique (`gateway`, `authority`) |
| `referrals` | `referrer_id`, `invitee_mobile`, `invitee_user_id`, `status` (invited/registered/qualified/rejected), `qualified_at`, `reward_id`; unique `invitee_mobile` among non-rejected rows |
| `referral_rewards` | `user_id`, `days`, `referrals_count`, `membership_id`; immutable |
| `family_participants`, `family_permission_events` | Invited relative, granted sections, status, plus an append-only consent and permission history |
| `counseling_centers`, `counselors`, `counseling_referrals`, `counseling_consents`, `counseling_notes` | Center, staff, case, member consent (granted or revoked, with scope), notes (encrypted, restricted) |
| `reports`, `moderation_actions` | Reports on members or messages; actions taken (warn, restrict, suspend, dismiss) |
| `system_settings` | `key`, `value` JSON, `updated_by` |
| `sms_messages` | Outbound SMS log: template, masked recipient, status, provider id. **The body is not stored for OTP templates.** |
| `notifications` | Laravel in-app notifications |
| `audit_logs` | `actor_id`, `action`, `subject_type/id`, `properties` JSON (sanitised), `ip`, `created_at`; immutable |
| `roles`, `permissions`, … | spatie tables |

## 5. External integrations (ports)

Every port is a PHP interface in the owning module's `Contracts/` folder. The adapter is chosen by an env variable. The `fake` driver throws at boot when `APP_ENV=production`.

```php
// Notifications
interface SmsGateway {
    public function send(string $mobile, string $text): SmsResult;          // free text (invitations, alerts)
    public function sendTemplate(string $mobile, string $template, array $tokens): SmsResult; // OTP and fast templates
}
// SmsResult: success, providerMessageId, retryable, errorCode

// Identity
interface NationalIdentityVerifier {           // Service A
    public function verify(string $nationalId, CarbonImmutable $birthDate): IdentityInquiryResult;
}   // result: status (match | mismatch | not_found | error_retryable), firstName, lastName, fatherName (in memory only), reference
interface MobileOwnershipVerifier {            // Service B
    public function verify(string $nationalId, string $mobile): OwnershipResult;
}   // status: match | mismatch | error_retryable, reference

// Wallet
interface PaymentGateway {
    public function key(): string;
    public function initiate(PaymentTransaction $p, string $callbackUrl): PaymentRedirect;   // url + authority
    public function verify(PaymentTransaction $p, array $callbackPayload): PaymentVerification; // server-to-server
}

// Matching (optional)
interface CompatibilityAdvisor {               // deterministic default; AI adapter optional
    public function explain(CompatibilityInput $anonymisedInput): ?string;
}
```

| Port | Production adapter planned | Local adapter |
|---|---|---|
| SMS | Kavenegar (`verify/lookup` for OTP, `sms/send` for text) | `fake`: writes to a dev-only outbox shown at `/_dev/sms` |
| Identity A | Zohal *national identity inquiry* (national ID + birth date) | `fake`: deterministic results by test national IDs |
| Identity B | Zohal *Shahkar* (national ID + mobile) | `fake` |
| Payment | Zarinpal v4 (request, StartPay, verify) | `fake`: a local "bank" page with success or cancel buttons |
| AI advisor | None by default; OpenAI-compatible or Claude adapter optional | Deterministic explanations |

Timeouts and HTTP 5xx responses become `error_retryable`. A retryable result never marks an identity check as failed. A queued job retries with backoff, and an administrator can retry manually.

## 6. Core business flows

**Sending an introduction request** (`IntroductionService::send`, one database transaction):
1. Lock the sender's and recipient's `credit_accounts` rows in ascending user-id order, so two requests cannot deadlock.
2. Check the gates: the sender is active and not restricted, identity A and B are verified, membership is active, credits ≥ 1, the recipient is eligible, neither side has blocked the other, there is no rejection cooldown, and the pending, daily and weekly limits are not exceeded.
3. If the recipient already has a pending request to the sender, apply the **mutual rule** (§8.5) instead of creating a new request.
4. Insert the request, which sets `active_pair_key` (the unique index rejects any race), debit 1 credit with the key `intro:{id}:send`, and write the history row.
5. After commit: notify the recipient by SMS and in-app.

**Responding**: accepting locks the recipient's credit account, debits `intro:{id}:accept` (and fails with a clear message when the balance is 0), moves the request to `accepted` and opens a conversation. Rejecting sets the cooldown and refunds the sender only when the `introductions.refund_on_reject` setting is on. Cancelling by the sender while the request is pending refunds the sender. A scheduled job expires overdue requests and refunds the sender. Refunds use the key `intro:{id}:refund`, so a refund is never paid twice.

**Payments**: create a `payment_transactions` row, redirect to the gateway, and receive the callback. On the callback, lock the payment row, return early when it is already final (idempotent), verify server-to-server, and credit the wallet with the key `payment:{uuid}` in the same transaction. The browser's parameters are only used to find the payment.

## 7. Implementation phases and dependencies

| Phase | Content | Depends on |
|---|---|---|
| 1 Foundation | Laravel, MySQL, RTL design system, layouts, registration with OTP, login, password reset, sessions, suspension, roles and permissions, settings, audit, SMS port, legal consent, admin shell (dashboard, users, audit) | — |
| 2 Members | Member profile wizard, configurable profile attributes, photos and moderation, identity verification A and B, duplicate national ID prevention, optional Google login | 1 |
| 3 Questionnaires & matching | Questionnaire engine and admin, answers, matching rules, compatibility engine and explanations, discovery and search, favorites, blocks, reports intake | 2 |
| 4 Introductions | Credit ledger (minimal grants), request state machine, limits, mutual rule, expiry and refund jobs, request dashboards | 2, 3 |
| 5 Membership & finance | Trial, single package, memberships, wallet ledger, payment port and Zarinpal adapter, purchase flow, referrals and rewards | 4 |
| 6 Communication & counseling | Messaging, notification templates and channels, family participation, counseling centers, cases, consents and notes | 4, 5 |
| 7 Administration & security | Full admin panel per module, statistics, moderation workflows, settings UI, security review | all |
| 8 Testing & deployment | Test gaps, performance (indexes, N+1), production config, Nginx, supervisor, cron, backups, Docker Compose, VPS guide | all |

Each phase ends with migrations, validation, authorization, UI, tests (on MySQL), documentation, and an update to `ROADMAP.md`.

## 8. Business rule decisions (defaults until confirmed)

These points are ambiguous in the specification. Each one is implemented with the default below, and all of them can be changed in settings or in a single service.

1. **Providers**: the concrete SMS, identity and payment providers are not named. The planned defaults are Kavenegar, Zohal (inquiry and Shahkar) and Zarinpal, each behind a port. Other providers need only a new adapter.
2. **Membership vs. credits**: sending **and** accepting require both an active membership (trial, package or referral days) **and** an available credit. Browsing never requires either. Existing accepted conversations stay usable after a membership expires.
3. **Trial**: 30 days, with **3 trial introduction credits** that expire with the trial. Both values are settings.
4. **State meanings**: *Cancelled* means the sender cancels while pending (refund). *Withdrawn* means either party leaves an *accepted* introduction (no refund). *Closed* means the introduction ended normally, by mutual closing, account deactivation or admin action (no refund). *Expired* means no response before `expires_at` (refund to the sender). *Rejected* gives no refund unless the setting is on.
5. **Mutual requests**: if A→B is pending and B tries to send to A, B's action becomes **acceptance of A→B**. B pays one credit as an acceptance, no second request is created, and A is not charged again. B must pass the acceptance gates plus the send gates (identity), because B initiated an outgoing action.
6. **Rejection cooldown**: applies per ordered pair. After B rejects A, A cannot send to B for 30 days. B can still send to A.
7. **Genuine member for referrals**: registered via the referral mobile, mobile verified, required profile complete, **identity A and B verified**, account active and not suspended. Each invitee can qualify only once. Self-referral, existing mobiles and duplicate national IDs are rejected.
8. **Credit expiry**: purchased credits expire at the end of the package validity by default (setting `membership.paid_credits_expire`). Expired lots are written off by a ledger `expire` row.
9. **Package purchase**: paid from the wallet. If the balance is short, the member is sent to the gateway to top up the difference, and the purchase completes automatically after a verified payment.
10. **Wallet withdrawals**: there is no self-service cash-out in v1. Admin refunds to a bank are recorded as `withdrawal` ledger rows with mandatory audit.
11. **Photo visibility**: the default is *verified members only*. The member may choose *only after an accepted introduction* or *hidden*. Photos are visible only after moderation approval.
12. **Discovery eligibility**: opposite gender, age ≥ 18 (setting), active, profile complete, not blocked in either direction. Members who are not verified are listed but marked *not verified*.
13. **Family participants**: invited by mobile, they register with OTP as a separate lightweight account without the member role. They see only the sections granted to them, read-only, and can never act on requests.
14. **Account deletion**: a 30-day grace period (signing in cancels it), then anonymisation of the profile, photos and messages. Financial ledgers and audit logs are kept, as legally required.
15. **Account identification** uses the normalized mobile number for all password sign-ins. The mandatory legacy column stores an opaque random value on new accounts.
16. **Google login**: links to an existing account from the account settings. A new account still needs mobile OTP, because a Google login alone never creates an account.

### Decisions added in Phase 2 (defaults until confirmed)

17. **What other members see**: first name, age (never the birth date), city, education, occupation, marital status, height, bio, and the profile fields marked "visible to members". The last name, national ID, birth date, mobile, lifestyle, expectations and private fields are never shown to other members.
18. **Required for a complete profile**: gender, birth date, marital status, height, province and city, education, occupation, plus every active profile field an administrator marks required. Bio, lifestyle, expectations and the photo are optional. When an administrator makes a field required, completion is recalculated for every member.
19. **Identity data lock**: once Service A is verified, the first and last name, gender, birth date and national ID cannot be changed by the member. Only an administrator with `identity.override` can reset verification (with a reason) to unlock them. Changing these values *before* verification clears earlier results, and a provider answer for outdated data is discarded.
20. **Service B follows Service A automatically**: when A is verified, B starts on its own.
21. **Identity attempts**: a member may start each service at most 3 times per 24 hours (setting). Temporary provider errors are retried automatically 4 times, after 5, 10, 20 and 40 minutes (settings). After that, the member or an administrator retries manually. An error is never shown or treated as a rejection.
22. **Name comparison** (Service A): registry names are compared with the account names after Persian normalisation (Arabic ي/ك, spaces and half-spaces, diacritics). Any difference is a failure (`name_mismatch`), and the member sees one generic message for every kind of mismatch.
23. **Duplicate national ID**: the second account gets a generic "cannot be registered for your account, contact support" message, without confirming that another account exists. Staff see an `identity.duplicate_national_id` audit entry naming the existing account.
24. **Photo replacement**: a new upload waits for moderation while the current approved photo stays visible. Approving the new photo deletes the old file. A newer upload replaces a photo still waiting for review. Rejected, replaced and removed files are deleted immediately, and only the review record is kept.
25. **Contact details in free text**: phone numbers, e-mail addresses, links and social media handles are refused in the bio, lifestyle, expectations, occupation and text profile fields.
26. **Photo visibility "after accepted introduction"**: until Phase 4 adds introductions, this setting shows the photo to no member.

### Decisions added in Phase 3 (defaults until confirmed)

27. **Browsing requires a complete profile**: a member sees discovery only after their own required profile fields are filled, so suggestions can use their gender and data. Identity verification is not required to browse.
28. **Mandatory rules apply in both directions**: a person is listed only if they meet the viewer's hard conditions *and* the viewer meets theirs. Missing data never fails a condition. A member who has not answered "acceptable age range" has no age condition yet.
29. **What members see of compatibility**: never the number. Members see a level ("high / good / low compatibility"), up to 4 strengths, and up to 3 differences, plus a standing note that it is not a prediction of marriage success. Differences are listed only for like-for-like comparisons (both answered the same question). A difference between one person's preference and the other's trait is never shown, because it would reveal a private preference. Administrators can hide explanations entirely (`matching.show_explanations`).
30. **Questionnaire answers are private by default**: only questions marked "show on profile" appear to other members. Preference questions (age range, acceptable education and so on) are never shown.
31. **Discovery scope**: each search evaluates the 600 most recently active eligible members after the database filters (`DiscoveryService::CANDIDATE_CAP`). Results are cached per pair and invalidated by profile, answer or rule changes. Above that size, precomputation in a queue job is the next step (Phase 8).
32. **Blocking**: silent. The blocked member is not told. Both members disappear from each other's discovery and profile pages (404), favorites between them are removed, and Phase 4 will refuse requests between them. Only the person who blocked can unblock.
33. **Reports**: confidential (the reported member never learns who reported). One open report per reporter and member; further reports are added to it. At most 10 new reports per member per day (setting). Staff close a report as resolved or dismissed with a mandatory note. Actions such as suspension are taken on the member page.
34. **Profile URLs** use a random 12-character handle (`member_profiles.public_id`), never the user id.

### Decisions added in Phase 4 (defaults until confirmed)

35. **Trial credits now, membership period in Phase 5**: new members receive the trial credits at registration (3 credits, valid 30 days; both settings). In Phase 4, sending needs verified identity plus a credit. The membership gate (§8.2) is added in Phase 5, when memberships exist.
36. **Which credit is spent**: the one expiring soonest. A refund goes back to the original lot. If that lot has already expired, the refund becomes a new "refund" lot valid for 14 days (setting), so a refund is never lost.
37. **System closures**: when one member blocks the other or a member is suspended, their pending and accepted introductions become *Closed*. A pending request refunds its sender, unless the sender is the one who blocked or was suspended. An admin closing a pending request also refunds the sender.
38. **Accepting without credit**: refused with a clear message pointing to "my credits". The request stays pending until it expires, so the recipient can still get a credit and accept.
39. **Visibility during an introduction**: two members with a pending or accepted request can always open each other's profile pages, even if discovery filters or rules would hide them. Photos with "only after an accepted introduction" become visible once accepted.
40. **Rejection is not explained**: the sender is told only that the request was not accepted. SMS notices (request received, request accepted) contain no names.
41. **Limits**: the daily and weekly limits count every request the member *sent* in the rolling 24 hours or 7 days, whatever its outcome. A mutual acceptance is not a send and does not count.

### Decisions added in Phase 5 (defaults until confirmed)

42. **Trial**: every new member automatically gets a trial period (30 days) plus trial credits (3) at registration. The trial credits expire with the trial. Staff accounts get no trial.
43. **Periods stack**: buying while a membership is running adds the new period after the last one ends, so no days are lost. Referral rewards and staff-granted days stack the same way.
44. **Package and prices**: the single package (3 months, 10 credits, 990,000 Toman in the starter data) is admin-editable. Each save creates a new version, and purchases keep their own. In production the starter package is seeded *inactive*, so nothing is sold before an administrator sets the real price. Prices are stored in Rials and shown and entered in Toman.
45. **Short wallet**: when the wallet can't cover the package, the member pays exactly the difference at the gateway (at least 1,000 Toman). The purchase completes automatically after the verified payment. If it still cannot complete, the money stays in the wallet and is never lost.
46. **Refunds**: a staff member (`payments.refund`) can refund a purchase only if none of its credits have been used. The price goes back to the wallet, the purchase's period is revoked and its unused credits are removed. Paying money out to a bank happens outside the system and is then recorded as a wallet withdrawal (§8.10).
47. **Lost callbacks**: every 10 minutes, `payments:reconcile` verifies payments whose return from the gateway never arrived. Unpaid payments become *expired* or *failed* after one day. A callback's own "OK" is never trusted.
48. **Referral invitations**: inviting an existing member, a number someone else already invited, or yourself gets the same generic refusal. An invitation stays with the first person who sent it. A rejected (invalid) referral frees the number again. Each member can send at most 10 invitations a day (setting).
49. **Referral review**: the flags (same consent IP, more than 20 invitations in a week, suspended invitee) are signals for staff, not automatic penalties. Staff can mark a referral invalid only before it has counted toward a reward. Rewards already granted are never reversed.
50. **Membership gate**: sending and accepting introductions now need an active membership (§8.2). Introductions already accepted continue after a membership ends.

### Decisions added in Phase 6 (defaults until confirmed)

51. **Messaging**: messages can only be sent within an accepted introduction, and only the two members can read them. Staff, including super admins, have no access to message content. Messages are stored encrypted and cannot be edited or deleted. When the introduction ends, the conversation stays readable but nobody can write to it. Phone numbers, e-mail addresses, links and handles are refused in messages by default (`messaging.block_contact_details`). There is a limit of 20 messages per minute.
52. **Message alerts**: at most one in-app notice per conversation every 10 minutes, and at most one SMS per conversation every 6 hours. The SMS never includes names or message text.
53. **Family participation**:
    - **Who and how**: up to 3 relatives per member. A relative joins by proving the invited number with an OTP and gets a read-only "family" account without the member role, which signs in with mobile and password.
    - **What can be shared**: the member chooses from profile, photo, *all* questionnaire answers (including preferences, so the member opts in explicitly) and introduction counts with limited summaries of incoming senders while pending or accepted and active.
    - **Never shared**: messages, identity data, contact details, and requester details beyond first name, age, city, education and marital status.
    - **Ending it**: revoking takes effect immediately, and the relative can also leave. Every change is recorded in a history that can't be edited.
54. **Counseling access**:
    - **Who can see a case**: the center manager and the assigned counselor, only while the member's consent for that case is active, and only the sections the member chose (profile and/or questionnaire). Counselors never see surname, contact or identity data, and they have no member search.
    - **Revoking consent**: cancels the case and cuts access immediately. Notes are kept (retention), but no one can read them through the interface any more.
    - **Notes**: encrypted and impossible to edit or delete.
    - **Staff view**: only case details such as center, status and dates, never the notes.
    - **Counselor accounts**: created without any password being set or shown. The counselor sets their own through "forgot password".
55. **Staff referrals**: a staff referral (`counseling.manage`) waits in *awaiting consent*. The center sees nothing until the member consents and chooses what to share.
56. **Notification templates**: administrators can edit the SMS texts, using only the placeholders each template already has. OTP texts live at the SMS provider and are not editable. E-mail is not enabled; it would be a future channel on the same notifications.
57. **Membership reminder**: sent 3 days (setting) before the last of the member's stacked periods ends, once per end date, in-app and by SMS.

### Decisions added in Phase 7 (defaults until confirmed)

58. **Restrictions**: three kinds, each switching off one feature: sending and accepting introductions, sending messages, or appearing to other members (discovery and profile pages).
    - **Duration**: 1–365 days, or until a staff member lifts it. A new restriction of the same kind replaces the running one.
    - **What the member is told**: which feature is off and until when, in-app and by SMS. The internal reason is visible to staff only.
    - **Not affected**: accepted conversations stay readable.
    - **Who**: `members.restrict` (moderators and administrators). Staff accounts can be restricted only by a super admin.
59. **Warnings**: a text written for the member. It stays on their dashboard until they click "I have read it", and staff can see whether it has been read. Warnings and restrictions can be linked to the report that triggered them. Suspension (`members.suspend`) remains the strongest measure.
60. **Self-deactivation**: the member confirms with their password. The account is hidden, all sessions end, and pending and accepted introductions close (pending requests refund the other sender). Signing in again restores the account. Suspended members cannot deactivate or delete (no escape from moderation). Staff and counselor accounts are managed by administrators.
61. **Deletion**: as for deactivation, plus anonymisation after 30 days (setting `account.deletion_grace_days`). Signing in during the grace period cancels the deletion.
    - **Erased by `accounts:purge-deleted`** (daily): name, username, mobile (freed for a new registration), password, profile including the national ID, profile fields, answers, photos, favorites, blocks, notifications, Google links, family links, the identity hash, and the text of the member's messages. The other member sees "deleted" placeholders.
    - **Kept** (legal and accounting): credit and wallet ledgers, payments, memberships, introductions without text, reports, audit logs, legal consents, and counseling notes, which are no longer reachable.
    - An anonymised account can never be reactivated.
62. **Legal versions**: an edit always creates a new version from a draft, and published versions can never be changed. A version marked "material change" needs a summary of the changes. Members and family accounts must accept it before continuing; they can still read the texts, sign out or close their account instead. Minor versions apply without interrupting anyone. Staff are not interrupted.
63. **Provider settings**: SMS, identity and payment credentials and options can be set in the panel (`providers.configure`, super admin only by default). They override `.env` and are stored encrypted. Secrets are write-only, and changes are audited without their values. Test drivers are not offered in production.
64. **Re-authentication**: provider settings and staff role changes need the password re-entered within the last 15 minutes (setting `security.password_confirm_minutes`).
65. **Dashboards**: administrator figures (`stats.view`) come straight from the database for a chosen 7, 30 or 90 days.
    - **Acceptance and rejection rates**: calculated over requests sent in the period that were decided (accepted, rejected or expired).
    - **Work queues** (open reports, photos, identity errors, restrictions): each shown only to staff with the matching permission.
    - **Member dashboard additions**: credits, wallet, pending requests, referral progress, unread messages, warnings and restrictions.

### Decisions added in Phase 8 (defaults until confirmed)

66. **Data retention**: `zaryab:prune` runs daily and deletes:
    - OTP rows after 7 days;
    - the SMS log after 180 days;
    - read notifications after 180 days;
    - cached compatibility results after 30 days (recomputed on demand);
    - failed queue jobs after 30 days;
    - expired cache rows and sessions.

    All periods are settings (group «نگهداری داده‌ها»). Ledgers, payments, audit logs, consents, histories and reports are never pruned.
67. **Health**: `GET /up` is the public uptime endpoint. It returns 500 when the database, cache, storage, disk space, queue backlog or, in production, the scheduler and queue heartbeats fail. It shows only the failing check names, and the result is cached for 15 seconds. `zaryab:health` (cron) and `zaryab:doctor` (deploy) show the details.
68. **Discovery scaling**: candidates are the 600 most recently active eligible members. They are read in index order and filtered in batches, so the cost does not grow with total membership. Compatibility stays computed on demand and cached per pair. Precomputing in a queued job is deferred until rule changes are frequent with about 20,000+ members (`PERFORMANCE.md` §5).
69. **Money transactions**: ledger, membership, payment, introduction and referral transactions retry up to 3 times on a database deadlock. Account and wallet rows are locked before any insert. Real multi-process races are tested on MySQL (`tests/Concurrency`).
70. **Deployment**: the primary target is a single Ubuntu VPS running Nginx, PHP-FPM 8.3 and MySQL 8 (`deploy/`, `scripts/deploy.sh`). Docker Compose with Caddy is an optional, unvalidated alternative.
    - **Backups**: nightly, with an optional GPG-encrypted off-site copy.
    - **Restore drills**: monthly, verified by row counts and triggers.
    - `APP_KEY` and `ZARYAB_HASH_KEY` are kept outside the server and the backups.

### Changes after Phase 8 (defaults until confirmed)

71. **Name in referral invitations**: the member chooses whether their first name appears in the invitation SMS, with a live preview of the exact text. It is off by default, because the SMS reveals to the recipient that the sender uses hammana. Without the name, the admin-editable text `referrals.invite_message_anonymous` is used ("یکی از دوستانتان…"), and `:name` is never filled in, even if an admin adds it to that text. The audit entry records the choice (`with_name`).
72. **Admin layout scrolling**: on desktop the admin menu and the main section scroll independently. Each scrollbar sits on the right edge of its area: the outermost right bar scrolls the menu, and the bar beside the menu scrolls the page. Phones keep normal page scrolling with the slide-out menu.

### Compatibility assessment system (approved 2026-12-05; full design in `docs/COMPATIBILITY-DESIGN.md`)

73. **Versioned question bank**: a question is a stable identity (`questions.key`) whose wording, options and rules live in immutable `question_versions`. A questionnaire moves draft → published → archived. Published and archived content is frozen by the models (`FrozenGuard`) and by MySQL triggers. Admins edit a draft; publishing archives the previous version. When a question's answer schema changes (options, type or range), existing answers are kept but flagged `needs_reconfirmation` and left out of scoring until the member confirms them.
74. **Answer model**: one encrypted payload per member and question with facets: self, preference, expectation, importance (1–4, where 4 is «غیرقابل‌مذاکره»), flexibility, confidence, undecided and declined. Every save appends a row to `member_answer_history`, which a trigger makes append-only. All answers are encrypted, not only sensitive ones (§9.4).
75. **Sensitive domains need consent**: questions in high-sensitivity domains (values and beliefs, health, intimacy and others) are shown only after the member consents to that domain. Revoking consent deletes the domain's answers and their history. Sensitive answers are never shown to anyone, not even with an accepted introduction, and explanations name only the domain, never the question.
76. **Who sees answers**: `AnswerPresenter` is the only place that decides. Public questions appear on the profile. Questions marked shareable appear only after an introduction is accepted, and only if the member turned sharing on. Counselors and family see what the counseling or family consent allows. High-sensitivity and private answers are never shown.
77. **Scoring (version 2.0)**: `CompatibilityScorer` is a pure function of two compiled vectors and the ruleset. Each question uses similarity, complementarity or a constraint, weighted by both members' importance and the question and domain weights; flexibility softens a gap. Results are bands («هم‌خوانی زیاد/خوب/متوسط/کم»), not percentages (§9.1). A domain counts only with at least 3 comparable questions and 60% coverage; an overall band needs 6 valid domains and 50% of the weight. Otherwise the result is «اطلاعات کافی نیست». These thresholds are settings.
78. **Deal breakers**: a member may mark a question as non-negotiable only where the domain allows it (children, migration and relocation, spouses working, living near the families, religious practice, opposite-sex contact; never health, ethnicity, language or appearance). A conflict is a hard incompatibility. It hides the pair from each other in discovery and blocks introduction requests both ways (§9.3). Missing answers never cause an exclusion. The member who set the deal breaker is told which topic conflicted; the other member is not.
79. **Stored, reproducible results**: the profile report is a `compatibility_calculations` row with its domain results, explanation keys and deal-breaker outcomes. It is reused while its inputs signature (scoring version, ruleset hash and both vectors) is unchanged. When the inputs change, the old row is superseded, not edited. Discovery uses the faster `compatibility_results` cache, which now includes the assessment status, score and hard flag.
80. **Basic questionnaire required for requests**: a member must complete the basic questionnaire before sending an introduction request (setting `compatibility.basic_required_for_requests`). Browsing does not need it (§9.6). The Phase 3 questions `wants_children`, `work_after_marriage` and `relocation` were replaced by bank questions, their answers migrated, and the matching rules that used them retired.
81. **Admin reports are k-anonymous**: `/admin/compatibility-reports` shows only aggregate counts, hides any group smaller than 10 and never breaks down sensitive questions. No admin screen shows an individual's answers.
82. **Explanations without AI**: explanations are fixed Persian template sentences chosen from the structured result. No AI provider is used (§9.9). Any future advisor may only rephrase that result and must not infer sensitive attributes, diagnose, decide or invent answers.

### Member panel: «پرسشنامه‌های من» (2026-12-06)

83. **Questionnaires in the member panel**: «پرسشنامه‌های من» is a main menu item, on desktop and mobile, and has its own dashboard card.
    - **The hub** shows, for each offered questionnaire: category, description and purpose, number of questions, answered count, completion percentage, estimated time, status (شروع نشده / در حال پاسخ / تکمیل‌شده), date of the last answer, and a Start, Continue or Review button.
    - **The form** resumes at the first page with an unanswered question.
    - **The review page** (`/questionnaire/{id}/review`) is read-only.
    - Answers about the member («اطلاعات مربوط به خودم», the self and preference facets) are shown apart from expectations of a future spouse («انتظارات من از همسر آینده», the expectation facet), in both the form and the review page.
    - It is all a read model over the existing services (`MemberQuestionnaires` over `MemberBank`, `ProgressService` and `AssessmentService`). No answer logic is duplicated.
84. **Availability**: an active questionnaire with a published version is offered to every member unless it has assignment rows. Admins add rows in the questionnaire editor (card «دسترسی اعضا»):
    - audience: all members, members who completed the basic questionnaire, women, men, or one specific member;
    - an optional Jalali date window;
    - an optional "required" flag.

    The basic questionnaire is always offered and required. Adding or removing a rule is audited.
85. **"New" questionnaires**: a questionnaire is new for a member while it is not started and its published version is later than the member's last visit to the hub (`users.questionnaires_seen_at`, or the registration date). New ones are counted on the menu badge (cached 10 minutes, invalidated on publish, on availability changes and on the member's own saves), announced on the hub and on the dashboard, and stop being new when the member opens the hub. In-app indicators are used instead of SMS or database notifications, so publishing does not message every member at once.
86. **Readiness for analysis**: `CompatibilityScorer::readiness()` applies the same per-domain thresholds (comparable answers, weighted coverage) and overall thresholds (valid domains, weight share) to one member's vector. The hub shows which domains are ready and which need more answers. Pair results are shown only for accepted introductions, as bands and template sentences. When data is insufficient, «اطلاعات کافی نیست» is shown, never a number.
87. **Sessions**: `SESSION_LIFETIME` (default 120) is an inactivity timeout on database sessions. Every request refreshes the session. Pages also ping `POST /session/ping` at most every 5 minutes, and only after real keyboard, pointer or scroll activity, so typing into a field that is sent only on save, or reading a long page, keeps the member signed in. An idle tab sends nothing and expires on schedule (a page that refreshes itself, such as an open chat, counts as activity). When a session has ended: Livewire and fetch calls get a small JSON 419, and the page keeps what the member typed in this tab's `sessionStorage` (never passwords, codes, national IDs or card numbers; tied to the account by an opaque tag, cleared once restored or after 6 hours) and reloads. Signed out, the member lands on the login page with a Persian message and returns to the same page after signing in, where the text is put back. Form posts with an ended session redirect the same way, never to the bare 419 page; a stale form token while still signed in goes back with the input kept (except secrets). CSRF checks, session-id regeneration on sign-in and session invalidation on sign-out are unchanged. The login page's message relies on a marker cookie («this browser was signed in», no identity) set on sign-in and cleared on sign-out.
88. **Modals**: every modal is `x-ui.modal`. The panel is a column bounded by the visible viewport (`90dvh` from the `sm` breakpoint, nearly the full screen on phones and on screens under 30rem tall); the header and the footer with the action buttons stay fixed and only the body scrolls (`min-h-0 flex-1 overflow-y-auto`, no sideways scroll, `overscroll-contain` so the page behind never moves; `x-trap.noscroll` locks the page while it is open). Buttons go in the footer slot (a submit button there names its form with `form="…"`); content inside a modal never gets its own height limit or scroll box (`ModalLayoutTest` enforces this). Escape closes only the modal it was pressed in, so stacked modals close one at a time. After a save from a modal fails validation, the first invalid field is scrolled into view and focused (`resources/js/modal.js`). The member mobile menu and account dropdown are likewise limited to the screen and scroll on their own.
