# hammana: Security review (Phase 7)

This review checks each security requirement in spec §19 against the code as of Phase 7, updated in Phase 8 (§5). It lists what changed in this phase and the risks that remain open.

Several checks are automated in `tests/Feature/Security/SecurityReviewTest.php`, so a new route or admin component that is missing authorization fails the test suite.

## 1. Requirement coverage

| Requirement (§19) | Implementation | Where |
|---|---|---|
| CSRF protection | Laravel's CSRF middleware covers every web form and every Livewire request, and no route is exempt. The gateway's return is a GET request (throttled) that changes nothing until the payment is verified server-to-server, and the callback alone is never trusted. | `bootstrap/app.php`, `PaymentService::handleCallback` |
| XSS prevention | Blade escapes output (`{{ }}`). The only raw output is legal Markdown, rendered with `html_input=escape` and `allow_unsafe_links=false`. A strict **Content-Security-Policy** applies, using a per-request nonce (see §2). | `LegalDocument::html()`, `SecurityHeaders` |
| SQL injection | Queries go through Eloquent and the query builder with bound parameters. The raw SQL fragments contain only constants, with no user input. | all modules |
| Password hashing | bcrypt through the `hashed` cast. Hashes are upgraded with `needsRehash` at login. Passwords need letters and numbers and are 8–128 characters. | `User`, `LoginService` |
| Login and OTP rate limits | Per account and IP, and per IP alone, with a lockout (both settings). OTP limits apply per number and per IP, plus a resend cooldown and an attempt cap per code. New in Phase 7: password re-confirmation is limited to 5 failures per 5 minutes. | `LoginService`, `OtpService`, `ConfirmPasswordController` |
| Session security | Sessions are stored in the database, encrypted, `Secure`, `HttpOnly` and `SameSite=Lax`. Session IDs are regenerated at login. Suspension, deactivation and password changes end every session. Authenticated responses send `Cache-Control: no-store`. | `.env.example`, `PasswordService::terminateSessions`, `SecurityHeaders` |
| Roles and permissions | spatie/permission with granular permissions (`config/zaryab-permissions.php`). Every admin route has its own `can:` middleware. Every admin Livewire component re-checks its permission in `boot()`, because Livewire update requests skip route middleware. Services check permissions again before acting. | `SecurityReviewTest` enforces all three |
| Re-authentication | New in Phase 7: provider credentials and staff role changes require the password to have been re-entered within the last 15 minutes (setting). | `RequireRecentPassword` |
| File uploads | Each upload is checked for type, size, dimensions, real image content and decompression bombs. It is then re-encoded with GD, which strips EXIF data and anything appended to the file. | `PhotoService` |
| Private photo storage | Photos live on a private disk. They are served only through `/photos/{uuid}` after `ProfilePhotoPolicy` allows it (with `no-store`), and anyone not allowed gets a 404. | `PhotoController` |
| Sensitive-field encryption | Encrypted at rest: national ID, message bodies, counseling notes and (new) provider credentials. Duplicates are detected with keyed hashes, without decrypting anything. | casts, `ProviderSettings` |
| IDOR | Public profiles use random `public_id` handles. Every lookup by ID is scoped to its owner: another user's ID returns a 404 for notifications, family participations, warnings, conversations, counseling cases and restrictions. | tests per module |
| Audit logging | `audit_logs` is append-only (MySQL triggers plus a model guard). Keys such as password, code, token, secret and national ID are redacted automatically. New actions cover moderation, legal versions, provider changes (the value itself is never logged), deactivation and anonymisation. | `AuditLogger` |
| Payment callbacks | Each payment is verified with the gateway and settled exactly once (idempotency key, row lock). `payments:reconcile` handles callbacks that never arrive. | `PaymentService` |
| Data minimisation | Members never see surnames, contacts, birth dates or national IDs. The national ID is shown masked. SMS texts carry no names. The family and counseling views show only the sections the member granted. | ARCHITECTURE §8 |
| Consent management | Legal consents are versioned. New in Phase 7: material changes require members to accept again. Family and counseling consents can be revoked with immediate effect and have an append-only history. | `EnsureLegalConsent` |
| Deactivation and deletion | New in Phase 7: members can deactivate themselves (signing in restores the account) or request deletion. Deletion has a 30-day grace period and then anonymises the account (ARCHITECTURE §8.60–61). | `AccountLifecycleService`, `AccountAnonymiser` |
| Backups and recovery | New in Phase 8: `scripts/backup.sh` runs nightly. It dumps the database with triggers and archives the photos, writes row counts and checksums, can encrypt with GPG and can copy off the server. `scripts/restore.sh` verifies a drill restore by row counts and triggers, and refuses to overwrite the live database without `--live` and a typed confirmation. `APP_KEY` and `ZARYAB_HASH_KEY` are kept outside the server and the backups. A drill was run in Phase 8. | `DEPLOYMENT.md` §9 |
| No private data in URLs, logs, frontend or analytics | URLs carry only random handles and numeric IDs, and are authorized. Stack traces exclude arguments (`zend.exception_ignore_args`), and sensitive parameters are marked `#[\SensitiveParameter]`. `dontFlash` covers passwords, codes and national IDs. No analytics scripts are loaded, and the CSP would block third-party scripts anyway. | |
| Generic messages | Login gives the same message for a wrong password and an unknown user. Duplicate national IDs, invitations to existing numbers and family invitations all get a generic refusal. | |

## 2. HTTP headers

`App\Http\Middleware\SecurityHeaders` sets these headers on every web response:

```
Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-…' 'unsafe-eval'; style-src 'self' 'nonce-…';
  style-src-attr 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self';
  object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'
X-Frame-Options: DENY
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=(), interest-cohort=()
Cross-Origin-Opener-Policy: same-origin
Strict-Transport-Security: max-age=31536000; includeSubDomains   (HTTPS only)
```

How the policy works in practice:
- **Nonce**: Vite and Livewire add the nonce to their tags automatically.
- **Inline scripts and handlers**: the views contain no inline scripts or event-handler attributes.
- **`'unsafe-eval'`**: needed because Alpine.js evaluates its directive expressions at runtime. Switching to the Alpine CSP build would remove this.
- **`style-src-attr 'unsafe-inline'`**: allows only `style="…"` attributes (used for the chart bars), not `<style>` blocks.
- **Development**: the Vite dev server origin is allowed only when `APP_ENV=local` and the `hot` file exists.

## 3. Rate limits (all reviewed in Phase 7)

| What | Limit |
|---|---|
| Login | 5 failures per account and IP, then a 300 s lockout. A cap per IP also applies (settings). |
| OTP | 5 per number per hour, 20 per IP per hour, a 90 s resend cooldown and 5 attempts per code (settings). |
| Password re-confirmation | 5 failures per 5 minutes per user. The route is also throttled to 10 per minute. |
| Messages | 20 per minute per member (setting). |
| Reports | 10 new reports per member per day (setting). |
| Introductions | Pending, daily and weekly caps (settings). |
| Referral invitations | 10 per day (setting). |
| Photo endpoint | 240 per minute. |
| Google OAuth routes | 20 per minute. |
| Identity checks | 3 member-started checks per service per 24 hours (setting). |

## 4. Findings fixed in Phase 7

1. **No CSP.** Added a nonce-based Content-Security-Policy.
2. **No re-authentication for the most sensitive admin actions.** Provider credentials and role assignment now require a recent password.
3. **Provider secrets only in `.env`, with no audit trail.** Super admins can now set them in the panel. They are encrypted at rest and write-only, and each change is audited without its value.
4. **Mobile dashboard overflow.** The audit table in the dashboard grid widened the page on phones; fixed with `min-w-0`.
5. **No way for members to leave and have their data removed.** Self-service deactivation and deletion were added (see §1).
6. **The `members.restrict` permission existed but nothing used it.** Warnings and restrictions are now implemented and enforced in introductions, messaging and discovery.

## 5. Phase 8 additions

1. **Integrity under concurrency.** Real multi-process tests found that simultaneous spending could deadlock, so the request failed; it never double-spent. Ledger row locks are now taken before any insert, and money transactions retry on deadlock. The tests now prove that balances never go negative and that a payment is credited once, even with 8 parallel callbacks (`docs/TESTING.md` §3).
2. **Health endpoint.** `/up` is public by design, for uptime monitors. It shows only the names of failing checks, never data or configuration, and caches its result for 15 seconds so it cannot be used to load the database.
3. **Readiness review.** `zaryab:doctor` refuses on any of these:
   - debug mode;
   - plain-HTTP URLs or insecure cookies;
   - a missing hash key;
   - test or sandbox providers;
   - a synchronous queue;
   - MySQL listening on all interfaces;
   - missing append-only triggers;
   - `zend.exception_ignore_args` off.

   It names settings, never their values (tested).
4. **Data retention.** OTP rows, which hold mobile numbers, and the SMS log are now deleted after a set period (ARCHITECTURE §8.66).
5. **Proxies.** Only the addresses in `TRUSTED_PROXIES` may set `X-Forwarded-For`, so members cannot spoof their IP to escape per-IP rate limits.
6. **Server hardening** is in `deploy/`:
   - only `index.php` executes, and dotfiles are denied;
   - TLS 1.2 and 1.3 only;
   - `expose_php` and `server_tokens` are off;
   - MySQL binds to localhost only, and the firewall allows only SSH, HTTP and HTTPS;
   - PHP-FPM runs as a dedicated user;
   - `.env` has mode 600.

## 6. Compatibility assessment system (2026-12-05)

1. **Answers are encrypted at rest.** This covers every answer payload, the append-only history and the compiled vectors (`APP_KEY`), not only sensitive answers. Admin screens never show an individual's answers. Database access alone does not reveal them.
2. **Consent before sensitive questions.** High-sensitivity domains show no question until the member consents to that domain. Consent and its revocation are recorded. Revoking deletes the domain's answers and history (`ConsentService`, tested).
3. **One gate for disclosure.** `AnswerPresenter` decides what anyone else sees:
   - public answers on the profile;
   - shareable answers only after an accepted introduction, and only if the member turned sharing on;
   - counselors and family only what their consent allows;
   - high-sensitivity and private answers never.
4. **Explanations do not leak answers.** The report shows bands and fixed template sentences. Sensitive or private questions are named only by their domain. A deal-breaker conflict names the topic only to the member who set it; the other member sees a neutral sentence. Numeric scores are never shown to members.
5. **Nothing private in URLs, logs or analytics.** Questionnaire routes use questionnaire ids only. Answers travel only in Livewire request bodies. Saving an answer is not audited, so answers never reach the audit log; consent, its revocation and questionnaire publishing are audited, without answer values. Discovery cards show only a band.
6. **k-anonymous admin reports.** `/admin/compatibility-reports` needs `compatibility.reports`. It shows aggregates only and hides any group smaller than 10. Sensitive questions have no breakdown.
7. **Permissions.** `questionnaires.manage` edits drafts and `questionnaires.publish` publishes them. Both are checked in each Livewire component's `boot()` (`SecurityReviewTest`). Published versions are immutable at the database level through triggers.
8. **No AI.** Explanations are rule-based (ARCHITECTURE §8.82). No answer is sent to any external service.
9. **Sample answers in development only.** `SampleAnswerer` (the demo seed) refuses to run in production, and `zaryab:perf-seed` refuses outside local and testing.

## 7. Residual risks and follow-ups

- **`'unsafe-eval'` in the CSP.** Moving to Alpine's CSP build (`@alpinejs/csp`) would remove it, but it means rewriting the inline `x-data` expressions. Recommended before launch if the effort fits.
- **Message review for reports.** Staff cannot read conversations by design (decision 51). If moderation needs it, it should be a separate, logged permission covering only reported conversations.
- **Penetration test.** Still open: an external test of the deployed staging site (TLS configuration, Nginx headers, upload handling behind the proxy, authentication and authorization). It is on the go-live checklist (`DEPLOYMENT.md` §10).
- **Backups.** The scripts and the drill exist, but backups are only as good as their operation: encryption (`BACKUP_GPG_RECIPIENT`), an off-site copy and the monthly drill must actually be set up on the server.
- **Two-factor authentication for staff.** Not required by the spec. Recommended for super admins (an OTP to the staff mobile at login).
