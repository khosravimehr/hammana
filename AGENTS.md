# Working on hammana

Read README.md, docs/PROJECT_STATUS.md and docs/DEVELOPMENT_HANDOVER.md first. Cross-check older roadmap claims against routes, service code, migrations and feature tests. Preserve the existing modular monolith.

- PHP 8.3, Laravel 12.75.0, Livewire 3.8.12 with bundled Alpine 3.15.12, Spatie permissions 8.5.2, Morilog Jalali 3.5.0, Blade, Tailwind 4.3.3, Vite 6.4.6 and MySQL. Check locks before changing dependencies.
- Follow app/Modules/<Module> service providers, services, models and Livewire components. Shared code lives in app/Support. Inspect provider routes as well as routes/. Reuse resources/views/components and Persian translations. Preserve RTL, Jalali dates, Tehran time, scrollable modals and resources/js/session.js.
- Check docs/BUSINESS_RULES.md and docs/COUNSELING_MODULE.md. Check permissions on each action and scope records to the signed-in member or center. Keep professional credentials private. Never log secrets, OTPs, identity data, meeting links or documents. Preserve CSRF, OTP throttling, consent, audit trails and existing integrations.
- Serialize credit, wallet and booking changes with transactions and consistent locks. Add scoped regression tests. Use additive migrations only. Never wipe or reset a database, overwrite .env, commit, push, deploy or touch production data without explicit authorization.
- Local development uses composer install, npm ci, npm run dev or npm run build, php artisan serve --port=8096 and php artisan schedule:work. Only run services against an approved local configuration. This Windows workspace has PHP at C:\xampp\php\php.exe.
- PHPUnit defaults to MySQL and RefreshDatabase. Use the isolated command below in cmd.exe. It checks SQLite memory mode before forward migrations and seeds. Append --filter Counseling for a focused run. The separate MySQL concurrency harness requires a disposable database and review of its reset behavior.

```bat
set "ZARYAB_MEMORY_TESTS=1"&&set "DB_CONNECTION=sqlite"&&set "DB_DATABASE=:memory:"&&C:\xampp\php\php.exe vendor\bin\phpunit --testsuite Unit,Feature --do-not-cache-result
```

Update the inventory and handover after significant changes. Distinguish source evidence, local verification and live provider verification.
