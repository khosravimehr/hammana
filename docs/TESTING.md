# hammana: testing

The project has five layers of checks. All of them ran green after the compatibility assessment system was added (2026-12-05).

| Layer | Command | What it covers |
|---|---|---|
| Unit and feature tests | `php artisan test` | 310 PHPUnit tests (2,764 assertions) on MySQL 8 (`zaryab_test`). Each test runs in a rolled-back transaction. |
| Same suite on SQLite | `DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test` | A quick portability check (the same 310 tests). |
| Concurrency | `php artisan test --testsuite=Concurrency` | 5 real races between separate PHP processes on MySQL (§4). |
| Browser walk-through | `bash scripts/browser-smoke.sh` | 95 steps in headless Chrome on its own SQLite database and port 8097 (the dev database and its signed-in sessions are never touched): every main member and staff flow, desktop and mobile, an ended session with the typed text restored, a long modal on desktop, short-laptop, tablet and portrait and landscape phone sizes (stays on screen, only its body scrolls, last field and buttons reachable, page behind does not move, validation errors brought into view, stacked modals and Escape), the mobile menu on a landscape phone, no console or CSP errors. |
| Performance | `zaryab:perf-seed` + `zaryab:benchmark`, plus a load test | See `docs/PERFORMANCE.md`. |

CI (`.github/workflows/ci.yml`) runs code style (Pint), the front-end build, both database runs and the concurrency suite on every push.

## 1. Setup

- **MySQL test database**: `zaryab_test` on the server in `.env` (host, port and user from there). The user needs all privileges on it, and MySQL needs `log_bin_trust_function_creators=1` for the append-only triggers.
- **Seeding**: tests seed roles, permissions, legal documents, provinces, profile fields and questionnaires once per run (`$seed = true` in `tests/TestCase.php`).
- **SMS**: `tests/TestCase.php` swaps the SMS gateway for an in-memory fake per test. `lastCodeFor($mobile)` reads the OTP from it. Codes never reach a log.
- **Helpers**: `member()`, `staff($role)`, `completeMember()` and `verifyIdentity()`.
- **Browser smoke test**: needs Chrome and `puppeteer-core`. Run it with `bash scripts/browser-smoke.sh`, which rebuilds its own SQLite file (`storage/framework/smoke.sqlite`) and serves it on port 8097. Never point the walk-through at the dev database: rebuilding it drops the `sessions` table and signs out everyone using the dev site.

## 2. Spec §22 coverage

| Required test (§22) | Tests |
|---|---|
| Registration and OTP verification | `Accounts/RegistrationTest` (full wizard, wrong code, step order); `Accounts/OtpServiceTest` (11 tests: hashing, expiry, attempts, cooldown, per-number and per-IP limits) |
| Sessions (staying signed in, ending, coming back) | `Accounts/SessionLifecycleTest` (11 tests, database sessions, CSRF on, a fresh request state each time): settings from `.env`; pages and Livewire round trips over 5 hours of activity keep one session; the activity heartbeat; idle expiry after `SESSION_LIFETIME` with a Persian message and a return to the same page; expired Livewire calls get JSON 419, expired form posts go to login (never to an outside referrer); stale tokens keep input but not secrets; CSRF stays on; logout destroys the session and issues a new token; sign-in replaces the session id. The browser walk-through ends a session mid-message and checks that the text comes back after signing in. |
| Duplicate account prevention | `RegistrationTest::duplicate_mobile_is_rejected_by_the_service_even_after_verification`, `existing_mobile_is_told_to_log_in_only_after_proving_ownership`; `IdentityVerificationTest::a_national_id_can_belong_to_one_account_only`; `GoogleLoginTest::a_google_account_links_to_one_user_only` |
| Identity provider success and failure | `Identity/IdentityVerificationTest` (19 tests: A→B success, not found, name mismatch, temporary errors with backoff, B mismatch, stale results, attempt limits, admin override) |
| Introduction sending restrictions | `IntroductionTest::send_gates`, `configurable_limits`, `profile_page_explains_why_sending_is_not_possible`; `ModerationTest::introduction_restriction_blocks_sending_and_accepting_until_lifted` |
| Credit deduction | `IntroductionTest::sending_charges_one_credit_and_notifies`; `CreditLedgerTest::debits_use_the_soonest_expiring_lot_and_never_go_negative` |
| Credit refund on cancellation | `IntroductionTest::cancel_refunds_and_only_the_sender_may_cancel` |
| Credit refund on expiration | `IntroductionTest::expiry_refunds_exactly_once`, `accepting_an_overdue_request_expires_it` |
| Rejection refund configuration | `IntroductionTest::rejection_refund_is_configurable_and_starts_a_cooldown` |
| Recipient credit deduction on acceptance | `IntroductionTest::accepting_charges_the_recipient`, `acceptance_without_credit_does_not_complete` |
| Mutual request handling | `IntroductionTest::mutual_requests_become_one_accepted_introduction` |
| Duplicate request prevention | `IntroductionTest::database_rejects_a_second_active_request_and_a_repeated_ledger_key`; `ConcurrencyTest::simultaneous_identical_requests_create_one_request_and_one_charge` |
| Concurrent credit spending | `ConcurrencyTest::concurrent_spending_never_overdraws_credits`, `the_same_debit_key_is_charged_once_under_contention`, `concurrent_wallet_spending_never_goes_negative` |
| Membership expiration | `MembershipTest::introductions_require_an_active_membership`, `buying_from_the_wallet_stacks_the_period_and_grants_paid_credits`; `NotificationTest::membership_expiry_reminder_is_sent_once` |
| Referral qualification | `ReferralTest::only_genuine_members_qualify`, `invitation_abuse_is_refused` |
| Referral reward calculation | `ReferralTest::every_five_qualified_referrals_add_thirty_days_and_progress_carries_over` |
| Wallet deposit | `PaymentTest::successful_deposit_is_credited_exactly_once`, `deposit_amount_limits`, `cancelled_payment_credits_nothing`, `gateway_outage_fails_cleanly` |
| Payment callback idempotency | `PaymentTest::successful_deposit_is_credited_exactly_once` (replayed callback), `a_forged_success_callback_is_not_trusted`, `reconciliation_settles_lost_callbacks_and_expires_stale_payments`; `ConcurrencyTest::parallel_payment_callbacks_credit_the_wallet_once` |
| Conversation authorization | `MessagingTest::only_participants_can_open_or_write`, `ending_the_introduction_makes_the_conversation_read_only`, `blocking_from_the_conversation_closes_it` |
| Counseling consent and access control | `CounselingTest::access_requires_referral_assignment_and_consent`, `only_consented_sections_are_shared`, `revoking_consent_ends_access_immediately`, `notes_are_encrypted_immutable_and_private` |
| Administrative permissions | `AdminAuthorizationTest::route_access_matrix_by_role`, `settings_updates_are_refused_without_permission_even_via_livewire`; `SecurityReviewTest` (every admin route and Livewire component checks a permission) |

Beyond §22, the suite also covers:
- **Privacy rules**: profile visibility, photo access, family sections, masked identity data.
- **Security**: CSP, headers, throttling, audit redaction, append-only ledgers.
- **Operations** (`Operations/OperationsTest`): health checks and `/up`, the readiness review, retention pruning and the perf seed.
- **Performance guards** (`Performance/QueryBudgetTest`): query counts must not grow with data, and the batched discovery search must stay correct.

## 3. Compatibility assessment coverage

The tests required by the design's implementation plan (`COMPATIBILITY-DESIGN.md` §10), and where they are:

| Required test | Tests |
|---|---|
| Versioning immutability; publish freezes | `QuestionnaireTest::published_versions_are_frozen_and_changes_create_new_versions` (models, database triggers, reconfirmation after a schema change) |
| Conditions validate; drafts checked before publishing | `QuestionnaireTest::drafts_are_validated_before_publishing` |
| Permissions | `QuestionnaireTest::questionnaire_administration_requires_permission` (manage vs publish, staff cannot answer); `SecurityReviewTest` |
| Bank integrity (strategy, purpose, options, deal-breaker policy) | `QuestionnaireTest::bank_has_eighteen_domains_and_280_fully_specified_questions` |
| Conditional display | `QuestionnaireTest::conditional_questions_follow_the_members_own_answers` |
| Incomplete questionnaires, autosave, pause and resume | `QuestionnaireTest::every_facet_is_saved_automatically_and_validated`, `incomplete_questionnaires_resume_and_finish_only_with_required_answers`, `ranking_and_numeric_answers` |
| Answer history and encryption | `QuestionnaireTest::answers_are_encrypted_and_every_revision_is_kept` |
| Sensitive-domain consent | `QuestionnaireTest::sensitive_domains_ask_for_consent_and_revoking_deletes_the_answers` |
| Deal-breaker confirmation | `QuestionnaireTest::non_negotiable_answers_show_their_consequence_and_are_listed` |
| Similarity, complementarity, constraint | `CompatibilityScorerTest::similarity_on_an_ordered_scale`, `complementarity_is_defined_explicitly_and_may_be_asymmetric`, `cross_question_complementarity_compares_receiving_with_giving`, `constraint_matching_checks_each_expectation_against_the_others_reality`, `other_methods` |
| Deal breakers | `CompatibilityScorerTest::deal_breakers_need_importance_four_and_never_fail_on_missing_data`; `AssessmentIntegrationTest::a_deal_breaker_hides_the_pair_from_each_other_everywhere` |
| Missing answers and insufficient data | `CompatibilityScorerTest::missing_answers_never_count_as_matches`, `insufficient_data_gives_no_overall_score` |
| Normalization | `CompatibilityScorerTest::domains_with_many_questions_do_not_dominate`, `importance_of_whoever_cares_more_weights_the_question` |
| Reproducibility and historical results | `CompatibilityScorerTest::results_are_reproducible_and_order_independent`; `AssessmentIntegrationTest::reports_are_stored_reused_and_kept_as_history` |
| Explanations never contain raw answers | `AssessmentIntegrationTest::explanations_never_reveal_answers_or_name_sensitive_topics`, `profile_page_shows_the_detailed_report_and_shared_answers_only_after_acceptance` |
| Aggregates respect k-anonymity | `QuestionnaireTest::admin_reports_withhold_small_groups_and_sensitive_breakdowns` |
| Privacy, authorization and deletion | `AssessmentIntegrationTest::counselors_and_family_never_see_sensitive_or_private_answers`, `requests_need_the_basic_questionnaire`, `deleting_an_account_erases_answers_history_vectors_consents_and_reports` |
| Migration preserves answers | Not an automated test, because the suite migrates once from an empty database. It was verified by hand on `zaryab_perf`: 35,000 Phase 3 answers converted, basic questionnaire version 2 published, the replaced questions inactive and their answers moved. Repeat this on staging with a copy of production data. |

The browser walk-through covers:
- the member side: the questionnaire hub, the whole basic questionnaire through autosave, consent to a sensitive domain, marking a deal breaker, answers kept after a reload, and the mobile form;
- the admin side: creating and discarding a draft, the question editor, preview, domains and reports.

### Member panel acceptance criteria («پرسشنامه‌های من»)

| Criterion | Tests |
|---|---|
| 1. Members see «پرسشنامه‌های من» in the menu | `MemberQuestionnairesTest::members_see_my_questionnaires_in_the_main_menu_and_staff_do_not`; smoke step `questionnaires` (clicks the main menu link) |
| 2. Only published, active, offered questionnaires are listed | `overview_lists_published_active_questionnaires_with_their_details`, `admins_control_who_sees_a_questionnaire` |
| 3–5. Start, answer and save, leave and resume | `starting_answering_leaving_and_resuming_where_the_member_left_off`; `QuestionnaireTest::every_facet_is_saved_automatically_and_validated`, `incomplete_questionnaires_resume_and_finish_only_with_required_answers` |
| 6. Conditional questions | `QuestionnaireTest::conditional_questions_follow_the_members_own_answers`, `completion_percentages_follow_conditional_questions` |
| 7. Accurate completion percentages | `completion_percentages_follow_conditional_questions` |
| 8. Review own answers, about-me apart from expectations | `review_shows_own_answers_with_self_and_expectations_apart`; smoke step `questionnaire-review` |
| 9. Nobody else can see or change them | `members_can_only_see_and_change_their_own_answers` (other member, locked ids, staff 403, guest redirect) |
| 10. Status of compatibility analysis | `analysis_status_is_honest_about_missing_data_and_shows_results_after_an_introduction` |
| 11. Persian RTL and responsive | `overview_lists_…` checks `dir="rtl"`; smoke steps on desktop and mobile check for horizontal overflow; the menu was also checked at 1024 px |
| 12. Admin questionnaire module still works | `QuestionnaireTest` admin tests, `admins_control_who_sees_a_questionnaire`; admin smoke steps |
| Notifications (new, partial, completed, more answers needed) | `new_questionnaires_are_announced_until_the_member_opens_the_hub`, `completing_a_questionnaire_confirms_and_marks_it_completed`, `starting_…` (unfinished reminder), `analysis_status_…` (more answers needed) |

## 4. Concurrency suite

The feature tests run inside one transaction, so they can only simulate races. `tests/Concurrency/ConcurrencyTest` does it for real:
1. It commits its data, with no wrapping transaction.
2. It starts 8 or more separate PHP processes (`tests/Concurrency/worker.php`), each with its own MySQL connection and the database cache store.
3. It releases them at the same instant.

Each race checks the outcome:

| Race | Expected outcome |
|---|---|
| Five more spenders than the member has credits | One debit per credit, exactly 5 "insufficient credits", balance 0, no negative lot |
| 8 debits with one idempotency key | One ledger row, returned to all 8 |
| 8 identical introduction requests | One request, one credit charged; the others are refused with "an active request exists" |
| 8 wallet spends of 30,000 from 100,000 | 3 succeed, 5 "insufficient funds", balance exactly 10,000 |
| 8 parallel payment callbacks | Wallet credited once, one ledger row |

These tests found a real deadlock in the ledgers, now fixed (`PERFORMANCE.md` finding 6). The suite needs MySQL and is skipped on SQLite. It is kept out of the default run because its rows are committed; the suite's own `migrate:fresh` cleans up at the start of each run.

## 5. Before a release

1. `vendor/bin/pint --test`
2. `php artisan test`, the SQLite run and `php artisan test --testsuite=Concurrency`
3. `bash scripts/browser-smoke.sh`
4. `php artisan zaryab:benchmark` on the perf database for releases that touch discovery, matching or the admin dashboard
5. On staging: `php artisan zaryab:doctor`, and the go-live checklist in `DEPLOYMENT.md` §10
